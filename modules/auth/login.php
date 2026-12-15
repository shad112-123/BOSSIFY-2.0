<?php
declare(strict_types=1);

/**
 * Login general de BOSSIFY (diseño de Danna).
 * Procesa: procesar_login.php · Recuperación: recuperar_password.php
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/_layout.php';

if (user()) {
    redirect('modules/dashboard/index.php');
}

$flash = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
$recuperacionExito = $_SESSION['recuperacion_exito'] ?? '';
unset($_SESSION['recuperacion_exito']);
$correoPrevio = $_SESSION['login_correo'] ?? '';
unset($_SESSION['login_correo']);

auth_head('Iniciar sesión');
?>

<body>
    <div class="login-page">
        <div class="ambient ambient-one"></div>
        <div class="ambient ambient-two"></div>

        <main class="login-layout">
            <section class="brand-panel">
                <div class="brand-top">
                    <div class="brand-logo"><i class="fa-solid fa-diagram-project"></i></div>
                    <span>BOSSIFY</span>
                </div>

                <div class="brand-content">
                    <div class="eyebrow"><span></span> PLATAFORMA DE INTELIGENCIA DE PROYECTOS</div>
                    <h1>Todo el control.<br><em>Una sola plataforma.</em></h1>
                    <p>Gestiona requerimientos, supervisa avances y toma decisiones con información conectada en tiempo real.</p>

                    <div class="feature-list">
                        <div class="feature-item">
                            <div class="feature-icon"><i class="fa-solid fa-route"></i></div>
                            <div><strong>Trazabilidad completa</strong><small>Conoce cada cambio y cada avance.</small></div>
                        </div>
                        <div class="feature-item">
                            <div class="feature-icon"><i class="fa-solid fa-shield-halved"></i></div>
                            <div><strong>Control y seguimiento</strong><small>Centraliza evidencias, riesgos y despliegues.</small></div>
                        </div>
                        <div class="feature-item">
                            <div class="feature-icon"><i class="fa-solid fa-brain"></i></div>
                            <div><strong>Inteligencia integrada</strong><small>Consulta tu proyecto con BOSSIFY Copilot.</small></div>
                        </div>
                    </div>
                </div>

                <div class="brand-footer">
                    <span>© <?= date('Y') ?> BOSSIFY</span>
                    <span>Gestión inteligente de proyectos tecnológicos</span>
                </div>
            </section>

            <section class="form-panel">
                <?= auth_theme_button() ?>
                <div class="form-container">
                    <div class="mobile-brand">
                        <div class="brand-logo"><i class="fa-solid fa-diagram-project"></i></div><b>BOSSIFY</b>
                    </div>

                    <div class="form-heading">
                        <div class="welcome-tag"><i class="fa-solid fa-lock"></i> ACCESO SEGURO</div>
                        <h2>Bienvenido de nuevo</h2>
                        <p>Ingresa tus credenciales para acceder a tu espacio de trabajo.</p>
                    </div>

                    <?php if ($recuperacionExito !== ''): ?>
                        <div class="server-alert success" role="status">
                            <i class="fa-solid fa-circle-check"></i>
                            <span><?= htmlspecialchars($recuperacionExito, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($flash !== ''): ?>
                        <div class="server-alert" role="alert">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            <span><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>

                    <form id="loginForm" action="procesar_login.php" method="POST" novalidate>
                        <?= csrf_field() ?>

                        <div class="field-group">
                            <label for="correo">Correo electrónico</label>
                            <div class="input-wrap" id="emailWrap">
                                <i class="fa-regular fa-envelope field-icon"></i>
                                <input type="email" id="correo" name="correo" placeholder="nombre@empresa.com"
                                    value="<?= e($correoPrevio) ?>" autocomplete="username" maxlength="150" required>
                                <i class="fa-solid fa-circle-check valid-icon"></i>
                            </div>
                            <small class="field-error" id="emailError"></small>
                        </div>

                        <div class="field-group">
                            <div class="label-row">
                                <label for="password">Contraseña</label>
                            </div>
                            <div class="input-wrap" id="passwordWrap">
                                <i class="fa-solid fa-key field-icon"></i>
                                <input type="password" id="password" name="password" placeholder="Ingresa tu contraseña"
                                    autocomplete="current-password" maxlength="255" required>
                                <button class="toggle-password" type="button" id="togglePassword" aria-label="Mostrar contraseña">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                            <small class="field-error" id="passwordError"></small>
                        </div>

                        <div class="form-options">
                            <label class="remember-option"><input type="checkbox" id="rememberVisual"> <span>Recordar correo</span></label>
                            <span class="secure-note"><i class="fa-solid fa-shield-halved"></i> Sesión protegida</span>
                        </div>

                        <button type="submit" id="submitButton" class="submit-button">
                            <span class="button-text">Iniciar sesión</span>
                            <i class="fa-solid fa-arrow-right button-arrow"></i>
                            <span class="button-loader"><i class="fa-solid fa-circle-notch fa-spin"></i></span>
                        </button>

                        <div id="clientAlert" class="client-alert" role="alert"></div>
                    </form>
                    <div class="form-bottom">
                        <a href="recuperar_password.php" class="forgot-password">
                            <i class="fa-solid fa-key"></i>
                            ¿Olvidaste tu contraseña?
                        </a>
                        <small>Recupera el acceso a tu cuenta mediante tu correo electrónico.</small>
                    </div>
                </div>
                <div class="form-copyright">BOSSIFY <span>•</span> Plataforma de trazabilidad inteligente</div>
            </section>
        </main>
    </div>
    <?php auth_scripts(['assets/js/login.js']); ?>
</body>

</html>