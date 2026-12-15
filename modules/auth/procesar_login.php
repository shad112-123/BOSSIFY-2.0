<?php
declare(strict_types=1);

/**
 * Procesa el formulario de login (diseño de Danna).
 * La validación y la sesión están en login() de core/auth.php:
 * usuarios + roles, password_verify, $_SESSION['user'], ultimo_acceso e historial.
 */
require __DIR__ . '/../../core/bootstrap.php';

function volver_con_error(string $mensaje, string $correo = ''): never
{
    $_SESSION['login_error'] = $mensaje;
    $_SESSION['login_correo'] = $correo;
    redirect('modules/auth/login.php');
}

if (!is_post()) {
    redirect('modules/auth/login.php');
}

if (!csrf_valid()) {
    volver_con_error('La sesión del formulario expiró. Intenta nuevamente.');
}

$correo   = trim(mb_strtolower((string)($_POST['correo'] ?? ''), 'UTF-8'));
$password = (string)($_POST['password'] ?? '');

// Freno básico contra fuerza bruta: espera creciente tras 3 intentos fallidos
$fallos = (int)($_SESSION['_login_fallos'] ?? 0);
if ($fallos >= 3) {
    sleep(min($fallos - 2, 5));
}

try {
    $error = login($correo, $password);
} catch (PDOException $e) {
    error_log('BOSSIFY login: ' . $e->getMessage());
    volver_con_error('No se pudo validar el acceso. Verifica la conexión con la base de datos.', $correo);
}

if ($error !== null) {
    $_SESSION['_login_fallos'] = $fallos + 1;
    volver_con_error($error, $correo);
}

unset($_SESSION['_login_fallos'], $_SESSION['login_error'], $_SESSION['login_correo']);
redirect('modules/dashboard/index.php');
