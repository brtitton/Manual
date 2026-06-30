<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ModuleDetailInventory.php';

security_start_session();
security_require_technical_export_json();
security_require_post_json();
security_require_csrf_json(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');

try {
    $db   = new Database();
    $conn = $db->getConnection();

    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco de dados.');
    }

    $root = realpath(__DIR__ . '/../../..');
    if (!$root) {
        throw new RuntimeException('Não foi possível localizar a raiz do projeto.');
    }

    $inventory = new ModuleDetailInventory($conn, $root);
    security_json($inventory->run());

} catch (Throwable $e) {
    error_log('Erro no detalhamento de módulos: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => 'Erro ao executar detalhamento: ' . $e->getMessage(),
    ], 500);
}
