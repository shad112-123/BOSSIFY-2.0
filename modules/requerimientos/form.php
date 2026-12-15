<?php
/**
 * Crear o editar un requerimiento.
 * - Crear (sin ?id=): administrador e IBR (req.crear).
 * - Editar (?id=N): administrador e IBR (req.editar); si está cerrado, solo administrador.
 * - El responsable solo lo puede asignar/cambiar el administrador.
 * - El porcentaje de avance no se edita aquí.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RequerimientoRepo.php';

$esEdicion = isset($_GET['id']) || isset($_POST['id']);
require_permiso($esEdicion ? 'req.editar' : 'req.crear');

$repo           = new RequerimientoRepo(proyecto_id());
$puedeAsignar   = can('req.asignar') && RequerimientoRepo::puedeAsignar(user_rol());
$puedePriorizar = can('req.priorizar');
$puedeAdjuntar  = can('req.adjuntar');   // RF01 / CA01: imágenes, videos y documentos del requerimiento
$tecnicos       = $puedeAsignar ? $repo->tecnicos() : [];

$id  = $esEdicion ? input_int('id') : null;
$req = null;

if ($esEdicion) {
    $req = ($id && $id > 0) ? $repo->buscar($id) : null;
    if (!$req) {
        http_response_code(404);
        $pageTitle  = 'Requerimiento no encontrado';
        $activeMenu = 'requerimientos';
        $volverListado = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/requerimientos/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver al listado</a>';
        require ROOT_PATH . '/core/layout/header.php';
        echo '<div class="card">' . ui_empty('bi-search', 'Requerimiento no encontrado', 'No existe o no pertenece al proyecto activo.', $volverListado) . '</div>';
        require ROOT_PATH . '/core/layout/footer.php';
        exit;
    }
    if (!RequerimientoRepo::puedeEditar($req, user_rol())) {
        flash('warning', 'Este requerimiento está cerrado y solo un administrador puede editarlo.');
        redirect('modules/requerimientos/ver.php?id=' . $id);
    }
    // Si tenía un responsable que ya no está en la lista de activos, se conserva como opción válida
    if ($puedeAsignar && $req['responsable_id'] !== null && !isset($tecnicos[(int)$req['responsable_id']])) {
        $tecnicos[(int)$req['responsable_id']] = $req['responsable'] . ' (inactivo)';
    }
}

$d = $esEdicion ? [
    'titulo'         => (string)$req['titulo'],
    'descripcion'    => (string)$req['descripcion'],
    'criterios'      => (string)($req['criterios_aceptacion'] ?? ''),
    'prioridad'      => (string)$req['prioridad'],
    'responsable_id' => $req['responsable_id'] !== null ? (string)$req['responsable_id'] : '',
    'fecha_inicio'   => (string)($req['fecha_inicio'] ?? ''),
    'fecha_objetivo' => (string)($req['fecha_objetivo'] ?? ''),
] : [
    'titulo' => '', 'descripcion' => '', 'criterios' => '', 'prioridad' => 'media',
    'responsable_id' => '', 'fecha_inicio' => '', 'fecha_objetivo' => '',
];
$errores = [];

if (is_post()) {
    csrf_check();
    foreach (array_keys($d) as $campo) {
        $d[$campo] = input($campo);
    }
    // Se ignoran campos no permitidos aunque lleguen manipulados en el envío
    if (!$puedeAsignar) {
        $d['responsable_id'] = $esEdicion && $req['responsable_id'] !== null ? (string)$req['responsable_id'] : '';
    }
    if (!$puedePriorizar) {
        $d['prioridad'] = $esEdicion ? (string)$req['prioridad'] : 'media';
    }

    if ($d['titulo'] === '') {
        $errores['titulo'] = 'Escribe un título.';
    } elseif (mb_strlen($d['titulo']) > 200) {
        $errores['titulo'] = 'El título admite hasta 200 caracteres.';
    }
    if ($d['descripcion'] === '') {
        $errores['descripcion'] = 'Escribe una descripción.';
    } elseif (mb_strlen($d['descripcion']) > 5000) {
        $errores['descripcion'] = 'La descripción admite hasta 5000 caracteres.';
    }
    if (mb_strlen($d['criterios']) > 5000) {
        $errores['criterios'] = 'Los criterios admiten hasta 5000 caracteres.';
    }
    if (!isset(PRIORIDADES[$d['prioridad']])) {
        $errores['prioridad'] = 'Elige una prioridad de la lista.';
    }
    if ($puedeAsignar && $d['responsable_id'] !== '' && !isset($tecnicos[$d['responsable_id']])) {
        $errores['responsable_id'] = 'Elige un técnico del proyecto.';
    }
    foreach (['fecha_inicio', 'fecha_objetivo'] as $campo) {
        if ($d[$campo] !== '' && !valid_date($d[$campo])) {
            $errores[$campo] = 'La fecha no es válida.';
        }
    }
    if (!isset($errores['fecha_inicio'], $errores['fecha_objetivo'])
        && valid_date($d['fecha_inicio']) && valid_date($d['fecha_objetivo'])
        && $d['fecha_objetivo'] < $d['fecha_inicio']) {
        $errores['fecha_objetivo'] = 'No puede ser anterior a la fecha de inicio.';
    }

    // Adjuntos opcionales (imágenes, videos, PDF): se validan antes de guardar el requerimiento
    $adjuntos = [];
    if (!$errores && $puedeAdjuntar && !empty($_FILES['adjuntos'])) {
        $lista = upload_normalizar($_FILES['adjuntos']);
        if (count($lista) > 5) {
            $errores['adjuntos'] = 'Puedes adjuntar hasta 5 archivos a la vez.';
        } else {
            try {
                foreach ($lista as $archivo) {
                    $adjuntos[] = upload_guardar($archivo);
                }
            } catch (RuntimeException $ex) {
                foreach ($adjuntos as $g) {
                    @unlink(ROOT_PATH . '/' . $g['ruta_archivo']);
                }
                $adjuntos = [];
                $errores['adjuntos'] = $ex->getMessage();
            }
        }
    }

    if (!$errores) {
        $datos = [
            'titulo'         => $d['titulo'],
            'descripcion'    => $d['descripcion'],
            'criterios'      => $d['criterios'] !== '' ? $d['criterios'] : null,
            'prioridad'      => $d['prioridad'],
            'responsable_id' => $d['responsable_id'] !== '' ? (int)$d['responsable_id'] : null,
            'fecha_inicio'   => valid_date($d['fecha_inicio']),
            'fecha_objetivo' => valid_date($d['fecha_objetivo']),
        ];

        if ($esEdicion) {
            $huboCambios = $repo->actualizar($id, $datos, $puedeAsignar, $req, $tecnicos);
            $n = guardarAdjuntos($id, $adjuntos);
            flash($huboCambios || $n ? 'success' : 'info', ($huboCambios ? 'Requerimiento actualizado' : ($n ? 'Adjuntos guardados' : 'No hubo cambios para guardar')) . ($n ? " ($n archivo(s) adjunto(s))." : '.'));
            redirect('modules/requerimientos/ver.php?id=' . $id);
        } else {
            $nuevoId = $repo->crear($datos, user_id());
            $n = guardarAdjuntos($nuevoId, $adjuntos);
            flash('success', 'Requerimiento creado' . ($n ? " con $n archivo(s) adjunto(s)." : '.'));
            redirect('modules/requerimientos/ver.php?id=' . $nuevoId);
        }
    }
}

/** Registra los adjuntos como evidencias del requerimiento (sin avance) y devuelve cuántos guardó. */
function guardarAdjuntos(int $reqId, array $adjuntos): int
{
    if (!$adjuntos) return 0;
    require_once ROOT_PATH . '/modules/evidencias/EvidenciaRepo.php';
    $ev = new EvidenciaRepo(proyecto_id());
    foreach ($adjuntos as $info) {
        $ev->crear($reqId, null, 'Adjunto del requerimiento', $info, (int)user_id());
    }
    return count($adjuntos);
}

