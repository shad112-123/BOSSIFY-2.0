<?php
/**
 * BOSSIFY · Componentes de interfaz reutilizables.
 * Catálogo visual con ejemplos: modules/ui/index.php
 *
 * Regla de oro: los colores de estados y prioridades salen SIEMPRE de estos
 * catálogos + los tokens --c-* de assets/css/app.css. No usar colores a mano.
 */

// ---------------------------------------------------------------------
// Catálogos: valor del ENUM => [etiqueta, ícono Bootstrap, token de color]
// El token se usa como var(--c-<token>) en CSS y JS.
// ---------------------------------------------------------------------

const ESTADOS_REQ = [
    'pendiente'   => ['Pendiente',   'bi-circle',             'estado-pendiente'],
    'en_progreso' => ['En progreso', 'bi-circle-half',        'estado-en_progreso'],
    'en_revision' => ['En revisión', 'bi-eye',                'estado-en_revision'],
    'bloqueado'   => ['Bloqueado',   'bi-slash-circle',       'estado-bloqueado'],
    'completado'  => ['Completado',  'bi-check-circle-fill',  'estado-completado'],
    'cerrado'     => ['Cerrado',     'bi-lock-fill',          'estado-cerrado'],
];

const PRIORIDADES = [
    'baja'    => ['Baja',    'bi-reception-1', 'prioridad-baja'],
    'media'   => ['Media',   'bi-reception-2', 'prioridad-media'],
    'alta'    => ['Alta',    'bi-reception-3', 'prioridad-alta'],
    'critica' => ['Crítica', 'bi-reception-4', 'prioridad-critica'],
];

/** Severidad de incidencias: mismos valores y colores que la prioridad. */
const SEVERIDADES = PRIORIDADES;

const NIVELES_RIESGO = [
    'bajo'    => ['Bajo',    'bi-shield',                'prioridad-baja'],
    'medio'   => ['Medio',   'bi-shield-exclamation',    'prioridad-media'],
    'alto'    => ['Alto',    'bi-exclamation-triangle',  'prioridad-alta'],
    'critico' => ['Crítico', 'bi-exclamation-octagon',   'prioridad-critica'],
];

const ESTADOS_RIESGO = [
    'identificado'   => ['Identificado',   'bi-flag',          'warning'],
    'en_tratamiento' => ['En tratamiento', 'bi-tools',         'blue'],
    'mitigado'       => ['Mitigado',       'bi-shield-check',  'success'],
    'cerrado'        => ['Cerrado',        'bi-lock-fill',     'violet'],
];

const ESTADOS_INCIDENCIA = [
    'abierta'    => ['Abierta',    'bi-bug',            'danger'],
    'en_proceso' => ['En proceso', 'bi-arrow-repeat',   'blue'],
    'resuelta'   => ['Resuelta',   'bi-check2-circle',  'success'],
    'cerrada'    => ['Cerrada',    'bi-lock-fill',      'violet'],
];

const ESTADOS_DESPLIEGUE = [
    'planificado' => ['Planificado', 'bi-calendar-event',     'neutral'],
    'exitoso'     => ['Exitoso',     'bi-check-circle-fill',  'success'],
    'fallido'     => ['Fallido',     'bi-x-circle-fill',      'danger'],
    'revertido'   => ['Revertido',   'bi-arrow-counterclockwise', 'warning'],
];

const ESTADOS_EVIDENCIA = [
    'pendiente' => ['Por validar', 'bi-hourglass-split', 'warning'],
    'aprobada'  => ['Aprobada',    'bi-patch-check',     'success'],
    'rechazada' => ['Rechazada',   'bi-x-octagon',       'danger'],
];

/** Etiqueta legible de un valor de catálogo: label(ESTADOS_REQ, 'en_progreso') → 'En progreso' */
function label(array $catalogo, ?string $valor): string
{
    return $catalogo[$valor][0] ?? (string)$valor;
}

