<?php
/**
 * Funciones de ayuda comunes (vistas, redirecciones, formatos, catálogos).
 */

/** Escapa texto para HTML. Usar SIEMPRE al imprimir datos. */
function e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL absoluta dentro de la app: url('modules/requerimientos/ver.php?id=3') */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') || str_starts_with($path, '/') ? $path : url($path)));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Lee un parámetro GET/POST como texto recortado. */
function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Lee un parámetro GET/POST como entero (o null si no es válido). */
function input_int(string $key): ?int
{
    $v = filter_var($_POST[$key] ?? $_GET[$key] ?? null, FILTER_VALIDATE_INT);
    return $v === false || $v === null ? null : (int)$v;
}

/** Valida una fecha 'Y-m-d'; devuelve la fecha o null. */
function valid_date(?string $s): ?string
{
    if (!$s) return null;
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s ? $s : null;
}

// ---------- Mensajes flash ----------

function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

// ---------- JSON (endpoints AJAX / Copilot) ----------

function json_response(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------- Formatos ----------

function fmt_fecha(?string $s): string
{
    return $s ? date('d/m/Y', strtotime($s)) : '—';
}

function fmt_fechahora(?string $s): string
{
    return $s ? date('d/m/Y H:i', strtotime($s)) : '—';
}

function fmt_pct(mixed $v): string
{
    return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.') . '%';
}

function fmt_bytes(?int $b): string
{
    if (!$b) return '—';
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = (int)floor(log($b, 1024));
    return round($b / (1024 ** $i), 1) . ' ' . $u[$i];
}

/** Fecha relativa en español: "hace 3 h", "ayer", "hace 5 días", "en 2 días". */
function tiempo_relativo(?string $s): string
{
    if (!$s) return '—';
    $t = strtotime($s);
    $diff = time() - $t;
    $fut = $diff < 0;
    $d = abs($diff);
    $fmt = fn(string $x) => $fut ? 'en ' . $x : 'hace ' . $x;
    if ($d < 60) return $fut ? 'en instantes' : 'hace un momento';
    if ($d < 3600) return $fmt(floor($d / 60) . ' min');
    if ($d < 86400) return $fmt(floor($d / 3600) . ' h');
    $dias = (int)floor($d / 86400);
    if ($dias === 1) return $fut ? 'mañana' : 'ayer';
    if ($dias < 30) return $fmt($dias . ' días');
    return fmt_fecha($s);
}

// ---------- Proyecto actual ----------

/** Id del proyecto activo del usuario (por ahora, el primero asignado). */
function proyecto_id(): int
{
    if (empty($_SESSION['proyecto_id'])) {
        $id = db_value(
            'SELECT p.id FROM proyectos p
               LEFT JOIN proyecto_usuarios pu ON pu.proyecto_id = p.id AND pu.usuario_id = ?
              ORDER BY (pu.id IS NULL), p.id LIMIT 1',
            [user_id()]
        );
        if (!$id) exit('No hay proyectos registrados. Importa database/seed.sql.');
        $_SESSION['proyecto_id'] = (int)$id;
    }
    return (int)$_SESSION['proyecto_id'];
}

function proyecto_actual(): array
{
    static $p = null;
    return $p ??= db_one('SELECT * FROM proyectos WHERE id = ?', [proyecto_id()]);
}
