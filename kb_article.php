<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';
require_once __DIR__ . '/includes/classes/Permissions.php';
require_once __DIR__ . '/includes/classes/KnowledgeBase.php';

// Dados do usuário para sidebar
$db = new Database();
$conn = $db->getConnection();

$userNome  = isset($_SESSION['user_name'])  ? $_SESSION['user_name']  : 'Usuário';
$userCargo = isset($_SESSION['user_cargo']) ? $_SESSION['user_cargo'] : 'Cargo';
$userNivel = isset($_SESSION['user_nivel']) ? $_SESSION['user_nivel'] : 'usuario';
$userFoto  = 'includes/logos/profile-img.png';
$userId    = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

try {
    $stmtU = $conn->prepare("SELECT nome, cargo, nivel, foto FROM usuarios WHERE id = ? LIMIT 1");
    $stmtU->execute(array($userId));
    $uRow = $stmtU->fetch(PDO::FETCH_ASSOC);
    if ($uRow) {
        if (!empty($uRow['nome']))  $userNome  = $uRow['nome'];
        if (!empty($uRow['cargo'])) $userCargo = $uRow['cargo'];
        if (!empty($uRow['nivel'])) $userNivel = $uRow['nivel'];
        if (!empty($uRow['foto']))  $userFoto  = $uRow['foto'];
    }
} catch (Exception $e) {}

$isAdmin     = Permissions::isAdmin();
$isDeveloper = Permissions::isDeveloper();

$articleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$articleId) {
    header('Location: kb_v2.php');
    exit;
}

$isManager = Permissions::canManageKnowledgeBase();
$kb = new KnowledgeBase();
$article = $kb->getArticle($articleId, $isManager);

if (!$article) {
    http_response_code(404);
}

if ($article && !$isManager) {
    $kb->incrementViews($articleId);
}

$attachments = $article ? $kb->getAttachments($articleId) : [];
$tags = $article ? $kb->getArticleTags($articleId) : [];
$breadcrumb = $article ? $kb->getCategoryBreadcrumb($article['category_id']) : [];
$related = $article ? $kb->getRelatedArticles($articleId, $article['category_id'], 5) : [];

function kb_e($value) {
    return htmlspecialchars((string)(isset($value) ? $value : ''), ENT_QUOTES, 'UTF-8');
}

function kb_format_size($bytes) {
    $bytes = (int)$bytes;
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}

function kb_sanitize_content($html) {
    $allowed = '<p><br><strong><b><em><i><u><ol><ul><li><h2><h3><h4><blockquote><code><pre><table><thead><tbody><tr><th><td><a><img>';
    $clean = strip_tags((string)$html, $allowed);
    $clean = preg_replace('/\son\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/i', '', $clean);
    $clean = preg_replace('/javascript\s*:/i', '', $clean);
    return $clean;
}

