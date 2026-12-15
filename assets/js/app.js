// =====================================================================
// BOSSIFY · JS común (cargado en todas las páginas)
// =====================================================================

/** Lee un token de color CSS: cssVar('--c-estado-bloqueado') → '#ef4444' */
function cssVar(name) {
    let v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    // Resuelve referencias var(--x) anidadas
    const m = v.match(/^var\((--[^)]+)\)$/);
    return m ? cssVar(m[1]) : v;
}

/** fetch con CSRF y JSON: const data = await apiFetch('modules/copilot/api.php', { mensaje: 'hola' }); */
async function apiFetch(path, body = null, method = body ? 'POST' : 'GET') {
    const res = await fetch(window.BOSSIFY.baseUrl + '/' + path.replace(/^\//, ''), {
        method,
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-Token': window.BOSSIFY.csrf,
        },
        body: body ? JSON.stringify(body) : null,
        credentials: 'same-origin',
    });
    const data = await res.json().catch(() => ({ error: 'Respuesta no válida del servidor.' }));
    if (!res.ok) throw new Error(data.error || ('Error ' + res.status));
    return data;
}

(function () {
    const root = document.documentElement;

    // ---------- Tema claro / oscuro ----------
    function applyThemeIcons() {
        const dark = root.getAttribute('data-bs-theme') === 'dark';
        document.querySelectorAll('[data-theme-toggle] > i.theme-icon-dark').forEach(i => {
            i.className = 'bi theme-icon-dark ' + (dark ? 'bi-moon-stars' : 'bi-sun');
        });
    }
    document.addEventListener('click', (ev) => {
        const btn = ev.target.closest('[data-theme-toggle]');
        if (!btn) return;
        const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-bs-theme', next);
        localStorage.setItem('bossify-theme', next);
        applyThemeIcons();
        // Los gráficos escuchan este evento para repintarse con los nuevos colores
        document.dispatchEvent(new CustomEvent('bossify:theme', { detail: { theme: next } }));
    });
    applyThemeIcons();

    // ---------- Sidebar colapsable (escritorio) ----------
    function syncSidebarTips() {
        const collapsed = root.classList.contains('sb-collapsed');
        document.querySelectorAll('.sb-link[data-sb-tip]').forEach(a => {
            if (collapsed) a.setAttribute('title', a.dataset.sbTip); else a.removeAttribute('title');
        });
    }
    document.addEventListener('click', (ev) => {
        if (!ev.target.closest('[data-sb-toggle]')) return;
        root.classList.toggle('sb-collapsed');
        localStorage.setItem('bossify-sb', root.classList.contains('sb-collapsed') ? '1' : '0');
        syncSidebarTips();
        // Los gráficos se re-dimensionan solos con el evento resize
        setTimeout(() => window.dispatchEvent(new Event('resize')), 220);
    });
    syncSidebarTips();

    // ---------- Ctrl/Cmd + K → buscador ----------
    document.addEventListener('keydown', (ev) => {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
            const s = document.getElementById('globalSearch');
            if (s) { ev.preventDefault(); s.focus(); s.select(); }
        }
    });

    // ---------- Contadores animados (data-count) ----------
    function animateCounters() {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        document.querySelectorAll('[data-count]').forEach(el => {
            const target = parseFloat(el.dataset.count) || 0;
            const dec = parseInt(el.dataset.decimals || '0', 10);
            const suf = el.dataset.suffix || '';
            if (reduce) { el.textContent = target.toFixed(dec) + suf; return; }
            const dur = 900, t0 = performance.now();
            (function tick(now) {
                const p = Math.min(1, (now - t0) / dur);
                const eased = 1 - Math.pow(1 - p, 3);
                el.textContent = (target * eased).toFixed(dec) + suf;
                if (p < 1) requestAnimationFrame(tick);
            })(t0);
            // Garantiza el valor final aunque la pestaña pause requestAnimationFrame
            setTimeout(() => { el.textContent = target.toFixed(dec) + suf; }, dur + 150);
        });
    }

    // ---------- Notificaciones: marcar todas como leídas ----------
    const markAll = document.getElementById('markAllRead');
    markAll && markAll.addEventListener('click', async () => {
        try {
            await apiFetch('modules/notificaciones/leer.php', {});
            document.getElementById('bellCount')?.remove();
            document.querySelectorAll('.notif-item.unread').forEach(n => { n.classList.remove('unread'); n.querySelector('.dot')?.remove(); });
            markAll.closest('.notif-head').querySelector('.chip')?.remove();
            markAll.remove();
        } catch (e) { alert(e.message); }
    });

    // ---------- Confirmación: <form data-confirm="¿Seguro?"> ----------
    document.addEventListener('submit', (ev) => {
        const msg = ev.target.dataset.confirm;
        if (msg && !confirm(msg)) ev.preventDefault();
    });

    function onReady() {
        animateCounters();
        // Tooltips de Bootstrap: data-bs-toggle="tooltip" title="..."
        if (window.bootstrap) document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReady); else onReady();
})();
