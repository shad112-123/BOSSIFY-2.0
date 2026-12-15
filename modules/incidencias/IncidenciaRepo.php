<?php
/**
 * Consultas y reglas de negocio de incidencias (RN03).
 * Todas las consultas filtran por proyecto y usan sentencias preparadas.
 */
final class IncidenciaRepo
{
    public function __construct(private int $proyectoId) {}

    /**
     * Listado de incidencias del proyecto con filtros opcionales:
     * q, requerimiento, severidad, estado, asignado (id o 'sin'), abiertas, desde, hasta.
     */
    public function listar(array $f = []): array
    {
        $where  = ['q.proyecto_id = ?'];
        $params = [$this->proyectoId];

        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = '(i.titulo LIKE ? OR i.descripcion LIKE ? OR q.codigo LIKE ? OR q.titulo LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($f['requerimiento'])) {
            $where[] = 'i.requerimiento_id = ?';
            $params[] = (int)$f['requerimiento'];
        }
        foreach (['severidad', 'estado'] as $campo) {
            if (!empty($f[$campo])) {
                $where[] = "i.$campo = ?";
                $params[] = $f[$campo];
            }
        }
        if (($f['asignado'] ?? '') === 'sin') {
            $where[] = 'i.asignado_a IS NULL';
        } elseif (!empty($f['asignado'])) {
            $where[] = 'i.asignado_a = ?';
            $params[] = (int)$f['asignado'];
        }
        if (!empty($f['abiertas'])) {
            $where[] = "i.estado IN ('abierta','en_proceso')";
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(i.creado_en) >= ?';
            $params[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(i.creado_en) <= ?';
            $params[] = $f['hasta'];
        }

        return db_all(
            "SELECT i.id, i.requerimiento_id, i.titulo, i.severidad, i.estado,
                    i.fecha_resolucion, i.creado_en,
                    q.codigo AS req_codigo, q.titulo AS req_titulo,
                    CONCAT(r.nombres, ' ', r.apellidos) AS reportante,
                    CONCAT(a.nombres, ' ', a.apellidos) AS asignado
               FROM incidencias i
               JOIN requerimientos q ON q.id = i.requerimiento_id
               JOIN usuarios r ON r.id = i.reportado_por
               LEFT JOIN usuarios a ON a.id = i.asignado_a
              WHERE " . implode(' AND ', $where) . "
              ORDER BY FIELD(i.estado, 'abierta','en_proceso','resuelta','cerrada'),
                       FIELD(i.severidad, 'critica','alta','media','baja'),
                       i.creado_en DESC, i.id DESC",
            $params
        );
    }

    /** Detalle de una incidencia del proyecto; null si no existe. */
    public function buscar(int $id): ?array
    {
        return db_one(
            "SELECT i.*,
                    q.codigo AS req_codigo, q.titulo AS req_titulo, q.estado AS req_estado,
                    CONCAT(r.nombres, ' ', r.apellidos) AS reportante,
                    CONCAT(a.nombres, ' ', a.apellidos) AS asignado
               FROM incidencias i
               JOIN requerimientos q ON q.id = i.requerimiento_id
               JOIN usuarios r ON r.id = i.reportado_por
               LEFT JOIN usuarios a ON a.id = i.asignado_a
              WHERE i.id = ? AND q.proyecto_id = ?",
            [$id, $this->proyectoId]
        );
    }

    /** Historial del requerimiento relacionado. */
    public function historialRequerimiento(int $reqId): array
    {
        return db_all(
            "SELECT h.accion, h.campo_modificado, h.valor_anterior, h.valor_nuevo, h.descripcion, h.fecha_registro,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM historial_cambios h
               LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.requerimiento_id = ? AND h.proyecto_id = ?
              ORDER BY h.fecha_registro DESC, h.id DESC
              LIMIT 25",
            [$reqId, $this->proyectoId]
        );
    }

    /** Requerimientos del proyecto. */
    public function requerimientos(): array
    {
        return db_all(
            'SELECT id, codigo, titulo, estado FROM requerimientos WHERE proyecto_id = ? ORDER BY codigo',
            [$this->proyectoId]
        );
    }

