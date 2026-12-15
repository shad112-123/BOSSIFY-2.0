<?php
declare(strict_types=1);

require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/_layout.php';

if (user()) {
    redirect('modules/dashboard/index.php');
}

$mensaje = $_SESSION['recuperacion_mensaje'] ?? '';
unset($_SESSION['recuperacion_mensaje']);

$error = $_SESSION['recuperacion_error'] ?? '';
unset($_SESSION['recuperacion_error']);

auth_head('Recuperar contraseña', ['assets/css/login.css', 'assets/css/recuperar-password.css']);
?>
<body>

<div class="recovery-page">

    <div class="recovery-card">
        <?= auth_theme_button() ?>

        <a href="login.php" class="back-link">
            <i class="fa-solid fa-arrow-left"></i>
            Volver al inicio de sesión
        </a>

        <div class="recovery-logo">
            <i class="fa-solid fa-diagram-project"></i>
        </div>

        <div class="recovery-heading">
            <span class="recovery-tag">RECUPERACIÓN DE CUENTA</span>

            <h1>¿Olvidaste tu contraseña?</h1>

            <p>
                No te preocupes. Ingresa el correo electrónico asociado
                a tu cuenta y te enviaremos un código de verificación.
            </p>
        </div>

        <?php if ($mensaje !== ''): ?>
            <div class="recovery-alert success">
                <i class="fa-solid fa-circle-check"></i>
                <?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="recovery-alert error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="procesar_recuperacion.php" method="POST" id="recoveryForm">

            <?= csrf_field() ?>

            <label for="correo">Correo electrónico</label>

            <div class="recovery-input">
                <i class="fa-regular fa-envelope"></i>

                <input
                    type="email"
                    name="correo"
                    id="correo"
                    placeholder="nombre@gmail.com"
                    maxlength="150"
                    autocomplete="email"
                    required
                >
            </div>

            <button type="submit" id="recoveryButton">
                <span>Enviar código de verificación</span>
                <i class="fa-solid fa-paper-plane"></i>
            </button>

        </form>

        <div class="recovery-footer">
            <i class="fa-solid fa-shield-halved"></i>
            Tu cuenta está protegida por BOSSIFY.
        </div>

    </div>

</div>

<?php auth_scripts(['assets/js/recuperar-password.js']); ?>

</body>
</html>