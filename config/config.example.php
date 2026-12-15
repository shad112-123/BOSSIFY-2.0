<?php
/**
 * BOSSIFY - Configuración de ejemplo.
 *
 * 1. Copia este archivo como config/config.php
 * 2. Ajusta los valores a tu entorno.
 * config/config.php NO se sube a Git (está en .gitignore).
 */

// --- Base de datos (XAMPP por defecto) ---
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'bossify_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// --- Aplicación ---
define('APP_NAME', 'BOSSIFY');
define('BASE_URL', '/BOSSIFY');          // ruta pública sin "/" final
define('APP_TIMEZONE', 'America/Lima');
define('APP_DEBUG', true);               // false en la demo final

// --- Subida de archivos (RF01) ---
define('UPLOAD_MAX_MB', 50);             // revisa también upload_max_filesize y post_max_size en php.ini

// --- BOSS Copilot ---
// La configuración del Copilot (Groq) está en config/ai_config.php:
// GROQ_API_KEY, GROQ_MODEL, GROQ_ENDPOINT, GROQ_TIMEOUT.
// El correo para recuperar contraseñas está en config/mail.php (PHPMailer + Gmail).