/** Token CSS de un valor: tone(PRIORIDADES, 'alta') → 'var(--c-prioridad-alta)' */
function tone(array $catalogo, ?string $valor): string
{
    return 'var(--c-' . ($catalogo[$valor][2] ?? 'neutral') . ')';
}

// ---------------------------------------------------------------------
// Chips (badges)
// ---------------------------------------------------------------------

/**
 * Chip genérico. $tone = nombre de token sin prefijo: 'success', 'estado-bloqueado', 'brand'…
 *   ui_chip('Nuevo', 'brand', 'bi-stars')
 */
function ui_chip(string $texto, string $tone = 'neutral', ?string $icon = null, bool $dot = false): string
{
    $i = $icon ? '<i class="bi ' . e($icon) . '"></i>' : '';
    return '<span class="chip' . ($dot ? ' chip-dot' : '') . '" style="--tone:var(--c-' . e($tone) . ')">' . $i . e($texto) . '</span>';
}

/** Chip a partir de un catálogo: ui_badge(ESTADOS_RIESGO, $r['estado']) */
function ui_badge(array $catalogo, ?string $valor, bool $icono = true): string
{
    if (!isset($catalogo[$valor])) return ui_chip($valor ?: '—');
    [$label, $icon, $tone] = $catalogo[$valor];
    return ui_chip($label, $tone, $icono ? $icon : null);
}

/** Estado de requerimiento. */
function ui_estado(?string $estado): string
{
    return ui_badge(ESTADOS_REQ, $estado);
}

/** Prioridad de requerimiento (o severidad de incidencia). */
function ui_prioridad(?string $prioridad): string
{
    return ui_badge(PRIORIDADES, $prioridad);
}

// ---------------------------------------------------------------------
// Barra de progreso (RF02)
// ---------------------------------------------------------------------

/** Token de color según el porcentaje: <30 rojo, <60 ámbar, <100 azul, 100 verde. */
function progress_tone(float $pct): string
{
    return match (true) {
        $pct >= 100 => 'progress-100',
        $pct >= 60  => 'progress-60',
        $pct >= 30  => 'progress-30',
        default     => 'progress-0',
    };
}

/**
 * ui_progress(65)                 → barra mediana con etiqueta "65%"
 * ui_progress(65, 'sm', false)    → barra delgada sin etiqueta
 * Tamaños: 'sm' | 'md' | 'lg'
 */
function ui_progress(mixed $pct, string $size = 'md', bool $label = true): string
{
    $p = max(0.0, min(100.0, (float)$pct));
    return '<div class="pbar pbar-' . e($size) . '" style="--tone:var(--c-' . progress_tone($p) . ')" role="progressbar" aria-valuenow="' . $p . '" aria-valuemin="0" aria-valuemax="100">'
        . '<div class="pbar-track"><div class="pbar-fill" style="width:' . $p . '%"></div></div>'
        . ($label ? '<span class="pbar-label">' . e(fmt_pct($p)) . '</span>' : '')
        . '</div>';
}

// ---------------------------------------------------------------------
// Avatar de iniciales
// ---------------------------------------------------------------------

function iniciales(?string $nombre): string
{
    $partes = preg_split('/\s+/', trim((string)$nombre), -1, PREG_SPLIT_NO_EMPTY);
    if (!$partes) return '?';
    $ini = mb_substr($partes[0], 0, 1) . (isset($partes[1]) ? mb_substr($partes[1], 0, 1) : '');
    return mb_strtoupper($ini);
}

/**
 * ui_avatar('Luis Ramírez')            → círculo con "LR" y color fijo por nombre
 * Tamaños: 'xs' | 'sm' | 'md' | 'lg' | 'xl'
 */
function ui_avatar(?string $nombre, string $size = 'md', bool $tooltip = false): string
{
    $n = (string)$nombre;
    $color = $n === '' ? 0 : crc32($n) % 8;
    $title = $tooltip ? ' title="' . e($n) . '" data-bs-toggle="tooltip"' : '';
    return '<span class="avatar avatar-' . e($size) . '" style="--tone:var(--c-avatar-' . $color . ')"' . $title . ' aria-hidden="true">' . e(iniciales($n)) . '</span>';
}

