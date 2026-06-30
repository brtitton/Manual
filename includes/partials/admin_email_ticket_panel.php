<?php
/**
 * Accordion: E-mail → Chamado (migrado de configuracoes.php).
 * Requer $_perfConn (conexão PDO) no escopo do admin.php.
 */
if (!isset($_perfConn) || !($_perfConn instanceof PDO)) {
    return;
}
if (!class_exists('AppSettings')) {
    require_once __DIR__ . '/../classes/AppSettings.php';
}

$etCfg = AppSettings::getMany($_perfConn, array(
    'email_ticket_enabled', 'email_ticket_token', 'email_ticket_mailbox',
), array(
    'email_ticket_enabled' => '0',
    'email_ticket_token'   => '',
    'email_ticket_mailbox' => 'tihelpdesk@cohab.mg.gov.br',
));

// Matriz de quais e-mails são enviados (evento × destinatário)
require_once __DIR__ . '/../helpers/email_dispatch.php';
$_edKeys = array_keys(email_dispatch_defaults());
$_edCfg = AppSettings::getMany($_perfConn, $_edKeys, email_dispatch_defaults());
$_edOn = function ($k) use ($_edCfg) { return ((string)($_edCfg[$k] ?? '1') === '1') ? ' checked' : ''; };

// URL do endpoint webhook
$_etProto   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$_etHost    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_etBase    = function_exists('app_base_path') ? app_base_path() : '';
$_etEndpoint = $_etProto . '://' . $_etHost . $_etBase . '/includes/api/n8n/n8n_email_tickets.php';

