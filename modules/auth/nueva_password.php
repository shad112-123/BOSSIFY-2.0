<?php
declare(strict_types=1);

require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/_layout.php';

if (user()) {
    redirect('modules/dashboard/index.php');
}

if (
    empty($_SESSION['recuperacion_usuario_id']) ||
    empty($_SESSION['recuperacion_verificada'])
) {
    redirect('modules/auth/recuperar_password.php');
}

$error = $_SESSION['nueva_password_error'] ?? '';
unset($_SESSION['nueva_password_error']);

auth_head('Nueva contraseña', ['assets/css/login.css', 'assets/css/recuperar-password.css']);
?>
<body>

<div class="recovery-page">
    <div class="recovery-card">
        <?= auth_theme_button() ?>

        <div class="recovery-logo">
            <i class="fa-solid fa-lock"></i>
        </div>

        <div class="recovery-heading">
            <span class="recovery-tag">ÚLTIMO PASO</span>
            <h1>Crea una nueva contraseña</h1>
            <p>
                Tu identidad ha sido verificada. Ahora puedes establecer
                una contraseña nueva para tu cuenta.
            </p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="recovery-alert error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="procesar_nueva_password.php" method="POST" id="newPasswordForm">

            <?= csrf_field() ?>

            <label for="password">Nueva contraseña</label>

            <div class="recovery-input">
                <i class="fa-solid fa-key"></i>
                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Mínimo 8 caracteres"
                    minlength="8"
                    maxlength="255"
                    autocomplete="new-password"
                    required
                >
                <button type="button" class="password-toggle" data-target="password">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>

            <label for="confirmar_password">Confirmar contraseña</label>

            <div class="recovery-input">
                <i class="fa-solid fa-lock"></i>
                <input
                    type="password"
                    name="confirmar_password"
                    id="confirmar_password"
                    placeholder="Repite tu nueva contraseña"
                    minlength="8"
                    maxlength="255"
                    autocomplete="new-password"
                    required
                >
                <button type="button" class="password-toggle" data-target="confirmar_password">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>

            <small class="password-hint">
                Utiliza al menos 8 caracteres.
            </small>

            <button type="submit" id="newPasswordButton">
                <span>Guardar nueva contraseña</span>
                <i class="fa-solid fa-check"></i>
            </button>

        </form>

        <div class="recovery-footer">
            <i class="fa-solid fa-shield-halved"></i>
            Tu contraseña se almacenará de forma segura.
        </div>

    </div>
</div>

<?php auth_scripts(['assets/js/recuperar-password.js']); ?>
</body>
</html>