    /** Técnicos activos del proyecto: [id => nombre]. */
    public function tecnicos(): array
    {
        $rows = db_all(
            "SELECT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM usuarios u
               JOIN roles ro ON ro.id = u.rol_id
               JOIN proyecto_usuarios pu ON pu.usuario_id = u.id
              WHERE pu.proyecto_id = ? AND ro.nombre = 'tecnico' AND u.estado = 'activo'
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }

    /** Técnicos que tienen incidencias asignadas en el proyecto (para filtro): [id => nombre]. */
    public function asignados(): array
    {
        $rows = db_all(
            "SELECT DISTINCT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM incidencias i
               JOIN requerimientos q ON q.id = i.requerimiento_id
               JOIN usuarios u ON u.id = i.asignado_a
              WHERE q.proyecto_id = ?
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }

    /**
     * Quién puede editar datos de una incidencia:
     * - Administrador: siempre.
     * - Técnico: si no está cerrada.
     * - IBR: solo las que reportó mientras estén abiertas o en proceso.
     * - Gerencia: no.
     */
    public static function puedeEditar(array $inc, ?string $rol, ?int $usuarioId): bool
    {
        if ($rol === 'administrador') {
            return true;
        }
        if ($rol === 'tecnico') {
            return ($inc['estado'] ?? '') !== 'cerrada';
        }
        if ($rol === 'ibr') {
            return in_array($inc['estado'] ?? '', ['abierta', 'en_proceso'], true)
                && (int)($inc['reportado_por'] ?? 0) === (int)$usuarioId;
        }
        return false;
    }

    /** Quién puede gestionar (asignar/cambiar estado): administrador (siempre) y técnico (si no está cerrada). */
    public static function puedeGestionar(array $inc, ?string $rol): bool
    {
        if ($rol === 'administrador') {
            return true;
        }
        return $rol === 'tecnico' && ($inc['estado'] ?? '') !== 'cerrada';
    }

    /** Transiciones permitidas según rol y estado actual. */
    public static function transicionesPermitidas(array $inc, ?string $rol): array
    {
        if (!self::puedeGestionar($inc, $rol)) {
            return [];
        }
        $actual = (string)($inc['estado'] ?? '');
        if ($rol === 'administrador') {
            return array_values(array_filter(array_keys(ESTADOS_INCIDENCIA), fn($e) => $e !== $actual));
        }
        return array_values(array_filter(['abierta', 'en_proceso', 'resuelta'], fn($e) => $e !== $actual));
    }

    /** Cierre con confirmación: administrador y técnico cuando aún no está cerrada. */
    public static function puedeCerrar(array $inc, ?string $rol): bool
    {
        return in_array($rol, ['administrador', 'tecnico'], true)
            && ($inc['estado'] ?? '') !== 'cerrada';
    }

    /** Registra una nueva incidencia y la audita en historial_cambios. */
    public function crear(array $d, int $reportadoPor): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $req = db_one(
                'SELECT id, codigo FROM requerimientos WHERE id = ? AND proyecto_id = ?',
                [$d['requerimiento_id'], $this->proyectoId]
            );
            if (!$req) {
                throw new RuntimeException('El requerimiento seleccionado no pertenece al proyecto activo.');
            }

            db_exec(
                'INSERT INTO incidencias
                    (requerimiento_id, reportado_por, asignado_a, titulo, descripcion, severidad, estado)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $d['requerimiento_id'],
                    $reportadoPor,
                    $d['asignado_a'],
                    $d['titulo'],
                    $d['descripcion'],
                    $d['severidad'],
                    'abierta',
                ]
            );
            $id = (int)$pdo->lastInsertId();

            historial(
                'registrar_incidencia',
                (int)$d['requerimiento_id'],
                'incidencia',
                null,
                $d['titulo'],
                'Incidencia de severidad ' . label(SEVERIDADES, $d['severidad']) . ' reportada en ' . $req['codigo'] . '.',
                'usuario',
                $this->proyectoId
            );

            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Actualiza datos, severidad y (si $conAsignacion) asignado_a de una incidencia. */
    public function actualizar(int $id, array $d, bool $conAsignacion, array $actual, array $tecnicos = []): bool
    {
        $sets    = [];
        $params  = [];
        $cambios = [];

        if ($d['titulo'] !== $actual['titulo']) {
            $sets[]    = 'i.titulo = ?';
            $params[]  = $d['titulo'];
            $cambios[] = ['editar_incidencia', 'titulo', $actual['titulo'], $d['titulo'], 'Actualizó el título de la incidencia #' . $id];
        }
        if ($d['descripcion'] !== $actual['descripcion']) {
            $sets[]    = 'i.descripcion = ?';
            $params[]  = $d['descripcion'];
            $cambios[] = ['editar_incidencia', 'descripcion', null, null, $actual['titulo'] . ' — Actualizó la descripción'];
        }
        if ($d['severidad'] !== $actual['severidad']) {
            $sets[]    = 'i.severidad = ?';
            $params[]  = $d['severidad'];
            $cambios[] = ['editar_incidencia', 'severidad', $actual['severidad'], $d['severidad'], $actual['titulo'] . ' — Cambió la severidad'];
        }
        if ($conAsignacion) {
            $antAsig = $actual['asignado_a'] !== null ? (int)$actual['asignado_a'] : null;
            $nvoAsig = $d['asignado_a'] !== null ? (int)$d['asignado_a'] : null;
            if ($nvoAsig !== $antAsig) {
                $sets[]    = 'i.asignado_a = ?';
                $params[]  = $nvoAsig;
                $antNom    = $actual['asignado'] ?: 'Sin asignar';
                $nvoNom    = $nvoAsig !== null ? ($tecnicos[$nvoAsig] ?? 'Sin asignar') : 'Sin asignar';
                $cambios[] = ['asignar_incidencia', 'asignado_a', $antNom, $nvoNom, $actual['titulo'] . ' — ' . ($nvoAsig !== null ? "Asignada a $nvoNom" : 'Sin técnico asignado')];
            }
        }

        if (!$sets) {
            return false;
        }

        $params[] = $id;
        $params[] = $this->proyectoId;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE incidencias i
                   JOIN requerimientos q ON q.id = i.requerimiento_id
                    SET ' . implode(', ', $sets) . '
                  WHERE i.id = ? AND q.proyecto_id = ?',
                $params
            );
            foreach ($cambios as [$accion, $campo, $vAnt, $vNvo, $desc]) {
                historial($accion, (int)$actual['requerimiento_id'], $campo, $vAnt, $vNvo, $desc, 'usuario', $this->proyectoId);
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Asigna o quita técnico responsable de la incidencia. */
    public function asignar(int $id, ?int $asignadoA, array $actual, array $tecnicos): bool
    {
        $antAsig = $actual['asignado_a'] !== null ? (int)$actual['asignado_a'] : null;
        if ($asignadoA === $antAsig) {
            return false;
        }
        $antNom = $actual['asignado'] ?: 'Sin asignar';
        $nvoNom = $asignadoA !== null ? ($tecnicos[$asignadoA] ?? 'Sin asignar') : 'Sin asignar';
        $desc   = $actual['titulo'] . ' — ' . ($asignadoA !== null ? "Asignada a $nvoNom" : 'Se quitó la asignación');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE incidencias i
                   JOIN requerimientos q ON q.id = i.requerimiento_id
                    SET i.asignado_a = ?
                  WHERE i.id = ? AND q.proyecto_id = ?',
                [$asignadoA, $id, $this->proyectoId]
            );
            historial('asignar_incidencia', (int)$actual['requerimiento_id'], 'asignado_a', $antNom, $nvoNom, $desc, 'usuario', $this->proyectoId);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Cambia el estado de la incidencia (RN03) y gestiona fecha_resolucion. */
    public function cambiarEstado(int $id, string $nuevoEstado, ?string $nota, array $actual): void
    {
        $anterior = (string)$actual['estado'];
        $sets     = ['i.estado = ?'];
        $params   = [$nuevoEstado];

        if ($nuevoEstado === 'resuelta') {
            $sets[] = 'i.fecha_resolucion = NOW()';
        } elseif ($nuevoEstado === 'cerrada') {
            $sets[] = 'i.fecha_resolucion = COALESCE(i.fecha_resolucion, NOW())';
        } else {
            $sets[] = 'i.fecha_resolucion = NULL';
        }

        $params[]   = $id;
        $params[]   = $this->proyectoId;
        $accion     = $nuevoEstado === 'cerrada' ? 'cerrar_incidencia' : 'cambiar_estado_incidencia';
        $notaLimpia = trim((string)$nota);
        $desc       = $actual['titulo'] . ($notaLimpia !== '' ? ' — ' . $notaLimpia : '');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE incidencias i
                   JOIN requerimientos q ON q.id = i.requerimiento_id
                    SET ' . implode(', ', $sets) . '
                  WHERE i.id = ? AND q.proyecto_id = ?',
                $params
            );
            historial($accion, (int)$actual['requerimiento_id'], 'estado_incidencia', $anterior, $nuevoEstado, $desc, 'usuario', $this->proyectoId);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
