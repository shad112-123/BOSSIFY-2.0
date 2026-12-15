<?php
/**
 * Detalle de un requerimiento: datos, acciones de estado/responsable, avances e historial.
 * Lo enlazan el listado, el Dashboard y las notificaciones (?id=).
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/RequerimientoRepo.php';
require_permiso('req.ver');

$repo = new RequerimientoRepo(proyecto_id());
$id   = input_int('id');
$req  = ($id && $id > 0) ? $repo->buscar($id) : null;   // solo del proyecto activo

$volver = '<a class="btn btn-soft btn-sm" href="' . e(url('modules/requerimientos/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver al listado</a>';

$pageTitle  = $req ? $req['codigo'] : 'Requerimiento no encontrado';
$activeMenu = 'requerimientos';

if (!$req) {
    http_response_code(404);
    require ROOT_PATH . '/core/layout/header.php';
    echo '<div class="card">' . ui_empty('bi-search', 'Requerimiento no encontrado', 'No existe o no pertenece al proyecto activo.', $volver) . '</div>';
    require ROOT_PATH . '/core/layout/footer.php';
    exit;
}

$rol          = user_rol();
$puedeEditar  = can('req.editar') && RequerimientoRepo::puedeEditar($req, $rol);
$puedeAsignar = can('req.asignar') && RequerimientoRepo::puedeAsignar($rol);
$puedeCerrar  = can('req.cerrar') && RequerimientoRepo::puedeCerrar($req, $rol);
$transiciones = can('req.cambiar_estado') ? RequerimientoRepo::transicionesPermitidas($req, $rol, user_id()) : [];
$tecnicos     = $puedeAsignar ? $repo->tecnicos() : [];
if ($puedeAsignar && $req['responsable_id'] !== null && !isset($tecnicos[(int)$req['responsable_id']])) {
    $tecnicos[(int)$req['responsable_id']] = $req['responsable'] . ' (inactivo)';
}

$motivoEstado = '';
$motivoCierre = '';
$estadoSel    = $transiciones[0] ?? '';
$respSel      = $req['responsable_id'] !== null ? (string)$req['responsable_id'] : '';
$errorEstado  = [];
$errorCierre  = '';
$errorResp    = '';

if (is_post()) {
    csrf_check();
    $accion = input('accion');

    if ($accion === 'estado') {
        $nuevoEstado  = input('nuevo_estado');
        $motivoEstado = input('motivo');
        $estadoSel    = $nuevoEstado;

        if (!in_array($nuevoEstado, $transiciones, true)) {
            flash('danger', 'No tienes permiso para realizar ese cambio de estado.');
            redirect('modules/requerimientos/ver.php?id=' . $id);
        }
        if (mb_strlen($motivoEstado) > 500) {
            $errorEstado['motivo'] = 'El comentario admite hasta 500 caracteres.';
        }

        if (!$errorEstado) {
            $repo->cambiarEstado($id, $nuevoEstado, $motivoEstado, $req);
            $msg = match (true) {
                $nuevoEstado === 'completado' && $req['estado'] === 'en_revision'
                    => 'Conformidad registrada. El requerimiento pasó a Completado (100 %).',
                $nuevoEstado === 'cerrado'
                    => 'Requerimiento cerrado.',
                $req['estado'] === 'cerrado'
                    => 'Requerimiento reabierto como ' . label(ESTADOS_REQ, $nuevoEstado) . '.',
                default
                    => 'Estado actualizado a ' . label(ESTADOS_REQ, $nuevoEstado) . '.',
            };
            flash('success', $msg);
            redirect('modules/requerimientos/ver.php?id=' . $id);
        }
    } elseif ($accion === 'cerrar') {
        if (!$puedeCerrar) {
            flash('danger', 'No tienes permiso para cerrar este requerimiento o todavía no está completado.');
            redirect('modules/requerimientos/ver.php?id=' . $id);
        }
        $motivoCierre = input('motivo_cierre');
        if (mb_strlen($motivoCierre) > 500) {
            $errorCierre = 'La nota de cierre admite hasta 500 caracteres.';
        } else {
            $repo->cerrar($id, $motivoCierre, $req);
            flash('success', 'Requerimiento cerrado correctamente.');
            redirect('modules/requerimientos/ver.php?id=' . $id);
        }
    } elseif ($accion === 'responsable') {
        if (!$puedeAsignar) {
            flash('danger', 'Solo un administrador puede asignar el responsable.');
            redirect('modules/requerimientos/ver.php?id=' . $id);
        }
        $respSel = input('responsable_id');
        if ($respSel !== '' && !isset($tecnicos[$respSel])) {
            $errorResp = 'Elige un técnico del proyecto.';
        } else {
            $respId = $respSel !== '' ? (int)$respSel : null;
            $cambio = $repo->asignarResponsable($id, $respId, $req, $tecnicos);
            flash($cambio ? 'success' : 'info', $cambio ? 'Responsable actualizado.' : 'El responsable no cambió.');
            redirect('modules/requerimientos/ver.php?id=' . $id);
        }
    } else {
        flash('danger', 'Acción no válida.');
        redirect('modules/requerimientos/ver.php?id=' . $id);
    }
}

$avances     = $repo->avances($id);
$historial   = $repo->historial($id);
$evidencias  = can('evidencia.ver') ? $repo->evidencias($id) : [];
$riesgos     = can('riesgo.ver') ? $repo->riesgos($id) : [];
$incidencias = can('incidencia.ver') ? $repo->incidencias($id) : [];
$cierre      = $req['estado'] === 'cerrado' ? $repo->cierre($id) : null;

// Evidencias agrupadas por avance (vínculo requerimiento → avance → evidencias)
$evPorAvance = [];
foreach ($evidencias as $ev) {
    $evPorAvance[(int)($ev['avance_id'] ?? 0)][] = $ev;
}
$abierto = $req['estado'] !== 'cerrado';

/** Vista previa de una evidencia: imagen o video embebido; otros tipos, ícono. */
$preview = function (array $ev, bool $grande = false): string {
    $src  = e(url('modules/evidencias/archivo.php?id=' . (int)$ev['id']));
    $link = e(url('modules/evidencias/ver.php?id=' . (int)$ev['id']));
    $alt  = e($ev['nombre_archivo']);
    $media = match ($ev['tipo_archivo']) {
        'imagen' => '<img src="' . $src . '" alt="' . $alt . '" loading="lazy">',
        'video'  => '<video src="' . $src . '#t=0.5" preload="metadata" ' . ($grande ? 'controls' : 'muted') . ' playsinline></video>'
                    . ($grande ? '' : '<span class="ev-play"><i class="bi bi-play-fill"></i></span>'),
        'pdf'    => '<span class="ev-icon"><i class="bi bi-file-earmark-pdf"></i></span>',
        default  => '<span class="ev-icon"><i class="bi bi-file-earmark"></i></span>',
    };
    $chip = ui_badge(ESTADOS_EVIDENCIA, $ev['estado_validacion'], false);
    if ($grande) {
        return '<figure class="ev-card"><div class="ev-media">' . $media . '</div><figcaption>'
            . '<a class="fw-semibold text-truncate d-block" href="' . $link . '" title="' . $alt . '">' . $alt . '</a>'
            . '<span class="fs-xs text-subtle">' . e(fmt_fecha($ev['creado_en'])) . ' · ' . e($ev['usuario']) . ' · ' . e(fmt_bytes((int)$ev['tamano_bytes'])) . '</span>'
            . '<div class="mt-1">' . $chip . '</div></figcaption></figure>';
    }
    return '<a class="ev-thumb" href="' . $link . '" title="' . $alt . '">' . $media . '</a>';
};

