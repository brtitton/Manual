<?php
require_once __DIR__ . '/../includes/security.php';
security_require_login_redirect('../Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/environment.php';
require_once __DIR__ . '/../includes/config/chamados_v2_config.php';
require_once __DIR__ . '/../includes/classes/Permissions.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$db   = new Database();
$conn = $db->getConnection();

$userId = (int)($_SESSION['user_id'] ?? 0);
$userNome  = 'Usuário';
$userCargo = '';
$userFoto  = '../includes/logos/profile-img.png';
$userNivel = 'usuario';

if ($conn && $userId > 0) {
    try {
        $stU = $conn->prepare("SELECT nome, nivel, cargo, foto FROM usuarios WHERE id = :id LIMIT 1");
        $stU->bindValue(':id', $userId, PDO::PARAM_INT);
        $stU->execute();
        $ud = $stU->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']  ?? $userNome;
            $userCargo = $ud['cargo'] ?? $userCargo;
            $userNivel = $ud['nivel'] ?? $userNivel;
            $userFoto  = !empty($ud['foto']) ? '../' . $ud['foto'] : $userFoto;
        }
    } catch (Throwable $e) {}
}

$isAdmin    = Permissions::isAdminLevel($userNivel);
$isDeveloper= Permissions::isDeveloperLevel($userNivel);
$canViewAll = Permissions::canManageTicketsFor($userNivel, $userCargo);
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Dashboard — Chamados GLPI</title>

    <link rel="stylesheet" href="../includes/css/fonts-local.css">
    <link rel="stylesheet" href="../includes/css/material-icons-local.css">
    <link rel="stylesheet" href="../<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="../includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">

    <style>
        .kpi-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:14px; margin-bottom:24px; }
        .kpi-card { background:#fff; border-radius:14px; padding:20px; box-shadow:0 2px 10px rgba(0,0,0,0.06); display:flex; flex-direction:column; gap:6px; }
        .kpi-icon { width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:22px; }
        .kpi-value { font-size:28px; font-weight:800; color:#1e293b; line-height:1; }
        .kpi-label { font-size:12px; color:#64748b; font-weight:500; }
        .kpi-delta { font-size:11px; font-weight:600; }
        .kpi-delta.up   { color:#22c55e; }
        .kpi-delta.down { color:#ef4444; }

        .dash-row { display:grid; grid-template-columns:2fr 1fr; gap:16px; margin-bottom:16px; }
        @media(max-width:800px){ .dash-row{ grid-template-columns:1fr; } }

        .dash-card { background:#fff; border-radius:14px; box-shadow:0 2px 10px rgba(0,0,0,0.06); overflow:hidden; }
        .dash-card-header { padding:14px 18px; border-bottom:1.5px solid #f1f5f9; display:flex; align-items:center; justify-content:space-between; }
        .dash-card-header h3 { font-size:13px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.4px; display:flex; align-items:center; gap:6px; margin:0; }
        .dash-card-body { padding:16px 18px; }

        /* Gráfico de barras simples (CSS) */
        .bar-chart { display:flex; flex-direction:column; gap:8px; }
        .bar-item { display:flex; align-items:center; gap:10px; }
        .bar-label { font-size:12px; color:#64748b; width:100px; flex-shrink:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .bar-track { flex:1; height:8px; background:#f1f5f9; border-radius:4px; overflow:hidden; }
        .bar-fill { height:100%; border-radius:4px; transition:width 0.6s ease; }
        .bar-count { font-size:12px; font-weight:700; color:#1e293b; width:30px; text-align:right; flex-shrink:0; }

        /* Linha do volume diário (Canvas) */
        #volumeCanvas { width:100%; height:160px; display:block; }

        /* Donut urgência */
        .urgencia-legend { display:flex; flex-direction:column; gap:8px; margin-top:14px; }
        .urgencia-leg-item { display:flex; align-items:center; gap:8px; font-size:13px; }
        .urgencia-leg-dot { width:12px; height:12px; border-radius:50%; flex-shrink:0; }

        /* Ranking */
        .rank-item { display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid #f1f5f9; }
        .rank-item:last-child { border-bottom:none; }
        .rank-pos { font-size:13px; font-weight:800; color:#94a3b8; width:20px; flex-shrink:0; }
        .rank-foto { width:32px; height:32px; border-radius:50%; object-fit:cover; flex-shrink:0; }
        .rank-info { flex:1; min-width:0; }
        .rank-nome { font-size:13px; font-weight:600; color:#1e293b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .rank-sub  { font-size:11px; color:#64748b; }
        .rank-badge { font-size:12px; font-weight:700; color:var(--custom-primary,#2f86d3); flex-shrink:0; }

        /* Período selector */
        .btn-header.active-period { background: rgba(255,255,255,0.38) !important; border-color: rgba(255,255,255,0.8) !important; font-weight: 700 !important; }

        /* Satisfação stars */
        .satisf-stars { font-size:32px; text-align:center; margin:8px 0; }
        .satisf-nota  { font-size:36px; font-weight:800; color:#1e293b; text-align:center; }
        .satisf-sub   { font-size:12px; color:#64748b; text-align:center; }

        [data-theme="dark"] .kpi-card,[data-theme="dark"] .dash-card { background:#1e293b; }
        [data-theme="dark"] .kpi-value,[data-theme="dark"] .rank-nome { color:#e2e8f0; }
    </style>

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        window.DASHV2 = { canViewAll: <?= $canViewAll?'true':'false' ?>, apiUrl: '../includes/api/chamados/v2_kpis.php' };
        (function(){ var t='light'; try{t=localStorage.getItem('glpi-theme')||'light';}catch(e){} document.documentElement.setAttribute('data-theme',t); })();
    </script>
<script src="../includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class')?app_environment_body_class():'',ENT_QUOTES,'UTF-8') ?>">

<?php $basePath = '../'; require_once '../includes/components/sidebar.php'; ?>

<main>
    <div class="page-header">
        <div class="page-header-content">
            <span class="material-symbols-outlined" style="font-size:22px;">dashboard</span>
            <div>
                <h1>Dashboard</h1>
                <p>Visão geral e métricas dos chamados</p>
            </div>
        </div>
        <div class="page-header-actions">
            <button class="btn-header" onclick="loadDash(7)"  data-p="7">7 dias</button>
            <button class="btn-header active-period" onclick="loadDash(30)" data-p="30">30 dias</button>
            <button class="btn-header" onclick="loadDash(90)" data-p="90">90 dias</button>
        </div>
    </div>

    <div class="content-area" style="padding:24px;">

        <!-- Skeleton -->
        <div id="dashSkeleton">
            <div style="display:grid;grid-template-columns:repeat(5,1fr);gap:14px;margin-bottom:24px;">
                <?php for($i=0;$i<5;$i++): ?><div class="v2-skeleton" style="height:100px;border-radius:14px;"></div><?php endfor; ?>
            </div>
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;">
                <div class="v2-skeleton" style="height:220px;border-radius:14px;"></div>
                <div class="v2-skeleton" style="height:220px;border-radius:14px;"></div>
            </div>
        </div>

        <div id="dashContent" style="display:none;">

            <!-- KPI Cards -->
            <div class="kpi-grid" id="kpiGrid"></div>

            <!-- Linha 1: Volume + Urgências -->
            <div class="dash-row">
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3><span class="material-symbols-outlined" style="font-size:15px;">bar_chart</span>Volume de Chamados</h3>
                        <span id="volumeSubtitle" style="font-size:11px;color:#94a3b8;"></span>
                    </div>
                    <div class="dash-card-body">
                        <canvas id="volumeCanvas" height="160"></canvas>
                    </div>
                </div>
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3><span class="material-symbols-outlined" style="font-size:15px;">priority_high</span>Por Urgência</h3>
                    </div>
                    <div class="dash-card-body">
                        <canvas id="urgCanvas" width="160" height="160" style="display:block;margin:0 auto;"></canvas>
                        <div class="urgencia-legend" id="urgLegend"></div>
                    </div>
                </div>
            </div>

            <!-- Linha 2: Tipos + Ranking/Satisfação -->
            <div class="dash-row">
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3><span class="material-symbols-outlined" style="font-size:15px;">category</span>Top Tipos</h3>
                    </div>
                    <div class="dash-card-body">
                        <div class="bar-chart" id="tiposChart"></div>
                    </div>
                </div>
                <div style="display:flex;flex-direction:column;gap:16px;">
                    <!-- Satisfação -->
                    <div class="dash-card" id="satisfCard" style="display:none;">
                        <div class="dash-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:15px;">star</span>Satisfação</h3>
                        </div>
                        <div class="dash-card-body" id="satisfCardBody"></div>
                    </div>
                    <!-- Ranking -->
                    <div class="dash-card" id="rankCard" style="display:none;">
                        <div class="dash-card-header">
                            <h3><span class="material-symbols-outlined" style="font-size:15px;">leaderboard</span>Ranking Técnicos</h3>
                        </div>
                        <div class="dash-card-body" id="rankBody"></div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</main>

<script src="../includes/js/toast.js"></script>
<script>
(function(){
'use strict';
var cfg = window.DASHV2;
var currentPeriodo = 30;

function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

function getCSSVar(v, fallback){
    var val = getComputedStyle(document.documentElement).getPropertyValue(v).trim();
    return val || fallback;
}
function hexToRgba(hex, alpha){
    hex = hex.replace('#','');
    if(hex.length===3) hex=hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
    var r=parseInt(hex.substring(0,2),16), g=parseInt(hex.substring(2,4),16), b=parseInt(hex.substring(4,6),16);
    return 'rgba('+r+','+g+','+b+','+alpha+')';
}

// ---- Carrega dados ----
window.loadDash = function(periodo){
    currentPeriodo = periodo;
    document.querySelectorAll('[data-p]').forEach(function(b){ b.classList.toggle('active-period', b.dataset.p == periodo); });

    fetch(cfg.apiUrl+'?periodo='+periodo+'&csrf_token='+encodeURIComponent(window.CSRF_TOKEN),
        {headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN}})
    .then(function(r){return r.json();})
    .then(function(json){
        if(!json.success){ showToast('Erro ao carregar dashboard.','error'); return; }
        document.getElementById('dashSkeleton').style.display='none';
        document.getElementById('dashContent').style.display='';
        renderKpis(json);
        renderVolume(json.volume_diario, periodo);
        renderUrgencias(json.urgencias);
        renderTipos(json.top_tipos);
        renderRanking(json.ranking_tecnicos);
        renderSatisf(json.satisf_media);
    })
    .catch(function(){ showToast('Erro de rede.','error'); });
};

// ---- KPI Cards ----
function renderKpis(json){
    var t = json.totais || {};
    var cards = [
        {icon:'inbox',        bg:'#dbeafe', color:'#2563eb', label:'Total',        value: t.total        || 0},
        {icon:'radio_button_checked', bg:'#fee2e2', color:'#dc2626', label:'Abertos',   value: t.aberto       || 0},
        {icon:'engineering',  bg:'#fef3c7', color:'#d97706', label:'Em Andamento', value: t.em_andamento  || 0},
        {icon:'check_circle', bg:'#dcfce7', color:'#16a34a', label:'Resolvidos',   value: t.resolvido     || 0},
        {icon:'schedule',     bg:'#ede9fe', color:'#7c3aed', label:'TMR (horas)',  value: json.tmr_horas  || '—'},
    ];
    if(json.taxa_sla !== null && json.taxa_sla !== undefined){
        cards.push({icon:'timer', bg:'#f0fdf4', color:'#15803d', label:'SLA cumprido', value: json.taxa_sla+'%'});
    }
    var el = document.getElementById('kpiGrid');
    el.innerHTML = cards.map(function(c){
        return '<div class="kpi-card">'
            +'<div class="kpi-icon" style="background:'+c.bg+';color:'+c.color+';">'
            +'<span class="material-symbols-outlined" style="font-size:20px;">'+c.icon+'</span></div>'
            +'<div class="kpi-value">'+c.value+'</div>'
            +'<div class="kpi-label">'+c.label+'</div>'
            +'</div>';
    }).join('');
}

// ---- Volume diário (Canvas nativo) ----
function renderVolume(dados, periodo){
    var el = document.getElementById('volumeSubtitle');
    if(el) el.textContent = 'Últimos '+periodo+' dias';

    var canvas = document.getElementById('volumeCanvas');
    if(!canvas) return;
    var ctx = canvas.getContext('2d');
    var W = canvas.offsetWidth || 400;
    var H = 140;
    canvas.width = W; canvas.height = H;
    ctx.clearRect(0,0,W,H);

    if(!dados||!dados.length){ ctx.fillStyle='#94a3b8'; ctx.font='13px Poppins,sans-serif'; ctx.fillText('Sem dados no período',W/2-60,H/2); return; }

    var maxQtd = Math.max.apply(null, dados.map(function(d){ return parseInt(d.qtd,10); }));
    if(maxQtd===0) maxQtd=1;
    var pad = 24; var barW = Math.max(4, Math.floor((W - pad*2) / dados.length) - 2);

    // Cor do gradiente — segue tema
    var C_PRIMARY = getCSSVar('--custom-primary','#2f86d3');
    var grad = ctx.createLinearGradient(0,0,0,H-pad);
    grad.addColorStop(0, hexToRgba(C_PRIMARY, 0.85));
    grad.addColorStop(1, hexToRgba(C_PRIMARY, 0.20));

    dados.forEach(function(d, i){
        var qtd = parseInt(d.qtd,10);
        var x = pad + i * ((W - pad*2) / dados.length);
        var barH = Math.round((qtd / maxQtd) * (H - pad*2));
        var y = H - pad - barH;

        ctx.fillStyle = grad;
        ctx.beginPath();
        ctx.roundRect(x, y, barW, barH, [3,3,0,0]);
        ctx.fill();

        // Label no topo
        if(qtd > 0){
            ctx.fillStyle='#475569'; ctx.font='10px Poppins,sans-serif'; ctx.textAlign='center';
            ctx.fillText(qtd, x+barW/2, y-4);
        }
    });

    // Linha base
    ctx.strokeStyle='#e2e8f0'; ctx.lineWidth=1;
    ctx.beginPath(); ctx.moveTo(pad,H-pad); ctx.lineTo(W-pad,H-pad); ctx.stroke();
}

// ---- Donut urgência (Canvas) ----
function renderUrgencias(urgencias){
    var canvas = document.getElementById('urgCanvas');
    if(!canvas||!urgencias||!urgencias.length) return;
    var ctx = canvas.getContext('2d');
    var W=160,H=160,cx=80,cy=80,r=60,innerR=36;
    canvas.width=W; canvas.height=H;

    var cores = {alta:'#ef4444',media:'#f59e0b',baixa:'#22c55e'};
    var total = urgencias.reduce(function(s,u){return s+parseInt(u.qtd,10);},0);
    if(!total){ ctx.fillStyle='#e2e8f0'; ctx.beginPath(); ctx.arc(cx,cy,r,0,Math.PI*2); ctx.fill(); return; }

    var startAngle = -Math.PI/2;
    urgencias.forEach(function(u){
        var qtd = parseInt(u.qtd,10);
        var slice = (qtd/total)*Math.PI*2;
        var cor = cores[u.urgencia]||'#94a3b8';
        ctx.beginPath();
        ctx.moveTo(cx,cy);
        ctx.arc(cx,cy,r,startAngle,startAngle+slice);
        ctx.closePath();
        ctx.fillStyle=cor; ctx.fill();
        startAngle+=slice;
    });

    // Buraco interno
    ctx.beginPath(); ctx.arc(cx,cy,innerR,0,Math.PI*2); ctx.fillStyle='#fff'; ctx.fill();

    // Total no centro
    ctx.fillStyle='#1e293b'; ctx.font='bold 18px Poppins,sans-serif'; ctx.textAlign='center'; ctx.textBaseline='middle';
    ctx.fillText(total,cx,cy);

    // Legenda
    var leg = document.getElementById('urgLegend');
    if(leg){
        leg.innerHTML = urgencias.map(function(u){
            var pct = Math.round(parseInt(u.qtd,10)/total*100);
            var cor = cores[u.urgencia]||'#94a3b8';
            var label = {alta:'Alta',media:'Média',baixa:'Baixa'}[u.urgencia]||(u.urgencia||'—');
            return '<div class="urgencia-leg-item"><div class="urgencia-leg-dot" style="background:'+cor+'"></div>'
                +'<span style="flex:1;font-size:12px;color:#374151;">'+esc(label)+'</span>'
                +'<span style="font-size:12px;font-weight:700;color:#1e293b;">'+u.qtd+' ('+pct+'%)</span></div>';
        }).join('');
    }
}

// ---- Tipos (barras) ----
function renderTipos(tipos){
    var el = document.getElementById('tiposChart');
    if(!el||!tipos||!tipos.length){ if(el) el.innerHTML='<p style="color:#94a3b8;font-size:13px;">Sem dados.</p>'; return; }
    var maxQtd = Math.max.apply(null, tipos.map(function(t){return parseInt(t.qtd,10);}));
    var colors=[getCSSVar('--custom-primary','#2f86d3'),'#f59e0b','#22c55e','#ef4444','#8b5cf6','#06b6d4'];
    el.innerHTML = tipos.map(function(t,i){
        var pct = maxQtd>0?Math.round(parseInt(t.qtd,10)/maxQtd*100):0;
        return '<div class="bar-item">'
            +'<div class="bar-label" title="'+esc(t.nome)+'">'+esc(t.nome)+'</div>'
            +'<div class="bar-track"><div class="bar-fill" style="width:'+pct+'%;background:'+colors[i%colors.length]+'"></div></div>'
            +'<div class="bar-count">'+t.qtd+'</div>'
            +'</div>';
    }).join('');
}

// ---- Ranking ----
function renderRanking(ranking){
    var card = document.getElementById('rankCard');
    var body = document.getElementById('rankBody');
    if(!card||!body) return;
    if(!ranking||!ranking.length){ card.style.display='none'; return; }
    card.style.display='';
    body.innerHTML = ranking.map(function(r,i){
        var foto = r.foto?'../'+r.foto:'../includes/logos/profile-img.png';
        var medals=['🥇','🥈','🥉'];
        return '<div class="rank-item">'
            +'<div class="rank-pos">'+(medals[i]||('#'+(i+1)))+'</div>'
            +'<img class="rank-foto" src="'+esc(foto)+'" onerror="this.src=\'../includes/logos/profile-img.png\'">'
            +'<div class="rank-info"><div class="rank-nome">'+esc(r.nome)+'</div>'
            +'<div class="rank-sub">TMR: '+(r.tmr_medio||'—')+'h</div></div>'
            +'<div class="rank-badge">'+r.resolvidos+' ✓</div>'
            +'</div>';
    }).join('');
}

// ---- Satisfação ----
function renderSatisf(data){
    var card = document.getElementById('satisfCard');
    var body = document.getElementById('satisfCardBody');
    if(!card||!body) return;
    if(!data){ card.style.display='none'; return; }
    card.style.display='';
    var nota  = parseFloat(data.media||0);
    var stars = '';
    for(var i=1;i<=5;i++) stars+= i<=Math.round(nota)?'⭐':'☆';
    body.innerHTML='<div class="satisf-nota">'+nota.toFixed(1)+'</div>'
        +'<div class="satisf-stars">'+stars+'</div>'
        +'<div class="satisf-sub">'+data.total+' avaliação(ões)</div>';
}

// ---- Sidebar toggle ----
var stBtn=document.getElementById('sidebar-toggle');
var sb=document.querySelector('.sidebar');
if(stBtn&&sb){
    var fixa=localStorage.getItem('sidebar-fixa')==='true';
    if(fixa){sb.classList.add('fixa');document.getElementById('sidebar-toggle-icon').textContent='chevron_left';}
    stBtn.addEventListener('click',function(){ sb.classList.toggle('fixa'); var f=sb.classList.contains('fixa'); localStorage.setItem('sidebar-fixa',f); document.getElementById('sidebar-toggle-icon').textContent=f?'chevron_left':'chevron_right'; });
}
document.querySelectorAll('.submenu-toggle').forEach(function(btn){ btn.addEventListener('click',function(e){ e.preventDefault(); var li=btn.closest('.has-submenu'); if(li) li.classList.toggle('open'); }); });

// ---- Init ----
loadDash(30);

})();
</script>
<script src="../includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
<script src="../includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>
