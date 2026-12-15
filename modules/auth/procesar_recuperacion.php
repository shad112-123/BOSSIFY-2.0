<?php
declare(strict_types=1);

/**
 * Paso 1 de la recuperación: genera un código de 6 dígitos (guardado con password_hash
 * en recuperaciones_password, vence en 10 min) y lo envía por Gmail (config/mail.php).
 */
require __DIR__ . '/../../core/bootstrap.php';
require_once ROOT_PATH . '/config/mail.php';

function volverRecuperacion(string $mensaje, bool $error = false): never
{
    if ($error) {
        $_SESSION['recuperacion_error'] = $mensaje;
    } else {
        $_SESSION['recuperacion_mensaje'] = $mensaje;
    }
    redirect('modules/auth/recuperar_password.php');
}

if (!is_post()) {
    redirect('modules/auth/recuperar_password.php');
}

if (!csrf_valid()) {
    volverRecuperacion('La solicitud ha caducado. Inténtalo nuevamente.', true);
}

$correo = trim(mb_strtolower((string)($_POST['correo'] ?? ''), 'UTF-8'));

if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
    volverRecuperacion('Ingresa un correo electrónico válido.', true);
}

$usuarioId = null;

try {
    $usuario = db_one(
        "SELECT id, correo FROM usuarios WHERE correo = ? AND estado = 'activo' LIMIT 1",
        [$correo]
    );

    /*
     * No revelamos si el correo está registrado.
     */
    if (!$usuario) {
        volverRecuperacion('Si el correo está registrado, recibirás un código de recuperación.');
    }

    $usuarioId = (int)$usuario['id'];

    /*
     * Evita reenvíos seguidos: un código por minuto.
     */
    $reciente = db_value(
        'SELECT COUNT(*) FROM recuperaciones_password
          WHERE usuario_id = ? AND creado_en > NOW() - INTERVAL 60 SECOND',
        [$usuarioId]
    );
    if ((int)$reciente > 0 && !empty($_SESSION['recuperacion_usuario_id'])) {
        redirect('modules/auth/verificar_codigo.php');
    }
    if ((int)$reciente > 0) {
        volverRecuperacion('Ya enviamos un código hace menos de un minuto. Espera un momento e inténtalo de nuevo.', true);
    }

    /*
     * Invalidar códigos anteriores del mismo usuario y generar uno nuevo.
     */
    db_exec('DELETE FROM recuperaciones_password WHERE usuario_id = ?', [$usuarioId]);

    $codigo = (string)random_int(100000, 999999);
    db_exec(
        'INSERT INTO recuperaciones_password (usuario_id, codigo_hash, expira_en, intentos, usado)
         VALUES (?, ?, ?, 0, 0)',
        [$usuarioId, password_hash($codigo, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 600)]
    );
} catch (PDOException $e) {
    error_log('BOSSIFY recuperación (BD): ' . $e->getMessage());
    $falta = str_contains($e->getMessage(), 'recuperaciones_password');
    volverRecuperacion($falta
        ? 'Falta la tabla de recuperación. Importa database/migraciones/001_recuperaciones_password.sql (ver README).'
        : 'No se pudo procesar la solicitud. Inténtalo nuevamente.', true);
}

unset($_SESSION['recuperacion_codigo_demo']);

/*
 * Modo demo (APP_DEBUG): los usuarios del seed usan dominios .demo que no existen.
 * En lugar de enviar el correo, el código se muestra en la pantalla de verificación.
 */
if (APP_DEBUG && str_ends_with($correo, '.demo')) {
    $_SESSION['recuperacion_codigo_demo'] = $codigo;
} else {
    try {
        /*
         * Enviar correo mediante Gmail.
         */
        $mail = crearMailer();
        $mail->Timeout = 15;

        $mail->addAddress($usuario['correo']);
        $mail->isHTML(true);

        $mail->Subject = 'Código de recuperación de contraseña - BOSSIFY';

        $mail->Body = '
        <div style="font-family:Arial,sans-serif;background:#f3f6fc;padding:35px;">
            <div style="max-width:550px;margin:auto;background:white;padding:35px;border-radius:14px;">

                <h2 style="color:#142b59;text-align:center;">BOSSIFY</h2>

                <h3 style="color:#243b65;">Recuperación de contraseña</h3>

                <p style="color:#555;">
                    Hemos recibido una solicitud para recuperar el acceso
                    a tu cuenta de BOSSIFY.
                </p>

                <p style="color:#555;">Tu código de verificación es:</p>

                <div style="background:#edf2fb;padding:20px;text-align:center;
                            border-radius:10px;font-size:32px;font-weight:bold;
                            letter-spacing:9px;color:#142b59;">
                    ' . htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8') . '
                </div>

                <p style="color:#555;">
                    Este código tiene una vigencia de <strong>10 minutos</strong>.
                </p>

                <p style="color:#888;font-size:13px;">
                    Si no solicitaste este cambio, puedes ignorar este mensaje.
                    No compartas este código con nadie.
                </p>

            </div>
        </div>';

        $mail->AltBody = "Tu código de recuperación de BOSSIFY es: {$codigo}. Tiene una vigencia de 10 minutos.";

        $mail->send();
    } catch (Throwable $e) {
        // El correo no salió: se descarta el código y se avisa sin romper la página
        error_log('BOSSIFY recuperación (correo): ' . $e->getMessage());
        db_exec('DELETE FROM recuperaciones_password WHERE usuario_id = ?', [$usuarioId]);

        volverRecuperacion(
            'No se pudo enviar el código a tu correo. Verifica la configuración del correo (config/mail.php) o tu conexión a internet e inténtalo nuevamente.'
            . (APP_DEBUG ? ' Detalle: ' . $e->getMessage() : ''),
            true
        );
    }
}

$_SESSION['recuperacion_usuario_id'] = $usuarioId;
$_SESSION['recuperacion_verificada'] = false;

redirect('modules/auth/verificar_codigo.php');
