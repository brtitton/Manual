<?php
// Handler para ações dos chamados
require_once __DIR__ . '/../security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/ConfidentialTickets.php';
require_once __DIR__ . '/../classes/Permissions.php';

security_require_login_json();
security_require_post_json();
header('Content-Type: application/json; charset=utf-8');

$db = new Database();
$conn = $db->getConnection();
ConfidentialTickets::ensureSchema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'assign_ticket':
            assignTicket($conn);
            break;

        case 'complete_ticket':
            completeTicket($conn);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Ação não reconhecida']);
            break;
    }
}

/**
 * Verifica se o usuário logado pode atender/concluir chamados
 */
function canManageTickets(): bool
{
    return Permissions::canManageTickets();
}

function assignTicket(PDO $conn): void
{
    if (!canManageTickets()) {
        echo json_encode(['success' => false, 'message' => 'Sem permissão para atribuir chamados']);
        return;
    }

    $ticketId = (int)($_POST['chamado_id'] ?? 0);
    $attendantId = (int)($_POST['attendant_id'] ?? 0);

    if ($ticketId <= 0 || $attendantId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Dados incompletos']);
        return;
    }

    try {
        $confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $ticketId);
        if (empty($confidentialAccess['allowed'])) {
            echo json_encode(['success' => false, 'message' => $confidentialAccess['message']]);
            return;
        }

        // Verificar se o atendente existe e tem nível adequado
        $stmt = $conn->prepare("
            SELECT id, nome, nivel
            FROM usuarios
            WHERE id = ?
              AND LOWER(COALESCE(nivel, '')) IN ('admin', 'desenvolvedor', 'developer', 'dev', 'técnico', 'tecnico')
            LIMIT 1
        ");
        $stmt->execute([$attendantId]);
        $attendant = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$attendant) {
            echo json_encode(['success' => false, 'message' => 'Atendente inválido']);
            return;
        }

        // Atualizar o chamado
        $stmt = $conn->prepare("
            UPDATE chamados
            SET atendente_id = ?,
                status = 'EM ANDAMENTO',
                updated_at = NOW()
            WHERE id = ?
        ");

        $result = $stmt->execute([$attendantId, $ticketId]);

        if ($result) {
            // Registrar log da ação
            $stmt = $conn->prepare("
                INSERT INTO ticket_logs (chamado_id, user_id, action, description, data_criacao)
                VALUES (?, ?, 'ASSIGNED', ?, NOW())
            ");
            $stmt->execute([
                $ticketId,
                $_SESSION['user_id'],
                'Chamado atribuído para ' . ($attendant['nome'] ?? 'Atendente')
            ]);

            echo json_encode(['success' => true, 'message' => 'Chamado atribuído com sucesso']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Erro ao atribuir chamado']);
        }
    } catch (PDOException $e) {
        error_log("Erro ao atribuir chamado: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Erro interno do servidor']);
    }
}

function completeTicket(PDO $conn): void
{
    if (!canManageTickets()) {
        echo json_encode(['success' => false, 'message' => 'Sem permissão para concluir chamados']);
        return;
    }

    $ticketId = (int)($_POST['chamado_id'] ?? 0);
    $loggedUserId = (int)($_SESSION['user_id'] ?? 0);

    if ($ticketId <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID do chamado não fornecido']);
        return;
    }

    if ($loggedUserId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Usuário inválido']);
        return;
    }

    try {
        $confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $ticketId);
        if (empty($confidentialAccess['allowed'])) {
            echo json_encode(['success' => false, 'message' => $confidentialAccess['message']]);
            return;
        }

        // Atualizar o status do chamado
        $stmt = $conn->prepare("
            UPDATE chamados
            SET status = 'RESOLVIDO',
                completed_at = NOW(),
                atendente_id = ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $result = $stmt->execute([$loggedUserId, $ticketId]);

        if ($result) {
            // Registrar log da ação
            $stmt = $conn->prepare("
                INSERT INTO ticket_logs (chamado_id, user_id, action, description, data_criacao)
                VALUES (?, ?, 'COMPLETED', 'Chamado marcado como resolvido', NOW())
            ");
            $stmt->execute([$ticketId, $loggedUserId]);

            echo json_encode(['success' => true, 'message' => 'Chamado concluído com sucesso']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Erro ao concluir chamado']);
        }
    } catch (PDOException $e) {
        error_log("Erro ao concluir chamado: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Erro interno do servidor']);
    }
}
?>
