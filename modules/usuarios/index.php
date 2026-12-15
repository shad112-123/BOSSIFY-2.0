<?php
/**
 * Usuarios (solo administrador): listado con filtros, activar/desactivar y restablecer contraseña.
 * Crear y editar (rol, proyectos): form.php. Nunca se borra un usuario.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/UsuarioRepo.php';
require_permiso('usuarios.gestionar');

$repo = new UsuarioRepo();

// ---------------------------------------------------------------- acciones POST
if (is_post()) {
    csrf_check();
    require_permiso('usuarios.gestionar');
    $id = input_int('id');
    $u  = $id ? $repo->buscar($id) : null;
    $volver = 'modules/usuarios/index.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
    if (!$u) {
        flash('danger', 'El usuario no existe.');
        redirect($volver);
    }
    $nombre = $u['nombres'] . ' ' . $u['apellidos'];

    switch (input('accion')) {
        case 'estado':
            $nuevo = input('estado');
            if (!isset(UsuarioRepo::ESTADOS[$nuevo])) {
                flash('danger', 'Estado no válido.');
            } elseif ($id === user_id() && $nuevo !== 'activo') {
                flash('danger', 'No puedes desactivar tu propia cuenta.');
            } elseif ($u['rol'] === 'administrador' && $nuevo !== 'activo' && $repo->otrosAdminsActivos($id) === 0) {
                flash('danger', 'Debe quedar al menos un administrador activo.');
            } else {
                $repo->cambiarEstado($id, $nuevo, $u);
                flash('success', "$nombre ahora está " . mb_strtolower(UsuarioRepo::ESTADOS[$nuevo][0]) . '.');
            }
            break;
        case 'password':
            $pwd = $repo->restablecerPassword($id, $u);
            flash('warning', "Contraseña temporal de $nombre: $pwd — cópiala ahora y entrégasela; no se volverá a mostrar.");
            break;
        default:
            flash('danger', 'Acción no válida.');
    }
    redirect($volver);
}

// ---------------------------------------------------------------- listado
$f = [
    'q'      => mb_substr(input('q'), 0, 100),
    'rol'    => isset(ROLES_LABEL[input('rol')]) ? input('rol') : '',
    'estado' => isset(UsuarioRepo::ESTADOS[input('estado')]) ? input('estado') : '',
];
$usuarios = $repo->listar($f);
$res      = $repo->resumen();
$filtrando = $f['q'] !== '' || $f['rol'] !== '' || $f['estado'] !== '';

$pageTitle  = 'Usuarios';
$activeMenu = 'usuarios';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head('Usuarios', 'Cuentas, roles y acceso a proyectos. Los usuarios nunca se borran: se desactivan.',
    '<a class="btn btn-primary btn-sm" href="' . e(url('modules/usuarios/form.php')) . '"><i class="bi bi-person-plus"></i> Nuevo usuario</a>');
?>
<div class="row g-3 mb-3 stagger">
    <div class="col-6 col-xl-2"><?= ui_kpi(['label' => 'Usuarios', 'value' => $res['total'], 'icon' => 'bi-people', 'tone' => 'brand', 'hint' => $res['activos'] . ' activos']) ?></div>
    <?php foreach (ROLES_LABEL as $rol => $lbl): [$ic, $tn] = ROLES_UI[$rol]; $x = $res['por_rol'][$rol] ?? ['n' => 0, 'activos' => 0]; ?>
        <div class="col-6 col-xl">
            <?= ui_kpi(['label' => $lbl, 'value' => (int)$x['n'], 'icon' => $ic, 'tone' => $tn, 'hint' => (int)$x['activos'] . ' activos',
                'href' => url('modules/usuarios/index.php?rol=' . $rol)]) ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="u-q">Buscar</label>
                <input class="form-control" type="search" id="u-q" name="q" value="<?= e($f['q']) ?>" placeholder="Nombre o correo">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="u-rol">Rol</label>
                <select class="form-select" id="u-rol" name="rol">
                    <option value="">Todos</option>
                    <?php foreach (ROLES_LABEL as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['rol'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="u-estado">Estado</label>
                <select class="form-select" id="u-estado" name="estado">
                    <option value="">Todos</option>
                    <?php foreach (UsuarioRepo::ESTADOS as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2 justify-content-end">
                <?php if ($filtrando): ?><a class="btn btn-ghost" href="<?= e(url('modules/usuarios/index.php')) ?>" title="Limpiar"><i class="bi bi-x-lg"></i></a><?php endif; ?>
                <button class="btn btn-soft" type="submit"><i class="bi bi-funnel"></i> Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-people"></i> Usuarios <span class="card-sub"><?= count($usuarios) ?></span></div>
    <?php if ($usuarios): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th class="d-none d-lg-table-cell">Proyectos</th><th class="d-none d-md-table-cell">Último acceso</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($usuarios as $u):
                    [$ic, $tn] = ROLES_UI[$u['rol']] ?? ['bi-person', 'neutral'];
                    $esYo = (int)$u['id'] === user_id(); ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <?= ui_avatar($u['nombres'] . ' ' . $u['apellidos']) ?>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate"><?= e($u['nombres'] . ' ' . $u['apellidos']) ?><?= $esYo ? ' <span class="fs-xs text-subtle">(tú)</span>' : '' ?></div>
                                    <div class="fs-xs text-muted text-truncate"><?= e($u['correo']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= ui_chip(ROLES_LABEL[$u['rol']] ?? $u['rol'], $tn, $ic) ?></td>
                        <td><?= ui_badge(UsuarioRepo::ESTADOS, $u['estado']) ?></td>
                        <td class="d-none d-lg-table-cell fs-sm"><?= $u['proyectos'] ? e($u['proyectos']) : '<span class="text-subtle">Ninguno</span>' ?></td>
                        <td class="d-none d-md-table-cell fs-sm text-nowrap"><?= $u['ultimo_acceso'] ? e(tiempo_relativo($u['ultimo_acceso'])) : '<span class="text-subtle">Nunca</span>' ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-ghost btn-icon btn-sm" href="<?= e(url('modules/usuarios/form.php?id=' . (int)$u['id'])) ?>" title="Editar, rol y proyectos" aria-label="Editar <?= e($u['correo']) ?>"><i class="bi bi-pencil"></i></a>
                            <form method="post" class="d-inline" data-confirm="¿Generar una contraseña temporal para <?= e($u['nombres']) ?>? La actual dejará de funcionar.">
                                <?= csrf_field() ?><input type="hidden" name="accion" value="password"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <button class="btn btn-ghost btn-icon btn-sm" title="Restablecer contraseña" aria-label="Restablecer contraseña de <?= e($u['correo']) ?>"><i class="bi bi-key"></i></button>
                            </form>
                            <?php if (!$esYo): ?>
                                <form method="post" class="d-inline" data-confirm="<?= $u['estado'] === 'activo' ? '¿Desactivar a ' . e($u['nombres']) . '? No podrá iniciar sesión (no se borra nada).' : '¿Activar a ' . e($u['nombres']) . '?' ?>">
                                    <?= csrf_field() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                    <input type="hidden" name="estado" value="<?= $u['estado'] === 'activo' ? 'inactivo' : 'activo' ?>">
                                    <button class="btn btn-ghost btn-icon btn-sm" title="<?= $u['estado'] === 'activo' ? 'Desactivar' : 'Activar' ?>" aria-label="<?= $u['estado'] === 'activo' ? 'Desactivar' : 'Activar' ?> <?= e($u['correo']) ?>">
                                        <i class="bi <?= $u['estado'] === 'activo' ? 'bi-person-dash text-danger' : 'bi-person-check text-success' ?>"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= ui_empty('bi-search', 'Sin resultados', 'Ningún usuario coincide con los filtros.', '<a class="btn btn-soft btn-sm" href="' . e(url('modules/usuarios/index.php')) . '">Limpiar filtros</a>') ?>
    <?php endif; ?>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
