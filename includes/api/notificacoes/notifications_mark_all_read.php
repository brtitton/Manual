<?php
require_once __DIR__ . '/../../security.php';
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';

try {
    $db = new Database();
    $conn = $db->getConnection();

    $userId = (int)($_SESSION['user_id'] ?? 0);

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = :user_id
        AND is_read = 0
    ");

    $stmt->execute([
        ':user_id' => $userId
    ]);

    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
}
