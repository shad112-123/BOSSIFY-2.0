<?php
/**
 * Registrar o editar un avance (RN01, RN02, RN03).
 * - Crear (sin ?id=): administrador y técnico (avance.registrar). Permite adjuntar evidencias.
 * - Editar (?id=N): solo la descripción (no altera porcentajes históricos).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/AvanceRepo.php';
require_permiso('avance.registrar');

$repo      = new AvanceRepo(proyecto_id());
$esEdicion = isset($_GET['id']) || isset($_POST['id']);
$id        = $esEdicion ? input_int('id') : null;
$avance    = null;

if ($esEdicion) {
    $avance = ($id && $id > 0) ? $repo->buscar($id) : null;
    if (!$avance) {
        http_response_code(404);
        $pageTitle  = 'Avance no encontrado';
        $activeMenu = 'avances';
        $volverListado = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/avances/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a avances</a>';
        require ROOT_PATH . '/core/layout/header.php';
        echo '<div class="card">' . ui_empty('bi-search', 'Avance no encontrado', 'No existe o no pertenece al proyecto activo.', $volverListado) . '</div>';
        require ROOT_PATH . '/core/layout/footer.php';
        exit;
    }
    if (!AvanceRepo::puedeEditar($avance, user_rol(), user_id())) {
        flash('warning', 'Solo el autor o un administrador puede editar este avance.');
        redirect('modules/avances/ver.php?id=' . $id);
    }
}

$reqs = $esEdicion ? [] : $repo->requerimientos(user_rol() !== 'administrador');
$reqIdx = array_column($reqs, null, 'id');
$puedeSubir = !$esEdicion && can('evidencia.subir');

$reqPre = !$esEdicion ? input('req_id') : '';
$d = $esEdicion ? [
    'requerimiento_id' => (string)$avance['requerimiento_id'],
    'porcentaje_nuevo' => (string)$avance['porcentaje_nuevo'],
    'descripcion'      => (string)$avance['descripcion'],
] : [
    'requerimiento_id' => isset($reqIdx[$reqPre]) ? $reqPre : '',
    'porcentaje_nuevo' => isset($reqIdx[$reqPre]) ? (string)(float)$reqIdx[$reqPre]['porcentaje_avance'] : '',
    'descripcion'      => '',
];
$errores = [];

if (is_post()) {
    csrf_check();
    $d['descripcion'] = input('descripcion');
    if (!$esEdicion) {
        $d['requerimiento_id'] = input('requerimiento_id');
        $d['porcentaje_nuevo'] = str_replace(',', '.', input('porcentaje_nuevo'));

        if ($d['requerimiento_id'] === '' || !isset($reqIdx[$d['requerimiento_id']])) {
            $errores['requerimiento_id'] = 'Elige un requerimiento abierto del proyecto.';
        }
        if ($d['porcentaje_nuevo'] === '' || !is_numeric($d['porcentaje_nuevo'])) {
            $errores['porcentaje_nuevo'] = 'Ingresa un porcentaje entre 0 y 100.';
        } else {
            $pctVal = (float)$d['porcentaje_nuevo'];
            if ($pctVal < 0 || $pctVal > 100) {
                $errores['porcentaje_nuevo'] = 'El porcentaje debe estar entre 0 y 100.';
            }
        }
    }

    if ($d['descripcion'] === '') {
        $errores['descripcion'] = 'Describe el avance realizado.';
    } elseif (mb_strlen($d['descripcion']) > 5000) {
        $errores['descripcion'] = 'La descripción admite hasta 5000 caracteres.';
    }

    // Subida opcional de evidencias junto con el avance
    $archivosGuardados = [];
    if (!$errores && $puedeSubir && !empty($_FILES['archivos'])) {
        $lista = upload_normalizar($_FILES['archivos']);
        if (count($lista) > 5) {
            $errores['archivos'] = 'Puedes adjuntar hasta 5 archivos por avance.';
        } else {
            try {
                foreach ($lista as $archivo) {
                    $archivosGuardados[] = upload_guardar($archivo);
                }
            } catch (RuntimeException $ex) {
                foreach ($archivosGuardados as $g) {
                    @unlink(ROOT_PATH . '/' . $g['ruta_archivo']);
                }
                $archivosGuardados = [];
                $errores['archivos'] = $ex->getMessage();
            }
        }
    }

    if (!$errores) {
        try {
            if ($esEdicion) {
                $huboCambios = $repo->actualizarDescripcion($id, $d['descripcion'], $avance);
                flash($huboCambios ? 'success' : 'info', $huboCambios ? 'Avance actualizado.' : 'No hubo cambios para guardar.');
                redirect('modules/avances/ver.php?id=' . $id);
            } else {
                $nuevoId = $repo->crear(
                    (int)$d['requerimiento_id'],
                    (float)$d['porcentaje_nuevo'],
                    $d['descripcion'],
                    user_id(),
                    $archivosGuardados
                );
                flash('success', 'Avance registrado' . ($archivosGuardados ? ' con ' . count($archivosGuardados) . ' evidencia(s).' : '.'));
                redirect('modules/avances/ver.php?id=' . $nuevoId);
            }
        } catch (Throwable $ex) {
            foreach ($archivosGuardados as $g) {
                @unlink(ROOT_PATH . '/' . $g['ruta_archivo']);
            }
            $errores['general'] = $ex instanceof RuntimeException ? $ex->getMessage() : 'No se pudo guardar el avance.';
        }
    }
}

$volver      = $esEdicion ? url('modules/avances/ver.php?id=' . $id) : url('modules/avances/index.php');
$volverTexto = $esEdicion ? 'Volver al detalle' : 'Volver a avances';
$inval       = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$error       = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar avance #' . $avance['id'] : 'Registrar avance';
$activeMenu = 'avances';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    $esEdicion ? 'Editar avance #' . $avance['id'] : 'Registrar avance',
    $esEdicion
        ? $avance['req_codigo'] . ' · los porcentajes históricos no se modifican por trazabilidad'
        : 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · actualiza el porcentaje del requerimiento al guardar',
    '<a class="btn btn-soft btn-sm" href="' . e($volver) . '"><i class="bi bi-arrow-left"></i> ' . e($volverTexto) . '</a>'
);
?>

<?php if (isset($errores['general'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errores['general']) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <i class="bi <?= $esEdicion ? 'bi-pencil' : 'bi-graph-up-arrow' ?>"></i>
        Datos del avance
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('modules/avances/form.php' . ($esEdicion ? '?id=' . $id : ''))) ?>"
              <?= $puedeSubir ? 'enctype="multipart/form-data"' : '' ?> class="row g-3" novalidate>
            <?= csrf_field() ?>

            <?php if (!$esEdicion): ?>
                <div class="col-md-8">
                    <label class="form-label" for="requerimiento_id">Requerimiento *</label>
                    <select class="form-select<?= $inval('requerimiento_id') ?>" id="requerimiento_id" name="requerimiento_id" required>
                        <option value="">Selecciona un requerimiento</option>
                        <?php foreach ($reqs as $rq): ?>
                            <option value="<?= (int)$rq['id'] ?>" <?= $d['requerimiento_id'] === (string)$rq['id'] ? 'selected' : '' ?>>
                                <?= e($rq['codigo'] . ' · ' . $rq['titulo'] . ' (' . fmt_pct($rq['porcentaje_avance']) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('requerimiento_id') ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="porcentaje_nuevo">Nuevo porcentaje (0–100) *</label>
                    <div class="input-group">
                        <input class="form-control<?= $inval('porcentaje_nuevo') ?>" type="number" step="0.5" min="0" max="100"
                               id="porcentaje_nuevo" name="porcentaje_nuevo" required value="<?= e($d['porcentaje_nuevo']) ?>" placeholder="Ej. 65">
                        <span class="input-group-text">%</span>
                        <?= $error('porcentaje_nuevo') ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="col-12">
                    <div class="d-flex flex-wrap align-items-center gap-3 fs-sm text-muted">
                        <span><strong><?= e($avance['req_codigo']) ?></strong> · <?= e($avance['req_titulo']) ?></span>
                        <span class="pct-change">
                            <span class="from"><?= e(fmt_pct($avance['porcentaje_anterior'])) ?></span>
                            <i class="bi bi-arrow-right text-subtle"></i>
                            <span class="to" style="color:var(--c-<?= progress_tone((float)$avance['porcentaje_nuevo']) ?>)"><?= e(fmt_pct($avance['porcentaje_nuevo'])) ?></span>
                        </span>
                    </div>
                </div>
            <?php endif; ?>

            <div class="col-12">
                <label class="form-label" for="descripcion">Descripción del avance *</label>
                <textarea class="form-control<?= $inval('descripcion') ?>" id="descripcion" name="descripcion" rows="4" maxlength="5000" required placeholder="Qué se completó, pruebas realizadas o bloqueos encontrados."><?= e($d['descripcion']) ?></textarea>
                <?= $error('descripcion') ?>
            </div>

            <?php if ($puedeSubir): ?>
                <div class="col-12">
                    <label class="form-label" for="archivos">Evidencias (opcional · hasta 5 archivos)</label>
                    <input class="form-control<?= $inval('archivos') ?>" type="file" id="archivos" name="archivos[]" multiple
                           accept="image/*,video/mp4,video/webm,video/quicktime,.pdf,.docx,.xlsx,.txt">
                    <div class="form-text">Imágenes, videos, PDF o documentos (máx. <?= (int)UPLOAD_MAX_MB ?> MB por archivo).</div>
                    <?= $error('archivos') ?>
                </div>
            <?php endif; ?>

            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <a class="btn btn-ghost" href="<?= e($volver) ?>">Cancelar</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Registrar avance' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
