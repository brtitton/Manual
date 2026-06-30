<?php
/**
 * API — Lista importações de e-mail → chamado (painel admin)
 * GET ?page=1&per_page=25&status=
 */
require_once __DIR__ . '/../../security.php';
security_require_login_json();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

header('Content-Type: application/json; charset=UTF-8');

$userNivel = $_SESSION['user_level'] ?? 'usuario';
if (!Permissions::isAdminLevel($userNivel)) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'message' => 'Acesso negado.'));
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

$page    = max(1, (int)($_GET['page']     ?? 1));
$perPage = min(100, max(10, (int)($_GET['per_page'] ?? 25)));
$status  = trim($_GET['status'] ?? '');
$offset  = ($page - 1) * $perPage;

$allowedStatus = ['created', 'pending', 'processed', 'success', 'failed', 'error', 'ignored', 'skipped'];
if ($status !== '' && !in_array($status, $allowedStatus, true)) {
    $status = '';
}

// Verifica se a tabela existe
try {
    $conn->query("SELECT 1 FROM email_ticket_imports LIMIT 1");
} catch (Throwable $e) {
    echo json_encode(array('success' => true, 'imports' => array(), 'total' => 0, 'page' => 1));
    exit;
}

$where  = '';
$params = [];
if ($status !== '') {
    $where  = 'WHERE ei.status = :status';
    $params[':status'] = $status;
}

try {
    $countSt = $conn->prepare("SELECT COUNT(*) FROM email_ticket_imports ei $where");
    $countSt->execute($params);
    $total   = (int)$countSt->fetchColumn();

    $st = $conn->prepare("
        SELECT ei.*,
               c.assunto AS chamado_assunto,
               c.status  AS chamado_status
        FROM email_ticket_imports ei
        LEFT JOIN chamados c ON c.id = ei.chamado_id
        $where
        ORDER BY ei.processed_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $st->bindValue($k, $v);
    }
    $st->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $st->bindValue(':offset', $offset, PDO::PARAM_INT);
    $st->execute();
    $imports = $st->fetchAll(PDO::FETCH_ASSOC);

    // Estatísticas rápidas
    $stats = array();
    $stStats = $conn->query("
        SELECT status, COUNT(*) AS cnt
        FROM email_ticket_imports
        GROUP BY status
    ");
    foreach ($stStats->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $stats[$r['status']] = (int)$r['cnt'];
    }

    // Configurações do endpoint
    $cfg = AppSettings::getMany($conn, array('email_ticket_enabled', 'email_ticket_token'), array(
        'email_ticket_enabled' => '0',
        'email_ticket_token'   => '',
    ));

    // Token do arquivo de config (fallback)
    $fileToken = '';
    $n8nCfg = array();
    $cfgPath = __DIR__ . '/../../config/n8n_config.php';
    if (is_file($cfgPath)) {
        $n8nCfg   = (array)(require $cfgPath);
        $fileToken = (string)($n8nCfg['api_token'] ?? '');
    }

    $activeToken = $cfg['email_ticket_token'] !== '' ? $cfg['email_ticket_token'] : $fileToken;
    $enabled     = $cfg['email_ticket_enabled'] === '1' || !empty($n8nCfg['enabled']);

    echo json_encode(array(
        'success'  => true,
        'imports'  => $imports,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage,
        'stats'    => $stats,
        'config'   => array(
            'enabled'      => $enabled,
            'token_set'    => $activeToken !== '',
            'token_preview'=> $activeToken !== '' ? substr($activeToken, 0, 8) . '...' : '',
            'endpoint_url' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
                              . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                              . app_base_path() . '/includes/api/n8n/n8n_email_tickets.php',
        ),
    ));
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'message' => $e->getMessage()));
}
