<?php
require_once __DIR__ . '/../includes/security.php';
security_require_login_redirect('../Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/environment.php';
require_once __DIR__ . '/../includes/config/chamados_v2_config.php';
require_once __DIR__ . '/../includes/classes/Permissions.php';
require_once __DIR__ . '/../includes/classes/ConfidentialTickets.php';
require_once __DIR__ . '/../includes/sla.php';

$db   = new Database();
$conn = $db->getConnection();

// Garante schema V2
try { chamados_v2_ensure_schema($conn); } catch (Throwable $e) {
    error_log('[chamados_v2] schema: ' . $e->getMessage());
}

$userId = (int)($_SESSION['user_id'] ?? 0);

$userNome  = 'Usuário';
$userCargo = 'Cargo';
$userFoto  = '../includes/logos/profile-img.png';
$userNivel = 'usuario';
$userGrupo = '';
$userEmail = '';
$userLogin = '-';

if ($conn && $userId > 0) {
    try {
        $stmtU = $conn->prepare("SELECT nome, email, usuario, nivel, cargo, foto, grupo FROM usuarios WHERE id = :id LIMIT 1");
        $stmtU->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmtU->execute();
        $ud = $stmtU->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']    ?? $userNome;
            $userEmail = $ud['email']   ?? $userEmail;
            $userCargo = $ud['cargo']   ?? $userCargo;
            $userNivel = $ud['nivel']   ?? $userNivel;
            $userFoto  = !empty($ud['foto']) ? '../' . $ud['foto'] : $userFoto;
            $userLogin = $ud['usuario'] ?? $userLogin;
            $userGrupo = $ud['grupo']   ?? $userGrupo;
        }
    } catch (Throwable $e) { /* mantém defaults */ }
}

