<?php
// includes/api/ticket_types_api.php

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
security_require_manage_ticket_types_json();

function json_out(array $data, int $code = 200): void {
  http_response_code($code);
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
  exit;
}

function read_input(string $method): array {
  // 1) tenta JSON
  $raw = file_get_contents('php://input');
  if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) return $decoded;
  }

  // 2) fallback form-data/x-www-form-urlencoded
  if (!empty($_POST) && is_array($_POST)) return $_POST;

  // 3) query string (alguns PUT/DELETE usam ?id=)
  if (!empty($_GET) && is_array($_GET)) return $_GET;

  return [];
}

function normalize_motivos($motivos): array {
  // Aceita:
  // - ["teste","abc"]
  // - [{label:"teste"},{label:"abc"}]
  // - [{name:"teste"}]
  // - string única
  if ($motivos === null) return [];
  if (is_string($motivos)) {
    $t = trim($motivos);
    return $t !== '' ? [$t] : [];
  }

  if (!is_array($motivos)) return [];

  $out = [];
  foreach ($motivos as $m) {
    if (is_string($m)) {
      $t = trim($m);
      if ($t !== '') $out[] = $t;
      continue;
    }
    if (is_array($m)) {
      $t = trim((string)($m['label'] ?? $m['name'] ?? $m['value'] ?? ''));
      if ($t !== '') $out[] = $t;
      continue;
    }
  }
  return $out;
}

function normalize_color(?string $color, string $default = '#6c757d'): string {
  $color = trim((string)$color);
  return preg_match('/^#[a-fA-F0-9]{6}$/', $color) ? $color : $default;
}

function ensure_ticket_type_catalog_schema(PDO $conn): void {
    $columns = $conn->query("SHOW COLUMNS FROM ticket_types")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('description', $columns, true)) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN description TEXT DEFAULT NULL AFTER name");
    }
    if (!in_array('responsible_group', $columns, true)) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN responsible_group VARCHAR(100) DEFAULT NULL AFTER color");
    }
    if (!in_array('form_type', $columns, true)) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN form_type VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER responsible_group");
    }
    if (!in_array('dynamic_form_id', $columns, true)) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN dynamic_form_id INT DEFAULT NULL AFTER form_type");
    }
    if (!in_array('allow_confidential', $columns, true)) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN allow_confidential TINYINT(1) NOT NULL DEFAULT 1 AFTER dynamic_form_id");
    }
}

function normalize_form_type(?string $value): string {
    $v = strtolower(trim((string)$value));
    return in_array($v, ['standard', 'dynamic', 'novo_usuario'], true) ? $v : 'standard';
}

