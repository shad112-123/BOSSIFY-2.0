<?php
/** Barra superior: menú móvil, buscador, selector de proyecto, notificaciones, tema y usuario. */
$proyectos = proyectos_usuario();
$proy      = proyecto_actual();
$noLeidas  = (int)db_value(
    'SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND proyecto_id = ? AND leida = 0',
    [user_id(), proyecto_id()]
);
$notifs = db_all(
    'SELECT n.id, n.titulo, n.mensaje, n.tipo, n.leida, n.creado_en, n.requerimiento_id
       FROM notificaciones n
      WHERE n.usuario_id = ? AND n.proyecto_id = ?
      ORDER BY n.leida ASC, n.creado_en DESC LIMIT 8',
    [user_id(), proyecto_id()]
);
$notifUi = [
    'incidencia' => ['bi-bug',                  'danger'],
    'riesgo'     => ['bi-exclamation-triangle', 'prioridad-alta'],
    'estado'     => ['bi-arrow-repeat',         'blue'],
    'avance'     => ['bi-graph-up-arrow',       'success'],
    'despliegue' => ['bi-rocket-takeoff',       'accent'],
];
[$rolIcon, $rolTone] = ROLES_UI[$u['rol']] ?? ['bi-person', 'neutral'];
?>
<header class="topbar">
    <button class="btn btn-ghost btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Abrir menú">
        <i class="bi bi-list fs-5"></i>
    </button>

    <form class="topbar-search d-none d-md-block" role="search" action="<?= url('modules/requerimientos/index.php') ?>" method="get">
        <i class="bi bi-search"></i>
        <input class="form-control" type="search" name="q" id="globalSearch" placeholder="Buscar requerimientos, códigos…" aria-label="Buscar" value="<?= e($_GET['q'] ?? '') ?>">
        <kbd>Ctrl K</kbd>
    </form>

    <div class="topbar-actions">
        <a class="btn btn-ghost btn-icon d-md-none" href="<?= url('modules/requerimientos/index.php') ?>" aria-label="Buscar"><i class="bi bi-search"></i></a>

        <!-- Selector de proyecto -->
        <div class="dropdown">
            <button class="btn btn-soft btn-sm project-switch" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="proj-mark"><?= e(mb_substr($proy['codigo'] ?? 'P', 0, 1)) ?></span>
                <span class="d-none d-sm-inline text-truncate"><?= e($proy['codigo'] ?? '') ?></span>
                <i class="bi bi-chevron-expand text-subtle"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end" style="min-width:260px">
                <h6 class="dropdown-header">Proyectos</h6>
                <?php foreach ($proyectos as $p): ?>
                    <form method="post" action="<?= url('modules/proyectos/cambiar.php') ?>" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="proyecto_id" value="<?= (int)$p['id'] ?>">
                        <button class="dropdown-item" type="submit">
                            <span class="proj-mark"><?= e(mb_substr($p['codigo'], 0, 1)) ?></span>
                            <span class="flex-grow-1 text-truncate">
                                <span class="d-block fw-semibold"><?= e($p['codigo']) ?></span>
                                <span class="d-block fs-xs text-muted text-truncate"><?= e($p['nombre']) ?></span>
                            </span>
                            <?php if ((int)$p['id'] === proyecto_id()): ?><i class="bi bi-check2 text-success"></i><?php endif; ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Notificaciones -->
        <div class="dropdown">
            <button class="btn btn-ghost btn-icon bell" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notificaciones (<?= $noLeidas ?> sin leer)">
                <i class="bi bi-bell fs-6"></i>
                <?php if ($noLeidas > 0): ?><span class="bell-count" id="bellCount"><?= $noLeidas > 9 ? '9+' : $noLeidas ?></span><?php endif; ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end notif-menu">
                <div class="notif-head">
                    Notificaciones
                    <?php if ($noLeidas > 0): ?>
                        <span class="chip ms-2" style="--tone:var(--c-brand)"><?= $noLeidas ?> nuevas</span>
                        <button type="button" class="btn btn-ghost btn-sm ms-auto" id="markAllRead"><i class="bi bi-check2-all"></i> Marcar leídas</button>
                    <?php endif; ?>
                </div>
                <div class="notif-list">
                    <?php foreach ($notifs as $n):
                        [$ni, $nt] = $notifUi[$n['tipo']] ?? ['bi-bell', 'brand'];
                        $href = $n['requerimiento_id'] ? url('modules/requerimientos/ver.php?id=' . (int)$n['requerimiento_id']) : '#';
                    ?>
                        <a class="notif-item <?= $n['leida'] ? '' : 'unread' ?>" href="<?= e($href) ?>">
                            <span class="notif-icon" style="--tone:var(--c-<?= $nt ?>)"><i class="bi <?= $ni ?>"></i></span>
                            <span class="flex-grow-1 min-w-0">
                                <span class="notif-title d-block"><?= e($n['titulo']) ?></span>
                                <span class="notif-msg d-block"><?= e($n['mensaje']) ?></span>
                                <span class="notif-time"><?= e(tiempo_relativo($n['creado_en'])) ?></span>
                            </span>
                            <?php if (!$n['leida']): ?><span class="dot mt-2" style="--tone:var(--c-brand)"></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$notifs): ?>
                        <?= ui_empty('bi-bell-slash', 'Sin notificaciones', 'Aquí verás asignaciones, riesgos y cambios de estado.') ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tema -->
        <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle aria-label="Cambiar tema" title="Cambiar tema claro/oscuro">
            <i class="bi bi-moon-stars theme-icon-dark"></i>
        </button>

        <!-- Usuario -->
        <div class="dropdown">
            <button class="user-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menú de usuario">
                <?= ui_avatar($u['nombre'], 'sm') ?>
                <span class="d-none d-xl-inline text-start lh-sm pe-2">
                    <span class="d-block fs-sm fw-semibold"><?= e($u['nombre']) ?></span>
                    <span class="d-block fs-xs text-muted"><?= e(ROLES_LABEL[$u['rol']] ?? $u['rol']) ?></span>
                </span>
            </button>
            <div class="dropdown-menu dropdown-menu-end" style="min-width:250px">
                <div class="d-flex align-items-center gap-3 px-3 py-2">
                    <?= ui_avatar($u['nombre'], 'lg') ?>
                    <div class="min-w-0">
                        <div class="fw-semibold text-truncate"><?= e($u['nombre']) ?></div>
                        <div class="fs-xs text-muted text-truncate"><?= e($u['correo']) ?></div>
                        <div class="mt-1"><?= ui_chip(ROLES_LABEL[$u['rol']] ?? $u['rol'], $rolTone, $rolIcon) ?></div>
                    </div>
                </div>
                <div class="dropdown-divider"></div>
                <button class="dropdown-item" type="button" data-theme-toggle><i class="bi bi-circle-half"></i> Cambiar tema</button>
                <?php if (can('usuarios.gestionar')): ?>
                    <a class="dropdown-item" href="<?= url('modules/usuarios/index.php') ?>"><i class="bi bi-people"></i> Usuarios</a>
                <?php endif; ?>
                <?php if (can('sistema.componentes')): ?>
                    <a class="dropdown-item" href="<?= url('modules/ui/index.php') ?>"><i class="bi bi-palette"></i> Componentes UI</a>
                <?php endif; ?>
                <div class="dropdown-divider"></div>
                <form method="post" action="<?= url('modules/auth/logout.php') ?>" class="m-0">
                    <?= csrf_field() ?>
                    <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</button>
                </form>
            </div>
        </div>
    </div>
</header>
