<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$db   = new Database();
$conn = $db->getConnection();

$userId    = (int)($_SESSION['user_id'] ?? 0);
$userNome  = 'Usuário';
$userNivel = 'usuario';
$userFoto  = 'includes/logos/profile-img.png';
$userCargo = '';

if ($conn && $userId > 0) {
    try {
        $st = $conn->prepare("SELECT nome, nivel, cargo, foto FROM usuarios WHERE id = ? LIMIT 1");
        $st->execute(array($userId));
        $ud = $st->fetch(PDO::FETCH_ASSOC);
        if ($ud) {
            $userNome  = $ud['nome']  ?? $userNome;
            $userNivel = $ud['nivel'] ?? $userNivel;
            $userCargo = $ud['cargo'] ?? $userCargo;
            $userFoto  = !empty($ud['foto']) ? $ud['foto'] : $userFoto;
        }
    } catch (Throwable $e) {}
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Notificações — GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="includes/css/custom-colors.css?v=<?= ver('includes/css/custom-colors.css') ?>">

    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        (function(){
            var t='light'; try{t=localStorage.getItem('glpi-theme')||'light';}catch(e){}
            document.documentElement.setAttribute('data-theme',t);
        })();
    </script>

    <style>
        .notif-page { width: 100%; padding: 24px 16px 60px; }

        /* ---- Toolbar ---- */
        .notif-toolbar {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .notif-filter-btns { display: flex; gap: 6px; }
        .notif-filter-btn {
            padding: 6px 14px;
            border: 1.5px solid var(--custom-primary, #10b981);
            border-radius: 20px;
            background: transparent;
            color: var(--custom-primary, #10b981);
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: .2s;
            font-family: inherit;
        }
        .notif-filter-btn.active,
        .notif-filter-btn:hover {
            background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669)) !important;
            color: #fff !important;
            border-color: transparent;
        }
        .notif-mark-all {
            margin-left: auto;
            padding: 7px 16px;
            background: transparent;
            border: 1.5px solid var(--border,#d1d5db);
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-secondary,#6b7280);
            display: flex;
            align-items: center;
            gap: 6px;
            transition: .2s;
            font-family: inherit;
        }
        .notif-mark-all:hover {
            background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669)) !important;
            color: #fff !important;
            border-color: transparent;
        }
        .notif-mark-all .material-icons { font-size: 16px; }

        /* ---- Cards ---- */
        .notif-list { display: flex; flex-direction: column; gap: 10px; }

        .notif-card {
            background: var(--surface, #fff);
            border: 1px solid var(--border, #e5e7eb);
            border-radius: 12px;
            padding: 16px 18px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            cursor: pointer;
            transition: .2s;
            position: relative;
        }
        .notif-card:hover { box-shadow: 0 4px 14px rgba(0,0,0,.08); border-color: var(--custom-primary, #10b981); }
        .notif-card.unread { border-left: 4px solid var(--custom-primary, #10b981); background: color-mix(in srgb, var(--custom-primary,#10b981) 5%, white); }
        [data-theme="dark"] .notif-card.unread { background: color-mix(in srgb, var(--custom-primary,#10b981) 10%, #1e293b); }

        .notif-icon-wrap {
            width: 42px; height: 42px;
            border-radius: 50%;
            background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669));
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            font-size: 20px; color: #fff;
        }
        .notif-icon-wrap.type-warning { background: linear-gradient(135deg,#f59e0b,#d97706); }
        .notif-icon-wrap.type-success { background: linear-gradient(135deg,#10b981,#059669); }
        .notif-icon-wrap.type-danger  { background: linear-gradient(135deg,#ef4444,#dc2626); }

        .notif-body { flex: 1; min-width: 0; }
        .notif-title { font-weight: 600; font-size: 14px; color: var(--text-primary,#111827); margin-bottom: 3px; }
        .notif-msg   { font-size: 13px; color: var(--text-secondary,#6b7280); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .notif-meta  { font-size: 11px; color: var(--text-secondary,#9ca3af); margin-top: 5px; }

        .notif-unread-dot {
            width: 10px; height: 10px;
            border-radius: 50%;
            background: var(--custom-primary, #10b981);
            flex-shrink: 0;
            margin-top: 5px;
        }
        .notif-card:not(.unread) .notif-unread-dot { background: transparent; }

        /* ---- Empty ---- */
        .notif-empty {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-secondary,#9ca3af);
        }
        .notif-empty .material-icons { font-size: 56px; margin-bottom: 12px; display: block; color: #d1d5db; }
        .notif-empty-title { font-size: 16px; font-weight: 600; color: var(--text-secondary,#6b7280); }

        /* ---- Carregar mais ---- */
        .notif-load-more {
            display: block;
            width: 100%;
            margin-top: 16px;
            padding: 12px;
            background: var(--custom-gradient, linear-gradient(135deg,#10b981,#059669)) !important;
            color: #fff !important;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            transition: opacity .2s;
            font-family: inherit;
        }
        .notif-load-more:hover { opacity: .88; }
        .notif-load-more:disabled { opacity: .5; cursor: not-allowed; }

        /* ---- Skeleton ---- */
        .notif-skeleton {
            background: var(--border,#f3f4f6);
            border-radius: 12px;
            height: 76px;
            animation: notif-pulse 1.4s infinite;
        }
        @keyframes notif-pulse { 0%,100%{opacity:1} 50%{opacity:.5} }

        /* ---- Badge contador no header ---- */
        .notif-page-badge {
            display: inline-flex;
            align-items: center;
            background: rgba(255,255,255,0.25);
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 2px 9px;
            border-radius: 12px;
            margin-left: 8px;
            border: 1px solid rgba(255,255,255,0.4);
        }
    </style>

    <script src="includes/js/sidebar.js" defer></script>
</head>
<body>
<?php require_once 'includes/components/sidebar.php'; ?>

<main>
    <div class="page-header">
        <div class="page-header-content">
            <h1>
                Notificações
                <span class="notif-page-badge" id="header-unread-badge" style="display:none"></span>
            </h1>
            <p>Acompanhe seus alertas e atualizações de chamados</p>
        </div>
        <div class="page-header-actions">
            <a href="home.php" class="btn-back">
                <span class="material-icons">arrow_back</span>
                Voltar
            </a>
        </div>
    </div>

    <div class="notif-page">
        <!-- Toolbar -->
        <div class="notif-toolbar">
            <div class="notif-filter-btns">
                <button class="notif-filter-btn active" data-filter="all">Todas</button>
                <button class="notif-filter-btn" data-filter="unread">Não lidas</button>
            </div>
            <button class="notif-mark-all" id="markAllBtn">
                <span class="material-icons" style="font-size:16px">done_all</span>
                Marcar todas como lidas
            </button>
        </div>

        <!-- Lista -->
        <div class="notif-list" id="notifList">
            <div class="notif-skeleton"></div>
            <div class="notif-skeleton"></div>
            <div class="notif-skeleton"></div>
        </div>

        <button class="notif-load-more" id="loadMoreBtn" style="display:none">
            Carregar mais
        </button>
    </div>
</main>

<script>
(function(){
    var csrf    = window.CSRF_TOKEN || '';
    var apiList = 'includes/api/notificacoes/listar.php';
    var apiRead = 'includes/api/notificacoes/marcar_lida.php';

    var currentFilter = 'all';
    var currentPage   = 1;
    var hasMore       = false;

    var listEl   = document.getElementById('notifList');
    var moreBtn  = document.getElementById('loadMoreBtn');
    var badge    = document.getElementById('header-unread-badge');
    var markAll  = document.getElementById('markAllBtn');

    function typeIcon(type, status) {
        if (status === 'sla_risco')   return { icon: 'warning',        cls: 'type-warning' };
        if (status === 'sla_vencido') return { icon: 'error',          cls: 'type-danger'  };
        if (status === 'resolvido')   return { icon: 'check_circle',   cls: 'type-success' };
        if (status === 'nova')        return { icon: 'notification_important', cls: '' };
        return { icon: 'notifications', cls: '' };
    }

    function timeSince(dateStr) {
        var d = new Date(dateStr.replace(' ', 'T'));
        var diff = Math.floor((Date.now() - d.getTime()) / 1000);
        if (diff < 60)   return 'agora';
        if (diff < 3600) return Math.floor(diff/60) + ' min atrás';
        if (diff < 86400) return Math.floor(diff/3600) + 'h atrás';
        return Math.floor(diff/86400) + 'd atrás';
    }

    function escHtml(s) {
        return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    function renderCard(n) {
        var ti = typeIcon(n.type, n.status);
        var unreadCls = n.is_read == 0 ? ' unread' : '';
        var link = n.ticket_id ? 'chamados_v2/detalhe.php?id=' + n.ticket_id : '#';
        return '<div class="notif-card' + unreadCls + '" data-id="' + n.id + '" data-link="' + escHtml(link) + '">' +
            '<div class="notif-icon-wrap ' + ti.cls + '">' +
                '<span class="material-icons">' + ti.icon + '</span>' +
            '</div>' +
            '<div class="notif-body">' +
                '<div class="notif-title">' + escHtml(n.title) + '</div>' +
                '<div class="notif-msg">' + escHtml(n.message) + '</div>' +
                '<div class="notif-meta">' + timeSince(n.created_at) +
                    (n.ticket_id ? ' · Chamado #' + n.ticket_id : '') +
                '</div>' +
            '</div>' +
            '<div class="notif-unread-dot"></div>' +
        '</div>';
    }

    function load(reset) {
        if (reset) {
            currentPage = 1;
            listEl.innerHTML = '<div class="notif-skeleton"></div><div class="notif-skeleton"></div><div class="notif-skeleton"></div>';
            moreBtn.style.display = 'none';
        }
        var url = apiList + '?page=' + currentPage + '&per_page=20' +
            (currentFilter === 'unread' ? '&unread_only=1' : '');
        fetch(url)
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (reset) listEl.innerHTML = '';
                if (!data.success) { listEl.innerHTML = '<p>Erro ao carregar.</p>'; return; }

                // Badge
                if (data.unread_count > 0) {
                    badge.textContent = data.unread_count;
                    badge.style.display = '';
                } else {
                    badge.style.display = 'none';
                }

                if (!data.notifications || data.notifications.length === 0) {
                    if (reset) {
                        listEl.innerHTML = '<div class="notif-empty">' +
                            '<span class="material-icons">notifications_off</span>' +
                            '<div class="notif-empty-title">Nenhuma notificação</div>' +
                            '<p>Você está em dia!</p>' +
                        '</div>';
                    }
                    moreBtn.style.display = 'none';
                    return;
                }

                var html = '';
                for (var i = 0; i < data.notifications.length; i++) {
                    html += renderCard(data.notifications[i]);
                }
                listEl.insertAdjacentHTML('beforeend', html);

                hasMore = data.has_more;
                moreBtn.style.display = hasMore ? 'block' : 'none';
            })
            .catch(function(){ listEl.innerHTML = '<p>Erro de conexão.</p>'; });
    }

    // Filtros
    document.querySelectorAll('.notif-filter-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            document.querySelectorAll('.notif-filter-btn').forEach(function(b){ b.classList.remove('active'); });
            btn.classList.add('active');
            currentFilter = btn.dataset.filter;
            load(true);
        });
    });

    // Carregar mais
    moreBtn.addEventListener('click', function(){
        currentPage++;
        moreBtn.disabled = true;
        load(false);
        moreBtn.disabled = false;
    });

    // Marcar todas como lidas
    markAll.addEventListener('click', function(){
        fetch(apiRead, {
            method: 'POST',
            headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body: 'csrf_token=' + encodeURIComponent(csrf) + '&id=all'
        })
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (d.success) {
                document.querySelectorAll('.notif-card.unread').forEach(function(c){
                    c.classList.remove('unread');
                    var dot = c.querySelector('.notif-unread-dot');
                    if (dot) dot.style.background = 'transparent';
                });
                badge.style.display = 'none';
                if (typeof showToast === 'function') showToast('Todas as notificações foram marcadas como lidas.', 'success');
            }
        });
    });

    // Click em card
    listEl.addEventListener('click', function(e){
        var card = e.target.closest('.notif-card');
        if (!card) return;
        var nid  = card.dataset.id;
        var link = card.dataset.link;

        if (card.classList.contains('unread')) {
            fetch(apiRead, {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: 'csrf_token=' + encodeURIComponent(csrf) + '&id=' + encodeURIComponent(nid)
            }).then(function(r){ return r.json(); }).then(function(d){
                if (d.success && badge) {
                    if (d.unread_count > 0) badge.textContent = d.unread_count;
                    else badge.style.display = 'none';
                }
            });
            card.classList.remove('unread');
        }

        if (link && link !== '#') {
            window.location.href = link;
        }
    });

    load(true);
})();
</script>

</body>
</html>
