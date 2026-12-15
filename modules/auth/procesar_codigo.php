<?php
declare(strict_types=1);

/**
 * Paso 2 de la recuperación: valida el código de 6 dígitos que recibe verificar_codigo.php.
 * (verificar_codigo.php ya enviaba aquí, pero este archivo faltaba.)
 *
 * - Compara con password_verify contra codigo_hash.
 * - Máximo 5 intentos; el código vence a los 10 minutos.
 * - Si es correcto marca usado = 1 y habilita nueva_password.php.
 */
require __DIR__ . '/../../core/bootstrap.php';

const MAX_INTENTOS_CODIGO = 5;

function volverCodigo(string $mensaje): never
{
    $_SESSION['codigo_error'] = $mensaje;
    redirect('modules/auth/verificar_codigo.php');
}

function reiniciarRecuperacion(string $mensaje): never
{
    unset($_SESSION['recuperacion_usuario_id'], $_SESSION['recuperacion_verificada'], $_SESSION['recuperacion_codigo_demo']);
    $_SESSION['recuperacion_error'] = $mensaje;
    redirect('modules/auth/recuperar_password.php');
}

if (!is_post()) {
    redirect('modules/auth/verificar_codigo.php');
}

if (empty($_SESSION['recuperacion_usuario_id'])) {
    redirect('modules/auth/recuperar_password.php');
}

if (!csrf_valid()) {
    volverCodigo('La solicitud ha caducado. Inténtalo nuevamente.');
}

$codigo = preg_replace('/\D/', '', (string)($_POST['codigo'] ?? ''));
if (strlen($codigo) !== 6) {
    volverCodigo('Ingresa el código de 6 dígitos que recibiste.');
}

$usuarioId = (int)$_SESSION['recuperacion_usuario_id'];

try {
    $registro = db_one(
        'SELECT id, codigo_hash, expira_en, intentos, usado
           FROM recuperaciones_password
          WHERE usuario_id = ?
          ORDER BY id DESC LIMIT 1',
        [$usuarioId]
    );

    if (!$registro) {
        reiniciarRecuperacion('El código ya no es válido. Solicita uno nuevo.');
    }
    if (strtotime($registro['expira_en']) <= time()) {
        db_exec('DELETE FROM recuperaciones_password WHERE usuario_id = ?', [$usuarioId]);
        reiniciarRecuperacion('El código venció. Solicita uno nuevo.');
    }
    if ((int)$registro['intentos'] >= MAX_INTENTOS_CODIGO) {
        db_exec('DELETE FROM recuperaciones_password WHERE usuario_id = ?', [$usuarioId]);
        reiniciarRecuperacion('Superaste el número de intentos. Solicita un código nuevo.');
    }

    if (!password_verify($codigo, $registro['codigo_hash'])) {
        db_exec('UPDATE recuperaciones_password SET intentos = intentos + 1 WHERE id = ?', [$registro['id']]);
        $quedan = MAX_INTENTOS_CODIGO - ((int)$registro['intentos'] + 1);
        if ($quedan <= 0) {
            db_exec('DELETE FROM recuperaciones_password WHERE usuario_id = ?', [$usuarioId]);
            reiniciarRecuperacion('Superaste el número de intentos. Solicita un código nuevo.');
        }
        volverCodigo('El código es incorrecto. Te ' . ($quedan === 1 ? 'queda 1 intento.' : "quedan $quedan intentos."));
    }

    // Código correcto: queda marcado para el último paso
    db_exec('UPDATE recuperaciones_password SET usado = 1 WHERE id = ?', [$registro['id']]);

    session_regenerate_id(true);
    $_SESSION['recuperacion_verificada'] = true;
    unset($_SESSION['recuperacion_codigo_demo'], $_SESSION['codigo_error']);

    redirect('modules/auth/nueva_password.php');
} catch (PDOException $e) {
    error_log('BOSSIFY verificar código: ' . $e->getMessage());
    volverCodigo('No se pudo verificar el código. Inténtalo nuevamente.');
}
