<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/DatabaseSchemaExporter.php';

security_start_session();

function schema_export_file_allowed($file): bool
{
    $base = realpath(__DIR__ . '/../../..');
    $root = realpath($base . '/includes/exports/database_schema');
    $real = realpath($file);

    return $root && $real && is_file($real) && strpos($real, $root) === 0;
}

if (isset($_GET['download'])) {
    security_require_technical_export_json();

    $filename = basename((string)$_GET['download']);
    if (!preg_match('/^schema_[A-Za-z0-9_-]+_\d{8}_\d{6}\.sql$/', $filename)) {
        http_response_code(400);
        exit('Arquivo inválido');
    }

    $file = realpath(__DIR__ . '/../../exports/database_schema/' . $filename);
    if (!schema_export_file_allowed($file)) {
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
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

try {
    $exporter = new DatabaseSchemaExporter();
    $result = $exporter->export();

    security_json([
        'success' => true,
        'message' => 'Estrutura do banco exportada com sucesso.',
        'filename' => $result['filename'],
        'relative_path' => $result['relative_path'],
        'database' => $result['database'],
        'tables' => $result['tables'],
        'size' => $result['size'],
        'size_label' => $result['size_label'],
        'generated_at' => $result['generated_at'],
        'download_url' => 'includes/api/admin/admin_database_schema_export.php?download=' . rawurlencode($result['filename']),
    ]);
} catch (Throwable $e) {
    error_log('Erro ao exportar estrutura do banco: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => 'Erro ao exportar estrutura do banco: ' . $e->getMessage(),
    ], 500);
}
