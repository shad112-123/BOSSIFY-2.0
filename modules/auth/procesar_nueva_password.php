<?php
declare(strict_types=1);

/**
 * Paso 3 de la recuperación: guarda la contraseña nueva (password_hash) si el código
 * fue verificado y sigue vigente. Registra el cambio en historial_cambios.
 */
require __DIR__ . '/../../core/bootstrap.php';

$pdo = db();

function volverNuevaPassword(string $mensaje): never
{
    $_SESSION['nueva_password_error'] = $mensaje;
    redirect('modules/auth/nueva_password.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/auth/recuperar_password.php');
}

if (
    empty($_SESSION['recuperacion_usuario_id']) ||
    empty($_SESSION['recuperacion_verificada'])
) {
    redirect('modules/auth/recuperar_password.php');
}

if (!csrf_valid()) {
    volverNuevaPassword('La solicitud ha caducado. Inténtalo nuevamente.');
}

$password = (string) ($_POST['password'] ?? '');
$confirmar = (string) ($_POST['confirmar_password'] ?? '');

if (strlen($password) < 8) {
    volverNuevaPassword('La contraseña debe tener al menos 8 caracteres.');
}

if (strlen($password) > 255) {
    volverNuevaPassword('La contraseña supera la longitud permitida.');
}

if ($password !== $confirmar) {
    volverNuevaPassword('Las contraseñas no coinciden.');
}

$usuarioId = (int) $_SESSION['recuperacion_usuario_id'];

try {
    $pdo->beginTransaction();

    /*
     * Verificar que el código continúa siendo válido,
     * no ha vencido y ya fue utilizado para verificar identidad.
     */
    $stmt = $pdo->prepare("
        SELECT id, expira_en, usado
        FROM recuperaciones_password
        WHERE usuario_id = :usuario_id
        ORDER BY id DESC
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute(['usuario_id' => $usuarioId]);
    $registro = $stmt->fetch();

    if (
        !$registro ||
        (int) $registro['usado'] !== 1 ||
        strtotime($registro['expira_en']) <= time()
    ) {
        $pdo->rollBack();
        unset(
            $_SESSION['recuperacion_usuario_id'],
            $_SESSION['recuperacion_verificada']
        );

        $_SESSION['recuperacion_error'] = 'El código ya no es válido. Solicita uno nuevo.';
        redirect('modules/auth/recuperar_password.php');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        UPDATE usuarios
        SET password = :password
        WHERE id = :usuario_id
          AND estado = 'activo'
    ");

    $stmt->execute([
        'password' => $passwordHash,
        'usuario_id' => $usuarioId
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('No se pudo actualizar la contraseña.');
    }

    /*
     * Eliminar todos los registros de recuperación del usuario.
     */
    $stmt = $pdo->prepare("
        DELETE FROM recuperaciones_password
        WHERE usuario_id = :usuario_id
    ");

    $stmt->execute(['usuario_id' => $usuarioId]);

    $pdo->commit();

    // Trazabilidad: cambio de contraseña por recuperación (sin guardar la contraseña)
    try {
        if ($proyectoId = proyecto_de_usuario($usuarioId)) {
            db_exec(
                "INSERT INTO historial_cambios (proyecto_id, usuario_id, accion, descripcion, origen)
                 VALUES (?, ?, 'recuperar_password', 'El usuario restableció su contraseña con un código enviado a su correo.', 'usuario')",
                [$proyectoId, $usuarioId]
            );
        }
    } catch (Throwable $e) {
        error_log('BOSSIFY historial recuperación: ' . $e->getMessage());
    }

    /*
     * Cerrar el proceso de recuperación.
     */
    unset(
        $_SESSION['recuperacion_usuario_id'],
        $_SESSION['recuperacion_verificada'],
        $_SESSION['recuperacion_codigo_demo']
    );

    session_regenerate_id(true);

    $_SESSION['login_error'] = '';
    $_SESSION['recuperacion_exito'] =
        'Tu contraseña se actualizó correctamente. Ya puedes iniciar sesión.';

    redirect('modules/auth/login.php');

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('BOSSIFY nueva contraseña: ' . $e->getMessage());

    volverNuevaPassword(
        'No se pudo actualizar tu contraseña. Inténtalo nuevamente.'
    );
}