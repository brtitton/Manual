<?php
/**
 * API: Lista notificações do usuário logado.
 * GET ?page=1&per_page=20&unread_only=1
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_login_json();
header('Content-Type: application/json; charset=utf-8');

$db   = new Database();
$conn = $db->getConnection();

 $userId    = (int)($_SESSION['user_id'] ?? 0);
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = min(50, max(5, (int)($_GET['per_page'] ?? 20)));
$unreadOnly= (int)($_GET['unread_only'] ?? 0) === 1;
$offset    = ($page - 1) * $perPage;

$where = "n.user_id = :user_id AND n.deleted_at IS NULL";
$params = [':user_id' => $userId];

if ($unreadOnly) {
    $where .= " AND n.is_read = 0";
}

try {
    $stCount = $conn->prepare("SELECT COUNT(*) FROM notifications n WHERE $where");
    foreach ($params as $k => $v) {
        $stCount->bindValue($k, $v);
    }
    $stCount->execute();
    $total = (int)$stCount->fetchColumn();

    $st = $conn->prepare("
        SELECT n.id, n.ticket_id, n.title, n.message, n.type,
               n.status, n.is_read, n.created_at,
               c.assunto AS ticket_assunto, c.status AS ticket_status
        FROM notifications n
        LEFT JOIN chamados c ON c.id = n.ticket_id
        WHERE $where
        ORDER BY n.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $st->bindValue($k, $v);
    }
    $st->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $st->bindValue(':offset', $offset, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $unreadCount = 0;
    $stUnread = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND deleted_at IS NULL");
    $stUnread->execute(array($userId));
    $unreadCount = (int)$stUnread->fetchColumn();

    echo json_encode(array(
        'success'       => true,
        'notifications' => $rows,
        'total'         => $total,
        'page'          => $page,
        'per_page'      => $perPage,
        'unread_count'  => $unreadCount,
        'has_more'      => ($offset + $perPage) < $total,
    ), JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('[notificacoes/listar] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(array('success' => false, 'message' => 'Erro interno.'), JSON_UNESCAPED_UNICODE);
}
