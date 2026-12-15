<?php
declare(strict_types=1);

/**
 * Crea un usuario administrador (script de Danna, ahora solo para consola).
 *
 * Uso (desde la carpeta del proyecto):
 *   C:\xampp\php\php.exe database\crear_admin.php
 *   C:\xampp\php\php.exe database\crear_admin.php --correo=ana@empresa.com --nombres=Ana --apellidos=Torres --password=Secreta123
 *
 * Indica --correo y --password (obligatorios). No se puede abrir desde el navegador.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../core/bootstrap.php';

// ========================================
// DATOS DEL ADMINISTRADOR (valores por defecto de Danna)
// ========================================
$opt = getopt('', ['correo::', 'nombres::', 'apellidos::', 'password::']) ?: [];

$nombres   = (string)($opt['nombres'] ?? 'Danna');
$apellidos = (string)($opt['apellidos'] ?? 'Bossify');
$correo    = mb_strtolower(trim((string)($opt['correo'] ?? '')));
$password  = (string)($opt['password'] ?? '');

// ========================================
// VALIDACIONES
// ========================================
try {
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('El correo no es válido.');
    }
    if (strlen($password) < 8) {
        throw new RuntimeException('La contraseña debe tener al menos 8 caracteres.');
    }

    // Buscar el rol administrador.
    $rolId = db_value('SELECT id FROM roles WHERE nombre = ? LIMIT 1', ['administrador']);
    if (!$rolId) {
        throw new RuntimeException('No existe el rol administrador en la tabla roles.');
    }

    // Comprobar si el correo ya está registrado.
    if (db_value('SELECT id FROM usuarios WHERE correo = ? LIMIT 1', [$correo])) {
        throw new RuntimeException('Ya existe un usuario con ese correo.');
    }

    // Registrar administrador con la contraseña cifrada.
    db_exec(
        "INSERT INTO usuarios (rol_id, nombres, apellidos, correo, password, estado)
         VALUES (?, ?, ?, ?, ?, 'activo')",
        [$rolId, $nombres, $apellidos, $correo, password_hash($password, PASSWORD_DEFAULT)]
    );
    $nuevoId = (int)db()->lastInsertId();

    // Asignarlo a todos los proyectos existentes para que los vea en el selector.
    db_exec(
        'INSERT IGNORE INTO proyecto_usuarios (proyecto_id, usuario_id, agregado_por)
         SELECT id, ?, NULL FROM proyectos',
        [$nuevoId]
    );

    fwrite(STDOUT, "Administrador creado correctamente: {$correo}" . PHP_EOL);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'No se pudo crear el administrador: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
