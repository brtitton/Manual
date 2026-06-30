<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/DataArchiveExporter.php';

security_start_session();

function data_export_file_allowed($file)
{
    $base = realpath(__DIR__ . '/../../..');
    $root = realpath($base . '/includes/exports/data_archives');
    $real = realpath($file);
    return $root && $real && is_file($real) && strpos($real, $root) === 0;
}

if (isset($_GET['download'])) {
    security_require_technical_export_json();

    $filename = basename((string)$_GET['download']);
    if (!preg_match('/^glpi_data_[a-z0-9_\\-]+_\d{8}_\d{6}\.zip$/i', $filename)) {
        http_response_code(400);
        exit('Arquivo inválido');
    }
    $file = realpath(__DIR__ . '/../../exports/data_archives/' . $filename);
    if (!data_export_file_allowed($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($file)) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

security_require_technical_export_json();
security_require_post_json();
security_require_csrf_json(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');

try {
    $root = realpath(__DIR__ . '/../../..');
    $environment = '';
    try {
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            $environment = (string)AppSettings::get($conn, 'app_environment', '');
        }
    } catch (Throwable $settingsError) {
        $environment = '';
    }

    $exporter = new DataArchiveExporter($root, $environment);
    $result = $exporter->export();

    // Resumo legível por diretório (para a UI exibir)
    $perDirSummary = array();
    foreach ($result['data_dirs'] as $rel => $stats) {
        $perDirSummary[] = array(
            'path'        => $rel,
            'exists'      => !empty($stats['exists']),
            'files'       => (int)$stats['files'],
            'bytes'       => (int)$stats['bytes'],
            'size_label'  => number_format($stats['bytes'] / 1024 / 1024, 2, ',', '.') . ' MB',
        );
    }

    security_json(array(
        'success'       => true,
        'message'       => 'Dados exportados com sucesso.',
        'filename'      => $result['filename'],
        'relative_path' => $result['relative_path'],
        'size'          => $result['size'],
        'size_label'    => number_format($result['size'] / 1024 / 1024, 2, ',', '.') . ' MB',
        'source_bytes'  => $result['source_bytes'],
        'source_label'  => number_format($result['source_bytes'] / 1024 / 1024, 2, ',', '.') . ' MB',
        'files'         => $result['files'],
        'skipped'       => $result['skipped'],
        'environment'   => $result['environment'],
        'data_dirs'     => $perDirSummary,
        'metadata_file' => $result['metadata_file'],
        'generated_at'  => $result['generated_at'],
        'download_url'  => 'includes/api/admin/admin_data_export.php?download=' . rawurlencode($result['filename']),
    ));
} catch (Throwable $e) {
    error_log('Erro ao exportar dados: ' . $e->getMessage());
    security_json(array(
        'success' => false,
        'message' => 'Erro ao exportar dados: ' . $e->getMessage(),
    ), 500);
}
