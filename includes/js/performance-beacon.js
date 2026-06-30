/**
 * Performance Beacon — coleta métricas reais do browser e envia ao servidor.
 *
 * Métricas coletadas:
 *   FCP (First Contentful Paint) — primeira renderização visual
 *   LCP (Largest Contentful Paint) — maior elemento renderizado
 *   TTI (Time To Interactive) — aproximação por DOMContentLoaded
 *   Load total — load event completo
 *
 * Envia 2s após o load, usando sendBeacon (não-bloqueante).
 */
(function () {
    'use strict';
    if (!window.performance || !window.performance.getEntriesByType) return;

    var metrics = { url: location.pathname };

    // FCP via PerformanceObserver
    try {
        var po = new PerformanceObserver(function (list) {
            list.getEntries().forEach(function (e) {
                if (e.name === 'first-contentful-paint') metrics.fcp = Math.round(e.startTime);
            });
        });
        po.observe({ type: 'paint', buffered: true });
    } catch (e) {}

    // LCP
    try {
        var poLcp = new PerformanceObserver(function (list) {
            var entries = list.getEntries();
            if (entries.length) metrics.lcp = Math.round(entries[entries.length - 1].startTime);
        });
        poLcp.observe({ type: 'largest-contentful-paint', buffered: true });
    } catch (e) {}

    // Load + TTI (aproximação)
    window.addEventListener('load', function () {
        setTimeout(function () {
            var nav = performance.getEntriesByType('navigation')[0];
            if (nav) {
                metrics.load = Math.round(nav.loadEventEnd);
                metrics.tti  = Math.round(nav.domContentLoadedEventEnd);
            }
            send();
        }, 1500);
    });

    function send() {
        try {
            var data = JSON.stringify(metrics);
            var url  = '/glpi/includes/api/admin/performance_metrics.php?action=rum';
            // Adapta para o basePath do projeto se diferente
            if (location.pathname.indexOf('/glpi/') === -1) {
                url = '/includes/api/admin/performance_metrics.php?action=rum';
            }
            if (navigator.sendBeacon) {
                navigator.sendBeacon(url, new Blob([data], { type: 'application/json' }));
            } else {
                fetch(url, { method: 'POST', body: data, credentials: 'same-origin', keepalive: true });
            }
        } catch (e) {}
    }
})();
