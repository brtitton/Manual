<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/EmailLog.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_start_session();
security_require_login_json();

$nivel = $_SESSION['user_level'] ?? 'usuario';
if (!Permissions::isAdmin($nivel)) {
    security_json(['success' => false, 'message' => 'Sem permissão.'], 403);
}

header('Content-Type: application/json; charset=UTF-8');

$action = $_GET['action'] ?? $_POST['action'] ?? 'tail';

if ($action === 'tail') {
    $n      = max(1, min(500, (int)($_GET['n'] ?? 100)));
    $event  = trim((string)($_GET['event'] ?? ''));
    $stage  = trim((string)($_GET['stage'] ?? ''));
    $q      = trim((string)($_GET['q'] ?? ''));

    $rows = EmailLog::tail($n, ['event' => $event, 'stage' => $stage, 'q' => $q]);
    echo json_encode([
        'success' => true,
        'count'   => count($rows),
        'rows'    => $rows,
        'stats'   => EmailLog::stats24h(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'clear') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        security_json(['success' => false, 'message' => 'Método não permitido.'], 405);
    }
    if (!security_validate_csrf($_POST['csrf_token'] ?? null)) {
        security_json(['success' => false, 'message' => 'CSRF inválido.'], 403);
    }
    $ok = EmailLog::clear();
    echo json_encode(['success' => $ok, 'message' => $ok ? 'Log limpo.' : 'Falha ao limpar.']);
    exit;
}

security_json(['success' => false, 'message' => 'Ação desconhecida.'], 400);
