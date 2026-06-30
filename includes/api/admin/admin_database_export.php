<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/DatabaseSqlExporter.php';
require_once __DIR__ . '/../../classes/DatabaseSchemaExporter.php';

security_start_session();

function database_export_file_allowed($file)
{
    $base = realpath(__DIR__ . '/../../..');
    $dumpRoot = realpath($base . '/includes/exports/database_dumps');
    $schemaRoot = realpath($base . '/includes/exports/database_schema');
    $real = realpath($file);

    return $real
        && is_file($real)
        && (
            ($dumpRoot && strpos($real, $dumpRoot) === 0)
            || ($schemaRoot && strpos($real, $schemaRoot) === 0)
        );
}

function database_export_is_system_update_context(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
        && (string)($_POST['context'] ?? '') === 'system_update'
        && Permissions::canManageSystemUpdates();
}

function database_export_register_download_token(string $filename): string
{
    $token = bin2hex(random_bytes(16));
    if (empty($_SESSION['database_export_download_tokens']) || !is_array($_SESSION['database_export_download_tokens'])) {
        $_SESSION['database_export_download_tokens'] = array();
    }

    $_SESSION['database_export_download_tokens'][$filename] = array(
        'token' => hash('sha256', $token),
        'expires_at' => time() + 900,
    );

    return $token;
}

function database_export_download_token_valid(string $filename, string $token): bool
{
    if ($filename === '' || $token === '' || empty($_SESSION['database_export_download_tokens'][$filename])) {
        return false;
    }

    $entry = $_SESSION['database_export_download_tokens'][$filename];
    if (!is_array($entry) || (int)($entry['expires_at'] ?? 0) < time()) {
        unset($_SESSION['database_export_download_tokens'][$filename]);
        return false;
    }

    return hash_equals((string)($entry['token'] ?? ''), hash('sha256', $token));
}

if (isset($_GET['action']) && $_GET['action'] === 'list') {
    security_require_technical_export_json();
    security_require_technical_export_unlock_json();

    $root = realpath(__DIR__ . '/../../..');
    $dumpDir    = $root . '/includes/exports/database_dumps';
    $schemaDir  = $root . '/includes/exports/database_schema';

    $exports = [];

    foreach ([$dumpDir, $schemaDir] as $dir) {
        if (!is_dir($dir)) continue;
        foreach (glob($dir . '/*.sql') ?: [] as $file) {
            $filename = basename($file);
            if (!preg_match('/^(dump|schema)_[A-Za-z0-9_\-]+_\d{8}_\d{6}\.sql$/', $filename)) continue;
            $size = filesize($file);
            $exports[] = [
                'filename'       => $filename,
                'size'           => $size,
                'size_formatted' => number_format($size / 1024 / 1024, 2, ',', '.') . ' MB',
                'created_at'     => date('d/m/Y H:i', filemtime($file)),
                'download_url'   => 'includes/api/admin/admin_database_export.php?download=' . rawurlencode($filename),
            ];
        }
    }

    usort($exports, fn($a, $b) => strcmp($b['filename'], $a['filename']));

    security_json(['success' => true, 'data' => $exports]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    security_require_technical_export_json();
    security_require_technical_export_unlock_json();
    security_require_post_json();
    security_require_csrf_json(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');

    $filename = basename((string)($_POST['file'] ?? ''));
    if (!preg_match('/^(dump|schema)_[A-Za-z0-9_\-]+_\d{8}_\d{6}\.sql$/', $filename)) {
        security_json(['success' => false, 'message' => 'Nome de arquivo inválido.'], 400);
        exit;
    }

    $isSchema = strpos($filename, 'schema_') === 0;
    $file = realpath(__DIR__ . '/../../exports/' . ($isSchema ? 'database_schema' : 'database_dumps') . '/' . $filename);

    if (!database_export_file_allowed($file)) {
        security_json(['success' => false, 'message' => 'Arquivo não encontrado.'], 404);
        exit;
    }

    unlink($file);
    security_json(['success' => true, 'message' => 'Arquivo excluído com sucesso.']);
    exit;
}

if (isset($_GET['download'])) {
    $filename = basename((string)$_GET['download']);
    if (!preg_match('/^(dump|schema)_[A-Za-z0-9_\-]+_\d{8}_\d{6}\.sql$/', $filename)) {
        http_response_code(400);
        exit('Arquivo inválido');
    }

    $downloadToken = (string)($_GET['token'] ?? '');
    if (!database_export_download_token_valid($filename, $downloadToken)) {
        security_require_technical_export_json();
        security_require_technical_export_unlock_json();
    }

    $isSchema = strpos($filename, 'schema_') === 0;
    $file = realpath(__DIR__ . '/../../exports/' . ($isSchema ? 'database_schema' : 'database_dumps') . '/' . $filename);
    if (!database_export_file_allowed($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($file)) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

security_require_technical_export_json();
$systemUpdateContext = database_export_is_system_update_context();
if (!$systemUpdateContext) {
    security_require_technical_export_unlock_json();
}
security_require_post_json();
security_require_csrf_json(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');

try {
    $mode = strtolower(trim((string)($_POST['mode'] ?? 'full')));
    if (!in_array($mode, array('structure', 'data', 'full'), true)) {
        $mode = 'full';
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco de dados.');
    }

    $root = realpath(__DIR__ . '/../../..');
    if ($mode === 'structure') {
        $exporter = new DatabaseSchemaExporter($conn, $root);
        $result = $exporter->export();
        if (empty($result['environment']) && class_exists('AppSettings')) {
            $result['environment'] = (string)AppSettings::get($conn, 'app_environment', '');
        }
        $result['mode'] = 'structure';
        $result['mode_label'] = 'Somente estrutura';
    } else {
        $exporter = new DatabaseSqlExporter($conn, $root);
        $result = $exporter->export(null, $mode === 'data' ? 'data' : 'full');
    }

    $sizeLabel = isset($result['size_label'])
        ? (string)$result['size_label']
        : number_format(((int)$result['size']) / 1024 / 1024, 2, ',', '.') . ' MB';

    $downloadUrl = 'includes/api/admin/admin_database_export.php?download=' . rawurlencode($result['filename']);
    if ($systemUpdateContext) {
        $downloadUrl .= '&token=' . rawurlencode(database_export_register_download_token((string)$result['filename']));
    }

    security_json(array(
        'success' => true,
        'message' => 'Banco de dados exportado com sucesso.',
        'database' => $result['database'],
        'filename' => $result['filename'],
        'environment' => $result['environment'] ?? '',
        'mode' => $result['mode'] ?? $mode,
        'mode_label' => $result['mode_label'] ?? 'Estrutura + dados',
        'relative_path' => $result['relative_path'],
        'size' => $result['size'],
        'size_label' => $sizeLabel,
        'generated_at' => $result['generated_at'],
        'download_url' => $downloadUrl,
        'expected_missing_tables' => $result['expected_missing_tables'] ?? array(),
        'expected_missing_tables_count' => $result['expected_missing_tables_count'] ?? 0,
        'warnings' => $result['warnings'] ?? array(),
    ));
} catch (Throwable $e) {
    error_log('Erro ao exportar base de dados: ' . $e->getMessage());
    security_json(array(
        'success' => false,
        'message' => 'Erro ao exportar base de dados: ' . $e->getMessage(),
    ), 500);
}
