<?php
/**
 * Reportar o editar una incidencia (RN03).
 * - Reportar (sin ?id=): administrador, IBR y técnico (incidencia.registrar).
 * - Editar (?id=N): administrador, técnico (no cerradas) o autor IBR (abierta/en_proceso).
 * - Asignar técnico: solo administrador y técnico (incidencia.gestionar).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/IncidenciaRepo.php';

$esEdicion = isset($_GET['id']) || isset($_POST['id']);
if ($esEdicion) {
    require_login();
    if (!can('incidencia.registrar') && !can('incidencia.gestionar')) {
        require_permiso('incidencia.gestionar');
    }
} else {
    require_permiso('incidencia.registrar');
}

$repo          = new IncidenciaRepo(proyecto_id());
$puedeAsignar  = can('incidencia.gestionar');
$tecnicos      = $puedeAsignar ? $repo->tecnicos() : [];
$id            = $esEdicion ? input_int('id') : null;
$inc           = null;

if ($esEdicion) {
    $inc = ($id && $id > 0) ? $repo->buscar($id) : null;
    if (!$inc) {
        http_response_code(404);
        $pageTitle  = 'Incidencia no encontrada';
        $activeMenu = 'incidencias';
        $volverListado = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/incidencias/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a incidencias</a>';
        require ROOT_PATH . '/core/layout/header.php';
        echo '<div class="card">' . ui_empty('bi-search', 'Incidencia no encontrada', 'No existe o no pertenece al proyecto activo.', $volverListado) . '</div>';
        require ROOT_PATH . '/core/layout/footer.php';
        exit;
    }
    if (!IncidenciaRepo::puedeEditar($inc, user_rol(), user_id())) {
        flash('warning', 'No tienes permiso para editar esta incidencia.');
        redirect('modules/incidencias/ver.php?id=' . $id);
    }
    if ($puedeAsignar && $inc['asignado_a'] !== null && !isset($tecnicos[(int)$inc['asignado_a']])) {
        $tecnicos[(int)$inc['asignado_a']] = $inc['asignado'] . ' (inactivo)';
    }
}

$reqs   = $esEdicion ? [] : $repo->requerimientos();
$reqIdx = array_column($reqs, null, 'id');
$reqPre = !$esEdicion ? input('req_id') : '';

$d = $esEdicion ? [
    'requerimiento_id' => (string)$inc['requerimiento_id'],
    'titulo'           => (string)$inc['titulo'],
    'descripcion'      => (string)$inc['descripcion'],
    'severidad'        => (string)$inc['severidad'],
    'asignado_a'       => $inc['asignado_a'] !== null ? (string)$inc['asignado_a'] : '',
] : [
    'requerimiento_id' => isset($reqIdx[$reqPre]) ? $reqPre : '',
    'titulo'           => '',
    'descripcion'      => '',
    'severidad'        => 'media',
    'asignado_a'       => '',
];
$errores = [];

if (is_post()) {
    csrf_check();
    foreach (array_keys($d) as $campo) {
        if ($esEdicion && $campo === 'requerimiento_id') continue;
        $d[$campo] = input($campo);
    }
    if (!$puedeAsignar) {
        $d['asignado_a'] = $esEdicion && $inc['asignado_a'] !== null ? (string)$inc['asignado_a'] : '';
    }

    if (!$esEdicion && ($d['requerimiento_id'] === '' || !isset($reqIdx[$d['requerimiento_id']]))) {
        $errores['requerimiento_id'] = 'Elige un requerimiento del proyecto.';
    }
    if ($d['titulo'] === '') {
        $errores['titulo'] = 'Escribe un título para la incidencia.';
    } elseif (mb_strlen($d['titulo']) > 200) {
        $errores['titulo'] = 'El título admite hasta 200 caracteres.';
    }
    if ($d['descripcion'] === '') {
        $errores['descripcion'] = 'Describe la incidencia y cómo reproducirla.';
    } elseif (mb_strlen($d['descripcion']) > 5000) {
        $errores['descripcion'] = 'La descripción admite hasta 5000 caracteres.';
    }
    if (!isset(SEVERIDADES[$d['severidad']])) {
        $errores['severidad'] = 'Elige una severidad de la lista.';
    }
    if ($puedeAsignar && $d['asignado_a'] !== '' && !isset($tecnicos[$d['asignado_a']])) {
        $errores['asignado_a'] = 'Elige un técnico del proyecto.';
    }

    if (!$errores) {
        $datos = [
            'requerimiento_id' => (int)$d['requerimiento_id'],
            'titulo'           => $d['titulo'],
            'descripcion'      => $d['descripcion'],
            'severidad'        => $d['severidad'],
            'asignado_a'       => $d['asignado_a'] !== '' ? (int)$d['asignado_a'] : null,
        ];

        if ($esEdicion) {
            $cambio = $repo->actualizar($id, $datos, $puedeAsignar, $inc, $tecnicos);
            flash($cambio ? 'success' : 'info', $cambio ? 'Incidencia actualizada.' : 'No hubo cambios para guardar.');
            redirect('modules/incidencias/ver.php?id=' . $id);
        } else {
            $nuevoId = $repo->crear($datos, user_id());
            flash('success', 'Incidencia reportada.');
            redirect('modules/incidencias/ver.php?id=' . $nuevoId);
        }
    }
}

$volver      = $esEdicion ? url('modules/incidencias/ver.php?id=' . $id) : url('modules/incidencias/index.php');
$volverTexto = $esEdicion ? 'Volver al detalle' : 'Volver a incidencias';
$inval       = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$error       = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar incidencia #' . $inc['id'] : 'Reportar incidencia';
$activeMenu = 'incidencias';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    $esEdicion ? 'Editar incidencia #' . $inc['id'] : 'Reportar incidencia',
    $esEdicion
        ? $inc['req_codigo'] . ' · el estado se gestiona desde el detalle'
        : 'Proyecto ' . (proyecto_actual()['codigo'] ?? ''),
    '<a class="btn btn-soft btn-sm" href="' . e($volver) . '"><i class="bi bi-arrow-left"></i> ' . e($volverTexto) . '</a>'
);
?>

<div class="card">
    <div class="card-header">
        <i class="bi <?= $esEdicion ? 'bi-pencil' : 'bi-bug' ?>"></i>
        Datos de la incidencia
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('modules/incidencias/form.php' . ($esEdicion ? '?id=' . $id : ''))) ?>" class="row g-3" novalidate>
            <?= csrf_field() ?>

            <?php if (!$esEdicion): ?>
                <div class="col-12">
                    <label class="form-label" for="requerimiento_id">Requerimiento *</label>
                    <select class="form-select<?= $inval('requerimiento_id') ?>" id="requerimiento_id" name="requerimiento_id" required>
                        <option value="">Selecciona un requerimiento</option>
                        <?php foreach ($reqs as $rq): ?>
                            <option value="<?= (int)$rq['id'] ?>" <?= $d['requerimiento_id'] === (string)$rq['id'] ? 'selected' : '' ?>>
                                <?= e($rq['codigo'] . ' · ' . $rq['titulo']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('requerimiento_id') ?>
                </div>
            <?php else: ?>
                <div class="col-12 fs-sm text-muted">
                    <strong><?= e($inc['req_codigo']) ?></strong> · <?= e($inc['req_titulo']) ?>
                </div>
            <?php endif; ?>

            <div class="col-12">
                <label class="form-label" for="titulo">Título *</label>
                <input class="form-control<?= $inval('titulo') ?>" id="titulo" name="titulo" maxlength="200" required value="<?= e($d['titulo']) ?>">
                <?= $error('titulo') ?>
            </div>
            <div class="col-12">
                <label class="form-label" for="descripcion">Descripción *</label>
                <textarea class="form-control<?= $inval('descripcion') ?>" id="descripcion" name="descripcion" rows="4" maxlength="5000" required placeholder="Pasos para reproducir, resultado esperado y resultado obtenido."><?= e($d['descripcion']) ?></textarea>
                <?= $error('descripcion') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="severidad">Severidad</label>
                <select class="form-select<?= $inval('severidad') ?>" id="severidad" name="severidad">
                    <?php foreach (SEVERIDADES as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $d['severidad'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $error('severidad') ?>
            </div>
            <?php if ($puedeAsignar): ?>
                <div class="col-md-6">
                    <label class="form-label" for="asignado_a">Asignar a</label>
                    <select class="form-select<?= $inval('asignado_a') ?>" id="asignado_a" name="asignado_a">
                        <option value="">Sin asignar</option>
                        <?php foreach ($tecnicos as $tid => $nombre): ?>
                            <option value="<?= (int)$tid ?>" <?= $d['asignado_a'] === (string)$tid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('asignado_a') ?>
                </div>
            <?php endif; ?>
            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <a class="btn btn-ghost" href="<?= e($volver) ?>">Cancelar</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Reportar incidencia' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
