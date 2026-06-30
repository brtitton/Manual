<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
header('Content-Type: application/json; charset=UTF-8');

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

function registrarHistoricoSistema(PDO $conn, int $ticketId, string $mensagem): void {
    $st = $conn->prepare("
        INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
        VALUES (?, 'Sistema', ?, NULL, NOW())
    ");
    $st->execute([$ticketId, $mensagem]);
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    ConfidentialTickets::ensureSchema($conn);

    $userId = (int)$_SESSION['user_id'];

    $stmtUser = $conn->prepare("
        SELECT id, nome, nivel, cargo
        FROM usuarios
        WHERE id = :id
        LIMIT 1
    ");
    $stmtUser->bindValue(':id', $userId, PDO::PARAM_INT);
    $stmtUser->execute();

    $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

    $isAdmin = Permissions::isAdminLevel($user['nivel'] ?? '');

    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => "Apenas administradores podem alterar a urgência."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $chamadoId = (int)($_POST['id_chamado'] ?? 0);
    $urgenciaRaw = trim((string)($_POST['urgencia'] ?? ''));

    if ($chamadoId <= 0) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Chamado inválido."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $urgenciaMap = [
        'baixa'   => 'BAIXA',
        'media'   => 'MEDIA',
        'média'   => 'MEDIA',
        'alta'    => 'ALTA',
        'urgente' => 'ALTA'
    ];

    $urgenciaKey = strtolower($urgenciaRaw);
    $novaUrgencia = $urgenciaMap[$urgenciaKey] ?? null;

    if (!$novaUrgencia) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Urgência inválida."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmtChamado = $conn->prepare("
        SELECT id, usuario_id, assunto, urgencia, is_confidential
        FROM chamados
        WHERE id = :id
        LIMIT 1
    ");
    $stmtChamado->bindValue(':id', $chamadoId, PDO::PARAM_INT);
    $stmtChamado->execute();

    $chamado = $stmtChamado->fetch(PDO::FETCH_ASSOC);

    if (!$chamado) {
        http_response_code(404);
        echo json_encode([
            "success" => false,
            "message" => "Chamado não encontrado."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $chamadoId);
    if (empty($confidentialAccess['allowed'])) {
        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => $confidentialAccess['message']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $urgenciaAtual = strtoupper(trim((string)($chamado['urgencia'] ?? '')));

    if ($urgenciaAtual === $novaUrgencia) {
        echo json_encode([
            "success" => true,
            "message" => "A prioridade já estava definida com esse valor.",
            "urgencia" => strtolower($novaUrgencia)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $conn->prepare("
        UPDATE chamados
        SET urgencia = :urgencia,
            updated_at = NOW()
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->bindValue(':urgencia', $novaUrgencia, PDO::PARAM_STR);
    $stmt->bindValue(':id', $chamadoId, PDO::PARAM_INT);
    $stmt->execute();

    if ($stmt->rowCount() > 0) {
        $usuarioDono = (int)($chamado['usuario_id'] ?? 0);
        $assunto = trim((string)($chamado['assunto'] ?? 'Sem assunto'));

        $mensagemHistorico = "A equipe de TI analisou e decidiu mudar a prioridade do chamado para {$novaUrgencia}.";
        $tituloNotificacao = "Prioridade do chamado alterada";
        $mensagemNotificacao = "A equipe de TI analisou e decidiu mudar a prioridade do seu chamado \"{$assunto}\" para {$novaUrgencia}.";

        audit_log($conn, 'ticket_priority_update', 'ticket', $chamadoId, 'Prioridade do chamado alterada para ' . $novaUrgencia, ['urgencia_anterior' => $urgenciaAtual, 'urgencia_nova' => $novaUrgencia]);

        registrarHistoricoSistema($conn, $chamadoId, $mensagemHistorico);

        if ($usuarioDono > 0 && $usuarioDono !== $userId) {
            salvarOuAtualizarNotificacao(
                $conn,
                $usuarioDono,
                $chamadoId,
                $tituloNotificacao,
                $mensagemNotificacao,
                'ticket'
            );
        }

        echo json_encode([
            "success" => true,
            "message" => "Urgência atualizada com sucesso.",
            "urgencia" => strtolower($novaUrgencia)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        "success" => false,
        "message" => "Nenhuma alteração realizada."
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    error_log("[atualizar_urgencia.php] Erro interno: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erro interno ao processar requisição."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
