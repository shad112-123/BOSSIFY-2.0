<?php
declare(strict_types=1);

/**
 * Cierra la sesión. El menú de usuario envía un POST con token CSRF.
 * Un GET (enlace directo) también cierra la sesión, como en la versión original.
 */
require __DIR__ . '/../../core/bootstrap.php';

if (!is_post() || csrf_valid()) {
    logout();
}

redirect('modules/auth/login.php');
