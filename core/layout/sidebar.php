<?php
/**
 * Menú lateral agrupado por secciones. Cada enlace declara el permiso que necesita
 * (matriz PERMISOS de core/auth.php): cada rol ve solo lo que puede usar.
 * Para agregar una página: una línea [clave, ícono, etiqueta, ruta, permiso].
 * La clave debe coincidir con $activeMenu de la página.
 */
$menu = [
    'General' => [
        ['dashboard',      'bi-grid-1x2',             'Dashboard',       'modules/dashboard/index.php',      'dashboard.ver'],
    ],
    'Seguimiento' => [
        ['requerimientos', 'bi-kanban',               'Requerimientos',  'modules/requerimientos/index.php', 'req.ver'],
        ['avances',        'bi-graph-up-arrow',       'Avances',         'modules/avances/index.php',        'avance.ver'],
        ['evidencias',     'bi-images',               'Evidencias',      'modules/evidencias/index.php',     'evidencia.ver'],
        ['riesgos',        'bi-exclamation-triangle', 'Riesgos',         'modules/riesgos/index.php',        'riesgo.ver'],
        ['incidencias',    'bi-bug',                  'Incidencias',     'modules/incidencias/index.php',    'incidencia.ver'],
        ['despliegues',    'bi-rocket-takeoff',       'Despliegues',     'modules/despliegues/index.php',    'despliegue.ver'],
    ],
    'Análisis' => [
        ['reportes',       'bi-file-earmark-spreadsheet', 'Reportes',    'modules/reportes/index.php',       'reporte.ver'],
        ['copilot',        'bi-stars',                'BOSS Copilot',    'modules/copilot/index.php',        'copilot.usar'],
    ],
    'Administración' => [
        ['usuarios',       'bi-people',               'Usuarios',        'modules/usuarios/index.php',       'usuarios.gestionar'],
        ['ui',             'bi-palette',              'Componentes UI',  'modules/ui/index.php',             'sistema.componentes'],
    ],
];
$proy = proyecto_actual();
$rolSb = user_rol();
?>
<aside class="offcanvas-lg offcanvas-start sidebar" tabindex="-1" id="sidebar" aria-label="Menú principal">
    <div class="offcanvas-body">
        <div class="sb-inner">
            <div class="sb-brand">
                <a class="logo" href="<?= url(can('dashboard.ver') ? 'modules/dashboard/index.php' : 'modules/requerimientos/index.php') ?>">
                    <span class="logo-mark"><i class="bi bi-lightning-charge-fill"></i></span>
                    <span class="sb-hide">BOSSIFY</span>
                </a>
                <button type="button" class="btn btn-ghost btn-icon btn-sm sb-collapse-btn sb-hide d-none d-lg-inline-flex" data-sb-toggle title="Contraer menú">
                    <i class="bi bi-chevron-double-left"></i>
                </button>
                <button type="button" class="btn-close d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Cerrar"></button>
            </div>

            <?php foreach ($menu as $seccion => $items):
                $items = array_filter($items, fn($i) => can($i[4]));
                if (!$items) continue; ?>
                <nav class="sb-section">
                    <div class="sb-title"><?= e($seccion) ?></div>
                    <?php foreach ($items as [$key, $icon, $label, $href]): ?>
                        <a class="sb-link <?= $activeMenu === $key ? 'active' : '' ?>" href="<?= url($href) ?>"
                           <?= $activeMenu === $key ? 'aria-current="page"' : '' ?> data-sb-tip="<?= e($label) ?>">
                            <i class="bi <?= $icon ?>"></i>
                            <span class="sb-hide"><?= e($label) ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endforeach; ?>

            <div class="sb-footer sb-hide">
                <strong><?= e($proy['codigo'] ?? '') ?></strong> · <?= e($proy['cliente'] ?? '') ?><br>
                <?= e(ROLES_LABEL[$rolSb] ?? '') ?> · Hackathon UAI 2026
            </div>
            <button type="button" class="btn btn-ghost btn-icon mx-auto d-none" data-sb-toggle data-sb-expand title="Expandir menú">
                <i class="bi bi-chevron-double-right"></i>
            </button>
        </div>
    </div>
</aside>
