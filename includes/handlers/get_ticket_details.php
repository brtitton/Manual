<?php
// Handler para buscar detalhes de um chamado específico
require_once __DIR__ . '/../security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/ConfidentialTickets.php';

security_require_login_json();

$ticketId = $_GET['id'] ?? '';

if (empty($ticketId)) {
    echo json_encode(['success' => false, 'message' => 'ID do chamado não fornecido']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
ConfidentialTickets::ensureSchema($conn);

try {
    $stmt = $conn->prepare("
        SELECT 
            c.*,
            u.nome as solicitante_nome,
            u.foto as solicitante_foto,
            u.email as solicitante_email,
            a.nome as atendente_nome,
            CASE 
                WHEN c.status IS NULL OR c.status = '' THEN 'AGUARDANDO'
                ELSE c.status 
            END as situacao_atual
        FROM chamados c
        LEFT JOIN usuarios u ON c.usuario_id = u.id
        LEFT JOIN usuarios a ON c.atendente_id = a.id
        WHERE c.id = ?
    ");
    
    $stmt->execute([$ticketId]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($ticket) {
        if (!Permissions::canManageTickets() && !security_user_can_access_ticket($conn, (int)$ticketId)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Chamado restrito ao solicitante ou equipe autorizada']);
            exit;
        }
        if (!ConfidentialTickets::currentUserCanViewTicket($conn, $ticket)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Chamado sigiloso restrito a usuários autorizados']);
            exit;
        }
        echo json_encode(['success' => true, 'data' => $ticket]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Chamado não encontrado']);
    }
    
} catch (PDOException $e) {
    error_log("Erro ao buscar detalhes do chamado: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro interno do servidor']);
}
?>
