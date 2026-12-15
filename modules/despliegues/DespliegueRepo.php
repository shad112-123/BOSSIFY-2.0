<?php
/**
 * Consultas y reglas de despliegues con snapshot histórico y comparación antes/después (RN03).
 * Todas las consultas filtran por proyecto y usan sentencias preparadas.
 */
final class DespliegueRepo
{
    public function __construct(private int $proyectoId) {}

    /**
     * Listado de despliegues del proyecto con cantidad de requerimientos en snapshot y avance medio.
     * Filtros opcionales: q, estado, responsable, desde, hasta (sobre fecha_despliegue).
     */
    public function listar(array $f = []): array
    {
        $where  = ['d.proyecto_id = ?'];
        $params = [$this->proyectoId];

        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = '(d.codigo_version LIKE ? OR d.descripcion LIKE ? OR d.observaciones LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (!empty($f['estado'])) {
            $where[] = 'd.estado = ?';
            $params[] = $f['estado'];
        }
        if (!empty($f['responsable'])) {
            $where[] = 'd.responsable_id = ?';
            $params[] = (int)$f['responsable'];
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(d.fecha_despliegue) >= ?';
            $params[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(d.fecha_despliegue) <= ?';
            $params[] = $f['hasta'];
        }

        return db_all(
            "SELECT d.id, d.codigo_version, d.descripcion, d.fecha_despliegue, d.estado, d.creado_en,
                    CONCAT(u.nombres, ' ', u.apellidos) AS responsable,
                    (SELECT COUNT(*) FROM despliegue_requerimientos dr WHERE dr.despliegue_id = d.id) AS total_snapshot,
                    (SELECT COALESCE(AVG(dr.porcentaje_capturado), 0) FROM despliegue_requerimientos dr WHERE dr.despliegue_id = d.id) AS avance_promedio
               FROM despliegues d
               JOIN usuarios u ON u.id = d.responsable_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY d.fecha_despliegue DESC, d.id DESC",
            $params
        );
    }

    /** Detalle de un despliegue del proyecto; null si no existe. */
    public function buscar(int $id): ?array
    {
        return db_one(
            "SELECT d.*,
                    CONCAT(u.nombres, ' ', u.apellidos) AS responsable
               FROM despliegues d
               JOIN usuarios u ON u.id = d.responsable_id
              WHERE d.id = ? AND d.proyecto_id = ?",
            [$id, $this->proyectoId]
        );
    }

    /** Comparación entre el snapshot del despliegue y el estado actual de los requerimientos. */
    public function compararConActual(int $despliegueId): array
    {
        return db_all(
            "SELECT q.id AS requerimiento_id, q.codigo, q.titulo, q.prioridad,
                    dr.estado_capturado AS estado_antes, dr.porcentaje_capturado AS avance_antes, dr.observacion,
                    q.estado AS estado_despues, q.porcentaje_avance AS avance_despues,
                    ROUND(q.porcentaje_avance - dr.porcentaje_capturado, 2) AS delta
               FROM despliegue_requerimientos dr
               JOIN despliegues d ON d.id = dr.despliegue_id
               JOIN requerimientos q ON q.id = dr.requerimiento_id
              WHERE dr.despliegue_id = ? AND d.proyecto_id = ?
              ORDER BY q.codigo",
            [$despliegueId, $this->proyectoId]
        );
    }

