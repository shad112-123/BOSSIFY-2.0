<?php
/**
 * Herramientas del BOSS Copilot.
 *
 * Reglas:
 * - Cada herramienta tiene SQL FIJO con sentencias preparadas (core/db.php). El modelo nunca escribe SQL:
 *   solo elige una herramienta y le pasa parámetros, que aquí se validan contra listas cerradas.
 * - Todas filtran por el proyecto activo de la sesión.
 * - Cada herramienta exige un permiso de core/auth.php (PERMISOS); si el rol no lo tiene, no se ofrece ni se ejecuta.
 *
 * Cada ejecución devuelve:
 *   ok      bool    false si hubo un error de parámetros o de BD
 *   resumen string  frase corta (chips de la interfaz y modo sin conexión)
 *   datos   array   lo que recibe el modelo (compacto)
 *   reqs    array   requerimientos para pintar como tarjetas (id, codigo, titulo, estado, prioridad, ...)
 */
final class CopilotTools
{
    /** Estados que cuentan como terminados. */
    private const TERMINADOS = "('completado','cerrado')";

    /**
     * Herramienta => [permiso requerido, etiqueta para la interfaz, ícono].
     * Además de este permiso, toda herramienta exige copilot.usar (matriz de core/auth.php).
     */
    public const META = [
        'listar_requerimientos'                 => ['copilot.usar', 'Requerimientos',          'bi-kanban'],
        'pendientes_despues_ultimo_despliegue'  => ['despliegue.ver', 'Pendientes tras despliegue', 'bi-rocket-takeoff'],
        'resumen_avances'                       => ['copilot.usar', 'Resumen de avances',      'bi-graph-up-arrow'],
        'requerimientos_con_riesgo'             => ['riesgo.ver', 'Riesgos',                   'bi-shield-exclamation'],
        'buscar_evidencias'                     => ['evidencia.ver', 'Evidencias',             'bi-images'],
        'informe_ejecutivo'                     => ['copilot.informe', 'Informe ejecutivo',    'bi-clipboard-data'],
        'comparar_despliegues'                  => ['despliegue.ver', 'Comparar despliegues',  'bi-arrow-left-right'],
        'historial_requerimiento'               => ['copilot.usar', 'Historial',               'bi-clock-history'],
        'detalle_requerimiento'                 => ['copilot.usar', 'Detalle',                 'bi-file-text'],
        'listar_despliegues'                    => ['despliegue.ver', 'Despliegues',           'bi-list-ul'],
    ];

    private const MAX_FILAS = 40;

    public function __construct(private int $proyectoId) {}

    // =====================================================================
    // Definiciones para el modelo (formato OpenAI / Groq "tools")
    // =====================================================================

    public function definiciones(): array
    {
        $estados = array_keys(ESTADOS_REQ);
        $prios   = array_keys(PRIORIDADES);
        $fecha   = ['type' => 'string', 'description' => 'Fecha AAAA-MM-DD'];
        $codigo  = ['type' => 'string', 'description' => 'Ej. REQ-004'];

        $defs = [
            'listar_requerimientos' => [
                'Lista requerimientos (estado, prioridad, % avance, responsable, fecha objetivo). "Pendientes" = solo_abiertos.',
                [
                    'estado'        => ['type' => 'string', 'enum' => $estados],
                    'prioridad'     => ['type' => 'string', 'enum' => $prios],
                    'responsable'   => ['type' => 'string', 'description' => 'Nombre o apellido'],
                    'solo_abiertos' => ['type' => 'boolean', 'description' => 'No completados ni cerrados'],
                    'solo_vencidos' => ['type' => 'boolean', 'description' => 'Abiertos con fecha objetivo pasada'],
                    'texto'         => ['type' => 'string', 'description' => 'Texto a buscar'],
                ],
            ],
            'pendientes_despues_ultimo_despliegue' => [
                'Requerimientos aún abiertos tras el último despliegue (o la versión dada): % al desplegar vs. actual, y los creados después.',
                ['version' => ['type' => 'string', 'description' => 'Ej. v1.1.0; vacío = último']],
            ],
            'resumen_avances' => [
                'Avances registrados en un periodo: cantidad, puntos ganados, requerimientos y personas.',
                [
                    'periodo' => ['type' => 'string', 'enum' => ['hoy', 'semana', 'mes', 'rango'], 'description' => 'semana = 7 días, mes = 30 días'],
                    'desde'   => $fecha,
                    'hasta'   => $fecha,
                ],
            ],
            'requerimientos_con_riesgo' => [
                'Riesgos abiertos (manuales y automáticos) con nivel, más requerimientos vencidos e incidencias críticas.',
                [
                    'nivel_minimo'     => ['type' => 'string', 'enum' => array_keys(NIVELES_RIESGO)],
                    'origen'           => ['type' => 'string', 'enum' => ['manual', 'automatico', 'todos']],
                    'incluir_cerrados' => ['type' => 'boolean', 'description' => 'Incluir mitigados y cerrados'],
                ],
            ],
            'buscar_evidencias' => [
                'Evidencias (archivos) por requerimiento, tipo o fechas.',
                [
                    'codigo' => $codigo,
                    'tipo'   => ['type' => 'string', 'enum' => ['imagen', 'video', 'documento', 'pdf', 'otro']],
                    'desde'  => $fecha,
                    'hasta'  => $fecha,
                ],
            ],
            'informe_ejecutivo' => [
                'Informe ejecutivo: KPIs, avance promedio, críticos, riesgos, incidencias, próximos vencimientos, último despliegue.',
                [],
            ],
            'comparar_despliegues' => [
                'Compara dos despliegues (snapshot por requerimiento). Sin versiones = los dos últimos.',
                [
                    'version_a' => ['type' => 'string', 'description' => 'Ej. v1.0.0'],
                    'version_b' => ['type' => 'string', 'description' => 'Ej. v1.1.0'],
                ],
            ],
            'historial_requerimiento' => [
                'Historial de cambios y avances de un requerimiento.',
                ['codigo' => $codigo],
                ['codigo'],
            ],
            'detalle_requerimiento' => [
                'Ficha de un requerimiento: descripción, estado, avance, fechas, avances, riesgos, incidencias, evidencias.',
                ['codigo' => $codigo],
                ['codigo'],
            ],
            'listar_despliegues' => [
                'Despliegues del proyecto (versión, fecha, estado).',
                [],
            ],
        ];

        $out = [];
        foreach ($defs as $name => $d) {
            if (!$this->permitida($name)) continue;
            $params = ['type' => 'object', 'properties' => $d[1] ?: new stdClass()];
            if (!empty($d[2])) $params['required'] = $d[2];
            $out[] = ['type' => 'function', 'function' => ['name' => $name, 'description' => $d[0], 'parameters' => $params]];
        }
        return $out;
    }