// Estatísticas de importação
$_etStats = array('total' => 0, 'hoje' => 0);
try {
    $_etStats['total'] = (int)$_perfConn->query("SELECT COUNT(*) FROM email_ticket_imports")->fetchColumn();
    $_etStats['hoje']  = (int)$_perfConn->query("SELECT COUNT(*) FROM email_ticket_imports WHERE DATE(processed_at) = CURDATE()")->fetchColumn();
} catch (Throwable $e) {}
?>
<details class="server-accordion" id="accordionEmailTicket">
    <summary>
        <span class="material-symbols-outlined">mark_email_unread</span>
        <div>
            <strong>Configurações de Envio de E-mail (n8n, chamados…)</strong>
            <small>Define quais e-mails o sistema envia + integração n8n para criar chamados a partir de e-mails recebidos.</small>
        </div>
    </summary>
    <div class="server-accordion-body">

        <!-- Matriz: quais e-mails são enviados -->
        <div style="border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:14px 16px;margin-bottom:18px;background:#fff;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
                <span class="material-symbols-outlined" style="color:var(--custom-primary,#2f86d3)">tune</span>
                <strong class="adm-section-title">Quais e-mails o sistema envia</strong>
            </div>
            <p class="adm-hint" style="margin:0 0 12px;line-height:1.5;">
                Desmarque para silenciar o envio. <strong>Recuperação de senha → usuário</strong> é sempre enviada (caso contrário, o usuário não conseguiria recuperar o acesso).
            </p>
            <form id="emailDispatchForm">
                <input type="hidden" name="section" value="email_dispatch">
                <table style="width:100%;border-collapse:collapse;font-size:0.8125rem;">
                    <thead>
                        <tr style="background:var(--custom-primary-soft,#eef4fb);color:var(--color-text,#1e293b);">
                            <th style="text-align:left;padding:8px 10px;border-bottom:1px solid #e2e8f0;font-weight:600;">Evento</th>
                            <th style="text-align:center;padding:8px 10px;border-bottom:1px solid #e2e8f0;font-weight:600;width:120px;">Suporte</th>
                            <th style="text-align:center;padding:8px 10px;border-bottom:1px solid #e2e8f0;font-weight:600;width:120px;">Usuário</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="padding:10px;border-bottom:1px solid #f1f5f9;"><strong>A)</strong> Chamado resolvido</td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid #f1f5f9;"><input type="checkbox" name="email_send_resolved_support" value="1"<?= $_edOn('email_send_resolved_support') ?>></td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid #f1f5f9;"><input type="checkbox" name="email_send_resolved_user" value="1"<?= $_edOn('email_send_resolved_user') ?>></td>
                        </tr>
                        <tr>
                            <td style="padding:10px;border-bottom:1px solid #f1f5f9;"><strong>B)</strong> Recuperação de senha</td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid #f1f5f9;"><input type="checkbox" name="email_send_recovery_support" value="1"<?= $_edOn('email_send_recovery_support') ?>></td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid var(--color-gray-100,#f1f5f9);" title="Sempre enviado — necessário para o usuário recuperar a senha"><input type="checkbox" checked disabled> <small class="adm-subtle">sempre</small></td>
                        </tr>
                        <tr>
                            <td style="padding:10px;border-bottom:1px solid #f1f5f9;"><strong>C)</strong> Abertura de chamado</td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid #f1f5f9;"><input type="checkbox" name="email_send_opening_support" value="1"<?= $_edOn('email_send_opening_support') ?>></td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid #f1f5f9;"><input type="checkbox" name="email_send_opening_user" value="1"<?= $_edOn('email_send_opening_user') ?>></td>
                        </tr>
                        <tr>
                            <td style="padding:10px;border-bottom:1px solid #f1f5f9;"><strong>D)</strong> Problemas de performance</td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid #f1f5f9;"><input type="checkbox" name="email_send_performance_support" value="1"<?= $_edOn('email_send_performance_support') ?>></td>
                            <td style="text-align:center;padding:10px;border-bottom:1px solid var(--color-gray-100,#f1f5f9);color:var(--color-border-strong,#d1d5db);">—</td>
                        </tr>
                        <tr style="background:#fef2f2;" title="Crítico — possível tentativa de acesso indevido">
                            <td style="padding:10px;">
                                <strong>E)</strong> Excesso de tentativas de acesso
                                <span style="display:inline-block;margin-left:6px;padding:1px 7px;background:var(--color-danger,#dc2626);color:#fff;border-radius:999px;font-size:0.625rem;font-weight:700;vertical-align:middle;">CRÍTICO</span>
                            </td>
                            <td style="text-align:center;padding:10px;"><input type="checkbox" name="email_send_authblock_support" value="1"<?= $_edOn('email_send_authblock_support') ?>></td>
                            <td style="text-align:center;padding:10px;"><input type="checkbox" name="email_send_authblock_user" value="1"<?= $_edOn('email_send_authblock_user') ?>></td>
                        </tr>
                    </tbody>
                </table>
                <div style="text-align:right;margin-top:12px;">
                    <button type="submit" class="btn-add-type"><span class="material-symbols-outlined">save</span> Salvar matriz</button>
                </div>
            </form>
        </div>

        <!-- Visualizador do log de envios -->
        <div style="border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:14px 16px;margin-bottom:18px;background:#fff;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="material-symbols-outlined" style="color:var(--custom-primary,#2f86d3)">history</span>
                    <strong class="adm-section-title">Log de envios (diagnóstico)</strong>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <span id="emailLogStats" class="adm-muted" style="font-size:var(--text-sm,12px);"></span>
                    <button type="button" id="btnReloadEmailLog" class="btn-secondary" style="padding:4px 10px;font-size:var(--text-sm,12px);">
                        <span class="material-symbols-outlined" style="font-size:1rem;vertical-align:middle">refresh</span> Atualizar
                    </button>
                    <button type="button" id="btnClearEmailLog" class="btn-secondary adm-text-danger" style="padding:4px 10px;font-size:var(--text-sm,12px);">
                        <span class="material-symbols-outlined" style="font-size:1rem;vertical-align:middle">delete</span> Limpar
                    </button>
                </div>
            </div>
            <div style="display:flex;gap:8px;margin-bottom:10px;flex-wrap:wrap;">
                <select id="emailLogEvent" style="padding:6px 10px;border:1px solid var(--color-border,#e2e8f0);border-radius:6px;font-size:var(--text-sm,12px);">
                    <option value="">Todos os eventos</option>
                    <option value="recovery">Recuperação de senha</option>
                    <option value="resolved">Chamado resolvido</option>
                    <option value="opening">Abertura</option>
                    <option value="performance">Performance</option>
                    <option value="authblock">Bloqueio por tentativas</option>
                    <option value="satisfaction">Satisfação</option>
                    <option value="forward">Encaminhamento manual</option>
                    <option value="smtp">SMTP (baixo nível)</option>
                </select>
                <select id="emailLogStage" style="padding:6px 10px;border:1px solid var(--color-border,#e2e8f0);border-radius:6px;font-size:var(--text-sm,12px);">
                    <option value="">Todos os status</option>
                    <option value="ok">Sucesso</option>
                    <option value="fail">Falha</option>
                    <option value="ini">Início</option>
                    <option value="skip">Pulado (toggle off)</option>
                </select>
                <input type="search" id="emailLogQ" placeholder="Buscar por e-mail ou erro…" style="flex:1;min-width:180px;padding:6px 10px;border:1px solid var(--color-border,#e2e8f0);border-radius:6px;font-size:var(--text-sm,12px);">
            </div>
            <div id="emailLogList" style="max-height:340px;overflow-y:auto;border:1px solid var(--color-border,#e2e8f0);border-radius:8px;background:var(--color-surface-muted,#f8fafc);">
                <div class="adm-subtle" style="padding:18px;text-align:center;">Clique em "Atualizar" para carregar.</div>
            </div>
        </div>

        <!-- KPIs -->
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin-bottom:18px">
            <div style="border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:12px;display:flex;align-items:center;gap:10px">
                <span class="material-symbols-outlined" style="color:<?= $etCfg['email_ticket_enabled']==='1'?'#10b981':'#6b7280' ?>"><?= $etCfg['email_ticket_enabled']==='1'?'check_circle':'cancel' ?></span>
                <div><strong id="etKpiStatus" class="adm-section-title"><?= $etCfg['email_ticket_enabled']==='1'?'Ativo':'Inativo' ?></strong><br><small class="adm-muted">Status</small></div>
            </div>
            <div style="border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:12px;display:flex;align-items:center;gap:10px">
                <span class="material-symbols-outlined" style="color:var(--custom-primary,#2f86d3)">email</span>
                <div><strong class="adm-section-title"><?= (int)$_etStats['total'] ?></strong><br><small class="adm-muted">Total importados</small></div>
            </div>
            <div style="border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:12px;display:flex;align-items:center;gap:10px">
                <span class="material-symbols-outlined" style="color:var(--color-warning,#d97706)">today</span>
                <div><strong class="adm-section-title"><?= (int)$_etStats['hoje'] ?></strong><br><small class="adm-muted">Hoje</small></div>
            </div>
        </div>

        <form class="system-settings-form" id="emailTicketForm">
            <input type="hidden" name="section" value="emailticket">
            <div class="cfg-field-row">
                <label style="flex:1">
                    Integração ativa
                    <select id="etEnabled" name="email_ticket_enabled_sel">
                        <option value="1"<?= $etCfg['email_ticket_enabled']==='1'?' selected':'' ?>>Sim</option>
                        <option value="0"<?= $etCfg['email_ticket_enabled']!=='1'?' selected':'' ?>>Não</option>
                    </select>
                </label>
                <label style="flex:3">
                    Caixa monitorada pelo n8n
                    <input type="email" id="etMailbox" name="email_ticket_mailbox" maxlength="160" value="<?= htmlspecialchars($etCfg['email_ticket_mailbox']) ?>">
                    <small>Endereço configurado no nó IMAP do n8n</small>
                </label>
            </div>
            <div class="cfg-field-row">
                <label style="flex:3">
                    API Token (Bearer)
                    <div style="display:flex;gap:6px">
                        <input type="text" id="etToken" name="email_ticket_token" value="<?= htmlspecialchars($etCfg['email_ticket_token']) ?>" style="font-family:var(--font-family-mono,monospace);font-size:var(--text-sm,12px);flex:1" placeholder="Token de autenticação do webhook">
                        <button type="button" class="btn-secondary" id="etGenToken" title="Gerar novo token"><span class="material-symbols-outlined" style="font-size:1.125rem">refresh</span></button>
                        <button type="button" class="btn-secondary" id="etCopyToken" title="Copiar token"><span class="material-symbols-outlined" style="font-size:1.125rem">content_copy</span></button>
                    </div>
                    <small>Usado no header <code>Authorization: Bearer &lt;token&gt;</code></small>
                </label>
            </div>
            <div class="cfg-field-row">
                <label style="flex:1">
                    URL do Webhook (configure no n8n)
                    <div style="display:flex;gap:6px">
                        <input type="text" id="etEndpoint" readonly value="<?= htmlspecialchars($_etEndpoint) ?>" style="font-family:var(--font-family-mono,monospace);font-size:var(--text-sm,12px);flex:1;background:var(--surface-2,#f9fafb)">
                        <button type="button" class="btn-secondary" id="etCopyEndpoint" title="Copiar URL"><span class="material-symbols-outlined" style="font-size:1.125rem">content_copy</span></button>
                    </div>
                </label>
            </div>

            <div class="system-settings-status" id="emailTicketStatus" style="display:none"></div>

            <div class="dynamic-form-actions system-settings-actions">
                <button type="button" class="btn-secondary" id="btnTestEmailTicket">
                    <span class="material-symbols-outlined">science</span> Testar webhook
                </button>
                <button type="submit" class="btn-add-type">
                    <span class="material-symbols-outlined">save</span> Salvar E-mail → Chamado
                </button>
            </div>
        </form>

        <!-- Log de importações -->
        <h4 style="margin:18px 0 8px;font-size:0.8125rem;color:var(--color-text-muted,#6b7280)">Últimos e-mails processados</h4>
        <div id="emailImportLog" style="font-size:var(--text-sm,12px)">
            <div class="adm-subtle" style="padding:12px">Carregando...</div>
        </div>
    </div>
</details>

<script>
(function(){
    var CSRF = window.CSRF_TOKEN || '';
    function toast(m, t){ if (window.showToast) window.showToast(m, t || 'success'); }

    // Salvar matriz de envio
    var formDispatch = document.getElementById('emailDispatchForm');
    if (formDispatch) {
        formDispatch.addEventListener('submit', function(e){
            e.preventDefault();
            var fd = new FormData();
            fd.append('section', 'email_dispatch');
            fd.append('csrf_token', CSRF);
            // Inclui valor 0 para cada checkbox NÃO marcado (form padrão só envia os marcados)
            ['resolved_support','resolved_user','recovery_support','opening_support','opening_user','performance_support','authblock_support','authblock_user'].forEach(function(k){
                var cb = formDispatch.querySelector('input[name="email_send_'+k+'"]');
                fd.append('email_send_'+k, (cb && cb.checked) ? '1' : '0');
            });
            fetch('includes/api/admin/salvar_configuracoes.php', { method:'POST', body: fd })
                .then(function(r){ return r.json(); })
                .then(function(d){ toast(d.message || (d.success?'Salvo!':'Erro'), d.success?'success':'error'); })
                .catch(function(){ toast('Erro de comunicação.', 'error'); });
        });
    }

    var form = document.getElementById('emailTicketForm');
    if (!form) return;

    // Salvar
    form.addEventListener('submit', function(e){
        e.preventDefault();
        var fd = new FormData();
        fd.append('section', 'emailticket');
        fd.append('email_ticket_enabled', document.getElementById('etEnabled').value);
        fd.append('email_ticket_mailbox', document.getElementById('etMailbox').value);
        fd.append('email_ticket_token', document.getElementById('etToken').value);
        fd.append('csrf_token', CSRF);
        fetch('includes/api/admin/salvar_configuracoes.php', { method:'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){
                toast(d.message || (d.success?'Salvo!':'Erro'), d.success?'success':'error');
                var k = document.getElementById('etKpiStatus');
                if (k) k.textContent = document.getElementById('etEnabled').value === '1' ? 'Ativo' : 'Inativo';
            })
            .catch(function(){ toast('Erro de comunicação.', 'error'); });
    });

    // Gerar token
    document.getElementById('etGenToken').addEventListener('click', function(){
        var t = '';
        var c = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        for (var i=0;i<48;i++) t += c.charAt(Math.floor(Math.random()*c.length));
        document.getElementById('etToken').value = t;
        toast('Token gerado — salve para aplicar.', 'info');
    });
    // Copiar token / endpoint
    document.getElementById('etCopyToken').addEventListener('click', function(){
        navigator.clipboard.writeText(document.getElementById('etToken').value).then(function(){ toast('Token copiado!'); });
    });
    document.getElementById('etCopyEndpoint').addEventListener('click', function(){
        navigator.clipboard.writeText(document.getElementById('etEndpoint').value).then(function(){ toast('URL copiada!'); });
    });

    // Testar webhook
    document.getElementById('btnTestEmailTicket').addEventListener('click', function(){
        var btn = this; btn.disabled = true;
        var payload = JSON.stringify({
            message_id: 'test-' + Date.now(),
            from_email: 'teste@exemplo.com', from_name: 'Teste',
            subject: 'Teste de webhook (painel admin)',
            body_text: 'Mensagem de teste gerada pelo painel de administração.',
            received_at: new Date().toISOString(), priority: 'baixa'
        });
        fetch(document.getElementById('etEndpoint').value, {
            method:'POST',
            headers:{'Content-Type':'application/json','Authorization':'Bearer ' + document.getElementById('etToken').value},
            body: payload
        }).then(function(r){ return r.json(); }).then(function(d){
            toast(d.success ? ('Webhook OK! Chamado #' + d.chamado_id) : ('Falha: ' + (d.message||'')), d.success?'success':'error');
            if (d.success) loadEmailLog();
        }).catch(function(e){ toast('Erro: ' + e.message, 'error'); })
          .finally(function(){ btn.disabled = false; });
    });

    // Log
    function loadEmailLog(){
        var box = document.getElementById('emailImportLog');
        if (!box) return;
        fetch('includes/api/admin/email_imports_list.php', { headers:{'X-CSRF-Token': CSRF} })
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (!d.success || !d.imports || !d.imports.length) { box.innerHTML = '<div class="adm-subtle" style="padding:12px">Nenhum e-mail processado ainda.</div>'; return; }
                var h = '<table style="width:100%;border-collapse:collapse"><thead><tr>' +
                    '<th style="text-align:left;padding:6px;border-bottom:1px solid var(--border,#e5e7eb)">Remetente</th>' +
                    '<th style="text-align:left;padding:6px;border-bottom:1px solid var(--border,#e5e7eb)">Assunto</th>' +
                    '<th style="text-align:left;padding:6px;border-bottom:1px solid var(--border,#e5e7eb)">Chamado</th>' +
                    '<th style="text-align:left;padding:6px;border-bottom:1px solid var(--border,#e5e7eb)">Processado</th></tr></thead><tbody>';
                d.imports.forEach(function(i){
                    var esc = function(s){ var x=document.createElement('div'); x.textContent=s||''; return x.innerHTML; };
                    h += '<tr><td style="padding:6px;border-bottom:1px solid var(--border,#f3f4f6)">' + esc(i.sender_email) + '</td>' +
                         '<td style="padding:6px;border-bottom:1px solid var(--border,#f3f4f6)">' + esc((i.subject||'').slice(0,60)) + '</td>' +
                         '<td style="padding:6px;border-bottom:1px solid var(--border,#f3f4f6)">' + (i.chamado_id?('#'+i.chamado_id):'—') + '</td>' +
                         '<td class="ipl-ts-cell" style="padding:6px;border-bottom:1px solid var(--color-gray-100,#f3f4f6)">' + (i.processed_at?String(i.processed_at).slice(0,16).replace('T',' '):'—') + '</td></tr>';
                });
                box.innerHTML = h + '</tbody></table>';
            })
            .catch(function(){ box.innerHTML = '<div class="adm-text-danger" style="padding:12px">Erro ao carregar.</div>'; });
    }

    // Carrega o log quando o accordion é aberto
    var acc = document.getElementById('accordionEmailTicket');
    if (acc) acc.addEventListener('toggle', function(){ if (acc.open) { loadEmailLog(); loadEmailDispatchLog(); } });

    // ── Visualizador do log de envios ──
    function escHtml(s){ var d=document.createElement('div'); d.textContent=String(s==null?'':s); return d.innerHTML; }
    function badge(stage){
        var bg = stage === 'ok' ? '#dcfce7' : stage === 'fail' ? '#fee2e2' : stage === 'skip' ? '#fef3c7' : '#e0e7ff';
        var fg = stage === 'ok' ? '#166534' : stage === 'fail' ? '#991b1b' : stage === 'skip' ? '#92400e' : '#3730a3';
        var label = ({ok:'Sucesso',fail:'Falha',skip:'Pulado',ini:'Iniciado'})[stage] || stage;
        return '<span style="display:inline-block;padding:2px 8px;background:'+bg+';color:'+fg+';border-radius:999px;font-size:var(--text-xs,11px);font-weight:700;">'+escHtml(label)+'</span>';
    }
    function loadEmailDispatchLog(){
        var box = document.getElementById('emailLogList'); if (!box) return;
        var event = document.getElementById('emailLogEvent').value;
        var stage = document.getElementById('emailLogStage').value;
        var q     = document.getElementById('emailLogQ').value;
        box.innerHTML = '<div class="adm-subtle" style="padding:18px;text-align:center;">Carregando…</div>';
        var url = 'includes/api/admin/admin_email_log.php?action=tail&n=200'
                + '&event=' + encodeURIComponent(event)
                + '&stage=' + encodeURIComponent(stage)
                + '&q='     + encodeURIComponent(q);
        fetch(url, { credentials:'same-origin', cache:'no-store' })
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (!d.success) { box.innerHTML = '<div class="adm-text-danger" style="padding:18px;text-align:center;">'+escHtml(d.message||'Erro')+'</div>'; return; }
                var s = d.stats || {};
                var stats = document.getElementById('emailLogStats');
                if (stats) stats.textContent = 'Últimas 24h: ✓ ' + (s.ok||0) + ' / ✗ ' + (s.fail||0) + ' / ⊘ ' + (s.skip||0);
                if (!d.rows || !d.rows.length) { box.innerHTML = '<div class="adm-subtle" style="padding:18px;text-align:center;">Nenhum registro com os filtros atuais.</div>'; return; }
                var h = '<table style="width:100%;border-collapse:collapse;font-size:var(--text-sm,12px);">'
                      + '<thead><tr style="background:var(--color-surface,#fff);position:sticky;top:0;">'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:130px;">Quando</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:90px;">Evento</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:80px;">Status</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);">Destino / Erro</th>'
                      + '</tr></thead><tbody>';
                d.rows.forEach(function(r){
                    var when = (r.ts || '').replace('T',' ').slice(0,19);
                    var detail = r.error
                        ? '<span style="color:var(--color-danger-hover,#991b1b);">'+escHtml(r.error)+'</span>'
                        : (r.to ? escHtml(r.to) : '—');
                    if (r.extra && r.extra.subject) detail += ' <small style="color:var(--color-text-muted,#64748b);">— ' + escHtml(r.extra.subject) + '</small>';
                    h += '<tr style="border-bottom:1px solid var(--color-gray-100,#f1f5f9);">'
                       + '<td class="ipl-ts-cell" style="padding:6px 8px;">'+escHtml(when)+'</td>'
                       + '<td style="padding:6px 8px;">'+escHtml(r.event||'-')+'</td>'
                       + '<td style="padding:6px 8px;">'+badge(r.stage)+'</td>'
                       + '<td style="padding:6px 8px;">'+detail+'</td>'
                       + '</tr>';
                });
                box.innerHTML = h + '</tbody></table>';
            })
            .catch(function(e){ box.innerHTML = '<div class="adm-text-danger" style="padding:18px;">Erro: '+escHtml(e.message)+'</div>'; });
    }
    document.getElementById('btnReloadEmailLog')?.addEventListener('click', loadEmailDispatchLog);
    ['emailLogEvent','emailLogStage'].forEach(function(id){
        document.getElementById(id)?.addEventListener('change', loadEmailDispatchLog);
    });
    var qDeb = null;
    document.getElementById('emailLogQ')?.addEventListener('input', function(){
        clearTimeout(qDeb); qDeb = setTimeout(loadEmailDispatchLog, 300);
    });
    document.getElementById('btnClearEmailLog')?.addEventListener('click', function(){
        confirmDialog({type:'danger',title:'Limpar log de envios',message:'Limpar todo o log de envios de e-mail?',details:'Os registros históricos serão apagados. O log atual de auditoria do PHP (error_log) não é afetado.'}).then(function(ok){
            if (!ok) return;
            var fd = new FormData(); fd.append('action','clear'); fd.append('csrf_token', CSRF);
            fetch('includes/api/admin/admin_email_log.php', { method:'POST', body: fd })
                .then(function(r){ return r.json(); })
                .then(function(d){ toast(d.message || (d.success?'Limpo!':'Erro'), d.success?'success':'error'); loadEmailDispatchLog(); });
        });
    });
})();
</script>
