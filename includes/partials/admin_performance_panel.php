<?php
/**
 * Accordion: Desempenho (migrado de configuracoes.php).
 * Polling por página + modo automático + timeout de sessão.
 * Requer $_perfConn (PDO) no escopo do admin.php. Dev only (gating no admin.php).
 */
if (!isset($_perfConn) || !($_perfConn instanceof PDO)) {
    return;
}
if (!class_exists('AppSettings')) {
    require_once __DIR__ . '/../classes/AppSettings.php';
}
if (!class_exists('PerformanceTuner')) {
    require_once __DIR__ . '/../classes/PerformanceTuner.php';
}

$perfPagesMeta = array(
    'home'         => array('Home',          'home.php'),
    'admin'        => array('Admin',         'admin.php'),
    'chamados'     => array('Chamados',      'chamados.php'),
    'openticket'   => array('Abrir Chamado', 'openticket.php'),
    'users'        => array('Usuários',      'users.php'),
    'notificacoes' => array('Notificações',  'notificacoes.php'),
);
$_perfDeepFlag    = __DIR__ . '/../config/.perf_deep_profiling';
$perfDeepEnabled  = is_file($_perfDeepFlag);
$perfKeys = array('perf_auto_mode', 'perf_auto_last_adjusted', 'session_idle_timeout_seconds', 'session_idle_timeout_enabled');
foreach (array_keys($perfPagesMeta) as $p) { $perfKeys[] = 'perf_poll_' . $p; }
$perfDefaults = array(
    'perf_auto_mode' => '0', 'perf_auto_last_adjusted' => '',
    'session_idle_timeout_seconds' => '900', 'session_idle_timeout_enabled' => '1',
);
foreach (PerformanceTuner::pages() as $p => $ms) { $perfDefaults['perf_poll_' . $p] = (string)$ms; }
$perfCfg = AppSettings::getMany($_perfConn, $perfKeys, $perfDefaults);
?>
<details class="server-accordion" id="accordionPerformance">
    <summary>
        <span class="material-symbols-outlined">speed</span>
        <div>
            <strong>Desempenho</strong>
            <small>Intervalos de verificação de notificações, modo automático e tempo de sessão.</small>
        </div>
    </summary>
    <div class="server-accordion-body">

        <!-- Modo automático -->
        <div id="perfAutoStatus" style="padding:12px;background:var(--color-surface-muted,#f9fafb);border-radius:8px;margin-bottom:10px;font-size:0.8125rem;color:var(--color-text-muted,#6b7280)">
            <span class="material-symbols-outlined" style="font-size:0.9375rem;vertical-align:middle">info</span> Carregando status...
        </div>
        <div style="padding:10px 12px;background:var(--custom-primary-soft,#eff6ff);border:1px solid var(--custom-primary-border,#bfdbfe);border-radius:8px;margin-bottom:14px;font-size:var(--text-sm,12px);color:var(--custom-primary-text,#1e40af);line-height:1.6">
            <strong>Como funciona:</strong> com o modo ligado, a cada acesso de página o sistema verifica os usuários
            ativos (últimos 5 min) e o horário, reajustando os intervalos no máximo a cada
            <strong><?= (int)PerformanceTuner::AUTO_REINTERVAL_MINUTES ?> minutos</strong>.
            Faixa: <strong><?= (int)(PerformanceTuner::MIN_MS/1000) ?>s</strong>–<strong><?= (int)(PerformanceTuner::MAX_MS/1000) ?>s</strong>.
        </div>
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:18px">
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:var(--text-base,0.875rem);font-weight:600">
                <span class="perf-toggle-track" id="perfToggleTrack"><span class="perf-toggle-thumb"></span></span>
                <span id="perfAutoLabel">Modo automático desativado</span>
            </label>
            <button type="button" class="btn-secondary" id="btnPerfAutoTune" style="margin-left:auto">
                <span class="material-symbols-outlined">tune</span> Aplicar otimização agora
            </button>
        </div>

        <!-- Intervalos por página -->
        <form class="system-settings-form" id="perfPollForm">
            <?php
            $perfBaseDefaults = PerformanceTuner::pages();
            foreach ($perfPagesMeta as $key => $meta):
                $ms      = (int)($perfCfg['perf_poll_' . $key] ?? 30000);
                $default = (int)($perfBaseDefaults[$key] ?? 30000); ?>
            <div class="cfg-field-row">
                <label style="flex:1">
                    <?= htmlspecialchars($meta[0]) ?> <small style="color:var(--color-text-subtle,#9ca3af)">(<?= htmlspecialchars($meta[1]) ?>)</small>
                    <div style="display:flex;align-items:center;gap:8px">
                        <input type="number" class="perf-poll-input" id="perfPoll_<?= $key ?>" data-page="<?= $key ?>" data-default="<?= $default ?>"
                               min="<?= $default ?>" max="<?= (int)PerformanceTuner::MAX_MS ?>" step="5000" value="<?= $ms ?>" style="width:120px">
                        <span style="font-size:var(--text-sm,12px);color:var(--color-text-subtle,#9ca3af)">ms (<?= round($ms/1000,1) ?>s)</span>
                        <span style="font-size:var(--text-xs,11px);color:var(--color-text-subtle,#9ca3af)">· padrão: <strong><?= round($default/1000,1) ?>s</strong></span>
                        <span class="perf-rec-badge" id="perfRec_<?= $key ?>" style="display:none;font-size:var(--text-xs,11px);padding:2px 8px;border-radius:20px;background:#dcfce7;color:#166534"></span>
                    </div>
                </label>
            </div>
            <?php endforeach; ?>
            <p style="font-size:var(--text-xs,11px);color:var(--color-text-subtle,#9ca3af);margin:2px 0 10px">
                Mínimo por página = o <strong>padrão</strong> de cada uma (não desce abaixo dele); máximo: <?= (int)(PerformanceTuner::MAX_MS/1000) ?>s.
                Valores abaixo do mínimo são ajustados ao padrão ao salvar.
            </p>
            <div class="dynamic-form-actions system-settings-actions">
                <button type="button" class="btn-secondary" id="btnPerfRestoreDefaults"><span class="material-symbols-outlined">restart_alt</span> Restaurar padrões</button>
                <button type="submit" class="btn-add-type"><span class="material-symbols-outlined">save</span> Salvar intervalos</button>
            </div>
        </form>

        <!-- Sessão -->
        <form class="system-settings-form" id="perfSessionForm" style="margin-top:16px;border-top:1px solid var(--border,#e5e7eb);padding-top:16px">
            <h4 style="margin:0 0 12px;font-size:var(--text-base,0.875rem);font-weight:700;color:var(--color-text,#111827);display:flex;align-items:center;gap:8px;">
                <span class="material-symbols-outlined" style="font-size:1.125rem;color:var(--custom-primary,#2f86d3)">timer</span>
                Timeout de inatividade da sessão
            </h4>

            <!-- Toggle ON/OFF (mesmo padrão do modo automático) -->
            <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px;">
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:var(--text-base,0.875rem);font-weight:600">
                    <span class="perf-toggle-track<?= ((string)($perfCfg['session_idle_timeout_enabled'] ?? '1') === '1') ? ' on' : '' ?>" id="perfSessionToggleTrack"><span class="perf-toggle-thumb"></span></span>
                    <span id="perfSessionToggleLabel"><?= ((string)($perfCfg['session_idle_timeout_enabled'] ?? '1') === '1') ? 'Timeout de inatividade ativado' : 'Timeout de inatividade desativado' ?></span>
                </label>
            </div>

            <div style="padding:10px 12px;background:var(--custom-primary-soft,#eff6ff);border:1px solid var(--custom-primary-border,#bfdbfe);border-radius:8px;margin-bottom:14px;font-size:var(--text-sm,12px);color:var(--custom-primary-text,#1e40af);line-height:1.6">
                <strong>Como funciona:</strong> quando ativo, sessões sem atividade pelo tempo abaixo são encerradas automaticamente e o usuário precisa logar de novo. Quando desligado, a sessão segue válida até logout explícito ou expiração do cookie.
            </div>

            <div class="cfg-field-row" id="perfSessionTimeoutRow">
                <label style="flex:1">
                    Tempo limite (segundos)
                    <input type="number" id="perfSessionTimeout" data-default="900" min="60" max="7200" step="60" value="<?= (int)($perfCfg['session_idle_timeout_seconds'] ?? 900) ?>" style="width:140px">
                    <small>Mín. 60s · Máx. 7200s (2h) · padrão: <strong>900s (15 min)</strong></small>
                </label>
            </div>
            <div class="dynamic-form-actions system-settings-actions">
                <button type="submit" class="btn-add-type"><span class="material-symbols-outlined">save</span> Salvar sessão</button>
            </div>
        </form>

        <!-- Métricas de Uso do Sistema -->
        <div style="margin-top:18px;border-top:1px solid var(--border,#e5e7eb);padding-top:16px">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap;gap:8px">
                <div style="display:flex;align-items:center;gap:8px">
                    <span class="material-symbols-outlined" style="color:var(--custom-primary,#22c55e);font-size:20px">bar_chart_4_bars</span>
                    <strong style="font-size:13px;color:#1e293b">Métricas de Uso do Sistema</strong>
                </div>
                <div style="display:flex;align-items:center;gap:8px">
                    <select id="usageDays" style="font-size:12px;padding:4px 8px;border:1.5px solid #e2e8f0;border-radius:6px;background:#fff;">
                        <option value="7">7 dias</option>
                        <option value="30" selected>30 dias</option>
                        <option value="90">90 dias</option>
                    </select>
                    <button type="button" class="btn-secondary" id="btnPerfUsage" style="font-size:12px;padding:5px 12px">
                        <span class="material-symbols-outlined" style="font-size:15px">refresh</span>
                        Carregar métricas
                    </button>
                </div>
            </div>
            <div class="usage-grid" id="usageGrid" style="display:none">
                <div class="usage-card">
                    <div class="usage-card-head"><span class="material-symbols-outlined">table_rows</span> Paginação — Chamados</div>
                    <div class="usage-card-body" id="usagePaginacao"><span class="usage-loading">...</span></div>
                </div>
                <div class="usage-card">
                    <div class="usage-card-head"><span class="material-symbols-outlined">bolt</span> Automação</div>
                    <div class="usage-card-body" id="usageAutomacao"><span class="usage-loading">...</span></div>
                </div>
                <div class="usage-card">
                    <div class="usage-card-head"><span class="material-symbols-outlined">webhook</span> Webhooks de Entrada</div>
                    <div class="usage-card-body" id="usageWebhooks"><span class="usage-loading">...</span></div>
                </div>
                <div class="usage-card">
                    <div class="usage-card-head"><span class="material-symbols-outlined">schedule</span> Jobs Agendados</div>
                    <div class="usage-card-body" id="usageJobs"><span class="usage-loading">...</span></div>
                </div>
                <div class="usage-card">
                    <div class="usage-card-head"><span class="material-symbols-outlined">mail</span> E-mails → Chamados</div>
                    <div class="usage-card-body" id="usageEmails"><span class="usage-loading">...</span></div>
                </div>
            </div>
        </div>
    </div>
