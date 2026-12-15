<?php
/**
 * Catálogo interno de componentes (guía visual para el equipo).
 * Cada bloque muestra el resultado y el código PHP para copiarlo.
 */
require __DIR__ . '/../../core/bootstrap.php';
require_permiso('sistema.componentes');

/** Bloque de código para copiar. */
function snippet(string $code): string
{
    return '<pre class="code-block mt-3 mb-0"><code>' . e(trim($code)) . '</code></pre>';
}

$catalogos = [
    'ESTADOS_REQ'        => ['Estado de requerimiento', ESTADOS_REQ],
    'PRIORIDADES'        => ['Prioridad / severidad', PRIORIDADES],
    'NIVELES_RIESGO'     => ['Nivel de riesgo', NIVELES_RIESGO],
    'ESTADOS_RIESGO'     => ['Estado de riesgo', ESTADOS_RIESGO],
    'ESTADOS_INCIDENCIA' => ['Estado de incidencia', ESTADOS_INCIDENCIA],
    'ESTADOS_DESPLIEGUE' => ['Estado de despliegue', ESTADOS_DESPLIEGUE],
    'ESTADOS_EVIDENCIA'  => ['Validación de evidencia', ESTADOS_EVIDENCIA],
];
$semanticos = ['brand', 'accent', 'success', 'warning', 'orange', 'danger', 'info', 'blue', 'violet', 'neutral'];

$pageTitle  = 'Componentes UI';
$activeMenu = 'ui';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head('Componentes UI', 'Guía visual de BOSSIFY: copia el código de cada bloque. Funciones en core/ui.php, tokens en assets/css/app.css.',
    '<button class="btn btn-soft btn-sm" data-theme-toggle><i class="bi bi-circle-half"></i> Probar tema claro/oscuro</button>');
?>

