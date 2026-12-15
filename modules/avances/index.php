<?php
/**
 * Listado de avances del proyecto activo, con filtros por GET.
 * Ver: todos los roles. Registrar: administrador y técnico (avance.registrar).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/AvanceRepo.php';
require_permiso('avance.ver');

$repo = new AvanceRepo(proyecto_id());
$reqs = $repo->requerimientos();
$reqIdx = array_column($reqs, null, 'id');
$autores = $repo->autores();

$reqParam = input('requerimiento');
$usuParam = input('usuario');
$f = [
    'q'             => mb_substr(input('q'), 0, 100),
    'requerimiento' => isset($reqIdx[$reqParam]) ? $reqParam : '',
    'usuario'       => isset($autores[$usuParam]) ? $usuParam : '',
    'desde'         => valid_date(input('desde')),
    'hasta'         => valid_date(input('hasta')),
];
if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
    [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
}
$filtrando = count(array_filter($f, fn($v) => $v !== '' && $v !== null)) > 0;

$avances = $repo->listar($f);
$total   = count($avances);
$limpiar = url('modules/avances/index.php');

$accionesHead = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/evidencias/index.php')) . '"><i class="bi bi-paperclip"></i> Evidencias</a>';
if (can('avance.registrar')) {
    $accionesHead .= ' <a class="btn btn-primary btn-sm" href="' . e(url('modules/avances/form.php')) . '"><i class="bi bi-plus-lg"></i> Registrar avance</a>';
}

$pageTitle  = 'Avances';
$activeMenu = 'avances';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head('Avances', 'Registro de progreso del proyecto ' . (proyecto_actual()['codigo'] ?? ''), $accionesHead);
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="f-q">Buscar</label>
                <input class="form-control" type="search" id="f-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Código, título o descripción">
            </div>
            <div class="col-sm-6 col-lg-4">
                <label class="form-label" for="f-req">Requerimiento</label>
                <select class="form-select" id="f-req" name="requerimiento">
                    <option value="">Todos</option>
                    <?php foreach ($reqs as $rq): ?>
                        <option value="<?= (int)$rq['id'] ?>" <?= $f['requerimiento'] === (string)$rq['id'] ? 'selected' : '' ?>>
                            <?= e($rq['codigo'] . ' · ' . $rq['titulo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-4">
                <label class="form-label" for="f-usuario">Registrado por</label>
                <select class="form-select" id="f-usuario" name="usuario">
                    <option value="">Todos</option>
                    <?php foreach ($autores as $uid => $nombre): ?>
                        <option value="<?= (int)$uid ?>" <?= $f['usuario'] === (string)$uid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-desde">Desde</label>
                <input class="form-control" type="date" id="f-desde" name="desde" value="<?= e($f['desde']) ?>">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-hasta">Hasta</label>
                <input class="form-control" type="date" id="f-hasta" name="hasta" value="<?= e($f['hasta']) ?>">
            </div>
            <div class="col-12 col-lg-8 d-flex gap-2 justify-content-end">
                <?php if ($filtrando): ?>
                    <a class="btn btn-ghost" href="<?= e($limpiar) ?>"><i class="bi bi-x-lg"></i> Limpiar</a>
                <?php endif; ?>
                <button class="btn btn-soft" type="submit"><i class="bi bi-funnel"></i> Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <i class="bi bi-graph-up-arrow"></i> Listado
        <span class="card-sub"><?= $total ?> <?= $total === 1 ? 'avance' : 'avances' ?><?= $filtrando ? ' con estos filtros' : '' ?></span>
    </div>
    <?php if ($avances): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Requerimiento</th>
                        <th scope="col">Descripción</th>
                        <th scope="col">Variación</th>
                        <th scope="col">Avance</th>
                        <th scope="col">Evidencias</th>
                        <th scope="col">Registrado por</th>
                        <th scope="col">Fecha</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($avances as $a): ?>
                    <tr>
                        <td class="text-nowrap">
                            <a class="font-mono fw-semibold" href="<?= e(url('modules/avances/ver.php?id=' . (int)$a['id'])) ?>"><?= e($a['req_codigo']) ?></a>
                            <div class="mt-1"><?= ui_estado($a['req_estado']) ?></div>
                        </td>
                        <td style="min-width:240px">
                            <a class="text-reset" href="<?= e(url('modules/avances/ver.php?id=' . (int)$a['id'])) ?>">
                                <?= e(mb_strimwidth($a['descripcion'], 0, 120, '…')) ?>
                            </a>
                            <div class="fs-xs text-subtle text-truncate" style="max-width:320px"><?= e($a['req_titulo']) ?></div>
                        </td>
                        <td class="text-nowrap">
                            <span class="pct-change">
                                <span class="from"><?= e(fmt_pct($a['porcentaje_anterior'])) ?></span>
                                <i class="bi bi-arrow-right text-subtle"></i>
                                <span class="to" style="color:var(--c-<?= progress_tone((float)$a['porcentaje_nuevo']) ?>)"><?= e(fmt_pct($a['porcentaje_nuevo'])) ?></span>
                            </span>
                        </td>
                        <td style="min-width:140px"><?= ui_progress($a['porcentaje_nuevo'], 'sm') ?></td>
                        <td class="text-nowrap">
                            <?php if ((int)$a['total_evidencias'] > 0): ?>
                                <?= ui_chip((int)$a['total_evidencias'] . ' archivo' . ((int)$a['total_evidencias'] === 1 ? '' : 's'), 'accent', 'bi-paperclip') ?>
                            <?php else: ?>
                                <span class="text-subtle fs-sm">Sin adjuntos</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <span class="d-inline-flex align-items-center gap-2"><?= ui_avatar($a['usuario'], 'xs') ?> <?= e($a['usuario']) ?></span>
                        </td>
                        <td class="text-nowrap fs-sm">
                            <?= e(fmt_fechahora($a['fecha_registro'])) ?>
                            <div class="fs-xs text-subtle"><?= e(tiempo_relativo($a['fecha_registro'])) ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($filtrando): ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ningún avance coincide con los filtros.',
            '<a class="btn btn-soft btn-sm" href="' . e($limpiar) . '">Limpiar filtros</a>') ?>
    <?php else: ?>
        <?= ui_empty('bi-graph-up-arrow', 'Sin avances', 'Todavía no se registraron avances en este proyecto.',
            can('avance.registrar') ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/avances/form.php')) . '">Registrar avance</a>' : '') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
