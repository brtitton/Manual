<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'DELETE'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true) ?? [];
$csrf    = $payload['csrf_token'] ?? '';

if ($csrf !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
$db   = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

$acao = $payload['acao'] ?? 'salvar'; // salvar | excluir | listar

if ($acao === 'listar') {
    $rows = $conn->query('SELECT id, nome, canal, protocolo_tipo, assunto, arquivo_anexo, anexo_modo, link_externo, link_modo, updated_at FROM contratos_email_template ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'templates' => $rows]);
    exit;
}

if ($acao === 'buscar') {
    $id = (int)($payload['id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); exit; }
    $stmt = $conn->prepare('SELECT * FROM contratos_email_template WHERE id=?');
    $stmt->execute([$id]);
    $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['success' => (bool)$tpl, 'template' => $tpl ?: null]);
    exit;
}

if ($acao === 'excluir') {
    $id = (int)($payload['id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); exit; }
    $conn->prepare('DELETE FROM contratos_email_template WHERE id=?')->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'Template excluído.']);
    exit;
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
if ($anexo_modo === 'contrato') $arquivo = '';
if ($link_modo === 'contrato') $link_externo = '';

if ($nome === '' || $assunto === '' || $corpo === '') {
    echo json_encode(['success' => false, 'message' => 'Nome, assunto e corpo são obrigatórios.']);
    exit;
}

// Validação de path: apenas dentro da pasta de anexos
if ($arquivo !== '') {
    $base    = realpath(__DIR__ . '/../../docs/contratos_anexos/') . DIRECTORY_SEPARATOR;
    $absFile = realpath(__DIR__ . '/../../../' . $arquivo);
    if ($absFile === false || strpos($absFile, $base) !== 0) {
        echo json_encode(['success' => false, 'message' => 'Arquivo inválido.']);
        exit;
    }
}

if ($id > 0) {
    $stmt = $conn->prepare('UPDATE contratos_email_template SET nome=?, canal=?, protocolo_tipo=?, assunto=?, corpo_html=?, arquivo_anexo=?, anexo_modo=?, link_externo=?, link_modo=? WHERE id=?');
    $stmt->execute([$nome, $canal, $protocolo_tipo, $assunto, $corpo, $arquivo, $anexo_modo, $link_externo, $link_modo, $id]);
    echo json_encode(['success' => true, 'message' => 'Template atualizado.', 'id' => $id]);
} else {
    $stmt = $conn->prepare('INSERT INTO contratos_email_template (nome, canal, protocolo_tipo, assunto, corpo_html, arquivo_anexo, anexo_modo, link_externo, link_modo) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$nome, $canal, $protocolo_tipo, $assunto, $corpo, $arquivo, $anexo_modo, $link_externo, $link_modo]);
    echo json_encode(['success' => true, 'message' => 'Template criado.', 'id' => (int)$conn->lastInsertId()]);
}