$firstAttachment = isset($attachments[0]) ? $attachments[0] : null;
$publishedAt = $article && !empty($article['published_at']) ? date('d/m/Y H:i', strtotime($article['published_at'])) : null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $article ? kb_e($article['title']) : 'Artigo não encontrado' ?> - Gestão do Conhecimento</title>
    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css?v=<?= ver('includes/css/material-icons-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-symbols-local.css?v=<?= ver('includes/css/material-symbols-local.css') ?>">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>">
    <script>
        (function() {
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

    <!-- SIDEBAR PADRÃO DO SISTEMA -->
    <?php require_once 'includes/components/sidebar.php'; ?>

    <main class="kb-article-main">
        <section class="page-header kb-standard-header kb-page-header">
            <div class="page-header-content">
                <h1>
                    <span class="material-symbols-outlined">school</span>
                    Gestão do Conhecimento
                </h1>
                <p class="page-header-subtitle">Procedimentos, orientações e documentos de apoio</p>
            </div>
            <div class="page-header-actions">
                <a href="kb_v2.php" class="btn-back">
                    <span class="material-symbols-outlined">arrow_back</span>
                    Voltar
                </a>
                <a href="home.php" class="btn-back">
                    <span class="material-symbols-outlined">home</span>
                    Início
                </a>
                <?php if ($isManager): ?>
                    <a href="kb.php?admin=1" class="btn-primary">
                        <span class="material-symbols-outlined">settings</span>
                        Gerenciar
                    </a>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!$article): ?>
            <section class="kb-empty-state kb-article-not-found">
                <span class="material-icons">search_off</span>
                <h2>Artigo não encontrado</h2>
                <p>O artigo solicitado não existe ou não está disponível para consulta.</p>
                <a href="kb_v2.php" class="btn-primary">Voltar para a Gestão do Conhecimento</a>
            </section>
        <?php else: ?>
            <section class="kb-reader-shell">
                <article class="kb-reader-card">
                    <nav class="kb-reader-breadcrumb" aria-label="Caminho do artigo">
                        <a href="kb_v2.php">Gestão do Conhecimento</a>
                        <?php foreach ($breadcrumb as $item): ?>
                            <span class="material-icons">chevron_right</span>
                            <span><?= kb_e($item['name']) ?></span>
                        <?php endforeach; ?>
                    </nav>

                    <div class="kb-reader-title-row">
                        <div>
                            <div class="kb-reader-kicker"><?= kb_e(isset($article['application_name']) ? $article['application_name'] : 'Aplicação') ?></div>
                            <h2><?= kb_e($article['title']) ?></h2>
                        </div>
                        <?php
                            $statusLabels = ['published' => 'Publicado', 'draft' => 'Rascunho', 'archived' => 'Arquivado'];
                            $statusLabel = isset($statusLabels[$article['status']]) ? $statusLabels[$article['status']] : kb_e($article['status']);
                        ?>
                        <span class="kb-status-chip kb-status-<?= kb_e($article['status']) ?>"><?= $statusLabel ?></span>
                    </div>

                    <?php if (!empty($article['summary'])): ?>
                        <p class="kb-reader-summary"><?= kb_e($article['summary']) ?></p>
                    <?php endif; ?>

                    <div class="kb-reader-meta">
                        <span><span class="material-icons">category</span><?= kb_e(isset($article['category_name']) ? $article['category_name'] : '') ?></span>
                        <?php if ($publishedAt): ?>
                            <span><span class="material-icons">event</span><?= kb_e($publishedAt) ?></span>
                        <?php endif; ?>
                        <span><span class="material-icons">visibility</span><?= (int)(isset($article['views']) ? $article['views'] : 0) ?> visualizações</span>
                        <?php if (!empty($article['author_name'])): ?>
                            <span><span class="material-icons">person</span><?= kb_e($article['author_name']) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($tags): ?>
                        <div class="kb-reader-tags">
                            <?php foreach ($tags as $tag): ?>
                                <span><?= kb_e($tag['name']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="kb-reader-content">
                        <?= app_purify_html(isset($article['content']) ? $article['content'] : '') ?>
                    </div>

                    <?php
                    // Opção A: anexos visualizáveis (PDF/imagem) renderizados INLINE no conteúdo.
                    $inlineAttachments = array_filter($attachments, function ($a) {
                        return preg_match('/^(application\/pdf|image\/)/', (string)(isset($a['mime_type']) ? $a['mime_type'] : ''));
                    });
                    ?>
                    <?php if ($inlineAttachments): ?>
                        <div class="kb-inline-attachments" style="margin-top:22px;border-top:1px solid var(--line,#e5e7eb);padding-top:18px;display:flex;flex-direction:column;gap:22px;">
                            <?php foreach ($inlineAttachments as $att):
                                $mime  = (string)(isset($att['mime_type']) ? $att['mime_type'] : '');
                                $url   = 'includes/api/kb/preview_anexo.php?id=' . (int)$att['id'];
                                $dlUrl = 'includes/api/kb/download_anexo.php?id=' . (int)$att['id'];
                                $isPdf = strpos($mime, 'pdf') !== false;
                            ?>
                                <figure style="margin:0;">
                                    <figcaption style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px;color:var(--text,#1f2937);margin-bottom:8px;">
                                        <span class="material-icons" style="font-size:18px;color:var(--custom-primary,#2f86d3);"><?= $isPdf ? 'picture_as_pdf' : 'image' ?></span>
                                        <?= kb_e($att['original_name']) ?>
                                        <a href="<?= e($dlUrl) ?>" title="Baixar" style="margin-left:auto;color:var(--custom-primary,#2f86d3);display:inline-flex;align-items:center;">
                                            <span class="material-icons" style="font-size:18px;">download</span>
                                        </a>
                                    </figcaption>
                                    <?php if ($isPdf): ?>
                                        <iframe src="<?= e($url) ?>" title="<?= kb_e($att['original_name']) ?>"
                                                style="width:100%;height:min(78vh,820px);border:1px solid var(--line,#e5e7eb);border-radius:10px;background:#fff;display:block;"></iframe>
                                    <?php else: ?>
                                        <a href="<?= e($url) ?>" target="_blank" rel="noopener">
                                            <img src="<?= e($url) ?>" alt="<?= kb_e($att['original_name']) ?>"
                                                 style="max-width:100%;border:1px solid var(--line,#e5e7eb);border-radius:10px;display:block;">
                                        </a>
                                    <?php endif; ?>
                                </figure>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>

                <aside class="kb-reader-side">
                    <section class="kb-attachment-panel">
                        <div class="kb-panel-title">
                            <span class="material-icons">attach_file</span>
                            <div>
                                <h3>Anexos</h3>
                                <p><?= count($attachments) ?> arquivo(s)</p>
                            </div>
                        </div>

                        <?php if (!$attachments): ?>
                            <div class="kb-panel-empty">Nenhum anexo vinculado a este artigo.</div>
                        <?php else: ?>
                            <div class="kb-attachment-list">
                                <?php foreach ($attachments as $attachment): ?>
                                    <?php
                                        $mime = (string)((string)(isset($attachment['mime_type']) ? $attachment['mime_type'] : ''));
                                        $canPreview = preg_match('/^(application\/pdf|image\/|text\/plain)/', $mime);
                                    ?>
                                    <div class="kb-attachment-item">
                                        <div class="kb-attachment-icon">
                                            <span class="material-icons"><?= strpos($mime, 'pdf') !== false ? 'picture_as_pdf' : 'insert_drive_file' ?></span>
                                        </div>
                                        <div class="kb-attachment-info">
                                            <strong><?= kb_e($attachment['original_name']) ?></strong>
                                            <small><?= kb_e($mime) ?> · <?= kb_format_size(isset($attachment['file_size']) ? $attachment['file_size'] : 0) ?></small>
                                        </div>
                                        <div class="kb-attachment-actions">
                                            <?php if ($canPreview): ?>
                                                <a href="includes/api/kb/preview_anexo.php?id=<?= (int)$attachment['id'] ?>" target="_blank" rel="noopener" title="Abrir arquivo">
                                                    <span class="material-icons">open_in_new</span>
                                                </a>
                                            <?php endif; ?>
                                            <a href="includes/api/kb/download_anexo.php?id=<?= (int)$attachment['id'] ?>" title="Baixar arquivo">
                                                <span class="material-icons">download</span>
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                    <?php /* Visualização agora é inline no conteúdo (PDF/imagem) — painel lateral removido. */ ?>

                    <?php if ($related): ?>
                        <section class="kb-related-panel">
                            <div class="kb-panel-title compact">
                                <span class="material-icons">auto_stories</span>
                                <h3>Relacionados</h3>
                            </div>
                            <?php foreach ($related as $item): ?>
                                <a class="kb-related-item" href="kb_article.php?id=<?= (int)$item['id'] ?>">
                                    <strong><?= kb_e($item['title']) ?></strong>
                                    <small><?= kb_e($item['category_name']) ?></small>
                                </a>
                            <?php endforeach; ?>
                        </section>
                    <?php endif; ?>
                </aside>
            </section>
        <?php endif; ?>
    </main>

    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/theme-widget.js?v=<?= ver('includes/js/theme-widget.js') ?>"></script>
    <script>
        // Sidebar toggle (padrão do sistema)
        (function() {
            var btn     = document.getElementById('sidebar-toggle');
            var icon    = document.getElementById('sidebar-toggle-icon');
            var sidebar = document.querySelector('.sidebar');
            if (!btn || !sidebar) return;

            function updateBtn() {
                var fixed = sidebar.classList.contains('fixa');
                btn.classList.toggle('expanded', fixed || sidebar.matches(':hover'));
                if (icon) icon.textContent = fixed ? 'chevron_left' : 'chevron_right';
            }

            btn.addEventListener('click', function() {
                sidebar.classList.toggle('fixa');
                updateBtn();
                try { localStorage.setItem('sidebar-fixa', sidebar.classList.contains('fixa') ? '1' : '0'); } catch(e) {}
            });

            try { if (localStorage.getItem('sidebar-fixa') === '1') { sidebar.classList.add('fixa'); } } catch(e) {}
            updateBtn();

            // Submenu toggle
            document.querySelectorAll('.submenu-toggle').forEach(function(t) {
                t.addEventListener('click', function(e) {
                    e.preventDefault();
                    t.parentElement.classList.toggle('open');
                });
            });
        })();
    </script>

</body>
</html>


