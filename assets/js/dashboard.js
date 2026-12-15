// =====================================================================
// BOSSIFY · Gráficos del dashboard (Chart.js 4)
// Los colores se leen de los tokens CSS (--c-estado-*, --c-prioridad-*),
// así coinciden con chips, barras y mapa de calor, en tema claro y oscuro.
// =====================================================================
(function () {
    const data = JSON.parse(document.getElementById('dashboardData').textContent);
    let charts = [];

    function alpha(hex, a) {
        const h = hex.replace('#', '');
        const n = parseInt(h.length === 3 ? h.split('').map(c => c + c).join('') : h, 16);
        return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
    }

    function build() {
        charts.forEach(c => c.destroy());
        charts = [];

        const text = cssVar('--text-muted');
        const grid = cssVar('--border');
        const surface = cssVar('--surface');
        const brand = cssVar('--c-brand');
        const accent = cssVar('--c-accent');
        const success = cssVar('--c-success');

        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
        Chart.defaults.font.size = 12;
        Chart.defaults.color = text;
        Chart.defaults.borderColor = grid;
        const tooltip = {
            backgroundColor: cssVar('--surface-3'), titleColor: cssVar('--text'), bodyColor: cssVar('--text-muted'),
            borderColor: cssVar('--border-strong'), borderWidth: 1, padding: 10, cornerRadius: 8, boxPadding: 4,
        };

        // --- Línea: avances últimos 14 días ---
        const ctxA = document.getElementById('chartAvances');
        if (ctxA) {
            const g = ctxA.getContext('2d').createLinearGradient(0, 0, 0, 240);
            g.addColorStop(0, alpha(brand, .35));
            g.addColorStop(1, alpha(brand, 0));
            charts.push(new Chart(ctxA, {
                type: 'line',
                data: {
                    labels: data.avances.labels,
                    datasets: [
                        {
                            label: 'Avances registrados', data: data.avances.n, yAxisID: 'y',
                            borderColor: brand, backgroundColor: g, fill: true, cubicInterpolationMode: 'monotone', borderWidth: 2.5,
                            pointRadius: 3, pointHoverRadius: 6, pointBackgroundColor: surface, pointBorderColor: brand, pointBorderWidth: 2,
                        },
                        {
                            label: 'Puntos de % ganados', data: data.avances.puntos, yAxisID: 'y2',
                            borderColor: accent, borderDash: [5, 4], borderWidth: 2, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 5, fill: false,
                        },
                    ],
                },
                options: {
                    maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8 } }, tooltip },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: grid }, border: { display: false }, title: { display: true, text: 'avances' } },
                        y2: { beginAtZero: true, position: 'right', grid: { display: false }, border: { display: false }, ticks: { callback: v => v + '%' }, title: { display: true, text: '% ganado' } },
                    },
                },
            }));
        }

        // --- Dona: por estado ---
        const ctxE = document.getElementById('chartEstados');
        if (ctxE) {
            charts.push(new Chart(ctxE, {
                type: 'doughnut',
                data: {
                    labels: data.estados.labels,
                    datasets: [{
                        data: data.estados.values,
                        backgroundColor: data.estados.tokens.map(cssVar),
                        borderColor: surface, borderWidth: 3, hoverOffset: 6, borderRadius: 4,
                    }],
                },
                options: { maintainAspectRatio: false, cutout: '72%', plugins: { legend: { display: false }, tooltip } },
            }));
        }

        // --- Barras: por prioridad (total vs terminados) ---
        const ctxP = document.getElementById('chartPrioridades');
        if (ctxP) {
            const colors = data.prioridades.tokens.map(cssVar);
            charts.push(new Chart(ctxP, {
                type: 'bar',
                data: {
                    labels: data.prioridades.labels,
                    datasets: [
                        { label: 'Total', data: data.prioridades.total, backgroundColor: colors.map(c => alpha(c, .85)), borderRadius: 6, maxBarThickness: 26 },
                        { label: 'Terminados', data: data.prioridades.terminados, backgroundColor: alpha(success, .9), borderRadius: 6, maxBarThickness: 26 },
                    ],
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: grid }, border: { display: false } },
                    },
                },
            }));
        }
    }

    build();
    document.addEventListener('bossify:theme', build);
})();
