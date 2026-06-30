<?php
require_once __DIR__ . '/../../security.php';
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';

try {
    $notificationId = (int)($_POST['id'] ?? 0);
    $userId = (int)($_SESSION['user_id'] ?? 0);

    if ($notificationId <= 0 || $userId <= 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Dados inválidos.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $db = new Database();
    $conn = $db->getConnection();

    $sql = "
        UPDATE notifications
        SET deleted_at = NOW()
        WHERE id = :id
          AND user_id = :user_id
          AND deleted_at IS NULL
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':id' => $notificationId,
        ':user_id' => $userId
    ]);

    if ($stmt->rowCount() > 0) {
        echo json_encode([
            'success' => true,
            'message' => 'Notificação excluída com sucesso.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Notificação não encontrada ou já excluída.'
        ], JSON_UNESCAPED_UNICODE);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno ao excluir notificação.'
    ], JSON_UNESCAPED_UNICODE);
}
