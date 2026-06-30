<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/KnowledgeBase.php';
security_require_login_json();

try {
    $kb = new KnowledgeBase();

    $applicationId = $_GET['application_id'] ?? null;
    $flat = isset($_GET['flat']) && in_array((string)$_GET['flat'], ['1', 'true', 'sim'], true);

    // Converter string vazia em null
    $parentId = null;
    if (isset($_GET['parent_id']) && $_GET['parent_id'] !== '') {
        $parentId = (int)$_GET['parent_id'];
    }

    $categories = $kb->getCategories($applicationId, $parentId, $flat);

    echo json_encode([
        'success' => true,
        'data' => $categories
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao listar categorias KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar categorias'
    ], JSON_UNESCAPED_UNICODE);
}
