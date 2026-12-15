<?php
/**
 * Consultas del dashboard. Todas filtran por proyecto y usan sentencias preparadas.
 */
final class DashboardRepo
{
    /** Estados que cuentan como "terminado". */
    private const TERMINADOS = "('completado','cerrado')";

    public function __construct(private int $proyectoId) {}

    /** Indicadores principales y sus variaciones. */
    public function kpis(): array
    {
        $k = db_one(
            "SELECT COUNT(*) AS total,
                    COALESCE(AVG(porcentaje_avance), 0) AS promedio,
                    COALESCE(SUM(estado NOT IN " . self::TERMINADOS . "), 0) AS pendientes,
                    COALESCE(SUM(estado NOT IN " . self::TERMINADOS . " AND fecha_objetivo < CURDATE()), 0) AS vencidos,
                    COALESCE(SUM(creado_en >= NOW() - INTERVAL 7 DAY), 0) AS nuevos_7d
               FROM requerimientos WHERE proyecto_id = ?",
            [$this->proyectoId]
        );

        $k['en_riesgo'] = (int)db_value(
            "SELECT COUNT(DISTINCT r.requerimiento_id)
               FROM riesgos r JOIN requerimientos q ON q.id = r.requerimiento_id
              WHERE q.proyecto_id = ? AND r.estado IN ('identificado','en_tratamiento')",
            [$this->proyectoId]
        );
        $k['riesgos_7d'] = (int)db_value(
            "SELECT COUNT(*) FROM riesgos r JOIN requerimientos q ON q.id = r.requerimiento_id
              WHERE q.proyecto_id = ? AND r.fecha_identificacion >= NOW() - INTERVAL 7 DAY",
            [$this->proyectoId]
        );

        // Variación del avance desde el último despliegue, sobre los mismos requerimientos del snapshot
        $k['delta_despliegue'] = null;
        $k['version_ref'] = null;
        if ($d = $this->ultimoDespliegue()) {
            $v = db_one(
                "SELECT AVG(q.porcentaje_avance) AS ahora, AVG(dr.porcentaje_capturado) AS antes
                   FROM despliegue_requerimientos dr JOIN requerimientos q ON q.id = dr.requerimiento_id
                  WHERE dr.despliegue_id = ?",
                [$d['id']]
            );
            if ($v && $v['antes'] !== null) {
                $k['delta_despliegue'] = round((float)$v['ahora'] - (float)$v['antes'], 1);
                $k['version_ref'] = $d['codigo_version'];
            }
        }
        return $k;
    }

    /** [estado => cantidad] en el orden del catálogo. */
    public function porEstado(): array
    {
        $rows = db_all('SELECT estado, COUNT(*) AS n FROM requerimientos WHERE proyecto_id = ? GROUP BY estado', [$this->proyectoId]);
        $out = array_fill_keys(array_keys(ESTADOS_REQ), 0);
        foreach ($rows as $r) $out[$r['estado']] = (int)$r['n'];
        return $out;
    }

    /** [prioridad => [total, terminados]] en el orden del catálogo. */
    public function porPrioridad(): array
    {
        $rows = db_all(
            "SELECT prioridad, COUNT(*) AS n, SUM(estado IN " . self::TERMINADOS . ") AS t
               FROM requerimientos WHERE proyecto_id = ? GROUP BY prioridad",
            [$this->proyectoId]
        );
        $out = array_fill_keys(array_keys(PRIORIDADES), ['total' => 0, 'terminados' => 0]);
        foreach ($rows as $r) $out[$r['prioridad']] = ['total' => (int)$r['n'], 'terminados' => (int)$r['t']];
        return $out;
    }

