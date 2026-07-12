<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

// Verificar modo (admin ou visualização)
$isAdminMode = isset($_GET['admin']) && Permissions::canManageKnowledgeBase();

if (!$isAdminMode) {
    $legacyArticleId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);
    if ($legacyArticleId) {
        header('Location: kb_article.php?id=' . $legacyArticleId);
    } else {
        header('Location: kb_v2.php');
    }
    exit;
}

$userId = Permissions::currentUserId();
$userNome  = 'Usuário';
$userCargo = 'Cargo';
$userFoto  = 'includes/logos/profile-img.png';
$userNivel = 'usuario';

$db = new Database();
$conn = $db->getConnection();

if ($conn && $userId > 0) {
    try {
        $stmt = $conn->prepare("SELECT nome, email, usuario, nivel, cargo, foto FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $userNome  = $result['nome'] ?? $userNome;
            $userCargo = $result['cargo'] ?? $userCargo;
            $userNivel = $result['nivel'] ?? $userNivel;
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
    <title>Gestão do Conhecimento<?= $isAdminMode ? ' — Admin' : '' ?> - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css?v=<?= ver('includes/css/material-icons-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-symbols-local.css?v=<?= ver('includes/css/material-symbols-local.css') ?>">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/components/perf-toggle.css?v=<?= ver('includes/css/components/perf-toggle.css') ?>" />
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
    <script src="includes/js/confirm-dialog.js?v=<?= ver('includes/js/confirm-dialog.js') ?>"></script>
    <?php if ($isAdminMode): ?>
    <script src="includes/js/tinymce/tinymce.min.js"></script>
    <?php endif; ?>
    <style>
        .kb-container {
            padding: 30px;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* HERO HEADER */
        .kb-hero {
            background: var(--card);
            padding: 40px;
            border-radius: 16px;
            margin-bottom: 30px;
            border: 1px solid var(--line);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: hidden;
        }

        .kb-hero-content {
            position: relative;
            z-index: 1;
        }

        .kb-hero-title {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 10px;
        }

        .kb-hero-title .material-icons {
            font-size: 42px;
            color: #10b981;
        }

        .kb-hero-title h1 {
            margin: 0;
            font-size: 32px;
            font-weight: 700;
            color: var(--text);
        }

        .kb-hero-subtitle {
            font-size: 15px;
            color: var(--muted);
            margin-bottom: 25px;
        }

        .kb-hero-actions {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
        }

        .kb-hero-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
            border: 1px solid var(--line);
        }

        .kb-hero-btn-back {
            background: var(--bg);
            color: var(--text);
        }

        .kb-hero-btn-back:hover {
            background: var(--custom-primary);
            color: white;
            border-color: var(--custom-primary);
        }

        .kb-hero-btn-manage {
            background: var(--custom-gradient);
            color: white;
            border-color: transparent;
        }

        .kb-hero-btn-manage:hover {
            filter: brightness(1.08);
        }

        .kb-back-home {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--muted);
            text-decoration: none;
            font-size: 14px;
            padding: 8px 15px;
            border: 1px solid var(--line);
            border-radius: 8px;
            transition: all 0.2s;
        }

        .kb-back-home:hover {
            background: var(--bg);
            border-color: var(--custom-primary);
            color: var(--custom-primary);
        }

        .kb-search {
            position: relative;
            width: 100%;
            max-width: 500px;
        }

        .kb-search input {
            width: 100%;
            padding: 12px 45px 12px 15px;
            border: 1px solid var(--line);
            border-radius: 8px;
            font-size: 15px;
        }

        .kb-search .material-icons {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted);
        }

        .kb-mode-toggle {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: var(--custom-gradient);
            color: white;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
            transition: filter 0.2s;
        }

        .kb-mode-toggle:hover {
            filter: brightness(1.08);
        }

        .kb-breadcrumb {
            display: flex;
            gap: 8px;
            align-items: center;
            margin-bottom: 20px;
            color: var(--muted);
            font-size: 14px;
        }

        .kb-breadcrumb a {
            color: var(--custom-primary);
            text-decoration: none;
        }

        .kb-breadcrumb a:hover {
            text-decoration: underline;
        }

        .kb-apps-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .kb-app-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: var(--radius-md);
            padding: 24px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .kb-app-card:hover {
            box-shadow: var(--shadow);
            transform: translateY(-2px);
        }

        .kb-app-icon {
            font-size: 48px;
            margin-bottom: 12px;
        }

        .kb-app-name {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .kb-app-desc {
            color: var(--muted);
            font-size: 14px;
        }

        .kb-categories-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
        }

        .kb-category-item {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 16px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .kb-category-item:hover {
            background: var(--bg);
            border-color: var(--custom-primary);
        }

        .kb-category-icon {
            font-size: 32px;
        }

        .kb-articles-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .kb-article-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .kb-article-card:hover {
            box-shadow: var(--shadow);
        }

        .kb-article-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--custom-primary);
        }

        .kb-article-summary {
            color: var(--muted);
            font-size: 14px;
            margin-bottom: 10px;
        }

        .kb-article-meta {
            display: flex;
            gap: 15px;
            font-size: 13px;
            color: var(--muted);
        }

        .kb-article-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #f0f0f0;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
        }

        .kb-article-featured {
            background: #fef3c7;
            color: #d97706;
        }

        .kb-article-content {
            background: var(--card);
            border-radius: var(--radius-md);
            padding: 30px;
            line-height: 1.8;
        }

        .kb-article-content h1 {
            font-size: 28px;
            margin-bottom: 20px;
        }

        .kb-article-content img {
            max-width: 100%;
            border-radius: 8px;
        }

        .kb-feedback {
            margin-top: 40px;
            padding-top: 30px;
            border-top: 1px solid var(--line);
            text-align: center;
        }

        .kb-feedback-question {
            font-size: 16px;
            margin-bottom: 15px;
        }

        .kb-feedback-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .kb-feedback-btn {
            padding: 10px 30px;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: var(--card);
            cursor: pointer;
            font-size: 15px;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .kb-feedback-btn:hover {
            background: var(--bg);
        }

        .kb-feedback-btn.voted {
            background: var(--custom-primary);
            color: white;
            border-color: var(--custom-primary);
        }

        .kb-tags {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .kb-tag {
            background: rgba(var(--custom-primary, #2f86d3), 0.1);
            color: var(--custom-primary);
            padding: 5px 12px;
            border-radius: 12px;
            font-size: 13px;
        }

        .kb-back-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--custom-primary);
            text-decoration: none;
            margin-bottom: 20px;
            font-size: 15px;
        }

        .kb-back-btn:hover {
            text-decoration: underline;
        }

        .kb-empty {
            text-align: center;
            padding: 60px 20px;
            color: var(--muted);
        }

        .kb-empty .material-icons {
            font-size: 64px;
            margin-bottom: 15px;
            opacity: 0.3;
        }

        /* ADMIN MODE STYLES */
        .admin-header {
            background: var(--custom-gradient);
            padding: 20px 24px;
            border-radius: 10px;
            margin-bottom: 20px;
            color: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .admin-header h1 {
            margin: 0 0 6px 0;
            font-size: 26px;
            font-weight: 700;
        }

        .admin-header-subtitle {
            opacity: 0.9;
            font-size: 13px;
        }

        .admin-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }

        @media (max-width: 768px) {
            .admin-stats {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 10px 14px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.2s;
        }

        .stat-card:hover {
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
        }

        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .stat-icon.blue {
            background: #dbeafe;
            color: #2563eb;
        }

        .stat-icon.green {
            background: #d1fae5;
            color: #059669;
        }

        .stat-icon.purple {
            background: #e9d5ff;
            color: #9333ea;
        }

        .stat-content h3 {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            line-height: 1;
        }

        .stat-content p {
            margin: 3px 0 0 0;
            color: var(--muted);
            font-size: 11px;
        }

        .btn-primary {
            background: var(--custom-gradient);
            color: white;
            padding: 7px 14px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 13px;
            font-weight: 500;
            transition: filter 0.2s;
        }

        .btn-primary:hover {
            filter: brightness(1.08);
        }

        .btn-secondary {
            background: var(--line);
            color: var(--text);
            padding: 7px 14px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
        }

        .admin-kb-tabs {
            display: flex;
            gap: 4px;
            margin-bottom: 20px;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 4px;
        }

        .admin-kb-tab {
            padding: 8px 16px;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 13px;
            color: var(--muted);
            border-radius: 6px;
            transition: all 0.2s;
            font-weight: 500;
            flex: 1;
            text-align: center;
        }

        .admin-kb-tab:hover {
            background: var(--bg);
        }

        /* Estilo do tab ativo gerenciado por kb_admin.css — não sobrescrever */
        .admin-kb-tab.active {
            font-weight: 700;
        }

        .admin-kb-tab .material-icons {
            font-size: 16px !important;
            vertical-align: middle;
            margin-right: 4px;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .table-container {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }

        .table-header {
            padding: 12px 16px;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--bg);
        }

        .table-header h2 {
            margin: 0;
            font-size: 15px;
            font-weight: 600;
        }

        .articles-table {
            width: 100%;
            background: transparent;
            border-collapse: separate;
            border-spacing: 0;
        }

        .articles-table thead th {
            background: var(--custom-primary-soft, #eef4fb) !important;
            padding: 12px 14px !important;
            text-align: center !important;
            font-weight: 700 !important;
            font-size: 13px !important;
            color: var(--custom-primary, #2f6b9e) !important;
            text-transform: none !important;      /* sentence case: "Ícone", "Nome"... */
            letter-spacing: 0.2px !important;
            white-space: nowrap !important;
            border-bottom: 2px solid var(--custom-primary-border, var(--line)) !important;
            height: auto !important;
        }

        .articles-table thead th:first-child { border-top-left-radius: 10px; }
        .articles-table thead th:last-child  { border-top-right-radius: 10px; }

        /* Células centralizadas, acompanhando o cabeçalho */
        .articles-table tbody td { text-align: center; vertical-align: middle; }
        /* Empty-state ocupa a linha toda, sempre centralizado */
        .articles-table tbody td.empty-state { text-align: center; }

        .articles-table td {
            padding: 10px 12px;
            border-top: 1px solid var(--line);
            vertical-align: middle;
            font-size: 13px;
        }

        .articles-table td strong {
            font-weight: 600;
            font-size: 13px;
        }

        .articles-table tbody tr {
            transition: all 0.15s;
        }

        .articles-table tbody tr:hover {
            background: var(--bg);
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }

        .badge-published {
            background: #d1fae5;
            color: #059669;
        }

        .badge-draft {
            background: #fee2e2;
            color: #dc2626;
        }

        .badge-archived {
            background: #e5e7eb;
            color: #6b7280;
        }

        .badge-featured {
            background: #fef3c7;
            color: #d97706;
            margin-left: 6px;
        }

        .badge-success {
            background: #d1fae5;
            color: #059669;
        }

        .badge-secondary {
            background: #e5e7eb;
            color: #6b7280;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            overflow-y: auto;
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: var(--card);
            border-radius: var(--radius-md);
            padding: 30px;
            max-width: 900px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            font-size: 14px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid var(--line);
            border-radius: 6px;
            font-size: 14px;
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .action-btn {
            background: none;
            border: none;
            color: var(--muted);
            cursor: pointer;
            padding: 4px;
            margin: 0 1px;
            border-radius: 4px;
            transition: all 0.15s;
        }

        .action-btn:hover {
            background: var(--bg);
            color: var(--custom-primary);
        }

        .action-btn .material-icons {
            font-size: 18px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--muted);
        }

        .empty-state .material-icons {
            font-size: 48px;
            opacity: 0.3;
            margin-bottom: 10px;
        }

        .empty-state h3 {
            margin: 0 0 6px 0;
            font-size: 15px;
            color: var(--text);
        }

        .empty-state p {
            margin: 0;
            font-size: 12px;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .checkbox-group input[type="checkbox"] {
            width: auto;
        }
    </style>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body>
    <?php require_once 'includes/components/sidebar.php'; ?>

    <button type="button" class="theme-toggle theme-toggle-home" data-theme-toggle aria-label="Alternar tema">
        <span class="material-icons" data-theme-icon>dark_mode</span>
        <span data-theme-label>Escuro</span>
    </button>

    <main>
        <div class="kb-container">
            <?php if (!$isAdminMode): ?>
                <!-- MODO VISUALIZAÇÃO (USUÁRIOS) -->
                <div class="kb-hero">
                    <div class="kb-hero-content">
                        <div class="kb-hero-title">
                            <span class="material-icons">school</span>
                            <h1>Gestão do Conhecimento</h1>
                        </div>
                        <p class="kb-hero-subtitle">
                            Encontre respostas rápidas e soluções para suas dúvidas através de artigos, tutoriais e guias práticos
                        </p>
                        <?php if (Permissions::canManageKnowledgeBase()): ?>
                            <div class="kb-hero-actions">
                                <a href="kb.php?admin=1" class="kb-hero-btn kb-hero-btn-manage">
                                    <span class="material-icons">edit</span>
                                    Gerenciar
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- BUSCA -->
                <div style="margin-bottom: 30px;">
                    <div class="kb-search">
                        <input type="text" id="kb-search-input" placeholder="Buscar artigos...">
                        <span class="material-icons">search</span>
                    </div>
                </div>

                <div id="kb-breadcrumb" class="kb-breadcrumb"></div>
                <div id="kb-content"></div>

            <?php else: ?>
                <!-- MODO ADMIN -->
                <section class="kb-admin-shell">
                    <div class="page-header kb-admin-page-header">
                        <div class="page-header-content">
                            <h1>
                                <span class="material-symbols-outlined">school</span>
                                Gestão do Conhecimento
                            </h1>
                            <p class="page-header-subtitle">Organize aplicações, categorias e artigos publicados para consulta dos usuários.</p>
                        </div>
                        <div class="page-header-actions">
                            <a href="kb_v2.php" class="btn-back">
                                <span class="material-symbols-outlined">visibility</span>
                                Visualizar base
                            </a>
                            <a href="kb_analytics.php" class="btn-back">
                                <span class="material-symbols-outlined">bar_chart</span>
                                Analytics
                            </a>
                            <a href="home.php" class="btn-back">
                                <span class="material-symbols-outlined">arrow_back</span>
                                Voltar
                            </a>
                        </div>
                    </div>

                    <div class="admin-stats kb-admin-dashboard" id="admin-stats">
                        <div class="stat-card">
                            <div class="stat-icon blue">
                                <span class="material-icons">article</span>
                            </div>
                            <div class="stat-content">
                                <h3 id="stat-articles">0</h3>
                                <p>Artigos cadastrados</p>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon green">
                                <span class="material-icons">category</span>
                            </div>
                            <div class="stat-content">
                                <h3 id="stat-categories">0</h3>
                                <p>Categorias ativas</p>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon purple">
                                <span class="material-icons">apps</span>
                            </div>
                            <div class="stat-content">
                                <h3 id="stat-applications">0</h3>
                                <p>Aplicações</p>
                            </div>
                        </div>
                    </div>

                    <!-- NAV TABS MODERNO -->
                    <div class="kb-nav-shell">
                        <!-- Barra de navegação horizontal -->
                        <nav class="kb-nav-tabs" role="tablist">
                            <button type="button" class="kb-nav-tab active" onclick="switchTab('applications')" role="tab" aria-selected="true" aria-controls="tab-applications">
                                <span class="material-icons">apps</span>
                                <span class="kb-nav-tab-label">
                                    <strong>Aplicações</strong>
                                    <small>Agrupe por sistema</small>
                                </span>
                            </button>
                            <button type="button" class="kb-nav-tab" onclick="switchTab('categories')" role="tab" aria-selected="false" aria-controls="tab-categories">
                                <span class="material-icons">category</span>
                                <span class="kb-nav-tab-label">
                                    <strong>Categorias</strong>
                                    <small>Estruture a navegação</small>
                                </span>
                            </button>
                            <button type="button" class="kb-nav-tab" onclick="switchTab('articles')" role="tab" aria-selected="false" aria-controls="tab-articles">
                                <span class="material-icons">article</span>
                                <span class="kb-nav-tab-label">
                                    <strong>Artigos</strong>
                                    <small>Cadastre e gerencie</small>
                                </span>
                            </button>
                        </nav>

                        <!-- Painéis de conteúdo -->
                        <div class="kb-nav-panels">
                            <!-- APLICAÇÕES (primeiro painel — ativo por padrão) -->
                            <div id="tab-applications" class="kb-nav-panel active" role="tabpanel">
                                <div class="kb-panel-toolbar">
                                    <div class="kb-panel-toolbar-info">
                                        <span class="material-icons">apps</span>
                                        <div>
                                            <strong>Aplicações disponíveis</strong>
                                            <span>Configure nome, descrição, ícone, cor, ordem e status.</span>
                                        </div>
                                    </div>
                                    <button class="btn-primary" onclick="openApplicationModal()">
                                        <span class="material-icons">add</span>
                                        Nova aplicação
                                    </button>
                                </div>
                                <div class="table-container">
                                    <table class="articles-table">
                                        <thead>
                                            <tr>
                                                <th>Ícone</th>
                                                <th>Nome</th>
                                                <th>Descrição</th>
                                                <th>Cor</th>
                                                <th>Ordem</th>
                                                <th>Status</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody id="applications-tbody"></tbody>
                                    </table>
                                </div>
                            </div><!-- /tab-applications -->

                            <!-- CATEGORIAS -->
                            <div id="tab-categories" class="kb-nav-panel" role="tabpanel">
                                <div class="kb-panel-toolbar">
                                    <div class="kb-panel-toolbar-info">
                                        <span class="material-icons">category</span>
                                        <div>
                                            <strong>Categorias da base</strong>
                                            <span>Controle ícone, cor, ordem e vínculo com aplicação.</span>
                                        </div>
                                    </div>
                                    <button class="btn-primary" onclick="openCategoryModal()">
                                        <span class="material-icons">add</span>
                                        Nova categoria
                                    </button>
                                </div>
                                <div class="table-container">
                                    <table class="articles-table">
                                        <thead>
                                            <tr>
                                                <th>Nome</th>
                                                <th>Aplicação</th>
                                                <th>Pai</th>
                                                <th>Ordem</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody id="categories-tbody"></tbody>
                                    </table>
                                </div>
                            </div><!-- /tab-categories -->

                            <!-- ARTIGOS -->
                            <div id="tab-articles" class="kb-nav-panel" role="tabpanel">
                                <div class="kb-panel-toolbar">
                                    <div class="kb-panel-toolbar-info">
                                        <span class="material-icons">article</span>
                                        <div>
                                            <strong>Artigos cadastrados</strong>
                                            <span>Gerencie títulos, categorias, status, visualizações e feedback.</span>
                                        </div>
                                    </div>
                                    <button class="btn-primary" onclick="openArticleModal()">
                                        <span class="material-icons">add</span>
                                        Novo artigo
                                    </button>
                                </div>
                                <div class="table-container">
                                    <table class="articles-table" id="articles-table">
                                        <thead>
                                            <tr>
                                                <th style="width: 35%;">Título</th>
                                                <th style="width: 25%;">Aplicação › Categoria</th>
                                                <th style="width: 12%;">Status</th>
                                                <th style="width: 10%;">Visualizações</th>
                                                <th style="width: 10%;">Útil</th>
                                                <th style="width: 8%;">Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody id="articles-tbody"></tbody>
                                    </table>
                                </div>
                            </div>

                        </div><!-- /kb-nav-panels -->
                    </div><!-- /kb-nav-shell -->
                </section>
                <!-- Modal Artigo -->
                <div id="article-modal" class="modal kb-admin-modal">
                    <div class="modal-content kb-modal-pro">
                        <!-- Header fixo -->
                        <div class="kb-modal-header">
                            <div class="kb-modal-header-icon">
                                <span class="material-icons">article</span>
                            </div>
                            <div>
                                <h2 id="article-modal-title">Novo Artigo</h2>
                                <p>Preencha os campos abaixo para criar ou editar um artigo da base de conhecimento.</p>
                            </div>
                            <button type="button" class="kb-modal-close" onclick="closeArticleModal()">
                                <span class="material-icons">close</span>
                            </button>
                        </div>

                        <!-- Corpo scrollável -->
                        <form id="article-form">
                            <input type="hidden" id="article-id">
                            <div class="kb-modal-body">

                                <!-- Seção: Classificação -->
                                <div class="kb-modal-section-title">
                                    <span class="material-icons">category</span>
                                    Classificação
                                </div>

                                <div class="kb-form-row">
                                    <div class="form-group">
                                        <label>Categoria <span class="kb-required">*</span></label>
                                        <select id="article-category" required></select>
                                    </div>
                                    <div class="form-group">
                                        <label>Status</label>
                                        <select id="article-status">
                                            <option value="draft">📝 Rascunho</option>
                                            <option value="published">✅ Publicado</option>
                                            <option value="archived">📦 Arquivado</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="kb-form-row">
                                    <div class="form-group">
                                        <label>Visibilidade</label>
                                        <select id="article-visibility">
                                            <option value="authenticated">🔒 Usuários autenticados</option>
                                            <option value="admin">🛡️ Apenas administradores</option>
                                            <option value="public">🌐 Público</option>
                                        </select>
                                    </div>
                                    <div class="form-group kb-form-group-center">
                                        <label>&nbsp;</label>
                                        <label class="perf-toggle">
                                            <input type="checkbox" id="article-featured" class="perf-toggle-input">
                                            <span class="perf-toggle-track"></span>
                                            <span class="perf-toggle-label">
                                                <span class="material-icons" style="font-size:1rem;vertical-align:middle">star</span>
                                                Marcar como destaque
                                            </span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Seção: Conteúdo -->
                                <div class="kb-modal-section-title">
                                    <span class="material-icons">edit_note</span>
                                    Conteúdo do Artigo
                                </div>

                                <div class="form-group">
                                    <label>Título <span class="kb-required">*</span></label>
                                    <input type="text" id="article-title" required placeholder="Ex: Como configurar VPN no Windows">
                                </div>

                                <div class="form-group">
                                    <label>Resumo <span class="kb-hint">— exibido na listagem</span></label>
                                    <textarea id="article-summary" rows="3" placeholder="Breve descrição do que o artigo aborda..."></textarea>
                                </div>

                                <div class="form-group">
                                    <label>Conteúdo completo</label>
                                    <textarea id="article-content" rows="8" placeholder="Descreva o procedimento detalhado..."></textarea>
                                </div>

                                <!-- Seção: Metadados -->
                                <div class="kb-modal-section-title">
                                    <span class="material-icons">sell</span>
                                    Metadados
                                </div>

                                <div class="form-group">
                                    <label>Tags <span class="kb-hint">— separadas por vírgula</span></label>
                                    <input type="text" id="article-tags" placeholder="vpn, acesso remoto, configuração">
                                </div>

                                <!-- Seção: Anexos -->
                                <div class="kb-modal-section-title">
                                    <span class="material-icons">attach_file</span>
                                    Anexos
                                </div>

                                <!-- Estado: novo artigo (sem ID ainda) -->
                                <div id="article-attachments-new-msg" class="kb-attachments-new-msg">
                                    <span class="material-icons">info</span>
                                    Salve o artigo primeiro para adicionar anexos.
                                </div>

                                <!-- Estado: artigo existente -->
                                <div id="article-attachments-area" style="display:none">
                                    <!-- Lista de anexos existentes -->
                                    <div id="article-attachments-list" class="kb-attachments-list"></div>

                                    <!-- Upload novo -->
                                    <div class="kb-attachment-upload">
                                        <label class="kb-upload-btn" for="article-attachment-file">
                                            <span class="material-icons">upload_file</span>
                                            Adicionar arquivo
                                            <span class="kb-hint">PDF, PNG, JPG, TXT, CSV — máx. 10 MB</span>
                                        </label>
                                        <input type="file" id="article-attachment-file"
                                            accept=".pdf,.jpg,.jpeg,.png,.bmp,.webp,.txt,.csv"
                                            style="display:none">
                                        <div id="article-upload-progress" class="kb-upload-progress" style="display:none">
                                            <div class="kb-upload-progress-bar"></div>
                                        </div>
                                    </div>
                                </div>

                            </div><!-- /kb-modal-body -->

                            <!-- Footer fixo -->
                            <div class="kb-modal-footer">
                                <button type="button" class="btn-secondary" onclick="closeArticleModal()">
                                    <span class="material-icons">close</span>
                                    Cancelar
                                </button>
                                <button type="submit" class="btn-primary">
                                    <span class="material-icons">save</span>
                                    Salvar artigo
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Modal Categoria -->
                <div id="category-modal" class="modal kb-admin-modal">
                    <div class="modal-content kb-modal-pro">
                        <div class="kb-modal-header">
                            <div class="kb-modal-header-icon"><span class="material-icons">category</span></div>
                            <div>
                                <h2>Nova Categoria</h2>
                                <p>Organize os artigos em categorias hierárquicas por aplicação.</p>
                            </div>
                            <button type="button" class="kb-modal-close" onclick="closeCategoryModal()"><span class="material-icons">close</span></button>
                        </div>
                        <form id="category-form">
                            <input type="hidden" id="category-id">
                            <div class="kb-modal-body">

                                <div class="kb-modal-section-title"><span class="material-icons">account_tree</span>Hierarquia</div>
                                <div class="kb-form-row">
                                    <div class="form-group">
                                        <label>Aplicação</label>
                                        <select id="category-application"></select>
                                    </div>
                                    <div class="form-group">
                                        <label>Categoria Pai <span class="kb-hint">— opcional</span></label>
                                        <select id="category-parent">
                                            <option value="">Nenhuma (raiz)</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="kb-modal-section-title"><span class="material-icons">edit</span>Identificação</div>
                                <div class="form-group">
                                    <label>Nome <span class="kb-required">*</span></label>
                                    <input type="text" id="category-name" required placeholder="Ex: Conectividade, VPN, Impressoras">
                                </div>
                                <div class="form-group">
                                    <label>Descrição <span class="kb-hint">— opcional</span></label>
                                    <textarea id="category-description" rows="2" placeholder="Breve descrição desta categoria..."></textarea>
                                </div>

                                <div class="kb-modal-section-title"><span class="material-icons">palette</span>Aparência e Ordenação</div>
                                <div class="kb-form-row">
                                    <div class="form-group">
                                        <label>Ícone <span class="kb-hint">— Material Icon</span></label>
                                        <input type="text" id="category-icon" value="folder" placeholder="folder, wifi, print…">
                                        <small class="kb-field-hint">
                                            <a href="https://fonts.google.com/icons" target="_blank" rel="noopener">Ver catálogo de ícones ↗</a>
                                        </small>
                                    </div>
                                    <div class="form-group">
                                        <label>Ordem</label>
                                        <input type="number" id="category-sort-order" value="0" min="0">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Cor</label>
                                    <input type="color" id="category-color" class="color-picker-auto" value="#6b7280" data-default="#6b7280">
                                </div>

                            </div>
                            <div class="kb-modal-footer">
                                <button type="button" class="btn-secondary" onclick="closeCategoryModal()"><span class="material-icons">close</span>Cancelar</button>
                                <button type="submit" class="btn-primary"><span class="material-icons">save</span>Salvar categoria</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Modal Aplicação -->
                <div id="application-modal" class="modal kb-admin-modal">
                    <div class="modal-content kb-modal-pro">
                        <div class="kb-modal-header">
                            <div class="kb-modal-header-icon"><span class="material-icons">apps</span></div>
                            <div>
                                <h2 id="application-modal-title">Nova Aplicação</h2>
                                <p>Agrupe a base de conhecimento por sistema ou área de negócio.</p>
                            </div>
                            <button type="button" class="kb-modal-close" onclick="closeApplicationModal()"><span class="material-icons">close</span></button>
                        </div>
                        <form id="application-form">
                            <input type="hidden" id="application-id">
                            <div class="kb-modal-body">

                                <div class="kb-modal-section-title"><span class="material-icons">edit</span>Identificação</div>
                                <div class="form-group">
                                    <label>Nome <span class="kb-required">*</span></label>
                                    <input type="text" id="application-name" required placeholder="Ex: GLPI, MeuRH, Infraestrutura">
                                </div>
                                <div class="form-group">
                                    <label>Descrição <span class="kb-hint">— exibida na listagem</span></label>
                                    <textarea id="application-description" rows="2" placeholder="Base de conhecimento do sistema de chamados"></textarea>
                                </div>

                                <div class="kb-modal-section-title"><span class="material-icons">palette</span>Aparência</div>
                                <div class="kb-form-row">
                                    <div class="form-group">
                                        <label>Ícone <span class="kb-hint">— Material Icon</span></label>
                                        <input type="text" id="application-icon" value="apps" placeholder="apps, computer, school…">
                                        <small class="kb-field-hint">
                                            <a href="https://fonts.google.com/icons" target="_blank" rel="noopener">Ver catálogo de ícones ↗</a>
                                        </small>
                                    </div>
                                    <div class="form-group">
                                        <label>Ordem</label>
                                        <input type="number" id="application-sort-order" value="0" min="0">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Cor de destaque</label>
                                    <input type="color" id="application-color" class="color-picker-auto" value="#2f86d3" data-default="#2f86d3">
                                </div>

                                <div class="kb-modal-section-title"><span class="material-icons">toggle_on</span>Status</div>
                                <label class="perf-toggle" style="width:fit-content">
                                    <input type="checkbox" id="application-active" class="perf-toggle-input" checked>
                                    <span class="perf-toggle-track"></span>
                                    <span class="perf-toggle-label">
                                        <span class="material-icons" style="font-size:1rem;vertical-align:middle;color:var(--custom-primary,#10b981)">check_circle</span>
                                        Aplicação ativa — visível na base
                                    </span>
                                </label>

                            </div>
                            <div class="kb-modal-footer">
                                <button type="button" class="btn-secondary" onclick="closeApplicationModal()"><span class="material-icons">close</span>Cancelar</button>
                                <button type="submit" class="btn-primary"><span class="material-icons">save</span>Salvar aplicação</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="includes/js/home.js"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        // Submenu toggle
        document.querySelectorAll('.submenu-toggle').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                let item = btn.parentElement;
                item.classList.toggle('open');
            });
        });

        // Sidebar toggle
        const btn = document.getElementById('sidebar-toggle');
        const icon = document.getElementById('sidebar-toggle-icon');
        const sidebar = document.querySelector('.sidebar');

        function updateBtnPosition() {
            if (sidebar.classList.contains('fixa') || sidebar.matches(':hover')) {
                btn.classList.add('expanded');
            } else {
                btn.classList.remove('expanded');
            }
        }

        if (btn && sidebar && icon) {
            btn.addEventListener('click', function() {
                sidebar.classList.toggle('fixa');
                icon.textContent = sidebar.classList.contains('fixa') ? "close" : "chevron_right";
                updateBtnPosition();
            });

            sidebar.addEventListener('mouseenter', updateBtnPosition);
            sidebar.addEventListener('mouseleave', updateBtnPosition);
        }
    });
    </script>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script src="includes/js/color-picker.js?v=<?= ver('includes/js/color-picker.js') ?>"></script>
    <?php if ($isAdminMode): ?>
        <script src="includes/js/kb-admin.js?v=<?= ver('includes/js/kb-admin.js') ?>"></script>
    <?php else: ?>
        <script src="includes/js/kb-user.js?v=<?= ver('includes/js/kb-user.js') ?>"></script>
    <?php endif; ?>

</body>
</html>


