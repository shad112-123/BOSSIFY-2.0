<?php
/**
 * Consultas de evidencias (RF01, RN03). Todas filtran por proyecto y usan sentencias preparadas.
 */
final class EvidenciaRepo
{
    public const TIPOS = [
        'imagen'    => ['Imagen',    'bi-image',             'accent'],
        'video'     => ['Video',     'bi-film',              'violet'],
        'pdf'       => ['PDF',       'bi-file-earmark-pdf',  'danger'],
        'documento' => ['Documento', 'bi-file-earmark-text', 'blue'],
        'otro'      => ['Otro',      'bi-file-earmark',      'neutral'],
    ];

    public function __construct(private int $proyectoId) {}

    /**
     * Listado de evidencias del proyecto con filtros opcionales:
     * q, requerimiento, tipo, estado, desde, hasta (sobre creado_en).
     */
    public function listar(array $f = []): array
    {
        $where  = ['r.proyecto_id = ?'];
        $params = [$this->proyectoId];

        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = '(e.nombre_archivo LIKE ? OR e.descripcion LIKE ? OR r.codigo LIKE ? OR r.titulo LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($f['requerimiento'])) {
            $where[] = 'e.requerimiento_id = ?';
            $params[] = (int)$f['requerimiento'];
        }
        if (!empty($f['tipo'])) {
            $where[] = 'e.tipo_archivo = ?';
            $params[] = $f['tipo'];
        }
        if (!empty($f['estado'])) {
            $where[] = 'e.estado_validacion = ?';
            $params[] = $f['estado'];
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(e.creado_en) >= ?';
            $params[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(e.creado_en) <= ?';
            $params[] = $f['hasta'];
        }

        return db_all(
            "SELECT e.id, e.requerimiento_id, e.avance_id, e.nombre_archivo, e.tipo_archivo,
                    e.mime_type, e.tamano_bytes, e.descripcion, e.estado_validacion,
                    e.fecha_validacion, e.creado_en,
                    r.codigo AS req_codigo, r.titulo AS req_titulo,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario,
                    CONCAT(v.nombres, ' ', v.apellidos) AS validador
               FROM evidencias e
               JOIN requerimientos r ON r.id = e.requerimiento_id
               JOIN usuarios u ON u.id = e.usuario_id
               LEFT JOIN usuarios v ON v.id = e.validado_por
              WHERE " . implode(' AND ', $where) . "
              ORDER BY e.creado_en DESC, e.id DESC",
            $params
        );
    }

    /** Detalle de una evidencia del proyecto; null si no existe. */
    public function buscar(int $id): ?array
    {
        return db_one(
            "SELECT e.*,
                    r.codigo AS req_codigo, r.titulo AS req_titulo, r.estado AS req_estado,
                    a.porcentaje_anterior AS avance_pct_ant, a.porcentaje_nuevo AS avance_pct_nvo,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario,
                    CONCAT(v.nombres, ' ', v.apellidos) AS validador
               FROM evidencias e
               JOIN requerimientos r ON r.id = e.requerimiento_id
               JOIN usuarios u ON u.id = e.usuario_id
               LEFT JOIN avances a ON a.id = e.avance_id
               LEFT JOIN usuarios v ON v.id = e.validado_por
              WHERE e.id = ? AND r.proyecto_id = ?",
            [$id, $this->proyectoId]
        );
    }

    /** Historial del requerimiento vinculado. */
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

    /** Requerimientos del proyecto para selector/filtro. */
    public function requerimientos(bool $soloAbiertos = false): array
    {
        $extra = $soloAbiertos ? " AND estado <> 'cerrado'" : '';
        return db_all(
            "SELECT id, codigo, titulo, estado
               FROM requerimientos
              WHERE proyecto_id = ?$extra
              ORDER BY codigo",
            [$this->proyectoId]
        );
    }

    /** Avances recientes del proyecto (opcionalmente de un requerimiento) para vincular al subir evidencia. */
    public function avances(?int $reqId = null): array
    {
        $sql = "SELECT a.id, a.requerimiento_id, a.porcentaje_nuevo, a.fecha_registro, r.codigo AS req_codigo
                  FROM avances a
                  JOIN requerimientos r ON r.id = a.requerimiento_id
                 WHERE r.proyecto_id = ?";
        $params = [$this->proyectoId];
        if ($reqId !== null) {
            $sql .= ' AND a.requerimiento_id = ?';
            $params[] = $reqId;
        }
        $sql .= ' ORDER BY a.fecha_registro DESC, a.id DESC LIMIT 60';
        return db_all($sql, $params);
    }

