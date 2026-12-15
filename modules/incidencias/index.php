<?php
/**
 * Listado de incidencias del proyecto activo, con filtros por GET.
 * Ver: todos los roles. Reportar: administrador, IBR y técnico (incidencia.registrar).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/IncidenciaRepo.php';
require_permiso('incidencia.ver');

$repo      = new IncidenciaRepo(proyecto_id());
$reqs      = $repo->requerimientos();
$reqIdx    = array_column($reqs, null, 'id');
$asignados = $repo->asignados();

$reqParam = input('requerimiento');
$sevParam = input('severidad');
$estParam = input('estado');
$asiParam = input('asignado');

$f = [
    'q'             => mb_substr(input('q'), 0, 100),
    'requerimiento' => isset($reqIdx[$reqParam]) ? $reqParam : '',
    'severidad'     => isset(SEVERIDADES[$sevParam]) ? $sevParam : '',
    'estado'        => isset(ESTADOS_INCIDENCIA[$estParam]) ? $estParam : '',
    'asignado'      => ($asiParam === 'sin' || isset($asignados[$asiParam])) ? $asiParam : '',
    'abiertas'      => input('abiertas') === '1',
    'desde'         => valid_date(input('desde')),
    'hasta'         => valid_date(input('hasta')),
];
if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
    [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
}
$filtrando = count(array_filter($f, fn($v) => $v !== '' && $v !== null && $v !== false)) > 0;

$incidencias = $repo->listar($f);
$total       = count($incidencias);
$limpiar     = url('modules/incidencias/index.php');

$pageTitle  = 'Incidencias';
$activeMenu = 'incidencias';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    'Incidencias',
    'Defectos y hallazgos del proyecto ' . (proyecto_actual()['codigo'] ?? ''),
    can('incidencia.registrar')
        ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/incidencias/form.php')) . '"><i class="bi bi-plus-lg"></i> Reportar incidencia</a>'
        : ''
);
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="f-q">Buscar</label>
                <input class="form-control" type="search" id="f-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Título, descripción o requerimiento">
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-sev">Severidad</label>
                <select class="form-select" id="f-sev" name="severidad">
                    <option value="">Todas</option>
                    <?php foreach (SEVERIDADES as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['severidad'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-estado">Estado</label>
                <select class="form-select" id="f-estado" name="estado">
                    <option value="">Todos</option>
                    <?php foreach (ESTADOS_INCIDENCIA as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-lg-4">
                <label class="form-label" for="f-asignado">Asignado a</label>
                <select class="form-select" id="f-asignado" name="asignado">
                    <option value="">Todos</option>
                    <option value="sin" <?= $f['asignado'] === 'sin' ? 'selected' : '' ?>>Sin asignar</option>
                    <?php foreach ($asignados as $aid => $nombre): ?>
                        <option value="<?= (int)$aid ?>" <?= $f['asignado'] === (string)$aid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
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
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-desde">Desde</label>
                <input class="form-control" type="date" id="f-desde" name="desde" value="<?= e($f['desde']) ?>">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-hasta">Hasta</label>
                <input class="form-control" type="date" id="f-hasta" name="hasta" value="<?= e($f['hasta']) ?>">
            </div>
            <div class="col-sm-6 col-lg-2">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="f-abiertas" name="abiertas" value="1" <?= $f['abiertas'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="f-abiertas">Solo abiertas</label>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2 d-flex gap-2 justify-content-end">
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
        <i class="bi bi-bug"></i> Listado
        <span class="card-sub"><?= $total ?> <?= $total === 1 ? 'incidencia' : 'incidencias' ?><?= $filtrando ? ' con estos filtros' : '' ?></span>
    </div>
    <?php if ($incidencias): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Incidencia</th>
                        <th scope="col">Requerimiento</th>
                        <th scope="col">Severidad</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Asignado a</th>
                        <th scope="col">Reportada</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($incidencias as $i): ?>
                    <tr>
                        <td style="min-width:240px">
                            <a class="fw-semibold" href="<?= e(url('modules/incidencias/ver.php?id=' . (int)$i['id'])) ?>"><?= e($i['titulo']) ?></a>
                            <div class="fs-xs text-subtle">Por <?= e($i['reportante']) ?></div>
                        </td>
                        <td class="text-nowrap">
                            <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$i['requerimiento_id'])) ?>">
                                <?= e($i['req_codigo']) ?>
                            </a>
                        </td>
                        <td class="text-nowrap"><?= ui_badge(SEVERIDADES, $i['severidad']) ?></td>
                        <td class="text-nowrap"><?= ui_badge(ESTADOS_INCIDENCIA, $i['estado']) ?></td>
                        <td class="text-nowrap">
                            <?php if ($i['asignado']): ?>
                                <span class="d-inline-flex align-items-center gap-2"><?= ui_avatar($i['asignado'], 'xs') ?> <?= e($i['asignado']) ?></span>
                            <?php else: ?>
                                <span class="text-subtle">Sin asignar</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap fs-sm">
                            <?= e(fmt_fechahora($i['creado_en'])) ?>
                            <div class="fs-xs text-subtle"><?= e(tiempo_relativo($i['creado_en'])) ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($filtrando): ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ninguna incidencia coincide con los filtros.',
            '<a class="btn btn-soft btn-sm" href="' . e($limpiar) . '">Limpiar filtros</a>') ?>
    <?php else: ?>
        <?= ui_empty('bi-bug', 'Sin incidencias', 'No hay incidencias registradas en este proyecto.',
            can('incidencia.registrar') ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/incidencias/form.php')) . '">Reportar incidencia</a>' : '') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
