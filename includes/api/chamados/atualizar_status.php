<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

set_exception_handler(function (Throwable $e) {
    error_log("[atualizar_status.php][EXCEPTION] " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno ao processar a requisição.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/email_config.php';
require_once __DIR__ . '/../email/enviar_email.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';
require_once __DIR__ . '/../../classes/WorkflowEngine.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/TicketHistory.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../helpers/email_template.php';
require_once __DIR__ . '/../../helpers/email_dispatch.php';

security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
header('Content-Type: application/json; charset=utf-8');

function usuarioPodeGerenciarChamado(array $user): bool
{
    return Permissions::canManageTicketsFor($user['nivel'] ?? '', $user['cargo'] ?? '');
}

function registrarHistoricoSistema(PDO $conn, int $ticketId, string $mensagem): void
{
    try {
        $st = $conn->prepare("
            INSERT INTO atualizacoes_chamado
                (chamado_id, autor, mensagem, anexo, data)
            VALUES
                (?, 'Sistema', ?, NULL, NOW())
        ");
        $st->execute([$ticketId, $mensagem]);
    } catch (Throwable $e) {
        error_log("[atualizar_status.php] Erro ao registrar histórico: " . $e->getMessage());
        throw $e;
    }
}

function salvarOuAtualizarNotificacao(PDO $conn, int $userId, int $ticketId, string $title, string $message): void
{
    $st = $conn->prepare("
        SELECT id FROM notifications
        WHERE user_id = ? AND ticket_id = ? AND deleted_at IS NULL
        ORDER BY id DESC LIMIT 1
    ");
    $st->execute([$userId, $ticketId]);
    $notif = $st->fetch(PDO::FETCH_ASSOC);

    if ($notif) {
        $up = $conn->prepare("
            UPDATE notifications
            SET title=?, message=?, is_read=0, created_at=NOW()
            WHERE id=?
        ");
        $up->execute([$title, $message, $notif['id']]);
    } else {
        $ins = $conn->prepare("
            INSERT INTO notifications (user_id, ticket_id, title, message, is_read, created_at)
            VALUES (?, ?, ?, ?, 0, NOW())
        ");
        $ins->execute([$userId, $ticketId, $title, $message]);
    }
}

function gerarJsonChamado(PDO $conn, int $id): ?string
{
    $stmt = $conn->prepare("
        SELECT c.*, u.nome, u.email
        FROM chamados c
        LEFT JOIN usuarios u ON u.id = c.usuario_id
        WHERE c.id = ?
    ");
    $stmt->execute([$id]);
    $chamado = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$chamado) return null;

    $stmt2 = $conn->prepare("
        SELECT autor, mensagem, anexo, data
        FROM atualizacoes_chamado
        WHERE chamado_id = ?
        ORDER BY data ASC
    ");
    $stmt2->execute([$id]);
    $updates = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    $dados = [
        'chamado'      => $chamado,
        'atualizacoes' => $updates
    ];

    $dir = __DIR__ . "/../../exports";
    if (!is_dir($dir)) mkdir($dir, 0775, true);

    $arquivo = $dir . "/chamado_$id.json";
    file_put_contents($arquivo, json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return $arquivo;
}

$db   = new Database();
$conn = $db->getConnection();

try {
    ConfidentialTickets::ensureSchema($conn);
} catch (Throwable $e) {
    error_log("[atualizar_status.php] Erro em ConfidentialTickets::ensureSchema: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno ao inicializar o sistema de chamados confidenciais.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Garante tabelas de workflow
try {
    WorkflowEngine::ensureSchema($conn);
} catch (Throwable $e) {
    error_log("[atualizar_status.php] Erro em WorkflowEngine::ensureSchema: " . $e->getMessage());
}

$id          = (int)($_POST['id_chamado'] ?? 0);
$statusInput = trim((string)($_POST['id_status'] ?? ''));
$userId      = (int)($_SESSION['user_id'] ?? 0);

if ($id <= 0 || $statusInput === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Dados inválidos.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Normaliza para slug canônico via WorkflowEngine
$targetSlug = WorkflowEngine::normalizeSlug($statusInput);
$statusRow  = WorkflowEngine::getBySlug($conn, $targetSlug);

if (!$statusRow) {
    // Tentativa de compatibilidade legada
    $legacyFallback = array(
        'atendimento'  => 'em_andamento',
        'em andamento' => 'em_andamento',
        'fechado'      => 'resolvido',
    );
    $key = strtolower($statusInput);
    if (isset($legacyFallback[$key])) {
        $targetSlug = $legacyFallback[$key];
        $statusRow  = WorkflowEngine::getBySlug($conn, $targetSlug);
    }
}

if (!$statusRow) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Status inválido: ' . htmlspecialchars($statusInput)], JSON_UNESCAPED_UNICODE);
    exit;
}

$novoStatus = WorkflowEngine::slugToLegacyStatus($targetSlug);

$st = $conn->prepare("
    SELECT c.*, u.email, u.nome, u.nivel, u.cargo
    FROM chamados c
    JOIN usuarios u ON u.id = c.usuario_id
    WHERE c.id = ?
");
$st->execute([$id]);
$chamado = $st->fetch(PDO::FETCH_ASSOC);

if (!$chamado) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Chamado não encontrado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $confidentialAccess = ConfidentialTickets::assertCurrentUserCanHandleTicket($conn, $id);
} catch (Throwable $e) {
    error_log("[atualizar_status.php] Erro em assertCurrentUserCanHandleTicket: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao validar permissão de chamado confidencial.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($confidentialAccess['allowed'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $confidentialAccess['message']], JSON_UNESCAPED_UNICODE);
    exit;
}

$stUser = $conn->prepare("SELECT * FROM usuarios WHERE id = ?");
$stUser->execute([$userId]);
$user = $stUser->fetch(PDO::FETCH_ASSOC);

if (!$user || !usuarioPodeGerenciarChamado($user)) {
    // Verificar se é o próprio solicitante tentando cancelar
    $isSolicitante = (int)$chamado['usuario_id'] === $userId;
    $isCancel = $targetSlug === 'cancelado';
    $isReopen = $targetSlug === 'aberto';
    if (!$isSolicitante || (!$isCancel && !$isReopen)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Sem permissão.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Verificar transição via WorkflowEngine
$currentSlug = WorkflowEngine::normalizeSlug($chamado['status'] ?? 'aberto');
$role        = WorkflowEngine::resolveRole($user['nivel'] ?? '', $user['cargo'] ?? '');

if (!WorkflowEngine::canTransition($conn, $currentSlug, $targetSlug, $role)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Transição não permitida: ' . WorkflowEngine::getDisplayName($conn, $currentSlug)
            . ' → ' . WorkflowEngine::getDisplayName($conn, $targetSlug)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$sql    = "UPDATE chamados SET status=?, updated_at=NOW() WHERE id=?";
$params = [$novoStatus, $id];

if ($novoStatus === 'RESOLVIDO') {
    $sql    = "UPDATE chamados SET status=?, completed_at=NOW(), atendente_id=?, updated_at=NOW() WHERE id=?";
    $params = [$novoStatus, $userId, $id];
}
if ($novoStatus === 'EM ANDAMENTO' && empty($chamado['atendente_id'])) {
    $sql    = "UPDATE chamados SET status=?, atendente_id=?, updated_at=NOW() WHERE id=?";
    $params = [$novoStatus, $userId, $id];
}

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
} catch (Throwable $e) {
    error_log("[atualizar_status.php] Erro ao atualizar status: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao atualizar status no banco.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Registra no histórico avançado
TicketHistory::record(
    $conn, $id,
    TicketHistory::ACTION_STATUS,
    $user['nome'] ?? 'Sistema',
    $userId,
    WorkflowEngine::getDisplayName($conn, WorkflowEngine::normalizeSlug($chamado['status'] ?? 'aberto')),
    WorkflowEngine::getDisplayName($conn, $targetSlug)
);

audit_log($conn, 'ticket_status_update', 'ticket', $id, 'Status do chamado alterado para ' . $novoStatus, [
    'status_anterior' => $chamado['status'] ?? '',
    'status_novo'     => $novoStatus
]);

if ($stmt->rowCount() > 0) {
    $assunto       = $chamado['assunto'];
    $email         = $chamado['email'];
    $nome          = $chamado['nome'];
    $statusNome    = WorkflowEngine::getDisplayName($conn, $targetSlug);
    $titulo        = "Atualização do chamado";
    $mensagem      = "O status do chamado foi alterado para {$statusNome}.";

    try {
        registrarHistoricoSistema($conn, $id, $mensagem);
    } catch (Throwable $e) {
        error_log("[atualizar_status.php] Erro ao registrar histórico: " . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Erro ao registrar histórico do chamado.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($chamado['usuario_id'] != $userId) {
        salvarOuAtualizarNotificacao($conn, $chamado['usuario_id'], $id, $titulo, $mensagem);
    }

    // ─── Política de e-mail por mudança de status ───
    // Apenas RESOLVIDO dispara e-mail. EM ANDAMENTO/AGUARDANDO NÃO enviam mais
    // (mudança de política em 2026-06-12 — chat reply continua livre).
    // No RESOLVIDO: solicitante + tihelpdesk (arquivo) recebem com JSON anexado.
    if ($novoStatus === 'RESOLVIDO') {
        $color = email_color_for_user($conn, (int)$chamado['usuario_id']);

        $nomeSafe    = htmlspecialchars($nome,    ENT_QUOTES, 'UTF-8');
        $assuntoSafe = htmlspecialchars($assunto, ENT_QUOTES, 'UTF-8');
        $statusSafe  = htmlspecialchars($statusNome, ENT_QUOTES, 'UTF-8');
        $idSafe      = (int)$id;

        $body = '<p style="margin:0 0 12px;">Olá <strong>' . $nomeSafe . '</strong>,</p>'
              . '<p style="margin:0 0 16px;">Seu chamado foi <strong>resolvido</strong>. Confira os detalhes abaixo:</p>'
              . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0 4px;font-size:14px;">'
              . '<tr><td style="padding:6px 0;color:#64748b;width:120px;">Chamado</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">#' . $idSafe . '</td></tr>'
              . '<tr><td style="padding:6px 0;color:#64748b;">Assunto</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $assuntoSafe . '</td></tr>'
              . '<tr><td style="padding:6px 0;color:#64748b;">Status</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $statusSafe . '</td></tr>'
              . '</table>'
              . '<p style="margin:18px 0 0;color:#475569;font-size:13px;">'
              . 'Se a resolução não atendeu, responda este chamado pelo sistema que ele será reaberto automaticamente.'
              . '</p>';

        $html = email_render_html(
            'Atualização do chamado #' . $idSafe . ' — ' . $statusNome,
            $titulo,
            $body,
            $color,
            ['status_badge' => ['label' => $statusNome, 'kind' => 'success']]
        );

        $anexo = gerarJsonChamado($conn, $id);

        // 1) Solicitante (toggle: resolved → user)
        if (!empty($email) && email_dispatch_allowed($conn, 'resolved', 'user')) {
            $envio = enviarEmail($email, $titulo, $html, $nome, $anexo);
            if (!$envio['success']) {
                error_log("[atualizar_status.php] Erro ao enviar RESOLVIDO ao solicitante {$email} (chamado {$id}): " . ($envio['message'] ?? ''));
            }
        }

        // 2) tihelpdesk@cohab.mg.gov.br (cópia de arquivo/auditoria — toggle: resolved → support)
        //    Endereço configurável via AppSettings (chave tihelpdesk_archive_email)
        try {
            $tihelpdeskEmail = AppSettings::get(
                $conn,
                'tihelpdesk_archive_email',
                'tihelpdesk@cohab.mg.gov.br'
            );
            if (email_dispatch_allowed($conn, 'resolved', 'support') && filter_var($tihelpdeskEmail, FILTER_VALIDATE_EMAIL)) {
                $tiHtml = email_render_html(
                    'Cópia de arquivo — chamado #' . (int)$id . ' resolvido',
                    $titulo,
                    $body,
                    $color,
                    [
                        'status_badge' => ['label' => $statusNome, 'kind' => 'success'],
                        'footer_note'  => 'Cópia de arquivo — chamado #' . (int)$id . ' resolvido em '
                            . date('d/m/Y H:i') . ' por '
                            . htmlspecialchars($user['nome'] ?? 'Sistema', ENT_QUOTES, 'UTF-8'),
                    ]
                );
                $tiTitulo = '[ARQUIVO] Chamado #' . $id . ' resolvido — ' . $assunto;
                $envioTi = enviarEmail($tihelpdeskEmail, $tiTitulo, $tiHtml, 'TI Helpdesk', $anexo);
                if (!$envioTi['success']) {
                    error_log("[atualizar_status.php] Erro ao enviar cópia tihelpdesk (chamado {$id}): " . ($envioTi['message'] ?? ''));
                }
            }
        } catch (Throwable $eTi) {
            error_log("[atualizar_status.php] Falha ao enviar cópia tihelpdesk (chamado {$id}): " . $eTi->getMessage());
        }
    }
}

echo json_encode([
    'success' => true,
    'message' => 'Status atualizado com sucesso.',
    'status'  => $novoStatus
], JSON_UNESCAPED_UNICODE);