    /** Quién puede editar la descripción de una evidencia (admin siempre; autor si no está cerrada/aprobada). */
    public static function puedeEditar(array $ev, ?string $rol, ?int $usuarioId): bool
    {
        if ($rol === 'administrador') {
            return true;
        }
        if (in_array($rol, ['ibr', 'tecnico'], true)) {
            return ($ev['req_estado'] ?? '') !== 'cerrado'
                && (int)($ev['usuario_id'] ?? 0) === (int)$usuarioId;
        }
        return false;
    }

    /** Registra una evidencia nueva ya guardada en disco por upload_guardar() y la audita en historial. */
    public function crear(int $reqId, ?int $avanceId, ?string $descripcion, array $info, int $usuarioId): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $req = db_one(
                'SELECT id, codigo, estado FROM requerimientos WHERE id = ? AND proyecto_id = ?',
                [$reqId, $this->proyectoId]
            );
            if (!$req) {
                throw new RuntimeException('El requerimiento no pertenece al proyecto activo.');
            }
            if ($req['estado'] === 'cerrado' && user_rol() !== 'administrador') {
                throw new RuntimeException('No se pueden subir evidencias a un requerimiento cerrado.');
            }
            if ($avanceId !== null) {
                $av = db_value(
                    'SELECT id FROM avances WHERE id = ? AND requerimiento_id = ?',
                    [$avanceId, $reqId]
                );
                if (!$av) {
                    $avanceId = null;
                }
            }

            db_exec(
                'INSERT INTO evidencias
                    (requerimiento_id, avance_id, usuario_id, nombre_archivo, nombre_almacenado,
                     ruta_archivo, tipo_archivo, mime_type, tamano_bytes, descripcion)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $reqId,
                    $avanceId,
                    $usuarioId,
                    $info['nombre_archivo'],
                    $info['nombre_almacenado'],
                    $info['ruta_archivo'],
                    $info['tipo_archivo'],
                    $info['mime_type'],
                    $info['tamano_bytes'],
                    $descripcion,
                ]
            );
            $id = (int)$pdo->lastInsertId();

            historial(
                'subir_evidencia',
                $reqId,
                'evidencia',
                null,
                $info['nombre_archivo'],
                $descripcion ?: 'Evidencia subida (' . $info['tipo_archivo'] . ')',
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

    /** Actualiza la descripción de una evidencia. */
    public function actualizarDescripcion(int $id, ?string $descripcion, array $actual): bool
    {
        $ant = $actual['descripcion'] === '' ? null : $actual['descripcion'];
        if ($descripcion === $ant) {
            return false;
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE evidencias e
                   JOIN requerimientos r ON r.id = e.requerimiento_id
                    SET e.descripcion = ?
                  WHERE e.id = ? AND r.proyecto_id = ?',
                [$descripcion, $id, $this->proyectoId]
            );
            historial(
                'editar_evidencia',
                (int)$actual['requerimiento_id'],
                'evidencia',
                null,
                $actual['nombre_archivo'],
                'Actualizó la descripción de la evidencia',
                'usuario',
                $this->proyectoId
            );
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Valida una evidencia (aprobada / rechazada / pendiente si admin la revierte) y registra historial. */
    public function validar(int $id, string $nuevoEstado, ?string $observacion, int $validadorId, array $actual): void
    {
        $anterior = (string)$actual['estado_validacion'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($nuevoEstado === 'pendiente') {
                db_exec(
                    'UPDATE evidencias e
                       JOIN requerimientos r ON r.id = e.requerimiento_id
                        SET e.estado_validacion = ?, e.validado_por = NULL, e.fecha_validacion = NULL
                      WHERE e.id = ? AND r.proyecto_id = ?',
                    ['pendiente', $id, $this->proyectoId]
                );
            } else {
                db_exec(
                    'UPDATE evidencias e
                       JOIN requerimientos r ON r.id = e.requerimiento_id
                        SET e.estado_validacion = ?, e.validado_por = ?, e.fecha_validacion = NOW()
                      WHERE e.id = ? AND r.proyecto_id = ?',
                    [$nuevoEstado, $validadorId, $id, $this->proyectoId]
                );
            }

            $nota = trim((string)$observacion);
            $desc = $actual['nombre_archivo'] . ($nota !== '' ? ' — ' . $nota : '');
            historial(
                'validar_evidencia',
                (int)$actual['requerimiento_id'],
                'estado_validacion',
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
