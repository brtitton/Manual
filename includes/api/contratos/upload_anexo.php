<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

if (empty($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Nenhum arquivo ou erro no upload.']);
    exit;
}

$allowed = ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'txt'];
$ext     = strtolower(pathinfo($_FILES['arquivo']['name'], PATHINFO_EXTENSION));

if (!in_array($ext, $allowed, true)) {
    echo json_encode(['success' => false, 'message' => 'Extensão não permitida. Use: ' . implode(', ', $allowed)]);
    exit;
}

// Valida o MIME real do conteúdo (não confia só na extensão do nome enviado).
$mimesPermitidos = [
    'pdf'  => ['application/pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'doc'  => ['application/msword', 'application/x-ole-storage', 'application/octet-stream'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    'xls'  => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/octet-stream'],
    'txt'  => ['text/plain'],
];
$mimeReal = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['arquivo']['tmp_name']);
if (!in_array($mimeReal, $mimesPermitidos[$ext] ?? [], true)) {
    echo json_encode(['success' => false, 'message' => "Conteúdo do arquivo não corresponde a .$ext (detectado: $mimeReal)."]);
    exit;
}

$destDirPath = __DIR__ . '/../../docs/contratos_anexos';
if (!is_dir($destDirPath) && !@mkdir($destDirPath, 0775, true) && !is_dir($destDirPath)) {
    echo json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar a pasta de destino.']);
    exit;
}
$destDir = realpath($destDirPath);

// Sanitiza o nome do arquivo
$safeName = preg_replace('/[^a-zA-Z0-9._\-]/', '_', basename($_FILES['arquivo']['name']));
$destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;

// Evita sobrescrever: adiciona sufixo se necessário
if (file_exists($destPath)) {
    $safeName = pathinfo($safeName, PATHINFO_FILENAME) . '_' . time() . '.' . $ext;
    $destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;
}

if (!move_uploaded_file($_FILES['arquivo']['tmp_name'], $destPath)) {
    echo json_encode(['success' => false, 'message' => 'Falha ao salvar o arquivo.']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Arquivo enviado com sucesso.',
    'name'    => $safeName,
    'path'    => 'includes/docs/contratos_anexos/' . $safeName,
    'size'    => filesize($destPath),
]);
