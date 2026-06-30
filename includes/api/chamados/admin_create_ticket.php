<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_tickets_json();
security_require_post_json();
security_require_csrf_json($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/AutomationEngine.php';

try {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);

    if (!is_array($input)) {
        throw new Exception('Resposta inválida do cliente.');
    }

    $solicitanteId = (int)($input['solicitante_id'] ?? 0);
    $ticketTypeId = (int)($input['ticket_type_id'] ?? 0);
    $ticketMotiveId = !empty($input['ticket_motive_id']) ? (int)$input['ticket_motive_id'] : null;
    $assunto = trim((string)($input['assunto'] ?? ''));
    $descricao = trim((string)($input['descricao'] ?? ''));
    $atendenteId = !empty($input['atendente_id']) ? (int)$input['atendente_id'] : null;

    $prioridadeInput = strtoupper(trim((string)($input['prioridade'] ?? 'MEDIA')));
    $mapPrioridade = [
        'BAIXA' => 'BAIXA',
        'MEDIA' => 'MEDIA',
        'MÉDIA' => 'MEDIA',
        'ALTA'  => 'ALTA',
        'LOW'   => 'BAIXA',
        'MEDIUM'=> 'MEDIA',
        'HIGH'  => 'ALTA'
    ];
    $prioridade = $mapPrioridade[$prioridadeInput] ?? 'MEDIA';

    if ($solicitanteId <= 0) {
        throw new Exception('Selecione o solicitante.');
    }

    if ($ticketTypeId <= 0) {
        throw new Exception('Selecione o tipo do chamado.');
    }

    if ($assunto === '') {
        throw new Exception('Informe o título do chamado.');
    }

    if ($descricao === '') {
        throw new Exception('Informe a descrição do chamado.');
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        throw new Exception('Falha na conexão com o banco.');
    }

    $conn->beginTransaction();

    $stmtUser = $conn->prepare("SELECT id, nome, email, usuario FROM usuarios WHERE id = :id AND ativo = 1 LIMIT 1");
    $stmtUser->execute([':id' => $solicitanteId]);
    $usuario = $stmtUser->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        throw new Exception('Usuário solicitante não encontrado.');
    }

    $stmtTipo = $conn->prepare("SELECT id, name FROM ticket_types WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmtTipo->execute([':id' => $ticketTypeId]);
    $tipo = $stmtTipo->fetch(PDO::FETCH_ASSOC);

    if (!$tipo) {
        throw new Exception('Tipo de chamado inválido.');
    }

    $motivoNome = null;
    if ($ticketMotiveId !== null) {
        $stmtMotivo = $conn->prepare("SELECT id, name FROM ticket_motives WHERE id = :id AND ticket_type_id = :ticket_type_id AND is_active = 1 LIMIT 1");
        $stmtMotivo->execute([':id' => $ticketMotiveId, ':ticket_type_id' => $ticketTypeId]);
        $motivo = $stmtMotivo->fetch(PDO::FETCH_ASSOC);

        if (!$motivo) {
            throw new Exception('Motivo inválido para o tipo selecionado.');
        }

        $motivoNome = $motivo['name'];
    }

    $responsavelNome = null;
    if ($atendenteId !== null) {
        $stmtTecnico = $conn->prepare("SELECT id, nome FROM usuarios WHERE id = :id AND ativo = 1 LIMIT 1");
        $stmtTecnico->execute([':id' => $atendenteId]);
        $tecnico = $stmtTecnico->fetch(PDO::FETCH_ASSOC);

        if (!$tecnico) {
            throw new Exception('Técnico responsável não encontrado.');
        }

        $responsavelNome = $tecnico['nome'];
    }

    $stmtInsert = $conn->prepare("
        INSERT INTO chamados (
            solicitante, email, assunto, descricao, motivo, quem, status,
            responsavel, urgencia, tipo_solicitacao, ticket_type_id, ticket_motive_id,
            avatar, usuario_id, atendente_id, prioridade, anexo
        ) VALUES (
            :solicitante, :email, :assunto, :descricao, :motivo, :quem, :status,
            :responsavel, :urgencia, :tipo_solicitacao, :ticket_type_id, :ticket_motive_id,
            :avatar, :usuario_id, :atendente_id, :prioridade, :anexo
        )
    ");

    $stmtInsert->execute([
        ':solicitante'      => $usuario['nome'],
        ':email'            => (string)($usuario['email'] ?? ''),
        ':assunto'          => $assunto,
        ':descricao'        => $descricao,
        ':motivo'           => $motivoNome,
        ':quem'             => 'terceiros',
        ':status'           => 'ABERTO',
        ':responsavel'      => $responsavelNome,
        ':urgencia'         => strtolower($prioridade),
        ':tipo_solicitacao' => $tipo['name'],
        ':ticket_type_id'   => $ticketTypeId,
        ':ticket_motive_id' => $ticketMotiveId,
        ':avatar'           => null,
        ':usuario_id'       => (int)$usuario['id'],
        ':atendente_id'     => $atendenteId,
        ':prioridade'       => $prioridade,
        ':anexo'            => null
    ]);

    $ticketId = (int)$conn->lastInsertId();

    $stmtNotifyUser = $conn->prepare("INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read) VALUES (:user_id, :ticket_id, :title, :message, 'ticket', 'nova', 0)");
    $stmtNotifyUser->execute([
        ':user_id'  => (int)$usuario['id'],
        ':ticket_id'=> $ticketId,
        ':title'    => 'Chamado criado com sucesso',
        ':message'  => 'Seu chamado "' . $assunto . '" foi criado com sucesso e está aguardando atendimento.'
    ]);

    $stmtAdmins = $conn->prepare("SELECT id FROM usuarios WHERE ativo = 1 AND LOWER(COALESCE(nivel, '')) IN ('admin', 'desenvolvedor', 'developer', 'dev')");
    $stmtAdmins->execute();
    $admins = $stmtAdmins->fetchAll(PDO::FETCH_ASSOC);

    if ($admins) {
        $stmtNotifyAdmin = $conn->prepare("INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read) VALUES (:user_id, :ticket_id, :title, :message, 'ticket', 'nova', 0)");

        foreach ($admins as $admin) {
            $stmtNotifyAdmin->execute([
                ':user_id'   => (int)$admin['id'],
                ':ticket_id' => $ticketId,
                ':title'     => 'Novo chamado aberto',
                ':message'   => 'O usuário ' . $usuario['nome'] . ' abriu o chamado "' . $assunto . '".'
            ]);
        }
    }

    $stmtLog = $conn->prepare("INSERT INTO ticket_logs (ticket_id, user_id, action, description) VALUES (:ticket_id, :user_id, :action, :description)");
    $stmtLog->execute([
        ':ticket_id'    => $ticketId,
        ':user_id'      => (int)($_SESSION['user_id'] ?? 0) ?: null,
        ':action'       => 'create_by_admin',
        ':description'  => 'Chamado criado pela administração em nome de ' . $usuario['nome']
    ]);

    $conn->commit();

    audit_log($conn, 'ticket_create_admin', 'ticket', $ticketId, 'Chamado criado pela administração: ' . $assunto, ['solicitante_id' => (int)$usuario['id'], 'solicitante' => $usuario['nome'] ?? '']);

    $automationResult = AutomationEngine::processPasswordResetTicket($conn, [
        'ticket_id' => $ticketId,
        'user_id' => (int)$usuario['id'],
        'user_name' => (string)($usuario['nome'] ?? ''),
        'user_email' => (string)($usuario['email'] ?? ''),
        'user_login' => (string)($usuario['usuario'] ?? ''),
        'ticket_type' => (string)($tipo['name'] ?? ''),
        'motive' => (string)($motivoNome ?? ''),
        'subject' => $assunto,
        'description' => $descricao,
    ]);

    if (!empty($automationResult['success'])) {
        audit_log($conn, 'password_automation_triggered_admin', 'ticket', $ticketId, 'Automação de senha acionada em chamado criado pela administração.', [
            'ad_target' => $automationResult['ad_target'] ?? '',
        ]);
    }

    echo json_encode([
        'success' => true,
        'message' => 'Chamado criado com sucesso!',
        'ticket_id' => $ticketId,
        'automation' => $automationResult,
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }

    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
