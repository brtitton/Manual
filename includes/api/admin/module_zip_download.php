<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) { http_response_code(403); exit('Acesso negado.'); }

$moduloId = trim($_GET['modulo'] ?? '');
if ($moduloId === '') { http_response_code(400); exit('Módulo não informado.'); }

$manifestPath = __DIR__ . '/../../config/module_zip_manifest.json';
if (!is_file($manifestPath)) { http_response_code(500); exit('Manifesto não encontrado.'); }

$manifest = json_decode(file_get_contents($manifestPath), true);
if (!$manifest) { http_response_code(500); exit('Manifesto inválido.'); }

$modulo = null;
foreach ($manifest['modulos'] as $m) {
    if ($m['id'] === $moduloId) { $modulo = $m; break; }
}
if (!$modulo) { http_response_code(404); exit('Módulo não encontrado.'); }

$root    = realpath(__DIR__ . '/../../..');
$tmpZip  = tempnam(sys_get_temp_dir(), 'glpi_mod_') . '.zip';
$zip     = new ZipArchive();

if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500); exit('Erro ao criar ZIP.');
}

$adicionados = [];
$ausentes    = [];

$arquivos = array_merge($modulo['arquivos'], $manifest['helpers_compartilhados'] ?? []);
$arquivos = array_unique($arquivos);

foreach ($arquivos as $rel) {
    $abs = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (is_file($abs)) {
        if (!in_array($rel, $adicionados, true)) {
            $zip->addFile($abs, $rel);
            $adicionados[] = $rel;
        }
    } else {
        $ausentes[] = $rel;
    }
}

// manifesto + README
$zip->addFromString('modulo_manifest.json', json_encode([
    'modulo'     => $modulo,
    'gerado_em'  => date('d/m/Y H:i:s'),
    'ausentes'   => $ausentes,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$zip->close();

$slug    = preg_replace('/[^a-z0-9_-]/', '_', $moduloId);
$fname   = 'modulo_' . $slug . '_' . date('Ymd_His') . '.zip';

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('Content-Length: ' . filesize($tmpZip));
header('Cache-Control: no-store');
readfile($tmpZip);
unlink($tmpZip);
exit;
