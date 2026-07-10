<?php
/**
 * Painel do Técnico — visão focada no atendimento diário.
 * Acesso: técnicos, admins e desenvolvedores.
 */
require_once __DIR__ . '/../includes/security.php';
security_require_login_redirect('../Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/classes/Permissions.php';
require_once __DIR__ . '/../includes/classes/WorkflowEngine.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$db   = new Database();
$conn = $db->getConnection();

$userId    = (int)($_SESSION['user_id'] ?? 0);
$userNome  = 'Técnico';
$userNivel = 'usuario';
$userCargo = '';
$userFoto  = '../includes/logos/profile-img.png';

if ($conn && $userId > 0) {
    try {
        $st = $conn->prepare("SELECT nome, nivel, cargo, foto FROM usuarios WHERE id = ? LIMIT 1");
        $st->execute(array($userId));
        $ud = $st->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']  ?? $userNome;
            $userNivel = $ud['nivel'] ?? $userNivel;
            $userCargo = $ud['cargo'] ?? $userCargo;
            $userFoto  = !empty($ud['foto']) ? '../' . $ud['foto'] : $userFoto;
        }
    } catch (Throwable $e) {}
}

$canManage = Permissions::canManageTicketsFor($userNivel, $userCargo);
if (!$canManage) {
    header('Location: index.php');
    exit;
}

// Garante tabelas de workflow
try { WorkflowEngine::ensureSchema($conn); } catch (Throwable $e) {}

