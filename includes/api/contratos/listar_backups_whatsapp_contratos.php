<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

$backupDir = __DIR__ . '/../../../includes/backups';
$arquivos  = [];
if (is_dir($backupDir)) {
    foreach (glob($backupDir . '/whatsapp_contratos_*.sql') ?: [] as $path) {
        $arquivos[] = [
            'filename' => basename($path),
            'size'     => filesize($path),
            'created'  => date('Y-m-d H:i:s', filemtime($path)),
        ];
    }
}

usort($arquivos, fn($a, $b) => strcmp($b['created'], $a['created']));

echo json_encode(['success' => true, 'backups' => $arquivos]);