    public function permitida(string $nombre): bool
    {
        return isset(self::META[$nombre]) && can('copilot.usar') && can(self::META[$nombre][0]);
    }

    /** Ejecuta una herramienta. Nunca lanza: los errores vuelven con ok=false. */
    public function ejecutar(string $nombre, array $args): array
    {
        if (!isset(self::META[$nombre]) || !method_exists($this, $nombre)) {
            return $this->error("La herramienta \"$nombre\" no existe.");
        }
        if (!$this->permitida($nombre)) {
            return $this->error('Tu rol no tiene permiso para esta consulta.');
        }
        try {
            return $this->$nombre($args);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        } catch (Throwable $e) {
            error_log('BOSSIFY copilot tool ' . $nombre . ': ' . $e->getMessage());
            return $this->error('No se pudo consultar la base de datos.');
        }
    }

    // =====================================================================
    // Herramientas
    // =====================================================================

    private function listar_requerimientos(array $a): array
    {
        $where  = ['r.proyecto_id = ?'];
        $params = [$this->proyectoId];
        $filtros = [];

        if (($e = $this->enumOpt($a, 'estado', array_keys(ESTADOS_REQ))) !== null) {
            $where[] = 'r.estado = ?'; $params[] = $e; $filtros['estado'] = $e;
        }
        if (($p = $this->enumOpt($a, 'prioridad', array_keys(PRIORIDADES))) !== null) {
            $where[] = 'r.prioridad = ?'; $params[] = $p; $filtros['prioridad'] = $p;
        }
        if (($resp = $this->texto($a, 'responsable', 60)) !== '') {
            $where[] = "CONCAT(u.nombres, ' ', u.apellidos) LIKE ?"; $params[] = '%' . $this->like($resp) . '%'; $filtros['responsable'] = $resp;
        }
        if (!empty($a['solo_abiertos'])) {
            $where[] = 'r.estado NOT IN ' . self::TERMINADOS; $filtros['solo_abiertos'] = true;
        }
        if (!empty($a['solo_vencidos'])) {
            $where[] = 'r.estado NOT IN ' . self::TERMINADOS . ' AND r.fecha_objetivo < CURDATE()'; $filtros['solo_vencidos'] = true;
        }
        if (($t = $this->texto($a, 'texto', 80)) !== '') {
            $like = '%' . $this->like($t) . '%';
            $where[] = '(r.codigo LIKE ? OR r.titulo LIKE ? OR r.descripcion LIKE ?)';
            array_push($params, $like, $like, $like); $filtros['texto'] = $t;
        }

        $rows = db_all(
            $this->selectReq() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY FIELD(r.prioridad,\'critica\',\'alta\',\'media\',\'baja\'), r.codigo',
            $params
        );
        $total = count($rows);
        $rows = array_slice($rows, 0, self::MAX_FILAS);

        return $this->ok(
            $total === 0 ? 'Sin requerimientos con esos filtros' : "$total requerimiento(s)",
            ['filtros' => $filtros ?: 'ninguno', 'total' => $total, 'requerimientos' => array_map([$this, 'reqParaModelo'], $rows)],
            $rows
        );
    }

    private function pendientes_despues_ultimo_despliegue(array $a): array
    {
        $dep = $this->despliegue($this->texto($a, 'version', 40) ?: null);
        if (!$dep) {
            return $this->ok('No hay despliegues registrados', ['despliegue' => null, 'mensaje' => 'El proyecto no tiene despliegues realizados.']);
        }

        // Estaban en el snapshot y siguen abiertos
        $siguen = db_all(
            $this->selectReq(', dr.porcentaje_capturado, dr.estado_capturado') . '
               JOIN despliegue_requerimientos dr ON dr.requerimiento_id = r.id AND dr.despliegue_id = ?
              WHERE r.proyecto_id = ? AND r.estado NOT IN ' . self::TERMINADOS . '
              ORDER BY FIELD(r.prioridad,\'critica\',\'alta\',\'media\',\'baja\'), r.codigo',
            [$dep['id'], $this->proyectoId]
        );
        // Creados después del despliegue y abiertos
        $nuevos = db_all(
            $this->selectReq() . '
              WHERE r.proyecto_id = ? AND r.estado NOT IN ' . self::TERMINADOS . '
                AND r.id NOT IN (SELECT requerimiento_id FROM despliegue_requerimientos WHERE despliegue_id = ?)
                AND r.creado_en > ?
              ORDER BY r.codigo',
            [$this->proyectoId, $dep['id'], $dep['fecha_despliegue']]
        );

        $datosSiguen = array_map(fn($r) => $this->reqParaModelo($r) + [
            'avance_al_desplegar' => (float)$r['porcentaje_capturado'],
            'estado_al_desplegar' => $r['estado_capturado'],
            'avance_desde_despliegue' => round((float)$r['porcentaje_avance'] - (float)$r['porcentaje_capturado'], 2),
        ], $siguen);

        return $this->ok(
            count($siguen) . ' siguen abiertos desde ' . $dep['codigo_version'] . (count($nuevos) ? ' (+' . count($nuevos) . ' nuevos)' : ''),
            [
                'despliegue' => $this->despParaModelo($dep),
                'total_abiertos_hoy' => count($siguen) + count($nuevos),
                'nota' => 'total_abiertos_hoy = siguen_abiertos (ya estaban en el despliegue) + nuevos_despues_del_despliegue',
                'siguen_abiertos' => ['total' => count($siguen), 'requerimientos' => $datosSiguen],
                'nuevos_despues_del_despliegue' => ['total' => count($nuevos), 'requerimientos' => array_map([$this, 'reqParaModelo'], $nuevos)],
            ],
            array_merge($siguen, $nuevos)
        );
    }

    private function resumen_avances(array $a): array
    {
        [$desde, $hasta, $etiqueta] = $this->periodo($a);

        $avances = db_all(
            "SELECT a.fecha_registro, a.porcentaje_anterior, a.porcentaje_nuevo, a.descripcion,
                    r.id AS req_id, r.codigo, r.titulo, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM avances a
               JOIN requerimientos r ON r.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE r.proyecto_id = ? AND DATE(a.fecha_registro) BETWEEN ? AND ?
              ORDER BY a.fecha_registro DESC",
            [$this->proyectoId, $desde, $hasta]
        );

        $puntos = 0.0; $porUsuario = []; $ids = [];
        foreach ($avances as $av) {
            $puntos += (float)$av['porcentaje_nuevo'] - (float)$av['porcentaje_anterior'];
            $porUsuario[$av['usuario']] = ($porUsuario[$av['usuario']] ?? 0) + 1;
            $ids[(int)$av['req_id']] = true;
        }
        arsort($porUsuario);

        $reqs = $ids ? db_all(
            $this->selectReq() . ' WHERE r.proyecto_id = ? AND r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY r.codigo',
            array_merge([$this->proyectoId], array_keys($ids))
        ) : [];

        return $this->ok(
            count($avances) . " avance(s) $etiqueta",
            [
                'periodo' => ['desde' => $desde, 'hasta' => $hasta, 'descripcion' => $etiqueta],
                'total_avances' => count($avances),
                'puntos_porcentuales_ganados' => round($puntos, 2),
                'requerimientos_que_avanzaron' => count($ids),
                'avances_por_persona' => $porUsuario,
                'avances' => array_map(fn($av) => [
                    'fecha' => $av['fecha_registro'], 'codigo' => $av['codigo'], 'usuario' => $av['usuario'],
                    'de' => (float)$av['porcentaje_anterior'], 'a' => (float)$av['porcentaje_nuevo'],
                    'descripcion' => $this->corto($av['descripcion'], 140),
                ], array_slice($avances, 0, self::MAX_FILAS)),
            ],
            $reqs
        );
    }

    private function requerimientos_con_riesgo(array $a): array
    {
        $niveles = array_keys(NIVELES_RIESGO);
        $where  = ['q.proyecto_id = ?'];
        $params = [$this->proyectoId];
        if (empty($a['incluir_cerrados'])) {
            $where[] = "ri.estado IN ('identificado','en_tratamiento')";
        }
        if (($n = $this->enumOpt($a, 'nivel_minimo', $niveles)) !== null) {
            $where[] = "FIELD(ri.nivel,'bajo','medio','alto','critico') >= ?";
            $params[] = array_search($n, $niveles, true) + 1;
        }
        if (($o = $this->enumOpt($a, 'origen', ['manual', 'automatico', 'todos'])) !== null && $o !== 'todos') {
            $where[] = 'ri.origen = ?'; $params[] = $o;
        }

        $riesgos = db_all(
            "SELECT ri.titulo, ri.descripcion, ri.nivel, ri.probabilidad, ri.origen, ri.regla_detectada, ri.estado,
                    ri.medida_mitigacion, ri.fecha_identificacion, q.id AS req_id, q.codigo
               FROM riesgos ri JOIN requerimientos q ON q.id = ri.requerimiento_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY FIELD(ri.nivel,'critico','alto','medio','bajo'), ri.fecha_identificacion DESC",
            $params
        );

        // Alertas que no son riesgos registrados
        $vencidos = db_all(
            $this->selectReq() . ' WHERE r.proyecto_id = ? AND r.estado NOT IN ' . self::TERMINADOS . ' AND r.fecha_objetivo < CURDATE() ORDER BY r.fecha_objetivo',
            [$this->proyectoId]
        );
        $incidencias = !can('incidencia.ver') ? [] : db_all(
            "SELECT i.titulo, i.severidad, i.estado, q.codigo
               FROM incidencias i JOIN requerimientos q ON q.id = i.requerimiento_id
              WHERE q.proyecto_id = ? AND i.severidad = 'critica' AND i.estado IN ('abierta','en_proceso')",
            [$this->proyectoId]
        );

        $ids = array_unique(array_merge(array_column($riesgos, 'req_id'), array_column($vencidos, 'id')));
        $reqs = $ids ? db_all(
            $this->selectReq() . ' WHERE r.proyecto_id = ? AND r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY r.codigo',
            array_merge([$this->proyectoId], array_map('intval', $ids))
        ) : [];

        return $this->ok(
            count($riesgos) . ' riesgo(s), ' . count($vencidos) . ' vencido(s)',
            [
                'riesgos' => array_map(fn($r) => [
                    'codigo' => $r['codigo'], 'riesgo' => $r['titulo'], 'nivel' => label(NIVELES_RIESGO, $r['nivel']), 'probabilidad' => $r['probabilidad'],
                    'origen' => $r['origen'], 'regla_detectada' => $r['regla_detectada'], 'estado' => label(ESTADOS_RIESGO, $r['estado']),
                    'mitigacion' => $this->corto($r['medida_mitigacion'], 120), 'identificado' => $r['fecha_identificacion'],
                ], $riesgos),
                'total_riesgos' => count($riesgos),
                'requerimientos_vencidos' => array_map(fn($r) => ['codigo' => $r['codigo'], 'fecha_objetivo' => $r['fecha_objetivo'], 'avance' => (float)$r['porcentaje_avance']], $vencidos),
                'incidencias_criticas_abiertas' => $incidencias,
            ],
            $reqs
        );
    }

    private function buscar_evidencias(array $a): array
    {
        $where  = ['q.proyecto_id = ?'];
        $params = [$this->proyectoId];
        $filtros = [];
        if (($c = $this->codigoOpt($a)) !== null) {
            $where[] = 'q.codigo = ?'; $params[] = $c; $filtros['codigo'] = $c;
        }
        if (($t = $this->enumOpt($a, 'tipo', ['imagen', 'video', 'documento', 'pdf', 'otro'])) !== null) {
            $where[] = 'e.tipo_archivo = ?'; $params[] = $t; $filtros['tipo'] = $t;
        }
        if ($d = valid_date($this->texto($a, 'desde', 10))) {
            $where[] = 'DATE(e.creado_en) >= ?'; $params[] = $d; $filtros['desde'] = $d;
        }
        if ($h = valid_date($this->texto($a, 'hasta', 10))) {
            $where[] = 'DATE(e.creado_en) <= ?'; $params[] = $h; $filtros['hasta'] = $h;
        }

        $rows = db_all(
            "SELECT e.id, e.nombre_archivo, e.tipo_archivo, e.tamano_bytes, e.descripcion, e.estado_validacion, e.creado_en,
                    e.avance_id, q.id AS req_id, q.codigo, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM evidencias e
               JOIN requerimientos q ON q.id = e.requerimiento_id
               JOIN usuarios u ON u.id = e.usuario_id
              WHERE " . implode(' AND ', $where) . '
              ORDER BY e.creado_en DESC',
            $params
        );
        $total = count($rows);

        $reqs = [];
        if ($total) {
            $ids = array_values(array_unique(array_map('intval', array_column($rows, 'req_id'))));
            $reqs = db_all(
                $this->selectReq() . ' WHERE r.proyecto_id = ? AND r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY r.codigo',
                array_merge([$this->proyectoId], $ids)
            );
        } elseif (isset($filtros['codigo']) && ($r = $this->req($filtros['codigo']))) {
            $reqs = [$r];
        }

        return $this->ok(
            $total ? "$total evidencia(s)" : 'Sin evidencias con esos filtros',
            [
                'filtros' => $filtros ?: 'ninguno',
                'total' => $total,
                'evidencias' => array_map(fn($e) => [
                    'codigo' => $e['codigo'], 'archivo' => $e['nombre_archivo'], 'tipo' => $e['tipo_archivo'],
                    'tamano' => fmt_bytes((int)$e['tamano_bytes']), 'subida' => $e['creado_en'], 'por' => $e['usuario'],
                    'validacion' => $e['estado_validacion'], 'vinculada_a_avance' => (bool)$e['avance_id'],
                    'descripcion' => $this->corto($e['descripcion'], 100),
                ], array_slice($rows, 0, self::MAX_FILAS)),
            ],
            $reqs
        );
    }

    private function informe_ejecutivo(array $a): array
    {
        $k = db_one(
            "SELECT COUNT(*) AS total,
                    ROUND(COALESCE(AVG(porcentaje_avance), 0), 1) AS avance_promedio,
                    COALESCE(SUM(estado NOT IN " . self::TERMINADOS . "), 0) AS abiertos,
                    COALESCE(SUM(estado = 'completado'), 0) AS completados,
                    COALESCE(SUM(estado = 'cerrado'), 0) AS cerrados,
                    COALESCE(SUM(estado = 'bloqueado'), 0) AS bloqueados,
                    COALESCE(SUM(estado NOT IN " . self::TERMINADOS . " AND fecha_objetivo < CURDATE()), 0) AS vencidos
               FROM requerimientos WHERE proyecto_id = ?",
            [$this->proyectoId]
        );
        $porEstado = db_all('SELECT estado, COUNT(*) n FROM requerimientos WHERE proyecto_id = ? GROUP BY estado', [$this->proyectoId]);

        $criticos = db_all(
            $this->selectReq() . " WHERE r.proyecto_id = ? AND r.prioridad = 'critica' AND r.estado NOT IN " . self::TERMINADOS . ' ORDER BY r.porcentaje_avance',
            [$this->proyectoId]
        );
        $proximos = db_all(
            $this->selectReq() . ' WHERE r.proyecto_id = ? AND r.estado NOT IN ' . self::TERMINADOS . '
                AND r.fecha_objetivo BETWEEN CURDATE() AND CURDATE() + INTERVAL 14 DAY ORDER BY r.fecha_objetivo',
            [$this->proyectoId]
        );
        $riesgos = db_all(
            "SELECT ri.nivel, COUNT(*) n FROM riesgos ri JOIN requerimientos q ON q.id = ri.requerimiento_id
              WHERE q.proyecto_id = ? AND ri.estado IN ('identificado','en_tratamiento') GROUP BY ri.nivel",
            [$this->proyectoId]
        );
        $incid = !can('incidencia.ver') ? [] : db_all(
            "SELECT i.severidad, COUNT(*) n FROM incidencias i JOIN requerimientos q ON q.id = i.requerimiento_id
              WHERE q.proyecto_id = ? AND i.estado IN ('abierta','en_proceso') GROUP BY i.severidad",
            [$this->proyectoId]
        );
        $semana = db_one(
            'SELECT COUNT(*) n, COALESCE(SUM(a.porcentaje_nuevo - a.porcentaje_anterior), 0) puntos
               FROM avances a JOIN requerimientos q ON q.id = a.requerimiento_id
              WHERE q.proyecto_id = ? AND a.fecha_registro >= CURDATE() - INTERVAL 6 DAY',
            [$this->proyectoId]
        );
        $dep = $this->despliegue(null);

        $proy = db_one('SELECT nombre, codigo, cliente, fecha_fin FROM proyectos WHERE id = ?', [$this->proyectoId]);

        return $this->ok(
            'Informe de ' . ($proy['codigo'] ?? 'proyecto'),
            [
                'proyecto' => $proy,
                'indicadores' => array_map(fn($v) => is_numeric($v) ? $v + 0 : $v, $k),
                'requerimientos_por_estado' => array_column($porEstado, 'n', 'estado'),
                'criticos_abiertos' => array_map([$this, 'reqParaModelo'], $criticos),
                'proximos_vencimientos_14_dias' => array_map([$this, 'reqParaModelo'], $proximos),
                'riesgos_abiertos_por_nivel' => array_column($riesgos, 'n', 'nivel'),
                'incidencias_abiertas_por_severidad' => array_column($incid, 'n', 'severidad'),
                'avances_ultimos_7_dias' => ['cantidad' => (int)$semana['n'], 'puntos_ganados' => (float)$semana['puntos']],
                'ultimo_despliegue' => $dep ? $this->despParaModelo($dep) : null,
            ],
            array_merge($criticos, array_filter($proximos, fn($p) => $p['prioridad'] !== 'critica'))
        );
    }

    private function comparar_despliegues(array $a): array
    {
        $va = $this->texto($a, 'version_a', 40);
        $vb = $this->texto($a, 'version_b', 40);

        if ($va === '' || $vb === '') {
            $ult = db_all(
                'SELECT * FROM despliegues WHERE proyecto_id = ? AND fecha_despliegue <= NOW() ORDER BY fecha_despliegue DESC LIMIT 2',
                [$this->proyectoId]
            );
            if (count($ult) < 2) {
                return $this->ok('Se necesitan al menos 2 despliegues', ['mensaje' => 'El proyecto tiene ' . count($ult) . ' despliegue(s); no hay dos para comparar.']);
            }
            [$B, $A] = $ult;
        } else {
            $A = $this->despliegue($va);
            $B = $this->despliegue($vb);
            if (!$A || !$B) {
                return $this->ok('Versión no encontrada', ['mensaje' => 'No existe la versión ' . (!$A ? $va : $vb) . ' en este proyecto.', 'versiones_disponibles' => array_column($this->despliegues(), 'codigo_version')]);
            }
            if ($A['fecha_despliegue'] > $B['fecha_despliegue']) [$A, $B] = [$B, $A];
        }

        $snap = fn(int $id) => array_column(db_all(
            'SELECT dr.requerimiento_id, dr.porcentaje_capturado, dr.estado_capturado
               FROM despliegue_requerimientos dr WHERE dr.despliegue_id = ?',
            [$id]
        ), null, 'requerimiento_id');
        $sa = $snap((int)$A['id']);
        $sb = $snap((int)$B['id']);

        $ids = array_unique(array_merge(array_keys($sa), array_keys($sb)));
        $reqs = $ids ? array_column(db_all(
            $this->selectReq() . ' WHERE r.proyecto_id = ? AND r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY r.codigo',
            array_merge([$this->proyectoId], array_map('intval', $ids))
        ), null, 'id') : [];

        $cambios = []; $nuevos = []; $completados = []; $sinCambio = 0;
        foreach ($reqs as $id => $r) {
            $pa = isset($sa[$id]) ? (float)$sa[$id]['porcentaje_capturado'] : null;
            $pb = isset($sb[$id]) ? (float)$sb[$id]['porcentaje_capturado'] : null;
            $ea = $sa[$id]['estado_capturado'] ?? null;
            $eb = $sb[$id]['estado_capturado'] ?? null;
            if ($pa === null) { $nuevos[] = ['codigo' => $r['codigo'], 'avance' => $pb, 'estado' => $eb]; continue; }
            if ($pb === null) continue;
            if ($pa === $pb && $ea === $eb) { $sinCambio++; continue; }
            $cambios[] = ['codigo' => $r['codigo'], 'titulo' => $this->corto($r['titulo'], 70), 'avance_antes' => $pa, 'avance_despues' => $pb,
                          'diferencia' => round($pb - $pa, 2), 'estado_antes' => label(ESTADOS_REQ, $ea), 'estado_despues' => label(ESTADOS_REQ, $eb)];
            if (!in_array($ea, ['completado', 'cerrado'], true) && in_array($eb, ['completado', 'cerrado'], true)) {
                $completados[] = $r['codigo'];
            }
        }
        usort($cambios, fn($x, $y) => $y['diferencia'] <=> $x['diferencia']);

        $prom = fn(array $s) => $s ? round(array_sum(array_map(fn($x) => (float)$x['porcentaje_capturado'], $s)) / count($s), 1) : 0;

        return $this->ok(
            $A['codigo_version'] . ' → ' . $B['codigo_version'] . ': ' . count($cambios) . ' con cambios',
            [
                'antes' => $this->despParaModelo($A) + ['requerimientos_en_snapshot' => count($sa), 'avance_promedio' => $prom($sa)],
                'despues' => $this->despParaModelo($B) + ['requerimientos_en_snapshot' => count($sb), 'avance_promedio' => $prom($sb)],
                'con_cambios' => $cambios,
                'pasaron_a_completado_o_cerrado_entre_las_dos_versiones' => $completados,
                'nuevos_en_el_segundo' => $nuevos,
                'sin_cambios' => $sinCambio,
            ],
            array_values(array_filter($reqs, fn($r) => in_array($r['codigo'], array_merge(array_column($cambios, 'codigo'), array_column($nuevos, 'codigo')), true)))
        );
    }

    private function historial_requerimiento(array $a): array
    {
        $r = $this->reqObligatorio($a);
        if (isset($r['__no'])) return $r['__no'];

        $hist = db_all(
            "SELECT h.fecha_registro, h.accion, h.campo_modificado, h.valor_anterior, h.valor_nuevo, h.descripcion, h.origen,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM historial_cambios h LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.requerimiento_id = ?
              ORDER BY h.fecha_registro ASC, h.id ASC",
            [$r['id']]
        );
        $avances = db_all(
            "SELECT a.fecha_registro, a.porcentaje_anterior, a.porcentaje_nuevo, a.descripcion, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM avances a JOIN usuarios u ON u.id = a.usuario_id
              WHERE a.requerimiento_id = ? ORDER BY a.fecha_registro ASC",
            [$r['id']]
        );

        return $this->ok(
            count($hist) . ' cambio(s) y ' . count($avances) . ' avance(s) de ' . $r['codigo'],
            [
                'requerimiento' => $this->reqParaModelo($r),
                'historial' => array_map(fn($h) => array_filter([
                    'fecha' => $h['fecha_registro'], 'accion' => $h['accion'], 'campo' => $h['campo_modificado'],
                    'antes' => $h['valor_anterior'], 'despues' => $h['valor_nuevo'],
                    'detalle' => $this->corto($h['descripcion'], 140), 'por' => $h['usuario'] ?: ($h['origen'] === 'sistema' ? 'Sistema' : null),
                ], fn($v) => $v !== null && $v !== ''), array_slice($hist, -self::MAX_FILAS)),
                'avances' => array_map(fn($av) => [
                    'fecha' => $av['fecha_registro'], 'de' => (float)$av['porcentaje_anterior'], 'a' => (float)$av['porcentaje_nuevo'],
                    'por' => $av['usuario'], 'descripcion' => $this->corto($av['descripcion'], 140),
                ], $avances),
            ],
            [$r]
        );
    }

    private function detalle_requerimiento(array $a): array
    {
        $r = $this->reqObligatorio($a);
        if (isset($r['__no'])) return $r['__no'];

        $full = db_one(
            "SELECT r.descripcion, r.criterios_aceptacion, r.fecha_inicio, r.fecha_completado, r.fecha_cierre, r.creado_en,
                    CONCAT(c.nombres, ' ', c.apellidos) AS creado_por
               FROM requerimientos r JOIN usuarios c ON c.id = r.creado_por WHERE r.id = ?",
            [$r['id']]
        );
        $ultimos = db_all(
            "SELECT a.fecha_registro, a.porcentaje_anterior, a.porcentaje_nuevo, a.descripcion, CONCAT(u.nombres, ' ', u.apellidos) usuario
               FROM avances a JOIN usuarios u ON u.id = a.usuario_id WHERE a.requerimiento_id = ? ORDER BY a.fecha_registro DESC LIMIT 3",
            [$r['id']]
        );
        $riesgos = db_all(
            'SELECT titulo, nivel, origen, estado FROM riesgos WHERE requerimiento_id = ? ORDER BY FIELD(estado,\'identificado\',\'en_tratamiento\',\'mitigado\',\'cerrado\')',
            [$r['id']]
        );
        $incid = !can('incidencia.ver') ? [] : db_all('SELECT titulo, severidad, estado FROM incidencias WHERE requerimiento_id = ? ORDER BY creado_en DESC', [$r['id']]);
        $evid = db_one(
            "SELECT COUNT(*) total, SUM(tipo_archivo = 'imagen') imagenes, SUM(tipo_archivo = 'video') videos FROM evidencias WHERE requerimiento_id = ?",
            [$r['id']]
        );
        $cantAvances = (int)db_value('SELECT COUNT(*) FROM avances WHERE requerimiento_id = ?', [$r['id']]);

        return $this->ok(
            'Detalle de ' . $r['codigo'],
            [
                'requerimiento' => $this->reqParaModelo($r) + [
                    'descripcion' => $this->corto($full['descripcion'], 400),
                    'criterios_aceptacion' => $this->corto($full['criterios_aceptacion'], 300),
                    'fecha_inicio' => $full['fecha_inicio'], 'fecha_completado' => $full['fecha_completado'],
                    'fecha_cierre' => $full['fecha_cierre'], 'creado_por' => $full['creado_por'], 'creado_en' => $full['creado_en'],
                ],
                'total_avances' => $cantAvances,
                'ultimos_avances' => array_map(fn($av) => ['fecha' => $av['fecha_registro'], 'de' => (float)$av['porcentaje_anterior'], 'a' => (float)$av['porcentaje_nuevo'], 'por' => $av['usuario'], 'descripcion' => $this->corto($av['descripcion'], 120)], $ultimos),
                'riesgos' => $riesgos,
                'incidencias' => $incid,
                'evidencias' => ['total' => (int)$evid['total'], 'imagenes' => (int)$evid['imagenes'], 'videos' => (int)$evid['videos']],
            ],
            [$r]
        );
    }

    private function listar_despliegues(array $a): array
    {
        $rows = $this->despliegues();
        return $this->ok(
            count($rows) . ' despliegue(s)',
            ['total' => count($rows), 'despliegues' => array_map([$this, 'despParaModelo'], $rows)]
        );
    }

    // =====================================================================
    // Apoyo
    // =====================================================================

    /** SELECT común de requerimientos (alias r, responsable u). */
    private function selectReq(string $extra = ''): string
    {
        return "SELECT r.id, r.codigo, r.titulo, r.estado, r.prioridad, r.porcentaje_avance, r.fecha_objetivo, r.responsable_id,
                       CONCAT(u.nombres, ' ', u.apellidos) AS responsable,
                       (r.estado NOT IN " . self::TERMINADOS . " AND r.fecha_objetivo < CURDATE()) AS vencido $extra
                  FROM requerimientos r
                  LEFT JOIN usuarios u ON u.id = r.responsable_id";
    }

    private function reqParaModelo(array $r): array
    {
        return [
            'codigo' => $r['codigo'],
            'titulo' => $this->corto($r['titulo'], 90),
            // Etiquetas en español: el modelo las copia tal cual en la respuesta
            'estado' => label(ESTADOS_REQ, $r['estado']),
            'prioridad' => label(PRIORIDADES, $r['prioridad']),
            'avance' => (float)$r['porcentaje_avance'],
            'responsable' => $r['responsable'] ?: 'sin asignar',
            'fecha_objetivo' => $r['fecha_objetivo'],
            'vencido' => (bool)$r['vencido'],
        ];
    }

    private function despParaModelo(array $d): array
    {
        return [
            'version' => $d['codigo_version'],
            'fecha' => $d['fecha_despliegue'],
            'estado' => $d['estado'],
            'descripcion' => $this->corto($d['descripcion'] ?? '', 120),
        ];
    }

    private function despliegues(): array
    {
        return db_all(
            "SELECT d.*, CONCAT(u.nombres, ' ', u.apellidos) AS responsable
               FROM despliegues d JOIN usuarios u ON u.id = d.responsable_id
              WHERE d.proyecto_id = ? ORDER BY d.fecha_despliegue DESC",
            [$this->proyectoId]
        );
    }

    /** Despliegue por versión, o el último ya realizado si $version es null. */
    private function despliegue(?string $version): ?array
    {
        if ($version !== null) {
            return db_one('SELECT * FROM despliegues WHERE proyecto_id = ? AND codigo_version = ?', [$this->proyectoId, $version]);
        }
        return db_one(
            'SELECT * FROM despliegues WHERE proyecto_id = ? AND fecha_despliegue <= NOW() ORDER BY fecha_despliegue DESC LIMIT 1',
            [$this->proyectoId]
        );
    }

    /** Requerimiento del proyecto por código, con los mismos campos que selectReq(). */
    private function req(string $codigo): ?array
    {
        return db_one($this->selectReq() . ' WHERE r.proyecto_id = ? AND r.codigo = ?', [$this->proyectoId, $codigo]);
    }

    /** Requerimiento obligatorio desde args['codigo']; si no existe devuelve ['__no' => respuesta]. */
    private function reqObligatorio(array $a): array
    {
        $c = $this->codigoOpt($a);
        if ($c === null) {
            throw new InvalidArgumentException('Indica el código del requerimiento (por ejemplo REQ-004).');
        }
        $r = $this->req($c);
        return $r ?: ['__no' => $this->ok("$c no existe", ['encontrado' => false, 'mensaje' => "No existe el requerimiento $c en este proyecto."])];
    }

    /** Normaliza "4", "req 4", "REQ-004" → "REQ-004". */
    public static function normalizarCodigo(string $s): ?string
    {
        return preg_match('/(?:req[\s\-_]*)?0*(\d{1,4})\b/i', trim($s), $m) ? 'REQ-' . str_pad($m[1], 3, '0', STR_PAD_LEFT) : null;
    }

    private function codigoOpt(array $a): ?string
    {
        $c = $this->texto($a, 'codigo', 20);
        return $c === '' ? null : self::normalizarCodigo($c);
    }

    /** [desde, hasta, etiqueta] a partir de periodo/desde/hasta. */
    private function periodo(array $a): array
    {
        $hoy = date('Y-m-d');
        $d = valid_date($this->texto($a, 'desde', 10));
        $h = valid_date($this->texto($a, 'hasta', 10));
        $p = $this->enumOpt($a, 'periodo', ['hoy', 'semana', 'mes', 'rango']) ?? ($d || $h ? 'rango' : 'semana');

        return match ($p) {
            'hoy'   => [$hoy, $hoy, 'hoy (' . fmt_fecha($hoy) . ')'],
            'mes'   => [date('Y-m-d', strtotime('-29 day')), $hoy, 'en los últimos 30 días'],
            'rango' => (function () use ($d, $h, $hoy) {
                $d ??= date('Y-m-d', strtotime('-6 day'));
                $h ??= $hoy;
                if ($d > $h) [$d, $h] = [$h, $d];
                return [$d, $h, 'del ' . fmt_fecha($d) . ' al ' . fmt_fecha($h)];
            })(),
            default => [date('Y-m-d', strtotime('-6 day')), $hoy, 'en los últimos 7 días'],
        };
    }

    private function enumOpt(array $a, string $k, array $permitidos): ?string
    {
        $v = isset($a[$k]) && is_string($a[$k]) ? mb_strtolower(trim($a[$k])) : '';
        if ($v === '') return null;
        if (!in_array($v, $permitidos, true)) {
            throw new InvalidArgumentException("Valor no válido para $k: \"$v\". Permitidos: " . implode(', ', $permitidos) . '.');
        }
        return $v;
    }

    private function texto(array $a, string $k, int $max): string
    {
        return isset($a[$k]) && is_scalar($a[$k]) ? mb_substr(trim((string)$a[$k]), 0, $max) : '';
    }

    private function like(string $s): string
    {
        return addcslashes($s, '\\%_');
    }

    private function corto(?string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/', ' ', (string)$s));
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
    }

    private function ok(string $resumen, array $datos, array $reqs = []): array
    {
        return ['ok' => true, 'resumen' => $resumen, 'datos' => $datos, 'reqs' => $this->tarjetas($reqs)];
    }

    private function error(string $msg): array
    {
        return ['ok' => false, 'resumen' => $msg, 'datos' => ['error' => $msg], 'reqs' => []];
    }

    /** Campos mínimos para pintar tarjetas en la interfaz (sin duplicados). */
    private function tarjetas(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (!isset($r['codigo']) || isset($out[$r['codigo']])) continue;
            $out[$r['codigo']] = [
                'id' => (int)$r['id'], 'codigo' => $r['codigo'], 'titulo' => $r['titulo'],
                'estado' => $r['estado'], 'prioridad' => $r['prioridad'], 'avance' => (float)$r['porcentaje_avance'],
                'responsable' => $r['responsable'] ?: null, 'fecha_objetivo' => $r['fecha_objetivo'], 'vencido' => (bool)$r['vencido'],
            ];
        }
        return array_values($out);
    }
}
