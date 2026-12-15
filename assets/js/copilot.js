// =====================================================================
// BOSS Copilot · componente de chat (página completa y panel lateral)
//
// Seguridad: todo texto se escapa ANTES de aplicar el markdown. Nunca se
// inserta HTML que venga del modelo; solo el que genera este archivo.
// =====================================================================
(function () {
    const API = 'modules/copilot/api.php';
    const UI = JSON.parse(document.getElementById('copilotUi')?.textContent || '{}');
    const MAX = UI.max || 1000;

    // ------------------------------------------------------------ utilidades
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const reqUrl = (id) => window.BOSSIFY.baseUrl + '/modules/requerimientos/ver.php?id=' + encodeURIComponent(id);

    function chip(cat, value, withIcon = true) {
        const c = (UI[cat] || {})[value];
        if (!c) return '<span class="chip">' + esc(value || '—') + '</span>';
        return '<span class="chip" style="--tone:var(--c-' + esc(c[2]) + ')">' + (withIcon ? '<i class="bi ' + esc(c[1]) + '"></i>' : '') + esc(c[0]) + '</span>';
    }
    function progress(pct) {
        const p = Math.max(0, Math.min(100, Number(pct) || 0));
        const tone = p >= 100 ? 'progress-100' : p >= 60 ? 'progress-60' : p >= 30 ? 'progress-30' : 'progress-0';
        const txt = (Math.round(p * 100) / 100).toString() + '%';
        return '<div class="pbar pbar-sm" style="--tone:var(--c-' + tone + ');min-width:90px"><div class="pbar-track"><div class="pbar-fill" style="width:' + p + '%"></div></div><span class="pbar-label">' + txt + '</span></div>';
    }
    function fmtTime(s) {
        const d = s ? new Date(s.replace(' ', 'T')) : new Date();
        return isNaN(d) ? '' : d.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' });
    }

    // ------------------------------------------------------------ markdown seguro
    function inline(s, reqs) {
        s = esc(s);
        s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
        s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        s = s.replace(/(^|[\s(])_([^_]+)_(?=[\s).,;:]|$)/g, '$1<em>$2</em>');
        s = s.replace(/(^|[\s(])\*([^*\s][^*]*)\*(?=[\s).,;:]|$)/g, '$1<em>$2</em>');
        // REQ-xxx → enlace al detalle, solo si el requerimiento vino de una herramienta
        s = s.replace(/\bREQ-\d{3,4}\b/g, (code) => reqs[code] ? '<a class="cp-req" href="' + esc(reqUrl(reqs[code])) + '">' + code + '</a>' : '<span class="cp-req font-mono">' + code + '</span>');
        return s;
    }
    function markdown(text, reqs = {}) {
        const lines = String(text || '').replace(/\r/g, '').split('\n');
        let html = '', i = 0;
        while (i < lines.length) {
            const line = lines[i];
            if (/^\s*\|.*\|\s*$/.test(line)) {                       // tabla
                const rows = [];
                while (i < lines.length && /^\s*\|.*\|\s*$/.test(lines[i])) rows.push(lines[i++]);
                const cells = (r) => r.trim().replace(/^\||\|$/g, '').split('|').map(c => c.trim());
                const body = rows.filter(r => !/^\s*\|[\s:|-]+\|\s*$/.test(r));
                if (!body.length) continue;
                const [head, ...rest] = body;
                html += '<div class="cp-table-wrap"><table><thead><tr>' + cells(head).map(c => '<th>' + inline(c, reqs) + '</th>').join('') + '</tr></thead><tbody>'
                    + rest.map(r => '<tr>' + cells(r).map(c => '<td>' + inline(c, reqs) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>';
                continue;
            }
            if (/^\s*([-*•]|\d+[.)])\s+/.test(line)) {                // lista
                const ordered = /^\s*\d+[.)]/.test(line);
                const items = [];
                while (i < lines.length && /^\s*([-*•]|\d+[.)])\s+/.test(lines[i])) items.push(lines[i++].replace(/^\s*([-*•]|\d+[.)])\s+/, ''));
                html += (ordered ? '<ol>' : '<ul>') + items.map(t => '<li>' + inline(t, reqs) + '</li>').join('') + (ordered ? '</ol>' : '</ul>');
                continue;
            }
            if (/^\s*#{1,6}\s+/.test(line)) {                         // encabezado → negrita
                html += '<p><strong>' + inline(line.replace(/^\s*#{1,6}\s+/, ''), reqs) + '</strong></p>'; i++; continue;
            }
            if (!line.trim()) { i++; continue; }
            const para = [];
            while (i < lines.length && lines[i].trim() && !/^\s*(\||[-*•]\s|\d+[.)]\s|#)/.test(lines[i])) para.push(lines[i++]);
            if (para.length) html += '<p>' + para.map(p => inline(p, reqs)).join('<br>') + '</p>';
            else i++;
        }
        return html;
    }

    // ------------------------------------------------------------ componente
    class CopilotChat {
        constructor(root, opts = {}) {
            this.root = root;
            this.opts = opts;
            this.list = root.querySelector('.cp-messages');
            this.form = root.querySelector('.cp-composer');
            this.input = root.querySelector('textarea');
            this.counter = root.querySelector('[data-cp-count]');
            this.ctxBox = root.querySelector('.cp-context');
            this.convId = null;
            this.context = null;
            this.busy = false;

            this.form.addEventListener('submit', (e) => { e.preventDefault(); this.send(this.input.value); });
            this.input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.send(this.input.value); }
            });
            this.input.addEventListener('input', () => this.autosize());
            this.input.setAttribute('maxlength', MAX);
            this.ctxBox?.querySelector('.btn-close')?.addEventListener('click', () => this.setContext(null));
            root.addEventListener('click', (e) => {
                const b = e.target.closest('[data-cp-suggest]');
                if (b) this.send(b.dataset.cpSuggest);
            });
            this.autosize();
            this.welcome();
        }

        autosize() {
            this.input.style.height = 'auto';
            this.input.style.height = Math.min(this.input.scrollHeight, 140) + 'px';
            if (this.counter) this.counter.textContent = this.input.value.length + '/' + MAX;
        }

        setContext(ctx) {
            this.context = ctx && ctx.codigo ? ctx : null;
            if (!this.ctxBox) return;
            this.ctxBox.hidden = !this.context;
            if (this.context) {
                this.ctxBox.querySelector('[data-cp-ctx]').innerHTML = '<i class="bi bi-pin-angle"></i> Analizando <strong class="font-mono">' + esc(this.context.codigo) + '</strong>' + (this.context.titulo ? ' · ' + esc(this.context.titulo) : '');
            }
            if (!this.convId) this.welcome();
        }

        reset() {
            this.convId = null;
            this.opts.onConversation?.(null);
            this.welcome();
            this.input.focus();
        }

        welcome() {
            const sug = this.context
                ? ['¿Cuál es su historial?', '¿Qué riesgos tiene?', 'Resume sus avances', 'Muéstrame su detalle', '¿Tiene evidencias?']
                : UI.sugerencias || [];
            this.list.innerHTML = '<div class="cp-welcome"><span class="logo-mark"><i class="bi bi-stars"></i></span>'
                + '<h2>' + (this.context ? 'Analicemos ' + esc(this.context.codigo) : '¿En qué te ayudo con ' + esc(UI.proyecto || 'el proyecto') + '?') + '</h2>'
                + '<p>Respondo solo con datos reales de BOSSIFY: requerimientos, avances, riesgos, evidencias y despliegues.</p>'
                + '<div class="cp-suggest">' + sug.map(s => '<button type="button" data-cp-suggest="' + esc(s) + '"><i class="bi bi-arrow-return-right"></i>' + esc(s) + '</button>').join('') + '</div></div>';
        }

        async load(id) {
            this.convId = id;
            this.list.innerHTML = '';
            this.typing(true);
            try {
                const data = await apiFetch(API + '?accion=mensajes&id=' + encodeURIComponent(id));
                this.typing(false);
                this.list.innerHTML = '';
                data.mensajes.forEach(m => this.render(m));
                if (!data.mensajes.length) this.welcome();
                this.opts.onConversation?.(data.conversacion);
                this.scroll();
            } catch (e) {
                this.typing(false);
                this.convId = null;
                this.welcome();
                this.opts.onConversation?.(null);
            }
        }

        async send(text) {
            text = (text || '').trim();
            if (!text || this.busy) return;
            if (text.length > MAX) { alert('Máximo ' + MAX + ' caracteres.'); return; }
            this.busy = true;
            this.form.querySelector('button').disabled = true;
            if (!this.convId) this.list.innerHTML = '';
            this.render({ rol: 'usuario', contenido: text });
            this.input.value = '';
            this.autosize();
            this.typing(true);
            try {
                const data = await apiFetch(API, {
                    accion: 'preguntar', mensaje: text, conversacion_id: this.convId,
                    contexto: this.context ? this.context.codigo : null,
                });
                this.typing(false);
                const nueva = !this.convId;
                this.convId = data.conversacion.id;
                this.render(data.mensaje);
                this.opts.onConversation?.(data.conversacion, nueva);
            } catch (e) {
                this.typing(false);
                this.render({ rol: 'asistente', contenido: e.message || 'No pude responder.', error: true });
            } finally {
                this.busy = false;
                this.form.querySelector('button').disabled = false;
                this.scroll();
                this.input.focus();
            }
        }

        typing(on) {
            this.list.querySelector('.cp-typing-row')?.remove();
            if (on) {
                this.list.insertAdjacentHTML('beforeend', '<div class="cp-row bot cp-typing-row" aria-label="BOSS Copilot está escribiendo"><span class="cp-bot-avatar"><i class="bi bi-stars"></i></span><div class="cp-bubble cp-typing"><span></span><span></span><span></span></div></div>');
                this.scroll();
            }
        }

        render(m) {
            if (m.rol === 'usuario') {
                this.list.insertAdjacentHTML('beforeend', '<div class="cp-row user"><div class="cp-bubble">' + esc(m.contenido).replace(/\n/g, '<br>') + '</div></div>');
                this.scroll();
                return;
            }
            const ref = m.referencias || {};
            const reqs = ref.requerimientos || [];
            const ids = {};
            reqs.forEach(r => { ids[r.codigo] = r.id; });

            let html = '<div class="cp-row bot"><span class="cp-bot-avatar"><i class="bi bi-stars"></i></span><div class="cp-body">';
            html += '<div class="cp-bubble"' + (m.error ? ' style="border-color:color-mix(in srgb,var(--c-danger) 40%,transparent)"' : '') + '>'
                + (m.error ? '<i class="bi bi-exclamation-circle text-danger me-1"></i>' + esc(m.contenido) : markdown(m.contenido, ids)) + '</div>';

            if (reqs.length) {
                html += '<details class="cp-results"' + (reqs.length <= 6 ? ' open' : '') + '><summary><i class="bi bi-kanban"></i>' + reqs.length + ' requerimiento' + (reqs.length === 1 ? '' : 's') + ' en la respuesta<i class="bi bi-chevron-down"></i></summary>'
                    + '<div class="table-responsive"><table><tbody>' + reqs.map(r =>
                        '<tr><td class="text-nowrap"><a class="font-mono fw-semibold" href="' + esc(reqUrl(r.id)) + '">' + esc(r.codigo) + '</a></td>'
                        + '<td class="cp-r-title" title="' + esc(r.titulo) + '">' + esc(r.titulo) + '</td>'
                        + '<td>' + chip('estados', r.estado) + '</td>'
                        + '<td>' + chip('prioridades', r.prioridad) + '</td>'
                        + '<td>' + progress(r.avance) + '</td>'
                        + '<td class="text-nowrap small text-muted">' + (r.vencido ? '<span class="chip" style="--tone:var(--c-danger)"><i class="bi bi-calendar-x"></i>Vencido</span>' : esc(r.fecha_objetivo ? r.fecha_objetivo.split('-').reverse().join('/') : '')) + '</td></tr>'
                    ).join('') + '</tbody></table></div></details>';
            }

            const meta = [];
            (ref.herramientas || []).forEach(h => {
                meta.push('<span class="chip cp-tool" style="--tone:var(--c-' + (h.ok ? 'brand' : 'danger') + ')" title="' + esc(h.resumen) + '"><i class="bi ' + esc(h.icono || 'bi-tools') + '"></i>' + esc(h.etiqueta || h.nombre) + '</span>');
            });
            if (ref.modo === 'offline') meta.push('<span class="cp-notice" title="' + esc(ref.aviso || '') + '"><i class="bi bi-wifi-off"></i>Modo sin conexión</span>');
            if ((ref.codigos_no_verificados || []).length) meta.push('<span class="cp-notice" title="Estos códigos no salieron de ninguna consulta"><i class="bi bi-exclamation-triangle"></i>No verificado: ' + esc(ref.codigos_no_verificados.join(', ')) + '</span>');
            if (m.fecha_envio || !m.error) meta.push('<span>' + esc(fmtTime(m.fecha_envio)) + '</span>');
            html += '<div class="cp-meta">' + meta.join('') + '</div></div></div>';

            this.list.insertAdjacentHTML('beforeend', html);
            this.scroll();
        }

        scroll() {
            this.list.scrollTop = this.list.scrollHeight;
        }
    }

    async function estado(el) {
        if (!el) return;
        try {
            const s = await apiFetch(API + '?accion=estado');
            el.innerHTML = s.en_linea
                ? '<span class="dot" style="--tone:var(--c-success)"></span>Groq · ' + esc(s.modelo)
                : '<span class="dot" style="--tone:var(--c-warning)"></span>Modo sin conexión';
        } catch (_) { el.textContent = ''; }
    }

    // ------------------------------------------------------------ panel lateral (todas las páginas)
    const panelEl = document.getElementById('copilotOffcanvas');
    let panelChat = null;
    if (panelEl) {
        panelChat = new CopilotChat(panelEl, {
            onConversation: (c) => {
                if (c) sessionStorage.setItem('bossify-cp-conv', c.id); else sessionStorage.removeItem('bossify-cp-conv');
                const link = panelEl.querySelector('[data-cp-full]');
                if (link) link.href = window.BOSSIFY.baseUrl + '/modules/copilot/index.php' + (c ? '?c=' + c.id : '');
            },
        });
        const saved = sessionStorage.getItem('bossify-cp-conv');
        let loaded = false;
        panelEl.addEventListener('show.bs.offcanvas', () => {
            if (!loaded && saved && !panelChat.context) { loaded = true; panelChat.load(saved); }
            estado(panelEl.querySelector('[data-cp-status]'));
        });
        panelEl.addEventListener('shown.bs.offcanvas', () => panelChat.input.focus());
        panelEl.querySelector('[data-cp-new]')?.addEventListener('click', () => { panelChat.setContext(null); panelChat.reset(); });
    }

    /** API pública: BossCopilot.open({ codigo: 'REQ-004', titulo: '...', pregunta: '...' }) */
    window.BossCopilot = {
        open(opts = {}) {
            if (!panelEl || !window.bootstrap) return;
            if (opts.codigo) {
                // Contexto nuevo → conversación nueva centrada en ese requerimiento
                panelChat.convId = null;
                panelChat.setContext({ codigo: opts.codigo, titulo: opts.titulo || '' });
                sessionStorage.removeItem('bossify-cp-conv');
            }
            bootstrap.Offcanvas.getOrCreateInstance(panelEl).show();
            if (opts.pregunta) panelChat.send(opts.pregunta);
        },
    };
    // Enlace directo: cualquier URL con #copilot abre el panel
    if (panelEl && location.hash === '#copilot') {
        window.addEventListener('load', () => window.BossCopilot.open());
    }

    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-copilot-open]');
        if (!b) return;
        e.preventDefault();
        window.BossCopilot.open({ codigo: b.dataset.copilotCtx || null, titulo: b.dataset.copilotTitle || '', pregunta: b.dataset.copilotAsk || '' });
    });

    // ------------------------------------------------------------ página completa
    const page = document.getElementById('copilotPage');
    if (page) {
        const convsEl = page.querySelector('.cp-convs');
        const titleEl = page.querySelector('[data-cp-title]');
        const chat = new CopilotChat(page.querySelector('.cp-main'), {
            onConversation: (c, nueva) => {
                titleEl.textContent = c ? c.titulo : 'Nueva conversación';
                const url = new URL(location.href);
                if (c) url.searchParams.set('c', c.id); else url.searchParams.delete('c');
                history.replaceState(null, '', url);
                if (nueva || !c) loadConvs(); else markActive(c.id);
            },
        });

        function markActive(id) {
            convsEl.querySelectorAll('.cp-conv').forEach(b => b.classList.toggle('active', String(b.dataset.id) === String(id)));
        }
        async function loadConvs() {
            try {
                const data = await apiFetch(API + '?accion=conversaciones');
                convsEl.innerHTML = data.conversaciones.length
                    ? data.conversaciones.map(c => '<div class="cp-conv" data-id="' + c.id + '" role="button" tabindex="0"><i class="bi bi-chat-left-text"></i><span class="cp-conv-title" title="' + esc(c.titulo) + '">' + esc(c.titulo || 'Conversación') + '</span>'
                        + '<span class="cp-conv-time">' + esc(new Date(String(c.actualizada_en).replace(' ', 'T')).toLocaleDateString('es-PE', { day: '2-digit', month: 'short' })) + '</span>'
                        + '<button type="button" class="btn btn-sm cp-conv-del" title="Archivar conversación" aria-label="Archivar conversación"><i class="bi bi-archive"></i></button></div>').join('')
                    : '<div class="text-center text-subtle fs-sm p-4">Aún no tienes conversaciones.</div>';
                markActive(chat.convId);
            } catch (_) {}
        }
        convsEl.addEventListener('click', async (e) => {
            const item = e.target.closest('.cp-conv');
            if (!item) return;
            if (e.target.closest('.cp-conv-del')) {
                if (!confirm('¿Archivar esta conversación? Se conserva en el historial, pero ya no aparecerá en la lista.')) return;
                await apiFetch(API, { accion: 'cerrar', conversacion_id: Number(item.dataset.id) }).catch(err => alert(err.message));
                if (String(chat.convId) === item.dataset.id) chat.reset(); else loadConvs();
                return;
            }
            chat.load(item.dataset.id);
        });
        convsEl.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.target.closest('.cp-conv')?.click(); });
        page.querySelector('[data-cp-new]').addEventListener('click', () => { chat.setContext(null); chat.reset(); });

        const params = new URLSearchParams(location.search);
        if (page.dataset.ctxCodigo) chat.setContext({ codigo: page.dataset.ctxCodigo, titulo: page.dataset.ctxTitulo || '' });
        if (params.get('c')) chat.load(params.get('c'));
        loadConvs();
        estado(page.querySelector('[data-cp-status]'));
        if (params.get('q')) chat.send(params.get('q'));
    }
})();
