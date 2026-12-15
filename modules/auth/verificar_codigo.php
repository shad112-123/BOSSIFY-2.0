<?php
declare(strict_types=1);

require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/_layout.php';

if (user()) {
    redirect('modules/dashboard/index.php');
}

if (empty($_SESSION['recuperacion_usuario_id'])) {
    redirect('modules/auth/recuperar_password.php');
}

if (!empty($_SESSION['recuperacion_verificada'])) {
    redirect('modules/auth/nueva_password.php');
}

$error = $_SESSION['codigo_error'] ?? '';
unset($_SESSION['codigo_error']);

// Modo demo (APP_DEBUG): los correos @*.demo no existen, así que el código se muestra aquí
$codigoDemo = APP_DEBUG ? ($_SESSION['recuperacion_codigo_demo'] ?? '') : '';

auth_head('Verificar código', ['assets/css/login.css', 'assets/css/recuperar-password.css']);
?>
<body>

<div class="recovery-page">
    <div class="recovery-card">
        <?= auth_theme_button() ?>

        <div class="recovery-logo">
            <i class="fa-solid fa-envelope-open-text"></i>
        </div>

        <div class="recovery-heading">
            <span class="recovery-tag">VERIFICACIÓN DE SEGURIDAD</span>
            <h1>Revisa tu correo</h1>
            <p>
                Hemos enviado un código de seis dígitos a tu correo electrónico.
                Introdúcelo para continuar.
            </p>
        </div>

        <?php if ($codigoDemo !== ''): ?>
            <div class="recovery-alert demo">
                <i class="fa-solid fa-flask"></i>
                <span>Modo demo: este usuario no tiene un correo real, así que no se envió el mensaje. Tu código es <strong><?= e($codigoDemo) ?></strong>.</span>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="recovery-alert error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="procesar_codigo.php" method="POST" id="codeForm">

            <?= csrf_field() ?>

            <label for="codigo">Código de verificación</label>

            <div class="recovery-input">
                <i class="fa-solid fa-shield-halved"></i>
                <input
                    type="text"
                    id="codigo"
                    name="codigo"
                    placeholder="000000"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    autocomplete="one-time-code"
                    required
                >
            </div>

            <button type="submit" id="codeButton">
                <span>Verificar código</span>
                <i class="fa-solid fa-arrow-right"></i>
            </button>
        </form>

        <div class="recovery-footer">
            <i class="fa-regular fa-clock"></i>
            El código vence después de 10 minutos.
            <a href="recuperar_password.php" class="back-link" style="margin-left:6px">Solicitar otro código</a>
        </div>

    </div>
</div>

<?php auth_scripts(['assets/js/recuperar-password.js']); ?>
</body>
</html>