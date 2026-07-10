<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) { http_response_code(403); exit('Acesso negado.'); }

$docsBase = realpath(__DIR__ . '/../../docs');
$diretorioParam = trim(str_replace('\\', '/', (string)($_GET['diretorio'] ?? '')), '/');
if ($diretorioParam === '') $diretorioParam = 'contratos_anexos';

$path = $docsBase . '/' . $diretorioParam . '/index.json';
$real = realpath($path);
if (!$real || strpos($real, $docsBase) !== 0 || !is_file($real)) {
    http_response_code(404); exit('index.json não encontrado. Execute a indexação primeiro.');
}
$path = $real;

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="contratos_pdf_index_' . date('Ymd_His') . '.json"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: no-store');
readfile($path);
