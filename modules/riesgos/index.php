<?php
/**
 * Listado de riesgos del proyecto activo, con filtros por GET y detección automática (POST).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RiesgoRepo.php';
require_permiso('riesgo.ver');

$repo   = new RiesgoRepo(proyecto_id());
$reqs   = $repo->requerimientos();
$reqIdx = array_column($reqs, null, 'id');

if (is_post()) {
    csrf_check();
    if (input('accion') === 'detectar') {
        require_permiso('riesgo.gestionar');
        $n = $repo->detectarAutomaticos();
        flash(
            $n > 0 ? 'warning' : 'info',
            $n > 0
                ? "Se detectaron $n riesgo(s) automático(s) nuevo(s)."
                : 'No se detectaron riesgos automáticos nuevos.'
        );
        redirect('modules/riesgos/index.php');
    }
}

$reqParam    = input('requerimiento');
$nivelParam  = input('nivel');
$estadoParam = input('estado');
$origenParam = input('origen');

$f = [
    'q'             => mb_substr(input('q'), 0, 100),
    'requerimiento' => isset($reqIdx[$reqParam]) ? $reqParam : '',
    'nivel'         => isset(NIVELES_RIESGO[$nivelParam]) ? $nivelParam : '',
    'estado'        => isset(ESTADOS_RIESGO[$estadoParam]) ? $estadoParam : '',
    'origen'        => isset(RiesgoRepo::ORIGENES[$origenParam]) ? $origenParam : '',
    'abiertos'      => input('abiertos') === '1',
    'desde'         => valid_date(input('desde')),
    'hasta'         => valid_date(input('hasta')),
];
if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
    [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
}
$filtrando = count(array_filter($f, fn($v) => $v !== '' && $v !== null && $v !== false)) > 0;

$riesgos = $repo->listar($f);
$total   = count($riesgos);
$limpiar = url('modules/riesgos/index.php');

$accionesHead = '';
if (can('riesgo.gestionar')) {
    $accionesHead .= '<form method="post" class="d-inline">' . csrf_field()
        . '<input type="hidden" name="accion" value="detectar">'
        . '<button class="btn btn-soft btn-sm" type="submit"><i class="bi bi-cpu"></i> Detectar automáticos</button></form>';
}
if (can('riesgo.registrar')) {
    $accionesHead .= ' <a class="btn btn-primary btn-sm" href="' . e(url('modules/riesgos/form.php')) . '"><i class="bi bi-plus-lg"></i> Nuevo riesgo</a>';
}

$pageTitle  = 'Riesgos';
$activeMenu = 'riesgos';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head('Riesgos', 'Seguimiento y mitigación del proyecto ' . (proyecto_actual()['codigo'] ?? ''), $accionesHead);
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="f-q">Buscar</label>
                <input class="form-control" type="search" id="f-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Título, descripción o requerimiento">
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-nivel">Nivel</label>
                <select class="form-select" id="f-nivel" name="nivel">
                    <option value="">Todos</option>
                    <?php foreach (NIVELES_RIESGO as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['nivel'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-estado">Estado</label>
                <select class="form-select" id="f-estado" name="estado">
                    <option value="">Todos</option>
                    <?php foreach (ESTADOS_RIESGO as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-lg-4">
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
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-origen">Origen</label>
                <select class="form-select" id="f-origen" name="origen">
                    <option value="">Todos</option>
                    <?php foreach (RiesgoRepo::ORIGENES as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['origen'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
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
            <div class="col-sm-6 col-lg-3">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="f-abiertos" name="abiertos" value="1" <?= $f['abiertos'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="f-abiertos">Solo activos</label>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3 d-flex gap-2 justify-content-end">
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
        <i class="bi bi-exclamation-triangle"></i> Listado
        <span class="card-sub"><?= $total ?> <?= $total === 1 ? 'riesgo' : 'riesgos' ?><?= $filtrando ? ' con estos filtros' : '' ?></span>
    </div>
    <?php if ($riesgos): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Riesgo</th>
                        <th scope="col">Requerimiento</th>
                        <th scope="col">Nivel</th>
                        <th scope="col">Probabilidad</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Origen</th>
                        <th scope="col">Identificado</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($riesgos as $r): ?>
                    <tr>
                        <td style="min-width:240px">
                            <a class="fw-semibold" href="<?= e(url('modules/riesgos/ver.php?id=' . (int)$r['id'])) ?>"><?= e($r['titulo']) ?></a>
                        </td>
                        <td class="text-nowrap">
                            <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$r['requerimiento_id'])) ?>">
                                <?= e($r['req_codigo']) ?>
                            </a>
                        </td>
                        <td class="text-nowrap"><?= ui_badge(NIVELES_RIESGO, $r['nivel']) ?></td>
                        <td class="text-nowrap"><?= ui_badge(RiesgoRepo::PROBABILIDADES, $r['probabilidad']) ?></td>
                        <td class="text-nowrap"><?= ui_badge(ESTADOS_RIESGO, $r['estado']) ?></td>
                        <td class="text-nowrap"><?= ui_badge(RiesgoRepo::ORIGENES, $r['origen']) ?></td>
                        <td class="text-nowrap fs-sm">
                            <?= e(fmt_fechahora($r['fecha_identificacion'])) ?>
                            <div class="fs-xs text-subtle"><?= e($r['registrador'] ?: 'Sistema') ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($filtrando): ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ningún riesgo coincide con los filtros.',
            '<a class="btn btn-soft btn-sm" href="' . e($limpiar) . '">Limpiar filtros</a>') ?>
    <?php else: ?>
        <?= ui_empty('bi-shield-check', 'Sin riesgos registrados', 'No hay riesgos registrados en este proyecto.',
            can('riesgo.registrar') ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/riesgos/form.php')) . '">Registrar riesgo</a>' : '') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
