<?php
/**
 * Gestión de usuarios (solo administrador, permiso usuarios.gestionar).
 * Nunca se borra un usuario: solo se activa, desactiva o bloquea. Todo cambio queda en historial_cambios.
 */
final class UsuarioRepo
{
    public const ESTADOS = [
        'activo'    => ['Activo',    'bi-check-circle-fill', 'success'],
        'inactivo'  => ['Inactivo',  'bi-pause-circle',      'neutral'],
        'bloqueado' => ['Bloqueado', 'bi-slash-circle',      'danger'],
    ];

    /** Listado con filtros: q (nombre o correo), rol, estado. */
    public function listar(array $f = []): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = "(CONCAT(u.nombres, ' ', u.apellidos) LIKE ? OR u.correo LIKE ?)";
            array_push($params, $like, $like);
        }
        if (($f['rol'] ?? '') !== '') {
            $where[] = 'r.nombre = ?';
            $params[] = $f['rol'];
        }
        if (($f['estado'] ?? '') !== '') {
            $where[] = 'u.estado = ?';
            $params[] = $f['estado'];
        }
        return db_all(
            "SELECT u.id, u.nombres, u.apellidos, u.correo, u.estado, u.ultimo_acceso, u.creado_en, r.nombre AS rol,
                    (SELECT GROUP_CONCAT(p.codigo ORDER BY p.codigo SEPARATOR ', ')
                       FROM proyecto_usuarios pu JOIN proyectos p ON p.id = pu.proyecto_id WHERE pu.usuario_id = u.id) AS proyectos
               FROM usuarios u JOIN roles r ON r.id = u.rol_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY FIELD(u.estado,'activo','inactivo','bloqueado'), FIELD(r.nombre,'administrador','ibr','tecnico','gerencia'), u.nombres",
            $params
        );
    }

    /** Conteos para las tarjetas: total, activos y por rol. */
    public function resumen(): array
    {
        $porRol = db_all(
            "SELECT r.nombre AS rol, COUNT(*) n, SUM(u.estado = 'activo') activos
               FROM usuarios u JOIN roles r ON r.id = u.rol_id GROUP BY r.nombre"
        );
        return [
            'total'   => array_sum(array_column($porRol, 'n')),
            'activos' => (int)array_sum(array_column($porRol, 'activos')),
            'por_rol' => array_column($porRol, null, 'rol'),
        ];
    }

    public function buscar(int $id): ?array
    {
        return db_one(
            'SELECT u.*, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.id = ?',
            [$id]
        );
    }

    /** [nombre => id] de la tabla roles. */
    public function roles(): array
    {
        return array_column(db_all('SELECT id, nombre FROM roles ORDER BY id'), 'id', 'nombre');
    }

    /** [id => "BOSS · nombre"] de todos los proyectos. */
    public function proyectos(): array
    {
        $rows = db_all('SELECT id, codigo, nombre FROM proyectos ORDER BY codigo');
        return array_combine(array_map('intval', array_column($rows, 'id')), array_map(fn($p) => $p['codigo'] . ' · ' . $p['nombre'], $rows)) ?: [];
    }

    /** Ids de los proyectos asignados al usuario. */
    public function proyectosDe(int $id): array
    {
        return array_map('intval', array_column(db_all('SELECT proyecto_id FROM proyecto_usuarios WHERE usuario_id = ?', [$id]), 'proyecto_id'));
    }

    public function correoExiste(string $correo, ?int $exceptoId = null): bool
    {
        return (bool)db_value('SELECT id FROM usuarios WHERE correo = ? AND id <> ?', [$correo, $exceptoId ?? 0]);
    }

    /** Administradores activos aparte del indicado (para no dejar el sistema sin administrador). */
    public function otrosAdminsActivos(int $exceptoId): int
    {
        return (int)db_value(
            "SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id
              WHERE r.nombre = 'administrador' AND u.estado = 'activo' AND u.id <> ?",
            [$exceptoId]
        );
    }

    /** Crea el usuario, lo asigna a proyectos y lo registra en el historial. */
    public function crear(array $d, string $password, array $proyectos): int
    {
        $roles = $this->roles();
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'INSERT INTO usuarios (rol_id, nombres, apellidos, correo, password, estado) VALUES (?, ?, ?, ?, ?, ?)',
                [$roles[$d['rol']], $d['nombres'], $d['apellidos'], $d['correo'], password_hash($password, PASSWORD_DEFAULT), $d['estado']]
            );
            $id = (int)$pdo->lastInsertId();
            $this->guardarProyectos($id, $proyectos, []);
            historial('crear_usuario', null, 'usuario', null, $d['correo'],
                'Creó el usuario ' . $d['nombres'] . ' ' . $d['apellidos'] . ' con rol ' . (ROLES_LABEL[$d['rol']] ?? $d['rol']) . '.');
            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Actualiza datos, rol, estado y proyectos; registra cada campo cambiado. Devuelve true si hubo cambios. */
    public function actualizar(int $id, array $d, array $proyectos, array $actual): bool
    {
        $roles = $this->roles();
        $nombre = $actual['nombres'] . ' ' . $actual['apellidos'];
        $cambios = 0;
        $pdo = db();
        $pdo->beginTransaction();
        try {
            foreach (['nombres' => 'nombres', 'apellidos' => 'apellidos', 'correo' => 'correo'] as $campo => $col) {
                if ($d[$campo] !== $actual[$col]) {
                    db_exec("UPDATE usuarios SET $col = ? WHERE id = ?", [$d[$campo], $id]);
                    historial('editar_usuario', null, $campo, $actual[$col], $d[$campo], "Editó el usuario $nombre.");
                    $cambios++;
                }
            }
            if ($d['rol'] !== $actual['rol']) {
                db_exec('UPDATE usuarios SET rol_id = ? WHERE id = ?', [$roles[$d['rol']], $id]);
                historial('cambiar_rol', null, 'rol', $actual['rol'], $d['rol'],
                    "Cambió el rol de $nombre: " . (ROLES_LABEL[$actual['rol']] ?? $actual['rol']) . ' → ' . (ROLES_LABEL[$d['rol']] ?? $d['rol']) . '.');
                $cambios++;
            }
            if ($d['estado'] !== $actual['estado']) {
                $this->registrarEstado($id, $d['estado'], $actual);
                $cambios++;
            }
            $cambios += $this->guardarProyectos($id, $proyectos, $this->proyectosDe($id), $nombre);
            $pdo->commit();
            return $cambios > 0;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Activa, desactiva o bloquea (nunca borra). */
    public function cambiarEstado(int $id, string $estado, array $actual): void
    {
        if ($estado === $actual['estado']) return;
        $this->registrarEstado($id, $estado, $actual);
    }

    private function registrarEstado(int $id, string $estado, array $actual): void
    {
        db_exec('UPDATE usuarios SET estado = ? WHERE id = ?', [$estado, $id]);
        $accion = match ($estado) { 'activo' => 'activar_usuario', 'bloqueado' => 'bloquear_usuario', default => 'desactivar_usuario' };
        historial($accion, null, 'estado', $actual['estado'], $estado,
            ucfirst(self::ESTADOS[$estado][0] ?? $estado) . ': ' . $actual['nombres'] . ' ' . $actual['apellidos'] . '.');
    }

    /** Genera una contraseña temporal, la guarda cifrada y la devuelve (se muestra una sola vez). */
    public function restablecerPassword(int $id, array $actual): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $pwd = '';
        for ($i = 0; $i < 10; $i++) $pwd .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        $pwd .= '*' . random_int(10, 99);
        db_exec('UPDATE usuarios SET password = ? WHERE id = ?', [password_hash($pwd, PASSWORD_DEFAULT), $id]);
        historial('restablecer_password', null, 'password', null, null,
            'Restableció la contraseña de ' . $actual['nombres'] . ' ' . $actual['apellidos'] . ' (no se guarda en el historial).');
        return $pwd;
    }

    /** Sincroniza proyecto_usuarios. Devuelve cuántos cambios hizo. */
    private function guardarProyectos(int $id, array $nuevos, array $actuales, string $nombre = ''): int
    {
        $nombres = $this->proyectos();
        $nuevos = array_values(array_intersect(array_map('intval', $nuevos), array_keys($nombres)));
        $agregar = array_diff($nuevos, $actuales);
        $quitar  = array_diff($actuales, $nuevos);
        foreach ($agregar as $p) {
            db_exec('INSERT IGNORE INTO proyecto_usuarios (proyecto_id, usuario_id, agregado_por) VALUES (?, ?, ?)', [$p, $id, user_id()]);
            if ($nombre !== '') historial('asignar_proyecto', null, 'proyecto', null, $nombres[$p], "Asignó a $nombre al proyecto.", 'usuario', $p);
        }
        foreach ($quitar as $p) {
            db_exec('DELETE FROM proyecto_usuarios WHERE proyecto_id = ? AND usuario_id = ?', [$p, $id]);
            historial('quitar_proyecto', null, 'proyecto', $nombres[$p], null, "Quitó a $nombre del proyecto.", 'usuario', $p);
        }
        return count($agregar) + count($quitar);
    }
}
