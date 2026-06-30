<?php
require_once __DIR__ . '/../../security.php';
security_require_developer_json();

$file = isset($_GET['file']) ? basename($_GET['file']) : '';
if (!$file || !preg_match('/^modulos_[\w\-]+_\d{8}_\d{6}\.zip$/', $file)) {
    http_response_code(400);
    exit('Arquivo inválido');
}

$exportDir = realpath(__DIR__ . '/../../../') . '/includes/temp_exports/';
$filePath  = $exportDir . $file;

if (!file_exists($filePath)) {
    http_response_code(404);
    exit('Arquivo não encontrado');
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . filesize($filePath));
header('Pragma: no-cache');
header('Expires: 0');

readfile($filePath);

// Remove após download (arquivo temporário)
@unlink($filePath);
exit;
