<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_json();
require_once __DIR__ . '/includes/config/database.php';

header('Content-Type: application/json');

$tipo_id = isset($_GET['tipo_id']) ? (int)$_GET['tipo_id'] : 0;

if ($tipo_id <= 0) {
    echo json_encode([]);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

try {
    $stmt = $conn->prepare("
        SELECT id, name
        FROM ticket_motives
        WHERE ticket_type_id = :tipo_id AND is_active = 1
        ORDER BY sort_order ASC, name ASC
    ");
    $stmt->execute([':tipo_id' => $tipo_id]);
    $motivos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($motivos);
} catch (Throwable $e) {
    echo json_encode([]);
}
?>
