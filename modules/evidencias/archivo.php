<?php
/**
 * Entrega segura de archivos de evidencia (uploads/ bloquea el acceso directo).
 * Exige sesión activa, verifica proyecto_id() y evita path traversal.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/EvidenciaRepo.php';
require_permiso('evidencia.ver');

$repo = new EvidenciaRepo(proyecto_id());
$id   = input_int('id');
$ev   = ($id && $id > 0) ? $repo->buscar($id) : null;

if (!$ev) {
    http_response_code(404);
    exit('Evidencia no encontrada.');
}

$uploadsRoot = realpath(ROOT_PATH . '/uploads');
$archivo     = realpath(ROOT_PATH . '/' . ltrim((string)$ev['ruta_archivo'], '/\\'));

if (!$uploadsRoot || !$archivo || !str_starts_with($archivo, $uploadsRoot . DIRECTORY_SEPARATOR) || !is_file($archivo)) {
    http_response_code(404);
    exit('El archivo físico no está disponible.');
}

$mime      = $ev['mime_type'] ?: ((new finfo(FILEINFO_MIME_TYPE))->file($archivo) ?: 'application/octet-stream');
$descargar = input('descargar') === '1';
$inlineOk  = in_array($ev['tipo_archivo'], ['imagen', 'video', 'pdf'], true) && !$descargar;
$nombre    = preg_replace('/[\r\n"\\\\]/', '_', (string)$ev['nombre_archivo']) ?: 'archivo';
$tamano    = filesize($archivo);

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($inlineOk ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
header('Accept-Ranges: bytes');

// Soporte HTTP Range para reproducción fluida de video
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    $inicio = $m[1] === '' ? 0 : (int)$m[1];
    $fin    = $m[2] === '' ? ($tamano - 1) : min((int)$m[2], $tamano - 1);
    if ($inicio > $fin || $inicio >= $tamano) {
        http_response_code(416);
        header("Content-Range: bytes */$tamano");
        exit;
    }
    $longitud = $fin - $inicio + 1;
    http_response_code(206);
    header("Content-Range: bytes $inicio-$fin/$tamano");
    header('Content-Length: ' . $longitud);
    $fp = fopen($archivo, 'rb');
    fseek($fp, $inicio);
    $restante = $longitud;
    while ($restante > 0 && !feof($fp)) {
        $bloque = fread($fp, min(8192, $restante));
        if ($bloque === false) break;
        echo $bloque;
        $restante -= strlen($bloque);
    }
    fclose($fp);
    exit;
}

header('Content-Length: ' . $tamano);
readfile($archivo);
exit;
