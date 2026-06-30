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

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    security_json(["success" => false, "message" => "ID inválido."], 400);
}

$stmtInfo = $conn->prepare("SELECT id, usuario_id, is_confidential, assunto, solicitante, status FROM chamados WHERE id = :id LIMIT 1");
$stmtInfo->execute([":id" => $id]);
$ticketInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC) ?: [];

$confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $id);
if (empty($confidentialAccess['allowed'])) {
    security_json(["success" => false, "message" => $confidentialAccess['message']], 403);
}

$stmt = $conn->prepare("DELETE FROM chamados WHERE id = :id");
$stmt->execute([":id" => $id]);

audit_log($conn, 'ticket_delete', 'ticket', $id, 'Chamado excluído: ' . ($ticketInfo['assunto'] ?? ''), ['status' => $ticketInfo['status'] ?? '', 'solicitante' => $ticketInfo['solicitante'] ?? '']);

security_json(["success" => true]);
