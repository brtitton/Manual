<?php
require_once __DIR__ . '/../../security.php';
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método inválido.');
    }

    $userId = (int)($_SESSION['user_id'] ?? 0);
    $isAdmin = security_is_admin();

    if ($userId <= 0) {
        throw new Exception('Usuário inválido.');
    }

    $db = new Database();
    $conn = $db->getConnection();

    $sql = "
        INSERT IGNORE INTO admin_announcement_reads (announcement_id, user_id, read_at)
        SELECT a.id, :user_id, NOW()
        FROM admin_announcements a
        WHERE a.deleted_at IS NULL
          AND a.is_active = 1
          AND (
                a.target_type = 'all'
                OR (a.target_type = 'admins' AND :is_admin = 1)
                OR (a.target_type = 'user' AND a.target_user_id = :target_user_id)
          )
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId,
        ':target_user_id' => $userId,
        ':is_admin' => $isAdmin ? 1 : 0
    ]);

    echo json_encode([
        'success' => true
    ]);

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
