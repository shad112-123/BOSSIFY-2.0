<?php
/**
 * Dashboard del proyecto: KPIs, gráficos (Chart.js), mapa de calor estado × prioridad,
 * requerimientos en riesgo, últimos avances y último despliegue.
 */
require __DIR__ . '/../../core/bootstrap.php';
require __DIR__ . '/DashboardRepo.php';
require_permiso('dashboard.ver');

$repo   = new DashboardRepo(proyecto_id());
$rol    = user_rol();
$uid    = (int)user_id();
$vista  = match ($rol) { 'tecnico' => 'tecnico', 'ibr' => 'ibr', default => 'global' };
$reqUrl = fn(array $q = []) => url('modules/requerimientos/index.php' . ($q ? '?' . http_build_query($q) : ''));

$nombre = explode(' ', user()['nombre'])[0];
$hora = (int)date('G');
$saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');

$subtitulos = [
    'tecnico' => 'Tu trabajo asignado en ',
    'ibr'     => 'Tus requerimientos y lo que espera tu validación en ',
    'global'  => 'Resumen del proyecto ',
];

$pageTitle   = 'Dashboard';
$activeMenu  = 'dashboard';
$pageScripts = $vista === 'global' ? ['https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js', 'assets/js/dashboard.js?v=3'] : [];
require ROOT_PATH . '/core/layout/header.php';

echo ui_page_head(
    "$saludo, $nombre",
    $subtitulos[$vista] . (proyecto_actual()['codigo'] ?? '') . ' · ' . (ROLES_LABEL[$rol] ?? '') . ' · datos al ' . date('d/m/Y H:i'),
    '<a class="btn btn-soft btn-sm" href="' . e($reqUrl()) . '"><i class="bi bi-kanban"></i> Ver requerimientos</a>'
);

require __DIR__ . '/_' . $vista . '.php';
if ($rol === 'administrador') {
    require __DIR__ . '/_usuarios.php';
}
?>
<?php require ROOT_PATH . '/core/layout/footer.php'; ?>
