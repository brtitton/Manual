<?php
/**
 * API de Exportação Profissional do Projeto
 *
 * Ações:
 * - export: Exportar projeto completo em ZIP
 * - download: Baixar export gerado
 * - list: Listar exports disponíveis
 * - delete: Deletar export antigo
 */

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/ProjectArchiveExporter.php';

security_start_session();
header('Content-Type: application/json; charset=utf-8');

function isValidProjectExportFilename(string $filename): bool {
    return preg_match('/^(?:auto|glpi)_project_[A-Za-z0-9_-]+_\d{8}_\d{6}\.(zip|tar\.gz)$/', $filename) === 1;
}

function legacyProjectExportDir(): string {
    $dir = realpath(__DIR__ . '/../../exports/project_archives');
    if ($dir && is_dir($dir)) {
        return $dir;
    }

    $path = __DIR__ . '/../../exports/project_archives';
    if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
        throw new RuntimeException('Não foi possível preparar o diretório de exportação.');
    }

    $dir = realpath($path);
    if (!$dir) {
        throw new RuntimeException('Diretório de exportação inválido.');
    }

    return $dir;
}

function legacyProjectExportEnvironment(): string {
    try {
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            return (string)AppSettings::get($conn, 'app_environment', '');
        }
    } catch (Throwable $e) {
        return '';
    }

    return '';
}

function legacyProjectExportFormatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max(0, (float)$bytes);

    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }

    return round($bytes, $precision) . ' ' . $units[$i];
}

try {
    security_require_developer_tools_json();

    $action = $_POST['action'] ?? $_GET['action'] ?? null;

    switch ($action) {
        case 'export':
            security_require_post_json();
            security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

            $includeVendor = isset($_POST['include_vendor']) && $_POST['include_vendor'] === '1';

            $root = realpath(__DIR__ . '/../../..');
            $extraExcluded = $includeVendor ? [] : ['vendor/'];
            $exporter = new ProjectArchiveExporter($root, $extraExcluded, legacyProjectExportEnvironment());
            $archive = $exporter->export(legacyProjectExportDir());
            $result = [
                'success' => true,
                'filename' => $archive['filename'],
                'filepath' => $archive['file'],
                'relative_path' => $archive['relative_path'],
                'size' => $archive['size'],
                'size_formatted' => legacyProjectExportFormatBytes($archive['size']),
                'format' => $archive['format'],
                'stats' => [
                    'total_files' => $archive['files'],
                    'total_dirs' => count($archive['preserved_empty_dirs'] ?? []),
                    'total_size' => $archive['source_bytes'] ?? 0,
                    'excluded_files' => $archive['skipped'],
                    'excluded_dirs' => 0,
                    'empty_dirs_preserved' => count($archive['preserved_empty_dirs'] ?? []),
                ],
                'metadata_file' => $archive['metadata_file'] ?? '',
                'excluded_paths' => $archive['excluded_paths'] ?? [],
            ];

            echo json_encode([
                'success' => true,
                'data' => $result,
                'message' => 'Projeto exportado com sucesso!'
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'download':
            $filename = $_GET['file'] ?? '';

            if (empty($filename) || !isValidProjectExportFilename($filename)) {
                throw new Exception('Nome de arquivo inválido');
            }

            $exportDir = legacyProjectExportDir();
            $filepath = $exportDir . '/' . $filename;

            if (!file_exists($filepath)) {
                throw new Exception('Arquivo não encontrado');
            }

            header('Content-Type: ' . (substr($filepath, -7) === '.tar.gz' ? 'application/gzip' : 'application/zip'));
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($filepath));
            readfile($filepath);
            exit;

        case 'list':
            $exportDir = legacyProjectExportDir();

            if (!is_dir($exportDir)) {
                echo json_encode([
                    'success' => true,
                    'data' => []
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $files = array_merge(
                glob($exportDir . '/auto_project_*_*.zip') ?: [],
                glob($exportDir . '/auto_project_*_*.tar.gz') ?: [],
                glob($exportDir . '/glpi_project_*_*.zip') ?: [],
                glob($exportDir . '/glpi_project_*_*.tar.gz') ?: []
            );
            $exports = [];

            foreach ($files as $file) {
                $exports[] = [
                    'filename' => basename($file),
                    'size' => filesize($file),
                    'size_formatted' => legacyProjectExportFormatBytes(filesize($file)),
                    'created_at' => date('Y-m-d H:i:s', filemtime($file))
                ];
            }

            // Ordenar por data (mais recente primeiro)
            usort($exports, function($a, $b) {
                return strcmp($b['created_at'], $a['created_at']);
            });

            echo json_encode([
                'success' => true,
                'data' => $exports
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'delete':
            security_require_post_json();
            security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

            $filename = $_POST['file'] ?? '';

            if (empty($filename) || !isValidProjectExportFilename($filename)) {
                throw new Exception('Nome de arquivo inválido');
            }

            $exportDir = legacyProjectExportDir();
            $filepath = $exportDir . '/' . $filename;

            if (!file_exists($filepath)) {
                throw new Exception('Arquivo não encontrado');
            }

            unlink($filepath);

            echo json_encode([
                'success' => true,
                'message' => 'Export deletado com sucesso'
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            throw new Exception('Ação inválida');
    }

} catch (Exception $e) {
    error_log("[export_project.php] Erro: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
