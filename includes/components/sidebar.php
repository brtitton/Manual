<?php
// Sidebar Component — incluso em todas as páginas
// Variáveis esperadas (definidas antes do include):
//   $basePath  — '' para páginas na raiz, '../' para subpastas (chamados_v2/)
//   $userNome, $userCargo, $userFoto, $userNivel

if (!class_exists('Permissions')) {
    require_once __DIR__ . '/../classes/Permissions.php';
}
if (!function_exists('chamados_v2_ativo')) {
    require_once __DIR__ . '/../config/chamados_v2_config.php';
}

if (!isset($basePath))  $basePath  = '';
if (!isset($userNome))  $userNome  = isset($_SESSION['user_name'])  ? $_SESSION['user_name']  : 'Usuário';
if (!isset($userCargo)) $userCargo = isset($_SESSION['user_cargo']) ? $_SESSION['user_cargo'] : '';
if (!isset($userFoto))  $userFoto  = $basePath . 'includes/logos/profile-img.png';

// Helper global de visibilidade de interface
require_once __DIR__ . '/../helpers/visibility.php';
if (function_exists('app_user_foto_url')) {
    $userFoto = app_user_foto_url($userFoto, $basePath . 'includes/logos/profile-img.png');
}
if (!isset($userNivel)) $userNivel = Permissions::currentLevel() ?: (isset($_SESSION['user_nivel']) ? $_SESSION['user_nivel'] : 'usuario');

// Injetar variáveis CSS de tema do usuário (PHP session → sem JS async, sem flash de cor)
require_once __DIR__ . '/user_theme.php';
?><script>
// Caminho base do projeto — usado por custom-colors.js e outras APIs
// '' para páginas na raiz, '../' para chamados_v2/ etc.
if (typeof window.GLPI_BASE === 'undefined') {
    window.GLPI_BASE = <?= json_encode($basePath) ?>;
}
</script><?php

$_phpSelf   = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '';
$_pageFile  = basename($_phpSelf);
$_inV2      = strpos($_phpSelf, 'chamados_v2/') !== false;

// Verifica se está em alguma página do grupo Chamado (para abrir submenu)
$_chamadoOpen = in_array($_pageFile, ['chamados.php','openticket.php']) || $_inV2;

// Ativo por página
function _sb_active($condition) { return $condition ? ' class="active"' : ''; }
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-logo-wrap">
            <img src="<?= $basePath ?>includes/logos/logo.png" alt="Logo" />
        </div>
        <h2>CHAMADOS</h2>
    </div>

    <ul class="sidebar-links">
        <?php if (app_vis_is_on('sidebar_inicio')): ?>
        <li<?= _sb_active($_pageFile === 'home.php') ?>>
            <a href="<?= $basePath ?>home.php">
                <span class="material-icons">home</span>
                Início
            </a>
        </li>
        <?php endif; ?>
        <?php if (app_vis_is_on('sidebar_analytics')): ?>
        <li<?= _sb_active($_pageFile === 'analytic.php') ?>>
            <a href="<?= $basePath ?>analytic.php">
                <span class="material-icons">insights</span>
                Analytics
            </a>
        </li>
        <?php endif; ?>

        <h4>
            <span>Geral</span>
            <div class="menu-separator"></div>
        </h4>

        <?php if (app_vis_is_on('sidebar_chamado')): ?>
        <li class="has-submenu<?= $_chamadoOpen ? ' open' : '' ?>">
            <a href="#" class="submenu-toggle">
                <span class="material-icons">inbox</span>
                Chamado
                <span class="submenu-caret">&#9662;</span>
            </a>
            <ul class="submenu">
                <?php if (app_vis_is_on('sidebar_chamado_abrir')): ?>
                <li<?= _sb_active($_pageFile === 'openticket.php' || $_pageFile === 'abrir.php') ?>>
                    <a href="<?= $basePath ?>openticket.php">
                        <span class="material-icons">add_circle</span>
                        Abrir Chamado
                    </a>
                </li>
                <?php endif; ?>
                <?php if (app_vis_is_on('sidebar_chamado_lista')): ?>
                <li<?= _sb_active($_pageFile === 'chamados.php' || $_pageFile === 'index.php' && $_inV2) ?>>
                    <a href="<?= $basePath ?>chamados.php">
                        <span class="material-icons">list_alt</span>
                        Chamados
                    </a>
                </li>
                <?php endif; ?>
                <?php if (app_vis_is_on('sidebar_chamado_dashboard') && chamados_v2_ativo($userNivel) && Permissions::canManageTicketsFor($userNivel, $userCargo ?? '')): ?>
                <li<?= _sb_active($_pageFile === 'dashboard.php' && $_inV2) ?>>
                    <a href="<?= $basePath ?>chamados_v2/dashboard.php">
                        <span class="material-icons">dashboard</span>
                        Dashboard
                    </a>
                </li>
                <?php endif; ?>
                <?php if (app_vis_is_on('sidebar_chamado_tecnico') && chamados_v2_ativo($userNivel) && Permissions::canManageTicketsFor($userNivel, $userCargo ?? '')): ?>
                <li<?= _sb_active($_pageFile === 'tecnico.php' && $_inV2) ?>>
                    <a href="<?= $basePath ?>chamados_v2/tecnico.php">
                        <span class="material-icons">support_agent</span>
                        Painel do Técnico
                    </a>
                </li>
                <?php endif; ?>
                <?php if (app_vis_is_on('sidebar_chamado_relatorios') && chamados_v2_ativo($userNivel) && Permissions::canManageTicketsFor($userNivel, $userCargo ?? '')): ?>
                <li<?= _sb_active($_pageFile === 'relatorios.php') ?>>
                    <a href="<?= $basePath ?>relatorios.php">
                        <span class="material-icons">bar_chart</span>
                        Relatórios
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <?php if (app_vis_is_on('sidebar_kb')): ?>
        <li<?= _sb_active($_pageFile === 'kb_v2.php' || $_pageFile === 'kb.php' || $_pageFile === 'kb_article.php') ?>>
            <a href="<?= $basePath ?>kb_v2.php">
                <span class="material-icons">school</span>
                Gestão do Conhecimento
            </a>
        </li>
        <?php endif; ?>

        <?php if (app_vis_is_on('sidebar_informacoes')): ?>
        <li>
            <a href="#">
                <span class="material-icons">info</span>
                Informações
            </a>
        </li>
        <?php endif; ?>

