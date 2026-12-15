<?php
/**
 * Detalle de un riesgo: análisis, mitigación, cambio de estado, cierre con confirmación e historial.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RiesgoRepo.php';
require_permiso('riesgo.ver');

$repo   = new RiesgoRepo(proyecto_id());
$id     = input_int('id');
$riesgo = ($id && $id > 0) ? $repo->buscar($id) : null;

$volver = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/riesgos/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a riesgos</a>';

$pageTitle  = $riesgo ? 'Riesgo #' . $riesgo['id'] : 'Riesgo no encontrado';
$activeMenu = 'riesgos';

if (!$riesgo) {
    http_response_code(404);
    require ROOT_PATH . '/core/layout/header.php';
    echo '<div class="card">' . ui_empty('bi-search', 'Riesgo no encontrado', 'No existe o no pertenece al proyecto activo.', $volver) . '</div>';
    require ROOT_PATH . '/core/layout/footer.php';
    exit;
}

$rol            = user_rol();
$puedeGestionar = can('riesgo.gestionar') && RiesgoRepo::puedeGestionar($riesgo, $rol);
$puedeCerrar    = can('riesgo.gestionar') && RiesgoRepo::puedeCerrar($riesgo, $rol);
$transiciones   = can('riesgo.gestionar') ? RiesgoRepo::transicionesPermitidas($riesgo, $rol) : [];

$notaEstado   = '';
$notaCierre   = '';
$estadoSel    = $transiciones[0] ?? '';
$errorEstado  = '';
$errorCierre  = '';

if (is_post()) {
    csrf_check();
    $accion = input('accion');

    if ($accion === 'estado') {
        $nuevoEstado = input('nuevo_estado');
        $notaEstado  = input('nota');
        $estadoSel   = $nuevoEstado;

        if (!in_array($nuevoEstado, $transiciones, true)) {
            flash('danger', 'No tienes permiso para realizar ese cambio de estado.');
            redirect('modules/riesgos/ver.php?id=' . $id);
        }
        if (mb_strlen($notaEstado) > 500) {
            $errorEstado = 'La nota admite hasta 500 caracteres.';
        } else {
            $repo->cambiarEstado($id, $nuevoEstado, $notaEstado, $riesgo);
            $msg = $nuevoEstado === 'cerrado'
                ? 'Riesgo cerrado.'
                : ($riesgo['estado'] === 'cerrado'
                    ? 'Riesgo reabierto como ' . label(ESTADOS_RIESGO, $nuevoEstado) . '.'
                    : 'Estado actualizado a ' . label(ESTADOS_RIESGO, $nuevoEstado) . '.');
            flash('success', $msg);
            redirect('modules/riesgos/ver.php?id=' . $id);
        }
    } elseif ($accion === 'cerrar') {
        if (!$puedeCerrar) {
            flash('danger', 'No tienes permiso para cerrar este riesgo o ya está cerrado.');
            redirect('modules/riesgos/ver.php?id=' . $id);
        }
        $notaCierre = input('nota_cierre');
        if (mb_strlen($notaCierre) > 500) {
            $errorCierre = 'La nota de cierre admite hasta 500 caracteres.';
        } else {
            $repo->cambiarEstado($id, 'cerrado', $notaCierre ?: 'Riesgo cerrado.', $riesgo);
            flash('success', 'Riesgo cerrado correctamente.');
            redirect('modules/riesgos/ver.php?id=' . $id);
        }
    } else {
        flash('danger', 'Acción no válida.');
        redirect('modules/riesgos/ver.php?id=' . $id);
    }
}

$historial  = $repo->historialRequerimiento((int)$riesgo['requerimiento_id']);
$urlDetalle = url('modules/riesgos/ver.php?id=' . $id);

$accionesHead = $volver;
if ($puedeGestionar) {
    $accionesHead .= ' <a class="btn btn-soft btn-sm" href="' . e(url('modules/riesgos/form.php?id=' . $id)) . '"><i class="bi bi-pencil"></i> Editar</a>';
}
if ($puedeCerrar) {
    $claseCerrar = $transiciones ? 'btn-soft' : 'btn-primary';
    $accionesHead .= ' <button type="button" class="btn ' . $claseCerrar . ' btn-sm" data-bs-toggle="modal" data-bs-target="#modal-cerrar-riesgo"><i class="bi bi-lock"></i> Cerrar riesgo</button>';
}

$accionesHist = [
    'registrar_riesgo'      => ['Registró un riesgo', 'bi-exclamation-triangle'],
    'detectar_riesgo'       => ['Riesgo detectado', 'bi-cpu'],
    'editar_riesgo'         => ['Editó un riesgo', 'bi-pencil'],
    'cambiar_estado_riesgo' => ['Cambió estado de riesgo', 'bi-arrow-repeat'],
    'cerrar_riesgo'         => ['Cerró un riesgo', 'bi-shield-check'],
    'cambiar_estado'        => ['Cambió el estado del req.', 'bi-arrow-repeat'],
];
$legible = fn(?string $campo, ?string $v) => match ($campo) {
    'estado'        => label(ESTADOS_REQ, $v),
    'estado_riesgo' => label(ESTADOS_RIESGO, $v),
    'nivel'         => label(NIVELES_RIESGO, $v),
    'probabilidad'  => label(RiesgoRepo::PROBABILIDADES, $v),
    default         => (string)$v,
};

require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head($riesgo['titulo'], $riesgo['req_codigo'] . ' · ' . $riesgo['req_titulo'], $accionesHead);
?>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-card-text"></i> Análisis del riesgo</div>
            <div class="card-body">
                <p class="mb-4 text-break"><?= nl2br(e($riesgo['descripcion'])) ?></p>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <h2 class="h6">Causa</h2>
                        <?php if (trim((string)$riesgo['causa']) !== ''): ?>
                            <p class="mb-0 text-break"><?= nl2br(e($riesgo['causa'])) ?></p>
                        <?php else: ?>
                            <p class="text-subtle mb-0">Sin causa registrada.</p>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <h2 class="h6">Impacto</h2>
                        <?php if (trim((string)$riesgo['impacto']) !== ''): ?>
                            <p class="mb-0 text-break"><?= nl2br(e($riesgo['impacto'])) ?></p>
                        <?php else: ?>
                            <p class="text-subtle mb-0">Sin impacto registrado.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <h2 class="h6">Medida de mitigación</h2>
                <?php if (trim((string)$riesgo['medida_mitigacion']) !== ''): ?>
                    <p class="mb-0 text-break"><?= nl2br(e($riesgo['medida_mitigacion'])) ?></p>
                <?php else: ?>
                    <p class="text-subtle mb-0">Sin medida de mitigación definida todavía.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle"></i> Datos</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?= ui_badge(ESTADOS_RIESGO, $riesgo['estado']) ?>
                    <?= ui_badge(NIVELES_RIESGO, $riesgo['nivel']) ?>
                    <?= ui_badge(RiesgoRepo::PROBABILIDADES, $riesgo['probabilidad']) ?>
                    <?= ui_badge(RiesgoRepo::ORIGENES, $riesgo['origen']) ?>
                </div>
                <dl class="row fs-sm mb-0">
                    <dt class="col-5 text-muted fw-normal">Requerimiento</dt>
                    <dd class="col-7">
                        <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$riesgo['requerimiento_id'])) ?>">
                            <?= e($riesgo['req_codigo']) ?>
                        </a>
                    </dd>
                    <dt class="col-5 text-muted fw-normal">Estado del req.</dt>
                    <dd class="col-7"><?= e(label(ESTADOS_REQ, $riesgo['req_estado'])) ?> (<?= e(fmt_pct($riesgo['req_avance'])) ?>)</dd>
                    <dt class="col-5 text-muted fw-normal">Registrado por</dt>
                    <dd class="col-7"><?= e($riesgo['registrador'] ?: 'Sistema (automático)') ?></dd>
                    <?php if ($riesgo['regla_detectada']): ?>
                        <dt class="col-5 text-muted fw-normal">Regla</dt>
                        <dd class="col-7"><code><?= e($riesgo['regla_detectada']) ?></code></dd>
                    <?php endif; ?>
                    <dt class="col-5 text-muted fw-normal">Identificado</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($riesgo['fecha_identificacion'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Cierre</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($riesgo['fecha_cierre'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php if ($transiciones): ?>
<div class="card mb-3">
    <div class="card-header">
        <i class="bi bi-arrow-repeat"></i> Cambiar estado
        <span class="card-sub">Actual: <?= e(label(ESTADOS_RIESGO, $riesgo['estado'])) ?></span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="estado">
            <?php if ($riesgo['estado'] === 'cerrado'): ?>
                <div class="col-12">
                    <p class="fs-sm text-muted mb-0">
                        <i class="bi bi-info-circle"></i> Este riesgo está cerrado. Como administrador puedes reabrirlo cambiando su estado.
                    </p>
                </div>
            <?php endif; ?>
            <div class="col-sm-4">
                <label class="form-label" for="nuevo_estado">Nuevo estado</label>
                <select class="form-select" id="nuevo_estado" name="nuevo_estado">
                    <?php foreach ($transiciones as $est): ?>
                        <option value="<?= e($est) ?>" <?= $estadoSel === $est ? 'selected' : '' ?>><?= e(label(ESTADOS_RIESGO, $est)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-8">
                <label class="form-label" for="nota-estado">Nota (opcional)</label>
                <input class="form-control<?= $errorEstado !== '' ? ' is-invalid' : '' ?>" id="nota-estado" name="nota" maxlength="500"
                       value="<?= e($notaEstado) ?>" placeholder="Ej. Se implementó mock local para continuar pruebas">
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
<div class="modal fade" id="modal-cerrar-riesgo" tabindex="-1" aria-labelledby="modal-cerrar-riesgo-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= e($urlDetalle) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="cerrar">
                <div class="modal-header">
                    <h2 class="modal-title h6 mb-0" id="modal-cerrar-riesgo-titulo">
                        <i class="bi bi-lock me-1"></i> Confirmar cierre del riesgo
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-semibold mb-2"><?= e($riesgo['titulo']) ?></p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?= ui_badge(NIVELES_RIESGO, $riesgo['nivel']) ?>
                        <?= ui_badge(ESTADOS_RIESGO, $riesgo['estado']) ?>
                    </div>
                    <p class="fs-sm text-muted mb-3">
                        El riesgo pasará a <strong>Cerrado</strong> y se registrará su fecha de cierre. No se eliminará ningún dato (RN03).
                    </p>
                    <div>
                        <label class="form-label" for="nota-cierre">Nota de cierre (opcional)</label>
                        <textarea class="form-control<?= $errorCierre !== '' ? ' is-invalid' : '' ?>" id="nota-cierre" name="nota_cierre" rows="3" maxlength="500" placeholder="Ej. Riesgo mitigado y verificado tras pruebas de carga."><?= e($notaCierre) ?></textarea>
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
        new bootstrap.Modal(document.getElementById('modal-cerrar-riesgo')).show();
    }
});
</script>
<?php endif; ?>
<?php endif; ?>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
