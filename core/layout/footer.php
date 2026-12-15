<?php if (user()): ?>
        </main>
    </div>
</div>

<?php
// BOSS Copilot: botón flotante + panel lateral (modules/copilot/_widget.php)
require_once ROOT_PATH . '/modules/copilot/_widget.php';
echo copilot_panel($activeMenu ?? '');
echo copilot_ui_json();
?>
<?php else: ?>
</main>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>window.BOSSIFY = { baseUrl: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= url('assets/js/app.js') ?>?v=4"></script>
<?php if (user() && can('copilot.usar')): ?>
<script src="<?= url('assets/js/copilot.js') ?>?v=3"></script>
<?php endif; ?>
<?php foreach ($pageScripts ?? [] as $src): ?>
<script src="<?= e(str_starts_with($src, 'http') ? $src : url($src)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
