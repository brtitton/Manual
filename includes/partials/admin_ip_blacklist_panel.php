<?php
/**
 * Accordion: IP Blacklist (Painel Admin → Segurança).
 * Requer $_perfConn no escopo (admin.php injeta).
 */
if (!isset($_perfConn) || !($_perfConn instanceof PDO)) { return; }
if (!class_exists('AppSettings')) { require_once __DIR__ . '/../classes/AppSettings.php'; }

$_ipMax = (int)AppSettings::get($_perfConn, 'ip_blacklist_max_failures',   '5');
$_ipWin = (int)AppSettings::get($_perfConn, 'ip_blacklist_window_minutes', '15');
?>
<details class="server-accordion" id="accordionIpBlacklist">
    <summary>
        <span class="material-symbols-outlined">block</span>
        <div>
            <strong>IP Blacklist — bloqueio anti-brute-force</strong>
            <small>Bloqueia IPs com muitas falhas de login (auto) ou cadastrados manualmente. Defesa adicional ao lock por usuário.</small>
        </div>
    </summary>
    <div class="server-accordion-body">

        <!-- Configurações do auto-bloqueio -->
        <div class="adm-section">
            <div class="adm-section-head">
                <span class="material-symbols-outlined adm-icon-primary">tune</span>
                <strong class="adm-section-title">Critério do auto-bloqueio</strong>
            </div>
            <p class="adm-hint" style="margin:0 0 10px;">
                Quando um mesmo IP acumular <strong>N falhas</strong> em <strong>X minutos</strong>, é bloqueado <strong>indefinidamente</strong> (só admin desbloqueia abaixo).
            </p>
            <form id="ipBlSettingsForm" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;">
                <label style="flex:1;min-width:160px;">
                    <span class="adm-label">Falhas (N)</span>
                    <input type="number" name="max_failures" min="2" max="100" value="<?= (int)$_ipMax ?>" required class="adm-input">
                </label>
                <label style="flex:1;min-width:160px;">
                    <span class="adm-label">Janela (X minutos)</span>
                    <input type="number" name="window_minutes" min="1" max="1440" value="<?= (int)$_ipWin ?>" required class="adm-input">
                </label>
                <button type="submit" class="btn-add-type" style="padding:9px 16px;font-size:0.8125rem;"><span class="material-symbols-outlined" style="font-size:1.125rem;vertical-align:middle;">save</span> Salvar</button>
            </form>
        </div>

        <!-- Bloqueio manual -->
        <div class="adm-section">
            <div class="adm-section-head">
                <span class="material-symbols-outlined adm-icon-danger">add_circle</span>
                <strong class="adm-section-title">Adicionar IP manualmente</strong>
            </div>
            <form id="ipBlAddForm" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
                <label style="flex:1;min-width:160px;">
                    <span class="adm-label">IP</span>
                    <input type="text" name="ip" placeholder="ex.: 198.51.100.42" required class="adm-input adm-input-mono">
                </label>
                <label style="flex:2;min-width:200px;">
                    <span class="adm-label">Motivo</span>
                    <input type="text" name="reason" placeholder="ex.: tentativa identificada manualmente" class="adm-input">
                </label>
                <label style="flex:1;min-width:180px;">
                    <span class="adm-label">Expira em (opcional)</span>
                    <input type="datetime-local" name="expires_at" class="adm-input">
                </label>
                <button type="submit" class="btn-add-type" style="padding:9px 16px;font-size:0.8125rem;background:var(--color-danger,#dc2626);"><span class="material-symbols-outlined" style="font-size:1.125rem;vertical-align:middle;">block</span> Bloquear</button>
            </form>
        </div>

        <!-- Lista -->
        <div class="adm-section" style="margin-bottom:0;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;flex-wrap:wrap;">
                <div class="adm-section-head" style="margin-bottom:0;">
                    <span class="material-symbols-outlined adm-icon-primary">format_list_bulleted</span>
                    <strong class="adm-section-title">IPs registrados</strong>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <select id="ipBlStatus" style="padding:6px 10px;border:1px solid var(--color-border,#e2e8f0);border-radius:6px;font-size:var(--text-sm,12px);">
                        <option value="active" selected>Ativos</option>
                        <option value="unblocked">Desbloqueados</option>
                        <option value="expired">Expirados</option>
                        <option value="all">Todos</option>
                    </select>
                    <button type="button" id="btnReloadIpBl" class="btn-secondary" style="padding:4px 10px;font-size:var(--text-sm,12px);">
                        <span class="material-symbols-outlined" style="font-size:1rem;vertical-align:middle">refresh</span> Atualizar
                    </button>
                </div>
            </div>
            <div id="ipBlList" style="max-height:340px;overflow-y:auto;border:1px solid var(--color-border,#e2e8f0);border-radius:8px;background:var(--color-surface-muted,#f8fafc);">
                <div class="adm-subtle" style="padding:18px;text-align:center;">Carregando…</div>
            </div>
        </div>
    </div>
</details>

