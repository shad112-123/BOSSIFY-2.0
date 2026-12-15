<?php
/**
 * Consultas de avances (RN01, RN02, RN03). Todas filtran por proyecto y usan sentencias preparadas.
 */
final class AvanceRepo
{
    public function __construct(private int $proyectoId) {}

    /**
     * Listado de avances del proyecto con requerimiento, autor y cantidad de evidencias.
     * Filtros opcionales: q, requerimiento, usuario, desde, hasta (sobre fecha_registro).
     */
    public function listar(array $f = []): array
    {
        $where  = ['r.proyecto_id = ?'];
        $params = [$this->proyectoId];

        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = '(a.descripcion LIKE ? OR r.codigo LIKE ? OR r.titulo LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (!empty($f['requerimiento'])) {
            $where[] = 'a.requerimiento_id = ?';
            $params[] = (int)$f['requerimiento'];
        }
        if (!empty($f['usuario'])) {
            $where[] = 'a.usuario_id = ?';
            $params[] = (int)$f['usuario'];
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(a.fecha_registro) >= ?';
            $params[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(a.fecha_registro) <= ?';
            $params[] = $f['hasta'];
        }

        return db_all(
            "SELECT a.id, a.requerimiento_id, a.usuario_id, a.descripcion,
                    a.porcentaje_anterior, a.porcentaje_nuevo, a.fecha_registro,
                    r.codigo AS req_codigo, r.titulo AS req_titulo, r.estado AS req_estado,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario,
                    (SELECT COUNT(*) FROM evidencias ev WHERE ev.avance_id = a.id) AS total_evidencias
               FROM avances a
               JOIN requerimientos r ON r.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY a.fecha_registro DESC, a.id DESC",
            $params
        );
    }

    /** Detalle de un avance del proyecto; null si no existe. */
    public function buscar(int $id): ?array
    {
        return db_one(
            "SELECT a.*,
                    r.codigo AS req_codigo, r.titulo AS req_titulo, r.estado AS req_estado,
                    r.prioridad AS req_prioridad, r.porcentaje_avance AS req_avance,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM avances a
               JOIN requerimientos r ON r.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE a.id = ? AND r.proyecto_id = ?",
            [$id, $this->proyectoId]
        );
    }

    /** Evidencias asociadas a un avance del proyecto. */
    public function evidencias(int $avanceId): array
    {
        return db_all(
            "SELECT e.*,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario,
                    CONCAT(v.nombres, ' ', v.apellidos) AS validador
               FROM evidencias e
               JOIN requerimientos r ON r.id = e.requerimiento_id
               JOIN usuarios u ON u.id = e.usuario_id
               LEFT JOIN usuarios v ON v.id = e.validado_por
              WHERE e.avance_id = ? AND r.proyecto_id = ?
              ORDER BY e.creado_en DESC, e.id DESC",
            [$avanceId, $this->proyectoId]
        );
    }

    /** Historial del requerimiento al que pertenece el avance. */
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

    /** Requerimientos del proyecto disponibles para filtrar o registrar avances. */
    public function requerimientos(bool $soloAbiertos = false): array
    {
        $extra = $soloAbiertos ? " AND estado <> 'cerrado'" : '';
        return db_all(
            "SELECT id, codigo, titulo, estado, porcentaje_avance
               FROM requerimientos
              WHERE proyecto_id = ?$extra
              ORDER BY codigo",
            [$this->proyectoId]
        );
    }

