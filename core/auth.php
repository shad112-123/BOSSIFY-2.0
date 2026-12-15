<?php
/**
 * Autenticación y permisos por rol.
 * Roles (tabla roles): administrador, ibr, tecnico, gerencia.
 *
 * Uso en páginas:
 *   require_login();                 // cualquier usuario autenticado
 *   require_permiso('req.crear');    // según la matriz PERMISOS
 *   if (can('avance.registrar')) { ...mostrar botón... }
 */

/**
 * MATRIZ ÚNICA DE PERMISOS (permiso => roles que lo tienen).
 * Se aplica en tres lugares, nunca solo ocultando botones:
 *   - páginas:              require_permiso('req.ver')
 *   - acciones POST:        require_permiso() / can() antes de guardar
 *   - herramientas Copilot: CopilotTools::META
 * El menú lateral y el dashboard también se arman a partir de esta matriz.
 */
const TODOS = ['administrador', 'ibr', 'tecnico', 'gerencia'];

const PERMISOS = [
    // --- Ver (menú y páginas) ---
    'dashboard.ver'        => TODOS,
    'req.ver'              => TODOS,
    'avance.ver'           => TODOS,
    'evidencia.ver'        => TODOS,
    'riesgo.ver'           => TODOS,
    'incidencia.ver'       => ['administrador', 'tecnico', 'gerencia'],
    'despliegue.ver'       => TODOS,
    'reporte.ver'          => ['administrador', 'ibr', 'gerencia'],

    // --- Requerimientos ---
    'req.crear'            => ['administrador', 'ibr'],
    'req.editar'           => ['administrador', 'ibr'],
    'req.priorizar'        => ['administrador', 'ibr'],
    'req.adjuntar'         => ['administrador', 'ibr'],             // imágenes/videos al crear o editar (RF01)
    'req.cerrar'           => ['administrador', 'ibr'],             // solo desde Completado
    'req.cambiar_estado'   => ['administrador', 'ibr', 'tecnico'],  // las transiciones de cada rol están en RequerimientoRepo
    'req.asignar'          => ['administrador'],

    // --- Trabajo técnico ---
    'avance.registrar'     => ['administrador', 'tecnico'],
    'evidencia.subir'      => ['administrador', 'tecnico'],
    'evidencia.validar'    => ['administrador', 'ibr'],
    'riesgo.registrar'     => ['administrador', 'tecnico'],
    'riesgo.gestionar'     => ['administrador', 'tecnico'],
    'incidencia.registrar' => ['administrador', 'tecnico'],
    'incidencia.gestionar' => ['administrador', 'tecnico'],
    'despliegue.registrar' => ['administrador', 'tecnico'],

    // --- Reportes e IA ---
    'reporte.exportar'     => ['administrador', 'ibr', 'gerencia'],
    'copilot.usar'         => TODOS,
    'copilot.informe'      => ['administrador', 'gerencia'],         // informe ejecutivo del Copilot

    // --- Administración ---
    'usuarios.gestionar'   => ['administrador'],
    'sistema.componentes'  => ['administrador'],
];

const ROLES_LABEL = [
    'administrador' => 'Administrador',
    'ibr'           => 'Personal IBR',
    'tecnico'       => 'Equipo técnico',
    'gerencia'      => 'Gerencia Waytech',
];

/** Ícono y token de color de cada rol (login, menú de usuario, listas de equipo). */
const ROLES_UI = [
    'administrador' => ['bi-shield-lock',        'violet'],
    'ibr'           => ['bi-building',           'accent'],
    'tecnico'       => ['bi-code-slash',         'blue'],
    'gerencia'      => ['bi-graph-up-arrow',     'warning'],
];

/**
 * Intenta iniciar sesión (login de modules/auth/, diseño de Danna).
 * Devuelve null si va bien o el mensaje de error para mostrar.
 *
 * - Valida contra usuarios + roles con password_verify.
 * - Guarda la sesión en $_SESSION['user'] (formato que usan require_login / require_permiso / can).
 * - Elige el proyecto activo, actualiza ultimo_acceso y registra 'inicio_sesion' en historial_cambios.
 */
