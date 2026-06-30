<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/SystemUpdatePackageExporter.php';

security_start_session();

function update_package_file_allowed($file): bool
{
    $base = realpath(__DIR__ . '/../../..');
    $root = realpath($base . '/includes/exports/update_packages');
    $real = realpath($file);

    return $root && $real && is_file($real) && strpos($real, $root) === 0;
}

if (isset($_GET['download'])) {
    security_require_system_update_json();

    $filename = basename((string)$_GET['download']);
    if (!preg_match('/^((?:auto|glpi)_update_package|(?:auto|glpi)_pacote_oficial_atualizacao_v[A-Za-z0-9_]+)_\d{8}_\d{6}\.zip$/', $filename)) {
        http_response_code(400);
        exit('Arquivo inválido');
    }

    $file = realpath(__DIR__ . '/../../exports/update_packages/' . $filename);
    if (!update_package_file_allowed($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($file)) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

security_require_system_update_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

try {
    $exporter = new SystemUpdatePackageExporter();
    $result = $exporter->export();

    security_json([
        'success' => true,
        'message' => 'Pacote oficial de atualização gerado com sucesso.',
        'filename' => $result['filename'],
        'relative_path' => $result['relative_path'],
        'size' => $result['size'],
        'size_label' => $result['size_label'],
        'sha256' => $result['sha256'],
        'generated_at' => $result['generated_at'],
        'project_files' => $result['project_files'],
        'schema_tables' => $result['schema_tables'],
        'manifest_files' => $result['manifest_files'],
        'app_version' => $result['app_version'] ?? '',
        'app_version_label' => $result['app_version_label'] ?? '',
        'download_url' => 'includes/api/admin/admin_update_package_export.php?download=' . rawurlencode($result['filename']),
    ]);
} catch (Throwable $e) {
    error_log('Erro ao gerar pacote oficial de atualização: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => 'Erro ao gerar pacote oficial de atualização: ' . $e->getMessage(),
    ], 500);
}
