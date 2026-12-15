<?php
/**
 * Crear o editar un usuario (solo administrador): datos, rol, estado y proyectos asignados.
 * Al crear se puede escribir una contraseña o dejar que el sistema genere una temporal.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/UsuarioRepo.php';
require_permiso('usuarios.gestionar');

$repo      = new UsuarioRepo();
$id        = input_int('id');
$esEdicion = $id !== null;
$actual    = $esEdicion ? $repo->buscar($id) : null;
if ($esEdicion && !$actual) {
    flash('danger', 'El usuario no existe.');
    redirect('modules/usuarios/index.php');
}
$esYo      = $esEdicion && $id === user_id();
$listaProyectos = $repo->proyectos();

$d = $esEdicion
    ? ['nombres' => $actual['nombres'], 'apellidos' => $actual['apellidos'], 'correo' => $actual['correo'], 'rol' => $actual['rol'], 'estado' => $actual['estado']]
    : ['nombres' => '', 'apellidos' => '', 'correo' => '', 'rol' => 'tecnico', 'estado' => 'activo'];
$sel = $esEdicion ? $repo->proyectosDe($id) : [proyecto_id()];
$errores = [];

if (is_post()) {
    csrf_check();
    foreach (['nombres', 'apellidos', 'correo', 'rol', 'estado'] as $c) {
        $d[$c] = input($c);
    }
    $d['correo'] = mb_strtolower($d['correo']);
    $sel = array_map('intval', (array)($_POST['proyectos'] ?? []));
    $password = (string)($_POST['password'] ?? '');

    if ($d['nombres'] === '' || mb_strlen($d['nombres']) > 100) $errores['nombres'] = 'Escribe los nombres (máx. 100).';
    if ($d['apellidos'] === '' || mb_strlen($d['apellidos']) > 100) $errores['apellidos'] = 'Escribe los apellidos (máx. 100).';
    if (!filter_var($d['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['correo']) > 150) $errores['correo'] = 'Escribe un correo válido.';
    elseif ($repo->correoExiste($d['correo'], $id)) $errores['correo'] = 'Ya existe un usuario con ese correo.';
    if (!isset(ROLES_LABEL[$d['rol']])) $errores['rol'] = 'Elige un rol.';
    if (!isset(UsuarioRepo::ESTADOS[$d['estado']])) $errores['estado'] = 'Elige un estado.';
    if (!$esEdicion && $password !== '' && strlen($password) < 8) $errores['password'] = 'Mínimo 8 caracteres (o déjala vacía para generar una).';

    // Salvaguardas: no quitarse el acceso a uno mismo ni dejar el sistema sin administrador
    if ($esYo && ($d['rol'] !== 'administrador' || $d['estado'] !== 'activo')) {
        $errores['rol'] = 'No puedes quitarte el rol de administrador ni desactivar tu propia cuenta.';
    }
    if ($esEdicion && $actual['rol'] === 'administrador' && ($d['rol'] !== 'administrador' || $d['estado'] !== 'activo')
        && $repo->otrosAdminsActivos($id) === 0) {
        $errores['rol'] = 'Debe quedar al menos un administrador activo.';
    }

    if (!$errores) {
        if ($esEdicion) {
            $cambio = $repo->actualizar($id, $d, $sel, $actual);
            flash($cambio ? 'success' : 'info', $cambio ? 'Usuario actualizado.' : 'No hubo cambios para guardar.');
        } else {
            $temporal = $password === '';
            if ($temporal) {
                $password = bin2hex(random_bytes(4)) . 'B*' . random_int(10, 99);
            }
            $repo->crear($d, $password, $sel);
            flash($temporal ? 'warning' : 'success', 'Usuario creado.' . ($temporal ? " Contraseña temporal: $password — entrégala ahora; no se volverá a mostrar." : ''));
        }
        redirect('modules/usuarios/index.php');
    }
}

$inval = fn(string $c) => isset($errores[$c]) ? ' is-invalid' : '';
$err   = fn(string $c) => isset($errores[$c]) ? '<div class="invalid-feedback">' . e($errores[$c]) . '</div>' : '';

$pageTitle  = $esEdicion ? 'Editar usuario' : 'Nuevo usuario';
$activeMenu = 'usuarios';
require ROOT_PATH . '/core/layout/header.php';
echo ui_page_head($pageTitle, $esEdicion ? $actual['correo'] : 'Crea una cuenta y asígnale un rol y proyectos.',
    '<a class="btn btn-soft btn-sm" href="' . e(url('modules/usuarios/index.php')) . '"><i class="bi bi-arrow-left"></i> Volver</a>');
?>
<div class="row justify-content-center">
    <div class="col-xl-9">
        <div class="card">
            <div class="card-body">
                <form method="post" class="row g-3" novalidate autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="col-md-6">
                        <label class="form-label" for="nombres">Nombres</label>
                        <input class="form-control<?= $inval('nombres') ?>" id="nombres" name="nombres" maxlength="100" value="<?= e($d['nombres']) ?>" required>
                        <?= $err('nombres') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="apellidos">Apellidos</label>
                        <input class="form-control<?= $inval('apellidos') ?>" id="apellidos" name="apellidos" maxlength="100" value="<?= e($d['apellidos']) ?>" required>
                        <?= $err('apellidos') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="correo">Correo</label>
                        <input class="form-control<?= $inval('correo') ?>" type="email" id="correo" name="correo" maxlength="150" value="<?= e($d['correo']) ?>" required>
                        <?= $err('correo') ?>
                    </div>
                    <?php if (!$esEdicion): ?>
                        <div class="col-md-6">
                            <label class="form-label" for="password">Contraseña inicial</label>
                            <input class="form-control<?= $inval('password') ?>" type="text" id="password" name="password" minlength="8" placeholder="Vacía = generar una temporal" autocomplete="new-password">
                            <?= $err('password') ?: '<div class="form-text">Para cambiarla después usa "Restablecer contraseña" en el listado.</div>' ?>
                        </div>
                    <?php endif; ?>

                    <div class="col-12">
                        <label class="form-label d-block">Rol</label>
                        <div class="row g-2">
                            <?php foreach (ROLES_LABEL as $rol => $lbl): [$ic, $tn] = ROLES_UI[$rol]; ?>
                                <div class="col-sm-6 col-lg-3">
                                    <input class="btn-check" type="radio" name="rol" id="rol-<?= e($rol) ?>" value="<?= e($rol) ?>" <?= $d['rol'] === $rol ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>>
                                    <label class="btn btn-soft w-100 justify-content-start text-start" for="rol-<?= e($rol) ?>" style="--tone:var(--c-<?= $tn ?>)">
                                        <i class="bi <?= $ic ?>" style="color:var(--tone)"></i> <?= e($lbl) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($esYo): ?><input type="hidden" name="rol" value="administrador"><?php endif; ?>
                        <?php if (isset($errores['rol'])): ?><div class="text-danger fs-sm mt-1"><?= e($errores['rol']) ?></div><?php endif; ?>
                        <div class="form-text">
                            IBR: crea, prioriza, valida y cierra requerimientos · Técnico: avances, evidencias, riesgos, incidencias y despliegues ·
                            Gerencia: solo lectura, reportes y Excel · Administrador: todo y usuarios.
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="estado">Estado</label>
                        <select class="form-select<?= $inval('estado') ?>" id="estado" name="estado" <?= $esYo ? 'disabled' : '' ?>>
                            <?php foreach (UsuarioRepo::ESTADOS as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $d['estado'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                        <?php if ($esYo): ?><input type="hidden" name="estado" value="activo"><?php endif; ?>
                        <?= $err('estado') ?>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label d-block">Proyectos asignados</label>
                        <?php foreach ($listaProyectos as $pid => $pn): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="proyectos[]" id="p-<?= (int)$pid ?>" value="<?= (int)$pid ?>" <?= in_array($pid, $sel, true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="p-<?= (int)$pid ?>"><?= e($pn) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                        <a class="btn btn-ghost" href="<?= e(url('modules/usuarios/index.php')) ?>">Cancelar</a>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Crear usuario' ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
