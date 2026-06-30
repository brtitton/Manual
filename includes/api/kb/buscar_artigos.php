<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/KnowledgeBase.php';
security_require_login_json();

try {
    $kb = new KnowledgeBase();

    $filters = [
        'category_id' => $_GET['category_id'] ?? null,
        'application_id' => $_GET['application_id'] ?? null,
        'tag_id' => $_GET['tag_id'] ?? null,
        'search' => $_GET['search'] ?? null,
        'featured' => isset($_GET['featured']) ? (bool)$_GET['featured'] : false,
        'limit' => isset($_GET['limit']) ? (int)$_GET['limit'] : null,
        'include_all_status' => isset($_GET['include_all_status']) ? (bool)$_GET['include_all_status'] : false
    ];

    if (!empty($filters['include_all_status'])) {
        security_require_manage_knowledge_base_json();
    }

    // Remover valores vazios (mas manter include_all_status mesmo que false)
    $filters = array_filter($filters, function($v, $k) {
        if ($k === 'include_all_status') return true; // Sempre incluir
        return $v !== null && $v !== false;
    }, ARRAY_FILTER_USE_BOTH);

    $articles = $kb->searchArticles($filters);

    echo json_encode([
        'success' => true,
        'data' => $articles,
        'count' => count($articles)
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao buscar artigos KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao buscar artigos'
    ], JSON_UNESCAPED_UNICODE);
}
