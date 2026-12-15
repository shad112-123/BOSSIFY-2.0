<?php
/**
 * Modo sin conexión del BOSS Copilot.
 * Si no hay API key o Groq falla: detecta la intención por palabras clave, ejecuta
 * las MISMAS herramientas (Tools.php) y arma la respuesta con plantillas.
 * Nunca inventa: todo número sale del resultado de la herramienta.
 */
final class CopilotFallback
{
    public function __construct(private CopilotTools $tools, private int $proyectoId) {}

    /**
     * Decide qué herramienta usar. Devuelve [nombre, args] o null si no entendió.
     * $contexto: código del requerimiento que el usuario está viendo (p. ej. desde el listado).
     */
    public function plan(string $texto, ?string $contexto = null): ?array
    {
        $t = $this->normalizar($texto);
        $codigo = $this->codigo($texto) ?? $contexto;
        $versiones = $this->versiones($texto);
        [$desde, $hasta] = $this->fechas($texto);
        $has = fn(string ...$w) => (bool)array_filter($w, fn($x) => str_contains($t, $x));

        // Despliegues
        if ($has('compar', 'diferencia', 'cambios entre', 'entre los despliegues', 'entre despliegues') && ($has('despliegue', 'version') || count($versiones) >= 2)) {
            return ['comparar_despliegues', array_filter(['version_a' => $versiones[0] ?? null, 'version_b' => $versiones[1] ?? null])];
        }
        if ($has('despliegue', 'deploy', 'version') && $has('pendiente', 'sigue', 'siguen', 'despues', 'desde', 'abierto', 'falta')) {
            return ['pendientes_despues_ultimo_despliegue', array_filter(['version' => $versiones[0] ?? null])];
        }
        if ($has('despliegue', 'deploy', 'versiones')) {
            return ['listar_despliegues', []];
        }

        // Informe ejecutivo
        if ($has('informe', 'ejecutivo', 'reporte general', 'estado del proyecto', 'resumen del proyecto', 'kpi', 'indicador', 'como va el proyecto', 'como vamos')) {
            return ['informe_ejecutivo', []];
        }

        // Sobre un requerimiento concreto
        if ($codigo && $has('historial', 'trazabilidad', 'cambios', 'cronolog', 'resume sus avances', 'sus avances', 'avances de', 'linea de tiempo')) {
            return ['historial_requerimiento', ['codigo' => $codigo]];
        }
        if ($has('evidencia', 'archivo', 'adjunto', 'foto', 'imagen', 'video', 'captura')) {
            $tipo = $has('video') ? 'video' : ($has('foto', 'imagen', 'captura') ? 'imagen' : ($has('pdf') ? 'pdf' : null));
            return ['buscar_evidencias', array_filter(['codigo' => $codigo, 'tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta])];
        }
        if ($codigo && $has('riesgo', 'incidencia', 'problema', 'detalle', 'ficha')) {
            return ['detalle_requerimiento', ['codigo' => $codigo]];
        }
        if ($has('riesgo', 'peligro', 'amenaza', 'alerta')) {
            $nivel = $has('critico') ? 'critico' : ($has('alto') ? 'alto' : null);
            $origen = $has('automatic') ? 'automatico' : ($has('manual') ? 'manual' : null);
            return ['requerimientos_con_riesgo', array_filter(['nivel_minimo' => $nivel, 'origen' => $origen])];
        }
        if ($codigo && $has('historial')) {
            return ['historial_requerimiento', ['codigo' => $codigo]];
        }

        // Resumen de avances por periodo
        if ($has('avance', 'progreso del equipo', 'que se hizo', 'que hicieron', 'actividad') && !$has('pendiente')) {
            $periodo = $desde || $hasta ? 'rango' : ($has('hoy') ? 'hoy' : ($has('mes') ? 'mes' : 'semana'));
            return ['resumen_avances', array_filter(['periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta])];
        }

        if ($codigo) {
            return ['detalle_requerimiento', ['codigo' => $codigo]];
        }

        // Listados de requerimientos
        $args = [];
        foreach (['bloquead' => 'bloqueado', 'en progreso' => 'en_progreso', 'en curso' => 'en_progreso', 'revision' => 'en_revision',
                  'completad' => 'completado', 'terminad' => 'completado', 'cerrad' => 'cerrado'] as $w => $estado) {
            if ($has($w)) { $args['estado'] = $estado; break; }
        }
        if (!isset($args['estado']) && $has('sin iniciar', 'no iniciad')) $args['estado'] = 'pendiente';
        foreach (['critic' => 'critica', 'prioridad alta' => 'alta', 'alta prioridad' => 'alta', 'prioridad media' => 'media', 'prioridad baja' => 'baja'] as $w => $p) {
            if ($has($w)) { $args['prioridad'] = $p; break; }
        }
        if ($has('vencid', 'atrasad', 'retrasad', 'fuera de plazo')) $args['solo_vencidos'] = true;
        if ($has('pendiente', 'abierto', 'falta', 'faltan', 'por hacer', 'sin terminar') && !isset($args['estado'])) $args['solo_abiertos'] = true;
        if ($resp = $this->responsable($t)) $args['responsable'] = $resp;

        if ($args || $has('requerimiento', 'lista', 'todos')) {
            return ['listar_requerimientos', $args];
        }
        return null;
    }

    /** Respuesta en markdown a partir del resultado de la herramienta. */
    public function responder(string $nombre, array $res): string
    {
        if (!$res['ok']) {
            return 'No pude completar la consulta: ' . $res['resumen'];
        }
        $d = $res['datos'];
        return match ($nombre) {
            'listar_requerimientos'                => $this->tplListar($d),
            'pendientes_despues_ultimo_despliegue' => $this->tplPendDespliegue($d),
            'resumen_avances'                      => $this->tplAvances($d),
            'requerimientos_con_riesgo'            => $this->tplRiesgos($d),
            'buscar_evidencias'                    => $this->tplEvidencias($d),
            'informe_ejecutivo'                    => $this->tplInforme($d),
            'comparar_despliegues'                 => $this->tplComparar($d),
            'historial_requerimiento'              => $this->tplHistorial($d),
            'detalle_requerimiento'                => $this->tplDetalle($d),
            'listar_despliegues'                   => $this->tplDespliegues($d),
            default                                => $res['resumen'],
        };
    }

    public function ayuda(): string
    {
        return "No entendí la pregunta en el modo sin conexión. Prueba con alguna de estas:\n\n"
            . "- ¿Qué requerimientos están pendientes?\n"
            . "- Pendientes después del último despliegue\n"
            . "- Resumen de avances de la semana\n"
            . "- Requerimientos con riesgo\n"
            . "- Evidencias de REQ-004\n"
            . "- Informe ejecutivo\n"
            . "- Compara v1.0.0 con v1.1.0\n"
            . "- Historial de REQ-002";
    }

    // =====================================================================
    // Plantillas
    // =====================================================================

    private function tplListar(array $d): string
    {
        if ($d['total'] === 0) {
            return 'No hay requerimientos que cumplan esos filtros' . $this->filtrosTxt($d['filtros']) . '.';
        }
        $rs = $d['requerimientos'];
        $vencidos = array_filter($rs, fn($r) => $r['vencido']);
        $prom = round(array_sum(array_column($rs, 'avance')) / count($rs), 1);
        $out = "Hay **{$d['total']} requerimiento(s)**" . $this->filtrosTxt($d['filtros']) . ", con un avance promedio de **{$prom}%**.";
        if ($vencidos) {
            $out .= "\n\n**Vencidos:** " . implode(', ', array_map(fn($r) => $r['codigo'] . ' (' . $this->pct($r['avance']) . ')', $vencidos)) . '.';
        }
        $criticos = array_filter($rs, fn($r) => $r['prioridad'] === label(PRIORIDADES, 'critica'));
        if ($criticos && !isset($d['filtros']['prioridad'])) {
            $out .= "\n\n**Críticos:** " . implode(', ', array_column($criticos, 'codigo')) . '.';
        }
        return $out;
    }

    private function tplPendDespliegue(array $d): string
    {
        if (empty($d['despliegue'])) return $d['mensaje'] ?? 'No hay despliegues registrados.';
        $dep = $d['despliegue'];
        $s = $d['siguen_abiertos'];
        $out = "Después del despliegue **{$dep['version']}** (" . fmt_fechahora($dep['fecha']) . ") siguen abiertos **{$s['total']} requerimiento(s)** que ya estaban en ese despliegue.";
        if ($s['total']) {
            $out .= "\n\n| Requerimiento | Al desplegar | Hoy | Estado |\n|---|---|---|---|\n";
            foreach ($s['requerimientos'] as $r) {
                $out .= "| {$r['codigo']} | " . $this->pct($r['avance_al_desplegar']) . ' | ' . $this->pct($r['avance']) . " | {$r['estado']} |\n";
            }
        }
        $n = $d['nuevos_despues_del_despliegue'];
        if ($n['total']) {
            $out .= "\nAdemás hay **{$n['total']} creado(s) después** del despliegue y aún abiertos: " . implode(', ', array_column($n['requerimientos'], 'codigo')) . '.';
        }
        return rtrim($out);
    }

    private function tplAvances(array $d): string
    {
        $p = $d['periodo']['descripcion'];
        if ($d['total_avances'] === 0) return "No se registraron avances $p.";
        $out = "Se registraron **{$d['total_avances']} avance(s)** $p en **{$d['requerimientos_que_avanzaron']} requerimiento(s)**, sumando **+" . $this->num($d['puntos_porcentuales_ganados']) . ' puntos** de avance.';
        $out .= "\n\n**Por persona:** " . implode(', ', array_map(fn($n, $c) => "$n ($c)", array_keys($d['avances_por_persona']), $d['avances_por_persona'])) . '.';
        $out .= "\n\n**Avances:**\n";
        foreach (array_slice($d['avances'], 0, 8) as $a) {
            $out .= '- ' . fmt_fecha($a['fecha']) . " · {$a['codigo']}: " . $this->pct($a['de']) . ' → ' . $this->pct($a['a']) . " ({$a['usuario']})\n";
        }
        return rtrim($out);
    }

    private function tplRiesgos(array $d): string
    {
        $out = $d['total_riesgos'] ? "Hay **{$d['total_riesgos']} riesgo(s) abiertos**:\n" : "No hay riesgos abiertos con esos filtros.\n";
        foreach ($d['riesgos'] as $r) {
            $out .= "- **{$r['codigo']}** · " . $r['nivel'] . ' · ' . $r['riesgo']
                . ($r['origen'] === 'automatico' ? ' *(automático: ' . $r['regla_detectada'] . ')*' : '')
                . ' — ' . $r['estado'] . "\n";
        }
        if ($d['requerimientos_vencidos']) {
            $out .= "\n**Vencidos sin completar:** " . implode(', ', array_map(fn($v) => $v['codigo'] . ' (' . $this->pct($v['avance']) . ')', $d['requerimientos_vencidos'])) . '.';
        }
        if ($d['incidencias_criticas_abiertas']) {
            $out .= "\n\n**Incidencias críticas abiertas:** " . implode('; ', array_map(fn($i) => $i['codigo'] . ': ' . $i['titulo'], $d['incidencias_criticas_abiertas'])) . '.';
        }
        return rtrim($out);
    }

    private function tplEvidencias(array $d): string
    {
        if ($d['total'] === 0) {
            return 'No hay evidencias registradas' . $this->filtrosTxt($d['filtros']) . '.';
        }
        $out = "Encontré **{$d['total']} evidencia(s)**" . $this->filtrosTxt($d['filtros']) . ":\n";
        foreach ($d['evidencias'] as $e) {
            $out .= "- {$e['codigo']} · {$e['archivo']} ({$e['tipo']}, {$e['tamano']}) · " . fmt_fecha($e['subida']) . " · {$e['por']}\n";
        }
        return rtrim($out);
    }

    private function tplInforme(array $d): string
    {
        $k = $d['indicadores'];
        $p = $d['proyecto'];
        $out = "**Informe ejecutivo · {$p['codigo']}** ({$p['cliente']})\n\n"
            . "| Indicador | Valor |\n|---|---|\n"
            . "| Requerimientos | {$k['total']} |\n"
            . '| Avance promedio | ' . $this->pct($k['avance_promedio']) . " |\n"
            . "| Abiertos | {$k['abiertos']} |\n"
            . "| Completados / cerrados | {$k['completados']} / {$k['cerrados']} |\n"
            . "| Bloqueados | {$k['bloqueados']} |\n"
            . "| Vencidos | {$k['vencidos']} |\n";
        if ($d['criticos_abiertos']) {
            $out .= "\n**Críticos abiertos:** " . implode(', ', array_map(fn($r) => $r['codigo'] . ' (' . $this->pct($r['avance']) . ')', $d['criticos_abiertos'])) . '.';
        }
        $r = $d['riesgos_abiertos_por_nivel'];
        $out .= "\n\n**Riesgos abiertos:** " . ($r ? implode(', ', array_map(fn($n, $c) => "$c " . mb_strtolower(label(NIVELES_RIESGO, $n)), array_keys($r), $r)) : 'ninguno') . '.';
        $i = $d['incidencias_abiertas_por_severidad'];
        $out .= "\n\n**Incidencias abiertas:** " . ($i ? implode(', ', array_map(fn($n, $c) => "$c " . mb_strtolower(label(SEVERIDADES, $n)), array_keys($i), $i)) : 'ninguna') . '.';
        if ($d['proximos_vencimientos_14_dias']) {
            $out .= "\n\n**Vencen en los próximos 14 días:** " . implode(', ', array_map(fn($r) => $r['codigo'] . ' (' . fmt_fecha($r['fecha_objetivo']) . ')', $d['proximos_vencimientos_14_dias'])) . '.';
        }
        $a = $d['avances_ultimos_7_dias'];
        $out .= "\n\n**Últimos 7 días:** {$a['cantidad']} avance(s), +" . $this->num($a['puntos_ganados']) . ' puntos.';
        if ($dep = $d['ultimo_despliegue']) {
            $out .= "\n\n**Último despliegue:** {$dep['version']} · " . fmt_fecha($dep['fecha']) . ' · ' . label(ESTADOS_DESPLIEGUE, $dep['estado']) . '.';
        }
        return $out;
    }

    private function tplComparar(array $d): string
    {
        if (isset($d['mensaje'])) {
            return $d['mensaje'] . (isset($d['versiones_disponibles']) ? ' Versiones disponibles: ' . implode(', ', $d['versiones_disponibles']) . '.' : '');
        }
        $A = $d['antes']; $B = $d['despues'];
        $out = "**{$A['version']} → {$B['version']}**\n\n"
            . "| | {$A['version']} | {$B['version']} |\n|---|---|---|\n"
            . '| Fecha | ' . fmt_fecha($A['fecha']) . ' | ' . fmt_fecha($B['fecha']) . " |\n"
            . "| Requerimientos en snapshot | {$A['requerimientos_en_snapshot']} | {$B['requerimientos_en_snapshot']} |\n"
            . '| Avance promedio | ' . $this->pct($A['avance_promedio']) . ' | ' . $this->pct($B['avance_promedio']) . " |\n";
        if ($d['con_cambios']) {
            $out .= "\n**Cambiaron (" . count($d['con_cambios']) . "):**\n";
            foreach ($d['con_cambios'] as $c) {
                $out .= "- {$c['codigo']}: " . $this->pct($c['avance_antes']) . ' → ' . $this->pct($c['avance_despues'])
                    . ($c['estado_antes'] !== $c['estado_despues'] ? " ({$c['estado_antes']} → {$c['estado_despues']})" : '') . "\n";
            }
        }
        if ($d['pasaron_a_completado_o_cerrado_entre_las_dos_versiones']) $out .= "\n**Completados entre ambas versiones:** " . implode(', ', $d['pasaron_a_completado_o_cerrado_entre_las_dos_versiones']) . '.';
        if ($d['nuevos_en_el_segundo']) $out .= "\n\n**Nuevos en {$B['version']}:** " . implode(', ', array_column($d['nuevos_en_el_segundo'], 'codigo')) . '.';
        $out .= "\n\nSin cambios: {$d['sin_cambios']}.";
        return $out;
    }

    private function tplHistorial(array $d): string
    {
        if (isset($d['encontrado'])) return $d['mensaje'];
        $r = $d['requerimiento'];
        $out = "**{$r['codigo']} · {$r['titulo']}** — {$r['estado']}, " . $this->pct($r['avance']) . "\n\n";
        if ($d['avances']) {
            $out .= "**Avances (" . count($d['avances']) . "):**\n";
            foreach ($d['avances'] as $a) {
                $out .= '- ' . fmt_fecha($a['fecha']) . ': ' . $this->pct($a['de']) . ' → ' . $this->pct($a['a']) . " · {$a['por']} — {$a['descripcion']}\n";
            }
        } else {
            $out .= "Aún no tiene avances registrados.\n";
        }
        $otros = array_filter($d['historial'], fn($h) => $h['accion'] !== 'registrar_avance');
        if ($otros) {
            $out .= "\n**Otros cambios:**\n";
            foreach ($otros as $h) {
                $out .= '- ' . fmt_fecha($h['fecha']) . ': ' . str_replace('_', ' ', $h['accion'])
                    . (isset($h['antes'], $h['despues']) ? ' (' . $this->valor($h['antes']) . ' → ' . $this->valor($h['despues']) . ')' : '')
                    . (isset($h['por']) ? " · {$h['por']}" : '') . "\n";
            }
        }
        return rtrim($out);
    }

    private function tplDetalle(array $d): string
    {
        if (isset($d['encontrado'])) return $d['mensaje'];
        $r = $d['requerimiento'];
        $out = "**{$r['codigo']} · {$r['titulo']}**\n\n"
            . "- **Estado:** {$r['estado']} · **Prioridad:** {$r['prioridad']} · **Avance:** " . $this->pct($r['avance']) . "\n"
            . "- **Responsable:** {$r['responsable']} · **Fecha objetivo:** " . fmt_fecha($r['fecha_objetivo']) . ($r['vencido'] ? ' (vencido)' : '') . "\n"
            . "- **Avances registrados:** {$d['total_avances']} · **Evidencias:** {$d['evidencias']['total']}\n";
        if ($r['descripcion']) $out .= "\n{$r['descripcion']}\n";
        $abiertos = array_filter($d['riesgos'], fn($x) => in_array($x['estado'], ['identificado', 'en_tratamiento'], true));
        if ($abiertos) $out .= "\n**Riesgos abiertos:** " . implode('; ', array_map(fn($x) => $x['titulo'] . ' (' . label(NIVELES_RIESGO, $x['nivel']) . ')', $abiertos)) . '.';
        $inc = array_filter($d['incidencias'], fn($x) => in_array($x['estado'], ['abierta', 'en_proceso'], true));
        if ($inc) $out .= "\n\n**Incidencias abiertas:** " . implode('; ', array_map(fn($x) => $x['titulo'] . ' (' . label(SEVERIDADES, $x['severidad']) . ')', $inc)) . '.';
        return rtrim($out);
    }

    private function tplDespliegues(array $d): string
    {
        if (!$d['total']) return 'No hay despliegues registrados.';
        $out = "Hay **{$d['total']} despliegue(s)**:\n";
        foreach ($d['despliegues'] as $x) {
            $out .= "- **{$x['version']}** · " . fmt_fecha($x['fecha']) . ' · ' . label(ESTADOS_DESPLIEGUE, $x['estado']) . "\n";
        }
        return rtrim($out);
    }

    // =====================================================================
    // Extracción de parámetros
    // =====================================================================

    private function normalizar(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', '¿' => '', '?' => '']);
    }

    private function codigo(string $s): ?string
    {
        return preg_match('/\breq[\s\-_]*0*(\d{1,4})\b/i', $s, $m) ? 'REQ-' . str_pad($m[1], 3, '0', STR_PAD_LEFT) : null;
    }

    /** Versiones tipo v1.0.0 en el orden en que aparecen. */
    private function versiones(string $s): array
    {
        preg_match_all('/\bv?\d+\.\d+(?:\.\d+)?\b/i', $s, $m);
        return array_map(fn($v) => str_starts_with(strtolower($v), 'v') ? 'v' . substr($v, 1) : 'v' . $v, $m[0]);
    }

    /** [desde, hasta] desde fechas AAAA-MM-DD o DD/MM/AAAA del texto. */
    private function fechas(string $s): array
    {
        preg_match_all('/\b(\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{4})\b/', $s, $m);
        $f = [];
        foreach ($m[1] as $x) {
            if (str_contains($x, '/')) {
                [$d, $mo, $y] = explode('/', $x);
                $x = sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
            if ($v = valid_date($x)) $f[] = $v;
        }
        return [$f[0] ?? null, $f[1] ?? ($f[0] ?? null)];
    }

    /** Responsable mencionado por nombre o apellido (entre los usuarios del proyecto). */
    private function responsable(string $t): ?string
    {
        $usuarios = db_all(
            'SELECT DISTINCT u.nombres, u.apellidos FROM requerimientos r JOIN usuarios u ON u.id = r.responsable_id WHERE r.proyecto_id = ?',
            [$this->proyectoId]
        );
        foreach ($usuarios as $u) {
            foreach ([$u['nombres'], $u['apellidos']] as $n) {
                $n = $this->normalizar($n);
                if (mb_strlen($n) >= 3 && preg_match('/\b' . preg_quote($n, '/') . '\b/u', $t)) {
                    return $u['nombres'] . ' ' . $u['apellidos'];
                }
            }
        }
        return null;
    }

    private function filtrosTxt(mixed $f): string
    {
        if (!is_array($f)) return '';
        $p = [];
        if (isset($f['estado'])) $p[] = 'en estado ' . mb_strtolower(label(ESTADOS_REQ, $f['estado']));
        if (isset($f['prioridad'])) $p[] = 'de prioridad ' . mb_strtolower(label(PRIORIDADES, $f['prioridad']));
        if (isset($f['responsable'])) $p[] = 'a cargo de ' . $f['responsable'];
        if (!empty($f['solo_abiertos'])) $p[] = 'abiertos (sin completar ni cerrar)';
        if (!empty($f['solo_vencidos'])) $p[] = 'vencidos';
        if (isset($f['texto'])) $p[] = 'que mencionan "' . $f['texto'] . '"';
        if (isset($f['codigo'])) $p[] = 'de ' . $f['codigo'];
        if (isset($f['tipo'])) $p[] = 'de tipo ' . $f['tipo'];
        if (isset($f['desde'])) $p[] = 'desde ' . fmt_fecha($f['desde']);
        if (isset($f['hasta'])) $p[] = 'hasta ' . fmt_fecha($f['hasta']);
        return $p ? ' ' . implode(', ', $p) : '';
    }

    /** Valor de un ENUM en texto legible ("en_tratamiento" → "En tratamiento"). */
    private function valor(string $v): string
    {
        foreach ([ESTADOS_REQ, PRIORIDADES, NIVELES_RIESGO, ESTADOS_RIESGO, ESTADOS_INCIDENCIA, ESTADOS_DESPLIEGUE] as $cat) {
            if (isset($cat[$v])) return $cat[$v][0];
        }
        return str_replace('_', ' ', $v);
    }

    private function pct(mixed $v): string
    {
        return fmt_pct($v);
    }

    private function num(mixed $v): string
    {
        return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
    }
}
