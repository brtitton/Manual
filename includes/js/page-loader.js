/**
 * page-loader.js — indicador global de carregamento + loading state de botões.
 *
 * Barra + chip "Aguarde..." automaticamente em:
 *   - Navegação por links (click em <a href>)
 *   - Submissão de formulários
 *   - Fetch/XHR que demorem mais de 400ms (threshold anti-flicker)
 *
 * Loading state de botões:
 *   - Auto: <button data-loading-label="Salvando..."> — ativa no click
 *   - Manual: var restore = window.btnLoading(btn, 'Salvando...'); ... restore();
 *
 * Injeta o próprio CSS — sem dependências externas.
 */
(function () {
    'use strict';

    /* ── Estilos ── */
    var style = document.createElement('style');
    style.textContent = [
        '#glpi-loader-bar{',
            'position:fixed;top:0;left:0;width:100%;height:3px;z-index:2147483647;',
            'display:none;pointer-events:none;',
            'background:linear-gradient(90deg,#16a34a 0%,#22c55e 40%,#4ade80 60%,#16a34a 100%);',
            'background-size:250% 100%;',
            'animation:glpi-bar-slide 1.4s linear infinite;',
        '}',
        '#glpi-loader-chip{',
            'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%) scale(.92);opacity:0;',
            'background:rgba(15,23,42,.92);color:#fff;backdrop-filter:blur(8px);',
            'padding:14px 32px;border-radius:14px;font-size:16px;font-weight:600;',
            'letter-spacing:.3px;z-index:2147483647;pointer-events:none;',
            'box-shadow:0 14px 40px rgba(0,0,0,.36);',
            'transition:transform .2s cubic-bezier(.34,1.56,.64,1),opacity .18s ease;',
            'font-family:var(--custom-font-family,system-ui,sans-serif);',
        '}',
        '#glpi-loader-chip.visible{transform:translate(-50%,-50%) scale(1);opacity:1;}',
        '@keyframes glpi-bar-slide{',
            '0%{background-position:250% 0}',
            '100%{background-position:-250% 0}',
        '}',
        /* Botão em loading state */
        '.glpi-btn-loading{pointer-events:none!important;opacity:.82!important;position:relative;}',
        '.glpi-btn-spinner{',
            'display:inline-block;width:13px;height:13px;',
            'border:2px solid rgba(255,255,255,.35);border-top-color:currentColor;',
            'border-radius:50%;animation:glpi-spin .7s linear infinite;',
            'vertical-align:middle;margin-right:6px;flex-shrink:0;',
        '}',
        '@keyframes glpi-spin{to{transform:rotate(360deg)}}',
    ].join('');
    document.head.appendChild(style);

    /* ── Elementos ── */
    var bar  = document.createElement('div'); bar.id  = 'glpi-loader-bar';
    var chip = document.createElement('div'); chip.id = 'glpi-loader-chip';
    chip.textContent = 'Aguarde...';

    function mount() {
        document.body.appendChild(bar);
        document.body.appendChild(chip);
    }
    if (document.body) { mount(); }
    else { document.addEventListener('DOMContentLoaded', mount); }

    /* ── Contador de operações pendentes ── */
    var _pending = 0;
    var _chipTimer = null;
    var _maxTimer = null;

    function show() {
        bar.style.display = 'block';
        clearTimeout(_chipTimer);
        _chipTimer = setTimeout(function () { chip.classList.add('visible'); }, 80);
        // Watchdog: nunca deixa o loader preso (fetch que nunca resolve,
        // navegação/submit interceptados por JS sem done()). Libera após 15s.
        clearTimeout(_maxTimer);
        _maxTimer = setTimeout(forceHide, 15000);
    }

    function hide() {
        bar.style.display = 'none';
        chip.classList.remove('visible');
        clearTimeout(_chipTimer);
        clearTimeout(_maxTimer);
    }

    function forceHide() {
        _pending = 0;
        hide();
    }

    function start(label) {
        _pending++;
        if (label) chip.textContent = label;
        else chip.textContent = 'Aguarde...';
        if (_pending === 1) show();
    }

    function done() {
        _pending = Math.max(0, _pending - 1);
        if (_pending === 0) hide();
    }

    /* ── Navegação por links ── */
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a) return;
        var href = a.getAttribute('href') || '';
        if (
            !href ||
            href.charAt(0) === '#' ||
            href.indexOf('javascript') === 0 ||
            a.getAttribute('target') === '_blank' ||
            e.ctrlKey || e.metaKey || e.shiftKey || e.altKey ||
            a.hasAttribute('data-no-loader')
        ) return;
        // Decide no próximo tick: se o app interceptou o link (preventDefault),
        // NÃO há navegação — não mostra o loader (evita "Carregando..." preso).
        setTimeout(function () {
            if (e.defaultPrevented) return;
            start('Carregando...');
        }, 0);
    }, true);

    /* ── Submissão de formulários ── */
    document.addEventListener('submit', function (e) {
        // Aguarda o handler da app (bubble) p/ saber se é form AJAX (preventDefault).
        // Sem isso o "Processando..." fica preso em formulários que não navegam.
        setTimeout(function () {
            if (e.defaultPrevented) return;
            start('Processando...');
        }, 0);
    }, true);

    /* ── Interceptor de fetch (threshold 400ms anti-flicker) ── */
    var _origFetch = window.fetch;
    window.fetch = function () {
        var timer = null;
        var started = false;
        timer = setTimeout(function () {
            started = true;
            start();
        }, 400);
        return _origFetch.apply(this, arguments).finally(function () {
            clearTimeout(timer);
            if (started) done();
        });
    };

    /* ── Interceptor de XHR (legado) ── */
    var _origOpen = XMLHttpRequest.prototype.open;
    var _origSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function () {
        this._glpiTimer = null;
        this._glpiStarted = false;
        return _origOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        var xhr = this;
        xhr._glpiTimer = setTimeout(function () {
            xhr._glpiStarted = true;
            start();
        }, 400);
        function finish() {
            clearTimeout(xhr._glpiTimer);
            if (xhr._glpiStarted) { xhr._glpiStarted = false; done(); }
        }
        xhr.addEventListener('loadend', finish);
        return _origSend.apply(this, arguments);
    };

    /* ── Hide ao restaurar via histórico (bfcache) ── */
    window.addEventListener('pageshow', hide);

    /* ── Loading state de botões ── */

    /**
     * Coloca um botão em estado de carregamento.
     * Retorna uma função que restaura o estado original ao ser chamada.
     *
     * @param {HTMLElement} btn
     * @param {string}      [label]  texto a exibir (padrão: mantém o texto original)
     * @returns {Function}  restore()
     */
    function btnLoading(btn, label) {
        if (!btn || btn._glpiLoading) return function () {};
        btn._glpiLoading   = true;
        btn._glpiOrigHtml  = btn.innerHTML;
        btn._glpiOrigDis   = btn.disabled;
        btn.disabled       = true;
        btn.classList.add('glpi-btn-loading');
        var spinner = '<span class="glpi-btn-spinner" aria-hidden="true"></span>';
        btn.innerHTML = spinner + (label || btn.textContent.trim() || 'Aguarde...');
        return function restore() {
            btn.disabled  = btn._glpiOrigDis;
            btn.innerHTML = btn._glpiOrigHtml;
            btn.classList.remove('glpi-btn-loading');
            btn._glpiLoading = false;
        };
    }

    function btnReset(btn) {
        if (btn && btn._glpiLoading) {
            btn.disabled  = btn._glpiOrigDis;
            btn.innerHTML = btn._glpiOrigHtml;
            btn.classList.remove('glpi-btn-loading');
            btn._glpiLoading = false;
        }
    }

    /* Auto-loading em botões com data-loading-label */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-loading-label]');
        if (!btn || btn._glpiLoading) return;
        var label = btn.getAttribute('data-loading-label') || 'Aguarde...';
        btnLoading(btn, label);
        /* Restaura automaticamente após 12s como fallback de segurança */
        setTimeout(function () { btnReset(btn); }, 12000);
    }, true);

    /* ── API pública ── */
    window.glpiLoader = { start: start, done: done };
    window.btnLoading = btnLoading;
    window.btnReset   = btnReset;
})();
