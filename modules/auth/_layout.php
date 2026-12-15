<?php
/**
 * Piezas comunes de las pantallas de acceso (diseño de Danna):
 * login, recuperar contraseña, verificar código y nueva contraseña.
 * Respetan el tema del sistema (oscuro/claro) con assets/css/auth-theme.css.
 */

/** <head> completo. $css: hojas propias de la pantalla (relativas a la raíz). */
function auth_head(string $titulo, array $css = ['assets/css/login.css']): void
{
    ?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142b59">
    <meta name="color-scheme" content="dark light">
    <title><?= e($titulo) ?> | BOSSIFY</title>
    <script>
        // Mismo tema que el resto del sistema (se guarda en el navegador)
        document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('bossify-theme') || 'dark');
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <?php foreach ($css as $href): ?>
    <link rel="stylesheet" href="<?= e(url($href)) ?>?v=2">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/auth-theme.css')) ?>?v=1">
</head>
    <?php
}

/** Botón para cambiar entre tema oscuro y claro. */
function auth_theme_button(): string
{
    return '<button type="button" class="auth-theme-toggle" data-auth-theme aria-label="Cambiar tema claro/oscuro" title="Cambiar tema">'
        . '<i class="fa-solid fa-moon"></i></button>';
}

/** Scripts al final del <body>. */
function auth_scripts(array $js = []): void
{
    echo '<script src="' . e(url('assets/js/auth-theme.js')) . '?v=1"></script>' . "\n";
    foreach ($js as $src) {
        echo '<script src="' . e(url($src)) . '?v=2"></script>' . "\n";
    }
}
