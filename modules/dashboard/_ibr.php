<?php
/** Dashboard del personal IBR: lo que espera su validación (conformidad, cierre, evidencias) y sus requerimientos. */
$k      = $repo->kpisIbr($uid);
$cola   = $repo->porValidar();
$evPend = $repo->evidenciasPendientes(8);
$mios   = $repo->creadosPor($uid);
?>
<div class="row g-3 mb-3 stagger">
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Por dar conformidad', 'value' => (int)$k['en_revision'], 'icon' => 'bi-patch-check', 'tone' => 'warning', 'hint' => 'en revisión', 'href' => $reqUrl(['estado' => 'en_revision'])]) ?></div>
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Por cerrar', 'value' => (int)$k['por_cerrar'], 'icon' => 'bi-lock', 'tone' => 'violet', 'hint' => 'completados', 'href' => $reqUrl(['estado' => 'completado'])]) ?></div>
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Evidencias por validar', 'value' => (int)$k['evidencias_pendientes'], 'icon' => 'bi-images', 'tone' => 'accent', 'href' => url('modules/evidencias/index.php?estado=pendiente')]) ?></div>
    <div class="col-6 col-xl-3"><?= ui_kpi(['label' => 'Tus requerimientos', 'value' => (int)$k['mios'], 'icon' => 'bi-kanban', 'tone' => 'brand', 'hint' => (int)$k['mios_abiertos'] . ' abiertos']) ?></div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-hourglass-split"></i> Esperan tu validación <span class="card-sub"><?= count($cola) ?></span></div>
            <?php if ($cola): ?>
                <ul class="list-x">
                    <?php foreach ($cola as $r): ?>
                        <li>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <a class="font-mono fw-semibold text-nowrap" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$r['id'])) ?>"><?= e($r['codigo']) ?></a>
                                    <span class="fs-sm text-truncate"><?= e($r['titulo']) ?></span>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <?= ui_estado($r['estado']) ?>
                                    <?= ui_chip($r['estado'] === 'en_revision' ? 'Dar conformidad u observar' : 'Listo para cerrar', $r['estado'] === 'en_revision' ? 'warning' : 'violet', $r['estado'] === 'en_revision' ? 'bi-patch-check' : 'bi-lock') ?>
                                </div>
                            </div>
                            <div style="width:130px" class="flex-shrink-0 li-aside"><?= ui_progress($r['porcentaje_avance'], 'sm') ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-check2-all', 'Nada por validar', 'Cuando el equipo técnico envíe algo a revisión aparecerá aquí.') ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-images"></i> Evidencias por validar <span class="card-sub"><?= (int)$k['evidencias_pendientes'] ?></span></div>
            <?php if ($evPend): ?>
                <ul class="list-x">
                    <?php foreach ($evPend as $ev): ?>
                        <li>
                            <i class="bi <?= $ev['tipo_archivo'] === 'video' ? 'bi-camera-video' : ($ev['tipo_archivo'] === 'imagen' ? 'bi-image' : 'bi-file-earmark') ?> text-subtle"></i>
                            <div class="flex-grow-1 min-w-0">
                                <a class="fs-sm fw-semibold d-block text-truncate" href="<?= e(url('modules/evidencias/ver.php?id=' . (int)$ev['id'])) ?>"><?= e($ev['nombre_archivo']) ?></a>
                                <div class="fs-xs text-subtle"><span class="font-mono"><?= e($ev['codigo']) ?></span> · <?= e($ev['usuario']) ?> · <?= e(tiempo_relativo($ev['creado_en'])) ?></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-patch-check', 'Todo validado', 'No hay evidencias pendientes de validación.') ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-kanban"></i> Tus requerimientos <span class="card-sub"><?= count($mios) ?></span>
                <?php if (can('req.crear')): ?>
                    <a class="btn btn-primary btn-sm ms-auto" href="<?= e(url('modules/requerimientos/form.php')) ?>"><i class="bi bi-plus-lg"></i> Nuevo requerimiento</a>
                <?php endif; ?>
            </div>
            <?php if ($mios): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Código</th><th>Título</th><th>Prioridad</th><th>Estado</th><th>Avance</th><th class="d-none d-md-table-cell">Responsable</th><th class="d-none d-md-table-cell">Objetivo</th></tr></thead>
                        <tbody>
                        <?php foreach ($mios as $r): ?>
                            <tr>
                                <td class="font-mono fw-semibold text-nowrap"><a href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$r['id'])) ?>"><?= e($r['codigo']) ?></a></td>
                                <td style="min-width:220px"><?= e($r['titulo']) ?></td>
                                <td><?= ui_prioridad($r['prioridad']) ?></td>
                                <td><?= ui_estado($r['estado']) ?></td>
                                <td style="min-width:140px"><?= ui_progress($r['porcentaje_avance'], 'sm') ?></td>
                                <td class="d-none d-md-table-cell fs-sm text-nowrap"><?= $r['responsable'] ? e($r['responsable']) : '<span class="text-subtle">Sin asignar</span>' ?></td>
                                <td class="d-none d-md-table-cell fs-sm text-nowrap"><?= e(fmt_fecha($r['fecha_objetivo'])) ?><?= $r['vencido'] ? ' ' . ui_chip('Vencido', 'danger') : '' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?= ui_empty('bi-kanban', 'Aún no creaste requerimientos', 'Crea el primero para que el equipo técnico empiece a trabajar.') ?>
            <?php endif; ?>
        </div>
    </div>
</div>
