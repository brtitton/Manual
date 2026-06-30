<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_ticket_types_json();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/database.php';
$db = new Database();
$conn = $db->getConnection();

$id = $_GET['id'] ?? '';
if (!ctype_digit((string)$id)) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'success' => false, 'message' => 'ID inválido.']);
  exit;
}

$typeId = (int)$id;

// Confere se o tipo existe
$chk = $conn->prepare("SELECT id FROM ticket_types WHERE id = ?");
$chk->execute([$typeId]);
if (!$chk->fetchColumn()) {
  http_response_code(404);
  echo json_encode(['ok' => false, 'success' => false, 'message' => 'Tipo não encontrado.']);
  exit;
}

// Busca motivos na tabela correta
$stmt = $conn->prepare("
  SELECT id, name
  FROM ticket_motives
  WHERE ticket_type_id = ? AND is_active = 1
  ORDER BY sort_order ASC, id ASC
");
$stmt->execute([$typeId]);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Formato amigável pro seu JS (ele aceita label OU name)
$motivos = array_map(fn($r) => [
  'id' => $r['id'],
  'label' => $r['name'],
], $rows);

echo json_encode([
  'ok' => true,
  'success' => true,
  'motivos' => $motivos,
  'data' => $motivos, // bônus: compat com outros trechos do JS
], JSON_UNESCAPED_UNICODE);
