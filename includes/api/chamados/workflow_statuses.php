<?php
/**
 * API: Retorna os status disponíveis para um chamado e role do usuário.
 * GET ?ticket_id=X  — retorna transições possíveis do chamado atual
 * GET               — retorna todos os status ativos
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/WorkflowEngine.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_json();
header('Content-Type: application/json; charset=utf-8');

$db   = new Database();
$conn = $db->getConnection();

try {
    WorkflowEngine::ensureSchema($conn);
} catch (Throwable $e) {
    error_log('[workflow_statuses] ensureSchema: ' . $e->getMessage());
}

$userId   = (int)($_SESSION['user_id'] ?? 0);
$ticketId = (int)($_GET['ticket_id'] ?? 0);

$stUser = $conn->prepare("SELECT nivel, cargo FROM usuarios WHERE id = ? LIMIT 1");
$stUser->execute(array($userId));
$userRow = $stUser->fetch(PDO::FETCH_ASSOC) ?: array();
$role    = WorkflowEngine::resolveRole($userRow['nivel'] ?? '', $userRow['cargo'] ?? '');

if ($ticketId > 0) {
    // Transições disponíveis a partir do status atual do chamado
    $stTicket = $conn->prepare("SELECT status FROM chamados WHERE id = ? LIMIT 1");
    $stTicket->execute(array($ticketId));
    $ticket = $stTicket->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        http_response_code(404);
        echo json_encode(array('success' => false, 'message' => 'Chamado não encontrado.'), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $currentSlug  = WorkflowEngine::normalizeSlug($ticket['status']);
    $currentRow   = WorkflowEngine::getBySlug($conn, $currentSlug);
    $transitions  = WorkflowEngine::availableTransitions($conn, $currentSlug, $role);

    echo json_encode(array(
        'success'     => true,
        'current'     => array(
            'slug'  => $currentSlug,
            'name'  => $currentRow ? $currentRow['name']  : strtoupper($currentSlug),
            'color' => $currentRow ? $currentRow['color'] : '#6c757d',
            'icon'  => $currentRow ? $currentRow['icon']  : 'radio_button_unchecked',
        ),
        'transitions' => $transitions,
        'role'        => $role,
    ), JSON_UNESCAPED_UNICODE);
} else {
    // Todos os status ativos
    $all = WorkflowEngine::allStatuses($conn);
    echo json_encode(array(
        'success'  => true,
        'statuses' => $all,
        'role'     => $role,
    ), JSON_UNESCAPED_UNICODE);
}
