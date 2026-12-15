<?php
/** Panel extra del administrador en el dashboard: usuarios por rol y últimos accesos. */
$us = $repo->usuarios();
?>
<div class="card mt-3">
    <div class="card-header">
        <i class="bi bi-people"></i> Usuarios <span class="card-sub"><?= $us['inactivos'] ?> inactivo(s) o bloqueado(s)</span>
        <a class="btn btn-soft btn-sm ms-auto" href="<?= e(url('modules/usuarios/index.php')) ?>"><i class="bi bi-gear"></i> Gestionar usuarios</a>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="row g-2">
                    <?php foreach (ROLES_LABEL as $rol => $lbl): [$ic, $tn] = ROLES_UI[$rol]; $x = $us['por_rol'][$rol] ?? ['n' => 0, 'activos' => 0]; ?>
                        <div class="col-6">
                            <a class="d-flex align-items-center gap-3 p-3 rounded-3 text-reset" style="background:var(--surface-2);border:1px solid var(--border)" href="<?= e(url('modules/usuarios/index.php?rol=' . $rol)) ?>">
                                <span class="kpi-icon" style="--tone:var(--c-<?= $tn ?>)"><i class="bi <?= $ic ?>"></i></span>
                                <span><strong class="d-block fs-5 font-display"><?= (int)$x['n'] ?></strong><span class="fs-xs text-muted"><?= e($lbl) ?> · <?= (int)$x['activos'] ?> activos</span></span>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="fs-sm text-muted mb-2">Últimos accesos</div>
                <?php foreach ($us['ultimos'] as $u): ?>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <?= ui_avatar($u['nombre'], 'sm') ?>
                        <span class="fs-sm flex-grow-1 text-truncate"><?= e($u['nombre']) ?> <span class="text-subtle">· <?= e(ROLES_LABEL[$u['rol']] ?? $u['rol']) ?></span></span>
                        <span class="fs-xs text-subtle text-nowrap"><?= e(tiempo_relativo($u['ultimo_acceso'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
