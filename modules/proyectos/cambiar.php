<?php
/** Cambia el proyecto activo (selector de la barra superior). */
require __DIR__ . '/../../core/bootstrap.php';
require_login();

if (is_post()) {
    csrf_check();
    $id = input_int('proyecto_id');
    $permitidos = array_map('intval', array_column(proyectos_usuario(), 'id'));
    if ($id && in_array($id, $permitidos, true)) {
        $_SESSION['proyecto_id'] = $id;
    } else {
        flash('danger', 'No tienes acceso a ese proyecto.');
    }
}

$volver = $_SERVER['HTTP_REFERER'] ?? '';
// Solo volver a páginas de esta misma app
$path = parse_url($volver, PHP_URL_PATH) ?: '';
redirect(str_starts_with($path, BASE_URL . '/') ? $path : 'modules/dashboard/index.php');