// ---------------------------------------------------------------------
// Tarjeta KPI
// ---------------------------------------------------------------------

/**
 * ui_kpi([
 *   'label'    => 'Avance promedio',
 *   'value'    => 57.3,               // número: se anima desde 0
 *   'decimals' => 1, 'suffix' => '%',
 *   'icon'     => 'bi-graph-up-arrow',
 *   'tone'     => 'accent',           // token de color del ícono
 *   'delta'    => '+8.2 pts',         // opcional
 *   'delta_tone' => 'success',        // success | danger | warning | neutral
 *   'delta_icon' => 'bi-arrow-up-right',
 *   'hint'     => 'desde v1.1.0',     // texto tras la variación
 *   'href'     => url(...),           // opcional: tarjeta clicable
 * ])
 */
function ui_kpi(array $o): string
{
    $value    = (float)($o['value'] ?? 0);
    $decimals = (int)($o['decimals'] ?? 0);
    $suffix   = (string)($o['suffix'] ?? '');
    $shown    = number_format($value, $decimals, '.', '') . $suffix;

    $delta = '';
    if (isset($o['delta']) || isset($o['hint'])) {
        $delta = '<div class="kpi-delta">';
        if (isset($o['delta'])) {
            $di = isset($o['delta_icon']) ? '<i class="bi ' . e($o['delta_icon']) . '"></i>' : '';
            $delta .= '<span class="delta" style="--tone:var(--c-' . e($o['delta_tone'] ?? 'neutral') . ')">' . $di . e($o['delta']) . '</span>';
        }
        $delta .= isset($o['hint']) ? '<span>' . e($o['hint']) . '</span>' : '';
        $delta .= '</div>';
    }

    $tag   = isset($o['href']) ? 'a' : 'div';
    $href  = isset($o['href']) ? ' href="' . e($o['href']) . '"' : '';
    return '<' . $tag . $href . ' class="card kpi card-hover text-reset"><div class="card-body">'
        . '<div class="kpi-top"><span class="kpi-label">' . e($o['label'] ?? '') . '</span>'
        . '<span class="kpi-icon" style="--tone:var(--c-' . e($o['tone'] ?? 'brand') . ')"><i class="bi ' . e($o['icon'] ?? 'bi-bar-chart') . '"></i></span></div>'
        . '<div class="kpi-value" data-count="' . $value . '" data-decimals="' . $decimals . '" data-suffix="' . e($suffix) . '">' . e($shown) . '</div>'
        . $delta
        . '</div></' . $tag . '>';
}

// ---------------------------------------------------------------------
// Estado vacío
// ---------------------------------------------------------------------

/**
 * ui_empty('bi-inbox', 'Sin avances', 'Registra el primer avance para verlo aquí.',
 *          '<a class="btn btn-primary btn-sm" href="...">Registrar avance</a>')
 */
function ui_empty(string $icon, string $titulo, string $texto = '', string $accionHtml = ''): string
{
    return '<div class="empty-state"><div class="empty-icon"><i class="bi ' . e($icon) . '"></i></div>'
        . '<h3>' . e($titulo) . '</h3>'
        . ($texto !== '' ? '<p>' . e($texto) . '</p>' : '')
        . $accionHtml . '</div>';
}

// ---------------------------------------------------------------------
// Cabecera de página
// ---------------------------------------------------------------------

/** ui_page_head('Requerimientos', 'Seguimiento del proyecto BOSS', '<a class="btn btn-primary">Nuevo</a>') */
function ui_page_head(string $titulo, string $subtitulo = '', string $accionesHtml = ''): string
{
    return '<div class="page-head"><div><h1>' . e($titulo) . '</h1>'
        . ($subtitulo !== '' ? '<p class="page-sub">' . e($subtitulo) . '</p>' : '') . '</div>'
        . ($accionesHtml !== '' ? '<div class="page-actions">' . $accionesHtml . '</div>' : '')
        . '</div>';
}
