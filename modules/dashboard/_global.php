<?php
/** Vista global del dashboard (gerencia y administrador): KPIs, gráficos, mapa de calor, riesgos y avances. */
$kpi       = $repo->kpis();
$estados   = $repo->porEstado();
$prios     = $repo->porPrioridad();
$heat      = $repo->mapaCalor();
$serie     = $repo->avancesPorDia(14);
$riesgo    = $repo->enRiesgo(6);
$avances   = $repo->ultimosAvances(5);
$deploy    = $repo->ultimoDespliegue();
$pendDesde = $deploy ? $repo->pendientesDesdeDespliegue((int)$deploy['id']) : 0;
$heatMax   = max(1, max(array_map('max', $heat)));
$reqUrl    = fn(array $q = []) => url('modules/requerimientos/index.php' . ($q ? '?' . http_build_query($q) : ''));

// Datos para los gráficos (assets/js/dashboard.js). Los colores salen de los tokens CSS.
$chartData = [
    'estados' => [
        'labels' => array_map(fn($k) => ESTADOS_REQ[$k][0], array_keys($estados)),
        'tokens' => array_map(fn($k) => '--c-' . ESTADOS_REQ[$k][2], array_keys($estados)),
        'values' => array_values($estados),
    ],
    'prioridades' => [
        'labels'     => array_map(fn($k) => PRIORIDADES[$k][0], array_keys($prios)),
        'tokens'     => array_map(fn($k) => '--c-' . PRIORIDADES[$k][2], array_keys($prios)),
        'total'      => array_column($prios, 'total'),
        'terminados' => array_column($prios, 'terminados'),
    ],
    'avances' => [
        'labels' => array_map(fn($r) => date('d/m', strtotime($r['dia'])), $serie),
        'n'      => array_column($serie, 'n'),
        'puntos' => array_column($serie, 'puntos'),
    ],
];
$totalAvances14 = array_sum(array_column($serie, 'n'));
?>
<!-- KPIs -->
<div class="row g-3 mb-3 stagger">
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => 'Requerimientos', 'value' => (int)$kpi['total'], 'icon' => 'bi-kanban', 'tone' => 'brand',
            'delta' => '+' . (int)$kpi['nuevos_7d'], 'delta_tone' => (int)$kpi['nuevos_7d'] > 0 ? 'success' : 'neutral',
            'delta_icon' => 'bi-arrow-up-right', 'hint' => 'en los últimos 7 días', 'href' => $reqUrl(),
        ]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?php $dd = $kpi['delta_despliegue']; ?>
        <?= ui_kpi([
            'label' => 'Avance promedio', 'value' => round((float)$kpi['promedio'], 1), 'decimals' => 1, 'suffix' => '%',
            'icon' => 'bi-graph-up-arrow', 'tone' => 'accent',
            'delta' => $dd === null ? null : (($dd >= 0 ? '+' : '') . number_format($dd, 1) . ' pts'),
            'delta_tone' => $dd === null ? 'neutral' : ($dd > 0 ? 'success' : ($dd < 0 ? 'danger' : 'neutral')),
            'delta_icon' => $dd !== null && $dd < 0 ? 'bi-arrow-down-right' : 'bi-arrow-up-right',
            'hint' => $kpi['version_ref'] ? 'desde ' . $kpi['version_ref'] : 'sin despliegues aún',
        ]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => 'Pendientes', 'value' => (int)$kpi['pendientes'], 'icon' => 'bi-hourglass-split', 'tone' => 'warning',
            'delta' => (int)$kpi['vencidos'] . ' vencidos', 'delta_tone' => (int)$kpi['vencidos'] > 0 ? 'danger' : 'success',
            'delta_icon' => 'bi-calendar-x', 'hint' => 'sin completar', 'href' => $reqUrl(['abiertos' => 1]),
        ]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => 'En riesgo', 'value' => (int)$kpi['en_riesgo'], 'icon' => 'bi-exclamation-triangle', 'tone' => 'danger',
            'delta' => '+' . (int)$kpi['riesgos_7d'], 'delta_tone' => (int)$kpi['riesgos_7d'] > 0 ? 'danger' : 'success',
            'delta_icon' => 'bi-arrow-up-right', 'hint' => 'riesgos nuevos en 7 días', 'href' => url('modules/riesgos/index.php'),
        ]) ?>
    </div>
