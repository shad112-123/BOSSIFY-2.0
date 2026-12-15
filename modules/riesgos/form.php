<?php
/**
 * Crear o editar un riesgo (RF03, RN03).
 * - Crear (sin ?id=): permiso riesgo.registrar (administrador y técnico; ver core/auth.php).
 * - Editar (?id=N): permiso riesgo.gestionar (administrador y técnico; cerrado solo admin).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RiesgoRepo.php';

$esEdicion = isset($_GET['id']) || isset($_POST['id']);
require_permiso($esEdicion ? 'riesgo.gestionar' : 'riesgo.registrar');

$repo   = new RiesgoRepo(proyecto_id());
$id     = $esEdicion ? input_int('id') : null;
$riesgo = null;

if ($esEdicion) {
    $riesgo = ($id && $id > 0) ? $repo->buscar($id) : null;
    if (!$riesgo) {
        http_response_code(404);
        $pageTitle  = 'Riesgo no encontrado';
        $activeMenu = 'riesgos';
        $volverListado = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/riesgos/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a riesgos</a>';
        require ROOT_PATH . '/core/layout/header.php';
        echo '<div class="card">' . ui_empty('bi-search', 'Riesgo no encontrado', 'No existe o no pertenece al proyecto activo.', $volverListado) . '</div>';
        require ROOT_PATH . '/core/layout/footer.php';
        exit;
    }
    if (!RiesgoRepo::puedeGestionar($riesgo, user_rol())) {
        flash('warning', 'Este riesgo está cerrado y solo un administrador puede editarlo.');
        redirect('modules/riesgos/ver.php?id=' . $id);
    }
}

$reqs   = $esEdicion ? [] : $repo->requerimientos(false);
$reqIdx = array_column($reqs, null, 'id');
$reqPre = !$esEdicion ? input('req_id') : '';

$d = $esEdicion ? [
    'requerimiento_id'  => (string)$riesgo['requerimiento_id'],
    'titulo'            => (string)$riesgo['titulo'],
    'descripcion'       => (string)$riesgo['descripcion'],
    'causa'             => (string)($riesgo['causa'] ?? ''),
    'impacto'           => (string)($riesgo['impacto'] ?? ''),
    'probabilidad'      => (string)$riesgo['probabilidad'],
    'nivel'             => (string)$riesgo['nivel'],
    'medida_mitigacion' => (string)($riesgo['medida_mitigacion'] ?? ''),
] : [
    'requerimiento_id'  => isset($reqIdx[$reqPre]) ? $reqPre : '',
    'titulo'            => '',
    'descripcion'       => '',
    'causa'             => '',
    'impacto'           => '',
    'probabilidad'      => 'media',
    'nivel'             => 'medio',
    'medida_mitigacion' => '',
];
$errores = [];

if (is_post()) {
    csrf_check();
    foreach (array_keys($d) as $campo) {
        if ($esEdicion && $campo === 'requerimiento_id') continue;
        $d[$campo] = input($campo);
    }

    if (!$esEdicion && ($d['requerimiento_id'] === '' || !isset($reqIdx[$d['requerimiento_id']]))) {
        $errores['requerimiento_id'] = 'Elige un requerimiento del proyecto.';
    }
    if ($d['titulo'] === '') {
        $errores['titulo'] = 'Escribe un título para el riesgo.';
    } elseif (mb_strlen($d['titulo']) > 200) {
        $errores['titulo'] = 'El título admite hasta 200 caracteres.';
    }
    if ($d['descripcion'] === '') {
        $errores['descripcion'] = 'Describe el riesgo.';
    } elseif (mb_strlen($d['descripcion']) > 5000) {
        $errores['descripcion'] = 'La descripción admite hasta 5000 caracteres.';
    }
    foreach (['causa', 'impacto', 'medida_mitigacion'] as $opt) {
        if (mb_strlen($d[$opt]) > 3000) {
            $errores[$opt] = 'Este campo admite hasta 3000 caracteres.';
        }
    }
    if (!isset(RiesgoRepo::PROBABILIDADES[$d['probabilidad']])) {
        $errores['probabilidad'] = 'Elige una probabilidad de la lista.';
    }
    if (!isset(NIVELES_RIESGO[$d['nivel']])) {
        $errores['nivel'] = 'Elige un nivel de riesgo de la lista.';
    }

    if (!$errores) {
        $datos = [
            'requerimiento_id'  => (int)$d['requerimiento_id'],
            'titulo'            => $d['titulo'],
            'descripcion'       => $d['descripcion'],
            'causa'             => $d['causa'] !== '' ? $d['causa'] : null,
            'impacto'           => $d['impacto'] !== '' ? $d['impacto'] : null,
            'probabilidad'      => $d['probabilidad'],
            'nivel'             => $d['nivel'],
            'medida_mitigacion' => $d['medida_mitigacion'] !== '' ? $d['medida_mitigacion'] : null,
        ];

        if ($esEdicion) {
            $cambio = $repo->actualizar($id, $datos, $riesgo);
            flash($cambio ? 'success' : 'info', $cambio ? 'Riesgo actualizado.' : 'No hubo cambios para guardar.');
            redirect('modules/riesgos/ver.php?id=' . $id);
        } else {
            $nuevoId = $repo->crear($datos, user_id());
            flash('success', 'Riesgo registrado.');
            redirect('modules/riesgos/ver.php?id=' . $nuevoId);
        }
    }
}

$volver      = $esEdicion ? url('modules/riesgos/ver.php?id=' . $id) : url('modules/riesgos/index.php');
$volverTexto = $esEdicion ? 'Volver al detalle' : 'Volver a riesgos';
$inval       = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$error       = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar riesgo #' . $riesgo['id'] : 'Nuevo riesgo';
$activeMenu = 'riesgos';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    $esEdicion ? 'Editar riesgo #' . $riesgo['id'] : 'Nuevo riesgo',
    $esEdicion
        ? $riesgo['req_codigo'] . ' · el estado se gestiona desde el detalle'
        : 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · registro manual de riesgo',
    '<a class="btn btn-soft btn-sm" href="' . e($volver) . '"><i class="bi bi-arrow-left"></i> ' . e($volverTexto) . '</a>'
);
?>

<div class="card">
    <div class="card-header">
        <i class="bi <?= $esEdicion ? 'bi-pencil' : 'bi-exclamation-triangle' ?>"></i>
        Datos del riesgo
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('modules/riesgos/form.php' . ($esEdicion ? '?id=' . $id : ''))) ?>" class="row g-3" novalidate>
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
                    <strong><?= e($riesgo['req_codigo']) ?></strong> · <?= e($riesgo['req_titulo']) ?>
                </div>
            <?php endif; ?>

            <div class="col-12">
                <label class="form-label" for="titulo">Título *</label>
                <input class="form-control<?= $inval('titulo') ?>" id="titulo" name="titulo" maxlength="200" required value="<?= e($d['titulo']) ?>">
                <?= $error('titulo') ?>
            </div>
            <div class="col-12">
                <label class="form-label" for="descripcion">Descripción *</label>
                <textarea class="form-control<?= $inval('descripcion') ?>" id="descripcion" name="descripcion" rows="4" maxlength="5000" required><?= e($d['descripcion']) ?></textarea>
                <?= $error('descripcion') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="causa">Causa</label>
                <textarea class="form-control<?= $inval('causa') ?>" id="causa" name="causa" rows="3" maxlength="3000"><?= e($d['causa']) ?></textarea>
                <?= $error('causa') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="impacto">Impacto</label>
                <textarea class="form-control<?= $inval('impacto') ?>" id="impacto" name="impacto" rows="3" maxlength="3000"><?= e($d['impacto']) ?></textarea>
                <?= $error('impacto') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="probabilidad">Probabilidad</label>
                <select class="form-select<?= $inval('probabilidad') ?>" id="probabilidad" name="probabilidad">
                    <?php foreach (RiesgoRepo::PROBABILIDADES as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $d['probabilidad'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $error('probabilidad') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="nivel">Nivel de riesgo</label>
                <select class="form-select<?= $inval('nivel') ?>" id="nivel" name="nivel">
                    <?php foreach (NIVELES_RIESGO as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $d['nivel'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $error('nivel') ?>
            </div>
            <div class="col-12">
                <label class="form-label" for="medida_mitigacion">Medida de mitigación</label>
                <textarea class="form-control<?= $inval('medida_mitigacion') ?>" id="medida_mitigacion" name="medida_mitigacion" rows="3" maxlength="3000"><?= e($d['medida_mitigacion']) ?></textarea>
                <?= $error('medida_mitigacion') ?>
            </div>
            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <a class="btn btn-ghost" href="<?= e($volver) ?>">Cancelar</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Registrar riesgo' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