</details>

<style>
.perf-toggle-track{width:44px;height:24px;background:var(--border,#d1d5db);border-radius:12px;position:relative;cursor:pointer;transition:background .2s;display:inline-block}
.perf-toggle-track.on{background:#10b981}
.perf-toggle-thumb{position:absolute;top:3px;left:3px;width:18px;height:18px;background:#fff;border-radius:50%;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.25)}
.perf-toggle-track.on .perf-toggle-thumb{left:23px}
</style>

<script>
(function(){
    var API = 'includes/api/admin/admin_performance_settings.php';
    var CSRF = window.CSRF_TOKEN || '';
    var autoOn = false;
    function toast(m,t){ if (window.showToast) window.showToast(m, t||'success'); }
    function fmtSec(ms){ return (ms/1000).toFixed(1)+'s'; }
    var PAGES = ['home','admin','chamados','openticket','users','notificacoes'];

    var track = document.getElementById('perfToggleTrack');
    var label = document.getElementById('perfAutoLabel');
    var statusEl = document.getElementById('perfAutoStatus');

    function setToggle(on){
        autoOn = !!on;
        if (track) track.classList.toggle('on', !!on);
        if (label) label.textContent = on ? 'Modo automático ativado' : 'Modo automático desativado';
        PAGES.forEach(function(p){
            var inp = document.getElementById('perfPoll_'+p);
            if (inp){ inp.disabled = !!on; inp.style.opacity = on?'0.5':'1'; }
        });
    }

    function loadPerf(){
        if (!statusEl) return;
        statusEl.innerHTML = '<span class="material-symbols-outlined" style="font-size:0.9375rem;vertical-align:middle">autorenew</span> Consultando métricas...';
        fetch(API + '?action=get').then(function(r){ return r.json(); }).then(function(d){
            if (!d.success){ statusEl.textContent = 'Erro ao carregar.'; return; }
            var s = d.settings, recs = d.recommendations || {};
            setToggle(s.perf_auto_mode === '1');
            PAGES.forEach(function(p){
                var inp = document.getElementById('perfPoll_'+p);
                if (inp && s['perf_poll_'+p]) inp.value = s['perf_poll_'+p];
                var b = document.getElementById('perfRec_'+p);
                if (b && recs[p] && recs[p].change){ b.textContent = 'Recomendado: '+fmtSec(recs[p].recommended_ms); b.style.display='inline'; }
                else if (b){ b.style.display='none'; }
            });
            var st = document.getElementById('perfSessionTimeout');
            if (st && s.session_idle_timeout_seconds) st.value = s.session_idle_timeout_seconds;
            var changes = Object.keys(recs).filter(function(p){ return recs[p].change; });
            var lastAdj = s.perf_auto_last_adjusted ? ' · Último ajuste: '+s.perf_auto_last_adjusted : '';
            statusEl.innerHTML = '<span class="material-symbols-outlined" style="font-size:0.9375rem;vertical-align:middle">people</span> <strong>'+d.active_users+'</strong> usuários ativos · '+d.current_hour+'h'+
                (changes.length ? ' · <strong style="color:var(--color-warning-hover,#d97706)">'+changes.length+' ajuste(s) recomendado(s)</strong>' : ' · <span style="color:var(--color-success,#10b981)">Configuração ideal</span>')+lastAdj;
        }).catch(function(){ statusEl.textContent = 'Erro de comunicação.'; });
    }

    if (track){
        track.addEventListener('click', function(){
            var nv = !autoOn; setToggle(nv);
            fetch(API+'?action=save', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({perf_auto_mode:nv?'1':'0',csrf_token:CSRF})})
                .then(function(r){return r.json();}).then(function(){ toast(nv?'Modo automático ativado':'Modo automático desativado'); if(nv) autoTune(); })
                .catch(function(){ setToggle(!nv); toast('Erro ao alterar modo.', 'error'); });
        });
    }

    function autoTune(done){
        fetch(API+'?action=auto_tune', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf_token:CSRF})})
            .then(function(r){return r.json();}).then(function(d){ toast('Otimização aplicada — '+d.active_users+' usuários ativos'); loadPerf(); if(done)done(); })
            .catch(function(){ if(done)done(); });
    }
    var bt = document.getElementById('btnPerfAutoTune');
    if (bt) bt.addEventListener('click', function(){ bt.disabled=true; autoTune(function(){ bt.disabled=false; }); });

    var pollForm = document.getElementById('perfPollForm');
    if (pollForm) pollForm.addEventListener('submit', function(e){
        e.preventDefault();
        var payload = { perf_auto_mode:'0', csrf_token: CSRF };
        PAGES.forEach(function(p){ var inp=document.getElementById('perfPoll_'+p); if(inp) payload['perf_poll_'+p]=inp.value; });
        fetch(API+'?action=save', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)})
            .then(function(r){return r.json();}).then(function(d){
                if (!d.success) { toast('Erro ao salvar', 'error'); return; }
                setToggle(false);
                // Aplica os valores efetivamente salvos (já respeitando o mínimo/padrão por página)
                if (d.saved) {
                    PAGES.forEach(function(p){
                        var inp = document.getElementById('perfPoll_'+p);
                        if (inp && d.saved['perf_poll_'+p]) {
                            inp.value = d.saved['perf_poll_'+p];
                            var sp = inp.parentElement.querySelector('span');
                            if (sp) sp.textContent = 'ms ('+fmtSec(parseInt(inp.value)||0)+')';
                        }
                    });
                }
                if (d.ajustados && d.ajustados.length) {
                    toast('Salvo. ' + d.ajustados.length + ' valor(es) abaixo do mínimo foram ajustados ao padrão.', 'info');
                } else {
                    toast('Intervalos salvos!', 'success');
                }
            })
            .catch(function(){ toast('Erro de comunicação.', 'error'); });
    });

    // Toggle ON/OFF do timeout de sessão (mesmo padrão visual do modo automático)
    var sessTrack = document.getElementById('perfSessionToggleTrack');
    var sessLabel = document.getElementById('perfSessionToggleLabel');
    var sessRow   = document.getElementById('perfSessionTimeoutRow');
    var sessEnabled = sessTrack ? sessTrack.classList.contains('on') : true;

    function setSessionToggle(on){
        sessEnabled = !!on;
        if (sessTrack) sessTrack.classList.toggle('on', sessEnabled);
        if (sessLabel) sessLabel.textContent = sessEnabled
            ? 'Timeout de inatividade ativado'
            : 'Timeout de inatividade desativado';
        if (sessRow) sessRow.style.opacity = sessEnabled ? '1' : '0.5';
    }
    setSessionToggle(sessEnabled);

    if (sessTrack) sessTrack.addEventListener('click', function(){ setSessionToggle(!sessEnabled); });

    var sessForm = document.getElementById('perfSessionForm');
    if (sessForm) sessForm.addEventListener('submit', function(e){
        e.preventDefault();
        var st = document.getElementById('perfSessionTimeout');
        var payload = {
            session_idle_timeout_seconds: st.value,
            session_idle_timeout_enabled: sessEnabled ? '1' : '0',
            csrf_token: CSRF
        };
        fetch(API+'?action=save', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)})
            .then(function(r){return r.json();}).then(function(d){ toast(d.success?'Configurações de sessão salvas!':'Erro ao salvar', d.success?'success':'error'); })
            .catch(function(){ toast('Erro de comunicação.', 'error'); });
    });

    document.querySelectorAll('.perf-poll-input').forEach(function(inp){
        inp.addEventListener('input', function(){
            var sp = inp.parentElement.querySelector('span'); if (sp) sp.textContent = 'ms ('+fmtSec(parseInt(inp.value)||0)+')';
        });
    });

    // Restaurar padrões: preenche cada input com seu data-default (não salva sozinho)
    var btnRestore = document.getElementById('btnPerfRestoreDefaults');
    if (btnRestore) btnRestore.addEventListener('click', function(){
        document.querySelectorAll('.perf-poll-input').forEach(function(inp){
            var d = inp.getAttribute('data-default');
            if (d) {
                inp.value = d;
                var sp = inp.parentElement.querySelector('span');
                if (sp) sp.textContent = 'ms ('+fmtSec(parseInt(d)||0)+')';
            }
        });
        var st = document.getElementById('perfSessionTimeout');
        if (st && st.getAttribute('data-default')) st.value = st.getAttribute('data-default');
        if (typeof setToggle === 'function') setToggle(false);
        if (window.showToast) showToast('Valores padrão preenchidos. Clique em Salvar para aplicar.', 'info');
    });

    // Carrega ao abrir o accordion
    var acc = document.getElementById('accordionPerformance');
    if (acc) acc.addEventListener('toggle', function(){ if (acc.open) loadPerf(); });
})();
</script>

