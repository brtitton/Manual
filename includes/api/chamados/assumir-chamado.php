<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
header('Content-Type: application/json; charset=utf-8');

function salvarOuAtualizarNotificacao(
    PDO $conn,
    int $userId,
    int $ticketId,
    string $title,
    string $message,
    string $type = 'ticket'
): void {
    $st = $conn->prepare("
        SELECT id
        FROM notifications
        WHERE user_id = ?
          AND ticket_id = ?
          AND deleted_at IS NULL
        ORDER BY id DESC
        LIMIT 1
    ");
    $st->execute([$userId, $ticketId]);
    $notif = $st->fetch(PDO::FETCH_ASSOC);

    if ($notif) {
        $up = $conn->prepare("
            UPDATE notifications
            SET title = ?,
                message = ?,
                type = ?,
                is_read = 0,
                created_at = NOW()
            WHERE id = ?
        ");
        $up->execute([
            $title,
            $message,
            $type,
            (int)$notif['id']
        ]);
    } else {
        $ins = $conn->prepare("
            INSERT INTO notifications (user_id, ticket_id, title, message, type, is_read, created_at)
            VALUES (?, ?, ?, ?, ?, 0, NOW())
        ");
        $ins->execute([
            $userId,
            $ticketId,
            $title,
            $message,
            $type
        ]);
    }
}

function registrarHistoricoSistema(
    PDO $conn,
    int $ticketId,
    string $mensagem
): void {
    $st = $conn->prepare("
        INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
        VALUES (?, 'Sistema', ?, NULL, NOW())
    ");
    $st->execute([$ticketId, $mensagem]);
}

$user_id    = (int)($_SESSION['user_id'] ?? 0);
$user_level = Permissions::currentLevel();

if (!Permissions::canManageTicketsFor($user_level, Permissions::currentCargo())) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sem permissão para assumir chamados.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$idChamado = (int)($_POST['id'] ?? 0);
if ($idChamado <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    ConfidentialTickets::ensureSchema($conn);

    $confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $idChamado);
    if (empty($confidentialAccess['allowed'])) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => $confidentialAccess['message']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $up = $conn->prepare("
        UPDATE chamados
        SET atendente_id = ?, status = 'atendimento'
        WHERE id = ? AND (atendente_id IS NULL OR atendente_id = 0)
    ");
    $up->execute([$user_id, $idChamado]);

    if ($up->rowCount() === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Já foi assumido por outra pessoa.'
        ]);
        exit;
    }

    $st = $conn->prepare("
        SELECT nome, email, foto
        FROM usuarios
        WHERE id = ?
        LIMIT 1
    ");
    $st->execute([$user_id]);
    $u = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $stChamado = $conn->prepare("
        SELECT id, usuario_id, assunto
        FROM chamados
        WHERE id = ?
        LIMIT 1
    ");
    $stChamado->execute([$idChamado]);
    $chamado = $stChamado->fetch(PDO::FETCH_ASSOC);

    if ($chamado) {
        $usuarioDonoChamado = (int)($chamado['usuario_id'] ?? 0);
        $assuntoChamado = trim((string)($chamado['assunto'] ?? 'Sem assunto'));
        $nomeTecnico = !empty($u['nome']) ? $u['nome'] : ($_SESSION['user_name'] ?? 'Atendente');

        $mensagemHistorico = "O técnico {$nomeTecnico} assumiu o chamado.";

        registrarHistoricoSistema($conn, $idChamado, $mensagemHistorico);

        if ($usuarioDonoChamado > 0 && $usuarioDonoChamado !== $user_id) {
            $titulo = 'Chamado assumido';
            $mensagem = "O técnico {$nomeTecnico} assumiu seu chamado: {$assuntoChamado}";

            salvarOuAtualizarNotificacao(
                $conn,
                $usuarioDonoChamado,
                $idChamado,
                $titulo,
                $mensagem,
                'ticket'
            );
        }
    }

    echo json_encode([
        'success' => true,
        'ticketId' => $idChamado,
        'responsavel' => [
            'nome'  => (!empty($u['nome']) ? $u['nome'] : ($_SESSION['user_name'] ?? 'Atendente')),
            'email' => (!empty($u['email']) ? $u['email'] : ($_SESSION['user_email'] ?? '')),
            'foto'  => (!empty($u['foto']) ? $u['foto'] : 'includes/logos/profile-img.png'),
        ]
    ]);
    exit;

} catch (Throwable $e) {
    error_log("[assumir-chamado.php] Erro interno: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno ao assumir chamado.'
    ]);
    exit;
}