function ensure_ticket_type_visibility_schema(PDO $conn): void {
  $columns = $conn->query("SHOW COLUMNS FROM ticket_types")->fetchAll(PDO::FETCH_COLUMN);
  if (!in_array('visibility_mode', $columns, true)) {
    $conn->exec("
      ALTER TABLE ticket_types
      ADD COLUMN visibility_mode VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all'
      AFTER color
    ");
  }
  if (!in_array('visibility_groups', $columns, true)) {
    $conn->exec("
      ALTER TABLE ticket_types
      ADD COLUMN visibility_groups VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL
      AFTER visibility_mode
    ");
  }
  if (!in_array('visibility_users', $columns, true)) {
    $conn->exec("
      ALTER TABLE ticket_types
      ADD COLUMN visibility_users TEXT COLLATE utf8mb4_general_ci DEFAULT NULL
      AFTER visibility_groups
    ");
  }
}

function normalize_visibility_mode($value): string {
  $mode = strtolower(trim((string)$value));
  return in_array($mode, ['groups', 'users', 'groups_users'], true) ? $mode : 'all';
}

function normalize_visibility_groups($value): string {
  if (is_array($value)) {
    $parts = $value;
  } else {
    $parts = preg_split('/[,;\s]+/', (string)$value);
  }
  $groups = [];
  foreach ($parts as $part) {
    $group = strtoupper(trim((string)$part));
    $group = preg_replace('/[^A-Z0-9_]+/', '', $group);
    if ($group !== '') {
      $groups[$group] = $group;
    }
  }
  return implode(',', array_values($groups));
}

function normalize_visibility_users($value): string {
  if (is_array($value)) {
    $parts = $value;
  } else {
    $parts = preg_split('/[,;\n\r]+/', (string)$value);
  }
  $users = [];
  foreach ($parts as $part) {
    $user = strtolower(trim((string)$part));
    $user = preg_replace('/\s+/', '', $user);
    if ($user !== '') {
      $users[$user] = $user;
    }
  }
  return implode(',', array_values($users));
}

try {
  $db = new Database();
  $conn = $db->getConnection();
  ensure_ticket_type_visibility_schema($conn);
  ensure_ticket_type_catalog_schema($conn);
} catch (Throwable $e) {
  json_out(['ok' => false, 'error' => 'Falha ao conectar no banco', 'detail' => $e->getMessage()], 500);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input  = ($method === 'GET') ? $_GET : read_input($method);

if ($method !== 'GET') {
  security_require_csrf_json(
    $_POST['csrf_token']
      ?? $_SERVER['HTTP_X_CSRF_TOKEN']
      ?? $_SERVER['HTTP_X_CSRF_TOKEN_LOWER']
      ?? ($input['csrf_token'] ?? null)
  );
}

try {

  // =========================
  // GET: LISTAR
  // =========================
  if ($method === 'GET') {
    $stmt = $conn->query("
      SELECT id, name, description, icon, color,
             responsible_group, form_type, dynamic_form_id, allow_confidential,
             visibility_mode, visibility_groups, visibility_users, sort_order, is_active
      FROM ticket_types
      WHERE is_active = 1
      ORDER BY sort_order ASC, id ASC
    ");
    $types = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // se pedir, também devolve motivos
    $withMotives = filter_var($input['with_motives'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if ($withMotives) {
      $ids = array_map(function($r) { return (int)$r['id']; }, $types);
      $map = [];

      if (count($ids)) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $q = $conn->prepare("
          SELECT id, ticket_type_id, name, sort_order, is_active
          FROM ticket_motives
          WHERE ticket_type_id IN ($in) AND is_active = 1
          ORDER BY ticket_type_id ASC, sort_order ASC, id ASC
        ");
        $q->execute($ids);

        while ($row = $q->fetch(PDO::FETCH_ASSOC)) {
          $tid = (int)$row['ticket_type_id'];
          if (!isset($map[$tid])) $map[$tid] = [];
          $map[$tid][] = $row;
        }
      }

      foreach ($types as &$t) {
        $tid = (int)$t['id'];
        $t['motivos'] = $map[$tid] ?? [];
      }
      unset($t);
    }

    json_out(['ok' => true, 'data' => $types]);
  }

  // =========================
  // POST: CRIAR ou REORDER
  // =========================
  if ($method === 'POST') {

    // REORDER
    if (($input['action'] ?? '') === 'reorder') {
      $order = $input['order'] ?? [];
      if (!is_array($order) || count($order) === 0) {
        json_out(['ok' => false, 'error' => 'Ordem inválida'], 400);
      }

      $conn->beginTransaction();
      $stmt = $conn->prepare("UPDATE ticket_types SET sort_order = ? WHERE id = ?");

      $i = 1;
      foreach ($order as $id) {
        $id = (int)$id;
        if ($id <= 0) continue;
        $stmt->execute([$i, $id]);
        $i++;
      }

      $conn->commit();
      json_out(['ok' => true, 'message' => 'Ordem atualizada.']);
    }

    // CRIAR (com motivos opcional)
    $name  = trim((string)($input['name'] ?? ''));
    $icon  = trim((string)($input['icon'] ?? 'help'));
    $color = normalize_color($input['color'] ?? '#6c757d');
    $description = trim((string)($input['description'] ?? ''));
    $responsibleGroup = trim((string)($input['responsible_group'] ?? ''));
    $formType = normalize_form_type($input['form_type'] ?? 'standard');
    $dynamicFormId = $formType === 'dynamic' ? (int)($input['dynamic_form_id'] ?? 0) : null;
    $allowConfidential = filter_var($input['allow_confidential'] ?? 1, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    $visibilityMode = normalize_visibility_mode($input['visibility_mode'] ?? 'all');
    $visibilityGroups = normalize_visibility_groups($input['visibility_groups'] ?? '');
    $visibilityUsers = normalize_visibility_users($input['visibility_users'] ?? '');
    if ($visibilityMode === 'all') {
      $visibilityGroups = '';
      $visibilityUsers = '';
    } elseif ($visibilityMode === 'groups') {
      $visibilityUsers = '';
    } elseif ($visibilityMode === 'users') {
      $visibilityGroups = '';
    }

    // motivos pode vir como "motivos" ou "reasons"
    $motivos = $input['motivos'] ?? ($input['reasons'] ?? null);
    $motivos = normalize_motivos($motivos);

    if ($name === '') {
      json_out(['ok' => false, 'error' => 'Nome é obrigatório'], 400);
    }

    if ($icon === '') {
      $icon = 'help';
    }

    $conn->beginTransaction();

    $next = $conn->query("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM ticket_types")->fetch(PDO::FETCH_ASSOC);
    $sort = (int)($next['n'] ?? 1);

    $stmt = $conn->prepare("
      INSERT INTO ticket_types
        (name, description, icon, color, responsible_group, form_type, dynamic_form_id, allow_confidential,
         visibility_mode, visibility_groups, visibility_users, sort_order, is_active)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
    ");
    $stmt->execute([$name, $description ?: null, $icon, $color, $responsibleGroup ?: null, $formType, $dynamicFormId, $allowConfidential, $visibilityMode, $visibilityGroups, $visibilityUsers, $sort]);

    $typeId = (int)$conn->lastInsertId();

    if (count($motivos)) {
      $ins = $conn->prepare("
        INSERT INTO ticket_motives (ticket_type_id, name, sort_order, is_active)
        VALUES (?, ?, ?, 1)
      ");
      $i = 1;
      foreach ($motivos as $m) {
        $ins->execute([$typeId, $m, $i]);
        $i++;
      }
    }

    $conn->commit();

    json_out([
      'ok' => true,
      'id' => $typeId,
      'message' => 'Tipo criado.',
      'color' => $color,
      'motivos_saved' => count($motivos)
    ]);
  }

  // =========================
  // PUT: EDITAR (e opcionalmente trocar motivos)
  // =========================
  if ($method === 'PUT') {
    $id    = (int)($input['id'] ?? 0);
    $name  = trim((string)($input['name'] ?? ''));
    $icon  = trim((string)($input['icon'] ?? ''));
    $color = trim((string)($input['color'] ?? ''));
    $description = array_key_exists('description', $input) ? trim((string)$input['description']) : null;
    $responsibleGroup = array_key_exists('responsible_group', $input) ? trim((string)$input['responsible_group']) : null;
    $formTypeInput = array_key_exists('form_type', $input) ? normalize_form_type($input['form_type']) : null;
    $dynamicFormId = array_key_exists('dynamic_form_id', $input) ? ((int)$input['dynamic_form_id'] ?: null) : null;
    $allowConfidential = array_key_exists('allow_confidential', $input) ? (filter_var($input['allow_confidential'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : null;
    $visibilityMode = array_key_exists('visibility_mode', $input) ? normalize_visibility_mode($input['visibility_mode']) : null;
    $visibilityGroups = array_key_exists('visibility_groups', $input) ? normalize_visibility_groups($input['visibility_groups']) : null;
    $visibilityUsers = array_key_exists('visibility_users', $input) ? normalize_visibility_users($input['visibility_users']) : null;

    $motivos = $input['motivos'] ?? ($input['reasons'] ?? null);
    $motivosNormalized = is_null($motivos) ? null : normalize_motivos($motivos);

    if ($id <= 0) {
      json_out(['ok' => false, 'error' => 'ID inválido'], 400);
    }

    $conn->beginTransaction();

    // atualiza campos se vierem
    $fields = [];
    $values = [];

    if ($name !== '') {
      $fields[] = "name = ?";
      $values[] = $name;
    }

    if ($description !== null) {
      $fields[] = "description = ?";
      $values[] = $description ?: null;
    }

    if ($icon !== '') {
      $fields[] = "icon = ?";
      $values[] = $icon;
    }

    if ($color !== '') {
      $fields[] = "color = ?";
      $values[] = normalize_color($color);
    }

    if ($responsibleGroup !== null) {
      $fields[] = "responsible_group = ?";
      $values[] = $responsibleGroup ?: null;
    }

    if ($formTypeInput !== null) {
      $fields[] = "form_type = ?";
      $values[] = $formTypeInput;
      $fields[] = "dynamic_form_id = ?";
      $values[] = $formTypeInput === 'dynamic' ? $dynamicFormId : null;
    }

    if ($allowConfidential !== null) {
      $fields[] = "allow_confidential = ?";
      $values[] = $allowConfidential;
    }

    if ($visibilityMode !== null) {
      $fields[] = "visibility_mode = ?";
      $values[] = $visibilityMode;
      $fields[] = "visibility_groups = ?";
      $values[] = in_array($visibilityMode, ['groups', 'groups_users'], true) ? (string)$visibilityGroups : '';
      $fields[] = "visibility_users = ?";
      $values[] = in_array($visibilityMode, ['users', 'groups_users'], true) ? (string)$visibilityUsers : '';
    }

    if ($fields) {
      $values[] = $id;
      $sql = "UPDATE ticket_types SET " . implode(", ", $fields) . " WHERE id = ?";
      $stmt = $conn->prepare($sql);
      $stmt->execute($values);
    }

    // se veio motivos no payload, substitui tudo
    if (is_array($motivosNormalized)) {
      $del = $conn->prepare("DELETE FROM ticket_motives WHERE ticket_type_id = ?");
      $del->execute([$id]);

      if (count($motivosNormalized)) {
        $ins = $conn->prepare("
          INSERT INTO ticket_motives (ticket_type_id, name, sort_order, is_active)
          VALUES (?, ?, ?, 1)
        ");
        $i = 1;
        foreach ($motivosNormalized as $m) {
          $ins->execute([$id, $m, $i]);
          $i++;
        }
      }
    }

    $conn->commit();

    json_out([
      'ok' => true,
      'message' => 'Tipo atualizado.',
      'motivos_saved' => is_array($motivosNormalized) ? count($motivosNormalized) : null
    ]);
  }

  // =========================
  // DELETE: SOFT ou HARD
  // =========================
  if ($method === 'DELETE') {
    $id = (int)($input['id'] ?? 0);
    $hardRequested = filter_var($input['hard'] ?? false, FILTER_VALIDATE_BOOLEAN);

    if ($id <= 0) {
      json_out(['ok' => false, 'error' => 'ID inválido'], 400);
    }

    // existe?
    $ex = $conn->prepare("SELECT id, name, is_active FROM ticket_types WHERE id = ?");
    $ex->execute([$id]);
    $row = $ex->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
      json_out(['ok' => false, 'error' => 'Tipo não encontrado'], 404);
    }

    if ($hardRequested) {
      // tenta descobrir qual coluna existe em chamados: ticket_type_id OU type_id
      $col = null;
      $q = $conn->query("SHOW COLUMNS FROM chamados");
      $cols = $q->fetchAll(PDO::FETCH_ASSOC);
      $names = array_map(function($c) { return $c['Field']; }, $cols);

      if (in_array('ticket_type_id', $names, true)) {
        $col = 'ticket_type_id';
      } elseif (in_array('type_id', $names, true)) {
        $col = 'type_id';
      }

      if ($col) {
        $check = $conn->prepare("SELECT COUNT(*) AS total FROM chamados WHERE {$col} = ?");
        $check->execute([$id]);
        $total = (int)($check->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        if ($total > 0) {
          json_out([
            'ok' => false,
            'error' => "Não dá pra apagar: este tipo está em uso em $total chamado(s). Use desativar (soft).",
            'in_use' => true,
            'count' => $total
          ], 409);
        }
      }

      $conn->beginTransaction();
      // se tiver motivos, FK com CASCADE já apaga; mas por segurança:
      $conn->prepare("DELETE FROM ticket_motives WHERE ticket_type_id = ?")->execute([$id]);
      $conn->prepare("DELETE FROM ticket_types WHERE id = ?")->execute([$id]);
      $conn->commit();

      json_out(['ok' => true, 'mode' => 'hard', 'message' => 'Apagado permanentemente do banco.']);
    }

    // soft delete
    $upd = $conn->prepare("UPDATE ticket_types SET is_active = 0 WHERE id = ?");
    $upd->execute([$id]);

    json_out(['ok' => true, 'mode' => 'soft', 'message' => 'Tipo desativado (soft delete).']);
  }

  json_out(['ok' => false, 'error' => 'Método não suportado'], 405);

} catch (Throwable $e) {
  if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
    $conn->rollBack();
  }

  json_out([
    'ok' => false,
    'error' => 'Erro no servidor',
    'detail' => $e->getMessage()
  ], 500);
}