// Nombre legible de cada acción del historial: [etiqueta, ícono]
$acciones = [
    'crear_requerimiento'  => ['Creó el requerimiento', 'bi-plus-circle'],
    'editar_requerimiento' => ['Editó el requerimiento', 'bi-pencil'],
    'asignar_responsable'  => ['Cambió el responsable', 'bi-person-check'],
    'cambiar_estado'       => ['Cambió el estado', 'bi-arrow-repeat'],
    'cambiar_prioridad'    => ['Cambió la prioridad', 'bi-reception-3'],
    'cerrar_requerimiento' => ['Cerró el requerimiento', 'bi-lock'],
    'registrar_avance'     => ['Registró un avance', 'bi-graph-up-arrow'],
    'registrar_riesgo'     => ['Registró un riesgo', 'bi-exclamation-triangle'],
    'detectar_riesgo'      => ['Riesgo detectado', 'bi-cpu'],
    'cerrar_riesgo'        => ['Cerró un riesgo', 'bi-shield-check'],
    'editar_avance'        => ['Editó un avance', 'bi-pencil'],
    'subir_evidencia'      => ['Subió una evidencia', 'bi-image'],
    'editar_evidencia'     => ['Editó una evidencia', 'bi-pencil'],
    'validar_evidencia'    => ['Validó una evidencia', 'bi-patch-check'],
    'registrar_incidencia' => ['Reportó una incidencia', 'bi-bug'],
    'asignar_incidencia'   => ['Asignó una incidencia', 'bi-person-check'],
];
// Los valores guardados como clave (en_progreso, critica) o fecha se muestran legibles
$legible = fn(?string $campo, ?string $v) => match ($campo) {
    'estado'                         => label(ESTADOS_REQ, $v),
    'prioridad'                      => label(PRIORIDADES, $v),
    'fecha_inicio', 'fecha_objetivo' => fmt_fecha($v),
    default                          => (string)$v,
};

