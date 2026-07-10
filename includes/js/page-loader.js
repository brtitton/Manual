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
            /* Canto superior direito — centralizado colidia com modais e com o
               toast (ambos tambem centralizados), ficando um sobre o outro. */
            'position:fixed;top:16px;right:16px;',
            'transform:translateY(-12px);',
            'background:rgba(255,255,255,.92);color:#475569;',
            'backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);',
            'padding:12px 22px;border-radius:24px;font-size:13px;font-weight:600;',
            'letter-spacing:.3px;z-index:2147483647;pointer-events:none;',
            'box-shadow:0 8px 32px rgba(15,23,42,.12),0 2px 8px rgba(15,23,42,.06);',
            'border:1px solid rgba(148,163,184,.22);',
            'transition:transform .25s cubic-bezier(.34,1.56,.64,1),opacity .2s ease;',
            'opacity:0;font-family:var(--custom-font-family,system-ui,sans-serif);',
        '}',
        'html[data-theme="dark"] #glpi-loader-chip{',
            'background:rgba(30,41,59,.9);color:#e2e8f0;',
            'border-color:rgba(148,163,184,.14);',
            'box-shadow:0 8px 32px rgba(0,0,0,.35),0 2px 8px rgba(0,0,0,.2);',
        '}',
        '#glpi-loader-chip.visible{transform:translateY(0);opacity:1;}',
        '.glpi-loader-spinner{',
            'display:inline-block;width:14px;height:14px;',
            'border:2px solid rgba(100,116,139,.22);border-top-color:currentColor;',
            'border-radius:50%;animation:glpi-spin .8s linear infinite;',
            'vertical-align:middle;margin-right:8px;',
        '}',
        'html[data-theme="dark"] .glpi-loader-spinner{',
            'border-color:rgba(226,232,240,.18);border-top-color:currentColor;',
        '}',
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
    chip.innerHTML = '<span class="glpi-loader-spinner" aria-hidden="true"></span><span class="glpi-loader-label">Aguarde...</span>';
    var chipLabel = chip.querySelector('.glpi-loader-label');

    function mount() {
        document.body.appendChild(bar);
        document.body.appendChild(chip);
    }
    if (document.body) { mount(); }
    else { document.addEventListener('DOMContentLoaded', mount); }

    /* ── Contador de operações pendentes ── */
    var _pending = 0;
    var _chipTimer = null;

    function show() {
        bar.style.display = 'block';
        clearTimeout(_chipTimer);
        _chipTimer = setTimeout(function () { chip.classList.add('visible'); }, 80);
    }

    function hide() {
        bar.style.display = 'none';
        chip.classList.remove('visible');
        clearTimeout(_chipTimer);
    }

    function start(label) {
        _pending++;
        if (chipLabel) chipLabel.textContent = label || 'Aguarde...';
        if (_pending === 1) show();
    }

    function done() {
        _pending = Math.max(0, _pending - 1);
        if (_pending === 0) hide();
    }

    /* ── Navegação por links ──
       Checar e.defaultPrevented aqui, em capture-phase (no document, a raiz),
       roda ANTES de qualquer handler de bubble-phase no próprio link/form —
       que é o padrão mais comum para intercepts JS (SPA, modal, fetch com
       preventDefault). Resultado: essa checagem nunca via o preventDefault()
       chamado depois, e o loader ficava "Carregando.../Processando..." visível
       até o fallback de 8s mesmo sem navegação real. Adiar a decisão com
       setTimeout(0) deixa TODOS os handlers do clique/submit (capture, target,
       bubble) rodarem antes de checar o estado final de defaultPrevented. */
    var _navTimer = null;
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a) return;
        var href = a.getAttribute('href') || '';
        if (
            !href ||
            href.charAt(0) === '#' ||
            href.indexOf('javascript') === 0 ||
            a.getAttribute('target') === '_blank' ||
            a.hasAttribute('download') ||          // download não descarrega a página
            e.ctrlKey || e.metaKey || e.shiftKey || e.altKey ||
            a.hasAttribute('data-no-loader')
        ) return;
        setTimeout(function () {
            if (e.defaultPrevented) return;        // link tratado por JS (toggle/SPA)
            start('Carregando...');
            // A página descarrega → loader some com a navegação.
            // Fallback: se NÃO descarregar (download inesperado, erro, SPA), libera o
            // loader para não travar a tela nem poluir o contador _pending.
            clearTimeout(_navTimer);
            _navTimer = setTimeout(done, 8000);
        }, 0);
    }, true);

    /* ── Submissão de formulários ── */
    var _submitTimer = null;
    document.addEventListener('submit', function (e) {
        if (e.target.hasAttribute('data-no-loader')) return;
        setTimeout(function () {
            if (e.defaultPrevented) return;
            start('Processando...');
            // Fallback: formulários AJAX (preventDefault no bubble) não descarregam a
            // página — libera o loader para não travar a tela.
            clearTimeout(_submitTimer);
            _submitTimer = setTimeout(done, 8000);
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
