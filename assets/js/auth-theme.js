// Tema oscuro/claro en las pantallas de acceso (misma preferencia que el resto de BOSSIFY).
(() => {
    const root = document.documentElement;
    const icon = () => {
        const dark = root.getAttribute('data-bs-theme') === 'dark';
        document.querySelectorAll('[data-auth-theme] i').forEach(i => {
            i.className = 'fa-solid ' + (dark ? 'fa-moon' : 'fa-sun');
        });
    };
    document.addEventListener('click', ev => {
        if (!ev.target.closest('[data-auth-theme]')) return;
        const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('bossify-theme', next); } catch (_) {}
        icon();
    });
    icon();
})();
