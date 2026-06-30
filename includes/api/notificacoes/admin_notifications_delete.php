<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_announcements_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';

try {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        throw new Exception('ID inválido.');
    }

    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare("
        UPDATE admin_announcements
        SET deleted_at = NOW(), is_active = 0
        WHERE id = :id
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $id
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Aviso excluído com sucesso.'
    ]);

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
