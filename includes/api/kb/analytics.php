<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
security_require_manage_knowledge_base_json();

try {
    $database = new Database();
    $db = $database->getConnection();

    $analytics = [];

    // 1. Artigos mais vistos (top 10)
    $queryTopArticles = "SELECT a.id, a.title, a.views, a.helpful_yes, a.helpful_no,
                                c.name as category_name,
                                app.name as application_name
                         FROM kb_articles a
                         INNER JOIN kb_categories c ON a.category_id = c.id
                         INNER JOIN kb_applications app ON c.application_id = app.id
                         WHERE a.status = 'published'
                         ORDER BY a.views DESC
                         LIMIT 10";

    $stmt = $db->query($queryTopArticles);
    $analytics['top_articles'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Tags mais usadas (top 10)
    $queryTopTags = "SELECT id, name, slug, usage_count
                     FROM kb_tags
                     WHERE usage_count > 0
                     ORDER BY usage_count DESC
                     LIMIT 10";

    $stmt = $db->query($queryTopTags);
    $analytics['trending_tags'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Estatísticas gerais
    $queryStats = "SELECT
                    (SELECT COUNT(*) FROM kb_articles WHERE status = 'published') as total_articles,
                    (SELECT COUNT(*) FROM kb_articles WHERE status = 'draft') as total_drafts,
                    (SELECT COUNT(*) FROM kb_categories WHERE is_active = 1) as total_categories,
                    (SELECT COUNT(*) FROM kb_applications WHERE is_active = 1) as total_applications,
                    (SELECT SUM(views) FROM kb_articles) as total_views,
                    (SELECT SUM(helpful_yes) FROM kb_articles) as total_helpful,
                    (SELECT SUM(helpful_no) FROM kb_articles) as total_not_helpful,
                    (SELECT COUNT(DISTINCT user_id) FROM kb_feedback) as total_users_voted";

    $stmt = $db->query($queryStats);
    $analytics['stats'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // 4. Artigos por aplicação
    $queryByApp = "SELECT app.name, app.color, COUNT(a.id) as total_articles
                   FROM kb_applications app
                   LEFT JOIN kb_categories c ON app.id = c.application_id
                   LEFT JOIN kb_articles a ON c.id = a.category_id AND a.status = 'published'
                   WHERE app.is_active = 1
                   GROUP BY app.id, app.name, app.color
                   ORDER BY total_articles DESC";

    $stmt = $db->query($queryByApp);
    $analytics['articles_by_application'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 5. Feedback ratio (útil vs não útil)
    $queryFeedback = "SELECT
                        a.id,
                        a.title,
                        a.helpful_yes,
                        a.helpful_no,
                        ROUND((a.helpful_yes * 100.0) / NULLIF(a.helpful_yes + a.helpful_no, 0), 1) as helpful_percentage
                      FROM kb_articles a
                      WHERE a.status = 'published'
                        AND (a.helpful_yes + a.helpful_no) > 0
                      ORDER BY helpful_percentage DESC
                      LIMIT 10";

    $stmt = $db->query($queryFeedback);
    $analytics['best_rated_articles'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 6. Artigos recentes (últimos 7 dias)
    $queryRecent = "SELECT COUNT(*) as total
                    FROM kb_articles
                    WHERE status = 'published'
                      AND published_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";

    $stmt = $db->query($queryRecent);
    $analytics['recent_articles'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // 7. Crescimento de visualizações (últimos 30 dias - simulado por data de publicação)
    $queryGrowth = "SELECT
                        DATE(published_at) as date,
                        COUNT(*) as articles_published
                    FROM kb_articles
                    WHERE status = 'published'
                      AND published_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                    GROUP BY DATE(published_at)
                    ORDER BY date DESC";

    $stmt = $db->query($queryGrowth);
    $analytics['publication_timeline'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => $analytics
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("[analytics.php] Erro: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar analytics'
    ], JSON_UNESCAPED_UNICODE);
}
