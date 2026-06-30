<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/IpBlacklist.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_start_session();
security_require_login_json();

$nivel = $_SESSION['user_level'] ?? 'usuario';
if (!Permissions::isAdmin($nivel)) {
    security_json(['success' => false, 'message' => 'Sem permissão.'], 403);
}

header('Content-Type: application/json; charset=UTF-8');
$conn = (new Database())->getConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list') {
    $status = trim((string)($_GET['status'] ?? 'active')); // active|expired|unblocked|all
    $rows = IpBlacklist::listAll($conn, $status === 'all' ? 'all' : $status, 200);

    // Settings ajustáveis (defaults coerentes com a classe)
    $maxFailures = (int)AppSettings::get($conn, 'ip_blacklist_max_failures', '5');
    $windowMin   = (int)AppSettings::get($conn, 'ip_blacklist_window_minutes', '15');

    echo json_encode([
        'success'      => true,
        'rows'         => $rows,
        'count'        => count($rows),
        'settings'     => [
            'max_failures'   => $maxFailures,
            'window_minutes' => $windowMin,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ─── ESCRITA: exige POST + CSRF ───
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    security_json(['success' => false, 'message' => 'Método não permitido.'], 405);
}
if (!security_validate_csrf($_POST['csrf_token'] ?? null)) {
    security_json(['success' => false, 'message' => 'CSRF inválido.'], 403);
}

if ($action === 'add') {
    $ip      = trim((string)($_POST['ip'] ?? ''));
    $reason  = trim((string)($_POST['reason'] ?? '')) ?: 'Manual';
    $expires = trim((string)($_POST['expires_at'] ?? '')) ?: null;
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
        security_json(['success' => false, 'message' => 'IP inválido.'], 400);
    }
    $ok = IpBlacklist::block($conn, $ip, $reason, 'manual', $expires, (int)($_SESSION['user_id'] ?? 0));
    echo json_encode(['success' => $ok, 'message' => $ok ? 'IP bloqueado.' : 'Erro ao bloquear.']);
    exit;
}

if ($action === 'unblock') {
    $ip = trim((string)($_POST['ip'] ?? ''));
    if ($ip === '') { security_json(['success' => false, 'message' => 'IP inválido.'], 400); }
    $ok = IpBlacklist::unblock($conn, $ip, (int)($_SESSION['user_id'] ?? 0));
    echo json_encode(['success' => $ok, 'message' => $ok ? 'IP desbloqueado.' : 'Erro ao desbloquear.']);
    exit;
}

if ($action === 'remove') {
    $ip = trim((string)($_POST['ip'] ?? ''));
    if ($ip === '') { security_json(['success' => false, 'message' => 'IP inválido.'], 400); }
    $ok = IpBlacklist::remove($conn, $ip);
    echo json_encode(['success' => $ok, 'message' => $ok ? 'Registro removido.' : 'Não havia registro para remover.']);
    exit;
}

if ($action === 'save_settings') {
    $max = max(2, (int)($_POST['max_failures']   ?? 5));
    $win = max(1, (int)($_POST['window_minutes'] ?? 15));
    AppSettings::setMany($conn, [
        'ip_blacklist_max_failures'   => (string)$max,
        'ip_blacklist_window_minutes' => (string)$win,
    ]);
    echo json_encode(['success' => true, 'message' => 'Configurações salvas.']);
    exit;
}

security_json(['success' => false, 'message' => 'Ação desconhecida.'], 400);
