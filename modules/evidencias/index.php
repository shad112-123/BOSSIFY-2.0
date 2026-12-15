<?php
/**
 * Listado de evidencias del proyecto activo, con filtros por GET.
 * Ver: todos los roles. Subir: administrador, IBR y técnico (evidencia.subir).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/EvidenciaRepo.php';
require_permiso('evidencia.ver');

$repo   = new EvidenciaRepo(proyecto_id());
$reqs   = $repo->requerimientos();
$reqIdx = array_column($reqs, null, 'id');

$reqParam    = input('requerimiento');
$tipoParam   = input('tipo');
$estadoParam = input('estado');

$f = [
    'q'             => mb_substr(input('q'), 0, 100),
    'requerimiento' => isset($reqIdx[$reqParam]) ? $reqParam : '',
    'tipo'          => isset(EvidenciaRepo::TIPOS[$tipoParam]) ? $tipoParam : '',
    'estado'        => isset(ESTADOS_EVIDENCIA[$estadoParam]) ? $estadoParam : '',
    'desde'         => valid_date(input('desde')),
    'hasta'         => valid_date(input('hasta')),
];
if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
    [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
}
$filtrando = count(array_filter($f, fn($v) => $v !== '' && $v !== null)) > 0;

$evidencias = $repo->listar($f);
$total      = count($evidencias);
$limpiar    = url('modules/evidencias/index.php');

$accionesHead = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/avances/index.php')) . '"><i class="bi bi-graph-up-arrow"></i> Avances</a>';
if (can('evidencia.subir')) {
    $accionesHead .= ' <a class="btn btn-primary btn-sm" href="' . e(url('modules/evidencias/form.php')) . '"><i class="bi bi-upload"></i> Subir evidencia</a>';
}

$pageTitle  = 'Evidencias';
$activeMenu = 'evidencias';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head('Evidencias', 'Archivos y pruebas del proyecto ' . (proyecto_actual()['codigo'] ?? ''), $accionesHead);
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="f-q">Buscar</label>
                <input class="form-control" type="search" id="f-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Archivo, descripción o código">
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
            <div class="col-sm-3 col-lg-2">
                <label class="form-label" for="f-tipo">Tipo</label>
                <select class="form-select" id="f-tipo" name="tipo">
                    <option value="">Todos</option>
                    <?php foreach (EvidenciaRepo::TIPOS as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['tipo'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-3 col-lg-2">
                <label class="form-label" for="f-estado">Validación</label>
                <select class="form-select" id="f-estado" name="estado">
                    <option value="">Todas</option>
                    <?php foreach (ESTADOS_EVIDENCIA as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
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
        <i class="bi bi-paperclip"></i> Listado
        <span class="card-sub"><?= $total ?> <?= $total === 1 ? 'evidencia' : 'evidencias' ?><?= $filtrando ? ' con estos filtros' : '' ?></span>
    </div>
    <?php if ($evidencias): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Archivo</th>
                        <th scope="col">Requerimiento</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Tamaño</th>
                        <th scope="col">Validación</th>
                        <th scope="col">Subido por</th>
                        <th scope="col">Fecha</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($evidencias as $ev): ?>
                    <tr>
                        <td style="min-width:220px">
                            <a class="fw-semibold" href="<?= e(url('modules/evidencias/ver.php?id=' . (int)$ev['id'])) ?>">
                                <?= e($ev['nombre_archivo']) ?>
                            </a>
                            <?php if ($ev['descripcion']): ?>
                                <div class="fs-xs text-subtle text-truncate" style="max-width:280px"><?= e($ev['descripcion']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <a class="font-mono fw-semibold" href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$ev['requerimiento_id'])) ?>">
                                <?= e($ev['req_codigo']) ?>
                            </a>
                        </td>
                        <td class="text-nowrap"><?= ui_badge(EvidenciaRepo::TIPOS, $ev['tipo_archivo']) ?></td>
                        <td class="text-nowrap fs-sm"><?= e(fmt_bytes((int)$ev['tamano_bytes'])) ?></td>
                        <td class="text-nowrap"><?= ui_badge(ESTADOS_EVIDENCIA, $ev['estado_validacion']) ?></td>
                        <td class="text-nowrap">
                            <span class="d-inline-flex align-items-center gap-2"><?= ui_avatar($ev['usuario'], 'xs') ?> <?= e($ev['usuario']) ?></span>
                        </td>
                        <td class="text-nowrap fs-sm">
                            <?= e(fmt_fechahora($ev['creado_en'])) ?>
                            <div class="fs-xs text-subtle"><?= e(tiempo_relativo($ev['creado_en'])) ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($filtrando): ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ninguna evidencia coincide con los filtros.',
            '<a class="btn btn-soft btn-sm" href="' . e($limpiar) . '">Limpiar filtros</a>') ?>
    <?php else: ?>
        <?= ui_empty('bi-paperclip', 'Sin evidencias', 'Todavía no se subieron evidencias en este proyecto.',
            can('evidencia.subir') ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/evidencias/form.php')) . '">Subir evidencia</a>' : '') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
