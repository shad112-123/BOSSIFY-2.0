<?php
/**
 * Listado de despliegues del proyecto activo, con filtros por GET.
 * Ver: todos los roles. Registrar: administrador y técnico (despliegue.registrar).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/DespliegueRepo.php';
require_permiso('despliegue.ver');

$repo         = new DespliegueRepo(proyecto_id());
$responsables = $repo->responsables();

$estParam  = input('estado');
$respParam = input('responsable');
$f = [
    'q'           => mb_substr(input('q'), 0, 100),
    'estado'      => isset(ESTADOS_DESPLIEGUE[$estParam]) ? $estParam : '',
    'responsable' => isset($responsables[$respParam]) ? $respParam : '',
    'desde'       => valid_date(input('desde')),
    'hasta'       => valid_date(input('hasta')),
];
if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
    [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
}
$filtrando = count(array_filter($f, fn($v) => $v !== '' && $v !== null)) > 0;

$despliegues = $repo->listar($f);
$total       = count($despliegues);
$limpiar     = url('modules/despliegues/index.php');

$pageTitle  = 'Despliegues';
$activeMenu = 'despliegues';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    'Despliegues',
    'Versiones y snapshots históricos del proyecto ' . (proyecto_actual()['codigo'] ?? ''),
    can('despliegue.registrar')
        ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/despliegues/form.php')) . '"><i class="bi bi-plus-lg"></i> Nuevo despliegue</a>'
        : ''
);
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="f-q">Buscar</label>
                <input class="form-control" type="search" id="f-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Versión, descripción u observaciones">
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-estado">Estado</label>
                <select class="form-select" id="f-estado" name="estado">
                    <option value="">Todos</option>
                    <?php foreach (ESTADOS_DESPLIEGUE as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-8 col-lg-3">
                <label class="form-label" for="f-resp">Responsable</label>
                <select class="form-select" id="f-resp" name="responsable">
                    <option value="">Todos</option>
                    <?php foreach ($responsables as $rid => $nombre): ?>
                        <option value="<?= (int)$rid ?>" <?= $f['responsable'] === (string)$rid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-3">
                <label class="form-label" for="f-desde">Desde</label>
                <input class="form-control" type="date" id="f-desde" name="desde" value="<?= e($f['desde']) ?>">
            </div>
            <div class="col-6 col-lg-3">
                <label class="form-label" for="f-hasta">Hasta</label>
                <input class="form-control" type="date" id="f-hasta" name="hasta" value="<?= e($f['hasta']) ?>">
            </div>
            <div class="col-12 col-lg-9 d-flex gap-2 justify-content-end">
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
        <i class="bi bi-rocket-takeoff"></i> Listado
        <span class="card-sub"><?= $total ?> <?= $total === 1 ? 'despliegue' : 'despliegues' ?><?= $filtrando ? ' con estos filtros' : '' ?></span>
    </div>
    <?php if ($despliegues): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Versión</th>
                        <th scope="col">Descripción</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Snapshot</th>
                        <th scope="col">Avance capturado</th>
                        <th scope="col">Responsable</th>
                        <th scope="col">Fecha</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($despliegues as $d): ?>
                    <tr>
                        <td class="font-mono fw-semibold text-nowrap">
                            <a href="<?= e(url('modules/despliegues/ver.php?id=' . (int)$d['id'])) ?>"><?= e($d['codigo_version']) ?></a>
                        </td>
                        <td style="min-width:240px"><?= e($d['descripcion'] ?: '—') ?></td>
                        <td class="text-nowrap"><?= ui_badge(ESTADOS_DESPLIEGUE, $d['estado']) ?></td>
                        <td class="text-nowrap fs-sm">
                            <i class="bi bi-camera text-subtle"></i> <?= (int)$d['total_snapshot'] ?> req.
                        </td>
                        <td style="min-width:150px"><?= ui_progress($d['avance_promedio'], 'sm') ?></td>
                        <td class="text-nowrap">
                            <span class="d-inline-flex align-items-center gap-2"><?= ui_avatar($d['responsable'], 'xs') ?> <?= e($d['responsable']) ?></span>
                        </td>
                        <td class="text-nowrap fs-sm">
                            <?= e(fmt_fechahora($d['fecha_despliegue'])) ?>
                            <div class="fs-xs text-subtle"><?= e(tiempo_relativo($d['fecha_despliegue'])) ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($filtrando): ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ningún despliegue coincide con los filtros.',
            '<a class="btn btn-soft btn-sm" href="' . e($limpiar) . '">Limpiar filtros</a>') ?>
    <?php else: ?>
        <?= ui_empty('bi-rocket-takeoff', 'Sin despliegues', 'Registra el primer despliegue para capturar un snapshot y comparar avances.',
            can('despliegue.registrar') ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/despliegues/form.php')) . '">Nuevo despliegue</a>' : '') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
