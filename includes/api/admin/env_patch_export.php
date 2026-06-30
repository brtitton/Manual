<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';

security_start_session();
security_require_admin_or_developer_json();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Método inválido.']);
    exit;
}

$csrf = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
security_require_csrf_json($csrf);

// Verificar sessão de comparação válida (TTL 1h)
if (
    empty($_SESSION['env_compare_root']) ||
    empty($_SESSION['env_compare_tmp']) ||
    empty($_SESSION['env_compare_time']) ||
    (time() - $_SESSION['env_compare_time']) > 3600
) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Sessão de comparação expirada. Faça o upload novamente.']);
    exit;
}

$devRoot = $_SESSION['env_compare_root'];
$tmpBase = $_SESSION['env_compare_tmp'];

if (!is_dir($devRoot)) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Arquivos temporários não encontrados. Faça o upload novamente.']);
    exit;
}

// Arquivos selecionados pelo usuário
$rawPaths = isset($_POST['paths']) ? (array)$_POST['paths'] : [];

if (empty($rawPaths)) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Nenhum arquivo selecionado.']);
    exit;
}

// Validar cada path: sem traversal, arquivo deve existir no devRoot
$safePaths = [];
foreach ($rawPaths as $rel) {
    $rel = ltrim(str_replace(['..', "\0", '\\'], ['', '', '/'], $rel), '/');
    if (empty($rel)) continue;
    $abs = $devRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $abs = realpath($abs);
    if (!$abs || strpos($abs, realpath($devRoot)) !== 0 || !is_file($abs)) continue;
    $safePaths[$rel] = $abs;
}

if (empty($safePaths)) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Nenhum arquivo válido para exportar.']);
    exit;
}

if (!class_exists('ZipArchive')) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'php-zip não disponível.']);
    exit;
}

$patchFile = tempnam(sys_get_temp_dir(), 'glpi_patch_') . '.zip';
$zip = new ZipArchive();
if ($zip->open($patchFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Não foi possível criar o ZIP do patch.']);
    exit;
}

foreach ($safePaths as $rel => $abs) {
    $zip->addFile($abs, $rel);
}

// Incluir manifesto com data, total de arquivos e lista
$manifest = [
    'gerado_em'       => date('Y-m-d H:i:s'),
    'total_arquivos'  => count($safePaths),
    'arquivos'        => array_keys($safePaths),
];
$zip->addFromString('PATCH_MANIFEST.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

$zip->close();

// Limpar tmp após gerar patch
if (is_dir($tmpBase)) {
    env_rmdir($tmpBase);
}
unset($_SESSION['env_compare_root'], $_SESSION['env_compare_tmp'], $_SESSION['env_compare_time']);

// Enviar para download
$filename = 'glpi_patch_' . date('Ymd_His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($patchFile));
header('Cache-Control: no-cache, no-store');
readfile($patchFile);
unlink($patchFile);
exit;

function env_rmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}
