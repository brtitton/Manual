<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

$payload     = json_decode(file_get_contents('php://input'), true) ?? [];
$csrf        = $payload['csrf_token'] ?? '';
$ids         = array_map('intval', (array)($payload['ids'] ?? []));
$template_id = (int)($payload['template_id'] ?? 0);

if ($csrf !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

if (!$ids || $template_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'IDs ou template inválidos.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/SystemMailer.php';
require_once __DIR__ . '/../../classes/EmailValidator.php';
require_once __DIR__ . '/../../classes/EmailConfirmados.php';
require_once __DIR__ . '/../../classes/EmailLog.php';
require_once __DIR__ . '/../contratos/_boleto_link.php';

$db   = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

$stmtTpl = $conn->prepare('SELECT * FROM usuarios_email_template WHERE id=?');
$stmtTpl->execute([$template_id]);
$tpl = $stmtTpl->fetch(PDO::FETCH_ASSOC);

if (!$tpl) {
    echo json_encode(['success' => false, 'message' => 'Template não encontrado.']);
    exit;
}

$attachments = [];
if ($tpl['arquivo_anexo'] !== '') {
    $absPath = realpath(__DIR__ . '/../../../' . $tpl['arquivo_anexo']);
    $baseDir = realpath(__DIR__ . '/../../docs/usuarios_anexos/') . DIRECTORY_SEPARATOR;
    if ($absPath && strpos($absPath, $baseDir) === 0 && is_file($absPath)) {
        $attachments[] = ['path' => $absPath, 'name' => basename($absPath)];
    }
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmtUsuarios = $conn->prepare("SELECT * FROM usuarios WHERE id IN ($placeholders)");
$stmtUsuarios->execute($ids);
$usuarios = $stmtUsuarios->fetchAll(PDO::FETCH_ASSOC);

$enviados   = 0;
$erros      = 0;
$aguardando = 0;
$detalhes   = [];

foreach ($usuarios as $u) {
    $email = trim($u['email'] ?? '');
    $val   = EmailValidator::validar($email);
    if (!$val['ok']) {
        $email = trim($u['email_particular'] ?? '');
        $val   = EmailValidator::validar($email);
    }
    if (!$val['ok']) {
        EmailLog::record('usuario_lote', 'fail', ['to' => $email, 'error' => $val['motivo'], 'user_id' => (int)$u['id']]);
        $erros++;
        $detalhes[] = ['id' => $u['id'], 'nome' => $u['nome'], 'status' => 'erro', 'msg' => $val['motivo']];
        continue;
    }

    // Double opt-in: e-mail nunca validado → envia validação primeiro.
    if (!EmailConfirmados::jaConfirmado($conn, $email)) {
        $linkValidacao = validacao_email_gerar_link($email);
        $corpoVal = '<p>Olá, ' . htmlspecialchars($u['nome'] ?? '') . '.</p>'
            . '<p>Confirme que este endereço de e-mail é seu para receber as comunicações do sistema, clicando abaixo:</p>'
            . '<p style="text-align:center;margin:1.5rem 0"><a href="' . htmlspecialchars($linkValidacao) . '" '
            . 'style="background:#16a34a;color:#fff;padding:.7rem 1.4rem;border-radius:8px;text-decoration:none;font-weight:600">Confirmar meu e-mail</a></p>'
            . '<p style="font-size:.85rem;color:#64748b">Se você não reconhece este contato, ignore esta mensagem.</p>';
        $rv = SystemMailer::send([$email => $u['nome']], 'Confirme seu e-mail', $corpoVal, '', [], $conn);
        if ($rv['success']) {
            EmailLog::record('usuario_validacao', 'ok', ['to' => $email, 'user_id' => (int)$u['id']]);
            $aguardando++;
            $detalhes[] = ['id' => $u['id'], 'nome' => $u['nome'], 'status' => 'aguardando', 'msg' => 'Validação enviada; principal sai após confirmação.'];
        } else {
            EmailLog::record('usuario_validacao', 'fail', ['to' => $email, 'error' => $rv['message'], 'user_id' => (int)$u['id']]);
            $erros++;
            $detalhes[] = ['id' => $u['id'], 'nome' => $u['nome'], 'status' => 'erro', 'msg' => $rv['message']];
        }
        continue;
    }

    $variaveis = [
        '{nome}'               => htmlspecialchars($u['nome'] ?? ''),
        '{cpf}'                => htmlspecialchars($u['cpf'] ?? ''),
        '{matricula}'          => htmlspecialchars($u['matricula'] ?? ''),
        '{email}'              => htmlspecialchars($u['email'] ?? ''),
        '{email_particular}'   => htmlspecialchars($u['email_particular'] ?? ''),
        '{telefone}'           => htmlspecialchars($u['telefone'] ?? ''),
        '{telefone_particular}' => htmlspecialchars($u['telefone_particular'] ?? ''),
        '{cargo}'              => htmlspecialchars($u['cargo'] ?? ''),
        '{setor}'              => htmlspecialchars($u['setor'] ?? ''),
    ];

    $corpo   = str_replace(array_keys($variaveis), array_values($variaveis), $tpl['corpo_html']);
    $assunto = str_replace(array_keys($variaveis), array_values($variaveis), $tpl['assunto']);

    $result = SystemMailer::send([$email => $u['nome']], $assunto, $corpo, '', $attachments, $conn);

    if ($result['success']) {
        EmailLog::record('usuario_lote', 'ok', ['to' => $email, 'user_id' => (int)$u['id'], 'extra' => ['template' => $template_id]]);
        $enviados++;
        $detalhes[] = ['id' => $u['id'], 'nome' => $u['nome'], 'status' => 'enviado'];
    } else {
        EmailLog::record('usuario_lote', 'fail', ['to' => $email, 'error' => $result['message'], 'user_id' => (int)$u['id']]);
        $erros++;
        $detalhes[] = ['id' => $u['id'], 'nome' => $u['nome'], 'status' => 'erro', 'msg' => $result['message']];
    }
}

echo json_encode([
    'success'    => true,
    'message'    => "Enviados: $enviados | Aguardando validação: $aguardando | Erros: $erros",
    'enviados'   => $enviados,
    'aguardando' => $aguardando,
    'erros'      => $erros,
    'detalhes'   => $detalhes,
]);
