<?php
/** Dashboard del equipo técnico: lo asignado a él, lo vencido y sus incidencias. */
$k     = $repo->kpisTecnico($uid);
$mios  = $repo->asignadosA($uid);
$incid = $repo->incidenciasDe($uid);
?>
<div class="row g-3 mb-3 stagger">
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Asignados abiertos', 'value' => (int)$k['abiertos'], 'icon' => 'bi-person-workspace', 'tone' => 'brand', 'hint' => (int)$k['asignados'] . ' en total', 'href' => $reqUrl(['responsable' => $uid, 'abiertos' => 1])]) ?></div>
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Vencidos', 'value' => (int)$k['vencidos'], 'icon' => 'bi-calendar-x', 'tone' => 'danger', 'delta' => (int)$k['vencidos'] > 0 ? 'atiéndelos primero' : 'al día', 'delta_tone' => (int)$k['vencidos'] > 0 ? 'danger' : 'success']) ?></div>
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Avance promedio', 'value' => round((float)$k['promedio'], 1), 'decimals' => 1, 'suffix' => '%', 'icon' => 'bi-graph-up-arrow', 'tone' => 'accent', 'hint' => 'de tus abiertos']) ?></div>
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Tus avances (7 días)', 'value' => (int)$k['avances_7d'], 'icon' => 'bi-check2-square', 'tone' => 'success', 'hint' => (int)$k['incidencias'] . ' incidencia(s) asignada(s)', 'href' => url('modules/avances/index.php')]) ?></div>
</div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-person-workspace"></i> Asignados a ti <span class="card-sub"><?= count($mios) ?> abiertos · vencidos primero</span>
                <?php if (can('avance.registrar')): ?>
                    <a class="btn btn-primary btn-sm ms-auto" href="<?= e(url('modules/avances/form.php')) ?>"><i class="bi bi-plus-lg"></i> Registrar avance</a>
                <?php endif; ?>
            </div>
            <?php if ($mios): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Requerimiento</th><th>Estado</th><th>Avance</th><th class="d-none d-md-table-cell">Objetivo</th><th class="d-none d-lg-table-cell">Último avance</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($mios as $r): ?>
                            <tr>
                                <td>
                                    <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$r['id'])) ?>"><?= e($r['codigo']) ?></a>
                                    <?= ui_prioridad($r['prioridad']) ?>
                                    <div class="fs-sm text-truncate" style="max-width:26rem"><?= e($r['titulo']) ?></div>
                                </td>
                                <td><?= ui_estado($r['estado']) ?></td>
                                <td style="min-width:140px"><?= ui_progress($r['porcentaje_avance'], 'sm') ?></td>
                                <td class="d-none d-md-table-cell text-nowrap fs-sm">
                                    <?= e(fmt_fecha($r['fecha_objetivo'])) ?>
                                    <?php if ($r['vencido']): ?><div><?= ui_chip('Vencido', 'danger', 'bi-calendar-x') ?></div><?php endif; ?>
                                </td>
                                <td class="d-none d-lg-table-cell fs-sm text-muted text-nowrap"><?= $r['ultimo_avance'] ? e(tiempo_relativo($r['ultimo_avance'])) : 'Sin avances' ?></td>
                                <td class="text-end">
                                    <?php if (can('avance.registrar')): ?>
                                        <a class="btn btn-ghost btn-icon btn-sm" href="<?= e(url('modules/avances/form.php?req_id=' . (int)$r['id'])) ?>" title="Registrar avance" aria-label="Registrar avance en <?= e($r['codigo']) ?>"><i class="bi bi-graph-up-arrow"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?= ui_empty('bi-cup-hot', 'Nada pendiente', 'No tienes requerimientos abiertos asignados.') ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-bug"></i> Tus incidencias <span class="card-sub"><?= count($incid) ?> abiertas</span></div>
            <?php if ($incid): ?>
                <ul class="list-x">
                    <?php foreach ($incid as $i): ?>
                        <li>
                            <div class="flex-grow-1 min-w-0">
                                <a class="fs-sm fw-semibold d-block text-truncate" href="<?= e(url('modules/incidencias/ver.php?id=' . (int)$i['id'])) ?>"><?= e($i['titulo']) ?></a>
                                <div class="d-flex flex-wrap gap-1 mt-1"><span class="font-mono fs-xs text-muted"><?= e($i['codigo']) ?></span><?= ui_badge(SEVERIDADES, $i['severidad']) ?><?= ui_badge(ESTADOS_INCIDENCIA, $i['estado']) ?></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-bug', 'Sin incidencias', 'No tienes incidencias abiertas asignadas.') ?>
            <?php endif; ?>
        </div>
    </div>
</div>