<details class="server-accordion" id="perfAccordion">
    <summary>
        <span class="material-symbols-outlined">speed</span>
        <div>
            <strong>Performance &amp; Monitoramento</strong>
            <small>Mede tempo de resposta, queries lentas, memória e métricas reais do usuário (RUM).</small>
        </div>
        <span id="perfStatusBadge" class="perf-status-badge perf-status-unknown" title="Clique para expandir e verificar">
            <span class="material-symbols-outlined">radio_button_unchecked</span>
            <span id="perfStatusText">verificando...</span>
        </span>
    </summary>
    <div class="server-accordion-body">

        <!-- Card: Monitoramento Detalhado -->
        <div class="perf-deep-card">
            <span class="material-symbols-outlined perf-deep-icon">analytics</span>
            <div class="perf-deep-info">
                <strong>Monitoramento Detalhado</strong>
                <small>Quando ativo: rastreia todas as queries SQL (contador, tempo total e slow queries) e coleta métricas reais do navegador (FCP, LCP, TTI) em todas as páginas.</small>
            </div>
            <div class="perf-deep-toggle-wrap">
                <label class="perf-toggle">
                    <input type="checkbox" id="perfDeepInput" <?= $perfDeepEnabled ? 'checked' : '' ?> style="display:none">
                    <span class="perf-toggle-track<?= $perfDeepEnabled ? ' on' : '' ?>" id="perfDeepTrack"><span class="perf-toggle-thumb"></span></span>
                </label>
                <span class="perf-toggle-label" id="perfDeepLabel"><?= $perfDeepEnabled ? 'Ativado' : 'Desativado' ?></span>
            </div>
        </div>

        <div class="perf-toolbar">
            <div class="perf-filters">
                <label>Período:
                    <select id="perfPeriod">
                        <option value="1h">Última 1 hora</option>
                        <option value="24h" selected>Últimas 24 horas</option>
                        <option value="7d">Últimos 7 dias</option>
                        <option value="30d">Últimos 30 dias</option>
                    </select>
                </label>
                <label>Rota contém:
                    <input type="text" id="perfRoute" placeholder="ex: chamados">
                </label>
                <label>Usuário ID:
                    <input type="number" id="perfUserId" placeholder="opcional">
                </label>
                <button type="button" class="btn-add-type" id="btnPerfRefresh">
                    <span class="material-symbols-outlined">refresh</span>
                    Atualizar
                </button>
            </div>
            <div class="perf-actions">
                <button type="button" class="btn-secondary" id="btnPerfInit">
                    <span class="material-symbols-outlined">build</span>
                    Inicializar tabela
                </button>
                <button type="button" class="btn-secondary" id="btnPerfExport">
                    <span class="material-symbols-outlined">download</span>
                    CSV
                </button>
                <button type="button" class="btn-secondary" id="btnPerfPurge">
                    <span class="material-symbols-outlined">cleaning_services</span>
                    Limpar > 30 dias
                </button>
            </div>
        </div>
        <div class="perf-kpis" id="perfKpis">
            <div class="perf-kpi-empty">Clique em <strong>Atualizar</strong> para carregar métricas.</div>
        </div>
        <div class="perf-section" id="perfTimelineSection" style="display:none">
            <h4><span class="material-symbols-outlined">timeline</span> Linha do tempo (últimas 24h)</h4>
            <canvas id="perfTimelineChart" height="120"></canvas>
        </div>
        <div class="perf-section" id="perfSlowPagesSection" style="display:none">
            <h4><span class="material-symbols-outlined">slow_motion_video</span> Páginas mais lentas</h4>
            <div class="perf-table-wrap">
                <table class="perf-table" id="perfSlowPagesTable">
                    <thead><tr>
                        <th>Rota</th><th>Reqs</th><th>Média (ms)</th><th>Máx (ms)</th><th>Queries/req</th><th>Pico memória (MB)</th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div class="perf-section" id="perfSlowQueriesSection" style="display:none">
            <h4><span class="material-symbols-outlined">storage</span> Queries mais lentas (agregadas)</h4>
            <div class="perf-table-wrap">
                <table class="perf-table" id="perfSlowQueriesTable">
                    <thead><tr>
                        <th>SQL (normalizada)</th><th>Ocorrências</th><th>Média (ms)</th><th>Máx (ms)</th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div class="perf-section" id="perfRecentSection" style="display:none">
            <h4><span class="material-symbols-outlined">history</span> Requests recentes</h4>
            <div class="perf-table-wrap">
                <table class="perf-table" id="perfRecentTable">
                    <thead><tr>
                        <th>Data</th><th>Rota</th><th>Método</th><th>Duração</th><th>Queries</th><th>Memória</th><th>Status</th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</details>

