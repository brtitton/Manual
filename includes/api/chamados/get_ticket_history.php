<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_login_json();

$ticketId = (int)($_GET['ticket_id'] ?? 0);

if ($ticketId <= 0) {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!security_user_can_access_ticket($conn, $ticketId)) {
        security_json([], 403);
    }

    $stmt = $conn->prepare("
        SELECT autor, mensagem, data
        FROM atualizacoes_chamado
        WHERE chamado_id = ?
        ORDER BY data ASC
    ");
    $stmt->execute([$ticketId]);

    security_json($stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (Throwable $e) {
    error_log('Erro ao buscar histórico do chamado: ' . $e->getMessage());
    security_json([]);
}
