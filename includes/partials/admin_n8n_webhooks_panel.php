<?php
/**
 * Accordion: n8n — URL base e Webhooks (migrado de configuracoes.php).
 * Complementa o accordion "Integração n8n" (que cuida do token/URL de senha).
 * Requer $_perfConn (PDO) no escopo do admin.php.
 */
if (!isset($_perfConn) || !($_perfConn instanceof PDO)) {
    return;
}
if (!class_exists('AppSettings')) {
    require_once __DIR__ . '/../classes/AppSettings.php';
}

$n8wCfg = AppSettings::getMany($_perfConn, array(
    'n8n_base_url', 'n8n_webhook_user_create', 'n8n_webhook_group_access',
    'n8n_webhook_email', 'n8n_webhook_vpn',
), array(
    'n8n_base_url'             => '',
    'n8n_webhook_user_create'  => '',
    'n8n_webhook_group_access' => '',
    'n8n_webhook_email'        => '',
    'n8n_webhook_vpn'          => '',
));
?>
<details class="server-accordion" id="accordionN8nWebhooks">
    <summary>
        <span class="material-symbols-outlined">webhook</span>
        <div>
            <strong>n8n — URL base e Webhooks</strong>
            <small>Endpoints de automação: criar usuário, liberar grupo, criar e-mail e liberar VPN.</small>
        </div>
    </summary>
    <div class="server-accordion-body">
        <form class="system-settings-form" id="n8nWebhooksForm">
            <input type="hidden" name="section" value="n8n">
            <div class="cfg-field-row">
                <label style="flex:1">
                    URL base do n8n
                    <input type="text" id="n8wBaseUrl" name="n8n_base_url" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_base_url']) ?>" placeholder="http://localhost:5678">
                </label>
            </div>
            <div class="cfg-field-row">
                <label style="flex:1">
                    Criar usuário
                    <input type="text" id="n8wUserCreate" name="n8n_webhook_user_create" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_user_create']) ?>" placeholder="/webhook/criar-usuario">
                </label>
                <label style="flex:1">
                    Liberar grupo/acesso
                    <input type="text" id="n8wGroupAccess" name="n8n_webhook_group_access" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_group_access']) ?>" placeholder="/webhook/liberar-grupo">
                </label>
            </div>
            <div class="cfg-field-row">
                <label style="flex:1">
                    Criar e-mail corporativo
                    <input type="text" id="n8wEmail" name="n8n_webhook_email" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_email']) ?>" placeholder="/webhook/criar-email">
                </label>
                <label style="flex:1">
                    Liberar VPN
                    <input type="text" id="n8wVpn" name="n8n_webhook_vpn" maxlength="255" value="<?= htmlspecialchars($n8wCfg['n8n_webhook_vpn']) ?>" placeholder="/webhook/liberar-vpn">
                </label>
            </div>

            <div class="system-settings-status" id="n8nWebhooksStatus" style="display:none"></div>

            <div class="dynamic-form-actions system-settings-actions">
                <button type="button" class="btn-secondary" id="btnTestN8nWebhooks">
                    <span class="material-symbols-outlined">wifi_tethering</span> Testar conexão
                </button>
                <button type="submit" class="btn-add-type">
                    <span class="material-symbols-outlined">save</span> Salvar Webhooks
                </button>
            </div>
        </form>
    </div>
</details>

<script>
(function(){
    var CSRF = window.CSRF_TOKEN || '';
    function toast(m, t){ if (window.showToast) window.showToast(m, t || 'success'); }

    var form = document.getElementById('n8nWebhooksForm');
    if (!form) return;

    form.addEventListener('submit', function(e){
        e.preventDefault();
        var fd = new FormData();
        fd.append('section', 'n8n');
        fd.append('n8n_base_url', document.getElementById('n8wBaseUrl').value);
        fd.append('n8n_webhook_user_create', document.getElementById('n8wUserCreate').value);
        fd.append('n8n_webhook_group_access', document.getElementById('n8wGroupAccess').value);
        fd.append('n8n_webhook_email', document.getElementById('n8wEmail').value);
        fd.append('n8n_webhook_vpn', document.getElementById('n8wVpn').value);
        fd.append('csrf_token', CSRF);
        fetch('includes/api/admin/salvar_configuracoes.php', { method:'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){ toast(d.message || (d.success?'Salvo!':'Erro'), d.success?'success':'error'); })
            .catch(function(){ toast('Erro de comunicação.', 'error'); });
    });

    document.getElementById('btnTestN8nWebhooks').addEventListener('click', function(){
        var btn = this; btn.disabled = true;
        fetch('includes/api/admin/testar_n8n.php', {
            method:'POST',
            headers:{'Content-Type':'application/json','X-CSRF-Token': CSRF},
            body: JSON.stringify({ base_url: document.getElementById('n8wBaseUrl').value, csrf_token: CSRF })
        }).then(function(r){ return r.json(); }).then(function(d){
            toast(d.message || (d.success?'Conexão OK!':'Falha na conexão'), d.success?'success':'error');
        }).catch(function(){ toast('Erro de comunicação.', 'error'); })
          .finally(function(){ btn.disabled = false; });
    });
})();
</script>
