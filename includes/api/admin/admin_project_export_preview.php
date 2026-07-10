<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/ProjectArchiveExporter.php';

security_start_session();
security_require_technical_export_json();

try {
    $root = realpath(__DIR__ . '/../../..');
    $exporter = new ProjectArchiveExporter($root);
    $entries = $exporter->previewDirectories();

    $includedBytes = 0;
    $excludedBytes = 0;
    foreach ($entries as $entry) {
        if ($entry['included']) {
            $includedBytes += $entry['size_bytes'];
        } else {
            $excludedBytes += $entry['size_bytes'];
        }
    }

    security_json(array(
        'success' => true,
        'entries' => $entries,
        'included_bytes' => $includedBytes,
        'excluded_bytes' => $excludedBytes,
    ));
} catch (Throwable $e) {
    error_log('Erro ao pré-visualizar diretórios do projeto: ' . $e->getMessage());
    security_json(array(
        'success' => false,
        'message' => 'Erro ao verificar diretórios: ' . $e->getMessage(),
    ), 500);
}
