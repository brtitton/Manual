<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false]);
    exit;
}

$dir   = __DIR__ . '/../../docs/contratos_anexos/';
$files = [];

if (is_dir($dir)) {
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $path = $dir . $f;
        if (is_file($path)) {
            $files[] = [
                'name' => $f,
                'size' => filesize($path),
                'path' => 'includes/docs/contratos_anexos/' . $f,
            ];
        }
    }
}

echo json_encode(['success' => true, 'files' => $files]);
