<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
security_require_manage_ticket_types_json();

try {
    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->query("
        SELECT id, name, ticket_type_id
        FROM dynamic_forms
        WHERE is_active = 1
        ORDER BY name ASC
    ");
    $forms = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['ok' => true, 'data' => $forms], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('[ticket_types_forms_list] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Erro ao carregar formulários.']);
}