$isAdmin    = Permissions::isAdminLevel($userNivel);
$isDeveloper= Permissions::isDeveloperLevel($userNivel);
$isTech     = Permissions::isTechnicianLevel($userNivel) || Permissions::isTechnicalCargo($userCargo);
$canViewAll = Permissions::canManageTicketsFor($userNivel, $userCargo);

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// Tipos de chamado para filtro
$tiposFiltro = [];
try {
    $stmtT = $conn->query("SELECT id, name, icon, color FROM ticket_types WHERE is_active = 1 ORDER BY sort_order ASC, name ASC");
    $tiposFiltro = $stmtT->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Técnicos para filtro (admin/tech only)
$tecnicosFiltro = [];
if ($canViewAll) {
    try {
        $stmtTec = $conn->query("SELECT id, nome FROM usuarios WHERE nivel IN ('admin','tecnico','técnico','desenvolvedor','developer','dev') AND ativo = 1 ORDER BY nome ASC");
        $tecnicosFiltro = $stmtTec->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}

$perPageOpts = array_map('intval', explode(',', CHAMADOS_V2_PER_PAGE_OPTIONS));
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Chamados — GLPI</title>

    <link rel="stylesheet" href="../includes/css/fonts-local.css">
    <link rel="stylesheet" href="../includes/css/material-icons-local.css">
    <link rel="stylesheet" href="../<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="../includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
        window.CHAMADOS_V2 = {
            canViewAll:  <?= $canViewAll  ? 'true' : 'false' ?>,
            isAdmin:     <?= $isAdmin     ? 'true' : 'false' ?>,
            userId:      <?= $userId ?>,
            perPageOpts: <?= json_encode($perPageOpts) ?>,
            perPageDef:  <?= CHAMADOS_V2_PER_PAGE_DEFAULT ?>,
            apiUrl:      '../includes/api/chamados/v2_list.php',
        };
        (function() {
            var t = 'light';
            try { t = localStorage.getItem('glpi-theme') || 'light'; } catch(e){}
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
<script src="../includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">

<?php if (!empty($_SESSION['flash_message'])):
    $flashMessage = $_SESSION['flash_message'];
    $flashType    = $_SESSION['flash_type'] ?? 'success';
    $flashLink    = !empty($_SESSION['password_reset_link']) ? $_SESSION['password_reset_link'] : null;
    $hasPasswordResetLink = $flashLink !== null;
    unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['password_reset_link']);
?>
    <?php if ($hasPasswordResetLink): ?>
        <div class="flash-message flash-<?= $flashType === 'error' ? 'error' : 'success' ?>" id="flashMessage">
            <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?>
            <a class="password-reset-flash-link" href="<?= htmlspecialchars($flashLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                Abrir alteração de senha
            </a>
        </div>
    <?php else: ?>
        <!-- Toast padrão (cor do tema do usuário, centralizado) -->
        <script src="../includes/js/toast.js"></script>
        <script>
            (function () {
                var msg  = <?= json_encode($flashMessage, JSON_UNESCAPED_UNICODE) ?>;
                var type = <?= json_encode($flashType,    JSON_UNESCAPED_UNICODE) ?>;
                function fire() {
                    if (typeof window.showToast === 'function') window.showToast(msg, type);
                    else setTimeout(fire, 50);
                }
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fire);
                else fire();
            })();
        </script>
    <?php endif; ?>
<?php endif; ?>

<!-- ===== SIDEBAR ===== -->
<?php $basePath = '../'; require_once '../includes/components/sidebar.php'; ?>

<!-- ===== CONTEÚDO PRINCIPAL ===== -->
<main>
    <!-- Page Header -->
    <div class="page-header">
        <div class="page-header-content">
            <span class="material-symbols-outlined" style="font-size:22px;">inbox</span>
            <div>
                <h1>Chamados</h1>
                <p>Acompanhe e gerencie todas as solicitações</p>
            </div>
        </div>
        <div class="page-header-actions">
            <a href="../openticket.php" class="btn-header">
                <span class="material-symbols-outlined">add_circle</span>
                Abrir Chamado
            </a>
            <?php if ($isAdmin || $isDeveloper): ?>
            <a href="../chamados.php" class="btn-header" title="Abrir versão clássica">
                <span class="material-symbols-outlined">swap_horiz</span>
                Versão clássica
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="content-area" style="padding: 24px;">

        <!-- Pipeline de status -->
        <div class="v2-pipeline" id="v2Pipeline">
            <div class="v2-pipeline-item" data-status="" onclick="v2SetStatus('')">
                <div class="v2-pipeline-dot" style="background:#cbd5e1"></div>
                <div>
                    <div class="v2-pipeline-count" id="cnt-total">—</div>
                    <div class="v2-pipeline-label">Todos</div>
                </div>
            </div>
            <div class="v2-pipeline-item active" data-status="ABERTO" onclick="v2SetStatus('ABERTO')">
                <div class="v2-pipeline-dot"></div>
                <div>
                    <div class="v2-pipeline-count" id="cnt-aberto">—</div>
                    <div class="v2-pipeline-label">Aberto</div>
                </div>
            </div>
            <div class="v2-pipeline-item" data-status="EM ANDAMENTO" onclick="v2SetStatus('EM ANDAMENTO')">
                <div class="v2-pipeline-dot"></div>
                <div>
                    <div class="v2-pipeline-count" id="cnt-em-andamento">—</div>
                    <div class="v2-pipeline-label">Em Andamento</div>
                </div>
            </div>
            <div class="v2-pipeline-item" data-status="AGUARDANDO" onclick="v2SetStatus('AGUARDANDO')">
                <div class="v2-pipeline-dot"></div>
                <div>
                    <div class="v2-pipeline-count" id="cnt-aguardando">—</div>
                    <div class="v2-pipeline-label">Aguardando</div>
                </div>
            </div>
            <div class="v2-pipeline-item" data-status="AGENDADO" onclick="v2SetStatus('AGENDADO')">
                <div class="v2-pipeline-dot"></div>
                <div>
                    <div class="v2-pipeline-count" id="cnt-agendado">—</div>
                    <div class="v2-pipeline-label">Agendado</div>
                </div>
            </div>
            <div class="v2-pipeline-item" data-status="RESOLVIDO" onclick="v2SetStatus('RESOLVIDO')">
                <div class="v2-pipeline-dot"></div>
                <div>
                    <div class="v2-pipeline-count" id="cnt-resolvido">—</div>
                    <div class="v2-pipeline-label">Resolvido</div>
                </div>
            </div>
        </div>

        <!-- Toolbar de filtros -->
        <div class="v2-toolbar">
            <div class="v2-toolbar-search">
                <span class="material-symbols-outlined search-icon">search</span>
                <input type="text" id="v2Busca" placeholder="Buscar por assunto, descrição ou solicitante…" autocomplete="off" />
            </div>

            <select id="v2FiltroUrgencia" onchange="v2Reload()">
                <option value="">Todas urgências</option>
                <option value="alta">🔴 Alta</option>
                <option value="media">🟡 Média</option>
                <option value="baixa">🟢 Baixa</option>
            </select>

            <?php if (!empty($tiposFiltro)): ?>
            <select id="v2FiltroTipo" onchange="v2Reload()">
                <option value="">Todos os tipos</option>
                <?php foreach ($tiposFiltro as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>

            <?php if ($canViewAll && !empty($tecnicosFiltro)): ?>
            <select id="v2FiltroAtendente" onchange="v2Reload()">
                <option value="">Todos atendentes</option>
                <?php foreach ($tecnicosFiltro as $tec): ?>
                <option value="<?= (int)$tec['id'] ?>"><?= htmlspecialchars($tec['nome'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>

            <select id="v2OrderBy" onchange="v2Reload()">
                <option value="data_criacao">Data abertura</option>
                <option value="updated_at">Última atualização</option>
                <option value="urgencia">Urgência</option>
                <option value="status">Status</option>
            </select>

            <div class="v2-toolbar-perpage">
                <span>Por pág:</span>
                <select id="v2PerPage" onchange="v2Reload()">
                    <?php foreach ($perPageOpts as $opt): ?>
                    <option value="<?= $opt ?>" <?= $opt === CHAMADOS_V2_PER_PAGE_DEFAULT ? 'selected' : '' ?>>
                        <?= $opt ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Lista de chamados -->
        <div id="v2TicketList" class="v2-ticket-list">
            <!-- Skeleton inicial -->
            <?php for ($i = 0; $i < 6; $i++): ?>
            <div class="v2-skeleton v2-skeleton-row"></div>
            <?php endfor; ?>
        </div>

        <!-- Barra de ações em lote -->
        <div class="v2-bulk-bar hidden" id="v2BulkBar">
            <span class="v2-bulk-count" id="v2BulkCount">0 selecionados</span>
            <?php if ($canViewAll): ?>
            <button class="v2-bulk-btn fechar" onclick="v2BulkAction('fechar')">
                <span class="material-symbols-outlined" style="font-size:15px;">check_circle</span>
                Fechar
            </button>
            <button class="v2-bulk-btn atribuir" onclick="v2BulkAction('atribuir')">
                <span class="material-symbols-outlined" style="font-size:15px;">person_add</span>
                Atribuir
            </button>
            <?php endif; ?>
            <button class="v2-bulk-btn cancelar" onclick="v2ClearSelection()">
                <span class="material-symbols-outlined" style="font-size:15px;">close</span>
                Cancelar
            </button>
        </div>

        <!-- Paginação -->
        <div class="v2-pagination" id="v2Pagination" style="display:none;">
            <div class="v2-pagination-info" id="v2PaginationInfo"></div>
            <div class="v2-pagination-controls" id="v2PaginationControls"></div>
        </div>

    </div><!-- /content-area -->
</main>

<script src="../includes/js/toast.js"></script>
<script src="../includes/js/confirm-dialog.js"></script>
<script>
// ============================================================
// Chamados V2 — Script principal
// ============================================================
(function() {
'use strict';

var cfg      = window.CHAMADOS_V2;
var state    = {
    page:       1,
    status:     'ABERTO',
    busca:      '',
    urgencia:   '',
    tipo_id:    0,
    atendente_id: 0,
    order_by:   'data_criacao',
    order_dir:  'DESC',
    per_page:   cfg.perPageDef,
    loading:    false,
};

var selected = {};  // id → true

// ---- Utils ----
function esc(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function timeAgo(dateStr) {
    if (!dateStr) return '—';
    var d = new Date(dateStr.replace(' ', 'T'));
    var diff = Math.floor((Date.now() - d.getTime()) / 1000);
    if (diff < 60)    return 'agora';
    if (diff < 3600)  return Math.floor(diff/60) + 'min';
    if (diff < 86400) return Math.floor(diff/3600) + 'h';
    if (diff < 604800) return Math.floor(diff/86400) + 'd';
    return d.toLocaleDateString('pt-BR');
}

function statusClass(s) {
    var map = {
        'ABERTO': 'aberto',
        'EM ANDAMENTO': 'em-andamento',
        'AGUARDANDO': 'aguardando',
        'AGENDADO': 'agendado',
        'RESOLVIDO': 'resolvido',
        'FECHADO': 'resolvido',
        'CANCELADO': 'cancelado',
    };
    return map[String(s).toUpperCase()] || 'aberto';
}

function urgenciaClass(u) {
    var map = {'alta':'alta','high':'alta','media':'media','average':'media','baixa':'baixa','low':'baixa'};
    return map[String(u).toLowerCase()] || 'media';
}

function slaInfo(ticket) {
    var horas = parseInt(ticket.sla_horas || 0, 10);
    if (!horas || !ticket.data_criacao) return null;
    var criacao  = new Date(ticket.data_criacao.replace(' ', 'T'));
    var deadline = new Date(criacao.getTime() + horas * 3600000);
    var agora    = new Date();
    var total    = deadline - criacao;
    var decorrido= agora - criacao;
    var pct      = Math.min(100, Math.max(0, Math.round(decorrido / total * 100)));
    var cls      = pct >= 90 ? 'critico' : pct >= 70 ? 'atencao' : 'ok';
    return { pct: pct, cls: cls };
}

// ---- Render ticket row ----
function renderRow(t) {
    var urgCls  = urgenciaClass(t.urgencia || '');
    var stCls   = statusClass(t.status || '');
    var sla     = slaInfo(t);
    var rowCls  = '';
    if (sla) {
        if (sla.cls === 'critico') rowCls = 'sla-critico';
        else if (sla.cls === 'atencao') rowCls = 'sla-atencao';
    }
    if (t._restrito) rowCls += ' restrito';

    var foto = t.solicitante_foto
        ? '../' + esc(t.solicitante_foto)
        : '../includes/logos/profile-img.png';

    var tipoHtml = '';
    if (t.tipo_nome) {
        var cor = esc(t.tipo_cor || '#6c757d');
        tipoHtml = '<span class="v2-ticket-tipo" style="border-left:3px solid ' + cor + '">'
            + esc(t.tipo_nome) + '</span>';
    }

    var slaHtml = '';
    if (sla) {
        slaHtml = '<div class="v2-sla-bar"><div class="v2-sla-bar-fill ' + sla.cls + '" style="width:' + sla.pct + '%"></div></div>';
    }

    var atuHtml = t.total_atualizacoes > 0
        ? '<span style="font-size:11px;color:#94a3b8;margin-left:4px;">💬 ' + t.total_atualizacoes + '</span>'
        : '';

    var href = t._restrito ? '#' : '../chamados.php?ticket=' + t.id;
    var targetAttr = t._restrito ? '' : 'onclick="v2OpenTicket(event,' + t.id + ',' + (t._restrito ? 'true' : 'false') + ')"';

    return '<div class="v2-ticket-row ' + rowCls + '" data-id="' + t.id + '" data-urgencia="' + urgCls + '" ' + targetAttr + '>'
        + '<div class="v2-ticket-check" onclick="event.stopPropagation()">'
        +   '<input type="checkbox" onchange="v2ToggleSelect(' + t.id + ',this.checked)" ' + (selected[t.id] ? 'checked' : '') + '>'
        + '</div>'
        + '<div class="v2-ticket-main">'
        +   '<div class="v2-ticket-assunto">' + esc(t.assunto || '—') + atuHtml + '</div>'
        +   '<div class="v2-ticket-meta">'
        +     '<span class="v2-ticket-id">#' + t.id + '</span>'
        +     tipoHtml
        +     '<span class="v2-ticket-solicitante">'
        +       '<img src="' + foto + '" onerror="this.src=\'../includes/logos/profile-img.png\'">'
        +       esc(t.solicitante_nome || t.solicitante_email || '—')
        +     '</span>'
        +   '</div>'
        + '</div>'
        + '<span class="v2-status-badge ' + stCls + '">' + esc(t.status || '—') + '</span>'
        + '<span class="v2-urgencia-badge ' + urgCls + '">' + esc((t.urgencia || '').toUpperCase()) + '</span>'
        + '<div class="v2-ticket-time">'
        +   '<div class="time-value">' + timeAgo(t.data_criacao) + '</div>'
        +   slaHtml
        + '</div>'
        + '</div>';
}

// ---- Render skeleton ----
function renderSkeleton() {
    var html = '';
    for (var i = 0; i < 5; i++) {
        html += '<div class="v2-skeleton v2-skeleton-row"></div>';
    }
    return html;
}

// ---- Carregar dados ----
function v2Load() {
    if (state.loading) return;
    state.loading = true;

    var list = document.getElementById('v2TicketList');
    if (list) list.innerHTML = renderSkeleton();

    var params = new URLSearchParams({
        page:         state.page,
        per_page:     state.per_page,
        status:       state.status,
        urgencia:     state.urgencia,
        tipo_id:      state.tipo_id,
        atendente_id: state.atendente_id,
        busca:        state.busca,
        order_by:     state.order_by,
        order_dir:    state.order_dir,
        csrf_token:   window.CSRF_TOKEN,
    });

    fetch(cfg.apiUrl + '?' + params.toString(), {
        headers: { 'X-CSRF-TOKEN': window.CSRF_TOKEN }
    })
    .then(function(r) { return r.json(); })
    .then(function(json) {
        state.loading = false;
        if (!json.success) {
            if (list) list.innerHTML = '<div class="v2-empty-state"><span class="material-symbols-outlined">error</span><h3>Erro ao carregar</h3><p>' + esc(json.message || '') + '</p></div>';
            return;
        }
        renderList(json);
    })
    .catch(function(err) {
        state.loading = false;
        if (list) list.innerHTML = '<div class="v2-empty-state"><span class="material-symbols-outlined">wifi_off</span><h3>Falha de conexão</h3><p>Verifique sua rede e tente novamente.</p></div>';
    });
}

// ---- Render lista ----
function renderList(json) {
    var list = document.getElementById('v2TicketList');
    var pag  = document.getElementById('v2Pagination');
    var pagInfo = document.getElementById('v2PaginationInfo');
    var pagCtrl = document.getElementById('v2PaginationControls');

    // Pipeline contagens
    var sc = json.status_counts || {};
    function setCount(id, val) {
        var el = document.getElementById(id);
        if (el) el.textContent = val !== undefined ? val : '0';
    }
    setCount('cnt-total',        sc.total        || 0);
    setCount('cnt-aberto',       sc.aberto        || 0);
    setCount('cnt-em-andamento', sc.em_andamento  || 0);
    setCount('cnt-aguardando',   sc.aguardando    || 0);
    setCount('cnt-agendado',     sc.agendado      || 0);
    setCount('cnt-resolvido',    sc.resolvido     || 0);

    // Lista
    if (!json.data || json.data.length === 0) {
        if (list) list.innerHTML = '<div class="v2-empty-state">'
            + '<span class="material-symbols-outlined">inbox</span>'
            + '<h3>Nenhum chamado encontrado</h3>'
            + '<p>Tente ajustar os filtros ou <a href="../openticket.php">abra um novo chamado</a>.</p>'
            + '</div>';
    } else {
        var html = '';
        for (var i = 0; i < json.data.length; i++) {
            html += renderRow(json.data[i]);
        }
        if (list) list.innerHTML = html;
    }

    // Paginação
    var p = json.pagination;
    if (p && p.total_pages > 1) {
        if (pag) pag.style.display = 'flex';
        var ini = (p.page - 1) * p.per_page + 1;
        var fim = Math.min(p.page * p.per_page, p.total);
        if (pagInfo) pagInfo.textContent = 'Mostrando ' + ini + '–' + fim + ' de ' + p.total + ' chamados';

        var btns = '';
        btns += '<button class="v2-page-btn" onclick="v2GoPage(' + (p.page - 1) + ')" ' + (p.page <= 1 ? 'disabled' : '') + '>&#8592;</button>';

        var start = Math.max(1, p.page - 2);
        var end   = Math.min(p.total_pages, p.page + 2);

        if (start > 1) btns += '<button class="v2-page-btn" onclick="v2GoPage(1)">1</button>';
        if (start > 2) btns += '<span style="padding:0 4px;color:#94a3b8">…</span>';

        for (var pg = start; pg <= end; pg++) {
            btns += '<button class="v2-page-btn' + (pg === p.page ? ' active' : '') + '" onclick="v2GoPage(' + pg + ')">' + pg + '</button>';
        }

        if (end < p.total_pages - 1) btns += '<span style="padding:0 4px;color:#94a3b8">…</span>';
        if (end < p.total_pages) btns += '<button class="v2-page-btn" onclick="v2GoPage(' + p.total_pages + ')">' + p.total_pages + '</button>';

        btns += '<button class="v2-page-btn" onclick="v2GoPage(' + (p.page + 1) + ')" ' + (p.page >= p.total_pages ? 'disabled' : '') + '>&#8594;</button>';

        if (pagCtrl) pagCtrl.innerHTML = btns;
    } else {
        if (pag) pag.style.display = 'none';
        if (pagInfo && p) {
            pagInfo.textContent = p.total + ' chamado(s)';
            pag.style.display = 'flex';
        }
    }
}

// ---- Ações públicas ----
window.v2SetStatus = function(s) {
    state.status = s;
    state.page   = 1;
    // Atualiza pipeline visual
    document.querySelectorAll('.v2-pipeline-item').forEach(function(el) {
        el.classList.toggle('active', el.dataset.status === s);
    });
    v2Load();
};

window.v2Reload = function() {
    state.page       = 1;
    state.urgencia   = document.getElementById('v2FiltroUrgencia') ? document.getElementById('v2FiltroUrgencia').value : '';
    state.tipo_id    = document.getElementById('v2FiltroTipo')     ? parseInt(document.getElementById('v2FiltroTipo').value, 10) || 0 : 0;
    state.atendente_id = document.getElementById('v2FiltroAtendente') ? parseInt(document.getElementById('v2FiltroAtendente').value, 10) || 0 : 0;
    state.order_by   = document.getElementById('v2OrderBy')        ? document.getElementById('v2OrderBy').value : 'data_criacao';
    state.per_page   = document.getElementById('v2PerPage')        ? parseInt(document.getElementById('v2PerPage').value, 10) : cfg.perPageDef;
    v2Load();
};

window.v2GoPage = function(p) {
    state.page = p;
    v2Load();
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

window.v2OpenTicket = function(e, id, restrito) {
    if (restrito) return;
    // Não abrir se o clique foi no checkbox
    if (e.target && e.target.type === 'checkbox') return;
    window.location.href = 'detalhe.php?id=' + id;
};

// ---- Seleção em lote ----
window.v2ToggleSelect = function(id, checked) {
    if (checked) selected[id] = true;
    else delete selected[id];
    updateBulkBar();
};

window.v2ClearSelection = function() {
    selected = {};
    document.querySelectorAll('.v2-ticket-check input').forEach(function(cb) { cb.checked = false; });
    updateBulkBar();
};

function updateBulkBar() {
    var count = Object.keys(selected).length;
    var bar   = document.getElementById('v2BulkBar');
    var cnt   = document.getElementById('v2BulkCount');
    if (!bar) return;
    if (count > 0) {
        bar.classList.remove('hidden');
        if (cnt) cnt.textContent = count + ' selecionado' + (count > 1 ? 's' : '');
    } else {
        bar.classList.add('hidden');
    }
}

window.v2BulkAction = function(acao) {
    var ids = Object.keys(selected).map(Number);
    if (!ids.length) return;
    if (acao === 'fechar') {
        confirmDialog({
            type: 'warning',
            title: 'Fechar chamados em lote',
            message: 'Confirma o fechamento de <strong>' + ids.length + ' chamado(s)</strong>?'
        }).then(function(ok){
            if(!ok) return;
            // POST em lote (implementação futura — Sprint 5)
            showToast('Ação em lote disponível na próxima versão.', 'info');
        });
        return;
    } else if (acao === 'atribuir') {
        showToast('Atribuição em lote disponível na próxima versão.', 'info');
    }
};

// ---- Busca com debounce ----
var buscaTimer = null;
var buscaEl = document.getElementById('v2Busca');
if (buscaEl) {
    buscaEl.addEventListener('input', function() {
        clearTimeout(buscaTimer);
        buscaTimer = setTimeout(function() {
            state.busca = buscaEl.value.trim();
            state.page  = 1;
            v2Load();
        }, 380);
    });
}

// ---- Sidebar toggle (mesmo padrão de chamados.php) ----
var sidebarToggle = document.getElementById('sidebar-toggle');
var sidebar = document.querySelector('.sidebar');
if (sidebarToggle && sidebar) {
    var fixaSidebar = localStorage.getItem('sidebar-fixa') === 'true';
    if (fixaSidebar) {
        sidebar.classList.add('fixa');
        document.getElementById('sidebar-toggle-icon').textContent = 'chevron_left';
    }
    sidebarToggle.addEventListener('click', function() {
        sidebar.classList.toggle('fixa');
        var fixa = sidebar.classList.contains('fixa');
        localStorage.setItem('sidebar-fixa', fixa);
        document.getElementById('sidebar-toggle-icon').textContent = fixa ? 'chevron_left' : 'chevron_right';
    });
}

// ---- Submenu ----
document.querySelectorAll('.submenu-toggle').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        var li = btn.closest('.has-submenu');
        if (li) li.classList.toggle('open');
    });
});

// ---- Carga inicial ----
v2Load();

})();
</script>
<script src="../includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
<script src="../includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>
