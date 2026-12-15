<?php
/**
 * Subir o editar una evidencia (RF01, RN03).
 * - Subir (sin ?id=): administrador, IBR y técnico (evidencia.subir).
 * - Editar (?id=N): solo la descripción (no borra ni reemplaza el archivo original).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/EvidenciaRepo.php';
require_permiso('evidencia.subir');

$repo      = new EvidenciaRepo(proyecto_id());
$esEdicion = isset($_GET['id']) || isset($_POST['id']);
$id        = $esEdicion ? input_int('id') : null;
$ev        = null;

if ($esEdicion) {
    $ev = ($id && $id > 0) ? $repo->buscar($id) : null;
    if (!$ev) {
        http_response_code(404);
        $pageTitle  = 'Evidencia no encontrada';
        $activeMenu = 'evidencias';
        $volverListado = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/evidencias/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a evidencias</a>';
        require ROOT_PATH . '/core/layout/header.php';
        echo '<div class="card">' . ui_empty('bi-search', 'Evidencia no encontrada', 'No existe o no pertenece al proyecto activo.', $volverListado) . '</div>';
        require ROOT_PATH . '/core/layout/footer.php';
        exit;
    }
    if (!EvidenciaRepo::puedeEditar($ev, user_rol(), user_id())) {
        flash('warning', 'Solo el autor o un administrador puede editar esta evidencia.');
        redirect('modules/evidencias/ver.php?id=' . $id);
    }
}

$reqs    = $esEdicion ? [] : $repo->requerimientos(user_rol() !== 'administrador');
$reqIdx  = array_column($reqs, null, 'id');
$avances = $esEdicion ? [] : $repo->avances();
$avIdx   = array_column($avances, null, 'id');

$reqPre = !$esEdicion ? input('req_id') : '';
$avPre  = !$esEdicion ? input('avance_id') : '';

$d = $esEdicion ? [
    'requerimiento_id' => (string)$ev['requerimiento_id'],
    'avance_id'        => $ev['avance_id'] !== null ? (string)$ev['avance_id'] : '',
    'descripcion'      => (string)($ev['descripcion'] ?? ''),
] : [
    'requerimiento_id' => isset($reqIdx[$reqPre]) ? $reqPre : '',
    'avance_id'        => isset($avIdx[$avPre]) ? $avPre : '',
    'descripcion'      => '',
];
$errores = [];

if (is_post()) {
    csrf_check();
    $d['descripcion'] = input('descripcion');
    if (mb_strlen($d['descripcion']) > 2000) {
        $errores['descripcion'] = 'La descripción admite hasta 2000 caracteres.';
    }

    if (!$esEdicion) {
        $d['requerimiento_id'] = input('requerimiento_id');
        $d['avance_id']        = input('avance_id');

        if ($d['requerimiento_id'] === '' || !isset($reqIdx[$d['requerimiento_id']])) {
            $errores['requerimiento_id'] = 'Elige un requerimiento del proyecto.';
        }
        if ($d['avance_id'] !== '' && !isset($avIdx[$d['avance_id']])) {
            $errores['avance_id'] = 'El avance seleccionado no es válido.';
        }

        $infoArchivo = null;
        if (!$errores) {
            try {
                $infoArchivo = upload_guardar($_FILES['archivo'] ?? []);
            } catch (RuntimeException $ex) {
                $errores['archivo'] = $ex->getMessage();
            }
        }

        if (!$errores && $infoArchivo) {
            try {
                $nuevoId = $repo->crear(
                    (int)$d['requerimiento_id'],
                    $d['avance_id'] !== '' ? (int)$d['avance_id'] : null,
                    $d['descripcion'] !== '' ? $d['descripcion'] : null,
                    $infoArchivo,
                    user_id()
                );
                flash('success', 'Evidencia subida correctamente.');
                redirect('modules/evidencias/ver.php?id=' . $nuevoId);
            } catch (Throwable $ex) {
                @unlink(ROOT_PATH . '/' . $infoArchivo['ruta_archivo']);
                $errores['general'] = $ex instanceof RuntimeException ? $ex->getMessage() : 'No se pudo guardar la evidencia.';
            }
        }
    } elseif (!$errores) {
        $cambio = $repo->actualizarDescripcion($id, $d['descripcion'] !== '' ? $d['descripcion'] : null, $ev);
        flash($cambio ? 'success' : 'info', $cambio ? 'Evidencia actualizada.' : 'No hubo cambios para guardar.');
        redirect('modules/evidencias/ver.php?id=' . $id);
    }
}

$volver      = $esEdicion ? url('modules/evidencias/ver.php?id=' . $id) : url('modules/evidencias/index.php');
$volverTexto = $esEdicion ? 'Volver al detalle' : 'Volver a evidencias';
$inval       = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$error       = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar evidencia' : 'Subir evidencia';
$activeMenu = 'evidencias';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    $esEdicion ? 'Editar evidencia' : 'Subir evidencia',
    $esEdicion
        ? $ev['nombre_archivo'] . ' · el archivo original se conserva por trazabilidad'
        : 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · imágenes, videos, PDF o documentos',
    '<a class="btn btn-soft btn-sm" href="' . e($volver) . '"><i class="bi bi-arrow-left"></i> ' . e($volverTexto) . '</a>'
);
?>

<?php if (isset($errores['general'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errores['general']) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <i class="bi <?= $esEdicion ? 'bi-pencil' : 'bi-upload' ?>"></i>
        Datos de la evidencia
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('modules/evidencias/form.php' . ($esEdicion ? '?id=' . $id : ''))) ?>"
              <?= !$esEdicion ? 'enctype="multipart/form-data"' : '' ?> class="row g-3" novalidate>
            <?= csrf_field() ?>

            <?php if (!$esEdicion): ?>
                <div class="col-md-6">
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
                <div class="col-md-6">
                    <label class="form-label" for="avance_id">Avance relacionado (opcional)</label>
                    <select class="form-select<?= $inval('avance_id') ?>" id="avance_id" name="avance_id">
                        <option value="">Sin vincular a un avance específico</option>
                        <?php foreach ($avances as $av): ?>
                            <option value="<?= (int)$av['id'] ?>" <?= $d['avance_id'] === (string)$av['id'] ? 'selected' : '' ?>>
                                <?= e($av['req_codigo'] . ' · Avance #' . $av['id'] . ' (' . fmt_pct($av['porcentaje_nuevo']) . ') · ' . fmt_fecha($av['fecha_registro'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('avance_id') ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="archivo">Archivo *</label>
                    <input class="form-control<?= $inval('archivo') ?>" type="file" id="archivo" name="archivo" required
                           accept="image/*,video/mp4,video/webm,video/quicktime,.pdf,.docx,.xlsx,.txt">
                    <div class="form-text">Máximo <?= (int)UPLOAD_MAX_MB ?> MB. Se valida el tipo real del archivo en el servidor.</div>
                    <?= $error('archivo') ?>
                </div>
            <?php else: ?>
                <div class="col-12 fs-sm text-muted">
                    <strong><?= e($ev['req_codigo']) ?></strong> · <?= e($ev['nombre_archivo']) ?> (<?= e(fmt_bytes((int)$ev['tamano_bytes'])) ?>)
                </div>
            <?php endif; ?>

            <div class="col-12">
                <label class="form-label" for="descripcion">Descripción</label>
                <textarea class="form-control<?= $inval('descripcion') ?>" id="descripcion" name="descripcion" rows="3" maxlength="2000" placeholder="Contexto de la captura, prueba o documento."><?= e($d['descripcion']) ?></textarea>
                <?= $error('descripcion') ?>
            </div>

            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <a class="btn btn-ghost" href="<?= e($volver) ?>">Cancelar</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Subir evidencia' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
