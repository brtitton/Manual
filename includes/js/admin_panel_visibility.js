/**
 * admin_panel_visibility.js — Salva toggles de visibilidade do painel admin via AJAX.
 */
(function () {
    const API_URL = 'includes/api/admin/admin_app_settings.php';
    const panel = document.getElementById('visPanel');
    if (!panel) return;

    const statusEl = document.getElementById('visPanelStatus');
    const toggles = panel.querySelectorAll('.vis-toggle-input');
    let saveTimeout = null;

    function showStatus(type, msg) {
        if (!statusEl) return;
        const icon = statusEl.querySelector('span');
        const text = statusEl.querySelector('p');
        if (icon) icon.textContent = type === 'success' ? 'check_circle' : type === 'error' ? 'error' : 'info';
        if (text) text.textContent = msg;
        statusEl.className = 'vis-panel-status vis-panel-status--' + type;
    }

    function collectSettings() {
        const settings = {};
        toggles.forEach(function (cb) {
            settings[cb.dataset.key] = cb.checked ? '1' : '0';
        });
        return settings;
    }

    function save() {
        clearTimeout(saveTimeout);
        saveTimeout = setTimeout(function () {
            showStatus('info', 'Salvando...');

            fetch(API_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.CSRF_TOKEN || '' },
                body: JSON.stringify({
                    action: 'save',
                    group: 'admin_visibility',
                    settings: collectSettings(),
                    csrf_token: window.CSRF_TOKEN || ''
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    showStatus('success', 'Configurações salvas com sucesso.');
                } else {
                    showStatus('error', data.message || 'Erro ao salvar.');
                }
            })
            .catch(function () {
                showStatus('error', 'Erro de conexão ao salvar.');
            });
        }, 400);
    }

    toggles.forEach(function (cb) {
        cb.addEventListener('change', save);
    });
})();