    /** Comparación entre dos despliegues del proyecto (base = anterior, actual = despliegue visto). */
    public function compararConDespliegue(int $despliegueId, int $otroId): array
    {
        return db_all(
            "SELECT q.id AS requerimiento_id, q.codigo, q.titulo, q.prioridad,
                    dr2.estado_capturado AS estado_antes, COALESCE(dr2.porcentaje_capturado, 0) AS avance_antes,
                    dr1.estado_capturado AS estado_despues, dr1.porcentaje_capturado AS avance_despues,
                    dr1.observacion,
                    ROUND(dr1.porcentaje_capturado - COALESCE(dr2.porcentaje_capturado, 0), 2) AS delta
               FROM despliegue_requerimientos dr1
               JOIN despliegues d1 ON d1.id = dr1.despliegue_id
               JOIN requerimientos q ON q.id = dr1.requerimiento_id
               LEFT JOIN despliegue_requerimientos dr2 ON dr2.despliegue_id = ? AND dr2.requerimiento_id = dr1.requerimiento_id
              WHERE dr1.despliegue_id = ? AND d1.proyecto_id = ?
              ORDER BY q.codigo",
            [$otroId, $despliegueId, $this->proyectoId]
        );
    }

    /** Requerimientos del proyecto que no estaban incluidos en este snapshot (creados después o no seleccionados). */
    public function nuevosFueraDeSnapshot(int $despliegueId): array
    {
        return db_all(
            "SELECT q.id, q.codigo, q.titulo, q.prioridad, q.estado, q.porcentaje_avance, q.creado_en
               FROM requerimientos q
              WHERE q.proyecto_id = ?
                AND q.id NOT IN (SELECT requerimiento_id FROM despliegue_requerimientos WHERE despliegue_id = ?)
              ORDER BY q.codigo",
            [$this->proyectoId, $despliegueId]
        );
    }

    /** Otros despliegues del proyecto para selector de comparación: [id => codigo_version]. */
    public function otrosDespliegues(int $excluirId): array
    {
        $rows = db_all(
            'SELECT id, codigo_version, fecha_despliegue
               FROM despliegues
              WHERE proyecto_id = ? AND id <> ?
              ORDER BY fecha_despliegue DESC, id DESC',
            [$this->proyectoId, $excluirId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['id']] = $r['codigo_version'] . ' (' . fmt_fecha($r['fecha_despliegue']) . ')';
        }
        return $out;
    }

    /** Historial de eventos de despliegues del proyecto. */
    public function historial(int $limite = 20): array
    {
        return db_all(
            "SELECT h.accion, h.campo_modificado, h.valor_anterior, h.valor_nuevo, h.descripcion, h.fecha_registro,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM historial_cambios h
               LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.proyecto_id = ? AND h.accion LIKE '%despliegue%'
              ORDER BY h.fecha_registro DESC, h.id DESC
              LIMIT $limite",
            [$this->proyectoId]
        );
    }

    /** Responsables con despliegues registrados (para filtro): [id => nombre]. */
    public function responsables(): array
    {
        $rows = db_all(
            "SELECT DISTINCT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM despliegues d JOIN usuarios u ON u.id = d.responsable_id
              WHERE d.proyecto_id = ?
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }

    /** Usuarios técnicos o administradores del proyecto elegibles como responsables del despliegue. */
    public function responsablesElegibles(): array
    {
        $rows = db_all(
            "SELECT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM usuarios u
               JOIN roles ro ON ro.id = u.rol_id
               JOIN proyecto_usuarios pu ON pu.usuario_id = u.id
              WHERE pu.proyecto_id = ? AND ro.nombre IN ('tecnico','administrador') AND u.estado = 'activo'
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }

    /** Comprueba si el código de versión ya existe en el proyecto (opcionalmente excluyendo un id). */
    public function existeVersion(string $version, ?int $excluirId = null): bool
    {
        $sql    = 'SELECT id FROM despliegues WHERE proyecto_id = ? AND codigo_version = ?';
        $params = [$this->proyectoId, $version];
        if ($excluirId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excluirId;
        }
        return (bool)db_value($sql . ' LIMIT 1', $params);
    }

    /** Quién puede editar/gestionar un despliegue: administrador y técnico (despliegue.registrar). */
    public static function puedeGestionar(?string $rol): bool
    {
        return in_array($rol, ['administrador', 'tecnico'], true);
    }

    /**
     * Registra un despliegue y captura automáticamente el snapshot de todos los requerimientos
     * actuales del proyecto en despliegue_requerimientos, registrando trazabilidad en historial_cambios.
     */
    public function crear(array $d, int $usuarioId): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'INSERT INTO despliegues
                    (proyecto_id, codigo_version, descripcion, responsable_id, fecha_despliegue, estado, observaciones)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $this->proyectoId,
                    $d['codigo_version'],
                    $d['descripcion'],
                    $d['responsable_id'],
                    $d['fecha_despliegue'],
                    $d['estado'],
                    $d['observaciones'],
                ]
            );
            $despliegueId = (int)$pdo->lastInsertId();

