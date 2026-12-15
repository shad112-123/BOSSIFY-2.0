<?php
/**
 * Detalle de una incidencia: descripción, asignación técnica, cambio de estado, cierre con confirmación e historial.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/IncidenciaRepo.php';
require_permiso('incidencia.ver');

$repo = new IncidenciaRepo(proyecto_id());
$id   = input_int('id');
$inc  = ($id && $id > 0) ? $repo->buscar($id) : null;

$volver = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/incidencias/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a incidencias</a>';

$pageTitle  = $inc ? 'Incidencia #' . $inc['id'] : 'Incidencia no encontrada';
$activeMenu = 'incidencias';

if (!$inc) {
    http_response_code(404);
    require ROOT_PATH . '/core/layout/header.php';
    echo '<div class="card">' . ui_empty('bi-search', 'Incidencia no encontrada', 'No existe o no pertenece al proyecto activo.', $volver) . '</div>';
    require ROOT_PATH . '/core/layout/footer.php';
    exit;
}

$rol            = user_rol();
$puedeEditar    = (can('incidencia.registrar') || can('incidencia.gestionar')) && IncidenciaRepo::puedeEditar($inc, $rol, user_id());
$puedeGestionar = can('incidencia.gestionar') && IncidenciaRepo::puedeGestionar($inc, $rol);
$puedeCerrar    = can('incidencia.gestionar') && IncidenciaRepo::puedeCerrar($inc, $rol);
$transiciones   = can('incidencia.gestionar') ? IncidenciaRepo::transicionesPermitidas($inc, $rol) : [];
$tecnicos       = $puedeGestionar ? $repo->tecnicos() : [];
if ($puedeGestionar && $inc['asignado_a'] !== null && !isset($tecnicos[(int)$inc['asignado_a']])) {
    $tecnicos[(int)$inc['asignado_a']] = $inc['asignado'] . ' (inactivo)';
}

$notaEstado  = '';
$notaCierre  = '';
$estadoSel   = $transiciones[0] ?? '';
$asigSel     = $inc['asignado_a'] !== null ? (string)$inc['asignado_a'] : '';
$errorEstado = '';
$errorCierre = '';
$errorAsig   = '';

if (is_post()) {
    csrf_check();
    $accion = input('accion');

    if ($accion === 'estado') {
        $nuevoEstado = input('nuevo_estado');
        $notaEstado  = input('nota');
        $estadoSel   = $nuevoEstado;

        if (!in_array($nuevoEstado, $transiciones, true)) {
            flash('danger', 'No tienes permiso para realizar ese cambio de estado.');
            redirect('modules/incidencias/ver.php?id=' . $id);
        }
        if (mb_strlen($notaEstado) > 500) {
            $errorEstado = 'La nota admite hasta 500 caracteres.';
        } else {
            $repo->cambiarEstado($id, $nuevoEstado, $notaEstado, $inc);
            $msg = $nuevoEstado === 'cerrada'
                ? 'Incidencia cerrada.'
                : ($inc['estado'] === 'cerrada'
                    ? 'Incidencia reabierta como ' . label(ESTADOS_INCIDENCIA, $nuevoEstado) . '.'
                    : 'Estado actualizado a ' . label(ESTADOS_INCIDENCIA, $nuevoEstado) . '.');
            flash('success', $msg);
            redirect('modules/incidencias/ver.php?id=' . $id);
        }
    } elseif ($accion === 'asignar') {
        if (!$puedeGestionar) {
            flash('danger', 'No tienes permiso para asignar técnicos en esta incidencia.');
            redirect('modules/incidencias/ver.php?id=' . $id);
        }
        $asigSel = input('asignado_a');
        if ($asigSel !== '' && !isset($tecnicos[$asigSel])) {
            $errorAsig = 'Elige un técnico del proyecto.';
        } else {
            $asigId = $asigSel !== '' ? (int)$asigSel : null;
            $cambio = $repo->asignar($id, $asigId, $inc, $tecnicos);
            flash($cambio ? 'success' : 'info', $cambio ? 'Asignación actualizada.' : 'La asignación no cambió.');
            redirect('modules/incidencias/ver.php?id=' . $id);
        }
    } elseif ($accion === 'cerrar') {
        if (!$puedeCerrar) {
            flash('danger', 'No tienes permiso para cerrar esta incidencia o ya está cerrada.');
            redirect('modules/incidencias/ver.php?id=' . $id);
        }
        $notaCierre = input('nota_cierre');
        if (mb_strlen($notaCierre) > 500) {
            $errorCierre = 'La nota de cierre admite hasta 500 caracteres.';
        } else {
            $repo->cambiarEstado($id, 'cerrada', $notaCierre ?: 'Incidencia cerrada.', $inc);
            flash('success', 'Incidencia cerrada correctamente.');
            redirect('modules/incidencias/ver.php?id=' . $id);
        }
    } else {
        flash('danger', 'Acción no válida.');
        redirect('modules/incidencias/ver.php?id=' . $id);
    }
}

$historial  = $repo->historialRequerimiento((int)$inc['requerimiento_id']);
$urlDetalle = url('modules/incidencias/ver.php?id=' . $id);

$accionesHead = $volver;
if ($puedeEditar) {
    $claseEditar = ($transiciones || $puedeCerrar) ? 'btn-soft' : 'btn-primary';
    $accionesHead .= ' <a class="btn ' . $claseEditar . ' btn-sm" href="' . e(url('modules/incidencias/form.php?id=' . $id)) . '"><i class="bi bi-pencil"></i> Editar</a>';
}
if ($puedeCerrar) {
    $claseCerrar = $transiciones ? 'btn-soft' : 'btn-primary';
    $accionesHead .= ' <button type="button" class="btn ' . $claseCerrar . ' btn-sm" data-bs-toggle="modal" data-bs-target="#modal-cerrar-inc"><i class="bi bi-lock"></i> Cerrar incidencia</button>';
}

$accionesHist = [
    'registrar_incidencia'      => ['Reportó una incidencia', 'bi-bug'],
    'editar_incidencia'         => ['Editó una incidencia', 'bi-pencil'],
    'asignar_incidencia'        => ['Asignó una incidencia', 'bi-person-check'],
    'cambiar_estado_incidencia' => ['Cambió estado de incidencia', 'bi-arrow-repeat'],
    'cerrar_incidencia'         => ['Cerró una incidencia', 'bi-lock'],
];
$legible = fn(?string $campo, ?string $v) => match ($campo) {
    'estado'            => label(ESTADOS_REQ, $v),
    'estado_incidencia' => label(ESTADOS_INCIDENCIA, $v),
    'severidad'         => label(SEVERIDADES, $v),
    default             => (string)$v,
};

require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head($inc['titulo'], $inc['req_codigo'] . ' · ' . $inc['req_titulo'], $accionesHead);
?>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-card-text"></i> Descripción</div>
            <div class="card-body">
                <p class="mb-0 text-break"><?= nl2br(e($inc['descripcion'])) ?></p>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle"></i> Datos</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?= ui_badge(ESTADOS_INCIDENCIA, $inc['estado']) ?>
                    <?= ui_badge(SEVERIDADES, $inc['severidad']) ?>
                </div>
                <dl class="row fs-sm mb-0">
                    <dt class="col-5 text-muted fw-normal">Requerimiento</dt>
                    <dd class="col-7">
                        <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$inc['requerimiento_id'])) ?>">
                            <?= e($inc['req_codigo']) ?>
                        </a>
                    </dd>
                    <dt class="col-5 text-muted fw-normal">Reportado por</dt>
                    <dd class="col-7"><?= e($inc['reportante']) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Asignado a</dt>
                    <dd class="col-7"><?= $inc['asignado'] ? e($inc['asignado']) : '<span class="text-subtle">Sin asignar</span>' ?></dd>
                    <dt class="col-5 text-muted fw-normal">Reportada</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($inc['creado_en'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Resolución</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($inc['fecha_resolucion'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php if ($transiciones || $puedeGestionar): ?>
<div class="row g-3 mb-3">
    <?php if ($transiciones): ?>
        <div class="<?= $puedeGestionar ? 'col-lg-7' : 'col-12' ?>">
            <div class="card h-100">
                <div class="card-header">
                    <i class="bi bi-arrow-repeat"></i> Cambiar estado
                    <span class="card-sub">Actual: <?= e(label(ESTADOS_INCIDENCIA, $inc['estado'])) ?></span>
                </div>
                <div class="card-body">
                    <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="estado">
                        <?php if ($inc['estado'] === 'cerrada'): ?>
                            <div class="col-12">
                                <p class="fs-sm text-muted mb-0">
                                    <i class="bi bi-info-circle"></i> Esta incidencia está cerrada. Como administrador puedes reabrirla cambiando su estado.
                                </p>
                            </div>
                        <?php endif; ?>
                        <div class="col-sm-5">
                            <label class="form-label" for="nuevo_estado">Nuevo estado</label>
                            <select class="form-select" id="nuevo_estado" name="nuevo_estado">
                                <?php foreach ($transiciones as $est): ?>
                                    <option value="<?= e($est) ?>" <?= $estadoSel === $est ? 'selected' : '' ?>><?= e(label(ESTADOS_INCIDENCIA, $est)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-7">
                            <label class="form-label" for="nota-estado">Nota (opcional)</label>
                            <input class="form-control<?= $errorEstado !== '' ? ' is-invalid' : '' ?>" id="nota-estado" name="nota" maxlength="500"
                                   value="<?= e($notaEstado) ?>" placeholder="Ej. Corregido con bloqueo optimista en BD">
                            <?php if ($errorEstado !== ''): ?>
                                <div class="invalid-feedback"><?= e($errorEstado) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-check-lg"></i> Actualizar estado</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($puedeGestionar): ?>
        <div class="<?= $transiciones ? 'col-lg-5' : 'col-12' ?>">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-person-check"></i> Asignar técnico</div>
                <div class="card-body">
                    <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="asignar">
                        <div class="col-12">
                            <label class="form-label" for="asignado_a">Técnico responsable</label>
                            <select class="form-select<?= $errorAsig !== '' ? ' is-invalid' : '' ?>" id="asignado_a" name="asignado_a">
                                <option value="">Sin asignar</option>
                                <?php foreach ($tecnicos as $tid => $nombre): ?>
                                    <option value="<?= (int)$tid ?>" <?= $asigSel === (string)$tid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($errorAsig !== ''): ?>
                                <div class="invalid-feedback"><?= e($errorAsig) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="btn btn-soft btn-sm" type="submit"><i class="bi bi-check-lg"></i> Guardar asignación</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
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

<?php if ($puedeCerrar): ?>
<div class="modal fade" id="modal-cerrar-inc" tabindex="-1" aria-labelledby="modal-cerrar-inc-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= e($urlDetalle) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="cerrar">
                <div class="modal-header">
                    <h2 class="modal-title h6 mb-0" id="modal-cerrar-inc-titulo">
                        <i class="bi bi-lock me-1"></i> Confirmar cierre de incidencia
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-semibold mb-2"><?= e($inc['titulo']) ?></p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?= ui_badge(SEVERIDADES, $inc['severidad']) ?>
                        <?= ui_badge(ESTADOS_INCIDENCIA, $inc['estado']) ?>
                    </div>
                    <p class="fs-sm text-muted mb-3">
                        La incidencia pasará a <strong>Cerrada</strong> y quedará constancia en el historial sin eliminar ningún dato (RN03).
                    </p>
                    <div>
                        <label class="form-label" for="nota-cierre">Nota de cierre (opcional)</label>
                        <textarea class="form-control<?= $errorCierre !== '' ? ' is-invalid' : '' ?>" id="nota-cierre" name="nota_cierre" rows="3" maxlength="500" placeholder="Ej. Verificada la corrección en ambiente de pruebas."><?= e($notaCierre) ?></textarea>
                        <?php if ($errorCierre !== ''): ?>
                            <div class="invalid-feedback"><?= e($errorCierre) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-lock-fill"></i> Confirmar cierre</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php if ($errorCierre !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.bootstrap) {
        new bootstrap.Modal(document.getElementById('modal-cerrar-inc')).show();
    }
});
</script>
<?php endif; ?>
<?php endif; ?>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
