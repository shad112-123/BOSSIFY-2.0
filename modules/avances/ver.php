<?php
/**
 * Detalle de un avance: descripción, variación de porcentaje, evidencias adjuntas e historial del requerimiento.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/AvanceRepo.php';
require_permiso('avance.ver');

$repo   = new AvanceRepo(proyecto_id());
$id     = input_int('id');
$avance = ($id && $id > 0) ? $repo->buscar($id) : null;

$volver = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/avances/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a avances</a>';

$pageTitle  = $avance ? 'Avance #' . $avance['id'] . ' · ' . $avance['req_codigo'] : 'Avance no encontrado';
$activeMenu = 'avances';

if (!$avance) {
    http_response_code(404);
    require ROOT_PATH . '/core/layout/header.php';
    echo '<div class="card">' . ui_empty('bi-search', 'Avance no encontrado', 'No existe o no pertenece al proyecto activo.', $volver) . '</div>';
    require ROOT_PATH . '/core/layout/footer.php';
    exit;
}

$evidencias  = $repo->evidencias($id);
$historial   = $repo->historialRequerimiento((int)$avance['requerimiento_id']);
$puedeEditar = can('avance.registrar') && AvanceRepo::puedeEditar($avance, user_rol(), user_id());
$puedeSubir  = can('evidencia.subir') && ($avance['req_estado'] !== 'cerrado' || user_rol() === 'administrador');

$accionesHead = $volver;
if ($puedeEditar) {
    $accionesHead .= ' <a class="btn btn-soft btn-sm" href="' . e(url('modules/avances/form.php?id=' . $id)) . '"><i class="bi bi-pencil"></i> Editar</a>';
}
if ($puedeSubir) {
    $accionesHead .= ' <a class="btn btn-primary btn-sm" href="' . e(url('modules/evidencias/form.php?req_id=' . (int)$avance['requerimiento_id'] . '&avance_id=' . $id)) . '"><i class="bi bi-upload"></i> Adjuntar evidencia</a>';
}

$iconosTipo = [
    'imagen'    => 'bi-image',
    'video'     => 'bi-film',
    'pdf'       => 'bi-file-earmark-pdf',
    'documento' => 'bi-file-earmark-text',
    'otro'      => 'bi-file-earmark',
];

$accionesHist = [
    'crear_requerimiento'  => ['Creó el requerimiento', 'bi-plus-circle'],
    'editar_requerimiento' => ['Editó el requerimiento', 'bi-pencil'],
    'asignar_responsable'  => ['Cambió el responsable', 'bi-person-check'],
    'cambiar_estado'       => ['Cambió el estado', 'bi-arrow-repeat'],
    'cambiar_prioridad'    => ['Cambió la prioridad', 'bi-reception-3'],
    'cerrar_requerimiento' => ['Cerró el requerimiento', 'bi-lock'],
    'registrar_avance'     => ['Registró un avance', 'bi-graph-up-arrow'],
    'editar_avance'        => ['Editó un avance', 'bi-pencil'],
    'subir_evidencia'      => ['Subió una evidencia', 'bi-paperclip'],
    'validar_evidencia'    => ['Validó una evidencia', 'bi-patch-check'],
];
$legible = fn(?string $campo, ?string $v) => match ($campo) {
    'estado'            => label(ESTADOS_REQ, $v),
    'prioridad'         => label(PRIORIDADES, $v),
    'estado_validacion' => label(ESTADOS_EVIDENCIA, $v),
    default             => (string)$v,
};

require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head('Avance #' . $avance['id'] . ' · ' . $avance['req_codigo'], $avance['req_titulo'], $accionesHead);
?>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-card-text"></i> Detalle del avance</div>
            <div class="card-body">
                <p class="mb-4 text-break"><?= nl2br(e($avance['descripcion'])) ?></p>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="pct-change fs-6">
                        <span class="from"><?= e(fmt_pct($avance['porcentaje_anterior'])) ?></span>
                        <i class="bi bi-arrow-right text-subtle"></i>
                        <span class="to" style="color:var(--c-<?= progress_tone((float)$avance['porcentaje_nuevo']) ?>)"><?= e(fmt_pct($avance['porcentaje_nuevo'])) ?></span>
                    </span>
                    <div class="flex-grow-1" style="min-width:160px"><?= ui_progress($avance['porcentaje_nuevo']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle"></i> Datos</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?= ui_estado($avance['req_estado']) ?>
                    <?= ui_prioridad($avance['req_prioridad']) ?>
                </div>
                <dl class="row fs-sm mb-0">
                    <dt class="col-5 text-muted fw-normal">Requerimiento</dt>
                    <dd class="col-7">
                        <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$avance['requerimiento_id'])) ?>">
                            <?= e($avance['req_codigo']) ?>
                        </a>
                    </dd>
                    <dt class="col-5 text-muted fw-normal">Avance actual req.</dt>
                    <dd class="col-7"><?= e(fmt_pct($avance['req_avance'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Registrado por</dt>
                    <dd class="col-7"><?= e($avance['usuario']) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Fecha</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($avance['fecha_registro'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-paperclip"></i> Evidencias adjuntas
                <span class="card-sub"><?= count($evidencias) ?></span>
            </div>
            <?php if ($evidencias): ?>
                <ul class="list-x">
                    <?php foreach ($evidencias as $ev): ?>
                        <li>
                            <i class="bi <?= e($iconosTipo[$ev['tipo_archivo']] ?? 'bi-file-earmark') ?> fs-5 text-subtle"></i>
                            <div class="flex-grow-1 min-w-0 text-break">
                                <a class="fs-sm fw-semibold d-block text-truncate" href="<?= e(url('modules/evidencias/ver.php?id=' . (int)$ev['id'])) ?>">
                                    <?= e($ev['nombre_archivo']) ?>
                                </a>
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                    <?= ui_badge(ESTADOS_EVIDENCIA, $ev['estado_validacion']) ?>
                                    <span class="fs-xs text-subtle"><?= e(fmt_bytes((int)$ev['tamano_bytes'])) ?> · <?= e(fmt_fechahora($ev['creado_en'])) ?></span>
                                </div>
                            </div>
                            <a class="btn btn-soft btn-sm flex-shrink-0" href="<?= e(url('modules/evidencias/ver.php?id=' . (int)$ev['id'])) ?>">Ver</a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty(
                    'bi-paperclip',
                    'Sin evidencias',
                    'Este avance todavía no tiene archivos adjuntos.',
                    $puedeSubir ? '<a class="btn btn-soft btn-sm" href="' . e(url('modules/evidencias/form.php?req_id=' . (int)$avance['requerimiento_id'] . '&avance_id=' . $id)) . '">Adjuntar evidencia</a>' : ''
                ) ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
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
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