            // Capturar snapshot histórico de todos los requerimientos actuales del proyecto
            db_exec(
                'INSERT INTO despliegue_requerimientos (despliegue_id, requerimiento_id, porcentaje_capturado, estado_capturado)
                 SELECT ?, id, porcentaje_avance, estado
                   FROM requerimientos
                  WHERE proyecto_id = ?',
                [$despliegueId, $this->proyectoId]
            );
            $nSnap = (int)db_value('SELECT COUNT(*) FROM despliegue_requerimientos WHERE despliegue_id = ?', [$despliegueId]);

            historial(
                'registrar_despliegue',
                null,
                'despliegue',
                null,
                $d['codigo_version'],
                'Despliegue ' . $d['codigo_version'] . ' (' . label(ESTADOS_DESPLIEGUE, $d['estado']) . ') con snapshot de ' . $nSnap . ' requerimiento(s).',
                'usuario',
                $this->proyectoId
            );

            $pdo->commit();
            return $despliegueId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Actualiza los datos de un despliegue sin alterar su snapshot histórico. */
    public function actualizar(int $id, array $d, array $actual): bool
    {
        $sets    = [];
        $params  = [];
        $cambios = [];

        $campos = [
            'codigo_version'   => [$d['codigo_version'], 'Cambió el código de versión', true],
            'descripcion'      => [$d['descripcion'], 'Actualizó la descripción del despliegue', false],
            'responsable_id'   => [$d['responsable_id'], 'Cambió el responsable del despliegue', false],
            'fecha_despliegue' => [$d['fecha_despliegue'], 'Actualizó la fecha de despliegue', true],
            'observaciones'    => [$d['observaciones'], 'Actualizó las observaciones del despliegue', false],
        ];

        foreach ($campos as $col => [$nuevo, $desc, $conValores]) {
            $ant = $actual[$col] ?? null;
            $antNorm = $ant === '' ? null : (is_int($nuevo) ? (int)$ant : $ant);
            if ($nuevo !== $antNorm) {
                $sets[]    = "$col = ?";
                $params[]  = $nuevo;
                $cambios[] = ['editar_despliegue', $col, $conValores ? $antNorm : null, $conValores ? $nuevo : null, $actual['codigo_version'] . ' — ' . $desc];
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
                'UPDATE despliegues SET ' . implode(', ', $sets) . ' WHERE id = ? AND proyecto_id = ?',
                $params
            );
            foreach ($cambios as [$accion, $campo, $vAnt, $vNvo, $desc]) {
                historial($accion, null, $campo, $vAnt, $vNvo, $desc, 'usuario', $this->proyectoId);
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Cambia el estado de un despliegue (RN03: nunca se borra) y registra trazabilidad. */
    public function cambiarEstado(int $id, string $nuevoEstado, ?string $nota, array $actual): void
    {
        $anterior = (string)$actual['estado'];
        if ($nuevoEstado === $anterior) {
            return;
        }
        $notaLimpia = trim((string)$nota);
        $desc = $actual['codigo_version'] . ($notaLimpia !== '' ? ' — ' . $notaLimpia : '');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE despliegues SET estado = ? WHERE id = ? AND proyecto_id = ?',
                [$nuevoEstado, $id, $this->proyectoId]
            );
            historial(
                'cambiar_estado_despliegue',
                null,
                'estado_despliegue',
                $anterior,
                $nuevoEstado,
                $desc,
                'usuario',
                $this->proyectoId
            );
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
