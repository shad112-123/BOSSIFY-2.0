<?php
/**
 * Registrar o editar un despliegue (RN03).
 * Solo administrador y técnico (despliegue.registrar).
 * Al crear se captura automáticamente el snapshot de todos los requerimientos del proyecto.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/DespliegueRepo.php';
require_permiso('despliegue.registrar');

$repo      = new DespliegueRepo(proyecto_id());
$esEdicion = isset($_GET['id']) || isset($_POST['id']);
$id        = $esEdicion ? input_int('id') : null;
$deploy    = null;

$responsables = $repo->responsablesElegibles();

if ($esEdicion) {
    $deploy = ($id && $id > 0) ? $repo->buscar($id) : null;
    if (!$deploy) {
        http_response_code(404);
        $pageTitle  = 'Despliegue no encontrado';
        $activeMenu = 'despliegues';
        $volverListado = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/despliegues/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a despliegues</a>';
        require ROOT_PATH . '/core/layout/header.php';
        echo '<div class="card">' . ui_empty('bi-search', 'Despliegue no encontrado', 'No existe o no pertenece al proyecto activo.', $volverListado) . '</div>';
        require ROOT_PATH . '/core/layout/footer.php';
        exit;
    }
    if (!isset($responsables[(int)$deploy['responsable_id']])) {
        $responsables[(int)$deploy['responsable_id']] = $deploy['responsable'] . ' (inactivo)';
    }
}

$d = $esEdicion ? [
    'codigo_version'   => (string)$deploy['codigo_version'],
    'descripcion'      => (string)($deploy['descripcion'] ?? ''),
    'responsable_id'   => (string)$deploy['responsable_id'],
    'fecha_despliegue' => date('Y-m-d\TH:i', strtotime($deploy['fecha_despliegue'])),
    'estado'           => (string)$deploy['estado'],
    'observaciones'    => (string)($deploy['observaciones'] ?? ''),
] : [
    'codigo_version'   => '',
    'descripcion'      => '',
    'responsable_id'   => isset($responsables[user_id()]) ? (string)user_id() : '',
    'fecha_despliegue' => date('Y-m-d\TH:i'),
    'estado'           => 'exitoso',
    'observaciones'    => '',
];
$errores = [];

if (is_post()) {
    csrf_check();
    foreach (array_keys($d) as $campo) {
        if ($esEdicion && $campo === 'estado') continue;
        $d[$campo] = input($campo);
    }

    if ($d['codigo_version'] === '') {
        $errores['codigo_version'] = 'Escribe el código de versión (ej. v1.2.0).';
    } elseif (mb_strlen($d['codigo_version']) > 80) {
        $errores['codigo_version'] = 'El código de versión admite hasta 80 caracteres.';
    } elseif ($repo->existeVersion($d['codigo_version'], $esEdicion ? $id : null)) {
        $errores['codigo_version'] = 'Ya existe un despliegue con esa versión en el proyecto.';
    }
    if (mb_strlen($d['descripcion']) > 3000) {
        $errores['descripcion'] = 'La descripción admite hasta 3000 caracteres.';
    }
    if (mb_strlen($d['observaciones']) > 3000) {
        $errores['observaciones'] = 'Las observaciones admiten hasta 3000 caracteres.';
    }
    if ($d['responsable_id'] === '' || !isset($responsables[$d['responsable_id']])) {
        $errores['responsable_id'] = 'Elige un responsable válido del proyecto.';
    }
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $d['fecha_despliegue']);
    if (!$dt || $dt->format('Y-m-d\TH:i') !== $d['fecha_despliegue']) {
        $errores['fecha_despliegue'] = 'Ingresa una fecha y hora válidas.';
    }
    if (!$esEdicion && !isset(ESTADOS_DESPLIEGUE[$d['estado']])) {
        $errores['estado'] = 'Elige un estado de la lista.';
    }

    if (!$errores) {
        $datos = [
            'codigo_version'   => $d['codigo_version'],
            'descripcion'      => $d['descripcion'] !== '' ? $d['descripcion'] : null,
            'responsable_id'   => (int)$d['responsable_id'],
            'fecha_despliegue' => $dt->format('Y-m-d H:i:00'),
            'estado'           => $d['estado'],
            'observaciones'    => $d['observaciones'] !== '' ? $d['observaciones'] : null,
        ];

        if ($esEdicion) {
            $cambio = $repo->actualizar($id, $datos, $deploy);
            flash($cambio ? 'success' : 'info', $cambio ? 'Despliegue actualizado.' : 'No hubo cambios para guardar.');
            redirect('modules/despliegues/ver.php?id=' . $id);
        } else {
            $nuevoId = $repo->crear($datos, user_id());
            flash('success', 'Despliegue registrado con snapshot histórico del proyecto.');
            redirect('modules/despliegues/ver.php?id=' . $nuevoId);
        }
    }
}

$volver      = $esEdicion ? url('modules/despliegues/ver.php?id=' . $id) : url('modules/despliegues/index.php');
$volverTexto = $esEdicion ? 'Volver al detalle' : 'Volver a despliegues';
$inval       = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$error       = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar ' . $deploy['codigo_version'] : 'Nuevo despliegue';
$activeMenu = 'despliegues';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    $esEdicion ? 'Editar ' . $deploy['codigo_version'] : 'Nuevo despliegue',
    $esEdicion
        ? 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · el snapshot histórico se conserva sin cambios'
        : 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · se capturará un snapshot automático de todos los requerimientos',
    '<a class="btn btn-soft btn-sm" href="' . e($volver) . '"><i class="bi bi-arrow-left"></i> ' . e($volverTexto) . '</a>'
);
?>

<div class="card">
    <div class="card-header">
        <i class="bi <?= $esEdicion ? 'bi-pencil' : 'bi-rocket-takeoff' ?>"></i>
        Datos del despliegue
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('modules/despliegues/form.php' . ($esEdicion ? '?id=' . $id : ''))) ?>" class="row g-3" novalidate>
            <?= csrf_field() ?>

            <div class="col-md-4">
                <label class="form-label" for="codigo_version">Código de versión *</label>
                <input class="form-control<?= $inval('codigo_version') ?>" id="codigo_version" name="codigo_version" maxlength="80" required value="<?= e($d['codigo_version']) ?>" placeholder="Ej. v1.2.0">
                <?= $error('codigo_version') ?>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="fecha_despliegue">Fecha y hora *</label>
                <input class="form-control<?= $inval('fecha_despliegue') ?>" type="datetime-local" id="fecha_despliegue" name="fecha_despliegue" required value="<?= e($d['fecha_despliegue']) ?>">
                <?= $error('fecha_despliegue') ?>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="responsable_id">Responsable *</label>
                <select class="form-select<?= $inval('responsable_id') ?>" id="responsable_id" name="responsable_id" required>
                    <option value="">Selecciona responsable</option>
                    <?php foreach ($responsables as $rid => $nombre): ?>
                        <option value="<?= (int)$rid ?>" <?= $d['responsable_id'] === (string)$rid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $error('responsable_id') ?>
            </div>

            <?php if (!$esEdicion): ?>
                <div class="col-md-4">
                    <label class="form-label" for="estado">Estado</label>
                    <select class="form-select<?= $inval('estado') ?>" id="estado" name="estado">
                        <?php foreach (ESTADOS_DESPLIEGUE as $k => [$lbl]): ?>
                            <option value="<?= e($k) ?>" <?= $d['estado'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('estado') ?>
                </div>
            <?php endif; ?>

            <div class="col-12">
                <label class="form-label" for="descripcion">Descripción</label>
                <textarea class="form-control<?= $inval('descripcion') ?>" id="descripcion" name="descripcion" rows="3" maxlength="3000" placeholder="Alcance del despliegue y módulos incluidos."><?= e($d['descripcion']) ?></textarea>
                <?= $error('descripcion') ?>
            </div>
            <div class="col-12">
                <label class="form-label" for="observaciones">Observaciones</label>
                <textarea class="form-control<?= $inval('observaciones') ?>" id="observaciones" name="observaciones" rows="3" maxlength="3000" placeholder="Ventana de despliegue, migraciones aplicadas o incidencias."><?= e($d['observaciones']) ?></textarea>
                <?= $error('observaciones') ?>
            </div>
            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <a class="btn btn-ghost" href="<?= e($volver) ?>">Cancelar</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Registrar despliegue y snapshot' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
