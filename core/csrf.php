<?php
/**
 * Protección CSRF. En cada <form method="post"> poner: <?= csrf_field() ?>
 * y al inicio del script que procesa el POST: csrf_check();
 * Para fetch() JSON, enviar el header X-CSRF-Token con csrf_token().
 */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** true si el token enviado (campo _csrf o header X-CSRF-Token) es válido. No corta la ejecución. */
function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/** Corta la ejecución con 403 si el token no es válido. */
function csrf_check(): void
{
    if (!csrf_valid()) {
        $msg = 'Token de seguridad inválido o expirado. Recarga la página e inténtalo de nuevo.';
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            json_response(['error' => $msg], 403);
        }
        http_response_code(403);
        exit($msg);
    }
}
