<?php
/**
 * Piezas de interfaz del BOSS Copilot que se reutilizan:
 *  - copilot_ui_json(): catálogos (estados, prioridades) y sugerencias para assets/js/copilot.js
 *  - copilot_composer(): caja de texto + contexto + estado (la usan el panel y la página completa)
 *  - copilot_panel(): botón flotante + panel lateral (offcanvas) en todas las páginas
 *
 * Para abrir el panel desde cualquier página:
 *   <button data-copilot-open data-copilot-ctx="REQ-004" data-copilot-title="Título">Analizar con Copilot</button>
 *   o en JS: BossCopilot.open({ codigo: 'REQ-004', titulo: '...', pregunta: '¿Qué riesgos tiene?' })
 */
require_once __DIR__ . '/CopilotService.php';

const COPILOT_SUGERENCIAS = [
    '¿Qué requerimientos están pendientes?',
    'Pendientes después del último despliegue',
    'Resumen de avances de esta semana',
    '¿Qué requerimientos tienen riesgo?',
    'Informe ejecutivo del proyecto',
    'Compara los dos últimos despliegues',
];

function copilot_ui_json(): string
{
    $data = [
        'estados'     => ESTADOS_REQ,
        'prioridades' => PRIORIDADES,
        // Solo se sugiere lo que el rol puede consultar (el informe ejecutivo es de administrador y gerencia)
        'sugerencias' => array_values(array_map(
            fn($q) => $q === 'Informe ejecutivo del proyecto' && !can('copilot.informe') ? 'Requerimientos vencidos' : $q,
            COPILOT_SUGERENCIAS
        )),
        'proyecto'    => proyecto_actual()['codigo'] ?? '',
        'max'         => CopilotService::MAX_CARACTERES,
    ];
    return '<script type="application/json" id="copilotUi">'
        . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
        . '</script>';
}

function copilot_composer(): string
{
    return '<div class="cp-context" hidden><span data-cp-ctx></span>'
        . '<button type="button" class="btn-close" aria-label="Quitar contexto"></button></div>'
        . '<form class="cp-composer" autocomplete="off">'
        . '<textarea class="form-control" rows="1" placeholder="Pregunta sobre requerimientos, avances, riesgos…" aria-label="Pregunta para BOSS Copilot"></textarea>'
        . '<button class="btn btn-primary" type="submit" aria-label="Enviar"><i class="bi bi-send-fill"></i></button>'
        . '</form>'
        . '<div class="cp-foot"><span class="cp-status" data-cp-status></span><span><span data-cp-count>0/' . CopilotService::MAX_CARACTERES . '</span> · Enter envía, Shift+Enter nueva línea</span></div>';
}

/** Botón flotante + panel lateral. No se muestra en la propia página del Copilot. */
function copilot_panel(string $activeMenu): string
{
    if (!can('copilot.usar') || $activeMenu === 'copilot') {
        return '';
    }
    $codigo = e(proyecto_actual()['codigo'] ?? '');
    return '<button type="button" class="copilot-fab" data-bs-toggle="offcanvas" data-bs-target="#copilotOffcanvas" aria-controls="copilotOffcanvas">'
        . '<span class="pulse"></span><i class="bi bi-stars"></i><span class="fab-label">BOSS Copilot</span></button>'
        . '<aside class="offcanvas offcanvas-end copilot-offcanvas" tabindex="-1" id="copilotOffcanvas" aria-labelledby="copilotOffcanvasLabel">'
        . '<div class="cp-panel-head"><span class="logo-mark"><i class="bi bi-stars"></i></span>'
        . '<div class="flex-grow-1 min-w-0"><strong id="copilotOffcanvasLabel">BOSS Copilot</strong><small>Asistente del proyecto ' . $codigo . '</small></div>'
        . '<button type="button" class="btn btn-ghost btn-icon btn-sm" data-cp-new title="Nueva conversación" aria-label="Nueva conversación"><i class="bi bi-plus-lg"></i></button>'
        . '<a class="btn btn-ghost btn-icon btn-sm" data-cp-full href="' . e(url('modules/copilot/index.php')) . '" title="Abrir en página completa" aria-label="Abrir en página completa"><i class="bi bi-arrows-angle-expand"></i></a>'
        . '<button type="button" class="btn btn-ghost btn-icon btn-sm" data-bs-dismiss="offcanvas" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>'
        . '<div class="offcanvas-body"><div class="cp-chat"><div class="cp-messages" role="log" aria-live="polite"></div>'
        . copilot_composer() . '</div></div></aside>';
}
