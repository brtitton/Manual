<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/KnowledgeBase.php';
security_require_login_json();

try {
    $kb = new KnowledgeBase();
    $applications = $kb->getApplications();

    echo json_encode([
        'success' => true,
        'data' => $applications
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao listar aplicações KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar aplicações'
    ], JSON_UNESCAPED_UNICODE);
}
