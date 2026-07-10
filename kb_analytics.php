<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

// Apenas admin, tecnico e dev podem acessar
if (!in_array($_SESSION['user_level'] ?? '', ['admin', 'tecnico', 'dev'])) {
    header('Location: kb_v2.php');
    exit;
}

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
    <title>Analytics - Gestão do Conhecimento - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css?v=<?= ver('includes/css/material-icons-local.css') ?>">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script>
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
    <style>
        .analytics-container {
            padding: 30px;
            max-width: 1400px;
            margin: 0 auto;
        }


        .analytics-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card-analytics {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .stat-card-analytics-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .stat-card-analytics-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .stat-card-analytics-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--text);
        }

        .stat-card-analytics-label {
            font-size: 12px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .analytics-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .analytics-card-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .article-item {
            padding: 10px 0;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .article-item:last-child {
            border-bottom: none;
        }

        .article-item-title {
            font-size: 13px;
            color: var(--text);
            flex: 1;
        }

        .article-item-value {
            font-size: 14px;
            font-weight: 600;
            color: var(--primary);
        }

        .tag-cloud {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .tag-cloud-item {
            background: var(--primary-soft);
            color: var(--primary);
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .tag-cloud-count {
            background: var(--primary);
            color: white;
            padding: 2px 6px;
            border-radius: 8px;
            font-size: 11px;
        }

        .progress-bar {
            width: 100%;
            height: 6px;
            background: var(--line);
            border-radius: 3px;
            overflow: hidden;
            margin-top: 5px;
        }

        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981 0%, #059669 100%);
            transition: width 0.3s ease;
        }

        .empty-analytics {
            text-align: center;
            padding: 40px;
            color: var(--muted);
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

    <main class="analytics-container">
        <div class="page-header">
            <div class="page-header-content">
                <h1>Analytics - Gestão do Conhecimento</h1>
                <p>Estatísticas e métricas de uso da Gestão do Conhecimento</p>
            </div>
            <div class="page-header-actions">
                <a href="kb_v2.php" class="btn-back">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="analytics-stats" id="statsCards"></div>

        <!-- Grid de Analytics -->
        <div class="analytics-grid">
            <!-- Artigos Mais Vistos -->
            <div class="analytics-card">
                <div class="analytics-card-title">
                    <span class="material-icons">trending_up</span>
                    Artigos Mais Vistos
                </div>
                <div id="topArticles"></div>
            </div>

            <!-- Tags Trending -->
            <div class="analytics-card">
                <div class="analytics-card-title">
                    <span class="material-icons">local_offer</span>
                    Tags Mais Usadas
                </div>
                <div id="trendingTags"></div>
            </div>

            <!-- Artigos por Aplicação -->
            <div class="analytics-card">
                <div class="analytics-card-title">
                    <span class="material-icons">apps</span>
                    Artigos por Aplicação
                </div>
                <div id="articlesByApp"></div>
            </div>

            <!-- Artigos Melhor Avaliados -->
            <div class="analytics-card">
                <div class="analytics-card-title">
                    <span class="material-icons">thumb_up</span>
                    Melhor Avaliados
                </div>
                <div id="bestRated"></div>
            </div>
        </div>
    </main>

    <script src="includes/js/home.js"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        // Sidebar toggle
        document.querySelectorAll('.submenu-toggle').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                let item = btn.parentElement;
                item.classList.toggle('open');
            });
        });

        const btn = document.getElementById('sidebar-toggle');
        const icon = document.getElementById('sidebar-toggle-icon');
        const sidebar = document.querySelector('.sidebar');

        function updateBtnPosition() {
            if (sidebar && (sidebar.classList.contains('fixa') || sidebar.matches(':hover'))) {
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

        // Carregar Analytics
        fetch('includes/api/kb/analytics.php')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    renderAnalytics(data.data);
                } else {
                    showToast('Erro ao carregar analytics', 'error');
                }
            })
            .catch(err => {
                console.error('Erro:', err);
                showToast('Erro ao carregar analytics', 'error');
            });

        function renderAnalytics(analytics) {
            // Stats Cards
            const stats = analytics.stats;
            const statsHtml = `
                <div class="stat-card-analytics">
                    <div class="stat-card-analytics-header">
                        <div class="stat-card-analytics-icon" style="background: var(--custom-primary-soft, #dbeafe); color: var(--custom-primary, #2563eb);">
                            <span class="material-icons">article</span>
                        </div>
                    </div>
                    <div class="stat-card-analytics-value">${stats.total_articles}</div>
                    <div class="stat-card-analytics-label">Artigos Publicados</div>
                </div>
                <div class="stat-card-analytics">
                    <div class="stat-card-analytics-header">
                        <div class="stat-card-analytics-icon" style="background: #fed7aa; color: #ea580c;">
                            <span class="material-icons">visibility</span>
                        </div>
                    </div>
                    <div class="stat-card-analytics-value">${(stats.total_views || 0).toLocaleString('pt-BR')}</div>
                    <div class="stat-card-analytics-label">Visualizações Totais</div>
                </div>
                <div class="stat-card-analytics">
                    <div class="stat-card-analytics-header">
                        <div class="stat-card-analytics-icon" style="background: #d1fae5; color: #059669;">
                            <span class="material-icons">thumb_up</span>
                        </div>
                    </div>
                    <div class="stat-card-analytics-value">${stats.total_helpful || 0}</div>
                    <div class="stat-card-analytics-label">Feedbacks Positivos</div>
                </div>
                <div class="stat-card-analytics">
                    <div class="stat-card-analytics-header">
                        <div class="stat-card-analytics-icon" style="background: #fee2e2; color: #dc2626;">
                            <span class="material-icons">thumb_down</span>
                        </div>
                    </div>
                    <div class="stat-card-analytics-value">${stats.total_not_helpful || 0}</div>
                    <div class="stat-card-analytics-label">Feedbacks Negativos</div>
                </div>
                <div class="stat-card-analytics">
                    <div class="stat-card-analytics-header">
                        <div class="stat-card-analytics-icon" style="background: #e9d5ff; color: #9333ea;">
                            <span class="material-icons">people</span>
                        </div>
                    </div>
                    <div class="stat-card-analytics-value">${stats.total_users_voted || 0}</div>
                    <div class="stat-card-analytics-label">Usuários Avaliaram</div>
                </div>
            `;
            document.getElementById('statsCards').innerHTML = statsHtml;

            // Artigos Mais Vistos
            const topArticles = analytics.top_articles || [];
            if (topArticles.length > 0) {
                const topArticlesHtml = topArticles.map(art => `
                    <div class="article-item">
                        <div class="article-item-title">
                            <strong>${art.title}</strong><br>
                            <small style="color: var(--muted);">${art.application_name} > ${art.category_name}</small>
                        </div>
                        <div class="article-item-value">${art.views} views</div>
                    </div>
                `).join('');
                document.getElementById('topArticles').innerHTML = topArticlesHtml;
            } else {
                document.getElementById('topArticles').innerHTML = '<div class="empty-analytics">Nenhum artigo ainda</div>';
            }

            // Tags Trending
            const tags = analytics.trending_tags || [];
            if (tags.length > 0) {
                const tagsHtml = `
                    <div class="tag-cloud">
                        ${tags.map(tag => `
                            <div class="tag-cloud-item">
                                ${tag.name}
                                <span class="tag-cloud-count">${tag.usage_count}</span>
                            </div>
                        `).join('')}
                    </div>
                `;
                document.getElementById('trendingTags').innerHTML = tagsHtml;
            } else {
                document.getElementById('trendingTags').innerHTML = '<div class="empty-analytics">Nenhuma tag ainda</div>';
            }

            // Artigos por Aplicação
            const byApp = analytics.articles_by_application || [];
            if (byApp.length > 0) {
                const byAppHtml = byApp.map(app => `
                    <div class="article-item">
                        <div class="article-item-title">
                            <span class="material-icons" style="font-size: 16px; vertical-align: middle; color: ${app.color};">apps</span>
                            ${app.name}
                        </div>
                        <div class="article-item-value">${app.total_articles}</div>
                    </div>
                `).join('');
                document.getElementById('articlesByApp').innerHTML = byAppHtml;
            } else {
                document.getElementById('articlesByApp').innerHTML = '<div class="empty-analytics">Nenhuma aplicação ainda</div>';
            }

            // Melhor Avaliados
            const bestRated = analytics.best_rated_articles || [];
            if (bestRated.length > 0) {
                const bestRatedHtml = bestRated.map(art => `
                    <div class="article-item">
                        <div class="article-item-title">
                            ${art.title}
                            <div class="progress-bar">
                                <div class="progress-bar-fill" style="width: ${art.helpful_percentage}%"></div>
                            </div>
                        </div>
                        <div class="article-item-value">${art.helpful_percentage}%</div>
                    </div>
                `).join('');
                document.getElementById('bestRated').innerHTML = bestRatedHtml;
            } else {
                document.getElementById('bestRated').innerHTML = '<div class="empty-analytics">Nenhuma avaliação ainda</div>';
            }
        }
    });
    </script>

</body>
</html>


