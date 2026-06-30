<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/SqlDumpComparator.php';

security_start_session();
security_require_admin_or_developer_json();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método inválido.']);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';
security_require_csrf_json($csrf);

// Valida upload
if (empty($_FILES['sql_dump']) || $_FILES['sql_dump']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'error' => 'Nenhum arquivo enviado ou erro no upload.']);
    exit;
}

$file = $_FILES['sql_dump'];
$ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['sql', 'txt'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Apenas arquivos .sql são aceitos.']);
    exit;
}

// Aumenta limite de memória/tempo para dumps grandes
@ini_set('memory_limit', '256M');
@set_time_limit(120);

try {
    // Parseia dump do dev
    $devTables = SqlDumpComparator::parseDump($file['tmp_name']);
    if (empty($devTables)) {
        echo json_encode(['ok' => false, 'error' => 'Nenhuma tabela encontrada no dump. Verifique se é um dump MySQL válido.']);
        exit;
    }

    // Schema do banco de produção (ao vivo)
    $db  = new Database();
    $pdo = $db->getConnection();
    $prodTables = SqlDumpComparator::getProdSchema($pdo);

    // Compara
    $result = SqlDumpComparator::compare($devTables, $prodTables);

    echo json_encode([
        'ok'     => true,
        'tables' => $result['tables'],
        'counts' => $result['counts'],
        'total'  => count($result['tables']),
        'dev_file' => htmlspecialchars($file['name'], ENT_QUOTES),
    ]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Erro interno: ' . $e->getMessage()]);
}
