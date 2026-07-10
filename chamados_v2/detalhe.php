<?php
require_once __DIR__ . '/../includes/security.php';
security_require_login_redirect('../Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/environment.php';
require_once __DIR__ . '/../includes/config/chamados_v2_config.php';
require_once __DIR__ . '/../includes/classes/Permissions.php';
require_once __DIR__ . '/../includes/classes/ConfidentialTickets.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$ticketId = (int)($_GET['id'] ?? 0);
if ($ticketId <= 0) {
    header('Location: index.php');
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

$userId = (int)($_SESSION['user_id'] ?? 0);
$userNome  = 'Usuário';
$userCargo = '';
$userFoto  = '../includes/logos/profile-img.png';
$userNivel = 'usuario';
$userGrupo = '';

if ($conn && $userId > 0) {
    try {
        $stU = $conn->prepare("SELECT nome, email, usuario, nivel, cargo, foto, grupo FROM usuarios WHERE id = :id LIMIT 1");
        $stU->bindValue(':id', $userId, PDO::PARAM_INT);
        $stU->execute();
        $ud = $stU->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']    ?? $userNome;
            $userCargo = $ud['cargo']   ?? $userCargo;
            $userNivel = $ud['nivel']   ?? $userNivel;
            $userFoto  = !empty($ud['foto']) ? '../' . $ud['foto'] : $userFoto;
            $userGrupo = $ud['grupo']   ?? $userGrupo;
        }
    } catch (Throwable $e) {}
}

$isAdmin    = Permissions::isAdminLevel($userNivel);
$isDeveloper= Permissions::isDeveloperLevel($userNivel);
$canManage  = Permissions::canManageTicketsFor($userNivel, $userCargo);
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Chamado #<?= $ticketId ?> — GLPI</title>

    <link rel="stylesheet" href="../includes/css/fonts-local.css">
    <link rel="stylesheet" href="../includes/css/material-icons-local.css">
    <link rel="stylesheet" href="../<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="../includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        window.DTV2 = {
            ticketId:  <?= $ticketId ?>,
            userId:    <?= $userId ?>,
            canManage: <?= $canManage ? 'true' : 'false' ?>,
            isAdmin:   <?= $isAdmin  ? 'true' : 'false' ?>,
            apiDetail: '../includes/api/chamados/v2_detail.php',
            apiStatus: '../includes/api/chamados/atualizar_status.php',
            apiAssume: '../includes/api/chamados/assumir-chamado.php',
            apiChat:   '../includes/api/chamados/salvar_mensagem_chat.php',
        };
        (function(){
            var t='light'; try{t=localStorage.getItem('glpi-theme')||'light';}catch(e){}
            document.documentElement.setAttribute('data-theme',t);
        })();
    </script>
<script src="../includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">

<?php $basePath = '../'; require_once '../includes/components/sidebar.php'; ?>

<main>
    <!-- Page Header -->
    <div class="page-header" id="pageHeader">
        <div class="page-header-content">
            <span class="material-symbols-outlined" style="font-size:22px;">confirmation_number</span>
            <div>
                <h1>Chamado #<?= $ticketId ?></h1>
                <p id="headerAssunto" style="opacity:0.85;">Carregando…</p>
            </div>
        </div>
        <div class="page-header-actions">
            <a href="index.php" class="btn-header" style="background:rgba(255,255,255,0.2)!important;">
                <span class="material-symbols-outlined">arrow_back</span>
                Chamados
            </a>
            <?php if ($canManage): ?>
            <a href="../chamados.php?ticket=<?= $ticketId ?>" class="btn-header" title="Abrir no modo clássico">
                <span class="material-symbols-outlined">swap_horiz</span>
                Versão clássica
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="content-area" style="padding:24px;">

        <!-- Skeleton inicial -->
        <div id="skeletonArea">
            <div class="v2-skeleton" style="height:60px;border-radius:12px;margin-bottom:16px;"></div>
            <div class="detail-layout">
                <div>
                    <div class="v2-skeleton" style="height:220px;border-radius:14px;margin-bottom:16px;"></div>
                    <div class="v2-skeleton" style="height:400px;border-radius:14px;"></div>
                </div>
                <div>
                    <div class="v2-skeleton" style="height:160px;border-radius:14px;margin-bottom:16px;"></div>
                    <div class="v2-skeleton" style="height:200px;border-radius:14px;"></div>
                </div>
            </div>
        </div>

        <!-- Conteúdo real (oculto até carregar) -->
        <div id="detailContent" style="display:none;">

            <!-- Pipeline de status -->
            <div class="detail-card" style="margin-bottom:16px;">
                <div class="status-pipeline" id="statusPipeline">
                    <!-- JS preenche -->
                </div>
            </div>

            <div class="detail-layout">

                <!-- COLUNA PRINCIPAL -->
                <div>

                    <!-- Cabeçalho do chamado -->
                    <div class="detail-card">
                        <div class="ticket-header-info" style="padding-top:18px;">
                            <div class="ticket-title" id="ticketTitle">—</div>
                            <div class="ticket-badges" id="ticketBadges"></div>
                        </div>
                        <div class="ticket-meta-grid" id="ticketMeta"></div>
                    </div>

                    <!-- Descrição -->
                    <div class="detail-card">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">description</span>Descrição</h3>
                        </div>
                        <div class="detail-card-body">
                            <div class="ticket-description" id="ticketDesc">—</div>
                        </div>
                    </div>

                    <!-- Anexo original do chamado (se houver) -->
                    <div class="detail-card" id="anexoCard" style="display:none;">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">attach_file</span>Anexo</h3>
                        </div>
                        <div class="detail-card-body" id="anexoBody"></div>
                    </div>

                    <!-- Formulário dinâmico (se houver) -->
                    <div class="detail-card" id="dynamicCard" style="display:none;">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">dynamic_form</span>Dados adicionais</h3>
                        </div>
                        <div class="detail-card-body" id="dynamicBody"></div>
                    </div>

                    <!-- Timeline / Chat -->
                    <div class="detail-card">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">forum</span>Histórico</h3>
                            <span id="timelineCount" style="font-size:12px;color:#94a3b8;"></span>
                        </div>
                        <div class="detail-card-body" style="padding-bottom:0;">
                            <div class="timeline" id="timeline">
                                <!-- JS preenche -->
                            </div>
                        </div>

                        <!-- Form de nova mensagem -->
                        <div class="chat-form">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                                <button type="button" onclick="dtv2OpenTemplates()" style="padding:5px 12px;border:1.5px solid #e2e8f0;border-radius:8px;background:#f8fafc;color:#475569;font-size:12px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:5px;font-family:inherit;">
                                    <span class="material-symbols-outlined" style="font-size:15px;">quickreply</span>
                                    Templates
                                </button>
                                <span style="font-size:11px;color:#94a3b8;">Use um template ou escreva livremente</span>
                            </div>
                            <div class="chat-input-wrap">
                                <textarea id="chatMsg" placeholder="Digite uma atualização ou resposta…" rows="3"></textarea>
                                <button class="btn-send-msg" id="btnSendMsg" onclick="dtv2SendMsg()">
                                    <span class="material-symbols-outlined" style="font-size:16px;">send</span>
                                    Enviar
                                </button>
                            </div>
                        </div>

                        <!-- Painel de templates inline -->
                        <div id="templatePanel" style="display:none;padding:12px 18px;border-top:1.5px solid #f1f5f9;background:#f8fafc;">
                            <div style="font-size:12px;font-weight:700;color:#64748b;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.4px;">Templates de resposta</div>
                            <div id="templateListInline" style="display:flex;flex-wrap:wrap;gap:8px;">
                                <span style="font-size:12px;color:#94a3b8;">Carregando…</span>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- COLUNA LATERAL -->
                <div id="sidePanel">

                    <!-- SLA -->
                    <div class="detail-card" id="slaCard" style="display:none;">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">timer</span>SLA</h3>
                        </div>
                        <div class="sla-gauge-wrap" id="slaGaugeWrap"></div>
                    </div>

                    <!-- Atendente / Assumir -->
                    <div class="detail-card">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">support_agent</span>Atendente</h3>
                        </div>
                        <div class="detail-card-body" id="atendenteBody"></div>
                    </div>

                    <!-- Mudar status (staff) -->
                    <?php if ($canManage): ?>
                    <div class="detail-card" id="statusCard">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">swap_horiz</span>Alterar Status</h3>
                        </div>
                        <div class="detail-card-body">
                            <div class="status-change-wrap">
                                <select id="statusSelect">
                                    <option value="aberto">Aberto</option>
                                    <option value="atendimento">Em Andamento</option>
                                    <option value="aguardando">Aguardando</option>
                                    <option value="fechado">Resolvido</option>
                                    <option value="cancelado">Cancelado</option>
                                </select>
                                <button class="btn-save-status" onclick="dtv2SaveStatus()">
                                    <span class="material-symbols-outlined" style="font-size:14px;">check</span>
                                    Salvar
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Solicitante -->
                    <div class="detail-card">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">person</span>Solicitante</h3>
                        </div>
                        <div class="detail-card-body" id="solicitanteBody"></div>
                    </div>

                    <!-- Satisfação -->
                    <div class="detail-card" id="satisfCard" style="display:none;">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">star</span>Satisfação</h3>
                        </div>
                        <div class="detail-card-body" id="satisfBody"></div>
                    </div>

                    <!-- Chamados anteriores -->
                    <div class="detail-card" id="prevCard" style="display:none;">
                        <div class="detail-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:16px;">history</span>Chamados Anteriores</h3>
                        </div>
                        <div class="detail-card-body" style="padding-top:4px;" id="prevBody"></div>
                    </div>

                </div>
            </div>
        </div>

    </div><!-- /content-area -->
</main>

<script src="../includes/js/toast.js"></script>
<script src="../includes/js/confirm-dialog.js"></script>
<script>
(function(){
'use strict';

var cfg = window.DTV2;
var ticketData = null;

// ---- Utils ----
function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function timeAgo(dateStr){
    if(!dateStr) return '—';
    var d = new Date(dateStr.replace(' ','T'));
    var diff = Math.floor((Date.now()-d.getTime())/1000);
    if(diff<60)    return 'há instantes';
    if(diff<3600)  return 'há '+Math.floor(diff/60)+'min';
    if(diff<86400) return 'há '+Math.floor(diff/3600)+'h';
    if(diff<604800)return 'há '+Math.floor(diff/86400)+' dias';
    return d.toLocaleDateString('pt-BR')+' '+d.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'});
}

function formatDate(dateStr){
    if(!dateStr) return '—';
    var d = new Date(dateStr.replace(' ','T'));
    return d.toLocaleDateString('pt-BR')+' '+d.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'});
}

function statusClass(s){
    var map={'ABERTO':'aberto','EM ANDAMENTO':'em-andamento','AGUARDANDO':'aguardando',
             'AGENDADO':'agendado','RESOLVIDO':'resolvido','FECHADO':'resolvido','CANCELADO':'cancelado'};
    return map[(s||'').toUpperCase()]||'aberto';
}

function statusLabel(s){
    var map={'ABERTO':'Aberto','EM ANDAMENTO':'Em Andamento','AGUARDANDO':'Aguardando',
             'AGENDADO':'Agendado','RESOLVIDO':'Resolvido','FECHADO':'Resolvido','CANCELADO':'Cancelado'};
    return map[(s||'').toUpperCase()]||(s||'—');
}

function urgClass(u){
    var m={'alta':'alta','high':'alta','media':'media','average':'media','baixa':'baixa','low':'baixa'};
    return m[(u||'').toLowerCase()]||'media';
}

function urgLabel(u){
    var m={'alta':'🔴 Alta','media':'🟡 Média','baixa':'🟢 Baixa'};
    return m[(u||'').toLowerCase()]||(u||'—');
}

// ---- Pipeline ----
var PIPELINE_STEPS = [
    {key:'aberto',       label:'Aberto',       icon:'inbox'},
    {key:'atendimento',  label:'Em Andamento',  icon:'engineering'},
    {key:'aguardando',   label:'Aguardando',    icon:'hourglass_empty'},
    {key:'agendado',     label:'Agendado',      icon:'calendar_today'},
    {key:'fechado',      label:'Resolvido',     icon:'check_circle'},
];

var STATUS_MAP = {
    'ABERTO':'aberto','EM ANDAMENTO':'atendimento','AGUARDANDO':'aguardando',
    'AGENDADO':'agendado','RESOLVIDO':'fechado','FECHADO':'fechado','CANCELADO':'cancelado'
};

function renderPipeline(statusAtual){
    var current = STATUS_MAP[(statusAtual||'').toUpperCase()] || 'aberto';
    var currentIdx = PIPELINE_STEPS.findIndex(function(s){ return s.key===current; });
    if(currentIdx<0) currentIdx=0;

    var html = '';
    PIPELINE_STEPS.forEach(function(step, i){
        var isDone   = i < currentIdx;
        var isActive = i === currentIdx;
        var canClick = cfg.canManage && !isActive;

        var cls = isDone ? 'done' : (isActive ? 'active' : '');
        var nodeCls = canClick ? '' : ' disabled-node';

        html += '<div class="pipeline-step">';
        html += '<div class="pipeline-node '+cls+nodeCls+'" '
            + (canClick ? 'onclick="dtv2ChangeStatus(\''+step.key+'\')" title="Mudar para '+step.label+'"' : '')
            + '>';
        html += '<div class="pipeline-dot-wrap">';
        if(isDone)
            html += '<span class="material-symbols-outlined" style="font-size:15px;color:#fff;">check</span>';
        else
            html += '<span class="material-symbols-outlined" style="font-size:15px;color:'+(isActive?'#fff':'#94a3b8')+'">'+step.icon+'</span>';
        html += '</div>';
        html += '<div class="pipeline-node-label">'+step.label+'</div>';
        html += '</div>';

        if(i < PIPELINE_STEPS.length-1){
            html += '<div class="pipeline-connector'+(isDone?' done':'')+'"></div>';
        }
        html += '</div>';
    });

    var el = document.getElementById('statusPipeline');
    if(el) el.innerHTML = html;
}

// ---- SLA Gauge ----
function renderSLA(chamado){
    var horas = parseInt(chamado.sla_horas||0,10);
    var card  = document.getElementById('slaCard');
    var wrap  = document.getElementById('slaGaugeWrap');
    if(!horas||!chamado.data_criacao){ if(card) card.style.display='none'; return; }

    if(card) card.style.display='';

    var criacao  = new Date(chamado.data_criacao.replace(' ','T'));
    var deadline = new Date(criacao.getTime()+horas*3600000);
    var agora    = new Date();
    var total    = deadline-criacao;
    var decorrido= agora-criacao;
    var pct      = Math.min(100,Math.max(0,Math.round(decorrido/total*100)));
    var color    = pct>=90?'#ef4444':pct>=70?'#f59e0b':'#22c55e';
    var restante = Math.max(0,Math.round((deadline-agora)/3600000));
    var vencido  = agora>deadline;

    // SVG gauge semicircular
    var r=40; var circ=2*Math.PI*r;
    var dash=circ*(pct/100);

    var html='<svg width="100" height="100" viewBox="0 0 100 100">'
        +'<circle cx="50" cy="50" r="'+r+'" fill="none" stroke="#e2e8f0" stroke-width="8"/>'
        +'<circle cx="50" cy="50" r="'+r+'" fill="none" stroke="'+color+'" stroke-width="8"'
        +' stroke-dasharray="'+dash+' '+circ+'" stroke-linecap="round"/>'
        +'</svg>';
    html+='<div class="sla-gauge-text" style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;">'
        +'<span class="sla-gauge-pct" style="color:'+color+'">'+pct+'%</span>'
        +'<span class="sla-gauge-sub">utilizado</span>'
        +'</div>';

    wrap.innerHTML='<div class="sla-gauge" style="position:relative;width:100px;height:100px;margin:0 auto 10px;">'+html+'</div>'
        +'<div class="sla-deadline">'
        +(vencido
            ? '<strong style="color:#ef4444">⚠ SLA Vencido</strong>'
            : '<strong>'+restante+'h restantes</strong>')
        +'<span style="font-size:11px;color:#94a3b8;display:block;margin-top:2px;">Prazo: '+formatDate(deadline.toISOString().replace('T',' ').substring(0,19))+'</span>'
        +'</div>';
}

// ---- Timeline (mescla chat manual + eventos TicketHistory) ----
function renderTimeline(historico, chamado, timelineHistory){
    var el = document.getElementById('timeline');
    var cnt= document.getElementById('timelineCount');
    if(!el) return;

    var items = [];

    // Primeiro item: abertura
    items.push({
        tipo: 'abertura',
        autor: chamado.sol_nome||chamado.solicitante||'Solicitante',
        data: chamado.data_criacao,
        msg: 'Chamado aberto',
        icon: 'add_circle',
    });

    // Mensagens manuais (atualizacoes_chamado)
    (historico||[]).forEach(function(h){
        var isSistema = (h.autor||'').toLowerCase()==='sistema';
        items.push({
            tipo: isSistema?'sistema':'usuario',
            autor: h.autor||'—',
            data: h.data,
            msg: h.mensagem||'',
            anexo: h.anexo||'',
            icon: isSistema?'settings':'chat',
        });
    });

    // Eventos avançados (TicketHistory) — status, atribuição, prioridade, etc.
    (timelineHistory||[]).forEach(function(ev){
        if((ev.action_type||'')==='creation') return; // já temos "Chamado aberto"
        var meta = ev.action_meta || {};
        items.push({
            tipo: 'evento',
            autor: ev.actor_name || 'Sistema',
            data: ev.created_at,
            msg: ev.description || meta.label || '',
            icon: meta.icon || 'history',
            iconColor: meta.color || ''
        });
    });

    // Ordena por data ASC
    items.sort(function(a,b){
        var da = a.data ? new Date(String(a.data).replace(' ','T')).getTime() : Infinity;
        var db = b.data ? new Date(String(b.data).replace(' ','T')).getTime() : Infinity;
        return da - db;
    });

    if(cnt) cnt.textContent = items.length+' evento(s)';

    if(!items.length){ el.innerHTML='<p style="color:#94a3b8;font-size:13px;text-align:center;padding:20px;">Nenhum histórico.</p>'; return; }

    el.innerHTML = items.map(function(item){
        var iconCls = item.tipo==='abertura' ? 'abertura'
                    : item.tipo==='sistema'  ? 'sistema'
                    : item.tipo==='evento'   ? 'evento'
                    : 'usuario';
        var msgCls  = (item.tipo==='sistema' || item.tipo==='evento') ? ' sistema-msg' : '';
        var iconStyle = item.iconColor ? ' style="color:'+item.iconColor+';font-size:13px;"' : ' style="font-size:13px;"';
        var anexoHtml='';
        if(item.anexo){
            var ext=(item.anexo.split('.').pop()||'').toLowerCase();
            var href=esc('../includes/api/chamados/visualizar_anexo.php?path='+encodeURIComponent(item.anexo));
            if(['jpg','jpeg','png','webp','bmp'].indexOf(ext)>=0){
                anexoHtml='<div class="timeline-anexo"><a href="'+href+'" target="_blank">'
                    +'<img src="'+href+'" style="max-width:200px;border-radius:8px;margin-top:4px;" alt="anexo"></a></div>';
            } else {
                anexoHtml='<div class="timeline-anexo" style="margin-top:6px;">'
                    +'<a href="'+href+'" target="_blank" class="chat-anexo-file" style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--custom-primary,#2f86d3);">'
                    +'<span class="material-symbols-outlined" style="font-size:16px;">attach_file</span>'+esc(item.anexo.split('/').pop())+'</a></div>';
            }
        }
        return '<div class="timeline-item">'
            +'<div class="timeline-icon '+iconCls+'">'
            +'<span class="material-symbols-outlined"'+iconStyle+'>'+item.icon+'</span>'
            +'</div>'
            +'<div class="timeline-header">'
            +'<span class="timeline-autor">'+esc(item.autor)+'</span>'
            +'<span class="timeline-data">'+timeAgo(item.data)
            +' <span title="'+formatDate(item.data)+'">ⓘ</span></span>'
            +'</div>'
            +(item.msg?'<div class="timeline-msg'+msgCls+'">'+esc(item.msg)+'</div>':'')
            +anexoHtml
            +'</div>';
    }).join('');
}

// ---- Meta ----
function renderMeta(chamado){
    document.getElementById('ticketTitle').textContent = chamado.assunto||'—';
    document.getElementById('headerAssunto').textContent = chamado.assunto||'—';

    var badges=document.getElementById('ticketBadges');
    if(badges){
        var urg=urgClass(chamado.urgencia);
        var st=statusClass(chamado.status);
        badges.innerHTML='<span class="urg-badge urg-'+urg+'">'+urgLabel(chamado.urgencia)+'</span>'
            +'<span class="stat-badge stat-'+st+'">'+statusLabel(chamado.status)+'</span>'
            +(chamado.tipo_nome?'<span style="display:inline-flex;align-items:center;gap:4px;font-size:12px;padding:3px 10px;border-radius:20px;background:#f1f5f9;color:#64748b;border-left:3px solid '+(chamado.tipo_cor||'#6c757d')+'">'+esc(chamado.tipo_nome)+'</span>':'')
            +(chamado.is_confidential?'<span style="font-size:12px;padding:3px 10px;border-radius:20px;background:#fef9c3;color:#92400e;">🔒 Confidencial</span>':'');
    }

    var meta=document.getElementById('ticketMeta');
    if(meta){
        var items=[
            {l:'Aberto em',    v:formatDate(chamado.data_criacao)},
            {l:'Última atualiz.',v:formatDate(chamado.updated_at)},
            {l:'Motivo',        v:chamado.motivo||'—'},
            {l:'Quem afetado',  v:chamado.quem||'—'},
        ];
        if(chamado.data_agendamento) items.push({l:'Agendado para',v:formatDate(chamado.data_agendamento)});
        if(chamado.completed_at)     items.push({l:'Concluído em', v:formatDate(chamado.completed_at)});

        meta.innerHTML=items.map(function(i){
            return '<div class="ticket-meta-item"><span class="ticket-meta-label">'+esc(i.l)+'</span><span class="ticket-meta-value">'+esc(i.v)+'</span></div>';
        }).join('');
    }

    var desc=document.getElementById('ticketDesc');
    if(desc) desc.textContent=chamado.descricao||'(sem descrição)';

    // Anexo original do chamado (enviado ao abrir): preview de imagem ou link de download
    var anexoCard=document.getElementById('anexoCard');
    var anexoBody=document.getElementById('anexoBody');
    if(anexoCard && anexoBody){
        if(chamado.anexo){
            var ext=(chamado.anexo.split('.').pop()||'').toLowerCase();
            var href='../includes/api/chamados/visualizar_anexo.php?path='+encodeURIComponent(chamado.anexo);
            var nome=chamado.anexo.split('/').pop();
            if(['png','jpg','jpeg','webp','gif','bmp'].indexOf(ext)!==-1){
                anexoBody.innerHTML='<a href="'+esc(href)+'" target="_blank" rel="noopener">'
                    +'<img src="'+esc(href)+'" style="max-width:100%;max-height:420px;border:1px solid var(--line,#e5e7eb);border-radius:8px;" alt="'+esc(nome)+'"></a>';
            } else if(ext==='pdf'){
                anexoBody.innerHTML='<iframe src="'+esc(href)+'" style="width:100%;height:min(70vh,640px);border:1px solid var(--line,#e5e7eb);border-radius:8px;"></iframe>'
                    +'<div style="margin-top:8px;"><a href="'+esc(href)+'" target="_blank" rel="noopener" class="chat-anexo-file" style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--custom-primary,#2f86d3);">'
                    +'<span class="material-symbols-outlined" style="font-size:16px;">open_in_new</span>Abrir em nova aba</a></div>';
            } else {
                anexoBody.innerHTML='<a href="'+esc(href)+'" target="_blank" rel="noopener" class="chat-anexo-file" style="display:inline-flex;align-items:center;gap:8px;font-size:13px;color:var(--custom-primary,#2f86d3);">'
                    +'<span class="material-symbols-outlined" style="font-size:18px;">description</span>'+esc(nome)+'</a>';
            }
            anexoCard.style.display='';
        } else {
            anexoCard.style.display='none';
        }
    }
}

// ---- Atendente ----
function renderAtendente(chamado){
    var el=document.getElementById('atendenteBody');
    if(!el) return;

    if(chamado.atd_id && chamado.atd_nome){
        var foto=chamado.atd_foto?'../'+chamado.atd_foto:'../includes/logos/profile-img.png';
        el.innerHTML='<div class="side-atendente">'
            +'<img src="'+esc(foto)+'" onerror="this.src=\'../includes/logos/profile-img.png\'">'
            +'<div class="side-atendente-info">'
            +'<strong>'+esc(chamado.atd_nome)+'</strong>'
            +'<span>'+esc(chamado.atd_email||'')+'</span>'
            +'</div></div>';
    } else if(window.DTV2.canManage){
        el.innerHTML='<button class="btn-assumir" onclick="dtv2Assumir()">'
            +'<span class="material-symbols-outlined" style="font-size:18px;">person_add</span>'
            +'Assumir este chamado</button>';
    } else {
        el.innerHTML='<p style="font-size:13px;color:#94a3b8;">Não atribuído</p>';
    }
}

// ---- Solicitante ----
function renderSolicitante(chamado){
    var el=document.getElementById('solicitanteBody');
    if(!el) return;
    var foto=chamado.sol_foto?'../'+chamado.sol_foto:'../includes/logos/profile-img.png';
    el.innerHTML='<div class="side-atendente">'
        +'<img src="'+esc(foto)+'" onerror="this.src=\'../includes/logos/profile-img.png\'">'
        +'<div class="side-atendente-info">'
        +'<strong>'+esc(chamado.sol_nome||chamado.solicitante||'—')+'</strong>'
        +'<span>'+esc(chamado.sol_email||chamado.email||'—')+'</span>'
        +(chamado.sol_cargo?'<span>'+esc(chamado.sol_cargo)+'</span>':'')
        +'</div></div>';
}

// ---- Chamados anteriores ----
function renderPrev(chamadosAnteriores){
    var card=document.getElementById('prevCard');
    var body=document.getElementById('prevBody');
    if(!card||!body) return;
    if(!chamadosAnteriores||!chamadosAnteriores.length){ card.style.display='none'; return; }
    card.style.display='';
    body.innerHTML=chamadosAnteriores.map(function(c){
        var st=statusClass(c.status);
        return '<a href="detalhe.php?id='+c.id+'" class="prev-ticket">'
            +'<span class="prev-ticket-id">#'+c.id+'</span>'
            +'<div class="prev-ticket-info">'
            +'<div class="prev-ticket-assunto">'+esc(c.assunto||'—')+'</div>'
            +'<div class="prev-ticket-status"><span class="stat-badge stat-'+st+'" style="font-size:10px;padding:2px 6px;">'+statusLabel(c.status)+'</span>'
            +' <span style="font-size:10px;color:#94a3b8;">'+timeAgo(c.data_criacao)+'</span>'
            +'</div></div></a>';
    }).join('');
}

// ---- Formulário dinâmico (respostas + grids) ----
function renderDynamic(answers, gridRows, assetGridRows){
    var card=document.getElementById('dynamicCard');
    var body=document.getElementById('dynamicBody');
    if(!card||!body) return;

    var hasAny = (answers && answers.length) ||
                 (gridRows && Object.keys(gridRows).length) ||
                 (assetGridRows && Object.keys(assetGridRows).length);
    if(!hasAny){ card.style.display='none'; return; }
    card.style.display='';

    var html = '';

    // Respostas simples — SEM filtro de value vazio; SELECT vira label da opção
    if(answers && answers.length){
        html += '<table style="width:100%;font-size:13px;border-collapse:collapse;margin-bottom:14px;">';
        answers.forEach(function(a){
            var label = a.label || a.field_key || '—';
            var helpIcon = a.help_text
                ? ' <span class="material-symbols-outlined" title="'+esc(a.help_text)+'" style="font-size:14px;color:#94a3b8;vertical-align:middle;cursor:help;">info</span>'
                : '';
            var statusBadge = '';
            if (a.is_active === 0 || a.is_active === '0') {
                statusBadge = ' <span style="font-size:10px;padding:2px 6px;border-radius:10px;background:#f1f5f9;color:#64748b;font-weight:500;">(campo desativado)</span>';
            } else if (a.is_active === null || a.label === null) {
                statusBadge = ' <span style="font-size:10px;padding:2px 6px;border-radius:10px;background:#fee2e2;color:#991b1b;font-weight:500;">(campo removido)</span>';
            }
            var value = a.value_label !== undefined && a.value_label !== null ? a.value_label : (a.value_text||'');
            var displayValue = String(value).trim() === '' ? '—' : value;
            // textarea preserva quebras
            if (a.field_type === 'textarea') {
                displayValue = esc(displayValue).replace(/\n/g, '<br>');
            } else if (a.field_type === 'file' && displayValue && displayValue !== '—') {
                // file: link clicável
                var href = esc('../includes/api/chamados/visualizar_anexo.php?path='+encodeURIComponent(displayValue));
                displayValue = '<a href="'+href+'" target="_blank" style="color:var(--custom-primary);">'
                    +'<span class="material-symbols-outlined" style="font-size:14px;vertical-align:middle;">attach_file</span> '
                    +esc(displayValue.split('/').pop())+'</a>';
            } else if (a.field_type === 'date' && displayValue && displayValue !== '—') {
                displayValue = esc(formatDate(displayValue + ' 00:00:00'));
            } else {
                displayValue = esc(displayValue);
            }
            html += '<tr>'
                +'<td style="padding:6px 8px;color:#64748b;font-weight:500;width:40%;border-bottom:1px solid #f1f5f9;vertical-align:top;">'
                +esc(label)+helpIcon+statusBadge+'</td>'
                +'<td style="padding:6px 8px;color:#1e293b;border-bottom:1px solid #f1f5f9;">'+displayValue+'</td>'
                +'</tr>';
        });
        html += '</table>';
    }

    // Grids de usuário/período (férias/afastamento)
    if(gridRows && Object.keys(gridRows).length){
        Object.keys(gridRows).forEach(function(fieldKey){
            var rows = gridRows[fieldKey] || [];
            if(!rows.length) return;
            html += '<div style="margin-top:14px;padding:10px;background:#f8fafc;border-radius:8px;border-left:3px solid var(--custom-primary);">'
                +'<strong style="font-size:13px;color:#1e293b;display:block;margin-bottom:8px;">'
                +'<span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;color:var(--custom-primary);">group</span> '
                +esc(fieldKey)+' ('+rows.length+' registro(s))</strong>'
                +'<table style="width:100%;font-size:12px;border-collapse:collapse;">'
                +'<thead><tr style="background:#fff;">'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Usuário</th>'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Matrícula</th>'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Setor</th>'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Período</th>'
                +'<th style="padding:6px 8px;text-align:right;border-bottom:1px solid #e2e8f0;">Dias</th>'
                +'</tr></thead><tbody>';
            rows.forEach(function(r){
                html += '<tr>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.usuario_nome||r.usuario_acesso||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.usuario_matricula||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.usuario_setor||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.data_inicio||'—')+' → '+esc(r.data_final||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;text-align:right;">'+esc(r.quantidade_dias||'—')+'</td>'
                    +'</tr>';
            });
            html += '</tbody></table></div>';
        });
    }

    // Grids de patrimônio/rede
    if(assetGridRows && Object.keys(assetGridRows).length){
        Object.keys(assetGridRows).forEach(function(fieldKey){
            var rows = assetGridRows[fieldKey] || [];
            if(!rows.length) return;
            html += '<div style="margin-top:14px;padding:10px;background:#f8fafc;border-radius:8px;border-left:3px solid #06b6d4;">'
                +'<strong style="font-size:13px;color:#1e293b;display:block;margin-bottom:8px;">'
                +'<span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;color:#06b6d4;">devices</span> '
                +esc(fieldKey)+' ('+rows.length+' equipamento(s))</strong>'
                +'<table style="width:100%;font-size:12px;border-collapse:collapse;">'
                +'<thead><tr style="background:#fff;">'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Usuário</th>'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Patrimônio</th>'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">MAC</th>'
                +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Origem → Destino</th>'
                +'</tr></thead><tbody>';
            rows.forEach(function(r){
                html += '<tr>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.usuario_nome||r.usuario_acesso||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.patrimonio||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;font-family:monospace;font-size:11px;">'+esc(r.mac_address||'—')+'</td>'
                    +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(r.estacao_origem||'—')+' → '+esc(r.estacao_destino||'—')+'</td>'
                    +'</tr>';
            });
            html += '</tbody></table></div>';
        });
    }

    body.innerHTML = html;
}

// ---- Novo usuário (V1 legado) ----
function renderNovoUsuario(nu, acessos){
    var card=document.getElementById('novoUsuarioCard');
    if(!card){
        // Cria dinamicamente se não existir no HTML
        card = createInfoCard('novoUsuarioCard', 'person_add', 'Dados do novo usuário');
    }
    if(!nu){ card.style.display='none'; return; }
    card.style.display='';
    var body = card.querySelector('.detail-card-body');
    var html = '<table style="width:100%;font-size:13px;border-collapse:collapse;">';
    var fields = [
        {l:'Nome completo', v:nu.nu_nome},
        {l:'Cargo',         v:nu.nu_cargo},
        {l:'Matrícula',     v:nu.nu_matricula},
        {l:'E-mail',        v:nu.nu_email},
        {l:'Telefone',      v:nu.nu_telefone},
        {l:'Setor',         v:nu.nu_setor},
        {l:'Sigilo',        v:nu.sigilo==1?'Sim':'Não'}
    ];
    fields.forEach(function(f){
        if(!f.v) return;
        html += '<tr>'
            +'<td style="padding:6px 8px;color:#64748b;font-weight:500;width:40%;border-bottom:1px solid #f1f5f9;">'+esc(f.l)+'</td>'
            +'<td style="padding:6px 8px;color:#1e293b;border-bottom:1px solid #f1f5f9;">'+esc(f.v)+'</td>'
            +'</tr>';
    });
    html += '</table>';
    if(acessos && acessos.length){
        html += '<div style="margin-top:14px;padding:10px;background:#f8fafc;border-radius:8px;border-left:3px solid var(--custom-primary);">'
            +'<strong style="font-size:13px;display:block;margin-bottom:8px;">Acessos solicitados ('+acessos.length+')</strong>'
            +'<table style="width:100%;font-size:12px;border-collapse:collapse;">'
            +'<thead><tr style="background:#fff;"><th style="padding:6px 8px;text-align:left;">Sistema</th><th style="padding:6px 8px;text-align:left;">Perfil</th><th style="padding:6px 8px;text-align:left;">Observação</th></tr></thead><tbody>';
        acessos.forEach(function(a){
            html += '<tr>'
                +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(a.sistema||'—')+'</td>'
                +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(a.perfil||'—')+'</td>'
                +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(a.observacao||'—')+'</td>'
                +'</tr>';
        });
        html += '</tbody></table></div>';
    }
    body.innerHTML = html;
}

// ---- Acessos legado V1 ----
function renderAcessosLegado(acessos){
    var card=document.getElementById('acessosLegadoCard');
    if(!card){
        card = createInfoCard('acessosLegadoCard', 'key', 'Acessos solicitados (V1)');
    }
    if(!acessos || !acessos.length){ card.style.display='none'; return; }
    card.style.display='';
    var body = card.querySelector('.detail-card-body');
    var html = '<table style="width:100%;font-size:12px;border-collapse:collapse;">'
        +'<thead><tr style="background:#f8fafc;">'
        +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Grupo</th>'
        +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Sistema</th>'
        +'<th style="padding:6px 8px;text-align:left;border-bottom:1px solid #e2e8f0;">Ação</th>'
        +'</tr></thead><tbody>';
    acessos.forEach(function(a){
        html += '<tr>'
            +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(a.grupo||'—')+'</td>'
            +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(a.sistema||'—')+'</td>'
            +'<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">'+esc(a.acao||'—')+'</td>'
            +'</tr>';
    });
    html += '</tbody></table>';
    body.innerHTML = html;
}

// ---- Origem por e-mail ----
function renderEmailOrigem(orig){
    var card=document.getElementById('emailOrigemCard');
    if(!card){
        card = createInfoCard('emailOrigemCard', 'forward_to_inbox', 'Origem: E-mail');
    }
    if(!orig){ card.style.display='none'; return; }
    card.style.display='';
    var body = card.querySelector('.detail-card-body');
    body.innerHTML = '<table style="width:100%;font-size:13px;border-collapse:collapse;">'
        +'<tr><td style="padding:6px 8px;color:#64748b;width:40%;">Remetente</td><td style="padding:6px 8px;font-weight:600;">'+esc(orig.sender_name||'—')+' &lt;'+esc(orig.sender_email||'—')+'&gt;</td></tr>'
        +'<tr><td style="padding:6px 8px;color:#64748b;">Assunto original</td><td style="padding:6px 8px;">'+esc(orig.subject||'—')+'</td></tr>'
        +'<tr><td style="padding:6px 8px;color:#64748b;">Recebido em</td><td style="padding:6px 8px;">'+esc(orig.received_at||'—')+'</td></tr>'
        +'<tr><td style="padding:6px 8px;color:#64748b;">Status import</td><td style="padding:6px 8px;">'+esc(orig.status||'—')+'</td></tr>'
        +'</table>';
}

// ---- Satisfação (resposta detalhada) ----
function renderSatisfactionDetail(sat){
    var card=document.getElementById('satisfactionDetailCard');
    if(!card){
        card = createInfoCard('satisfactionDetailCard', 'star', 'Pesquisa de satisfação');
    }
    if(!sat){ card.style.display='none'; return; }
    card.style.display='';
    var body = card.querySelector('.detail-card-body');
    var stars = '';
    var rating = parseInt(sat.rating, 10) || 0;
    for (var i=1; i<=5; i++) {
        stars += '<span class="material-symbols-outlined" style="color:'+(i<=rating?'#f59e0b':'#cbd5e1')+';font-size:22px;">'+(i<=rating?'star':'star_border')+'</span>';
    }
    body.innerHTML = '<div style="text-align:center;padding:10px 0;">'+stars+'<div style="font-size:12px;color:#64748b;margin-top:4px;">Nota: '+rating+'/5</div></div>'
        + (sat.comment ? '<div style="margin-top:10px;padding:10px;background:#f8fafc;border-radius:8px;border-left:3px solid var(--custom-primary);font-style:italic;color:#1e293b;">"'+esc(sat.comment)+'"</div>' : '')
        + '<div style="font-size:11px;color:#94a3b8;margin-top:8px;text-align:right;">Respondido em '+esc(sat.answered_at||'—')+'</div>';
}

// Helper: cria card de info dinâmico se não existir
function createInfoCard(id, icon, title){
    var col = document.querySelector('.detail-col-side') || document.querySelector('.detail-col-main') || document.body;
    var card = document.createElement('div');
    card.className = 'detail-card';
    card.id = id;
    card.style.display = 'none';
    card.innerHTML = '<div class="detail-card-head">'
        +'<h3><span class="material-symbols-outlined" style="font-size:16px;">'+icon+'</span>'+title+'</h3>'
        +'</div><div class="detail-card-body"></div>';
    col.appendChild(card);
    return card;
}

// ---- Status select sync ----
function syncStatusSelect(statusAtual){
    var sel=document.getElementById('statusSelect');
    if(!sel) return;
    var key=(STATUS_MAP[(statusAtual||'').toUpperCase()]||'aberto');
    sel.value=key;
}

// ---- Load principal ----
function loadDetail(){
    fetch(cfg.apiDetail+'?id='+cfg.ticketId+'&csrf_token='+encodeURIComponent(window.CSRF_TOKEN),{
        headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}
    })
    .then(function(r){return r.json();})
    .then(function(json){
        document.getElementById('skeletonArea').style.display='none';
        document.getElementById('detailContent').style.display='';

        if(!json.success){
            document.getElementById('detailContent').innerHTML='<div class="v2-empty-state">'
                +'<span class="material-symbols-outlined">error</span>'
                +'<h3>'+esc(json.message||'Erro')+'</h3></div>';
            return;
        }

        ticketData = json.chamado;
        renderMeta(json.chamado);
        renderPipeline(json.chamado.status);
        renderSLA(json.chamado);
        renderTimeline(json.historico, json.chamado, json.timeline);
        renderAtendente(json.chamado);
        renderSolicitante(json.chamado);
        renderSatisf(json.chamado, json.permissions);
        renderPrev(json.chamados_anteriores);
        renderDynamic(json.dynamic_answers, json.dynamic_grid_rows, json.dynamic_asset_grid_rows);
        renderNovoUsuario(json.novo_usuario, json.acessos_solicitados);
        renderAcessosLegado(json.acessos_legado);
        renderEmailOrigem(json.email_origem);
        renderSatisfactionDetail(json.satisfaction);
        syncStatusSelect(json.chamado.status);
    })
    .catch(function(){
        document.getElementById('skeletonArea').style.display='none';
        document.getElementById('detailContent').style.display='';
        document.getElementById('detailContent').innerHTML='<div class="v2-empty-state">'
            +'<span class="material-symbols-outlined">wifi_off</span>'
            +'<h3>Falha de conexão</h3><p>Recarregue a página.</p></div>';
    });
}

// ---- Ações ----
window.dtv2ChangeStatus = function(key){
    if(!cfg.canManage) return;
    confirmDialog({
        type: 'warning',
        title: 'Confirmar alteração de status',
        message: 'Mudar status para <strong>' + key + '</strong>?'
    }).then(function(ok){
        if(ok) sendStatus(key);
    });
};

window.dtv2SaveStatus = function(){
    var sel=document.getElementById('statusSelect');
    if(!sel) return;
    sendStatus(sel.value);
};

function sendStatus(key){
    var fd=new FormData();
    fd.append('id_chamado', cfg.ticketId);
    fd.append('id_status',  key);
    fd.append('csrf_token', window.CSRF_TOKEN);

    fetch(cfg.apiStatus,{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        if(json.success){
            showToast('Status atualizado: '+json.status,'success');
            loadDetail();
        } else {
            showToast(json.message||'Erro ao atualizar.','error');
        }
    })
    .catch(function(){ showToast('Erro de rede.','error'); });
}

window.dtv2Assumir = function(){
    var fd=new FormData();
    fd.append('id', cfg.ticketId);
    fd.append('csrf_token', window.CSRF_TOKEN);

    fetch(cfg.apiAssume,{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        if(json.success){
            showToast('Chamado assumido com sucesso!','success');
            loadDetail();
        } else {
            showToast(json.message||'Erro.','error');
        }
    })
    .catch(function(){ showToast('Erro de rede.','error'); });
};

window.dtv2SendMsg = function(){
    var msg=document.getElementById('chatMsg').value.trim();
    if(!msg){ showToast('Digite uma mensagem.','error'); return; }

    var btn=document.getElementById('btnSendMsg');
    btn.disabled=true;

    var fd=new FormData();
    fd.append('chamado_id', cfg.ticketId);
    fd.append('mensagematualizacao', msg);
    fd.append('csrf_token', window.CSRF_TOKEN);

    fetch(cfg.apiChat,{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        btn.disabled=false;
        if(json.success){
            document.getElementById('chatMsg').value='';
            showToast('Mensagem enviada!','success');
            loadDetail();
        } else {
            showToast(json.message||'Erro ao enviar.','error');
        }
    })
    .catch(function(){ btn.disabled=false; showToast('Erro de rede.','error'); });
};

// ---- Satisfação ----
function renderSatisf(chamado, perms){
    var card  = document.getElementById('satisfCard');
    var body  = document.getElementById('satisfBody');
    if(!card||!body) return;

    var resolvido = ['RESOLVIDO','FECHADO','CONCLUÍDO','FINALIZADO'].indexOf((chamado.status||'').toUpperCase()) >= 0;
    if(!resolvido){ card.style.display='none'; return; }
    card.style.display='';

    // Checa se já respondeu
    fetch('../includes/api/chamados/v2_satisfaction.php?action=result&ticket_id='+chamado.id+'&csrf_token='+encodeURIComponent(window.CSRF_TOKEN),
        {headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        var data = json.data;
        if(data && data.respondido_em){
            var stars = '';
            for(var i=1;i<=5;i++) stars += i<=(data.nota||0)?'⭐':'☆';
            body.innerHTML='<div style="text-align:center;">'
                +'<div style="font-size:22px;margin-bottom:6px;">'+stars+'</div>'
                +'<div style="font-size:13px;color:#16a34a;font-weight:600;">Avaliação recebida</div>'
                +(data.comentario?'<div style="font-size:12px;color:#64748b;margin-top:6px;font-style:italic;">'+esc(data.comentario)+'</div>':'')
                +'</div>';
        } else if(perms.is_admin || perms.can_manage) {
            var sent = chamado.satisfaction_sent == 1;
            body.innerHTML='<div style="text-align:center;">'
                +(sent?'<div style="font-size:12px;color:#64748b;margin-bottom:10px;">Pesquisa já enviada — aguardando resposta</div>':'<div style="font-size:12px;color:#64748b;margin-bottom:10px;">Envie a pesquisa de satisfação ao solicitante</div>')
                +'<button onclick="dtv2SendSatisf()" style="padding:8px 16px;border:none;border-radius:8px;background:var(--custom-gradient,linear-gradient(135deg,#2f86d3,#1e5a8c));color:#fff;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:6px;">'
                +'<span class="material-symbols-outlined" style="font-size:15px;">send</span>'+(sent?'Reenviar':'Enviar pesquisa')+'</button>'
                +'</div>';
        } else {
            body.innerHTML='<p style="font-size:13px;color:#94a3b8;text-align:center;">Aguardando avaliação</p>';
        }
    });
}

window.dtv2SendSatisf = function(){
    var fd=new FormData();
    fd.append('action','send_request');
    fd.append('ticket_id', cfg.ticketId);
    fd.append('csrf_token', window.CSRF_TOKEN);
    fetch('../includes/api/chamados/v2_satisfaction.php',{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        if(json.success){ showToast('Pesquisa enviada por email!','success'); loadDetail(); }
        else showToast(json.message||'Erro.','error');
    });
};

// ---- Templates de resposta ----
var tplLoaded = false;
window.dtv2OpenTemplates = function(){
    var panel = document.getElementById('templatePanel');
    if(!panel) return;
    var open = panel.style.display !== 'none';
    panel.style.display = open ? 'none' : 'block';
    if(!open && !tplLoaded){ loadTemplates(); }
};

function loadTemplates(){
    tplLoaded = true;
    var el = document.getElementById('templateListInline');
    fetch('../includes/api/chamados/v2_templates.php?action=list&csrf_token='+encodeURIComponent(window.CSRF_TOKEN),{headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        if(!json.success||!json.data.length){ el.innerHTML='<span style="font-size:12px;color:#94a3b8;">Nenhum template cadastrado.</span>'; return; }
        el.innerHTML = json.data.map(function(t){
            var cores = {geral:'#3b82f6',fechamento:'#22c55e',aguardando:'#f59e0b',pendente:'#8b5cf6'};
            var cor = cores[t.tipo]||'#64748b';
            return '<button onclick="dtv2UseTpl('+JSON.stringify(t.conteudo)+')" style="padding:6px 12px;border:1.5px solid '+cor+'20;border-radius:20px;background:'+cor+'10;color:'+cor+';font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;transition:all 0.15s;" title="'+esc(t.conteudo)+'">'
                +esc(t.titulo)+'</button>';
        }).join('');
    });
}

window.dtv2UseTpl = function(conteudo){
    var ta = document.getElementById('chatMsg');
    if(ta){ ta.value = conteudo; ta.focus(); }
    var panel = document.getElementById('templatePanel');
    if(panel) panel.style.display = 'none';
};

// ---- Sidebar toggle ----
var stBtn=document.getElementById('sidebar-toggle');
var sb=document.querySelector('.sidebar');
if(stBtn&&sb){
    var fixa=localStorage.getItem('sidebar-fixa')==='true';
    if(fixa){sb.classList.add('fixa');document.getElementById('sidebar-toggle-icon').textContent='chevron_left';}
    stBtn.addEventListener('click',function(){
        sb.classList.toggle('fixa');
        var f=sb.classList.contains('fixa');
        localStorage.setItem('sidebar-fixa',f);
        document.getElementById('sidebar-toggle-icon').textContent=f?'chevron_left':'chevron_right';
    });
}

document.querySelectorAll('.submenu-toggle').forEach(function(btn){
    btn.addEventListener('click',function(e){
        e.preventDefault();
        var li=btn.closest('.has-submenu');
        if(li) li.classList.toggle('open');
    });
});

// ---- Init ----
loadDetail();

})();
</script>
<script src="../includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
<script src="../includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>
