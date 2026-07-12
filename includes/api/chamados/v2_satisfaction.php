<?php
/**
 * API V2 — Feedback de Satisfação
 * POST action=send_request  { ticket_id }   — envia email com link de avaliação
 * POST action=submit        { token, nota, comentario }  — salva resposta (público, sem login)
 * GET  action=result        { ticket_id }   — retorna nota média (staff)
 */

// Submit é público (sem login), os outros requerem
$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action !== 'submit') {
    require_once __DIR__ . '/../../security.php';
    security_require_login_redirect('../../../Index.php');
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/email_config.php';
require_once __DIR__ . '/../email/enviar_email.php';
require_once __DIR__ . '/../../helpers/email_template.php';

header('Content-Type: application/json; charset=UTF-8');

$db   = new Database();
$conn = $db->getConnection();

function require_ticket_satisfaction_schema(PDO $conn): void
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute([':table_name' => 'ticket_satisfaction']);
    if ((int)$stmt->fetchColumn() === 0) {
        throw new RuntimeException(
            'Tabela ticket_satisfaction não existe. Aplique a migration 20260712_ticket_satisfaction.sql.'
        );
    }
}

try {
    require_ticket_satisfaction_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

// ---- SEND REQUEST ----
if ($action === 'send_request') {
    $csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf_token']) || $csrf !== $_SESSION['csrf_token']) {
        http_response_code(403); echo json_encode(['success'=>false,'message'=>'CSRF inválido']); exit;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    if (!$ticketId) { echo json_encode(['success'=>false,'message'=>'ID inválido']); exit; }

    // Busca dados do chamado e email do solicitante
    $stmt = $conn->prepare("
        SELECT c.id, c.assunto, c.status, c.usuario_id,
               us.nome AS sol_nome, us.email AS sol_email
        FROM chamados c
        LEFT JOIN usuarios us ON us.id = c.usuario_id
        WHERE c.id = ? LIMIT 1
    ");
    $stmt->execute([$ticketId]);
    $chamado = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$chamado || empty($chamado['sol_email'])) {
        echo json_encode(['success'=>false,'message'=>'Chamado não encontrado ou sem email.']); exit;
    }

    // Verifica se já foi enviado e não respondido
    $stExist = $conn->prepare("SELECT id, respondido_em FROM ticket_satisfaction WHERE chamado_id=? ORDER BY id DESC LIMIT 1");
    $stExist->execute([$ticketId]);
    $exist = $stExist->fetch(PDO::FETCH_ASSOC);
    if ($exist && $exist['respondido_em']) {
        echo json_encode(['success'=>false,'message'=>'Feedback já recebido para este chamado.']); exit;
    }

    // Gera token único
    $token     = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    if ($exist) {
        $conn->prepare("UPDATE ticket_satisfaction SET token_hash=?, enviado_em=NOW() WHERE id=?")->execute([$tokenHash, $exist['id']]);
    } else {
        $conn->prepare("INSERT INTO ticket_satisfaction (chamado_id,nota,token_hash) VALUES (?,0,?)")->execute([$ticketId, $tokenHash]);
    }

    // Marca como enviado no chamado
    try { $conn->prepare("UPDATE chamados SET satisfaction_sent=1 WHERE id=?")->execute([$ticketId]); } catch (Throwable $e) {}

    // Monta link e email
    $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']==='on' ? 'https' : 'http')
        .'://'.$_SERVER['HTTP_HOST']
        .rtrim(dirname(dirname(dirname(dirname($_SERVER['SCRIPT_NAME'])))),'/');

    $link = $baseUrl . '/chamados_v2/satisfaction.php?token=' . urlencode($token);

    $color = email_color_for_user($conn, (int)$chamado['usuario_id']);

    $stars = '';
    foreach ([1,2,3,4,5] as $n) {
        $stars .= '<a href="'.$link.'&nota='.$n.'" style="display:inline-block;text-decoration:none;font-size:38px;margin:0 5px;" title="'.$n.' estrela(s)">⭐</a>';
    }

    $assuntoSafe = htmlspecialchars($chamado['assunto'], ENT_QUOTES, 'UTF-8');
    $nomeSafe    = htmlspecialchars($chamado['sol_nome'], ENT_QUOTES, 'UTF-8');
    $linkSafe    = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

    $body = '<p style="margin:0 0 12px;">Olá <strong>' . $nomeSafe . '</strong>,</p>'
          . '<p style="margin:0 0 8px;">Seu chamado <strong>#' . (int)$chamado['id'] . '</strong> — ' . $assuntoSafe . ' — foi concluído.</p>'
          . '<p style="margin:0 0 20px;">Conta pra gente como foi o atendimento? Toque numa estrela:</p>'
          . '<div style="text-align:center;margin:8px 0 18px;">' . $stars . '</div>'
          . '<p style="margin:18px 0 0;color:#64748b;font-size:12px;text-align:center;">Se preferir, abra o formulário completo: <a href="' . $linkSafe . '" style="color:' . $color['primary'] . ';">avaliar com comentário</a></p>';

    $html = email_render_html(
        'Como foi seu atendimento? Chamado #' . (int)$chamado['id'],
        'Avalie seu atendimento',
        $body,
        $color,
        ['status_badge' => ['label' => 'Avaliação', 'kind' => 'info']]
    );

    $retorno = enviarEmail_Simples($chamado['sol_email'], 'Avalie seu atendimento — Chamado #'.$ticketId, $html, $chamado['sol_nome'], '');
    if (!$retorno['success']) {
        echo json_encode(['success'=>false,'message'=>'Erro ao enviar email: '.($retorno['message']??'')]); exit;
    }

    echo json_encode(['success'=>true,'message'=>'Email de satisfação enviado.']);
    exit;
}

// ---- SUBMIT (público) ----
if ($action === 'submit') {
    $token     = trim($_POST['token'] ?? $_GET['token'] ?? '');
    $nota      = (int)($_POST['nota'] ?? $_GET['nota'] ?? 0);
    $comentario= trim($_POST['comentario'] ?? '');

    if (!$token || $nota < 1 || $nota > 5) {
        echo json_encode(['success'=>false,'message'=>'Dados inválidos.']); exit;
    }

    $tokenHash = hash('sha256', $token);
    $stmtFind  = $conn->prepare("SELECT id, respondido_em FROM ticket_satisfaction WHERE token_hash=? LIMIT 1");
    $stmtFind->execute([$tokenHash]);
    $row = $stmtFind->fetch(PDO::FETCH_ASSOC);

    if (!$row) { echo json_encode(['success'=>false,'message'=>'Link inválido ou expirado.']); exit; }
    if ($row['respondido_em']) { echo json_encode(['success'=>false,'message'=>'Feedback já registrado.']); exit; }

    $conn->prepare("UPDATE ticket_satisfaction SET nota=?, comentario=?, respondido_em=NOW() WHERE id=?")->execute([$nota,$comentario,$row['id']]);
    echo json_encode(['success'=>true,'message'=>'Obrigado pelo feedback!']);
    exit;
}

// ---- RESULT ----
if ($action === 'result') {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || $csrf !== $_SESSION['csrf_token']) {
        http_response_code(403); echo json_encode(['success'=>false]); exit;
    }
    $ticketId = (int)($_GET['ticket_id'] ?? 0);
    $row = $conn->prepare("SELECT nota, comentario, respondido_em FROM ticket_satisfaction WHERE chamado_id=? AND respondido_em IS NOT NULL ORDER BY id DESC LIMIT 1");
    $row->execute([$ticketId]);
    $data = $row->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['success'=>true,'data'=>$data]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Ação desconhecida.']);
