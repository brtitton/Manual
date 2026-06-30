/**
 * Sistema de Toast Centralizado — GLPI
 * Mensagem aparece no centro da tela, usando o tema de cores do usuário.
 *
 * - success → var(--custom-gradient) (cor escolhida pelo usuário — gradient)
 * - info    → var(--custom-primary)  (cor escolhida pelo usuário — sólida, diferencia do success)
 * - error   → vermelho semântico (#ef4444)
 * - warning → âmbar semântico (#f59e0b)
 */
(function () {
    'use strict';

    var TOAST_CLASS = 'glpi-toast';

    function backgroundFor(type) {
        switch (type) {
            case 'error':
                return '#ef4444';
            case 'warning':
                return '#f59e0b';
            case 'info':
                // Tema do usuário (cor sólida) — diferencia visualmente do success (gradient)
                return 'var(--custom-primary, #2f86d3)';
            case 'success':
            default:
                // Tema do usuário (cai pro verde se var não carregada)
                return 'var(--custom-gradient, linear-gradient(135deg,#10b981 0%,#059669 100%))';
        }
    }

    function iconFor(type) {
        switch (type) {
            case 'error':   return 'error';
            case 'warning': return 'warning';
            case 'info':    return 'info';
            case 'success':
            default:        return 'check_circle';
        }
    }

    // showToast(msg, type, duration?) — duration em ms (override do default por tipo)
    window.showToast = function (message, type, duration) {
        type = type || 'success';

        // Remove toast anterior
        var old = document.querySelector('.' + TOAST_CLASS);
        if (old) old.remove();

        var toast = document.createElement('div');
        toast.className = TOAST_CLASS + ' toast-' + type;
        toast.innerHTML =
            '<span class="material-icons" aria-hidden="true">' + iconFor(type) + '</span>' +
            '<span class="glpi-toast-msg"></span>';
        toast.querySelector('.glpi-toast-msg').textContent = String(message);

        // Toast centralizado na tela, inclusive na pagina de login.
        var posTop  = '50%';
        var baseT   = 'translate(-50%,-50%)';

        toast.style.cssText = [
            'position:fixed',
            'top:' + posTop,
            'left:50%',
            'transform:' + baseT + ' scale(0.8)',
            'background:' + backgroundFor(type),
            'color:#fff',
            'padding:20px 32px',
            'border-radius:10px',
            'box-shadow:0 12px 32px rgba(0,0,0,.28)',
            'display:flex',
            'align-items:center',
            'gap:12px',
            'z-index:30000',
            'opacity:0',
            'transition:opacity .25s ease, transform .25s ease',
            'min-width:360px',
            'max-width:min(620px, calc(100vw - 32px))',
            'font-size:15px',
            'font-weight:600',
            'letter-spacing:.01em',
            'pointer-events:auto'
        ].join(';');

        document.body.appendChild(toast);

        // Entrada
        requestAnimationFrame(function () {
            toast.style.transform = baseT + ' scale(1)';
            toast.style.opacity   = '1';
        });

        // Saída automática — duração por tipo (override via 3º argumento)
        var defaults = { error: 8000, warning: 6000, info: 6000, success: 4000 };
        var hold = (typeof duration === 'number' && duration > 0)
            ? duration
            : (defaults[type] || 4000);
        setTimeout(function () {
            toast.style.transform = baseT + ' scale(0.85)';
            toast.style.opacity   = '0';
            setTimeout(function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 300);
        }, hold);
    };
})();
