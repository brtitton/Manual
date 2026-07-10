<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$input = json_decode(file_get_contents('php://input'), true);

if (!security_validate_csrf($input['csrf_token'] ?? null)) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'CSRF inválido.']));
}

$jsonRaw = trim($input['json'] ?? '');
if ($jsonRaw === '') {
    exit(json_encode(['success' => false, 'message' => 'JSON vazio.']));
}

$parsed = json_decode($jsonRaw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    exit(json_encode(['success' => false, 'message' => 'JSON inválido: ' . json_last_error_msg()]));
}

if (empty($parsed['modulos']) || !is_array($parsed['modulos'])) {
    exit(json_encode(['success' => false, 'message' => 'Estrutura inválida: campo "modulos" ausente ou vazio.']));
}

$root      = realpath(__DIR__ . '/../../..');
$ausentes  = [];
foreach ($parsed['modulos'] as $m) {
    foreach (($m['arquivos'] ?? []) as $rel) {
        $abs = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($abs) && !is_dir($abs)) {
            $ausentes[] = $rel;
        }
    }
}

$manifestPath = __DIR__ . '/../../config/module_zip_manifest.json';
$saved = file_put_contents(
    $manifestPath,
    json_encode($parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
);

if ($saved === false) {
    exit(json_encode(['success' => false, 'message' => 'Falha ao salvar o manifesto.']));
}

echo json_encode([
    'success'  => true,
    'message'  => 'Catálogo salvo com sucesso.',
    'modulos'  => count($parsed['modulos']),
    'ausentes' => array_values(array_unique($ausentes)),
]);
