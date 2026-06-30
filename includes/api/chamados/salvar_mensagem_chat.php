<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';

security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

$ticketId = filter_input(INPUT_POST, 'chamado_id', FILTER_VALIDATE_INT);
$mensagem = trim($_POST['mensagematualizacao'] ?? '');
$usuario = $_SESSION['user_name'] ?? $_SESSION['usuario'] ?? $_SESSION['username'] ?? 'Usuário';

if (!$ticketId) {
    security_json(['success' => false, 'message' => 'chamado_id está vazio'], 400);
}

if (!$mensagem) {
    security_json(['success' => false, 'message' => 'mensagem está vazia após trim'], 400);
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    ConfidentialTickets::ensureSchema($conn);

    if (!security_user_can_access_ticket($conn, (int)$ticketId)) {
        security_json(['success' => false, 'message' => 'Chamado não autorizado'], 403);
    }

    $stmtTicket = $conn->prepare("SELECT id, usuario_id, is_confidential FROM chamados WHERE id = ? LIMIT 1");
    $stmtTicket->execute([(int)$ticketId]);
    $ticket = $stmtTicket->fetch(PDO::FETCH_ASSOC);
    if (!$ticket || !ConfidentialTickets::currentUserCanViewTicket($conn, $ticket)) {
        security_json(['success' => false, 'message' => 'Chamado sigiloso restrito a usuários autorizados'], 403);
    }

    $stmt = $conn->prepare("INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, data) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$ticketId, $usuario, $mensagem]);
    security_json(['success' => true]);
} catch (Exception $e) {
    error_log('Erro ao salvar mensagem do chamado: ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro ao salvar mensagem'], 500);
}
