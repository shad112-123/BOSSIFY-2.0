<?php
/** Marca como leídas las notificaciones del usuario en el proyecto activo (POST JSON). */
require __DIR__ . '/../../core/bootstrap.php';
require_login();

if (!is_post()) json_response(['error' => 'Método no permitido.'], 405);
csrf_check();

$n = db_exec(
    'UPDATE notificaciones SET leida = 1, fecha_lectura = NOW()
      WHERE usuario_id = ? AND proyecto_id = ? AND leida = 0',
    [user_id(), proyecto_id()]
);
json_response(['ok' => true, 'marcadas' => $n]);