</div>

<!-- Actividad + último despliegue -->
<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-activity"></i> Avances registrados
                <span class="card-sub">últimos 14 días</span>
                <span class="ms-auto chip" style="--tone:var(--c-brand)"><?= $totalAvances14 ?> avances</span>
            </div>
            <div class="card-body">
                <div class="chart-box"><canvas id="chartAvances" aria-label="Avances registrados por día en los últimos 14 días" role="img"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card card-glow h-100">
            <div class="card-header"><i class="bi bi-rocket-takeoff"></i> Último despliegue</div>
            <div class="card-body d-flex flex-column">
                <?php if ($deploy): ?>
                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                        <span class="deploy-version"><?= e($deploy['codigo_version']) ?></span>
                        <?= ui_badge(ESTADOS_DESPLIEGUE, $deploy['estado']) ?>
                    </div>
                    <p class="fs-sm text-muted mb-3"><?= e($deploy['descripcion']) ?></p>
                    <ul class="list-unstyled fs-sm d-grid gap-2 mb-3">
                        <li class="d-flex align-items-center gap-2"><i class="bi bi-calendar3 text-subtle"></i> <?= e(fmt_fechahora($deploy['fecha_despliegue'])) ?> <span class="text-subtle">· <?= e(tiempo_relativo($deploy['fecha_despliegue'])) ?></span></li>
                        <li class="d-flex align-items-center gap-2"><?= ui_avatar($deploy['responsable'], 'xs') ?> <?= e($deploy['responsable']) ?></li>
                        <li class="d-flex align-items-center gap-2"><i class="bi bi-camera text-subtle"></i> Snapshot de <?= (int)$deploy['snapshot'] ?> requerimientos</li>
                    </ul>
                    <div class="mt-auto p-3 rounded-3" style="background:var(--surface-2);border:1px solid var(--border)">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="fs-sm text-muted">Siguen abiertos desde este despliegue</span>
                            <strong class="fs-5 font-display"><?= $pendDesde ?></strong>
                        </div>
                    </div>
                    <a class="btn btn-soft btn-sm mt-3" href="<?= url('modules/despliegues/ver.php?id=' . (int)$deploy['id']) ?>">Comparar antes / después <i class="bi bi-arrow-right"></i></a>
                <?php else: ?>
                    <?= ui_empty('bi-rocket', 'Sin despliegues', 'Registra el primer despliegue para comparar avances.') ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Mapa de calor + distribución -->
