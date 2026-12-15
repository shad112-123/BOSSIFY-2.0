<?php
/**
 * Detalle de un despliegue: datos, comparación antes/después del snapshot, cambio de estado e historial.
 * Enlazado desde el listado y desde el Dashboard ("Comparar antes / después").
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/DespliegueRepo.php';
require_permiso('despliegue.ver');

$repo   = new DespliegueRepo(proyecto_id());
$id     = input_int('id');
$deploy = ($id && $id > 0) ? $repo->buscar($id) : null;

$volver = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/despliegues/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver a despliegues</a>';

$pageTitle  = $deploy ? 'Despliegue ' . $deploy['codigo_version'] : 'Despliegue no encontrado';
$activeMenu = 'despliegues';

if (!$deploy) {
    http_response_code(404);
    require ROOT_PATH . '/core/layout/header.php';
    echo '<div class="card">' . ui_empty('bi-search', 'Despliegue no encontrado', 'No existe o no pertenece al proyecto activo.', $volver) . '</div>';
    require ROOT_PATH . '/core/layout/footer.php';
    exit;
}

$puedeGestionar = can('despliegue.registrar') && DespliegueRepo::puedeGestionar(user_rol());
$transiciones   = $puedeGestionar
    ? array_values(array_filter(array_keys(ESTADOS_DESPLIEGUE), fn($k) => $k !== $deploy['estado']))
    : [];

$notaEstado  = '';
$estadoSel   = $transiciones[0] ?? '';
$errorEstado = '';

if (is_post()) {
    csrf_check();
    if (input('accion') === 'estado') {
        if (!$puedeGestionar) {
            flash('danger', 'No tienes permiso para cambiar el estado de este despliegue.');
            redirect('modules/despliegues/ver.php?id=' . $id);
        }
        $nuevoEstado = input('nuevo_estado');
        $notaEstado  = input('nota');
        $estadoSel   = $nuevoEstado;

        if (!in_array($nuevoEstado, $transiciones, true)) {
            flash('danger', 'Estado de despliegue no válido.');
            redirect('modules/despliegues/ver.php?id=' . $id);
        }
        if (mb_strlen($notaEstado) > 500) {
            $errorEstado = 'La nota admite hasta 500 caracteres.';
        } else {
            $repo->cambiarEstado($id, $nuevoEstado, $notaEstado, $deploy);
            flash('success', 'Estado actualizado a ' . label(ESTADOS_DESPLIEGUE, $nuevoEstado) . '.');
            redirect('modules/despliegues/ver.php?id=' . $id);
        }
    } else {
        flash('danger', 'Acción no válida.');
        redirect('modules/despliegues/ver.php?id=' . $id);
    }
}

$otros       = $repo->otrosDespliegues($id);
$compararId  = input_int('comparar_con');
$compararCon = ($compararId && isset($otros[$compararId])) ? $compararId : null;

$filas = $compararCon
    ? $repo->compararConDespliegue($id, $compararCon)
    : $repo->compararConActual($id);

$nuevosFuera = $compararCon ? [] : $repo->nuevosFueraDeSnapshot($id);
$historial   = $repo->historial(15);

$totalSnap = count($filas);
$promAntes = $totalSnap ? array_sum(array_column($filas, 'avance_antes')) / $totalSnap : 0.0;
$promDesp  = $totalSnap ? array_sum(array_column($filas, 'avance_despues')) / $totalSnap : 0.0;
$deltaProm = round($promDesp - $promAntes, 1);
$avanzaron = count(array_filter($filas, fn($r) => (float)$r['delta'] > 0));
$cambiaronEstado = count(array_filter($filas, fn($r) => $r['estado_antes'] !== $r['estado_despues']));

$lblAntes   = $compararCon ? $otros[$compararCon] : 'En ' . $deploy['codigo_version'];
$lblDespues = $compararCon ? 'En ' . $deploy['codigo_version'] : 'Estado actual';

$urlDetalle   = url('modules/despliegues/ver.php?id=' . $id);
$accionesHead = $volver;
if ($puedeGestionar) {
    $accionesHead .= ' <a class="btn btn-soft btn-sm" href="' . e(url('modules/despliegues/form.php?id=' . $id)) . '"><i class="bi bi-pencil"></i> Editar</a>';
}

$accionesHist = [
    'registrar_despliegue'      => ['Registró un despliegue', 'bi-rocket-takeoff'],
    'editar_despliegue'         => ['Editó un despliegue', 'bi-pencil'],
    'cambiar_estado_despliegue' => ['Cambió estado de despliegue', 'bi-arrow-repeat'],
];
$legible = fn(?string $campo, ?string $v) => match ($campo) {
    'estado_despliegue' => label(ESTADOS_DESPLIEGUE, $v),
    'fecha_despliegue'  => fmt_fechahora($v),
    default             => (string)$v,
};

require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head('Despliegue ' . $deploy['codigo_version'], 'Proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' · comparación antes / después', $accionesHead);
?>

<!-- KPIs de comparación -->
<div class="row g-3 mb-3 stagger">
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => 'Requerimientos en snapshot', 'value' => $totalSnap, 'icon' => 'bi-camera', 'tone' => 'brand',
            'hint' => $compararCon ? 'comparado con ' . $otros[$compararCon] : 'capturados al desplegar',
        ]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => 'Avance ' . ($compararCon ? 'anterior' : 'en despliegue'), 'value' => round($promAntes, 1), 'decimals' => 1, 'suffix' => '%',
            'icon' => 'bi-clock-history', 'tone' => 'neutral',
            'hint' => $lblAntes,
        ]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => $compararCon ? 'Avance en ' . $deploy['codigo_version'] : 'Avance actual', 'value' => round($promDesp, 1), 'decimals' => 1, 'suffix' => '%',
            'icon' => 'bi-graph-up-arrow', 'tone' => 'accent',
            'delta' => ($deltaProm >= 0 ? '+' : '') . number_format($deltaProm, 1) . ' pts',
            'delta_tone' => $deltaProm > 0 ? 'success' : ($deltaProm < 0 ? 'danger' : 'neutral'),
            'delta_icon' => $deltaProm < 0 ? 'bi-arrow-down-right' : 'bi-arrow-up-right',
            'hint' => 'diferencia promedio',
        ]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= ui_kpi([
            'label' => 'Con avance positivo', 'value' => $avanzaron, 'icon' => 'bi-check-circle', 'tone' => 'success',
            'delta' => $cambiaronEstado . ' cambiaron estado', 'delta_tone' => $cambiaronEstado > 0 ? 'accent' : 'neutral',
        ]) ?>
    </div>
</div>

<!-- Datos + descripción -->
<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-card-text"></i> Descripción y observaciones</div>
            <div class="card-body">
                <p class="mb-4 text-break"><?= trim((string)$deploy['descripcion']) !== '' ? nl2br(e($deploy['descripcion'])) : '<span class="text-subtle">Sin descripción registrada.</span>' ?></p>
                <h2 class="h6">Observaciones</h2>
                <?php if (trim((string)$deploy['observaciones']) !== ''): ?>
                    <p class="mb-0 text-break"><?= nl2br(e($deploy['observaciones'])) ?></p>
                <?php else: ?>
                    <p class="text-subtle mb-0">Sin observaciones registradas.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card card-glow h-100">
            <div class="card-header"><i class="bi bi-rocket-takeoff"></i> Datos de la versión</div>
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <span class="deploy-version"><?= e($deploy['codigo_version']) ?></span>
                    <?= ui_badge(ESTADOS_DESPLIEGUE, $deploy['estado']) ?>
                </div>
                <dl class="row fs-sm mb-0">
                    <dt class="col-5 text-muted fw-normal">Responsable</dt>
                    <dd class="col-7"><?= e($deploy['responsable']) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Fecha despliegue</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($deploy['fecha_despliegue'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Registrado</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($deploy['creado_en'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php if ($transiciones): ?>
<div class="card mb-3">
    <div class="card-header">
        <i class="bi bi-arrow-repeat"></i> Cambiar estado del despliegue
        <span class="card-sub">Actual: <?= e(label(ESTADOS_DESPLIEGUE, $deploy['estado'])) ?></span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="estado">
            <div class="col-sm-4">
                <label class="form-label" for="nuevo_estado">Nuevo estado</label>
                <select class="form-select" id="nuevo_estado" name="nuevo_estado">
                    <?php foreach ($transiciones as $est): ?>
                        <option value="<?= e($est) ?>" <?= $estadoSel === $est ? 'selected' : '' ?>><?= e(label(ESTADOS_DESPLIEGUE, $est)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-8">
                <label class="form-label" for="nota-estado">Nota (opcional)</label>
                <input class="form-control<?= $errorEstado !== '' ? ' is-invalid' : '' ?>" id="nota-estado" name="nota" maxlength="500"
                       value="<?= e($notaEstado) ?>" placeholder="Ej. Validación en producción completada sin errores">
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

<!-- Tabla comparativa antes / después -->
<div class="card mb-3">
    <div class="card-header">
        <i class="bi bi-columns-gap"></i> Comparación antes / después
        <span class="card-sub"><?= e($lblAntes) ?> → <?= e($lblDespues) ?></span>
        <?php if ($otros): ?>
            <form method="get" class="ms-auto d-flex align-items-center gap-2">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <label class="form-label mb-0 fs-xs text-nowrap" for="comparar-con">Comparar contra:</label>
                <select class="form-select form-select-sm" id="comparar-con" name="comparar_con" onchange="this.form.submit()">
                    <option value="">Estado actual</option>
                    <?php foreach ($otros as $oid => $oversion): ?>
                        <option value="<?= (int)$oid ?>" <?= $compararCon === $oid ? 'selected' : '' ?>><?= e($oversion) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($filas): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Requerimiento</th>
                        <th scope="col">Antes (<?= e($lblAntes) ?>)</th>
                        <th scope="col">Después (<?= e($lblDespues) ?>)</th>
                        <th scope="col">Variación</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($filas as $f):
                    $delta = (float)$f['delta'];
                    $dTone = $delta > 0 ? 'success' : ($delta < 0 ? 'danger' : 'neutral');
                    $dIcon = $delta > 0 ? 'bi-arrow-up-right' : ($delta < 0 ? 'bi-arrow-down-right' : 'bi-dash');
                    $dTxt  = ($delta > 0 ? '+' : '') . fmt_pct($delta);
                ?>
                    <tr>
                        <td style="min-width:240px">
                            <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$f['requerimiento_id'])) ?>">
                                <?= e($f['codigo']) ?>
                            </a>
                            <div class="fs-sm text-muted"><?= e($f['titulo']) ?></div>
                            <?php if ($f['observacion']): ?>
                                <div class="fs-xs text-subtle"><?= e($f['observacion']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="min-width:170px">
                            <div class="mb-1"><?= $f['estado_antes'] ? ui_estado($f['estado_antes']) : ui_chip('No existía', 'neutral') ?></div>
                            <?= ui_progress($f['avance_antes'], 'sm') ?>
                        </td>
                        <td style="min-width:170px">
                            <div class="mb-1"><?= ui_estado($f['estado_despues']) ?></div>
                            <?= ui_progress($f['avance_despues'], 'sm') ?>
                        </td>
                        <td class="text-nowrap">
                            <?= ui_chip($dTxt, $dTone, $dIcon) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= ui_empty('bi-camera', 'Sin requerimientos en el snapshot', 'Este despliegue no capturó requerimientos.') ?>
    <?php endif; ?>
</div>

<?php if ($nuevosFuera): ?>
<div class="card mb-3">
    <div class="card-header">
        <i class="bi bi-plus-circle"></i> Requerimientos actuales fuera de este snapshot
        <span class="card-sub"><?= count($nuevosFuera) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Código</th>
                    <th scope="col">Título</th>
                    <th scope="col">Prioridad</th>
                    <th scope="col">Estado actual</th>
                    <th scope="col">Avance actual</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($nuevosFuera as $n): ?>
                <tr>
                    <td class="font-mono fw-semibold text-nowrap">
                        <a href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$n['id'])) ?>"><?= e($n['codigo']) ?></a>
                    </td>
                    <td style="min-width:220px"><?= e($n['titulo']) ?></td>
                    <td class="text-nowrap"><?= ui_prioridad($n['prioridad']) ?></td>
                    <td class="text-nowrap"><?= ui_estado($n['estado']) ?></td>
                    <td style="min-width:140px"><?= ui_progress($n['porcentaje_avance'], 'sm') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><i class="bi bi-clock-history"></i> Historial de despliegues <span class="card-sub"><?= count($historial) ?></span></div>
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
        <?= ui_empty('bi-clock-history', 'Sin historial', 'Los registros de despliegues aparecerán aquí.') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