// ---- KPIs rápidos para o técnico ----
$kpis = array('meus' => 0, 'sem_tecnico' => 0, 'sla_risco' => 0, 'resolvidos_hoje' => 0);
try {
    $st = $conn->prepare("SELECT COUNT(*) FROM chamados WHERE atendente_id = ? AND status NOT IN ('RESOLVIDO','CANCELADO')");
    $st->execute(array($userId));
    $kpis['meus'] = (int)$st->fetchColumn();

    $kpis['sem_tecnico'] = (int)$conn->query("SELECT COUNT(*) FROM chamados WHERE (atendente_id IS NULL OR atendente_id = 0) AND status = 'ABERTO'")->fetchColumn();

    // SLA em risco: abertos há mais de 24h sem resposta (heurística simples)
    $kpis['sla_risco'] = (int)$conn->query("
        SELECT COUNT(*) FROM chamados
        WHERE status IN ('ABERTO','EM ANDAMENTO')
          AND data_criacao < NOW() - INTERVAL 24 HOUR
    ")->fetchColumn();

    $kpis['resolvidos_hoje'] = (int)$conn->query("
        SELECT COUNT(*) FROM chamados
        WHERE status = 'RESOLVIDO'
          AND DATE(COALESCE(completed_at, updated_at)) = CURDATE()
    ")->fetchColumn();
} catch (Throwable $e) {}

// ---- Status configurados ----
$allStatuses = array();
try { $allStatuses = WorkflowEngine::allStatuses($conn); } catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Painel do Técnico — GLPI</title>

    <link rel="stylesheet" href="../includes/css/fonts-local.css">
    <link rel="stylesheet" href="../includes/css/material-icons-local.css">
    <link rel="stylesheet" href="../<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="../includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        window.TECH_PANEL = {
            userId:    <?= $userId ?>,
            userNome:  <?= json_encode($userNome) ?>,
            canManage: true,
            apiList:   '../includes/api/chamados/v2_list.php',
            apiStatus: '../includes/api/chamados/atualizar_status.php',
            apiAssume: '../includes/api/chamados/assumir-chamado.php',
            apiWorkflow: '../includes/api/chamados/workflow_statuses.php',
        };
        (function(){
            var t='light'; try{t=localStorage.getItem('glpi-theme')||'light';}catch(e){}
            document.documentElement.setAttribute('data-theme',t);
        })();
    </script>

    <style>
        .tech-page { padding: 24px 16px 60px; width: 100%; }

        /* ---- KPI Strip ---- */
        .tech-kpi-strip {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
            gap: 14px;
            margin-bottom: 28px;
        }
        .tech-kpi {
            background: var(--surface, #fff);
            border: 1px solid var(--border, #e5e7eb);
            border-radius: 14px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            gap: 14px;
            transition: .2s;
        }
        .tech-kpi:hover { box-shadow: 0 4px 14px rgba(0,0,0,.07); }
        .tech-kpi-icon {
            width: 46px; height: 46px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 22px; color: #fff;
        }
        .kpi-blue   { background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669)); }
        .kpi-amber  { background: linear-gradient(135deg,#f59e0b,#d97706); }
        .kpi-red    { background: linear-gradient(135deg,#ef4444,#dc2626); }
        .kpi-green  { background: linear-gradient(135deg,#10b981,#059669); }
        .tech-kpi-val  { font-size: 28px; font-weight: 700; color: var(--text-primary,#111827); line-height: 1; }
        .tech-kpi-label{ font-size: 12px; color: var(--text-secondary,#6b7280); margin-top: 3px; }

        /* ---- Seções ---- */
        .tech-sections { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media(max-width: 900px){ .tech-sections { grid-template-columns: 1fr; } }

        .tech-section {
            background: var(--surface, #fff);
            border: 1px solid var(--border, #e5e7eb);
            border-radius: 14px;
            overflow: hidden;
        }
        .tech-section-full { grid-column: 1 / -1; }

        .tech-section-header {
            padding: 14px 18px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid var(--border, #e5e7eb);
            background: var(--surface-2, #f9fafb);
        }
        .tech-section-icon {
            width: 34px; height: 34px;
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; color: #fff;
        }
        .tech-section-title { font-size: 14px; font-weight: 700; color: var(--text-primary,#111827); flex: 1; }
        .tech-section-count {
            font-size: 12px; font-weight: 700;
            background: var(--custom-primary, #10b981);
            color: #fff; padding: 2px 8px; border-radius: 12px;
        }

        .tech-ticket-list { max-height: 440px; overflow-y: auto; }

        /* ---- Ticket Row ---- */
        .tech-ticket-row {
            padding: 12px 18px;
            border-bottom: 1px solid var(--border, #f3f4f6);
            display: flex;
            align-items: flex-start;
            gap: 12px;
            transition: background .15s;
        }
        .tech-ticket-row:last-child { border-bottom: none; }
        .tech-ticket-row:hover { background: color-mix(in srgb, var(--custom-primary,#10b981) 5%, white); }
        [data-theme="dark"] .tech-ticket-row:hover { background: rgba(255,255,255,.03); }

        .tech-ticket-id   { font-size: 11px; font-weight: 700; color: var(--custom-primary,#10b981); white-space: nowrap; padding-top: 2px; }
        .tech-ticket-body { flex: 1; min-width: 0; }
        .tech-ticket-title{ font-size: 13px; font-weight: 600; color: var(--text-primary,#111827); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .tech-ticket-meta { font-size: 11px; color: var(--text-secondary,#9ca3af); margin-top: 2px; }

        .tech-status-badge {
            font-size: 11px;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 10px;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .tech-urgencia-dot {
            width: 8px; height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
            margin-top: 6px;
        }
        .urg-alta   { background: #ef4444; }
        .urg-media  { background: #f59e0b; }
        .urg-baixa  { background: #10b981; }

        .tech-ticket-actions { display: flex; gap: 6px; flex-shrink: 0; align-items: center; }
        .tech-btn {
            border: none;
            padding: 5px 10px;
            border-radius: 7px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 4px;
            transition: .2s;
        }
        .tech-btn .material-icons { font-size: 14px; }
        .tech-btn-assume {
            background: color-mix(in srgb, var(--custom-primary,#10b981) 12%, white);
            color: var(--custom-primary,#10b981);
        }
        .tech-btn-assume:hover {
            background: color-mix(in srgb, var(--custom-primary,#10b981) 22%, white);
        }
        .tech-btn-view   { background: #f0fdf4; color: #166534; }
        .tech-btn-view:hover { background: #dcfce7; }
        .tech-btn-status { background: #fefce8; color: #854d0e; }
        .tech-btn-status:hover { background: #fef9c3; }

        /* ---- Empty state ---- */
        .tech-empty {
            padding: 36px 20px;
            text-align: center;
            color: #9ca3af;
        }
        .tech-empty .material-icons { font-size: 40px; display: block; margin-bottom: 8px; }

        /* ---- Modal status rápido ---- */
        .tech-status-modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,.45);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        .tech-status-modal-overlay.active { display: flex; }
        .tech-status-modal {
            background: var(--surface,#fff);
            border-radius: 16px;
            width: 380px;
            max-width: 95vw;
            box-shadow: 0 20px 60px rgba(0,0,0,.18);
            overflow: hidden;
        }
        .tech-status-modal-head {
            padding: 18px 20px;
            background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669));
            color: #fff;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .tech-status-modal-head h3 { font-size: 15px; font-weight: 700; margin: 0; }
        .tech-status-modal-body { padding: 20px; }
        .tech-status-opts { display: flex; flex-direction: column; gap: 8px; }
        .tech-status-opt {
            padding: 10px 14px;
            border-radius: 10px;
            border: 2px solid transparent;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 600;
            transition: .15s;
        }
        .tech-status-opt:hover { border-color: var(--custom-primary,#10b981); }
        .tech-status-opt .material-icons { font-size: 18px; }
        .tech-status-modal-footer { padding: 0 20px 16px; display: flex; justify-content: flex-end; }
        .tech-modal-cancel {
            border: 1px solid #d1d5db;
            background: transparent;
            padding: 8px 18px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            color: #6b7280;
            transition: .15s;
        }
        .tech-modal-cancel:hover { background: #f3f4f6; }

        .sla-risk-row { border-left: 3px solid #ef4444 !important; }
    </style>

    <script src="../includes/js/sidebar.js" defer></script>
</head>
<body>
<?php $basePath = '../'; require_once '../includes/components/sidebar.php'; ?>

<main>
    <div class="page-header">
        <div class="page-header-content">
            <h1>Painel do Técnico</h1>
            <p>Olá, <?= htmlspecialchars($userNome) ?> — visão de atendimento diário</p>
        </div>
        <div class="page-header-actions">
            <a href="index.php" class="btn-back">
                <span class="material-icons">list</span>
                Todos os chamados
            </a>
            <a href="dashboard.php" class="btn-back">
                <span class="material-icons">dashboard</span>
                Dashboard
            </a>
        </div>
    </div>

    <div class="tech-page">

        <!-- KPI Strip -->
        <div class="tech-kpi-strip">
            <div class="tech-kpi">
                <div class="tech-kpi-icon kpi-blue"><span class="material-icons">assignment_ind</span></div>
                <div><div class="tech-kpi-val" id="kpi-meus"><?= $kpis['meus'] ?></div><div class="tech-kpi-label">Meus chamados</div></div>
            </div>
            <div class="tech-kpi">
                <div class="tech-kpi-icon kpi-amber"><span class="material-icons">inbox</span></div>
                <div><div class="tech-kpi-val" id="kpi-sem"><?= $kpis['sem_tecnico'] ?></div><div class="tech-kpi-label">Sem técnico</div></div>
            </div>
            <div class="tech-kpi">
                <div class="tech-kpi-icon kpi-red"><span class="material-icons">warning</span></div>
                <div><div class="tech-kpi-val" id="kpi-sla"><?= $kpis['sla_risco'] ?></div><div class="tech-kpi-label">SLA em risco</div></div>
            </div>
            <div class="tech-kpi">
                <div class="tech-kpi-icon kpi-green"><span class="material-icons">check_circle</span></div>
                <div><div class="tech-kpi-val" id="kpi-hoje"><?= $kpis['resolvidos_hoje'] ?></div><div class="tech-kpi-label">Resolvidos hoje</div></div>
            </div>
        </div>

        <!-- Seções -->
        <div class="tech-sections">

            <!-- Meus chamados -->
            <div class="tech-section">
                <div class="tech-section-header">
                    <div class="tech-section-icon kpi-blue"><span class="material-icons" style="font-size:16px">assignment_ind</span></div>
                    <span class="tech-section-title">Meus chamados ativos</span>
                    <span class="tech-section-count" id="count-meus">0</span>
                </div>
                <div class="tech-ticket-list" id="list-meus">
                    <div class="tech-empty"><span class="material-icons">hourglass_empty</span>Carregando...</div>
                </div>
            </div>

            <!-- Sem técnico -->
            <div class="tech-section">
                <div class="tech-section-header">
                    <div class="tech-section-icon kpi-amber"><span class="material-icons" style="font-size:16px">inbox</span></div>
                    <span class="tech-section-title">Fila — sem técnico</span>
                    <span class="tech-section-count" id="count-fila">0</span>
                </div>
                <div class="tech-ticket-list" id="list-fila">
                    <div class="tech-empty"><span class="material-icons">hourglass_empty</span>Carregando...</div>
                </div>
            </div>

            <!-- SLA em risco (seção completa) -->
            <div class="tech-section tech-section-full">
                <div class="tech-section-header">
                    <div class="tech-section-icon kpi-red"><span class="material-icons" style="font-size:16px">warning</span></div>
                    <span class="tech-section-title">SLA em risco — abertos há mais de 24h</span>
                    <span class="tech-section-count" id="count-sla">0</span>
                </div>
                <div class="tech-ticket-list" id="list-sla">
                    <div class="tech-empty"><span class="material-icons">hourglass_empty</span>Carregando...</div>
                </div>
            </div>

        </div>
    </div>
</main>

<!-- Modal: alterar status -->
<div class="tech-status-modal-overlay" id="statusModal">
    <div class="tech-status-modal">
        <div class="tech-status-modal-head">
            <span class="material-icons">swap_horiz</span>
            <h3>Alterar status — Chamado #<span id="modalTicketId"></span></h3>
        </div>
        <div class="tech-status-modal-body">
            <div class="tech-status-opts" id="statusOpts">
                <div style="text-align:center;padding:20px;color:#9ca3af">Carregando opções...</div>
            </div>
        </div>
        <div class="tech-status-modal-footer">
            <button class="tech-modal-cancel" id="closeStatusModal">Cancelar</button>
        </div>
    </div>
</div>

<script>
(function(){
    var csrf       = window.CSRF_TOKEN || '';
    var panel      = window.TECH_PANEL || {};
    var apiList    = panel.apiList    || '../includes/api/chamados/v2_list.php';
    var apiStatus  = panel.apiStatus  || '../includes/api/chamados/atualizar_status.php';
    var apiAssume  = panel.apiAssume  || '../includes/api/chamados/assumir-chamado.php';
    var apiWorkflow= panel.apiWorkflow|| '../includes/api/chamados/workflow_statuses.php';
    var userId     = panel.userId     || 0;

    function escHtml(s) {
        return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function urgDot(u) {
        var cls = u === 'alta' ? 'urg-alta' : (u === 'media' ? 'urg-media' : 'urg-baixa');
        return '<div class="tech-urgencia-dot ' + cls + '"></div>';
    }

    function statusBadge(status, color) {
        color = color || '#6c757d';
        var bg = color + '1a'; // 10% opacity
        return '<span class="tech-status-badge" style="background:' + bg + ';color:' + color + '">' + escHtml(status) + '</span>';
    }

    function timeAgo(dateStr) {
        var d = new Date(dateStr.replace(' ','T'));
        var diff = Math.floor((Date.now() - d.getTime()) / 60000);
        if (diff < 1)    return 'agora';
        if (diff < 60)   return diff + 'min';
        if (diff < 1440) return Math.floor(diff/60) + 'h';
        return Math.floor(diff/1440) + 'd';
    }

    // ---- Status configurados (para badge colorido) ----
    var statusMap = {}; // slug → {name, color, icon}
    fetch(apiWorkflow)
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (d.success && d.statuses) {
                d.statuses.forEach(function(s){ statusMap[s.slug] = s; });
            }
        });

    function resolveStatusDisplay(rawStatus) {
        // Normaliza legado
        var map = {
            'ABERTO':'aberto','EM ANDAMENTO':'em_andamento',
            'AGUARDANDO':'aguardando','AGENDADO':'agendado',
            'RESOLVIDO':'resolvido','CANCELADO':'cancelado'
        };
        var slug = map[rawStatus] || rawStatus.toLowerCase().replace(/ /g,'_');
        var s = statusMap[slug];
        return s ? { name: s.name, color: s.color } : { name: rawStatus, color: '#6c757d' };
    }

    function buildTicketRow(t, showAssume) {
        var sd    = resolveStatusDisplay(t.status || '');
        var sla   = t.sla_em_risco ? ' sla-risk-row' : '';
        var time  = timeAgo(t.data_criacao || t.created_at || '');
        var titulo= t.assunto || t.tipo_solicitacao || '#' + t.id;

        return '<div class="tech-ticket-row' + sla + '" data-id="' + t.id + '">' +
            urgDot(t.urgencia) +
            '<div class="tech-ticket-id">#' + t.id + '</div>' +
            '<div class="tech-ticket-body">' +
                '<div class="tech-ticket-title" title="' + escHtml(titulo) + '">' + escHtml(titulo) + '</div>' +
                '<div class="tech-ticket-meta">' + escHtml(t.tipo_solicitacao||'') + ' · ' + escHtml(t.solicitante||'') + ' · ' + time + '</div>' +
            '</div>' +
            statusBadge(sd.name, sd.color) +
            '<div class="tech-ticket-actions">' +
                (showAssume ? '<button class="tech-btn tech-btn-assume btn-assume" data-id="' + t.id + '" title="Assumir"><span class="material-icons">person_add</span></button>' : '') +
                '<button class="tech-btn tech-btn-status btn-change-status" data-id="' + t.id + '" data-status="' + escHtml(t.status||'') + '" title="Alterar status"><span class="material-icons">swap_horiz</span></button>' +
                '<a class="tech-btn tech-btn-view" href="detalhe.php?id=' + t.id + '" title="Ver chamado"><span class="material-icons">open_in_new</span></a>' +
            '</div>' +
        '</div>';
    }

    function loadSection(listEl, params, showAssume, countEl) {
        var url = apiList + '?per_page=30&order_by=data_criacao&order_dir=DESC&csrf_token=' + encodeURIComponent(csrf);
        Object.keys(params).forEach(function(k){ url += '&' + k + '=' + encodeURIComponent(params[k]); });

        listEl.innerHTML = '<div class="tech-empty"><span class="material-icons" style="animation:spin 1s linear infinite">autorenew</span></div>';

        fetch(url)
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (!data.success) {
                    listEl.innerHTML = '<div class="tech-empty"><span class="material-icons">error</span>Erro ao carregar</div>';
                    return;
                }
                var items = data.chamados || data.tickets || [];
                if (countEl) countEl.textContent = data.total || items.length;
                if (!items.length) {
                    listEl.innerHTML = '<div class="tech-empty"><span class="material-icons">check_circle</span>Nenhum chamado aqui</div>';
                    return;
                }
                var html = '';
                items.forEach(function(t){ html += buildTicketRow(t, showAssume); });
                listEl.innerHTML = html;
            })
            .catch(function(){
                listEl.innerHTML = '<div class="tech-empty"><span class="material-icons">wifi_off</span>Sem conexão</div>';
            });
    }

    function loadAll() {
        loadSection(
            document.getElementById('list-meus'),
            { atendente_id: userId, status: '' },
            false,
            document.getElementById('count-meus')
        );
        loadSection(
            document.getElementById('list-fila'),
            { status: 'ABERTO', sem_tecnico: 1 },
            true,
            document.getElementById('count-fila')
        );
        loadSection(
            document.getElementById('list-sla'),
            { status: '', sla_risco: 1 },
            false,
            document.getElementById('count-sla')
        );
    }

    // ---- Assumir chamado ----
    document.addEventListener('click', function(e){
        var btn = e.target.closest('.btn-assume');
        if (!btn) return;
        var id = btn.dataset.id;
        btn.disabled = true;
        fetch(apiAssume, {
            method: 'POST',
            headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body: 'csrf_token=' + encodeURIComponent(csrf) + '&chamado_id=' + encodeURIComponent(id)
        })
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (d.success) {
                if (typeof showToast === 'function') showToast('Chamado #' + id + ' assumido!', 'success');
                loadAll();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Erro ao assumir.', 'error');
                btn.disabled = false;
            }
        });
    });

    // ---- Modal alterar status ----
    var modal        = document.getElementById('statusModal');
    var modalId      = document.getElementById('modalTicketId');
    var statusOpts   = document.getElementById('statusOpts');
    var closeModal   = document.getElementById('closeStatusModal');
    var currentTkId  = 0;

    document.addEventListener('click', function(e){
        var btn = e.target.closest('.btn-change-status');
        if (!btn) return;
        currentTkId = parseInt(btn.dataset.id, 10);
        modalId.textContent = currentTkId;
        modal.classList.add('active');
        statusOpts.innerHTML = '<div style="text-align:center;padding:20px;color:#9ca3af">Carregando opções...</div>';

        fetch(apiWorkflow + '?ticket_id=' + currentTkId)
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (!d.success) {
                    statusOpts.innerHTML = '<p>Erro ao carregar.</p>';
                    return;
                }
                var transitions = d.transitions || [];
                if (!transitions.length) {
                    statusOpts.innerHTML = '<p style="color:#9ca3af;text-align:center">Sem transições disponíveis.</p>';
                    return;
                }
                var html = '';
                transitions.forEach(function(t){
                    var bg = (t.color || '#6c757d') + '1a';
                    html += '<div class="tech-status-opt" style="background:' + bg + ';color:' + escHtml(t.color||'#111') + '"' +
                        ' data-slug="' + escHtml(t.to_slug) + '">' +
                        '<span class="material-icons">' + escHtml(t.icon||'circle') + '</span>' +
                        escHtml(t.name) +
                        '</div>';
                });
                statusOpts.innerHTML = html;
            });
    });

    closeModal.addEventListener('click', function(){ modal.classList.remove('active'); });
    modal.addEventListener('click', function(e){ if (e.target === modal) modal.classList.remove('active'); });

    statusOpts.addEventListener('click', function(e){
        var opt = e.target.closest('.tech-status-opt');
        if (!opt || !currentTkId) return;
        var slug = opt.dataset.slug;
        opt.style.opacity = '.5';

        fetch(apiStatus, {
            method: 'POST',
            headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body: 'csrf_token=' + encodeURIComponent(csrf) +
                '&id_chamado=' + encodeURIComponent(currentTkId) +
                '&id_status=' + encodeURIComponent(slug)
        })
        .then(function(r){ return r.json(); })
        .then(function(d){
            modal.classList.remove('active');
            if (d.success) {
                if (typeof showToast === 'function') showToast('Status atualizado com sucesso!', 'success');
                loadAll();
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Erro ao atualizar.', 'error');
            }
        });
    });

    // ---- Estilo spin ----
    var style = document.createElement('style');
    style.textContent = '@keyframes spin{to{transform:rotate(360deg)}}';
    document.head.appendChild(style);

    loadAll();

    // Auto-refresh a cada 2 minutos
    setInterval(loadAll, 120000);
})();
</script>

<script src="../includes/js/toast.js"></script>
</body>
</html>