// Acciones de cabecera: una sola btn-primary por pantalla
$accionesHead = $volver;
if (can('copilot.usar')) {
    $accionesHead .= ' <button type="button" class="btn btn-soft btn-sm" data-copilot-open data-copilot-ctx="' . e($req['codigo']) . '" data-copilot-title="' . e($req['titulo']) . '"><i class="bi bi-stars"></i> Analizar con Copilot</button>';
}
if (can('avance.registrar') && $abierto) {
    $accionesHead .= ' <a class="btn btn-soft btn-sm" href="' . e(url('modules/avances/form.php?req_id=' . $id)) . '"><i class="bi bi-graph-up-arrow"></i> Registrar avance</a>';
}
if ($puedeEditar) {
    $claseEditar = ($transiciones || $puedeCerrar) ? 'btn-soft' : 'btn-primary';
    $accionesHead .= ' <a class="btn ' . $claseEditar . ' btn-sm" href="' . e(url('modules/requerimientos/form.php?id=' . $id)) . '"><i class="bi bi-pencil"></i> Editar</a>';
}
if ($puedeCerrar) {
    $claseCerrar = $transiciones ? 'btn-soft' : 'btn-primary';
    $accionesHead .= ' <button type="button" class="btn ' . $claseCerrar . ' btn-sm" data-bs-toggle="modal" data-bs-target="#modal-cerrar"><i class="bi bi-lock"></i> Cerrar requerimiento</button>';
}

$urlDetalle = url('modules/requerimientos/ver.php?id=' . $id);

require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head($req['codigo'] . ' · ' . $req['titulo'], 'Proyecto ' . (proyecto_actual()['codigo'] ?? ''), $accionesHead);
?>

<?php if ($req['estado'] === 'cerrado'): ?>
    <div class="alert d-flex gap-3 align-items-start mb-3" style="border-color:color-mix(in srgb,var(--c-estado-cerrado) 40%,transparent);background:color-mix(in srgb,var(--c-estado-cerrado) 10%,transparent)">
        <i class="bi bi-lock-fill fs-5" style="color:var(--c-estado-cerrado)"></i>
        <div>
            <strong>Requerimiento cerrado</strong> el <?= e(fmt_fechahora($req['fecha_cierre'])) ?><?= $cierre && $cierre['usuario'] ? ' por ' . e($cierre['usuario']) : '' ?>.
            <?php if ($req['fecha_completado']): ?>Completado el <?= e(fmt_fechahora($req['fecha_completado'])) ?>.<?php endif; ?>
            <?php if ($cierre && trim((string)$cierre['descripcion']) !== ''): ?><div class="fs-sm text-muted mt-1"><?= e($cierre['descripcion']) ?></div><?php endif; ?>
            <div class="fs-xs text-subtle mt-1">Se conserva todo su historial, avances, evidencias y riesgos (RN03).</div>
        </div>
    </div>
