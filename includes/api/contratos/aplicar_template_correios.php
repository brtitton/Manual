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

$ids = array_map('intval', (array)($payload['ids'] ?? []));
$templateId = (int)($payload['template_id'] ?? 0);
$validade = trim((string)($payload['validade_link'] ?? ''));

if (!$ids) {
    echo json_encode(['success' => false, 'message' => 'Nenhum registro selecionado.']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

// Valida template
if ($templateId > 0) {
    $stmt = $conn->prepare("SELECT id FROM contratos_email_template WHERE id = ? LIMIT 1");
    $stmt->execute([$templateId]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Template não encontrado.']);
        exit;
    }
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$sql = "UPDATE correios_registros SET template_email_id = ?";
$params = [$templateId];
if ($validade !== '') {
    $sql .= ", validade_link = ?";
    $params[] = $validade;
}
$sql .= " WHERE id IN ($placeholders)";
$params = array_merge($params, $ids);

$stmt = $conn->prepare($sql);
$stmt->execute($params);

echo json_encode(['success' => true, 'message' => 'Modelo de e-mail aplicado aos registros selecionados.']);
