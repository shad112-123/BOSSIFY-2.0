<?php
/**
 * Layout común. Uso en cada página:
 *   $pageTitle  = 'Requerimientos';
 *   $activeMenu = 'requerimientos';          // clave del menú (core/layout/sidebar.php)
 *   $pageScripts = ['assets/js/mi.js'];      // opcional (rutas locales o URLs de CDN)
 *   require ROOT_PATH . '/core/layout/header.php';
 *   echo ui_page_head('Título', 'Subtítulo', $botonesHtml);
 *   ... contenido ...
 *   require ROOT_PATH . '/core/layout/footer.php';
 */
$pageTitle  ??= APP_NAME;
$activeMenu ??= '';
$u = user();
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="color-scheme" content="dark light">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <script>
        // Antes de pintar: tema y sidebar guardados (evita parpadeo)
        (function () {
            var t = localStorage.getItem('bossify-theme') || 'dark';
            document.documentElement.setAttribute('data-bs-theme', t);
            if (localStorage.getItem('bossify-sb') === '1') document.documentElement.classList.add('sb-collapsed');
        })();
    </script>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><defs><linearGradient id='g' x1='0' y1='0' x2='1' y2='1'><stop offset='0' stop-color='%237c5cff'/><stop offset='1' stop-color='%2322d3ee'/></linearGradient></defs><rect width='32' height='32' rx='9' fill='url(%23g)'/><text x='16' y='22' font-family='Arial' font-weight='800' font-size='17' fill='white' text-anchor='middle'>B</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>?v=6">
</head>
<body>
<?php if ($u): ?>
<div class="app-shell">
    <?php require ROOT_PATH . '/core/layout/sidebar.php'; ?>
    <div class="app-main">
        <?php require ROOT_PATH . '/core/layout/topbar.php'; ?>
        <main class="app-content" id="main">
            <?php foreach (flashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($f['msg']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endforeach; ?>
<?php else: ?>
<main id="main">
<?php endif; ?>