<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-grid-3x3-gap"></i> Mapa de calor
                <span class="card-sub">prioridad × estado</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="heatmap">
                        <thead>
                            <tr>
                                <th></th>
                                <?php $corto = ['pendiente' => 'Pend.', 'en_progreso' => 'Progreso', 'en_revision' => 'Revisión', 'bloqueado' => 'Bloq.', 'completado' => 'Compl.', 'cerrado' => 'Cerrado'];
                                foreach (ESTADOS_REQ as $k => [$lbl]): ?>
                                    <th title="<?= e($lbl) ?>"><span class="dot d-block mx-auto mb-1" style="--tone:<?= tone(ESTADOS_REQ, $k) ?>"></span><?= e($corto[$k] ?? $lbl) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($heat as $prio => $fila): ?>
                            <tr>
                                <th class="row-h"><?= ui_prioridad($prio) ?></th>
                                <?php foreach ($fila as $est => $n):
                                    $a = round($n / $heatMax, 2);
                                    $t = 'var(--c-' . PRIORIDADES[$prio][2] . ')'; ?>
                                    <td>
                                        <?php if ($n > 0): ?>
                                            <a class="heat-cell" style="--tone:<?= $t ?>;--a:<?= $a ?>" href="<?= e($reqUrl(['prioridad' => $prio, 'estado' => $est])) ?>"
                                               title="<?= e($n . ' requerimiento(s) ' . label(PRIORIDADES, $prio) . ' · ' . label(ESTADOS_REQ, $est)) ?>"><?= $n ?></a>
                                        <?php else: ?>
                                            <span class="heat-cell zero">·</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                    <span class="fs-xs text-subtle">Clic en una celda para ver esos requerimientos</span>
                    <span class="heat-legend">0 <span class="scale"></span> <?= $heatMax ?></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-pie-chart"></i> Por estado</div>
            <div class="card-body">
                <div class="chart-box sm">
                    <canvas id="chartEstados" role="img" aria-label="Requerimientos por estado"></canvas>
                    <div class="donut-center"><div><strong><?= (int)$kpi['total'] ?></strong><small>total</small></div></div>
                </div>
                <div class="chart-legend mt-3">
                    <?php foreach ($estados as $k => $n): ?>
                        <span><span class="dot" style="--tone:<?= tone(ESTADOS_REQ, $k) ?>"></span><?= e(ESTADOS_REQ[$k][0]) ?> <strong class="text-body"><?= $n ?></strong></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-bar-chart"></i> Por prioridad</div>
            <div class="card-body">
                <div class="chart-box sm"><canvas id="chartPrioridades" role="img" aria-label="Requerimientos por prioridad"></canvas></div>
                <div class="chart-legend mt-3">
                    <span><span class="dot" style="--tone:var(--c-brand)"></span>Total</span>
                    <span><span class="dot" style="--tone:var(--c-success)"></span>Terminados</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- En riesgo + timeline -->
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-shield-exclamation"></i> Requerimientos en riesgo
                <a class="ms-auto fs-sm fw-normal" href="<?= url('modules/riesgos/index.php') ?>">Ver riesgos</a>
            </div>
            <?php if ($riesgo): ?>
                <ul class="list-x">
                    <?php foreach ($riesgo as $r):
                        $motivos = [];
                        if ($r['max_nivel']) $motivos[] = ui_badge(NIVELES_RIESGO, ['bajo', 'medio', 'alto', 'critico'][(int)$r['max_nivel'] - 1]);
                        if ($r['vencido']) $motivos[] = ui_chip('Vencido ' . tiempo_relativo($r['fecha_objetivo']), 'danger', 'bi-calendar-x');
                        if ($r['incidencias_criticas']) $motivos[] = ui_chip('Incidencia crítica', 'danger', 'bi-bug');
                    ?>
                        <li>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <a class="fw-semibold font-mono text-nowrap" href="<?= url('modules/requerimientos/ver.php?id=' . (int)$r['id']) ?>"><?= e($r['codigo']) ?></a>
                                    <span class="text-truncate fs-sm"><?= e($r['titulo']) ?></span>
                                </div>
                                <div class="d-flex flex-wrap gap-1"><?= implode('', $motivos) ?></div>
                            </div>
                            <div style="width:130px" class="flex-shrink-0 li-aside"><?= ui_progress($r['porcentaje_avance'], 'sm') ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-shield-check', 'Todo bajo control', 'No hay requerimientos vencidos, con riesgos abiertos ni incidencias críticas.') ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clock-history"></i> Últimos avances</div>
            <?php if ($avances): ?>
                <ul class="timeline">
                    <?php foreach ($avances as $a): ?>
                        <li>
                            <?= ui_avatar($a['usuario']) ?>
                            <div class="tl-body">
                                <div class="tl-meta"><strong class="text-body"><?= e($a['usuario']) ?></strong> · <span title="<?= e(fmt_fechahora($a['fecha_registro'])) ?>"><?= e(tiempo_relativo($a['fecha_registro'])) ?></span></div>
                                <div class="tl-text text-truncate">
                                    <a class="font-mono fw-semibold" href="<?= url('modules/requerimientos/ver.php?id=' . (int)$a['req_id']) ?>"><?= e($a['codigo']) ?></a>
                                    <?= e($a['descripcion']) ?>
                                </div>
                                <span class="pct-change">
                                    <span class="from"><?= e(fmt_pct($a['porcentaje_anterior'])) ?></span>
                                    <i class="bi bi-arrow-right text-subtle"></i>
                                    <span class="to" style="color:var(--c-<?= progress_tone((float)$a['porcentaje_nuevo']) ?>)"><?= e(fmt_pct($a['porcentaje_nuevo'])) ?></span>
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-clock-history', 'Sin avances todavía', 'Cuando el equipo técnico registre avances aparecerán aquí.') ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script type="application/json" id="dashboardData"><?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
