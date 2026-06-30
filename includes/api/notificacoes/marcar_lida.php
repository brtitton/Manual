<?php
/**
 * API: Marca notificação(ões) como lida(s).
 * POST: csrf_token, id (int ou "all")
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
header('Content-Type: application/json; charset=utf-8');

$db   = new Database();
$conn = $db->getConnection();

$userId = (int)($_SESSION['user_id'] ?? 0);
$id     = $_POST['id'] ?? 'all';

try {
    if ($id === 'all') {
        $st = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0 AND deleted_at IS NULL");
        $st->execute(array($userId));
        $affected = $st->rowCount();
    } else {
        $notifId = (int)$id;
        if ($notifId <= 0) {
            http_response_code(400);
            echo json_encode(array('success' => false, 'message' => 'ID inválido.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $st = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND deleted_at IS NULL");
        $st->execute(array($notifId, $userId));
        $affected = $st->rowCount();
    }

    $stUnread = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND deleted_at IS NULL");
    $stUnread->execute(array($userId));
    $unreadCount = (int)$stUnread->fetchColumn();

    echo json_encode(array(
        'success'      => true,
        'affected'     => $affected,
        'unread_count' => $unreadCount,
    ), JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('[notificacoes/marcar_lida] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(array('success' => false, 'message' => 'Erro interno.'), JSON_UNESCAPED_UNICODE);
}
