<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_tickets_json();

require_once __DIR__ . '/../../config/database.php';

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        throw new Exception('Falha na conexão com o banco.');
    }

    $sql = "
        SELECT id, nome, email, usuario, nivel, ativo
        FROM usuarios
        WHERE ativo = 1
          AND LOWER(COALESCE(nivel, '')) IN ('admin', 'desenvolvedor', 'developer', 'dev', 'tecnico', 'técnico')
        ORDER BY nome ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute();

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar técnicos.',
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