<?php /* "Configurações" migrado para Admin → Configurações do Sistema (accordions) */ ?>

        <?php if (app_vis_is_on('sidebar_usuarios')): ?>
        <li<?= _sb_active($_pageFile === 'users.php') ?>>
            <a href="<?= $basePath ?>users.php">
                <span class="material-icons">groups</span>
                Usuários
            </a>
        </li>
        <?php endif; ?>

        <?php if (app_vis_is_on('sidebar_notificacoes')): ?>
        <li class="nav-notify-item"<?= _sb_active($_pageFile === 'notificacoes.php') ?>>
            <a href="<?= $basePath ?>notificacoes.php">
                <span class="nav-icon-wrap">
                    <span class="material-icons">notifications</span>
                    <span class="nav-notify-badge" id="navNotifyBadge" style="display:none;">0</span>
                </span>
                Notificações
            </a>
        </li>
        <?php endif; ?>

        <?php if (isset($userNivel) && Permissions::isAdminLevel($userNivel) && app_vis_is_on('sidebar_admin')): ?>
        <li<?= _sb_active($_pageFile === 'admin.php') ?>>
            <a href="<?= $basePath ?>admin.php">
                <span class="material-icons">admin_panel_settings</span>
                Administração
            </a>
        </li>
        <?php endif; ?>

        <h4>
            <span>Conta</span>
            <div class="menu-separator"></div>
        </h4>

        <li<?= _sb_active($_pageFile === 'profile.php') ?>>
            <a href="<?= $basePath ?>profile.php">
                <span class="material-icons">account_circle</span>
                Perfil
            </a>
        </li>

        <li>
            <a href="<?= $basePath ?>logout.php">
                <span class="material-icons">logout</span>
                Sair
            </a>
        </li>
    </ul>

    <div class="user-account">
        <div class="user-profile">
            <img src="<?= htmlspecialchars($userFoto, ENT_QUOTES, 'UTF-8') ?>" alt="Foto" />
            <div class="user-detail">
                <h3><?= htmlspecialchars($userNome, ENT_QUOTES, 'UTF-8') ?></h3>
                <span><?= htmlspecialchars($userCargo, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
    </div>
</aside>

<button id="sidebar-toggle" title="Fixar menu">
    <span id="sidebar-toggle-icon" class="material-symbols-outlined">chevron_right</span>
</button>

<?php if (!defined('SIDEBAR_SCRIPTS_LOADED')): define('SIDEBAR_SCRIPTS_LOADED', true); ?>
<script src="<?= $basePath ?>includes/js/toast.js" defer></script>
<script src="<?= $basePath ?>includes/js/confirm-dialog.js" defer></script>
<script src="<?= $basePath ?>includes/js/notify-badge.js" defer></script>
<?php endif; ?>

<script>
(function () {
    if (window.__sidebarInit) return;
    window.__sidebarInit = true;

    // ---- Submenu: capture phase garante prioridade sobre qualquer outro listener ----
    document.addEventListener('click', function (e) {
        var t = e.target;
        // Sobe até encontrar .submenu-toggle
        while (t && t !== document) {
            if (t.classList && t.classList.contains('submenu-toggle')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                var li = t.parentElement;
                while (li && !li.classList.contains('has-submenu')) li = li.parentElement;
                if (li) li.classList.toggle('open');
                return;
            }
            t = t.parentElement;
        }
    }, true); // true = capture phase — dispara ANTES de qualquer listener bubble

    // ---- Sidebar fixar / hover ----
    function initSidebarToggle() {
        var sBtn    = document.getElementById('sidebar-toggle');
        var sIcon   = document.getElementById('sidebar-toggle-icon');
        var sidebar = document.querySelector('.sidebar');
        if (!sBtn || !sidebar || !sIcon) return;

        function updateBtn() {
            sBtn.classList.toggle('expanded', sidebar.classList.contains('fixa'));
        }

        if (localStorage.getItem('sidebar-fixa') === 'true') {
            sidebar.classList.add('fixa');
            sIcon.textContent = 'close';
        }
        updateBtn();

        // Remove listeners antigos clonando o botão
        var newBtn = sBtn.cloneNode(true);
        sBtn.parentNode.replaceChild(newBtn, sBtn);
        sBtn = newBtn;
        sIcon = sBtn.querySelector('#sidebar-toggle-icon') || document.getElementById('sidebar-toggle-icon');

        sBtn.addEventListener('click', function () {
            sidebar.classList.toggle('fixa');
            var fixa = sidebar.classList.contains('fixa');
            sIcon.textContent = fixa ? 'close' : 'chevron_right';
            localStorage.setItem('sidebar-fixa', fixa);
            updateBtn();
        });

        sidebar.addEventListener('mouseenter', updateBtn);
        sidebar.addEventListener('mouseleave', updateBtn);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSidebarToggle);
    } else {
        initSidebarToggle();
    }
})();
</script>
