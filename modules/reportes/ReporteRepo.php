<?php
/**
 * Consultas de los reportes (CA05). El listado sale de RequerimientoRepo::listar() con los mismos
 * filtros que la pantalla; aquí se agregan los datos vinculados (avances, evidencias, riesgos)
 * y el registro de cada exportación en la tabla reportes.
 */
final class ReporteRepo
{
    public function __construct(private int $proyectoId) {}

    /** Placeholders "?,?,?" para una lista de ids. */
    private static function in(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /** [req_id => [avances, evidencias, riesgos_abiertos, ultimo_avance]] */
    public function resumenPorRequerimiento(array $ids): array
    {
        if (!$ids) return [];
        $rows = db_all(
            "SELECT r.id,
                    (SELECT COUNT(*) FROM avances a WHERE a.requerimiento_id = r.id) AS avances,
                    (SELECT MAX(a.fecha_registro) FROM avances a WHERE a.requerimiento_id = r.id) AS ultimo_avance,
                    (SELECT COUNT(*) FROM evidencias e WHERE e.requerimiento_id = r.id) AS evidencias,
                    (SELECT COUNT(*) FROM riesgos ri WHERE ri.requerimiento_id = r.id AND ri.estado IN ('identificado','en_tratamiento')) AS riesgos_abiertos
               FROM requerimientos r
              WHERE r.proyecto_id = ? AND r.id IN (" . self::in($ids) . ')',
            array_merge([$this->proyectoId], $ids)
        );
        return array_column($rows, null, 'id');
    }

    public function avances(array $ids): array
    {
        if (!$ids) return [];
        return db_all(
            "SELECT r.codigo, a.id, a.fecha_registro, CONCAT(u.nombres, ' ', u.apellidos) AS usuario,
                    a.porcentaje_anterior, a.porcentaje_nuevo, a.descripcion,
                    (SELECT COUNT(*) FROM evidencias e WHERE e.avance_id = a.id) AS evidencias
               FROM avances a
               JOIN requerimientos r ON r.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE r.proyecto_id = ? AND r.id IN (" . self::in($ids) . ')
              ORDER BY r.codigo, a.fecha_registro',
            array_merge([$this->proyectoId], $ids)
        );
    }

    public function evidencias(array $ids): array
    {
        if (!$ids) return [];
        return db_all(
            "SELECT r.codigo, e.avance_id, a.fecha_registro AS fecha_avance, e.nombre_archivo, e.tipo_archivo,
                    e.tamano_bytes, e.estado_validacion, e.creado_en, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM evidencias e
               JOIN requerimientos r ON r.id = e.requerimiento_id
               LEFT JOIN avances a ON a.id = e.avance_id
               JOIN usuarios u ON u.id = e.usuario_id
              WHERE r.proyecto_id = ? AND r.id IN (" . self::in($ids) . ')
              ORDER BY r.codigo, e.creado_en',
            array_merge([$this->proyectoId], $ids)
        );
    }

    public function riesgos(array $ids): array
    {
        if (!$ids) return [];
        return db_all(
            'SELECT r.codigo, ri.titulo, ri.nivel, ri.probabilidad, ri.origen, ri.regla_detectada, ri.estado,
                    ri.medida_mitigacion, ri.fecha_identificacion, ri.fecha_cierre
               FROM riesgos ri
               JOIN requerimientos r ON r.id = ri.requerimiento_id
              WHERE r.proyecto_id = ? AND r.id IN (' . self::in($ids) . ")
              ORDER BY r.codigo, FIELD(ri.nivel,'critico','alto','medio','bajo')",
            array_merge([$this->proyectoId], $ids)
        );
    }

    /** Registra la exportación en la tabla reportes (trazabilidad). */
    public function registrar(string $titulo, array $filtros, string $archivo, int $usuarioId): void
    {
        db_exec(
            "INSERT INTO reportes (proyecto_id, usuario_id, tipo_reporte, titulo, filtros, nombre_archivo, formato, estado)
             VALUES (?, ?, 'seguimiento_requerimientos', ?, ?, ?, 'excel', 'generado')",
            [$this->proyectoId, $usuarioId, $titulo, json_encode($filtros, JSON_UNESCAPED_UNICODE), $archivo]
        );
    }

    /** Últimas exportaciones del proyecto. */
    public function historial(int $limite = 20): array
    {
        return db_all(
            "SELECT rp.titulo, rp.filtros, rp.nombre_archivo, rp.formato, rp.fecha_generacion,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM reportes rp JOIN usuarios u ON u.id = rp.usuario_id
              WHERE rp.proyecto_id = ?
              ORDER BY rp.fecha_generacion DESC, rp.id DESC
              LIMIT " . max(1, min(100, $limite)),
            [$this->proyectoId]
        );
    }

    /** Texto legible de los filtros aplicados (encabezado del Excel y la pantalla). */
    public static function describirFiltros(array $f, array $responsables): string
    {
        $p = [];
        if ($f['q'] !== '') $p[] = 'Texto: "' . $f['q'] . '"';
        if ($f['estado'] !== '') $p[] = 'Estado: ' . label(ESTADOS_REQ, $f['estado']);
        if ($f['prioridad'] !== '') $p[] = 'Prioridad: ' . label(PRIORIDADES, $f['prioridad']);
        if ($f['responsable'] === 'sin') $p[] = 'Responsable: sin asignar';
        elseif ($f['responsable'] !== '') $p[] = 'Responsable: ' . ($responsables[$f['responsable']] ?? $f['responsable']);
        if ($f['abiertos']) $p[] = 'Solo abiertos';
        if ($f['desde'] || $f['hasta']) {
            $p[] = 'Fecha objetivo: ' . ($f['desde'] ? fmt_fecha($f['desde']) : '…') . ' – ' . ($f['hasta'] ? fmt_fecha($f['hasta']) : '…');
        }
        return $p ? implode(' · ', $p) : 'Sin filtros (todos los requerimientos)';
    }
}