<style>
.perf-toolbar {
    display: flex; align-items: center; justify-content: space-between;
    gap: 12px; flex-wrap: wrap; margin-bottom: 16px;
    padding: 12px 14px; background: #f8fafc; border-radius: 10px;
    border: 1px solid #e2e8f0;
}
.perf-filters, .perf-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.perf-filters label { display: flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; color: #334155; }
.perf-filters input, .perf-filters select {
    padding: 5px 10px; border: 1.5px solid #e2e8f0; border-radius: 6px;
    font-size: 12px; background: #fff; min-width: 100px;
}
.perf-filters input:focus, .perf-filters select:focus {
    border-color: var(--custom-primary); outline: none;
    box-shadow: 0 0 0 3px var(--custom-primary-shadow, rgba(16,185,129,.15));
}

.perf-kpi-empty { padding: 28px; color: #94a3b8; font-size: 14px; text-align: center; }

.perf-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}
.perf-kpi {
    padding: 14px 16px; border-radius: 10px; background: #fff;
    border: 1.5px solid #e2e8f0;
    display: flex; align-items: center; gap: 12px;
    min-width: 0;
    min-height: 72px;        /* TODOS os cards na mesma altura */
    transition: border-color .2s;
}
.perf-kpi:hover { border-color: var(--custom-primary); }
.perf-kpi > .material-symbols-outlined {
    font-size: 26px;
    color: var(--custom-primary);
    flex: 0 0 26px;          /* trava o ícone em 26px de largura */
    width: 26px;
    max-width: 26px;
    text-align: center;
    overflow: hidden;        /* se o nome do ícone não existir, não vaza como texto */
}
.perf-kpi > div {
    min-width: 0;
    flex: 1 1 0;             /* explícito: grow + shrink + basis 0 */
    width: 100%;
    display: flex; flex-direction: column; justify-content: center;
}
.perf-kpi strong {
    display: block; font-size: 20px; font-weight: 800;
    line-height: 1.15; color: #1a1a2e;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.perf-kpi span {
    display: -webkit-box;
    -webkit-line-clamp: 2;       /* máximo 2 linhas */
    -webkit-box-orient: vertical;
    overflow: hidden;
    font-size: 11px; color: #64748b; font-weight: 600;
    line-height: 1.25;
    overflow-wrap: break-word;   /* só quebra se palavra exceder a largura */
    word-break: normal;          /* NÃO quebra letra por letra */
}
.perf-kpi.warn   { border-color: #fde68a; background: #fffbeb; }
.perf-kpi.warn .material-symbols-outlined { color: #f59e0b; }
.perf-kpi.bad    { border-color: #fca5a5; background: #fef2f2; }
.perf-kpi.bad .material-symbols-outlined  { color: #ef4444; }

/* Feedback visual dos botões de ação */
.perf-spinner-inline {
    display: inline-block; width: 14px; height: 14px;
    border: 2px solid currentColor; border-top-color: transparent;
    border-radius: 50%; vertical-align: middle;
    animation: perfSpin .7s linear infinite; margin-right: 4px;
}
@keyframes perfSpin { to { transform: rotate(360deg); } }
.perf-btn-loading {
    opacity: 0.85; cursor: wait;
    border-color: var(--custom-primary) !important;
    color: var(--custom-primary) !important;
}
.perf-btn-ok {
    background: var(--custom-primary-soft, #d1fae5) !important;
    border-color: var(--custom-primary) !important;
    color: var(--custom-primary-dark) !important;
}
.perf-btn-ok .material-symbols-outlined {
    color: var(--custom-primary) !important;
    font-size: 16px; vertical-align: middle; margin-right: 4px;
}

.perf-status-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600;
    white-space: nowrap; justify-self: end;
    transition: background .3s, color .3s;
}
.perf-status-badge .material-symbols-outlined { font-size: 14px; }
.perf-status-unknown { background: #f1f5f9; color: #64748b; }
.perf-status-active  { background: #d1fae5; color: #065f46; }
.perf-status-empty   { background: #fef3c7; color: #92400e; }
.perf-status-error   { background: #fee2e2; color: #991b1b; }
[data-theme="dark"] .perf-status-unknown { background: #1e293b; color: #94a3b8; }
[data-theme="dark"] .perf-status-active  { background: #064e3b; color: #6ee7b7; }
[data-theme="dark"] .perf-status-empty   { background: #451a03; color: #fcd34d; }
[data-theme="dark"] .perf-status-error   { background: #450a0a; color: #fca5a5; }

.perf-section {
    margin-top: 18px; padding: 14px; border: 1px solid #e2e8f0;
    border-radius: 10px; background: #fff;
}
.perf-section h4 {
    margin: 0 0 12px; display: flex; align-items: center; gap: 8px;
    font-size: 14px; font-weight: 700; color: #1a1a2e;
}
.perf-section h4 .material-symbols-outlined { color: var(--custom-primary); font-size: 20px; }

.perf-table-wrap { overflow-x: auto; }
.perf-table { width: 100%; border-collapse: collapse; font-size: 12px; }
.perf-table th {
    text-align: left; padding: 8px 10px; background: #f1f5f9;
    color: #475569; font-weight: 700; border-bottom: 2px solid #e2e8f0;
    text-transform: uppercase; font-size: 10px; letter-spacing: .04em;
}
.perf-table td {
    padding: 8px 10px; border-bottom: 1px solid #f1f5f9; color: #374151;
}
.perf-table tbody tr:hover { background: #f8fafc; }
.perf-table .perf-route { font-family: monospace; font-size: 11px; max-width: 350px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.perf-table .perf-sql   { font-family: monospace; font-size: 11px; max-width: 500px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.perf-table .perf-num   { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
.perf-table .perf-fast  { color: #16a34a; }
.perf-table .perf-warn  { color: #ea580c; }
.perf-table .perf-bad   { color: #dc2626; font-weight: 700; }

[data-theme="dark"] .perf-toolbar  { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .perf-kpi      { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .perf-kpi strong { color: #e2e8f0; }
[data-theme="dark"] .perf-section  { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .perf-table th { background: #0f172a; color: #94a3b8; }
[data-theme="dark"] .perf-table td { color: #cbd5e1; border-color: #1e293b; }
/* Card monitoramento detalhado */
.perf-deep-card {
    display: flex; align-items: center; gap: 14px;
    padding: 14px 16px; margin-bottom: 16px;
    background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px;
}
.perf-deep-card.inactive { background: #f8fafc; border-color: #e2e8f0; }
.perf-deep-icon { font-size: 28px; color: #16a34a; flex-shrink: 0; }
.perf-deep-card.inactive .perf-deep-icon { color: #94a3b8; }
.perf-deep-info { flex: 1; }
.perf-deep-info strong { display: block; font-size: 13px; color: #15803d; margin-bottom: 2px; }
.perf-deep-card.inactive .perf-deep-info strong { color: #475569; }
.perf-deep-info small { font-size: 11px; color: #64748b; line-height: 1.4; }
.perf-deep-toggle-wrap { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
.perf-toggle-label { font-size: 12px; font-weight: 600; color: #64748b; min-width: 64px; }
[data-theme="dark"] .perf-deep-card { background: #052e16; border-color: #166534; }
[data-theme="dark"] .perf-deep-card.inactive { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .perf-deep-info strong { color: #4ade80; }
[data-theme="dark"] .perf-deep-card.inactive .perf-deep-info strong { color: #94a3b8; }
.usage-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-top: 4px; }
.usage-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.usage-card-head { display: flex; align-items: center; gap: 6px; padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 12px; font-weight: 700; color: #334155; }
.usage-card-head .material-symbols-outlined { font-size: 16px; color: var(--custom-primary, #22c55e); }
.usage-card-body { padding: 12px 14px; }
.usage-loading { color: #94a3b8; font-size: 12px; }
.usage-stat { display: flex; justify-content: space-between; align-items: center; padding: 5px 0; font-size: 12px; color: #475569; border-bottom: 1px solid #f1f5f9; }
.usage-stat:last-child { border-bottom: none; }
.usage-stat strong { font-variant-numeric: tabular-nums; color: #1e293b; font-size: 14px; }
.usage-stat.warn strong { color: #ea580c; }
.usage-stat.bad strong  { color: #dc2626; }
.usage-bar-wrap { margin-top: 4px; }
.usage-bar-row { display: flex; align-items: center; gap: 8px; margin-bottom: 5px; font-size: 11px; color: #64748b; }
.usage-bar-row span:first-child { min-width: 40px; text-align: right; font-weight: 600; color: #334155; }
.usage-bar { flex: 1; height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden; }
.usage-bar-fill { height: 100%; background: var(--custom-gradient, linear-gradient(90deg,#22c55e,#16a34a)); border-radius: 4px; transition: width .4s; }
.usage-bar-fill.p1 { background: var(--custom-gradient, linear-gradient(90deg,#22c55e,#16a34a)); }
.usage-bar-fill.p2 { background: linear-gradient(90deg,#3b82f6,#1d4ed8); }
.usage-bar-fill.pN { background: linear-gradient(90deg,#f59e0b,#d97706); }
[data-theme="dark"] .usage-card { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .usage-card-head { background: #0f172a; border-color: #334155; color: #e2e8f0; }
[data-theme="dark"] .usage-stat { color: #94a3b8; border-color: #334155; }
[data-theme="dark"] .usage-stat strong { color: #e2e8f0; }
[data-theme="dark"] .usage-bar { background: #334155; }
</style>
<script>
(function () {
'use strict';

var perfApi     = 'includes/api/admin/performance_metrics.php';
var perfCfgApi  = 'includes/api/admin/admin_performance_settings.php';
var perfLoaded  = false;

// ---- Toggle: Monitoramento Detalhado ----
(function () {
    var track  = document.getElementById('perfDeepTrack');
    var input  = document.getElementById('perfDeepInput');
    var label  = document.getElementById('perfDeepLabel');
    var card   = track ? track.closest('.perf-deep-card') : null;
    if (!track) return;

    function applyState(enabled) {
        track.classList.toggle('on', enabled);
        label.textContent = enabled ? 'Ativado' : 'Desativado';
        if (card) card.classList.toggle('inactive', !enabled);
    }

    track.addEventListener('click', function () {
        var next = !track.classList.contains('on');
        applyState(next);
        fetch(perfCfgApi + '?action=save_profiling', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ enabled: next, csrf_token: window.CSRF_TOKEN || '' })
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d.success) {
                applyState(!next); // reverte
                window.showToast && window.showToast('Erro ao salvar configuração', 'error');
                return;
            }
            applyState(d.enabled);
            window.showToast && window.showToast(
                d.enabled ? 'Monitoramento detalhado ativado' : 'Monitoramento detalhado desativado',
                d.enabled ? 'success' : 'info'
            );
        })
        .catch(function () {
            applyState(!next);
            window.showToast && window.showToast('Erro de comunicação', 'error');
        });
    });

    // Estado inicial do card
    applyState(track.classList.contains('on'));
})();

// ---- Status badge (visível mesmo com accordion fechado) ----
function perfSetBadge(state, text) {
    var badge = document.getElementById('perfStatusBadge');
    var label = document.getElementById('perfStatusText');
    if (!badge || !label) return;
    badge.className = 'perf-status-badge perf-status-' + state;
    var icons = { active: 'check_circle', empty: 'warning', error: 'error', unknown: 'radio_button_unchecked' };
    badge.querySelector('.material-symbols-outlined').textContent = icons[state] || 'radio_button_unchecked';
    label.textContent = text;
}

function perfCheckStatus() {
    fetch(perfApi + '?action=status', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d.success) { perfSetBadge('error', 'erro'); return; }
            var count = d.total_rows || 0;
            var recent = d.recent_rows || 0;
            if (count === 0) {
                perfSetBadge('empty', 'sem dados');
            } else if (recent > 0) {
                perfSetBadge('active', 'ativo · ' + count + ' reg.');
            } else {
                perfSetBadge('empty', 'parado · ' + count + ' reg.');
            }
        })
        .catch(function () { perfSetBadge('error', 'indisponível'); });
}

// Verifica status ao carregar (accordion pode estar fechado)
perfCheckStatus();

document.getElementById('perfAccordion').addEventListener('toggle', function () {
    if (this.open && !perfLoaded) { perfLoaded = true; perfRefresh(); }
});

document.getElementById('btnPerfRefresh').addEventListener('click', function () {
    var btn = this;
    var originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.classList.add('perf-btn-loading');
    btn.innerHTML = '<span class="perf-spinner-inline"></span> Atualizando...';
    perfRefresh().finally(function () {
        btn.disabled = false;
        btn.classList.remove('perf-btn-loading');
        btn.innerHTML = originalHtml;
    });
});

document.getElementById('btnPerfInit').addEventListener('click', function () {
    var btn = this;
    var originalHtml = btn.innerHTML;

    // Feedback visual imediato — usuário vê o que está acontecendo
    btn.disabled = true;
    btn.classList.add('perf-btn-loading');
    btn.innerHTML = '<span class="perf-spinner-inline"></span> Inicializando tabela...';
    window.showToast && window.showToast('Inicializando tabela performance_log...', 'info');

    fetch(perfApi + '?action=init', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            btn.disabled = false;
            btn.classList.remove('perf-btn-loading');
            if (d.success) {
                // Estado visual de sucesso por 2s
                btn.innerHTML = '<span class="material-symbols-outlined">check_circle</span> Tabela pronta';
                btn.classList.add('perf-btn-ok');
                window.showToast && window.showToast(d.message || 'Tabela inicializada com sucesso', 'success');
                perfCheckStatus();
                setTimeout(function () {
                    btn.classList.remove('perf-btn-ok');
                    btn.innerHTML = originalHtml;
                }, 2500);
                perfRefresh();
            } else {
                btn.innerHTML = originalHtml;
                window.showToast && window.showToast(d.error || 'Erro ao inicializar', 'error');
            }
        })
        .catch(function (e) {
            btn.disabled = false;
            btn.classList.remove('perf-btn-loading');
            btn.innerHTML = originalHtml;
            window.showToast && window.showToast('Erro de comunicação: ' + e.message, 'error');
        });
});

document.getElementById('btnPerfExport').addEventListener('click', function () {
    var qs = perfBuildQuery();
    window.location.href = perfApi + '?action=export_csv&' + qs;
});

document.getElementById('btnPerfPurge').addEventListener('click', async function () {
    var btn = this;

    // Confirmação via confirmDialog (premissa: zero confirm nativo)
    var ok = window.confirmDialog
        ? await window.confirmDialog({
              type: 'warning',
              title: 'Limpar logs antigos',
              message: 'Remover registros de performance com mais de 30 dias? Esta ação não pode ser desfeita.'
          })
        : true;
    if (!ok) return;

    var originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.classList.add('perf-btn-loading');
    btn.innerHTML = '<span class="perf-spinner-inline"></span> Limpando...';

    var fd = new FormData(); fd.append('days', '30');
    fetch(perfApi + '?action=purge', { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            btn.disabled = false;
            btn.classList.remove('perf-btn-loading');
            btn.innerHTML = originalHtml;
            if (d.success) {
                window.showToast && window.showToast(d.deleted + ' registros removidos', 'success');
                perfRefresh();
            } else {
                window.showToast && window.showToast(d.error || 'Erro ao limpar', 'error');
            }
        })
        .catch(function (e) {
            btn.disabled = false;
            btn.classList.remove('perf-btn-loading');
            btn.innerHTML = originalHtml;
            window.showToast && window.showToast('Erro: ' + e.message, 'error');
        });
});

function perfBuildQuery() {
    var params = new URLSearchParams();
    params.set('period', document.getElementById('perfPeriod').value);
    var route = document.getElementById('perfRoute').value.trim();
    var uid   = document.getElementById('perfUserId').value.trim();
    if (route) params.set('route', route);
    if (uid)   params.set('user_id', uid);
    return params.toString();
}

function perfRefresh() {
    var qs = perfBuildQuery();
    return Promise.all([
        fetch(perfApi + '?action=overview&' + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }),
        fetch(perfApi + '?action=slow_pages&' + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }),
        fetch(perfApi + '?action=slow_queries&' + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }),
        fetch(perfApi + '?action=recent&' + qs + '&limit=50', { credentials: 'same-origin' }).then(function (r) { return r.json(); })
    ]).then(function (results) {
        perfRenderKpis(results[0]);
        perfRenderSlowPages(results[1]);
        perfRenderSlowQueries(results[2]);
        perfRenderRecent(results[3]);
        perfRenderTimeline(results[0]);
    }).catch(function (e) {
        window.showToast && window.showToast('Erro ao carregar métricas: ' + e.message, 'error');
    });
}

function perfRenderKpis(d) {
    if (!d.success) {
        document.getElementById('perfKpis').innerHTML =
            '<div class="perf-kpi-empty">' + (d.error || 'Sem dados — tabela pode não existir. Clique em "Inicializar tabela".') + '</div>';
        return;
    }
    var k = d.kpis || {};
    if (!k.total_requests) {
        document.getElementById('perfKpis').innerHTML =
            '<div class="perf-kpi-empty">' +
            '<strong>Nenhuma request registrada no período selecionado.</strong><br>' +
            'O profiler só grava requests com duração <strong>maior que 200ms</strong> (evita ruído).<br>' +
            '<small>Passos: 1) clique em "Inicializar tabela" (se primeira vez) → 2) navegue pelo sistema → 3) volte aqui e clique em "Atualizar".</small>' +
            '</div>';
        // Sem dados → esconde gráfico e tabelas
        document.getElementById('perfTimelineSection').style.display = 'none';
        document.getElementById('perfSlowPagesSection').style.display = 'none';
        document.getElementById('perfSlowQueriesSection').style.display = 'none';
        document.getElementById('perfRecentSection').style.display = 'none';
        return;
    }
    var p95Cls = k.p95_duration > 3000 ? 'bad' : (k.p95_duration > 1000 ? 'warn' : '');
    var slowCls = k.very_slow_count > 0 ? 'bad' : (k.slow_count > 0 ? 'warn' : '');
    document.getElementById('perfKpis').innerHTML =
        kpi('analytics',     k.total_requests,                       'Requests',           '') +
        kpi('schedule',      Math.round(k.avg_duration || 0) + ' ms', 'Duração média',     '') +
        kpi('show_chart',    Math.round(k.p50_duration || 0) + ' ms', 'Mediana p50',       '') +
        kpi('trending_up',   Math.round(k.p95_duration || 0) + ' ms', 'Percentil 95',      p95Cls) +
        kpi('warning',       Math.round(k.p99_duration || 0) + ' ms', 'Percentil 99',      p95Cls) +
        kpi('slow_motion_video', k.slow_count,                       'Lentas > 1s',       slowCls) +
        kpi('error',         k.very_slow_count,                     'Críticas > 3s',     slowCls) +
        kpi('memory',        Math.round((k.max_memory_kb || 0) / 1024) + ' MB', 'Pico de memória', '') +
        kpi('storage',       Math.round(k.avg_queries || 0),         'Média de queries',  '') +
        kpi('people',        k.unique_users || 0,                    'Usuários únicos',   '');
}

function kpi(icon, value, label, cls) {
    return '<div class="perf-kpi ' + cls + '"><span class="material-symbols-outlined">' + icon + '</span>' +
           '<div><strong>' + value + '</strong><span>' + label + '</span></div></div>';
}

function perfRenderSlowPages(d) {
    if (!d.success || !d.pages || !d.pages.length) {
        document.getElementById('perfSlowPagesSection').style.display = 'none';
        return;
    }
    document.getElementById('perfSlowPagesSection').style.display = '';
    var html = '';
    d.pages.forEach(function (p) {
        var avg = Math.round(p.avg_ms);
        var max = Math.round(p.max_ms);
        var cls = avg > 3000 ? 'perf-bad' : (avg > 1000 ? 'perf-warn' : 'perf-fast');
        html += '<tr>' +
            '<td class="perf-route" title="' + esc(p.route) + '">' + esc(p.route) + '</td>' +
            '<td class="perf-num">' + p.reqs + '</td>' +
            '<td class="perf-num ' + cls + '">' + avg + '</td>' +
            '<td class="perf-num">' + max + '</td>' +
            '<td class="perf-num">' + Math.round(p.avg_queries || 0) + '</td>' +
            '<td class="perf-num">' + (Math.round((p.max_memory_kb || 0) / 1024 * 10) / 10) + '</td>' +
            '</tr>';
    });
    document.querySelector('#perfSlowPagesTable tbody').innerHTML = html;
}

function perfRenderSlowQueries(d) {
    if (!d.success || !d.queries || !d.queries.length) {
        document.getElementById('perfSlowQueriesSection').style.display = 'none';
        return;
    }
    document.getElementById('perfSlowQueriesSection').style.display = '';
    var html = '';
    d.queries.forEach(function (q) {
        var cls = q.avg_ms > 200 ? 'perf-bad' : (q.avg_ms > 100 ? 'perf-warn' : 'perf-fast');
        html += '<tr>' +
            '<td class="perf-sql" title="' + esc(q.sql) + '">' + esc(q.sql) + '</td>' +
            '<td class="perf-num">' + q.count + '</td>' +
            '<td class="perf-num ' + cls + '">' + q.avg_ms + '</td>' +
            '<td class="perf-num">' + Math.round(q.max_ms) + '</td>' +
            '</tr>';
    });
    document.querySelector('#perfSlowQueriesTable tbody').innerHTML = html;
}

function perfRenderRecent(d) {
    if (!d.success || !d.requests || !d.requests.length) {
        document.getElementById('perfRecentSection').style.display = 'none';
        return;
    }
    document.getElementById('perfRecentSection').style.display = '';
    var html = '';
    d.requests.forEach(function (r) {
        var cls = r.duration_ms > 3000 ? 'perf-bad' : (r.duration_ms > 1000 ? 'perf-warn' : 'perf-fast');
        var stCls = r.status_code >= 500 ? 'perf-bad' : (r.status_code >= 400 ? 'perf-warn' : 'perf-fast');
        html += '<tr>' +
            '<td>' + esc(r.created_at) + '</td>' +
            '<td class="perf-route" title="' + esc(r.route) + '">' + esc(r.route) + '</td>' +
            '<td>' + esc(r.method) + '</td>' +
            '<td class="perf-num ' + cls + '">' + r.duration_ms + ' ms</td>' +
            '<td class="perf-num">' + r.queries_count + '</td>' +
            '<td class="perf-num">' + Math.round(r.memory_peak_kb / 1024 * 10) / 10 + ' MB</td>' +
            '<td class="perf-num ' + stCls + '">' + r.status_code + '</td>' +
            '</tr>';
    });
    document.querySelector('#perfRecentTable tbody').innerHTML = html;
}

function perfRenderTimeline(d) {
    var section = document.getElementById('perfTimelineSection');
    if (!d.success || !d.timeline || !d.timeline.length) {
        section.style.display = 'none';
        return;
    }
    // Mostra a seção PRIMEIRO para que offsetWidth seja calculável
    section.style.display = '';

    // Aguarda reflow antes de medir o canvas (senão offsetWidth=0 e nada renderiza)
    requestAnimationFrame(function () {
        drawTimeline(d.timeline);
    });
}

function drawTimeline(timeline) {
    var c = document.getElementById('perfTimelineChart');
    var ctx = c.getContext('2d');
    var width = c.offsetWidth || c.parentElement.offsetWidth || 600;
    c.width = width;
    c.height = 160;
    var w = c.width, h = c.height, pad = 32;
    ctx.clearRect(0, 0, w, h);

    // Preenche horas vazias para visualização consistente
    // Pega últimas 24h: para cada hora sem dados, cria entrada zerada
    var now = new Date();
    var slots = [];
    var dataMap = {};
    timeline.forEach(function (t) { dataMap[t.hour] = t; });
    for (var i = 23; i >= 0; i--) {
        var dt = new Date(now.getTime() - i * 3600 * 1000);
        var hh = (dt.getHours() < 10 ? '0' : '') + dt.getHours() + ':00';
        slots.push(dataMap[hh] || { hour: hh, avg_ms: 0, reqs: 0 });
    }

    var d = { timeline: slots };

    var maxMs = Math.max.apply(null, d.timeline.map(function (t) { return Math.round(t.avg_ms || 0); }));
    maxMs = Math.max(maxMs, 100);
    var barW = (w - pad * 2) / d.timeline.length;

    // Eixo
    ctx.strokeStyle = '#cbd5e1'; ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(pad, h - pad); ctx.lineTo(w - pad, h - pad); ctx.stroke();

    // Cor do tema
    var themeColor = getComputedStyle(document.documentElement).getPropertyValue('--custom-primary').trim() || '#10b981';

    d.timeline.forEach(function (t, i) {
        var avg = Math.round(t.avg_ms || 0);
        var bh  = avg > 0 ? Math.max((avg / maxMs) * (h - pad * 2), 2) : 0;
        var x   = pad + i * barW + barW * 0.15;
        var bw  = barW * 0.7;
        if (avg === 0) {
            // sombra muito leve para indicar slot vazio
            ctx.fillStyle = '#f1f5f9';
            ctx.fillRect(x, h - pad - 3, bw, 3);
        } else {
            ctx.fillStyle = avg > 3000 ? '#ef4444' : (avg > 1000 ? '#f59e0b' : themeColor);
            ctx.fillRect(x, h - pad - bh, bw, bh);
            // valor em cima da barra
            ctx.fillStyle = '#1a1a2e'; ctx.font = 'bold 10px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(avg + 'ms', x + bw / 2, h - pad - bh - 4);
        }
        // Label de hora a cada 4 slots
        if (i % 4 === 0 || i === d.timeline.length - 1) {
            ctx.fillStyle = '#64748b'; ctx.font = '10px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(t.hour, x + bw / 2, h - pad + 14);
        }
    });
    ctx.textAlign = 'start';

    // Linha de referência 1s
    var y1s = h - pad - (1000 / maxMs) * (h - pad * 2);
    if (y1s > pad) {
        ctx.strokeStyle = '#f59e0b'; ctx.setLineDash([4, 4]);
        ctx.beginPath(); ctx.moveTo(pad, y1s); ctx.lineTo(w - pad, y1s); ctx.stroke();
        ctx.setLineDash([]);
        ctx.fillStyle = '#f59e0b'; ctx.font = '10px sans-serif';
        ctx.fillText('1s', w - pad + 2, y1s + 3);
    }
}

function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

})();

// ── Métricas de Uso do Sistema ────────────────────────────────────────────
(function () {
    var API      = 'includes/api/admin/admin_performance_settings.php';
    var btnUsage = document.getElementById('btnPerfUsage');
    var selDays  = document.getElementById('usageDays');

    function loadUsage() {
        var days = selDays ? selDays.value : 30;
        fetch(API + '?action=get_usage_stats&days=' + days)
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.success) return;
                renderPaginacao(d.paginacao || []);
                renderAutomacao(d.automacao || {});
                renderWebhooks(d.webhooks || {});
                renderJobs(d.jobs || {});
                renderEmails(d.emails || {});
            })
            .catch(function () {});
    }

    function stat(label, value, cls) {
        return '<div class="usage-stat' + (cls ? ' ' + cls : '') + '"><span>' + label + '</span><strong>' + (value || 0) + '</strong></div>';
    }

    function renderPaginacao(rows) {
        var el = document.getElementById('usagePaginacao');
        if (!el) return;
        if (!rows.length) { el.innerHTML = '<span class="usage-loading">Nenhuma request de chamados registrada no período.</span>'; return; }
        var total = rows.reduce(function (s, r) { return s + parseInt(r.total); }, 0);
        var html = '<div class="usage-bar-wrap">';
        rows.forEach(function (r) {
            var pct = total ? Math.round(r.total / total * 100) : 0;
            var label = r.pagina == 1 ? 'Pág. 1' : 'Pág. ' + r.pagina;
            var cls = r.pagina == 1 ? 'p1' : (r.pagina == 2 ? 'p2' : 'pN');
            html += '<div class="usage-bar-row"><span>' + label + '</span>' +
                '<div class="usage-bar"><div class="usage-bar-fill ' + cls + '" style="width:' + pct + '%"></div></div>' +
                '<span>' + r.total + ' (' + pct + '%)</span></div>';
        });
        html += '</div>';
        el.innerHTML = html;
    }

    function renderAutomacao(a) {
        var el = document.getElementById('usageAutomacao');
        if (!el) return;
        el.innerHTML = stat('Total de execuções', a.total) +
            stat('Bem-sucedidas', a.sucesso) +
            stat('Com erro', a.erro, parseInt(a.erro) > 0 ? 'bad' : '');
    }

    function renderWebhooks(w) {
        var el = document.getElementById('usageWebhooks');
        if (!el) return;
        el.innerHTML = stat('Recebidos', w.total) +
            stat('Processados', w.processados) +
            stat('Duplicados', w.duplicados, parseInt(w.duplicados) > 0 ? 'warn' : '') +
            stat('Erros', w.erros, parseInt(w.erros) > 0 ? 'bad' : '');
    }

    function renderJobs(j) {
        var el = document.getElementById('usageJobs');
        if (!el) return;
        el.innerHTML = stat('Total de logs', j.total) +
            stat('Informativos', j.info) +
            stat('Avisos', j.avisos, parseInt(j.avisos) > 0 ? 'warn' : '') +
            stat('Erros', j.erros, parseInt(j.erros) > 0 ? 'bad' : '');
    }

    function renderEmails(e) {
        var el = document.getElementById('usageEmails');
        if (!el) return;
        el.innerHTML = stat('Recebidos', e.total) +
            stat('Chamados criados', e.criados) +
            stat('Duplicados', e.duplicados, parseInt(e.duplicados) > 0 ? 'warn' : '') +
            stat('Erros', e.erros, parseInt(e.erros) > 0 ? 'bad' : '');
    }

    var grid = document.getElementById('usageGrid');
    if (btnUsage) {
        btnUsage.addEventListener('click', function () {
            if (grid) grid.style.display = '';
            loadUsage();
        });
    }
    if (selDays) {
        selDays.addEventListener('change', function () {
            if (grid && grid.style.display !== 'none') loadUsage();
        });
    }
})();
</script>
