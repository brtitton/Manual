<?php
/**
 * API: Retorna apenas o contador de notificações não lidas.
 * GET — chamado a cada X segundos pelo polling da navbar.
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_login_json();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store');

$db   = new Database();
$conn = $db->getConnection();

$userId = (int)($_SESSION['user_id'] ?? 0);

try {
    $st = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND deleted_at IS NULL");
    $st->execute(array($userId));
    $count = (int)$st->fetchColumn();

    echo json_encode(array('success' => true, 'count' => $count), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(array('success' => false, 'count' => 0), JSON_UNESCAPED_UNICODE);
}
