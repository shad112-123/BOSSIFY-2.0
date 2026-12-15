<?php
/**
 * Listado de requerimientos del proyecto activo, con filtros por GET.
 * Lo enlazan el buscador superior (q) y el Dashboard (estado, prioridad, abiertos).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RequerimientoRepo.php';
require_permiso('req.ver');

$repo = new RequerimientoRepo(proyecto_id());
$responsables = $repo->responsables();

// Solo se aceptan valores conocidos; lo demás se ignora (la exportación a Excel usa el mismo método)
$f = RequerimientoRepo::filtrosDesdeRequest($responsables);
$filtrando = count(array_filter($f, fn($v) => $v !== '' && $v !== null && $v !== false)) > 0;

$requerimientos = $repo->listar($f);
$total = count($requerimientos);
$limpiar = url('modules/requerimientos/index.php');

$pageTitle  = 'Requerimientos';
$activeMenu = 'requerimientos';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    'Requerimientos',
    'Seguimiento del proyecto ' . (proyecto_actual()['codigo'] ?? ''),
    (can('copilot.usar') ? '<button type="button" class="btn btn-soft btn-sm" data-copilot-open><i class="bi bi-stars"></i> Preguntar al Copilot</button>' : '')
    . (can('reporte.exportar') ? '<a class="btn btn-soft btn-sm" href="' . e(url('modules/reportes/exportar_excel.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''))) . '" title="Exporta exactamente lo que ves, con los filtros aplicados"><i class="bi bi-file-earmark-excel"></i> Exportar Excel</a>' : '')
    . (can('req.crear') ? '<a class="btn btn-primary btn-sm" href="' . e(url('modules/requerimientos/form.php')) . '"><i class="bi bi-plus-lg"></i> Nuevo</a>' : '')
);
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="f-q">Buscar</label>
                <input class="form-control" type="search" id="f-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Código, título o descripción">
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-estado">Estado</label>
                <select class="form-select" id="f-estado" name="estado">
                    <option value="">Todos</option>
                    <?php foreach (ESTADOS_REQ as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label" for="f-prioridad">Prioridad</label>
                <select class="form-select" id="f-prioridad" name="prioridad">
                    <option value="">Todas</option>
                    <?php foreach (PRIORIDADES as $k => [$lbl]): ?>
                        <option value="<?= e($k) ?>" <?= $f['prioridad'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-lg-4">
                <label class="form-label" for="f-responsable">Responsable</label>
                <select class="form-select" id="f-responsable" name="responsable">
                    <option value="">Todos</option>
                    <option value="sin" <?= $f['responsable'] === 'sin' ? 'selected' : '' ?>>Sin asignar</option>
                    <?php foreach ($responsables as $id => $nombre): ?>
                        <option value="<?= (int)$id ?>" <?= $f['responsable'] === (string)$id ? 'selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-desde">Objetivo desde</label>
                <input class="form-control" type="date" id="f-desde" name="desde" value="<?= e($f['desde']) ?>">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label" for="f-hasta">Objetivo hasta</label>
                <input class="form-control" type="date" id="f-hasta" name="hasta" value="<?= e($f['hasta']) ?>">
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="f-abiertos" name="abiertos" value="1" <?= $f['abiertos'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="f-abiertos">Solo abiertos</label>
                </div>
            </div>
            <div class="col-sm-6 col-lg-5 d-flex gap-2 justify-content-end">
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
        <i class="bi bi-kanban"></i> Listado
        <span class="card-sub"><?= $total ?> <?= $total === 1 ? 'requerimiento' : 'requerimientos' ?><?= $filtrando ? ' con estos filtros' : '' ?></span>
    </div>
    <?php if ($requerimientos): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Código</th>
                        <th scope="col">Título</th>
                        <th scope="col">Prioridad</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Avance</th>
                        <th scope="col">Responsable</th>
                        <th scope="col">Fecha objetivo</th>
                        <?php if (can('copilot.usar')): ?><th scope="col"><span class="visually-hidden">Acciones</span></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($requerimientos as $r): ?>
                    <tr>
                        <td class="font-mono fw-semibold text-nowrap"><a href="<?= e(url('modules/requerimientos/ver.php?id=' . (int)$r['id'])) ?>"><?= e($r['codigo']) ?></a></td>
                        <td style="min-width:240px"><?= e($r['titulo']) ?></td>
                        <td><?= ui_prioridad($r['prioridad']) ?></td>
                        <td><?= ui_estado($r['estado']) ?></td>
                        <td style="min-width:150px"><?= ui_progress($r['porcentaje_avance'], 'sm') ?></td>
                        <td class="text-nowrap">
                            <?php if ($r['responsable']): ?>
                                <span class="d-inline-flex align-items-center gap-2"><?= ui_avatar($r['responsable'], 'xs') ?> <?= e($r['responsable']) ?></span>
                            <?php else: ?>
                                <span class="text-subtle">Sin asignar</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <?= e(fmt_fecha($r['fecha_objetivo'])) ?>
                            <?php if ($r['vencido']): ?>
                                <div class="mt-1"><?= ui_chip('Vencido', 'danger', 'bi-calendar-x') ?></div>
                            <?php endif; ?>
                        </td>
                        <?php if (can('copilot.usar')): ?>
                            <td class="text-end">
                                <button type="button" class="btn btn-ghost btn-icon btn-sm" data-copilot-open
                                        data-copilot-ctx="<?= e($r['codigo']) ?>" data-copilot-title="<?= e($r['titulo']) ?>"
                                        title="Analizar con Copilot" aria-label="Analizar <?= e($r['codigo']) ?> con Copilot">
                                    <i class="bi bi-stars"></i>
                                </button>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($filtrando): ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ningún requerimiento coincide con los filtros.',
            '<a class="btn btn-soft btn-sm" href="' . e($limpiar) . '">Limpiar filtros</a>') ?>
    <?php else: ?>
        <?= ui_empty('bi-kanban', 'Sin requerimientos', 'Este proyecto todavía no tiene requerimientos registrados.') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
