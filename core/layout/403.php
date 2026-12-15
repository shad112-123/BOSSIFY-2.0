<?php
/**
 * Página 403 con el diseño del sistema. La muestra denegar() de core/auth.php.
 * Variables: $pageTitle, $activeMenu, $mensaje403.
 */
$rolActual = user_rol();
$inicio = url(can('dashboard.ver') ? 'modules/dashboard/index.php' : 'modules/requerimientos/index.php');
require ROOT_PATH . '/core/layout/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-7 col-xl-6">
        <div class="card card-glow mt-lg-4">
            <div class="empty-state">
                <div class="empty-icon" style="color:var(--c-danger)"><i class="bi bi-shield-lock"></i></div>
                <p class="fs-xs text-uppercase fw-semibold mb-2" style="letter-spacing:.08em;color:var(--c-danger)">Error 403 · Acceso denegado</p>
                <h3 class="h5"><?= e($mensaje403 ?? 'No tienes permiso.') ?></h3>
                <p>
                    Tu rol actual es <strong><?= e(ROLES_LABEL[$rolActual] ?? (string)$rolActual) ?></strong>.
                    Si necesitas este acceso, pídeselo al administrador del sistema.
                </p>
                <div class="d-flex flex-wrap gap-2 justify-content-center">
                    <a class="btn btn-soft btn-sm" href="javascript:history.back()"><i class="bi bi-arrow-left"></i> Volver</a>
                    <a class="btn btn-primary btn-sm" href="<?= e($inicio) ?>"><i class="bi bi-house"></i> Ir al inicio</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
