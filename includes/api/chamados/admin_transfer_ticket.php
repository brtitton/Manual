<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';

security_require_manage_tickets_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

$db = new Database();
$conn = $db->getConnection();
ConfidentialTickets::ensureSchema($conn);

$ticket = filter_input(INPUT_POST, 'ticket_id', FILTER_VALIDATE_INT);
$tecnico = filter_input(INPUT_POST, 'tecnico_id', FILTER_VALIDATE_INT);

if (!$ticket || !$tecnico) {
    security_json(["success" => false, "message" => "Dados inválidos."], 400);
}

$stmtInfo = $conn->prepare("SELECT id, assunto, atendente_id FROM chamados WHERE id = :id LIMIT 1");
$stmtInfo->execute([":id" => $ticket]);
$ticketInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC) ?: [];

$confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $ticket);
if (empty($confidentialAccess['allowed'])) {
    security_json(["success" => false, "message" => $confidentialAccess['message']], 403);
}

$stmtTec = $conn->prepare("SELECT id, nome FROM usuarios WHERE id = :id LIMIT 1");
$stmtTec->execute([":id" => $tecnico]);
$tecnicoInfo = $stmtTec->fetch(PDO::FETCH_ASSOC) ?: [];

$stmt = $conn->prepare("UPDATE chamados SET atendente_id = :tec WHERE id = :id");
$stmt->execute([":tec" => $tecnico, ":id" => $ticket]);

audit_log($conn, 'ticket_assign', 'ticket', $ticket, 'Chamado atribuído para ' . ($tecnicoInfo['nome'] ?? 'técnico #' . $tecnico), ['atendente_anterior' => $ticketInfo['atendente_id'] ?? null, 'atendente_novo' => $tecnico]);

security_json(["success" => true]);
