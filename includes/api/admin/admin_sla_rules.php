<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../sla.php';
require_once __DIR__ . '/../../audit.php';

security_require_manage_sla_json();

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Erro de conexão com banco de dados.'], 500);
    }

    sla_seed_missing_rules($conn);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $types = $conn->query("
            SELECT id, name, icon, color
            FROM ticket_types
            WHERE is_active = 1
            ORDER BY sort_order ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $rules = $conn->query("
            SELECT ticket_type_id, priority, hours
            FROM ticket_sla_rules
            WHERE active = 1
            ORDER BY ticket_type_id ASC, FIELD(priority, 'ALTA', 'MEDIA', 'BAIXA')
        ")->fetchAll(PDO::FETCH_ASSOC);

        security_json([
            'success' => true,
            'types' => $types,
            'rules' => $rules,
        ]);
    }

    security_require_post_json();
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }
    security_require_csrf_json($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['csrf_token'] ?? $_POST['csrf_token'] ?? null));

    $rules = $payload['rules'] ?? [];
    if (!is_array($rules)) {
        security_json(['success' => false, 'message' => 'Regras inválidas.'], 400);
    }

    $conn->beginTransaction();
    $stmt = $conn->prepare("
        INSERT INTO ticket_sla_rules (ticket_type_id, priority, hours, active)
        VALUES (:ticket_type_id, :priority, :hours, 1)
        ON DUPLICATE KEY UPDATE hours = VALUES(hours), active = 1
    ");

    $saved = 0;
    foreach ($rules as $rule) {
        if (!is_array($rule)) {
            continue;
        }

        $typeId = (int)($rule['ticket_type_id'] ?? 0);
        $priority = sla_normalize_priority($rule['priority'] ?? '');
        $hours = max(1, min(8760, (int)($rule['hours'] ?? sla_default_hours($priority))));

        if ($typeId <= 0) {
            continue;
        }

        $stmt->execute([
            ':ticket_type_id' => $typeId,
            ':priority' => $priority,
            ':hours' => $hours,
        ]);
        $saved++;
    }

    $conn->commit();

    audit_ensure_table($conn);
    audit_log($conn, 'sla_rules_save', 'system', null, 'Regras de SLA configuráveis atualizadas.', ['rules_saved' => $saved]);

    security_json([
        'success' => true,
        'message' => 'Regras de SLA salvas com sucesso.',
        'saved' => $saved,
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    security_json(['success' => false, 'message' => 'Erro ao salvar regras de SLA: ' . $e->getMessage()], 500);
}
