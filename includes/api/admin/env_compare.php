<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/EnvComparator.php';

security_start_session();
security_require_admin_or_developer_json();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método inválido.']);
    exit;
}

$csrf = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
security_require_csrf_json($csrf);

if (empty($_FILES['zip_dev']) || $_FILES['zip_dev']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'error' => 'Nenhum arquivo enviado ou erro no upload.']);
    exit;
}

$upload = $_FILES['zip_dev'];

// Validar extensão e MIME
$ext = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($upload['tmp_name']);

if ($ext !== 'zip' || !in_array($mime, ['application/zip', 'application/x-zip-compressed'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Arquivo deve ser um ZIP válido.']);
    exit;
}

if ($upload['size'] > 200 * 1024 * 1024) {
    echo json_encode(['ok' => false, 'error' => 'Arquivo excede 200 MB.']);
    exit;
}

// Grupos de extensão selecionados
$rawGroups = isset($_POST['groups']) ? (array)$_POST['groups'] : [];
$validGroups = array_keys(EnvComparator::$groups);
$groups = array_values(array_filter($rawGroups, fn($g) => in_array($g, $validGroups, true)));

// Extrair ZIP em diretório temporário isolado por sessão
$sessionId = session_id();
$tmpBase = sys_get_temp_dir() . '/glpi_env_' . substr(md5($sessionId), 0, 12);

// Limpar extração anterior desta sessão
if (is_dir($tmpBase)) {
    self_rmdir($tmpBase);
}

try {
    $devRoot = EnvComparator::extractZipSafe($upload['tmp_name'], $tmpBase);
    $prodRoot = realpath(__DIR__ . '/../../../');

    $result = EnvComparator::compare($devRoot, $prodRoot, $groups);

    // Guardar tmpBase e devRoot na sessão para uso pelo patch export
    $_SESSION['env_compare_tmp']  = $tmpBase;
    $_SESSION['env_compare_root'] = $devRoot;
    $_SESSION['env_compare_time'] = time();

    $counts = ['novo' => 0, 'modificado' => 0, 'apenas_prod' => 0, 'igual' => 0];
    foreach ($result as $r) {
        $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
    }

    echo json_encode(['ok' => true, 'files' => $result, 'counts' => $counts]);
} catch (Exception $e) {
    if (is_dir($tmpBase)) {
        self_rmdir($tmpBase);
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

function self_rmdir(string $dir): void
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
