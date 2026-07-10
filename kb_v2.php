<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

$isAdmin = Permissions::isAdmin();
$userId = Permissions::currentUserId();
$userNome  = 'Usuário';
$userCargo = 'Cargo';
$userFoto  = 'includes/logos/profile-img.png';

$db = new Database();
$conn = $db->getConnection();

if ($conn && $userId > 0) {
    try {
        $stmt = $conn->prepare("SELECT nome, cargo, foto FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $userNome  = $result['nome'] ?? $userNome;
            $userCargo = $result['cargo'] ?? $userCargo;
            $userFoto  = !empty($result['foto']) ? $result['foto'] : $userFoto;
        }
    } catch (Exception $e) {
        // mantém padrão
    }
}

if (empty($userFoto) || !is_string($userFoto) || (!filter_var($userFoto, FILTER_VALIDATE_URL) && !file_exists(__DIR__ . '/' . ltrim($userFoto, '/')))) {
    $userFoto = 'includes/logos/profile-img.png';
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Gestão do Conhecimento - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css?v=<?= ver('includes/css/material-icons-local.css') ?>">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script>
        window.CSRF_TOKEN = <?= json_encode(security_csrf_token()) ?>;
        (function() {
            if (document.documentElement.hasAttribute('data-theme')) return;
            var temaSalvo = 'light';
            var acessibilidadeSalva = '';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            try { acessibilidadeSalva = localStorage.getItem('glpi-a11y-mode') || ''; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
            document.documentElement.setAttribute('data-a11y', acessibilidadeSalva);
        })();
    </script>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body>
    <?php require_once 'includes/components/sidebar.php'; ?>

    <button type="button" class="theme-toggle theme-toggle-home" data-theme-toggle aria-label="Alternar tema">
        <span class="material-icons" data-theme-icon>dark_mode</span>
        <span data-theme-label">Escuro</span>
    </button>

    <main>
        <!-- HEADER PADRONIZADO -->
        <div class="page-header kb-standard-header">
            <div class="page-header-content">
                <h1>
                    <span class="material-icons">school</span>
                    Gestão do Conhecimento
                </h1>
                <p class="page-header-subtitle">Consulte procedimentos, soluções e documentos organizados por aplicação</p>
            </div>
            <div class="page-header-actions">
                <a href="home.php" class="btn-back">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
                <a href="home.php" class="btn-back">
                    <span class="material-icons">home</span>
                    Início
                </a>
                <?php if (Permissions::canManageKnowledgeBase()): ?>
                    <a href="kb.php?admin=1" class="btn-primary">
                        <span class="material-icons">settings</span>
                        Gerenciar
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="kb-container">

            <!-- TOOLBAR -->
            <div class="kb-toolbar">
                <div class="kb-toolbar-left">
                    <!-- BUSCA -->
                    <div class="kb-search-box">
                        <span class="material-icons">search</span>
                        <input
                            type="text"
                            id="globalSearch"
                            placeholder="Buscar artigos, procedimentos ou aplicações"
                            class="kb-search-input"
                        />
                    </div>
                    <!-- SEARCH RESULTS -->
                    <div class="kb-search-results" id="searchResults"></div>
                </div>

                <div class="kb-toolbar-right">
                    <!-- STATS -->
                    <div class="kb-stats-compact" id="kbStats">
                        <div class="kb-stat-item">
                            <span class="material-icons">article</span>
                            <span id="stat-total-articles">0</span> artigos
                        </div>
                        <div class="kb-stat-item">
                            <span class="material-icons">apps</span>
                            <span id="stat-total-apps">0</span> apps
                        </div>
                        <div class="kb-stat-item">
                            <span class="material-icons">category</span>
                            <span id="stat-total-categories">0</span> categorias
                        </div>
                        <div class="kb-stat-item">
                            <span class="material-icons">star</span>
                            <span id="stat-total-featured">0</span> destaques
                        </div>
                    </div>

                    <!-- VIEW TOGGLE -->
                    <div class="kb-view-toggle">
                        <button class="kb-view-btn active" data-view="grid" title="Visualização em Grade">
                            <span class="material-icons">grid_view</span>
                        </button>
                        <button class="kb-view-btn" data-view="list" title="Visualização em Lista">
                            <span class="material-icons">view_list</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- APPLICATIONS GRID/LIST -->
            <div id="appsContainer" class="kb-apps-container view-grid">
                <div id="appsGrid"></div>
            </div>

            <!-- APPLICATION VIEW (hidden by default) -->
            <div id="applicationView" class="kb-application-view" style="display: none;">
                <!-- Breadcrumb Navigation -->
                <div class="kb-breadcrumb">
                    <button type="button" class="btn-secondary kb-breadcrumb-btn" onclick="backToApps()">
                        <span class="material-icons">arrow_back</span>
                        <span>Voltar para Aplicações</span>
                    </button>
                </div>

                <!-- Application Header -->
                <div id="appViewHeader" class="kb-app-view-header"></div>

                <!-- Categories with Articles -->
                <div id="appViewContent" class="kb-app-view-content"></div>

                <div id="appViewRelated" class="kb-app-view-related"></div>

                <!-- Empty State -->
                <div id="appViewEmpty" class="kb-app-view-empty" style="display: none;">
                    <div class="material-icons">folder_off</div>
                    <h3>Nenhuma categoria encontrada</h3>
                    <p>Esta aplicação ainda não possui categorias ou artigos cadastrados.</p>
                </div>
            </div>
        </div>
    </main>

    <script src="includes/js/home.js?v=<?= ver('includes/js/home.js') ?>"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script src="includes/js/kb_v2.js?v=<?= ver('includes/js/kb_v2.js') ?>"></script>

</body>
</html>


