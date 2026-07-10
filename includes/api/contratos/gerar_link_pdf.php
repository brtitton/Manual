<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/_boleto_link.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false]);
    exit;
}

$filename = basename(trim((string)($_GET['file'] ?? '')));
if ($filename === '') {
    echo json_encode(['success' => false, 'message' => 'Arquivo não informado.']);
    exit;
}

$dir = realpath(__DIR__ . '/../../docs/contratos_anexos/');
if (!$dir || !is_file($dir . DIRECTORY_SEPARATOR . $filename)) {
    echo json_encode(['success' => false, 'message' => 'Arquivo não encontrado.']);
    exit;
}

// Data específica enviada pelo front (YYYY-MM-DD) ou null → fallback 60 dias
$expTs = boleto_parse_date($_GET['date'] ?? '');
$link  = boleto_gerar_link($filename, $expTs);

echo json_encode([
    'success'   => true,
    'url'       => $link['url'],
    'exp_label' => $link['exp_label'],
    'filename'  => $filename,
]);
