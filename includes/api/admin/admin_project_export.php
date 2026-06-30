<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/ProjectArchiveExporter.php';

security_start_session();

function project_export_file_allowed($file)
{
    $base = realpath(__DIR__ . '/../../..');
    $root = realpath($base . '/includes/exports/project_archives');
    $real = realpath($file);

    return $root && $real && is_file($real) && strpos($real, $root) === 0;
}

if (isset($_GET['download'])) {
    security_require_technical_export_json();

    $filename = basename((string)$_GET['download']);
    if (!preg_match('/^(?:auto|glpi)_project_[a-z0-9_\\-]+_\d{8}_\d{6}\.(zip|tar\.gz)$/i', $filename)) {
        http_response_code(400);
        exit('Arquivo inválido');
    }

    $file = realpath(__DIR__ . '/../../exports/project_archives/' . $filename);
    if (!project_export_file_allowed($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $contentType = substr($file, -7) === '.tar.gz' ? 'application/gzip' : 'application/zip';
    header('Content-Type: ' . $contentType);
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

    // "Projeto completo": inclui pastas de dados (uploads/, imagens da KB).
    // (int) === 1 porque isset() retorna true mesmo quando o JS envia "0".
    $includeData = isset($_POST['include_data']) && (int)$_POST['include_data'] === 1;

    $exporter = new ProjectArchiveExporter($root, array(), $environment, $includeData);
    $result = $exporter->export();

    security_json(array(
        'success' => true,
        'message' => $includeData
            ? 'Projeto completo (com pastas de dados) exportado com sucesso.'
            : 'Diretório do projeto exportado com sucesso.',
        'include_data' => $includeData,
        'filename' => $result['filename'],
        'relative_path' => $result['relative_path'],
        'size' => $result['size'],
        'size_label' => number_format($result['size'] / 1024 / 1024, 2, ',', '.') . ' MB',
        'source_bytes' => isset($result['source_bytes']) ? $result['source_bytes'] : 0,
        'source_label' => isset($result['source_bytes']) ? number_format($result['source_bytes'] / 1024 / 1024, 2, ',', '.') . ' MB' : '-',
        'files' => $result['files'],
        'skipped' => $result['skipped'],
        'format' => $result['format'],
        'environment' => isset($result['environment']) ? $result['environment'] : '',
        'excluded_paths' => isset($result['excluded_paths']) ? $result['excluded_paths'] : array(),
        'preserved_empty_dirs' => isset($result['preserved_empty_dirs']) ? $result['preserved_empty_dirs'] : array(),
        'metadata_file' => isset($result['metadata_file']) ? $result['metadata_file'] : '',
        'generated_at' => $result['generated_at'],
        'download_url' => 'includes/api/admin/admin_project_export.php?download=' . rawurlencode($result['filename']),
    ));
} catch (Throwable $e) {
    error_log('Erro ao exportar diretório do projeto: ' . $e->getMessage());
    security_json(array(
        'success' => false,
        'message' => 'Erro ao exportar diretório do projeto: ' . $e->getMessage(),
    ), 500);
}
