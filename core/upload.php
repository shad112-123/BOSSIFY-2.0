<?php
/**
 * Subida segura de archivos (RF01).
 * - El tipo se valida por el contenido real (finfo), no por la extensión ni por lo que diga el navegador.
 * - Tamaño máximo: UPLOAD_MAX_MB (config).
 * - Se guarda con nombre aleatorio en uploads/AAAA/MM/ (uploads/ bloquea el acceso directo).
 *
 *   $info = upload_guardar($_FILES['archivo']);   // lanza RuntimeException si no es válido
 *   // $info: nombre_archivo, nombre_almacenado, ruta_archivo, tipo_archivo, mime_type, tamano_bytes
 *
 * Para varios archivos (<input type="file" name="archivos[]" multiple>): upload_normalizar($_FILES['archivos'])
 */

const UPLOAD_MIMES = [
    // imagen
    'image/jpeg' => ['jpg', 'imagen'],
    'image/png'  => ['png', 'imagen'],
    'image/webp' => ['webp', 'imagen'],
    'image/gif'  => ['gif', 'imagen'],
    // video
    'video/mp4'       => ['mp4', 'video'],
    'video/webm'      => ['webm', 'video'],
    'video/quicktime' => ['mov', 'video'],
    // pdf / documentos
    'application/pdf' => ['pdf', 'pdf'],
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx', 'documento'],
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'       => ['xlsx', 'documento'],
    'text/plain' => ['txt', 'documento'],
];

/** Convierte $_FILES['x'] de subida múltiple en una lista de archivos individuales. */
function upload_normalizar(?array $files): array
{
    if (!$files || !isset($files['name'])) return [];
    if (!is_array($files['name'])) {
        return $files['error'] === UPLOAD_ERR_NO_FILE ? [] : [$files];
    }
    $out = [];
    foreach ($files['name'] as $i => $name) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name' => $name, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i],
            'error' => $files['error'][$i], 'size' => $files['size'][$i],
        ];
    }
    return $out;
}

function upload_guardar(array $file): array
{
    $errores = [
        UPLOAD_ERR_INI_SIZE   => 'El archivo supera upload_max_filesize de php.ini.',
        UPLOAD_ERR_FORM_SIZE  => 'El archivo supera el tamaño permitido.',
        UPLOAD_ERR_PARTIAL    => 'El archivo se subió incompleto.',
        UPLOAD_ERR_NO_FILE    => 'No se envió ningún archivo.',
        UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal del servidor.',
        UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo.',
    ];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException($errores[$file['error']] ?? 'Error al subir el archivo.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Archivo no válido.');
    }

    $max = UPLOAD_MAX_MB * 1024 * 1024;
    if ($file['size'] <= 0 || $file['size'] > $max) {
        throw new RuntimeException('"' . $file['name'] . '" supera el máximo de ' . UPLOAD_MAX_MB . ' MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(UPLOAD_MIMES[$mime])) {
        throw new RuntimeException('"' . $file['name'] . '" tiene un tipo no permitido (' . $mime . '). Se aceptan imágenes, videos, PDF y documentos.');
    }
    [$ext, $tipo] = UPLOAD_MIMES[$mime];

    $sub = date('Y/m');
    $dir = ROOT_PATH . '/uploads/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('No se pudo crear la carpeta de subidas.');
    }
    $almacenado = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $almacenado)) {
        throw new RuntimeException('No se pudo guardar el archivo.');
    }

    return [
        'nombre_archivo'    => mb_substr(basename((string)$file['name']), 0, 255),
        'nombre_almacenado' => $almacenado,
        'ruta_archivo'      => 'uploads/' . $sub . '/' . $almacenado,   // relativa a ROOT_PATH
        'tipo_archivo'      => $tipo,
        'mime_type'         => $mime,
        'tamano_bytes'      => (int)$file['size'],
    ];
}
