<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';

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

$payload = json_decode(file_get_contents('php://input'), true) ?? [];
if (($payload['csrf_token'] ?? '') !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

$id = (int)($payload['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID inválido.']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

$campos = [];
$valores = [];

$email = trim((string)($payload['email'] ?? ''));
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'E-mail inválido.']);
    exit;
}
$campos[] = 'email = ?';
$valores[] = $email;

$validade = trim((string)($payload['validade_link'] ?? ''));
$campos[] = 'validade_link = ?';
$valores[] = $validade !== '' ? $validade : null;

$modelo = trim((string)($payload['modelo'] ?? ''));
$campos[] = 'modelo = ?';
$valores[] = $modelo;

$templateId = (int)($payload['template_email_id'] ?? 0);
$campos[] = 'template_email_id = ?';
$valores[] = $templateId;

$valores[] = $id;
$sql = "UPDATE correios_registros SET " . implode(', ', $campos) . " WHERE id = ? LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->execute($valores);

echo json_encode(['success' => true, 'message' => 'Registro salvo.']);