<div class="row g-3">
    <!-- Colores -->
    <div class="col-12">
        <div class="card">
            <div class="card-header"><i class="bi bi-palette2"></i> Tokens de color <span class="card-sub">var(--c-…)</span></div>
            <div class="card-body">
                <h6 class="fs-sm text-muted mb-2">Semánticos</h6>
                <div class="row g-2 mb-4">
                    <?php foreach ($semanticos as $t): ?>
                        <div class="col-4 col-md-2 col-xl-1">
                            <div class="swatch" style="--tone:var(--c-<?= $t ?>)"></div>
                            <code class="fs-xs d-block mt-1"><?= $t ?></code>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="row g-4">
                    <div class="col-md-6">
                        <h6 class="fs-sm text-muted mb-2">Estados de requerimiento</h6>
                        <div class="row g-2">
                            <?php foreach (ESTADOS_REQ as $k => [$l, , $t]): ?>
                                <div class="col-4 col-sm-2"><div class="swatch" style="--tone:var(--c-<?= $t ?>)"></div><span class="fs-xs d-block mt-1"><?= e($l) ?></span></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h6 class="fs-sm text-muted mb-2">Prioridades</h6>
                        <div class="row g-2">
                            <?php foreach (PRIORIDADES as $k => [$l, , $t]): ?>
                                <div class="col-3"><div class="swatch" style="--tone:var(--c-<?= $t ?>)"></div><span class="fs-xs d-block mt-1"><?= e($l) ?></span></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?= snippet('<span style="color: var(--c-estado-bloqueado)">…</span>     /* CSS */
cssVar(\'--c-prioridad-alta\')                          // JS (Chart.js)
tone(PRIORIDADES, \'alta\')  // → "var(--c-prioridad-alta)"  (PHP)') ?>
            </div>
        </div>
    </div>

    <!-- Chips -->
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-tags"></i> Badges de estado y prioridad</div>
            <div class="card-body">
                <?php foreach ($catalogos as $const => [$titulo, $cat]): ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="fs-xs text-subtle" style="width:170px"><?= e($titulo) ?> <code class="d-block"><?= $const ?></code></span>
                        <?php foreach ($cat as $k => $_) echo ui_badge($cat, $k); ?>
                    </div>
                <?php endforeach; ?>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="fs-xs text-subtle" style="width:170px">Genéricos</span>
                    <?= ui_chip('Nuevo', 'brand', 'bi-stars') ?>
                    <?= ui_chip('Automático', 'accent', 'bi-cpu') ?>
                    <?= ui_chip('En línea', 'success', null, true) ?>
                    <?= ui_chip('REQ-004', 'neutral') ?>
                </div>
                <?= snippet('<?= ui_estado($req[\'estado\']) ?>
<?= ui_prioridad($req[\'prioridad\']) ?>
<?= ui_badge(NIVELES_RIESGO, $riesgo[\'nivel\']) ?>
<?= ui_badge(ESTADOS_INCIDENCIA, $inc[\'estado\']) ?>
<?= ui_chip(\'Automático\', \'accent\', \'bi-cpu\') ?>   // texto, token, ícono
<?= label(ESTADOS_REQ, \'en_progreso\') ?>          // "En progreso" (texto plano, p. ej. Excel)') ?>
            </div>
        </div>
    </div>

    <!-- Progreso -->
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-reception-4"></i> Barra de progreso <span class="card-sub">RF02</span></div>
            <div class="card-body d-grid gap-3">
                <?php foreach ([0, 15, 45, 75, 100] as $p): ?>
                    <?= ui_progress($p) ?>
                <?php endforeach; ?>
                <div class="d-flex gap-3 align-items-center"><span class="fs-xs text-subtle" style="width:40px">sm</span><div class="flex-grow-1"><?= ui_progress(65, 'sm') ?></div></div>
                <div class="d-flex gap-3 align-items-center"><span class="fs-xs text-subtle" style="width:40px">lg</span><div class="flex-grow-1"><?= ui_progress(85, 'lg') ?></div></div>
                <p class="fs-xs text-muted mb-0">Color automático: &lt;30 % rojo · 30–59 % ámbar · 60–99 % azul · 100 % verde.</p>
                <?= snippet('<?= ui_progress($req[\'porcentaje_avance\']) ?>
<?= ui_progress(65, \'sm\') ?>          // tamaños: sm | md | lg
<?= ui_progress(65, \'md\', false) ?>   // sin etiqueta') ?>
            </div>
        </div>
    </div>

    <!-- KPIs -->
    <div class="col-12">
        <div class="card">
            <div class="card-header"><i class="bi bi-speedometer"></i> Tarjeta KPI <span class="card-sub">el número se anima al cargar</span></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-6 col-xl-3"><?= ui_kpi(['label' => 'Requerimientos', 'value' => 15, 'icon' => 'bi-kanban', 'tone' => 'brand', 'delta' => '+3', 'delta_tone' => 'success', 'delta_icon' => 'bi-arrow-up-right', 'hint' => 'en 7 días']) ?></div>
                    <div class="col-sm-6 col-xl-3"><?= ui_kpi(['label' => 'Avance promedio', 'value' => 57.3, 'decimals' => 1, 'suffix' => '%', 'icon' => 'bi-graph-up-arrow', 'tone' => 'accent', 'delta' => '+8.2 pts', 'delta_tone' => 'success', 'hint' => 'desde v1.1.0']) ?></div>
                    <div class="col-sm-6 col-xl-3"><?= ui_kpi(['label' => 'Pendientes', 'value' => 11, 'icon' => 'bi-hourglass-split', 'tone' => 'warning', 'delta' => '3 vencidos', 'delta_tone' => 'danger', 'delta_icon' => 'bi-calendar-x']) ?></div>
                    <div class="col-sm-6 col-xl-3"><?= ui_kpi(['label' => 'Evidencias', 'value' => 42, 'icon' => 'bi-images', 'tone' => 'violet']) ?></div>
                </div>
                <?= snippet('<?= ui_kpi([
    \'label\' => \'Avance promedio\', \'value\' => 57.3, \'decimals\' => 1, \'suffix\' => \'%\',
    \'icon\' => \'bi-graph-up-arrow\', \'tone\' => \'accent\',
    \'delta\' => \'+8.2 pts\', \'delta_tone\' => \'success\', \'delta_icon\' => \'bi-arrow-up-right\',
    \'hint\' => \'desde v1.1.0\', \'href\' => url(\'modules/...\'),   // opcionales
]) ?>') ?>
            </div>
        </div>
    </div>

    <!-- Avatares -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-person-circle"></i> Avatar de iniciales</div>
            <div class="card-body">
                <div class="d-flex align-items-end gap-3 flex-wrap mb-3">
                    <?php foreach (['xs', 'sm', 'md', 'lg', 'xl'] as $s): ?>
                        <div class="text-center"><?= ui_avatar('Luis Ramírez', $s) ?><code class="fs-xs d-block mt-1"><?= $s ?></code></div>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <?php foreach (['Carla Mendoza', 'Jorge Salinas', 'María Quispe', 'Diego Huamán', 'Patricia Vargas', 'Ana Torres'] as $n) echo ui_avatar($n, 'md', true); ?>
                </div>
                <p class="fs-xs text-muted mt-3 mb-0">El color sale del nombre: la misma persona siempre tiene el mismo color.</p>
                <?= snippet('<?= ui_avatar($a[\'usuario\']) ?>
<?= ui_avatar(\'Luis Ramírez\', \'lg\', true) ?>   // tamaño, tooltip con el nombre') ?>
            </div>
        </div>
    </div>

    <!-- Estado vacío -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-inbox"></i> Estado vacío</div>
            <?= ui_empty('bi-images', 'Sin evidencias', 'Sube imágenes o videos del avance para dejar constancia.', '<button class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Subir evidencia</button>') ?>
            <div class="card-body pt-0">
                <?= snippet('<?= ui_empty(\'bi-images\', \'Sin evidencias\', \'Sube imágenes o videos…\',
    \'<a class="btn btn-primary btn-sm" href="…">Subir evidencia</a>\') ?>') ?>
            </div>
        </div>
    </div>

    <!-- Botones y formularios -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-ui-radios"></i> Botones y formularios</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button class="btn btn-primary"><i class="bi bi-plus-lg"></i> Primario</button>
                    <button class="btn btn-soft"><i class="bi bi-funnel"></i> Soft</button>
                    <button class="btn btn-ghost"><i class="bi bi-three-dots"></i> Ghost</button>
                    <button class="btn btn-outline-danger"><i class="bi bi-x-lg"></i> Peligro</button>
                    <button class="btn btn-soft btn-icon" aria-label="Editar"><i class="bi bi-pencil"></i></button>
                </div>
                <div class="row g-2">
                    <div class="col-sm-6"><label class="form-label">Texto</label><input class="form-control" placeholder="Título del requerimiento"></div>
                    <div class="col-sm-6"><label class="form-label">Selección</label><select class="form-select"><?php foreach (PRIORIDADES as $k => [$l]) echo '<option>' . e($l) . '</option>'; ?></select></div>
                </div>
                <?= snippet('<button class="btn btn-primary"><i class="bi bi-plus-lg"></i> Nuevo</button>
<button class="btn btn-soft">…</button>   <button class="btn btn-ghost">…</button>
<button class="btn btn-soft btn-icon" aria-label="Editar"><i class="bi bi-pencil"></i></button>') ?>
            </div>
        </div>
    </div>

    <!-- Estructura de página -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-layout-text-window"></i> Estructura de una página</div>
            <div class="card-body">
                <?= snippet('<?php
require __DIR__ . \'/../../core/bootstrap.php\';
require_permiso(\'req.crear\');           // o require_login()

$pageTitle  = \'Requerimientos\';
$activeMenu = \'requerimientos\';          // resalta el menú
require ROOT_PATH . \'/core/layout/header.php\';

echo ui_page_head(\'Requerimientos\', \'Proyecto BOSS\',
    \'<a class="btn btn-primary btn-sm" href="form.php"><i class="bi bi-plus-lg"></i> Nuevo</a>\');
?>
<div class="card">
    <div class="card-header"><i class="bi bi-kanban"></i> Título <span class="card-sub">detalle</span></div>
    <div class="card-body">…</div>
</div>
<?php require ROOT_PATH . \'/core/layout/footer.php\'; ?>') ?>
            </div>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
