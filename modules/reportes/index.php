<?php
/**
 * Reportes (CA05): exportación del seguimiento a Excel con filtros, e historial de exportaciones.
 * Visible para administrador, IBR y gerencia (reporte.ver); exportar exige reporte.exportar.
 */
require __DIR__ . '/../../core/bootstrap.php';
require ROOT_PATH . '/modules/requerimientos/RequerimientoRepo.php';
require __DIR__ . '/ReporteRepo.php';
require_permiso('reporte.ver');

$reqRepo      = new RequerimientoRepo(proyecto_id());
$repRepo      = new ReporteRepo(proyecto_id());
$responsables = $reqRepo->responsables();
$f            = RequerimientoRepo::filtrosDesdeRequest($responsables);
$vista        = $reqRepo->listar($f);
$qs           = http_build_query(array_filter([
    'q' => $f['q'], 'estado' => $f['estado'], 'prioridad' => $f['prioridad'], 'responsable' => $f['responsable'],
    'abiertos' => $f['abiertos'] ? '1' : '', 'desde' => $f['desde'], 'hasta' => $f['hasta'],
], fn($v) => $v !== '' && $v !== null));
$historial    = $repRepo->historial(15);

$pageTitle  = 'Reportes';
$activeMenu = 'reportes';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head('Reportes', 'Exporta el seguimiento del proyecto ' . (proyecto_actual()['codigo'] ?? '') . ' a Excel, con los mismos datos que en pantalla.');
?>
<div class="row g-3">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-file-earmark-excel"></i> Seguimiento de requerimientos <span class="card-sub">.xlsx · 4 hojas</span></div>
            <div class="card-body">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-12">
                        <label class="form-label" for="r-q">Buscar</label>
                        <input class="form-control" type="search" id="r-q" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="Código, título o descripción">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="r-estado">Estado</label>
                        <select class="form-select" id="r-estado" name="estado">
                            <option value="">Todos</option>
                            <?php foreach (ESTADOS_REQ as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="r-prio">Prioridad</label>
                        <select class="form-select" id="r-prio" name="prioridad">
                            <option value="">Todas</option>
                            <?php foreach (PRIORIDADES as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $f['prioridad'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="r-resp">Responsable</label>
                        <select class="form-select" id="r-resp" name="responsable">
                            <option value="">Todos</option>
                            <option value="sin" <?= $f['responsable'] === 'sin' ? 'selected' : '' ?>>Sin asignar</option>
                            <?php foreach ($responsables as $id => $n): ?><option value="<?= (int)$id ?>" <?= $f['responsable'] === (string)$id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="form-label" for="r-desde">Objetivo desde</label>
                        <input class="form-control" type="date" id="r-desde" name="desde" value="<?= e($f['desde']) ?>">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="form-label" for="r-hasta">Objetivo hasta</label>
                        <input class="form-control" type="date" id="r-hasta" name="hasta" value="<?= e($f['hasta']) ?>">
                    </div>
                    <div class="col-sm-4">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="r-abiertos" name="abiertos" value="1" <?= $f['abiertos'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="r-abiertos">Solo abiertos</label>
                        </div>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-2 justify-content-end mt-3">
                        <button class="btn btn-soft btn-sm" type="submit"><i class="bi bi-funnel"></i> Aplicar filtros</button>
                        <a class="btn btn-soft btn-sm" href="<?= e(url('modules/requerimientos/index.php' . ($qs ? '?' . $qs : ''))) ?>"><i class="bi bi-eye"></i> Ver en pantalla</a>
                        <?php if (can('reporte.exportar')): ?>
                            <a class="btn btn-primary btn-sm" href="<?= e(url('modules/reportes/exportar_excel.php' . ($qs ? '?' . $qs : ''))) ?>"><i class="bi bi-download"></i> Exportar Excel</a>
                        <?php endif; ?>
                    </div>
                </form>
                <hr>
                <div class="d-flex flex-wrap align-items-center gap-2 fs-sm">
                    <i class="bi bi-info-circle text-subtle"></i>
                    <span>Con estos filtros se exportan <strong><?= count($vista) ?> requerimiento(s)</strong>:
                        <?= e(ReporteRepo::describirFiltros($f, $responsables)) ?>.</span>
                </div>
                <ul class="fs-sm text-muted mt-2 mb-0">
                    <li><strong>Seguimiento:</strong> lo mismo que el listado (código, estado, prioridad, % avance, responsable, fecha, vencido) más avances, evidencias y riesgos abiertos.</li>
                    <li><strong>Avances, Evidencias y Riesgos:</strong> el detalle de esos requerimientos (vínculo requerimiento → avance → evidencias).</li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clock-history"></i> Exportaciones recientes</div>
            <?php if ($historial): ?>
                <ul class="list-x">
                    <?php foreach ($historial as $h): $fl = json_decode((string)$h['filtros'], true) ?: []; ?>
                        <li>
                            <?= ui_avatar($h['usuario'], 'sm') ?>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fs-sm fw-semibold text-truncate"><?= e($h['titulo']) ?></div>
                                <div class="fs-xs text-subtle text-truncate"><?= e($h['usuario']) ?> · <?= e(tiempo_relativo($h['fecha_generacion'])) ?> · <?= $fl ? e(count($fl) . ' filtro(s)') : 'sin filtros' ?></div>
                            </div>
                            <?= ui_chip('Excel', 'success', 'bi-file-earmark-excel') ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-file-earmark-spreadsheet', 'Sin exportaciones', 'Las exportaciones a Excel quedan registradas aquí.') ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
