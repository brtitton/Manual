<?php
require_once __DIR__ . '/../../security.php';
security_require_login_json();

require_once __DIR__ . '/../../config/database.php';

try {
    $db = new Database();
    $conn = $db->getConnection();

    $userId = (int)($_SESSION['user_id'] ?? 0);
    $isAdmin = security_is_admin();

    if ($userId <= 0) {
        throw new Exception('Usuário inválido.');
    }

    /* =========================================
       1. COUNT DAS NOTIFICAÇÕES NORMAIS
    ========================================= */
    $stmtNotifications = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM notifications
        WHERE user_id = :user_id
          AND is_read = 0
          AND deleted_at IS NULL
    ");
    $stmtNotifications->execute([
        ':user_id' => $userId
    ]);
    $notificationsCount = (int)$stmtNotifications->fetchColumn();

    /* =========================================
       2. COUNT DOS AVISOS DO ADMIN NÃO LIDOS
    ========================================= */
    $stmtAnnouncements = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM admin_announcements a
        LEFT JOIN admin_announcement_reads ar
            ON ar.announcement_id = a.id
           AND ar.user_id = :read_user
        WHERE a.deleted_at IS NULL
          AND a.is_active = 1
          AND ar.id IS NULL
          AND (
                a.target_type = 'all'
                OR (a.target_type = 'admins' AND :is_admin = 1)
                OR (a.target_type = 'user' AND a.target_user_id = :target_user)
          )
    ");
    $stmtAnnouncements->execute([
        ':read_user' => $userId,
        ':target_user' => $userId,
        ':is_admin' => $isAdmin ? 1 : 0
    ]);
    $announcementsCount = (int)$stmtAnnouncements->fetchColumn();

    $totalUnread = $notificationsCount + $announcementsCount;

    echo json_encode([
        'ok' => true,
        'unread' => $totalUnread
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log("[notifications_unread_count.php] Erro ao contar notificações: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Erro interno ao contar notificações.'
    ], JSON_UNESCAPED_UNICODE);
}
