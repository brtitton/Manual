<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/audit.php';

security_start_session();
$timeoutLogout = isset($_GET['timeout']) && (string)$_GET['timeout'] === '1';
try {
    if (security_is_logged_in()) {
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn) {
            audit_log(
                $conn,
                $timeoutLogout ? 'logout_timeout' : 'logout',
                'auth',
                $_SESSION['user_id'] ?? null,
                $timeoutLogout ? 'Logout automatico por inatividade.' : 'Logout realizado.'
            );
        }
    }
} catch (Throwable $e) {
    error_log('[AUDIT] Falha ao registrar logout: ' . $e->getMessage());
}
security_session_destroy_current();

// Cookie de curta duração para mostrar o aviso de timeout apenas uma vez na tela de login.
if ($timeoutLogout) {
    security_set_timeout_notice_cookie();
}

header('Location: index.php');
exit;