$volver = $esEdicion
    ? url('modules/requerimientos/ver.php?id=' . $id)
    : url('modules/requerimientos/index.php');
$volverTexto = $esEdicion ? 'Volver al detalle' : 'Volver al listado';

/** Clase y mensaje de error de un campo. */
$inval = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$error = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar ' . $req['codigo'] : 'Nuevo requerimiento';
$activeMenu = 'requerimientos';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    $esEdicion ? 'Editar ' . $req['codigo'] : 'Nuevo requerimiento',
    $esEdicion
        ? 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · el avance y el estado se gestionan desde el detalle'
        : 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · el código se asigna solo al guardar',
    '<a class="btn btn-soft btn-sm" href="' . e($volver) . '"><i class="bi bi-arrow-left"></i> ' . e($volverTexto) . '</a>'
);
?>

<div class="card">
    <div class="card-header">
        <i class="bi <?= $esEdicion ? 'bi-pencil' : 'bi-plus-circle' ?>"></i>
        Datos del requerimiento
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('modules/requerimientos/form.php' . ($esEdicion ? '?id=' . $id : ''))) ?>" class="row g-3" novalidate<?= $puedeAdjuntar ? ' enctype="multipart/form-data"' : '' ?>>
            <?= csrf_field() ?>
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
            <div class="col-12">
                <label class="form-label" for="criterios">Criterios de aceptación</label>
                <textarea class="form-control<?= $inval('criterios') ?>" id="criterios" name="criterios" rows="3" maxlength="5000"><?= e($d['criterios']) ?></textarea>
                <?= $error('criterios') ?>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="prioridad">Prioridad</label>
                <select class="form-select<?= $inval('prioridad') ?>" id="prioridad" name="prioridad">
                    <?php foreach (PRIORIDADES as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $d['prioridad'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $error('prioridad') ?>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="fecha_inicio">Fecha de inicio</label>
                <input class="form-control<?= $inval('fecha_inicio') ?>" type="date" id="fecha_inicio" name="fecha_inicio" value="<?= e($d['fecha_inicio']) ?>">
                <?= $error('fecha_inicio') ?>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="fecha_objetivo">Fecha objetivo</label>
                <input class="form-control<?= $inval('fecha_objetivo') ?>" type="date" id="fecha_objetivo" name="fecha_objetivo" value="<?= e($d['fecha_objetivo']) ?>">
                <?= $error('fecha_objetivo') ?>
            </div>
            <?php if ($puedeAsignar): ?>
                <div class="col-md-4">
                    <label class="form-label" for="responsable_id">Responsable</label>
                    <select class="form-select<?= $inval('responsable_id') ?>" id="responsable_id" name="responsable_id">
                        <option value="">Sin asignar</option>
                        <?php foreach ($tecnicos as $tid => $nombre): ?>
                            <option value="<?= (int)$tid ?>" <?= $d['responsable_id'] === (string)$tid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('responsable_id') ?>
                </div>
            <?php endif; ?>
            <?php if ($puedeAdjuntar): ?>
                <div class="col-12">
                    <label class="form-label" for="adjuntos">Adjuntos (opcional)</label>
                    <input class="form-control<?= isset($errores['adjuntos']) ? ' is-invalid' : '' ?>" type="file" id="adjuntos" name="adjuntos[]" multiple
                           accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,application/pdf">
                    <?php if (isset($errores['adjuntos'])): ?>
                        <div class="invalid-feedback"><?= e($errores['adjuntos']) ?></div>
                    <?php else: ?>
                        <div class="form-text">Imágenes, videos o PDF de apoyo (máx. 5 archivos de <?= (int)UPLOAD_MAX_MB ?> MB). Se guardan como evidencias del requerimiento.</div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <a class="btn btn-ghost" href="<?= e($volver) ?>">Cancelar</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Crear requerimiento' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