<?php elseif ($req['estado'] === 'completado'): ?>
    <div class="alert alert-success d-flex gap-2 align-items-center mb-3 py-2">
        <i class="bi bi-check-circle"></i>
        <span>Completado el <?= e(fmt_fechahora($req['fecha_completado'])) ?>. <?= can('req.cerrar') ? 'Revisa y ciérralo cuando IBR dé su conformidad final.' : 'Pendiente de cierre por IBR.' ?></span>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-card-text"></i> Descripción</div>
            <div class="card-body">
                <p class="mb-4 text-break"><?= nl2br(e($req['descripcion'])) ?></p>
                <h2 class="h6">Criterios de aceptación</h2>
                <?php if (trim((string)$req['criterios_aceptacion']) !== ''): ?>
                    <p class="mb-0 text-break"><?= nl2br(e($req['criterios_aceptacion'])) ?></p>
                <?php else: ?>
                    <p class="text-subtle mb-0">Sin criterios registrados.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle"></i> Datos</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?= ui_estado($req['estado']) ?>
                    <?= ui_prioridad($req['prioridad']) ?>
                    <?php if ($req['vencido']): ?><?= ui_chip('Vencido', 'danger', 'bi-calendar-x') ?><?php endif; ?>
                </div>
                <div class="mb-3"><?= ui_progress($req['porcentaje_avance']) ?></div>
                <dl class="row fs-sm mb-0">
                    <dt class="col-5 text-muted fw-normal">Responsable</dt>
                    <dd class="col-7"><?= $req['responsable'] ? e($req['responsable']) : '<span class="text-subtle">Sin asignar</span>' ?></dd>
                    <dt class="col-5 text-muted fw-normal">Creado por</dt>
                    <dd class="col-7"><?= e($req['creador']) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Creado</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($req['creado_en'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Inicio</dt>
                    <dd class="col-7"><?= e(fmt_fecha($req['fecha_inicio'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Objetivo</dt>
                    <dd class="col-7"><?= e(fmt_fecha($req['fecha_objetivo'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Completado</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($req['fecha_completado'])) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Cierre</dt>
                    <dd class="col-7"><?= e(fmt_fechahora($req['fecha_cierre'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php if ($transiciones || $puedeAsignar): ?>
<div class="row g-3 mb-3">
    <?php if ($transiciones): ?>
        <div class="<?= $puedeAsignar ? 'col-lg-7' : 'col-12' ?>">
            <div class="card h-100">
                <div class="card-header">
                    <?php if ($rol === 'ibr'): ?>
                        <i class="bi bi-patch-check"></i> Revisión de conformidad
                    <?php else: ?>
                        <i class="bi bi-arrow-repeat"></i> Cambiar estado
                    <?php endif; ?>
                    <span class="card-sub">Actual: <?= e(label(ESTADOS_REQ, $req['estado'])) ?></span>
                </div>
                <div class="card-body">
                    <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="estado">

                        <?php if ($rol === 'administrador'): ?>
                            <?php if ($req['estado'] === 'cerrado'): ?>
                                <div class="col-12">
                                    <p class="fs-sm text-muted mb-0">
                                        <i class="bi bi-info-circle"></i> Este requerimiento está cerrado. Como administrador puedes cambiar su estado para reabrirlo.
                                    </p>
                                </div>
                            <?php endif; ?>
                            <div class="col-sm-5">
                                <label class="form-label" for="nuevo_estado">Nuevo estado</label>
                                <select class="form-select" id="nuevo_estado" name="nuevo_estado">
                                    <?php foreach ($transiciones as $est): ?>
                                        <option value="<?= e($est) ?>" <?= $estadoSel === $est ? 'selected' : '' ?>>
                                            <?= e(label(ESTADOS_REQ, $est)) ?><?= $est === 'completado' && (float)$req['porcentaje_avance'] < 100 ? ' (100 %)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-7">
                                <label class="form-label" for="motivo-estado">Motivo (opcional)</label>
                                <input class="form-control<?= isset($errorEstado['motivo']) ? ' is-invalid' : '' ?>" id="motivo-estado" name="motivo" maxlength="500" value="<?= e($motivoEstado) ?>" placeholder="Ej. Reabierto por ajuste solicitado">
                                <?php if (isset($errorEstado['motivo'])): ?>
                                    <div class="invalid-feedback"><?= e($errorEstado['motivo']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-check-lg"></i> Actualizar estado</button>
                            </div>

                        <?php elseif ($rol === 'ibr'): ?>
                            <div class="col-12">
                                <p class="fs-sm text-muted mb-0">
                                    Al dar conformidad el requerimiento pasa a <strong>Completado</strong> y su avance se fija en <strong>100 %</strong>. Si tiene observaciones, devuélvelo a <strong>En progreso</strong>.
                                </p>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="motivo-estado">Observación (opcional)</label>
                                <input class="form-control<?= isset($errorEstado['motivo']) ? ' is-invalid' : '' ?>" id="motivo-estado" name="motivo" maxlength="500" value="<?= e($motivoEstado) ?>" placeholder="Ej. Validado en ambiente de pruebas">
                                <?php if (isset($errorEstado['motivo'])): ?>
                                    <div class="invalid-feedback"><?= e($errorEstado['motivo']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                                <button class="btn btn-soft btn-sm" type="submit" name="nuevo_estado" value="en_progreso">
                                    <i class="bi bi-arrow-counterclockwise"></i> Observar y devolver
                                </button>
                                <button class="btn btn-primary btn-sm" type="submit" name="nuevo_estado" value="completado">
                                    <i class="bi bi-check-circle"></i> Dar conformidad
                                </button>
                            </div>

                        <?php else: /* técnico responsable */ ?>
                            <div class="col-12">
                                <label class="form-label" for="motivo-estado">Comentario (opcional)</label>
                                <input class="form-control<?= isset($errorEstado['motivo']) ? ' is-invalid' : '' ?>" id="motivo-estado" name="motivo" maxlength="500" value="<?= e($motivoEstado) ?>" placeholder="Motivo del cambio de estado">
                                <?php if (isset($errorEstado['motivo'])): ?>
                                    <div class="invalid-feedback"><?= e($errorEstado['motivo']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                                <?php if ($req['estado'] === 'pendiente'): ?>
                                    <button class="btn btn-primary btn-sm" type="submit" name="nuevo_estado" value="en_progreso">
                                        <i class="bi bi-play-circle"></i> Iniciar trabajo (En progreso)
                                    </button>
                                <?php elseif ($req['estado'] === 'en_progreso'): ?>
                                    <button class="btn btn-soft btn-sm" type="submit" name="nuevo_estado" value="bloqueado">
                                        <i class="bi bi-slash-circle"></i> Marcar bloqueado
                                    </button>
                                    <button class="btn btn-primary btn-sm" type="submit" name="nuevo_estado" value="en_revision">
                                        <i class="bi bi-eye"></i> Enviar a revisión
                                    </button>
                                <?php elseif ($req['estado'] === 'bloqueado'): ?>
                                    <button class="btn btn-primary btn-sm" type="submit" name="nuevo_estado" value="en_progreso">
                                        <i class="bi bi-arrow-clockwise"></i> Reanudar (En progreso)
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($puedeAsignar): ?>
        <div class="<?= $transiciones ? 'col-lg-5' : 'col-12' ?>">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-person-check"></i> Asignar responsable</div>
                <div class="card-body">
                    <form method="post" action="<?= e($urlDetalle) ?>" class="row g-3" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="responsable">
                        <div class="col-12">
                            <label class="form-label" for="responsable_id">Técnico asignado</label>
                            <select class="form-select<?= $errorResp !== '' ? ' is-invalid' : '' ?>" id="responsable_id" name="responsable_id">
                                <option value="">Sin asignar</option>
                                <?php foreach ($tecnicos as $tid => $nombre): ?>
                                    <option value="<?= (int)$tid ?>" <?= $respSel === (string)$tid ? 'selected' : '' ?>><?= e($nombre) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($errorResp !== ''): ?>
                                <div class="invalid-feedback"><?= e($errorResp) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="btn btn-soft btn-sm" type="submit"><i class="bi bi-check-lg"></i> Guardar responsable</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-graph-up-arrow"></i> Avances <span class="card-sub"><?= count($avances) ?></span></div>
            <?php if ($avances): ?>
                <ul class="timeline">
                    <?php foreach ($avances as $a): ?>
                        <li>
                            <?= ui_avatar($a['usuario']) ?>
                            <div class="tl-body">
                                <div class="tl-meta"><strong class="text-body"><?= e($a['usuario']) ?></strong> · <?= e(fmt_fechahora($a['fecha_registro'])) ?></div>
                                <div class="tl-text"><?= e($a['descripcion']) ?></div>
                                <span class="pct-change">
                                    <span class="from"><?= e(fmt_pct($a['porcentaje_anterior'])) ?></span>
                                    <i class="bi bi-arrow-right text-subtle"></i>
                                    <span class="to" style="color:var(--c-<?= progress_tone((float)$a['porcentaje_nuevo']) ?>)"><?= e(fmt_pct($a['porcentaje_nuevo'])) ?></span>
                                </span>
                                <?php if (!empty($evPorAvance[(int)$a['id']])): ?>
                                    <div class="ev-strip mt-2">
                                        <?php foreach ($evPorAvance[(int)$a['id']] as $ev) echo $preview($ev); ?>
                                    </div>
                                <?php endif; ?>
                                <div class="mt-1"><a class="fs-xs" href="<?= e(url('modules/avances/ver.php?id=' . (int)$a['id'])) ?>">Ver avance <i class="bi bi-arrow-right"></i></a></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-graph-up-arrow', 'Sin avances', 'El equipo técnico todavía no registró avances.') ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clock-history"></i> Historial <span class="card-sub"><?= count($historial) ?></span></div>
            <?php if ($historial): ?>
                <ul class="list-x">
                    <?php foreach ($historial as $h):
                        [$texto, $icono] = $acciones[$h['accion']] ?? [ucfirst(str_replace('_', ' ', $h['accion'])), 'bi-dot'];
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
                <?= ui_empty('bi-clock-history', 'Sin historial', 'Los cambios de este requerimiento aparecerán aquí.') ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3 mt-0">
    <?php if (can('evidencia.ver')): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-images"></i> Evidencias <span class="card-sub"><?= count($evidencias) ?> · imágenes, videos y documentos</span>
                <?php if (can('evidencia.subir') && $abierto): ?>
                    <a class="btn btn-soft btn-sm ms-auto" href="<?= e(url('modules/evidencias/form.php?req_id=' . $id)) ?>"><i class="bi bi-upload"></i> Subir evidencia</a>
                <?php endif; ?>
            </div>
            <?php if ($evidencias): ?>
                <div class="card-body"><div class="ev-grid">
                    <?php foreach ($evidencias as $ev) echo $preview($ev, true); ?>
                </div></div>
            <?php else: ?>
                <?= ui_empty('bi-images', 'Sin evidencias', 'Las imágenes y videos que se adjunten al requerimiento o a sus avances aparecerán aquí.') ?>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (can('riesgo.ver')): ?>
    <div class="<?= can('incidencia.ver') ? 'col-lg-6' : 'col-12' ?>">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-shield-exclamation"></i> Riesgos <span class="card-sub"><?= count($riesgos) ?></span>
                <?php if (can('riesgo.registrar') && $abierto): ?>
                    <a class="btn btn-soft btn-sm ms-auto" href="<?= e(url('modules/riesgos/form.php?req_id=' . $id)) ?>"><i class="bi bi-plus-lg"></i> Registrar riesgo</a>
                <?php endif; ?>
            </div>
            <?php if ($riesgos): ?>
                <ul class="list-x">
                    <?php foreach ($riesgos as $ri): ?>
                        <li>
                            <div class="flex-grow-1 min-w-0">
                                <a class="fw-semibold fs-sm d-block text-truncate" href="<?= e(url('modules/riesgos/ver.php?id=' . (int)$ri['id'])) ?>"><?= e($ri['titulo']) ?></a>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <?= ui_badge(NIVELES_RIESGO, $ri['nivel']) ?>
                                    <?= ui_badge(ESTADOS_RIESGO, $ri['estado']) ?>
                                    <?= $ri['origen'] === 'automatico' ? ui_chip('Automático', 'accent', 'bi-cpu') : '' ?>
                                </div>
                            </div>
                            <span class="fs-xs text-subtle text-nowrap"><?= e(fmt_fecha($ri['fecha_identificacion'])) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-shield-check', 'Sin riesgos', 'No hay riesgos registrados ni detectados para este requerimiento.') ?>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (can('incidencia.ver')): ?>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-bug"></i> Incidencias <span class="card-sub"><?= count($incidencias) ?></span>
                <?php if (can('incidencia.registrar') && $abierto): ?>
                    <a class="btn btn-soft btn-sm ms-auto" href="<?= e(url('modules/incidencias/form.php?req_id=' . $id)) ?>"><i class="bi bi-plus-lg"></i> Reportar</a>
                <?php endif; ?>
            </div>
            <?php if ($incidencias): ?>
                <ul class="list-x">
                    <?php foreach ($incidencias as $in): ?>
                        <li>
                            <div class="flex-grow-1 min-w-0">
                                <a class="fw-semibold fs-sm d-block text-truncate" href="<?= e(url('modules/incidencias/ver.php?id=' . (int)$in['id'])) ?>"><?= e($in['titulo']) ?></a>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <?= ui_badge(SEVERIDADES, $in['severidad']) ?>
                                    <?= ui_badge(ESTADOS_INCIDENCIA, $in['estado']) ?>
                                </div>
                            </div>
                            <span class="fs-xs text-subtle text-nowrap"><?= e($in['asignado'] ?? 'Sin asignar') ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <?= ui_empty('bi-bug', 'Sin incidencias', 'No hay incidencias reportadas para este requerimiento.') ?>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($puedeCerrar): ?>
<div class="modal fade" id="modal-cerrar" tabindex="-1" aria-labelledby="modal-cerrar-titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= e($urlDetalle) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="cerrar">
                <div class="modal-header">
                    <h2 class="modal-title h6 mb-0" id="modal-cerrar-titulo">
                        <i class="bi bi-lock me-1"></i> Confirmar cierre de <?= e($req['codigo']) ?>
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-semibold mb-2"><?= e($req['titulo']) ?></p>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <?= ui_estado($req['estado']) ?>
                        <span class="fs-sm text-muted">Avance: <?= e(fmt_pct($req['porcentaje_avance'])) ?></span>
                    </div>
                    <p class="fs-sm text-muted mb-3">
                        Al cerrar este requerimiento se registrará la fecha de cierre y pasará al estado <strong>Cerrado</strong>.
                        No se borrará ningún registro y quedará constancia en el historial; solo un administrador podrá reabrirlo después.
                    </p>
                    <div>
                        <label class="form-label" for="motivo-cierre">Nota de cierre (opcional)</label>
                        <textarea class="form-control<?= $errorCierre !== '' ? ' is-invalid' : '' ?>" id="motivo-cierre" name="motivo_cierre" rows="3" maxlength="500" placeholder="Ej. IBR validó y aprobó el cierre del requerimiento."><?= e($motivoCierre) ?></textarea>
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
        new bootstrap.Modal(document.getElementById('modal-cerrar')).show();
    }
});
</script>
<?php endif; ?>
<?php endif; ?>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
