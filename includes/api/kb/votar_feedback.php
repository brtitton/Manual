<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/KnowledgeBase.php';
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

try {
    // Validar dados
    $articleId = $_POST['article_id'] ?? null;
    $vote = $_POST['vote'] ?? null;

    if (!$articleId || !in_array($vote, ['yes', 'no'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Dados inválidos'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $kb = new KnowledgeBase();
    $success = $kb->voteFeedback($articleId, $_SESSION['user_id'] ?? 0, $vote);

    if ($success) {
        echo json_encode([
            'success' => true,
            'message' => 'Obrigado pelo seu feedback!'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Erro ao registrar feedback'
        ], JSON_UNESCAPED_UNICODE);
    }

} catch (Exception $e) {
    error_log("Erro ao votar feedback KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao processar voto'
    ], JSON_UNESCAPED_UNICODE);
}