function login(string $correo, string $password): ?string
{
    $correo = trim(mb_strtolower($correo, 'UTF-8'));
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $password === '') {
        return 'Ingresa un correo válido y tu contraseña.';
    }
    if (mb_strlen($correo) > 150 || strlen($password) > 255) {
        return 'Las credenciales ingresadas no son válidas.';
    }

    $u = db_one(
        'SELECT u.id, u.nombres, u.apellidos, u.correo, u.password, u.estado, r.nombre AS rol
           FROM usuarios u JOIN roles r ON r.id = u.rol_id
          WHERE u.correo = ?
          LIMIT 1',
        [$correo]
    );
    if (!$u || !password_verify($password, (string)$u['password'])) {
        return 'El correo o la contraseña son incorrectos.';
    }
    if ($u['estado'] !== 'activo') {
        return 'Tu cuenta no está activa. Contacta con el administrador.';
    }
    if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE usuarios SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }

    session_regenerate_id(true);
    unset($_SESSION['proyecto_id']);
    $_SESSION['user'] = [
        'id'     => (int)$u['id'],
        'nombre' => $u['nombres'] . ' ' . $u['apellidos'],
        'correo' => $u['correo'],
        'rol'    => $u['rol'],
    ];

    // Proyecto activo: el primero al que tenga acceso (el administrador ve todos)
    $proyectos = proyectos_usuario();
    if ($proyectos) {
        $_SESSION['proyecto_id'] = (int)$proyectos[0]['id'];
    }

    db_exec('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?', [$u['id']]);

    // Auditoría del ingreso: no debe impedir el inicio de sesión si falla
    if (!empty($_SESSION['proyecto_id'])) {
        try {
            historial('inicio_sesion', null, null, null, null, 'El usuario inició sesión en BOSSIFY.');
        } catch (Throwable $e) {
            error_log('BOSSIFY historial login: ' . $e->getMessage());
        }
    }
    return null;
}

/** Proyecto de referencia de un usuario sin sesión (p. ej. para auditar la recuperación de contraseña). */
function proyecto_de_usuario(int $usuarioId): ?int
{
    $id = db_value(
        'SELECT COALESCE(
            (SELECT proyecto_id FROM proyecto_usuarios WHERE usuario_id = ? ORDER BY id LIMIT 1),
            (SELECT id FROM proyectos ORDER BY id LIMIT 1))',
        [$usuarioId]
    );
    return $id ? (int)$id : null;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function user_id(): ?int
{
    return $_SESSION['user']['id'] ?? null;
}

function user_rol(): ?string
{
    return $_SESSION['user']['rol'] ?? null;
}

/** Proyectos que el usuario puede ver (asignados; el administrador ve todos). */
function proyectos_usuario(): array
{
    if (user_rol() === 'administrador') {
        return db_all('SELECT id, nombre, codigo, cliente FROM proyectos ORDER BY nombre');
    }
    return db_all(
        'SELECT p.id, p.nombre, p.codigo, p.cliente
           FROM proyectos p JOIN proyecto_usuarios pu ON pu.proyecto_id = p.id
          WHERE pu.usuario_id = ? ORDER BY p.nombre',
        [user_id()]
    );
}

function can(string $permiso): bool
{
    return user_rol() !== null && in_array(user_rol(), PERMISOS[$permiso] ?? [], true);
}

/**
 * Corta la ejecución si no hay sesión. En peticiones AJAX responde JSON 401.
 * En cada petición vuelve a leer el estado y el rol del usuario: si el administrador
 * lo desactivó o le cambió el rol, el cambio rige de inmediato.
 */
function require_login(): void
{
    if (user()) {
        static $verificado = false;
        if ($verificado) return;
        $verificado = true;
        $u = db_one(
            'SELECT u.estado, r.nombre AS rol, u.nombres, u.apellidos
               FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.id = ?',
            [user_id()]
        );
        if ($u && $u['estado'] === 'activo') {
            $_SESSION['user']['rol'] = $u['rol'];
            $_SESSION['user']['nombre'] = $u['nombres'] . ' ' . $u['apellidos'];
            return;
        }
        logout();
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $_SESSION['login_error'] = 'Tu cuenta ya no está activa. Contacta con el administrador.';
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            json_response(['error' => 'Tu cuenta ya no está activa.'], 401);
        }
        redirect('modules/auth/login.php');
    }
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        json_response(['error' => 'Sesión expirada. Vuelve a iniciar sesión.'], 401);
    }
    redirect('modules/auth/login.php');
}

function require_permiso(string $permiso): void
{
    require_login();
    if (can($permiso)) return;
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        json_response(['error' => 'No tienes permiso para esta acción.'], 403);
    }
    denegar();
}

/** Página 403 con el diseño del sistema (o JSON en peticiones AJAX). Corta la ejecución. */
function denegar(string $mensaje = 'Tu rol no tiene permiso para ver esta página o realizar esta acción.'): never
{
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        json_response(['error' => $mensaje], 403);
    }
    http_response_code(403);
    $pageTitle  = 'Acceso denegado';
    $activeMenu = '';
    $mensaje403 = $mensaje;
    require ROOT_PATH . '/core/layout/403.php';
    exit;
}
