<?php
/**
 * API JSON del BOSS Copilot (la usan la página completa y el panel lateral).
 *
 *   GET  ?accion=estado                       → { en_linea, modelo }
 *   GET  ?accion=conversaciones               → { conversaciones: [...] }
 *   GET  ?accion=mensajes&id=N                → { conversacion, mensajes: [...] }
 *   POST { accion: "preguntar", mensaje, conversacion_id?, contexto? }   (header X-CSRF-Token)
 *   POST { accion: "cerrar", conversacion_id }                           (archiva, no borra)
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/CopilotService.php';

// Siempre JSON, también para sesión vencida o sin permiso
$_SERVER['HTTP_ACCEPT'] = 'application/json';
require_permiso('copilot.usar');

$svc  = new CopilotService(proyecto_id(), (int)user_id());
$repo = $svc->repo();

try {
    if (!is_post()) {
        switch (input('accion')) {
            case 'estado':
                json_response(['en_linea' => $svc->enLinea(), 'modelo' => $svc->enLinea() ? GROQ_MODEL : null]);
            case 'conversaciones':
                json_response(['conversaciones' => $repo->conversaciones()]);
            case 'mensajes':
                $conv = $repo->conversacion((int)input_int('id'));
                if (!$conv) json_response(['error' => 'La conversación no existe.'], 404);
                json_response(['conversacion' => ['id' => (int)$conv['id'], 'titulo' => $conv['titulo']], 'mensajes' => $repo->mensajes((int)$conv['id'])]);
            default:
                json_response(['error' => 'Acción no válida.'], 400);
        }
    }

    csrf_check();
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) json_response(['error' => 'Solicitud no válida.'], 400);

    switch ($body['accion'] ?? '') {
        case 'preguntar':
            $mensaje  = is_string($body['mensaje'] ?? null) ? $body['mensaje'] : '';
            $convId   = filter_var($body['conversacion_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
            $contexto = is_string($body['contexto'] ?? null) ? mb_substr($body['contexto'], 0, 20) : null;
            json_response($svc->preguntar($convId, $mensaje, $contexto ?: null));

        case 'cerrar':
            $ok = $repo->cerrar((int)($body['conversacion_id'] ?? 0));
            json_response($ok ? ['ok' => true] : ['error' => 'La conversación no existe.'], $ok ? 200 : 404);

        default:
            json_response(['error' => 'Acción no válida.'], 400);
    }
} catch (CopilotLimitException $e) {
    json_response(['error' => $e->getMessage()], 429);
} catch (InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('BOSSIFY copilot api: ' . $e->getMessage());
    json_response(['error' => 'El Copilot no pudo responder. Inténtalo de nuevo.' . (APP_DEBUG ? ' (' . $e->getMessage() . ')' : '')], 500);
}