    /** Mapa de calor: [prioridad][estado] => cantidad. */
    public function mapaCalor(): array
    {
        $rows = db_all(
            'SELECT prioridad, estado, COUNT(*) AS n FROM requerimientos WHERE proyecto_id = ? GROUP BY prioridad, estado',
            [$this->proyectoId]
        );
        $m = [];
        foreach (array_reverse(array_keys(PRIORIDADES)) as $p) {
            $m[$p] = array_fill_keys(array_keys(ESTADOS_REQ), 0);
        }
        foreach ($rows as $r) $m[$r['prioridad']][$r['estado']] = (int)$r['n'];
        return $m;
    }

    /** Avances registrados por día en los últimos $dias días (incluye días sin avances). */
    public function avancesPorDia(int $dias = 14): array
    {
        $rows = db_all(
            'SELECT DATE(a.fecha_registro) AS dia, COUNT(*) AS n,
                    SUM(a.porcentaje_nuevo - a.porcentaje_anterior) AS puntos
               FROM avances a JOIN requerimientos q ON q.id = a.requerimiento_id
              WHERE q.proyecto_id = ? AND a.fecha_registro >= CURDATE() - INTERVAL ? DAY
              GROUP BY DATE(a.fecha_registro)',
            [$this->proyectoId, $dias - 1]
        );
        $idx = array_column($rows, null, 'dia');
        $out = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i day"));
            $out[] = ['dia' => $d, 'n' => (int)($idx[$d]['n'] ?? 0), 'puntos' => (float)($idx[$d]['puntos'] ?? 0)];
        }
        return $out;
    }

    /**
     * Requerimientos abiertos con alguna señal de riesgo:
     * riesgo abierto, fecha objetivo vencida o incidencia crítica abierta.
     */
    public function enRiesgo(int $limite = 6): array
    {
        return db_all(
            "SELECT q.id, q.codigo, q.titulo, q.estado, q.prioridad, q.porcentaje_avance, q.fecha_objetivo,
                    (q.fecha_objetivo < CURDATE()) AS vencido,
                    COALESCE(r.abiertos, 0) AS riesgos_abiertos, r.max_nivel,
                    COALESCE(i.criticas, 0) AS incidencias_criticas
               FROM requerimientos q
               LEFT JOIN (
                    SELECT requerimiento_id, COUNT(*) AS abiertos,
                           MAX(FIELD(nivel, 'bajo','medio','alto','critico')) AS max_nivel
                      FROM riesgos WHERE estado IN ('identificado','en_tratamiento')
                     GROUP BY requerimiento_id
               ) r ON r.requerimiento_id = q.id
               LEFT JOIN (
                    SELECT requerimiento_id, COUNT(*) AS criticas
                      FROM incidencias WHERE severidad = 'critica' AND estado IN ('abierta','en_proceso')
                     GROUP BY requerimiento_id
               ) i ON i.requerimiento_id = q.id
              WHERE q.proyecto_id = ?
                AND q.estado NOT IN " . self::TERMINADOS . "
                AND (r.abiertos > 0 OR i.criticas > 0 OR q.fecha_objetivo < CURDATE())
              ORDER BY COALESCE(r.max_nivel, 0) DESC, i.criticas DESC, q.fecha_objetivo ASC
              LIMIT $limite",
            [$this->proyectoId]
        );
    }

    /** Últimos avances con su requerimiento y autor. */
    public function ultimosAvances(int $limite = 7): array
    {
        return db_all(
            "SELECT a.id, a.descripcion, a.porcentaje_anterior, a.porcentaje_nuevo, a.fecha_registro,
                    q.id AS req_id, q.codigo, q.titulo,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM avances a
               JOIN requerimientos q ON q.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE q.proyecto_id = ?
              ORDER BY a.fecha_registro DESC
              LIMIT $limite",
            [$this->proyectoId]
        );
    }

    /** Último despliegue ya realizado (no planificado a futuro), con tamaño del snapshot. */
    public function ultimoDespliegue(): ?array
    {
        static $cache = [];
        return $cache[$this->proyectoId] ??= db_one(
            "SELECT d.*, CONCAT(u.nombres, ' ', u.apellidos) AS responsable,
                    (SELECT COUNT(*) FROM despliegue_requerimientos dr WHERE dr.despliegue_id = d.id) AS snapshot,
                    (SELECT COUNT(*) FROM despliegues x WHERE x.proyecto_id = d.proyecto_id) AS total_despliegues
               FROM despliegues d JOIN usuarios u ON u.id = d.responsable_id
              WHERE d.proyecto_id = ? AND d.fecha_despliegue <= NOW()
              ORDER BY d.fecha_despliegue DESC LIMIT 1",
            [$this->proyectoId]
        );
    }

    /** Requerimientos abiertos hoy que ya existían en el último despliegue. */
    public function pendientesDesdeDespliegue(int $despliegueId): int
    {
        return (int)db_value(
            "SELECT COUNT(*) FROM despliegue_requerimientos dr JOIN requerimientos q ON q.id = dr.requerimiento_id
              WHERE dr.despliegue_id = ? AND q.estado NOT IN " . self::TERMINADOS,
            [$despliegueId]
        );
    }

    // =====================================================================
    // Vistas por rol
    // =====================================================================

    /** SELECT común de requerimientos con responsable (alias q). */
    private function selectReq(): string
    {
        return "SELECT q.id, q.codigo, q.titulo, q.estado, q.prioridad, q.porcentaje_avance, q.fecha_objetivo,
                       CONCAT(u.nombres, ' ', u.apellidos) AS responsable,
                       (q.estado NOT IN " . self::TERMINADOS . " AND q.fecha_objetivo < CURDATE()) AS vencido,
                       (SELECT MAX(a.fecha_registro) FROM avances a WHERE a.requerimiento_id = q.id) AS ultimo_avance
                  FROM requerimientos q LEFT JOIN usuarios u ON u.id = q.responsable_id";
    }

    /** Técnico: indicadores de su propio trabajo. */
    public function kpisTecnico(int $uid): array
    {
        $k = db_one(
            "SELECT COUNT(*) AS asignados,
                    COALESCE(SUM(estado NOT IN " . self::TERMINADOS . "), 0) AS abiertos,
                    COALESCE(SUM(estado NOT IN " . self::TERMINADOS . " AND fecha_objetivo < CURDATE()), 0) AS vencidos,
                    COALESCE(AVG(CASE WHEN estado NOT IN " . self::TERMINADOS . " THEN porcentaje_avance END), 0) AS promedio
               FROM requerimientos WHERE proyecto_id = ? AND responsable_id = ?",
            [$this->proyectoId, $uid]
        );
        $k['avances_7d'] = (int)db_value(
            'SELECT COUNT(*) FROM avances a JOIN requerimientos q ON q.id = a.requerimiento_id
              WHERE q.proyecto_id = ? AND a.usuario_id = ? AND a.fecha_registro >= NOW() - INTERVAL 7 DAY',
            [$this->proyectoId, $uid]
        );
        $k['incidencias'] = (int)db_value(
            "SELECT COUNT(*) FROM incidencias i JOIN requerimientos q ON q.id = i.requerimiento_id
              WHERE q.proyecto_id = ? AND i.asignado_a = ? AND i.estado IN ('abierta','en_proceso')",
            [$this->proyectoId, $uid]
        );
        return $k;
    }

    /** Técnico: sus requerimientos abiertos (vencidos y críticos primero). */
    public function asignadosA(int $uid): array
    {
        return db_all(
            $this->selectReq() . " WHERE q.proyecto_id = ? AND q.responsable_id = ? AND q.estado NOT IN " . self::TERMINADOS . "
              ORDER BY (q.fecha_objetivo < CURDATE()) DESC, FIELD(q.prioridad,'critica','alta','media','baja'), q.fecha_objetivo",
            [$this->proyectoId, $uid]
        );
    }

    /** Técnico: incidencias abiertas asignadas a él. */
    public function incidenciasDe(int $uid): array
    {
        return db_all(
            "SELECT i.id, i.titulo, i.severidad, i.estado, q.codigo
               FROM incidencias i JOIN requerimientos q ON q.id = i.requerimiento_id
              WHERE q.proyecto_id = ? AND i.asignado_a = ? AND i.estado IN ('abierta','en_proceso')
              ORDER BY FIELD(i.severidad,'critica','alta','media','baja'), i.creado_en",
            [$this->proyectoId, $uid]
        );
    }

    /** IBR: indicadores de lo que creó y de lo que espera su validación. */
    public function kpisIbr(int $uid): array
    {
        $k = db_one(
            "SELECT COALESCE(SUM(creado_por = ?), 0) AS mios,
                    COALESCE(SUM(creado_por = ? AND estado NOT IN " . self::TERMINADOS . "), 0) AS mios_abiertos,
                    COALESCE(SUM(estado = 'en_revision'), 0) AS en_revision,
                    COALESCE(SUM(estado = 'completado'), 0) AS por_cerrar
               FROM requerimientos WHERE proyecto_id = ?",
            [$uid, $uid, $this->proyectoId]
        );
        $k['evidencias_pendientes'] = (int)db_value(
            "SELECT COUNT(*) FROM evidencias e JOIN requerimientos q ON q.id = e.requerimiento_id
              WHERE q.proyecto_id = ? AND e.estado_validacion = 'pendiente'",
            [$this->proyectoId]
        );
        return $k;
    }

    /** IBR: requerimientos en revisión (conformidad) o completados (cierre). */
    public function porValidar(): array
    {
        return db_all(
            $this->selectReq() . " WHERE q.proyecto_id = ? AND q.estado IN ('en_revision','completado')
              ORDER BY FIELD(q.estado,'en_revision','completado'), q.fecha_objetivo",
            [$this->proyectoId]
        );
    }

    /** IBR: evidencias por validar. */
    public function evidenciasPendientes(int $limite = 8): array
    {
        return db_all(
            "SELECT e.id, e.nombre_archivo, e.tipo_archivo, e.creado_en, q.codigo, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM evidencias e JOIN requerimientos q ON q.id = e.requerimiento_id JOIN usuarios u ON u.id = e.usuario_id
              WHERE q.proyecto_id = ? AND e.estado_validacion = 'pendiente'
              ORDER BY e.creado_en LIMIT " . max(1, min(50, $limite)),
            [$this->proyectoId]
        );
    }

    /** IBR: los requerimientos que creó. */
    public function creadosPor(int $uid): array
    {
        return db_all(
            $this->selectReq() . " WHERE q.proyecto_id = ? AND q.creado_por = ?
              ORDER BY (q.estado IN " . self::TERMINADOS . "), FIELD(q.prioridad,'critica','alta','media','baja'), q.codigo",
            [$this->proyectoId, $uid]
        );
    }

    /** Administrador: usuarios por rol y estado, y últimos accesos. */
    public function usuarios(): array
    {
        $porRol = db_all(
            "SELECT r.nombre AS rol, COUNT(*) n, SUM(u.estado = 'activo') activos
               FROM usuarios u JOIN roles r ON r.id = u.rol_id GROUP BY r.nombre"
        );
        $ultimos = db_all(
            "SELECT CONCAT(u.nombres, ' ', u.apellidos) AS nombre, r.nombre AS rol, u.ultimo_acceso
               FROM usuarios u JOIN roles r ON r.id = u.rol_id
              WHERE u.ultimo_acceso IS NOT NULL ORDER BY u.ultimo_acceso DESC LIMIT 5"
        );
        return ['por_rol' => array_column($porRol, null, 'rol'), 'ultimos' => $ultimos,
                'inactivos' => (int)db_value("SELECT COUNT(*) FROM usuarios WHERE estado <> 'activo'")];
    }
}
