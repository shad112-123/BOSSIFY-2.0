<?php
/**
 * Punto de arranque común. Toda página PHP empieza con:
 *   require __DIR__ . '/../../core/bootstrap.php';
 */
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));

$configFile = ROOT_PATH . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Falta config/config.php. Copia config/config.example.php como config/config.php y ajústalo (ver README.md).');
}
require $configFile;

// BOSS Copilot (Groq): GROQ_API_KEY, GROQ_MODEL, GROQ_ENDPOINT, GROQ_TIMEOUT
require ROOT_PATH . '/config/ai_config.php';
// El correo (PHPMailer + Gmail) se carga solo donde se usa: require_once ROOT_PATH . '/config/mail.php';

date_default_timezone_set(APP_TIMEZONE);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

if (is_file(ROOT_PATH . '/vendor/autoload.php')) {
    require_once ROOT_PATH . '/vendor/autoload.php';
}

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('BOSSIFYSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

require ROOT_PATH . '/core/db.php';
require ROOT_PATH . '/core/helpers.php';
require ROOT_PATH . '/core/ui.php';
require ROOT_PATH . '/core/csrf.php';
require ROOT_PATH . '/core/auth.php';
require ROOT_PATH . '/core/historial.php';
require ROOT_PATH . '/core/upload.php';
