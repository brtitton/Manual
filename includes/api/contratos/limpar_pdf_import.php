<?php
/**
 * limpar_pdf_import.php — Remove de contratos_pdf_import/ os arquivos que o
 * vincular_pdf_auto.php já reportou como "sem contrato correspondente".
 * Evita que a pasta de importação fique acumulando PDFs que nunca vão casar
 * com um CPF/N° Contrato válido.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
security_require_csrf_json($body['csrf_token'] ?? '');

$arquivos = $body['arquivos'] ?? [];
if (!is_array($arquivos) || !count($arquivos)) {
    exit(json_encode(['success' => false, 'message' => 'Nenhum arquivo informado.']));
}

$importDir = realpath(__DIR__ . '/../../docs/contratos_pdf_import');
if (!$importDir || !is_dir($importDir)) {
    exit(json_encode(['success' => false, 'message' => 'Pasta de importação não encontrada.']));
}

$removidos = [];
$erros     = [];

foreach ($arquivos as $nome) {
    $nome = basename((string)$nome);
    if ($nome === '' || substr(strtolower($nome), -4) !== '.pdf') {
        continue;
    }

    $path = $importDir . DIRECTORY_SEPARATOR . $nome;
    $real = realpath($path);
    if (!$real || strpos($real, $importDir) !== 0 || !is_file($real)) {
        $erros[] = $nome;
        continue;
    }

    if (@unlink($real)) {
        $removidos[] = $nome;
    } else {
        $erros[] = $nome;
    }
}

echo json_encode([
    'success'   => true,
    'removidos' => $removidos,
    'erros'     => $erros,
]);
