<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../helpers/email_template.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

// Garante que qualquer warning/notice não quebre a resposta JSON.
ob_start();

function responder(array $dados, int $httpCode = 200): void
{
    ob_end_clean();
    http_response_code($httpCode);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'DELETE'], true)) {
        responder(['success' => false, 'message' => 'Método não permitido.'], 405);
    }

    if (!Permissions::isAdmin()) {
        responder(['success' => false, 'message' => 'Acesso negado.'], 403);
    }

    $payload = json_decode(file_get_contents('php://input'), true) ?? [];
    $csrf    = $payload['csrf_token'] ?? '';

    if ($csrf !== ($_SESSION['csrf_token'] ?? '')) {
        responder(['success' => false, 'message' => 'Token inválido.'], 403);
    }

    require_once __DIR__ . '/../../config/database.php';
    $db   = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        responder(['success' => false, 'message' => 'Falha na conexão.']);
    }

    $acao = $payload['acao'] ?? 'salvar'; // salvar | excluir | listar

    if ($acao === 'listar') {
        // Garante que o template interno de confirmação exista antes de listar.
        contratos_ensure_confirmacao_email_template($conn);
        $rows = $conn->query('SELECT id, nome, canal, protocolo_tipo, assunto, arquivo_anexo, anexo_modo, link_externo, link_modo, updated_at FROM contratos_email_template ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
        responder(['success' => true, 'templates' => $rows]);
    }

    if ($acao === 'buscar') {
        $id = (int)($payload['id'] ?? 0);
        if ($id <= 0) {
            responder(['success' => false, 'message' => 'ID inválido.']);
        }
        $stmt = $conn->prepare('SELECT * FROM contratos_email_template WHERE id=?');
        $stmt->execute([$id]);
        $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
        responder(['success' => (bool)$tpl, 'template' => $tpl ?: null]);
    }

    if ($acao === 'excluir') {
        $id = (int)($payload['id'] ?? 0);
        if ($id <= 0) {
            responder(['success' => false, 'message' => 'ID inválido.']);
        }
        $conn->prepare('DELETE FROM contratos_email_template WHERE id=?')->execute([$id]);
        responder(['success' => true, 'message' => 'Template excluído.']);
    }

    // salvar (insert ou update)
    $id             = (int)($payload['id']            ?? 0);
    $nome           = trim((string)($payload['nome']           ?? ''));
    $assunto        = trim((string)($payload['assunto']        ?? ''));
    $corpo          = trim((string)($payload['corpo_html']     ?? ''));
    $arquivo        = trim((string)($payload['arquivo_anexo']  ?? ''));
    $anexo_modo     = trim((string)($payload['anexo_modo']     ?? 'fixo'));
    $link_externo   = trim((string)($payload['link_externo']   ?? ''));
    $link_modo      = trim((string)($payload['link_modo']      ?? 'fixo'));
    $canal          = trim((string)($payload['canal']          ?? 'email'));
    $protocolo_tipo = trim((string)($payload['protocolo_tipo'] ?? ''));

    if (!in_array($canal, ['email', 'whatsapp'], true)) {
        $canal = 'email';
    }
    if (!in_array($protocolo_tipo, ['', '0015', 'fiducial'], true)) {
        $protocolo_tipo = '';
    }
    if (!in_array($anexo_modo, ['fixo', 'contrato'], true)) {
        $anexo_modo = 'fixo';
    }
    if (!in_array($link_modo, ['fixo', 'contrato'], true)) {
        $link_modo = 'fixo';
    }
    // Modo "contrato" não usa arquivo/URL fixos do template — zera para não confundir.
    if ($anexo_modo === 'contrato') {
        $arquivo = '';
    }
    if ($link_modo === 'contrato') {
        $link_externo = '';
    }

    if ($nome === '' || $assunto === '' || $corpo === '') {
        responder(['success' => false, 'message' => 'Nome, assunto e corpo são obrigatórios.']);
    }

    // Validação de path: apenas dentro da pasta de anexos
    if ($arquivo !== '') {
        $base    = realpath(__DIR__ . '/../../docs/contratos_anexos/') . DIRECTORY_SEPARATOR;
        $absFile = realpath(__DIR__ . '/../../../' . $arquivo);
        if ($absFile === false || strpos($absFile, $base) !== 0) {
            responder(['success' => false, 'message' => 'Arquivo inválido.']);
        }
    }

    if ($id > 0) {
        $stmt = $conn->prepare('UPDATE contratos_email_template SET nome=?, canal=?, protocolo_tipo=?, assunto=?, corpo_html=?, arquivo_anexo=?, anexo_modo=?, link_externo=?, link_modo=? WHERE id=?');
        $stmt->execute([$nome, $canal, $protocolo_tipo, $assunto, $corpo, $arquivo, $anexo_modo, $link_externo, $link_modo, $id]);
        responder(['success' => true, 'message' => 'Template atualizado.', 'id' => $id]);
    } else {
        $stmt = $conn->prepare('INSERT INTO contratos_email_template (nome, canal, protocolo_tipo, assunto, corpo_html, arquivo_anexo, anexo_modo, link_externo, link_modo) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$nome, $canal, $protocolo_tipo, $assunto, $corpo, $arquivo, $anexo_modo, $link_externo, $link_modo]);
        responder(['success' => true, 'message' => 'Template criado.', 'id' => (int)$conn->lastInsertId()]);
    }
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno: ' . $e->getMessage(),
        'file'    => basename($e->getFile()),
        'line'    => $e->getLine(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
