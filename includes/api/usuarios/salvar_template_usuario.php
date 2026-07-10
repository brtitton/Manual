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

$acao = $payload['acao'] ?? 'salvar'; // salvar | excluir | listar | buscar

if ($acao === 'listar') {
    $rows = $conn->query('SELECT id, nome, assunto, arquivo_anexo, updated_at FROM usuarios_email_template ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'templates' => $rows]);
    exit;
}

if ($acao === 'buscar') {
    $id = (int)($payload['id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); exit; }
    $stmt = $conn->prepare('SELECT * FROM usuarios_email_template WHERE id=?');
    $stmt->execute([$id]);
    $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['success' => (bool)$tpl, 'template' => $tpl ?: null]);
    exit;
}

if ($acao === 'excluir') {
    $id = (int)($payload['id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); exit; }
    $conn->prepare('DELETE FROM usuarios_email_template WHERE id=?')->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'Template excluído.']);
    exit;
}

// salvar (insert ou update)
$id      = (int)($payload['id']           ?? 0);
$nome    = trim((string)($payload['nome']          ?? ''));
$assunto = trim((string)($payload['assunto']       ?? ''));
$corpo   = trim((string)($payload['corpo_html']    ?? ''));
$arquivo = trim((string)($payload['arquivo_anexo'] ?? ''));

if ($nome === '' || $assunto === '' || $corpo === '') {
    echo json_encode(['success' => false, 'message' => 'Nome, assunto e corpo são obrigatórios.']);
    exit;
}

// Validação de path: apenas dentro da pasta de anexos de usuários
if ($arquivo !== '') {
    $base    = realpath(__DIR__ . '/../../docs/usuarios_anexos/') . DIRECTORY_SEPARATOR;
    $absFile = realpath(__DIR__ . '/../../../' . $arquivo);
    if ($absFile === false || strpos($absFile, $base) !== 0) {
        echo json_encode(['success' => false, 'message' => 'Arquivo inválido.']);
        exit;
    }
}

if ($id > 0) {
    $stmt = $conn->prepare('UPDATE usuarios_email_template SET nome=?, assunto=?, corpo_html=?, arquivo_anexo=? WHERE id=?');
    $stmt->execute([$nome, $assunto, $corpo, $arquivo, $id]);
    echo json_encode(['success' => true, 'message' => 'Template atualizado.', 'id' => $id]);
} else {
    $stmt = $conn->prepare('INSERT INTO usuarios_email_template (nome, assunto, corpo_html, arquivo_anexo) VALUES (?,?,?,?)');
    $stmt->execute([$nome, $assunto, $corpo, $arquivo]);
    echo json_encode(['success' => true, 'message' => 'Template criado.', 'id' => (int)$conn->lastInsertId()]);
}
