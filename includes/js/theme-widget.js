/**
 * Widget inferior de tema e acessibilidade.
 * Mantido no canto inferior; o ícone superior/lateral antigo fica desativado em theme.js.
 *
 * Agora sincroniza as preferências com o banco (user_preferences) para que o tema
 * escolhido persista entre dispositivos e reinicializações do navegador.
 */

(function() {
    'use strict';

    const STORAGE_KEYS = {
        theme: 'glpi-theme',
        a11y: 'glpi-a11y-mode'
    };

    function getBaseUrl() {
        if (typeof window.GLPI_BASE_URL !== 'undefined' && window.GLPI_BASE_URL) {
            return window.GLPI_BASE_URL.replace(/\/$/, '') + '/';
        }
        return '';
    }

    function getCsrfToken() {
        if (typeof window.GLPI_CSRF_TOKEN !== 'undefined' && window.GLPI_CSRF_TOKEN) {
            return window.GLPI_CSRF_TOKEN;
        }
        return '';
    }

    function savePreference(key, value) {
        var token = getCsrfToken();
        if (!token) {
            return;
        }

        var payload = {
            csrf_token: token,
            preferences: {}
        };
        payload.preferences[key] = value;

        fetch(getBaseUrl() + 'includes/api/preferences/save_preferences.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        }).then(function(response) {
            return response.json().catch(function() { return null; });
        }).then(function(data) {
            if (data && data.success) {
                // sincroniza sessão local (se houver)
                if (typeof window.GLPI_USER_PREFS === 'object') {
                    window.GLPI_USER_PREFS[key] = value;
                }
            }
        }).catch(function(err) {
            // Falha silenciosa: o estado local ainda está aplicado na tela.
            if (window.console && window.console.warn) {
                window.console.warn('Falha ao salvar preferência ' + key + ':', err);
            }
        });
    }

    function createWidget() {
        if (document.getElementById('themeWidget')) return;

        const widget = document.createElement('div');
        widget.id = 'themeWidget';
        widget.className = 'theme-widget';

        const currentTheme = localStorage.getItem(STORAGE_KEYS.theme) || 'light';
        const currentA11y = localStorage.getItem(STORAGE_KEYS.a11y) || '';

        const themeButton = document.createElement('button');
        themeButton.type = 'button';
        themeButton.className = 'theme-widget-button theme-toggle-widget';
        themeButton.setAttribute('data-tooltip', currentTheme === 'dark' ? 'Modo Claro' : 'Modo Escuro');
        themeButton.setAttribute('aria-label', 'Alternar tema');
        themeButton.innerHTML = `
            <span class="material-icons">${currentTheme === 'dark' ? 'light_mode' : 'dark_mode'}</span>
        `;

        const a11yButton = document.createElement('button');
        a11yButton.type = 'button';
        a11yButton.className = 'theme-widget-button accessibility-toggle-widget' + (currentA11y ? ' active' : '');
        a11yButton.setAttribute('data-tooltip', currentA11y ? 'Desativar Alto Contraste' : 'Ativar Alto Contraste');
        a11yButton.setAttribute('aria-label', 'Alternar acessibilidade');
        a11yButton.innerHTML = `
            <span class="material-icons">accessibility_new</span>
        `;

        widget.appendChild(themeButton);
        widget.appendChild(a11yButton);
        document.body.appendChild(widget);

        themeButton.addEventListener('click', toggleTheme);
        a11yButton.addEventListener('click', toggleAccessibility);
    }

    function toggleTheme() {
        const currentTheme = localStorage.getItem(STORAGE_KEYS.theme) || 'light';
        const newTheme = currentTheme === 'light' ? 'dark' : 'light';

        // Salvar
        localStorage.setItem(STORAGE_KEYS.theme, newTheme);

        // Aplicar
        document.documentElement.setAttribute('data-theme', newTheme);

        // Atualizar botão
        const button = document.querySelector('.theme-toggle-widget');
        if (button) {
            const icon = button.querySelector('.material-icons');
            icon.textContent = newTheme === 'dark' ? 'light_mode' : 'dark_mode';
            button.setAttribute('data-tooltip', newTheme === 'dark' ? 'Modo Claro' : 'Modo Escuro');
        }

        // Persistir no servidor
        savePreference('theme', newTheme);

        // Vibração (se disponível)
        if ('vibrate' in navigator) {
            navigator.vibrate(30);
        }
    }

    function toggleAccessibility() {
        const currentA11y = localStorage.getItem(STORAGE_KEYS.a11y) || '';
        const newA11y = currentA11y ? '' : 'high-contrast';

        // Salvar
        localStorage.setItem(STORAGE_KEYS.a11y, newA11y);

        // Aplicar
        document.documentElement.setAttribute('data-a11y', newA11y);

        // Atualizar botão
        const button = document.querySelector('.accessibility-toggle-widget');
        if (button) {
            if (newA11y) {
                button.classList.add('active');
                button.setAttribute('data-tooltip', 'Desativar Alto Contraste');
            } else {
                button.classList.remove('active');
                button.setAttribute('data-tooltip', 'Ativar Alto Contraste');
            }
        }

        // Persistir no servidor
        savePreference('a11y', newA11y);

        // Vibração (se disponível)
        if ('vibrate' in navigator) {
            navigator.vibrate(30);
        }
    }

    // Aplicar tema e acessibilidade ao carregar
    // O servidor (PHP) já define data-theme/data-a11y no <html>; mantemos a
    // preferência do servidor quando existir e só usamos localStorage como
    // fallback (útil para telas públicas ou antes do login).
    function applySettings() {
        const theme = localStorage.getItem(STORAGE_KEYS.theme) || 'light';
        const a11y = localStorage.getItem(STORAGE_KEYS.a11y) || '';

        if (!document.documentElement.hasAttribute('data-theme')) {
            document.documentElement.setAttribute('data-theme', theme);
        }
        if (!document.documentElement.hasAttribute('data-a11y')) {
            document.documentElement.setAttribute('data-a11y', a11y);
        }
    }

    // Inicializar
    function init() {
        applySettings();
        createWidget();
    }

    // Executar quando DOM estiver pronto
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