<script>
(function(){
    var CSRF = window.CSRF_TOKEN || '';
    function toast(m, t){ if (window.showToast) window.showToast(m, t || 'success'); }
    function esc(s){ var d=document.createElement('div'); d.textContent=String(s==null?'':s); return d.innerHTML; }

    function loadList(){
        var box = document.getElementById('ipBlList'); if (!box) return;
        var status = document.getElementById('ipBlStatus').value;
        box.innerHTML = '<div class="adm-subtle" style="padding:18px;text-align:center;">Carregando…</div>';
        fetch('includes/api/admin/admin_ip_blacklist.php?action=list&status=' + encodeURIComponent(status), { credentials:'same-origin', cache:'no-store' })
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (!d.success) { box.innerHTML = '<div class="adm-text-danger" style="padding:18px;">'+esc(d.message||'Erro')+'</div>'; return; }
                if (!d.rows || !d.rows.length) { box.innerHTML = '<div class="adm-subtle" style="padding:18px;text-align:center;">Nenhum IP nesse status.</div>'; return; }
                var h = '<table style="width:100%;border-collapse:collapse;font-size:var(--text-sm,12px);">'
                      + '<thead><tr style="background:var(--color-surface,#fff);position:sticky;top:0;">'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:130px;">IP</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:70px;">Origem</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:60px;">Tent.</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:130px;">Bloqueado em</th>'
                      + '<th style="text-align:left;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);">Motivo</th>'
                      + '<th style="text-align:right;padding:6px 8px;border-bottom:1px solid var(--color-border,#e2e8f0);width:160px;">Ações</th>'
                      + '</tr></thead><tbody>';
                d.rows.forEach(function(r){
                    var when = (r.blocked_at || '').slice(0,16).replace('T',' ');
                    var src = r.source === 'manual'
                        ? '<span class="adm-badge-manual">manual</span>'
                        : '<span class="adm-badge-auto">auto</span>';
                    var isUnblocked = !!r.unblocked_at;
                    var actions = '';
                    if (!isUnblocked) {
                        actions += '<button type="button" class="btn-secondary ipbl-unblock" data-ip="'+esc(r.ip_address)+'" style="padding:4px 10px;font-size:var(--text-xs,11px);margin-right:4px;">Desbloquear</button>';
                    }
                    actions += '<button type="button" class="btn-secondary ipbl-remove adm-text-danger" data-ip="'+esc(r.ip_address)+'" style="padding:4px 10px;font-size:var(--text-xs,11px);">Excluir</button>';
                    h += '<tr style="border-bottom:1px solid var(--color-gray-100,#f1f5f9);'+(isUnblocked?'opacity:.55;':'')+'">'
                       + '<td class="ipl-ip-cell" style="padding:6px 8px;">'+esc(r.ip_address)+'</td>'
                       + '<td style="padding:6px 8px;">'+src+'</td>'
                       + '<td style="padding:6px 8px;">'+esc(r.attempts_count||0)+'</td>'
                       + '<td class="ipl-ts-cell" style="padding:6px 8px;">'+esc(when)+'</td>'
                       + '<td style="padding:6px 8px;color:var(--color-text,#1e293b);">'+esc(r.reason||'-')+(r.last_login_tried?'<br><small class="ipl-muted">login: <code>'+esc(r.last_login_tried)+'</code></small>':'')+'</td>'
                       + '<td style="padding:6px 8px;text-align:right;">'+actions+'</td>'
                       + '</tr>';
                });
                box.innerHTML = h + '</tbody></table>';

                box.querySelectorAll('.ipbl-unblock').forEach(function(b){
                    b.addEventListener('click', function(){
                        confirmDialog({type:'warning',title:'Desbloquear IP',message:'Desbloquear '+b.dataset.ip+'?'}).then(function(ok){
                            if (!ok) return;
                            var fd = new FormData(); fd.append('action','unblock'); fd.append('ip', b.dataset.ip); fd.append('csrf_token', CSRF);
                            fetch('includes/api/admin/admin_ip_blacklist.php', { method:'POST', body: fd })
                                .then(function(r){ return r.json(); })
                                .then(function(d){ toast(d.message, d.success?'success':'error'); loadList(); });
                        });
                    });
                });
                box.querySelectorAll('.ipbl-remove').forEach(function(b){
                    b.addEventListener('click', function(){
                        confirmDialog({type:'danger',title:'Excluir registro',message:'Excluir o registro de '+b.dataset.ip+'?',details:'A ação descarta o histórico do bloqueio.'}).then(function(ok){
                            if (!ok) return;
                            var fd = new FormData(); fd.append('action','remove'); fd.append('ip', b.dataset.ip); fd.append('csrf_token', CSRF);
                            fetch('includes/api/admin/admin_ip_blacklist.php', { method:'POST', body: fd })
                                .then(function(r){ return r.json(); })
                                .then(function(d){ toast(d.message, d.success?'success':'error'); loadList(); });
                        });
                    });
                });
            })
            .catch(function(e){ box.innerHTML = '<div class="adm-text-danger" style="padding:18px;">Erro: '+esc(e.message)+'</div>'; });
    }

    document.getElementById('btnReloadIpBl')?.addEventListener('click', loadList);
    document.getElementById('ipBlStatus')?.addEventListener('change', loadList);

    document.getElementById('ipBlAddForm')?.addEventListener('submit', function(e){
        e.preventDefault();
        var fd = new FormData(this); fd.append('action','add'); fd.append('csrf_token', CSRF);
        fetch('includes/api/admin/admin_ip_blacklist.php', { method:'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){ toast(d.message, d.success?'success':'error'); if (d.success) { e.target.reset(); loadList(); } });
    });

    document.getElementById('ipBlSettingsForm')?.addEventListener('submit', function(e){
        e.preventDefault();
        var fd = new FormData(this); fd.append('action','save_settings'); fd.append('csrf_token', CSRF);
        fetch('includes/api/admin/admin_ip_blacklist.php', { method:'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){ toast(d.message, d.success?'success':'error'); });
    });

    // Carrega quando o accordion abre
    var acc = document.getElementById('accordionIpBlacklist');
    if (acc) acc.addEventListener('toggle', function(){ if (acc.open) loadList(); });
})();
</script>