    /** Usuarios que han registrado avances en el proyecto: [id => nombre]. */
    public function autores(): array
    {
        $rows = db_all(
            "SELECT DISTINCT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM avances a
               JOIN requerimientos r ON r.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE r.proyecto_id = ?
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }

    /**
     * Reglas de edición de la descripción de un avance:
     * - Administrador: siempre.
     * - Técnico: solo los suyos mientras el requerimiento no esté cerrado.
     * - IBR / Gerencia: nunca.
     */
    public static function puedeEditar(array $avance, ?string $rol, ?int $usuarioId): bool
    {
        if ($rol === 'administrador') {
            return true;
        }
        if ($rol === 'tecnico') {
            return ($avance['req_estado'] ?? '') !== 'cerrado'
                && (int)($avance['usuario_id'] ?? 0) === (int)$usuarioId;
        }
        return false;
    }

    /**
     * Registra un avance (RN01, RN02), actualiza el porcentaje del requerimiento,
     * opcionalmente guarda evidencias adjuntas y registra trazabilidad en historial_cambios.
     * Si el requerimiento estaba pendiente y el avance > 0, pasa automáticamente a en_progreso.
     */
    public function crear(int $reqId, float $porcentajeNuevo, string $descripcion, int $usuarioId, array $archivos = []): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $req = db_one(
                'SELECT id, codigo, estado, porcentaje_avance
                   FROM requerimientos
                  WHERE id = ? AND proyecto_id = ?
                  FOR UPDATE',
                [$reqId, $this->proyectoId]
            );
            if (!$req) {
                throw new RuntimeException('El requerimiento seleccionado no pertenece al proyecto activo.');
            }
            if ($req['estado'] === 'cerrado' && user_rol() !== 'administrador') {
                throw new RuntimeException('No se pueden registrar avances en un requerimiento cerrado.');
            }

            $pctAnterior = (float)$req['porcentaje_avance'];
            $pctNuevo    = round(max(0.0, min(100.0, $porcentajeNuevo)), 2);

            db_exec(
                'INSERT INTO avances (requerimiento_id, usuario_id, descripcion, porcentaje_anterior, porcentaje_nuevo)
                 VALUES (?, ?, ?, ?, ?)',
                [$reqId, $usuarioId, $descripcion, $pctAnterior, $pctNuevo]
            );
            $avanceId = (int)$pdo->lastInsertId();

            $cambioEstado = $req['estado'] === 'pendiente' && $pctNuevo > 0;
            if ($cambioEstado) {
                db_exec(
                    'UPDATE requerimientos SET porcentaje_avance = ?, estado = ? WHERE id = ? AND proyecto_id = ?',
                    [$pctNuevo, 'en_progreso', $reqId, $this->proyectoId]
                );
            } else {
                db_exec(
                    'UPDATE requerimientos SET porcentaje_avance = ? WHERE id = ? AND proyecto_id = ?',
                    [$pctNuevo, $reqId, $this->proyectoId]
                );
            }

            historial(
                'registrar_avance',
                $reqId,
                'porcentaje_avance',
                fmt_pct($pctAnterior),
                fmt_pct($pctNuevo),
                $descripcion,
                'usuario',
                $this->proyectoId
            );

            if ($cambioEstado) {
                historial(
                    'cambiar_estado',
                    $reqId,
                    'estado',
                    'pendiente',
                    'en_progreso',
                    'Iniciado automáticamente al registrar el primer avance.',
                    'usuario',
                    $this->proyectoId
                );
            }

            foreach ($archivos as $info) {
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
                        'Adjunto al avance #' . $avanceId,
                    ]
                );
                historial(
                    'subir_evidencia',
                    $reqId,
                    'evidencia',
                    null,
                    $info['nombre_archivo'],
                    'Evidencia adjunta al avance #' . $avanceId,
                    'usuario',
                    $this->proyectoId
                );
            }

            $pdo->commit();
            return $avanceId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Actualiza la descripción de un avance sin alterar los porcentajes históricos. */
    public function actualizarDescripcion(int $id, string $descripcion, array $actual): bool
    {
        if ($descripcion === (string)$actual['descripcion']) {
            return false;
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE avances a
                   JOIN requerimientos r ON r.id = a.requerimiento_id
                    SET a.descripcion = ?
                  WHERE a.id = ? AND r.proyecto_id = ?',
                [$descripcion, $id, $this->proyectoId]
            );
            historial(
                'editar_avance',
                (int)$actual['requerimiento_id'],
                'avance',
                null,
                null,
                'Actualizó la descripción del avance #' . $id,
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
}
