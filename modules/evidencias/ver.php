<?php
/**
 * Detalle de una evidencia: vista previa segura, metadatos, validación (IBR/admin) e historial.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/EvidenciaRepo.php';
require_permiso('evidencia.ver');

$repo = new EvidenciaRepo(proyecto_id());
$id   = input_int('id');
$ev   = ($id && $id > 0) ? $repo->buscar($id) : null;

$volver = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/evidencias/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a evidencias</a>';

$pageTitle  = $ev ? $ev['nombre_archivo'] : 'Evidencia no encontrada';
$activeMenu = 'evidencias';

if (!$ev) {
    http_response_code(404);
    require ROOT_PATH . '/core/layout/header.php';
    echo '<div class="card">' . ui_empty('bi-search', 'Evidencia no encontrada', 'No existe o no pertenece al proyecto activo.', $volver) . '</div>';
    require ROOT_PATH . '/core/layout/footer.php';
    exit;
}

$rol          = user_rol();
$puedeEditar  = can('evidencia.subir') && EvidenciaRepo::puedeEditar($ev, $rol, user_id());
$puedeValidar = can('evidencia.validar') && ($ev['req_estado'] !== 'cerrado' || $rol === 'administrador');

$obsValidacion = '';
$errorVal      = '';

if (is_post()) {
    csrf_check();
    $accion = input('accion');

    if ($accion === 'validar') {
        if (!$puedeValidar) {
            flash('danger', 'No tienes permiso para validar esta evidencia.');
            redirect('modules/evidencias/ver.php?id=' . $id);
        }
        $nuevoEstado   = input('estado_validacion');
        $obsValidacion = input('observacion');
        $permitidos    = $rol === 'administrador'
            ? array_values(array_filter(array_keys(ESTADOS_EVIDENCIA), fn($k) => $k !== $ev['estado_validacion']))
            : array_values(array_filter(['aprobada', 'rechazada'], fn($k) => $k !== $ev['estado_validacion']));

        if (!in_array($nuevoEstado, $permitidos, true)) {
            flash('danger', 'Estado de validación no permitido.');
            redirect('modules/evidencias/ver.php?id=' . $id);
        }
        if (mb_strlen($obsValidacion) > 500) {
            $errorVal = 'La observación admite hasta 500 caracteres.';
        } else {
            $repo->validar($id, $nuevoEstado, $obsValidacion, user_id(), $ev);
            flash('success', 'Evidencia marcada como ' . label(ESTADOS_EVIDENCIA, $nuevoEstado) . '.');
            redirect('modules/evidencias/ver.php?id=' . $id);
        }
    } else {
        flash('danger', 'Acción no válida.');
        redirect('modules/evidencias/ver.php?id=' . $id);
    }
}

$historial   = $repo->historialRequerimiento((int)$ev['requerimiento_id']);
$urlArchivo  = url('modules/evidencias/archivo.php?id=' . $id);
$urlDescarga = url('modules/evidencias/archivo.php?id=' . $id . '&descargar=1');
$urlDetalle  = url('modules/evidencias/ver.php?id=' . $id);

$accionesHead = $volver;
if ($puedeEditar) {
    $accionesHead .= ' <a class="btn btn-soft btn-sm" href="' . e(url('modules/evidencias/form.php?id=' . $id)) . '"><i class="bi bi-pencil"></i> Editar</a>';
}
$accionesHead .= ' <a class="btn ' . ($puedeValidar ? 'btn-soft' : 'btn-primary') . ' btn-sm" href="' . e($urlDescarga) . '"><i class="bi bi-download"></i> Descargar</a>';

$accionesHist = [
    'crear_requerimiento' => ['Creó el requerimiento', 'bi-plus-circle'],
    'registrar_avance'    => ['Registró un avance', 'bi-graph-up-arrow'],
    'subir_evidencia'     => ['Subió una evidencia', 'bi-paperclip'],
    'editar_evidencia'    => ['Editó una evidencia', 'bi-pencil'],
    'validar_evidencia'   => ['Validó una evidencia', 'bi-patch-check'],
    'cambiar_estado'      => ['Cambió el estado', 'bi-arrow-repeat'],
];
$legible = fn(?string $campo, ?string $v) => match ($campo) {
    'estado'            => label(ESTADOS_REQ, $v),
    'estado_validacion' => label(ESTADOS_EVIDENCIA, $v),
    default             => (string)$v,
};

require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head($ev['nombre_archivo'], $ev['req_codigo'] . ' · ' . $ev['req_titulo'], $accionesHead);
?>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-eye"></i> Vista previa
                <span class="card-sub"><?= e(fmt_bytes((int)$ev['tamano_bytes'])) ?></span>
            </div>
            <div class="card-body">
                <?php if ($ev['tipo_archivo'] === 'imagen'): ?>
                    <div class="text-center mb-3">
                        <img src="<?= e($urlArchivo) ?>" alt="<?= e($ev['nombre_archivo']) ?>" class="img-fluid rounded border" style="max-height:520px">
                    </div>
                <?php elseif ($ev['tipo_archivo'] === 'video'): ?>
                    <div class="mb-3">
                        <video class="w-100 rounded border" controls preload="metadata" style="max-height:520px">
                            <source src="<?= e($urlArchivo) ?>" type="<?= e($ev['mime_type'] ?: 'video/mp4') ?>">
                            Tu navegador no soporta la reproducción de video.
                        </video>
                    </div>
                <?php elseif ($ev['tipo_archivo'] === 'pdf'): ?>
                    <div class="mb-3">
                        <iframe src="<?= e($urlArchivo) ?>" title="<?= e($ev['nombre_archivo']) ?>" class="w-100 rounded border" style="height:520px"></iframe>
                    </div>
                <?php else: ?>
                    <?= ui_empty(
                        'bi-file-earmark-text',
                        $ev['nombre_archivo'],
                        'Este tipo de documento no tiene vista previa en línea. Puedes descargarlo de forma segura.',
                        '<a class="btn btn-soft btn-sm" href="' . e($urlDescarga) . '"><i class="bi bi-download"></i> Descargar archivo</a>'
                    ) ?>
                <?php endif; ?>

                <h2 class="h6">Descripción</h2>
                <?php if (trim((string)$ev['descripcion']) !== ''): ?>
                    <p class="mb-0 text-break"><?= nl2br(e($ev['descripcion'])) ?></p>
                <?php else: ?>
                    <p class="text-subtle mb-0">Sin descripción registrada.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle"></i> Datos</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?= ui_badge(ESTADOS_EVIDENCIA, $ev['estado_validacion']) ?>
                    <?= ui_badge(EvidenciaRepo::TIPOS, $ev['tipo_archivo']) ?>
                </div>
                <dl class="row fs-sm mb-0">
                    <dt class="col-5 text-muted fw-normal">Requerimiento</dt>
                    <dd class="col-7">
                        <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$ev['requerimiento_id'])) ?>">
                            <?= e($ev['req_codigo']) ?>
                        </a>
                    </dd>
                    <dt class="col-5 text-muted fw-normal">Avance</dt>
                    <dd class="col-7">
                        <?php if ($ev['avance_id']): ?>
                            <a href="<?= e(url('modules/avances/ver.php?id=' . (int)$ev['avance_id'])) ?>">
                                Avance #<?= (int)$ev['avance_id'] ?> (<?= e(fmt_pct($ev['avance_pct_nvo'])) ?>)
                            </a>
                        <?php else: ?>
                            <span class="text-subtle">Directa al requerimiento</span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-5 text-muted fw-normal">Tipo MIME</dt>
                    <dd class="col-7 text-break"><?= e($ev['mime_type'] ?: '—') ?></dd>
                    <dt class="col-5 text-muted fw-normal">Tamaño</dt>
                    <dd class="col-7"><?= e(fmt_bytes((int)$ev['tamano_bytes'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Subido por</dt>
                    <dd class="col-7"><?= e($ev['usuario']) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Subido el</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($ev['creado_en'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Validado por</dt>
                    <dd class="col-7"><?= $ev['validador'] ? e($ev['validador']) : '<span class="text-subtle">Pendiente</span>' ?></dd>
                    <dt class="col-5 text-muted fw-normal">Fecha validación</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($ev['fecha_validacion'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php if ($puedeValidar): ?>
<div class="card mb-3">
    <div class="card-header">
        <i class="bi bi-patch-check"></i> Validar evidencia
        <span class="card-sub">Actual: <?= e(label(ESTADOS_EVIDENCIA, $ev['estado_validacion'])) ?></span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="validar">
            <div class="col-12">
                <label class="form-label" for="obs-validacion">Observación (opcional)</label>
                <input class="form-control<?= $errorVal !== '' ? ' is-invalid' : '' ?>" id="obs-validacion" name="observacion" maxlength="500"
                       value="<?= e($obsValidacion) ?>" placeholder="Ej. Evidencia clara y conforme a los criterios de aceptación">
                <?php if ($errorVal !== ''): ?>
                    <div class="invalid-feedback"><?= e($errorVal) ?></div>
                <?php endif; ?>
            </div>
            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                <?php if ($rol === 'administrador' && $ev['estado_validacion'] !== 'pendiente'): ?>
                    <button class="btn btn-ghost btn-sm" type="submit" name="estado_validacion" value="pendiente">
                        <i class="bi bi-hourglass-split"></i> Marcar por validar
                    </button>
                <?php endif; ?>
                <?php if ($ev['estado_validacion'] !== 'rechazada'): ?>
                    <button class="btn btn-soft btn-sm" type="submit" name="estado_validacion" value="rechazada">
                        <i class="bi bi-x-octagon"></i> Rechazar
                    </button>
                <?php endif; ?>
                <?php if ($ev['estado_validacion'] !== 'aprobada'): ?>
                    <button class="btn btn-primary btn-sm" type="submit" name="estado_validacion" value="aprobada">
                        <i class="bi bi-patch-check"></i> Aprobar evidencia
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><i class="bi bi-clock-history"></i> Historial del requerimiento <span class="card-sub"><?= count($historial) ?></span></div>
    <?php if ($historial): ?>
        <ul class="list-x">
            <?php foreach ($historial as $h):
                [$texto, $icono] = $accionesHist[$h['accion']] ?? [ucfirst(str_replace('_', ' ', $h['accion'])), 'bi-dot'];
            ?>
                <li>
                    <i class="bi <?= e($icono) ?> text-subtle"></i>
                    <div class="flex-grow-1 min-w-0 text-break">
                        <div class="fs-sm fw-semibold"><?= e($texto) ?></div>
                        <?php if ($h['valor_anterior'] !== null || $h['valor_nuevo'] !== null): ?>
                            <div class="fs-sm">
                                <?= e($legible($h['campo_modificado'], $h['valor_anterior'])) ?: '—' ?>
                                <i class="bi bi-arrow-right text-subtle"></i>
                                <?= e($legible($h['campo_modificado'], $h['valor_nuevo'])) ?: '—' ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($h['descripcion']): ?><div class="fs-sm text-muted"><?= e($h['descripcion']) ?></div><?php endif; ?>
                        <div class="fs-xs text-subtle"><?= e($h['usuario'] ?? 'Sistema') ?> · <?= e(fmt_fechahora($h['fecha_registro'])) ?></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <?= ui_empty('bi-clock-history', 'Sin historial', 'Los movimientos del requerimiento aparecerán aquí.') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
