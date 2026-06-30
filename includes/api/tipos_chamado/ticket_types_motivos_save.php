<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_manage_ticket_types_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

function json_out(array $data, int $code = 200): void {
  http_response_code($code);
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
  exit;
}

function read_input(): array {
  $raw = file_get_contents("php://input");
  if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) return $decoded;
  }
  if (!empty($_POST) && is_array($_POST)) return $_POST;
  if (!empty($_GET) && is_array($_GET)) return $_GET;
  return [];
}

function normalize_motivos($motivos): array {
  if ($motivos === null) return [];
  if (is_string($motivos)) return [trim($motivos)];
  if (!is_array($motivos)) return [];

  $out = [];
  foreach ($motivos as $m) {
    if (is_string($m)) {
      $t = trim($m);
      if ($t !== '') $out[] = $t;
    } elseif (is_array($m)) {
      $t = trim((string)($m['label'] ?? $m['name'] ?? $m['value'] ?? ''));
      if ($t !== '') $out[] = $t;
    }
  }
  return $out;
}

$db = new Database();
$conn = $db->getConnection();

try {
  $data = read_input();

  $typeId = (int)($data['type_id'] ?? $data['ticket_type_id'] ?? $data['id'] ?? 0);
  if ($typeId <= 0) throw new Exception("type_id (ou id) é obrigatório.");

  $motivosRaw = $data['motivos'] ?? ($data['reasons'] ?? ($data['items'] ?? []));
  $motivos = normalize_motivos($motivosRaw);

  // Confere se o tipo existe
  $chk = $conn->prepare("SELECT id FROM ticket_types WHERE id = ?");
  $chk->execute([$typeId]);
  if (!$chk->fetchColumn()) throw new Exception("Tipo não encontrado (id={$typeId}).");

  $conn->beginTransaction();

  // Apaga e recria
  $del = $conn->prepare("DELETE FROM ticket_motives WHERE ticket_type_id = ?");
  $del->execute([$typeId]);

  if (count($motivos)) {
    $ins = $conn->prepare("
      INSERT INTO ticket_motives (ticket_type_id, name, sort_order, is_active)
      VALUES (?, ?, ?, 1)
    ");

    $order = 1;
    foreach ($motivos as $m) {
      $ins->execute([$typeId, $m, $order]);
      $order++;
    }
  }

  $conn->commit();

  json_out([
    "ok" => true,
    "success" => true,
    "id" => $typeId,
    "motivos_saved" => count($motivos),
    "message" => "Motivos salvos."
  ]);

} catch (Throwable $e) {
  if ($conn && $conn->inTransaction()) $conn->rollBack();
  error_log('Erro ao salvar motivos: ' . $e->getMessage());
  json_out([
    "ok" => false,
    "success" => false,
    "message" => "Erro ao salvar motivos."
  ], 400);
}
