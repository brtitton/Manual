<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/KnowledgeBase.php';
security_require_login_json();

try {
    $articleId = $_GET['id'] ?? null;
    $includeAllStatus = isset($_GET['include_all_status']) || isset($_GET['admin']); // Para modo admin

    if ($includeAllStatus) {
        security_require_manage_knowledge_base_json();
    }

    if (!$articleId) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'ID do artigo não informado'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $kb = new KnowledgeBase();

    // Incrementar views apenas se não for modo admin/edição
    if (!$includeAllStatus) {
        $kb->incrementViews($articleId);
    }

    // Obter artigo (incluindo drafts se for modo admin)
    $article = $kb->getArticle($articleId, $includeAllStatus);

    if (!$article) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Artigo não encontrado'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Obter tags
    $article['tags'] = $kb->getArticleTags($articleId);

    // Obter anexos
    $article['attachments'] = $kb->getAttachments($articleId);

    // Obter breadcrumb
    $article['breadcrumb'] = $kb->getCategoryBreadcrumb($article['category_id']);

    echo json_encode([
        'success' => true,
        'data' => $article
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao visualizar artigo KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar artigo'
    ], JSON_UNESCAPED_UNICODE);
}
