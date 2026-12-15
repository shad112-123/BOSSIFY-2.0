<?php
/**
 * BOSS Copilot · página completa: conversaciones a la izquierda, chat a la derecha.
 * Parámetros opcionales: ?c=ID (abrir conversación), ?req=REQ-004 (contexto), ?q=texto (preguntar al abrir).
 */
require __DIR__ . '/../../core/bootstrap.php';
require_once __DIR__ . '/_widget.php';
require_permiso('copilot.usar');

$svc = new CopilotService(proyecto_id(), (int)user_id());

// Contexto opcional (?req=REQ-004): solo si el requerimiento es del proyecto activo
$ctx = null;
if (($cod = CopilotTools::normalizarCodigo(input('req'))) !== null && input('req') !== '') {
    $ctx = db_one('SELECT codigo, titulo FROM requerimientos WHERE proyecto_id = ? AND codigo = ?', [proyecto_id(), $cod]);
}

$pageTitle  = 'BOSS Copilot';
$activeMenu = 'copilot';
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    'BOSS Copilot',
    'Pregunta en lenguaje natural. Responde solo con datos reales del proyecto ' . (proyecto_actual()['codigo'] ?? '') . '.',
    $svc->enLinea()
        ? ui_chip('Groq · ' . GROQ_MODEL, 'success', 'bi-lightning-charge')
        : ui_chip('Modo sin conexión', 'warning', 'bi-wifi-off')
);
?>
<div class="cp-page" id="copilotPage"<?php if ($ctx): ?> data-ctx-codigo="<?= e($ctx['codigo']) ?>" data-ctx-titulo="<?= e($ctx['titulo']) ?>"<?php endif; ?>>
    <section class="card cp-side" aria-label="Conversaciones">
        <div class="card-header">
            <i class="bi bi-chat-left-text"></i> Conversaciones
            <button type="button" class="btn btn-primary btn-sm ms-auto" data-cp-new><i class="bi bi-plus-lg"></i> Nueva</button>
        </div>
        <div class="cp-convs">
            <div class="text-center text-subtle fs-sm p-4">Cargando…</div>
        </div>
    </section>

    <section class="card cp-main cp-chat" aria-label="Chat con BOSS Copilot">
        <div class="card-header">
            <span class="cp-bot-avatar"><i class="bi bi-stars"></i></span>
            <span class="text-truncate" data-cp-title>Nueva conversación</span>
        </div>
        <div class="cp-messages" role="log" aria-live="polite"></div>
        <?= copilot_composer() ?>
    </section>
</div>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
