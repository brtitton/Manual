<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

/* =========================
   CAMINHO BASE DO PROJETO
========================= */
$BASE_PATH = dirname(__DIR__, 3);
$UPLOAD_BASE = $BASE_PATH . '/uploads';
$UPLOAD_USER = $UPLOAD_BASE . '/usuarios';
$UPLOAD_DB = 'uploads/usuarios';

/* =========================
   JSON
========================= */
function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   VALIDAÇÕES
========================= */
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

if (!isset($_FILES['foto'])) {
    json_out(['success' => false, 'message' => 'Nenhum arquivo enviado'], 400);
}

$file = $_FILES['foto'];

/* =========================
   ERRO UPLOAD
========================= */
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    json_out(['success' => false, 'message' => 'Erro no upload'], 400);
}

if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || !is_readable($file['tmp_name'])) {
    json_out(['success' => false, 'message' => 'Arquivo temporário inválido'], 400);
}

/* =========================
   MIME
========================= */
$allowedMime = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']) ?: 'unknown';

if (!isset($allowedMime[$mime])) {
    json_out(['success' => false, 'message' => 'Formato de imagem inválido'], 400);
}

if (@getimagesize($file['tmp_name']) === false) {
    json_out(['success' => false, 'message' => 'Arquivo não é uma imagem válida'], 400);
}

/* =========================
   TAMANHO
========================= */
$maxSize = 5 * 1024 * 1024;

if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxSize) {
    json_out(['success' => false, 'message' => 'Arquivo vazio ou muito grande'], 400);
}

/* =========================
   DIRETÓRIO
========================= */
$userId = (int) $_SESSION['user_id'];
$ext = $allowedMime[$mime];

/* cria se não existir */
if (!is_dir($UPLOAD_USER)) {
    if (!mkdir($UPLOAD_USER, 0775, true)) {
        json_out(['success' => false, 'message' => 'Erro ao criar pasta'], 500);
    }
}

/* valida escrita */
if (!is_writable($UPLOAD_USER)) {
    json_out(['success' => false, 'message' => 'Sem permissão de escrita'], 500);
}

/* =========================
   NOME ARQUIVO
========================= */
try {
    $random = bin2hex(random_bytes(4));
} catch (Exception $e) {
    $random = uniqid();
}

$fileName = "user_{$userId}_" . date('Ymd_His') . "_{$random}.{$ext}";

$destFs = $UPLOAD_USER . '/' . $fileName;
$destDb = $UPLOAD_DB . '/' . $fileName;

/* =========================
   TMP
========================= */
if (!file_exists($file['tmp_name'])) {
    json_out(['success' => false, 'message' => 'Arquivo temporário não encontrado'], 500);
}

/* =========================
   MOVE
========================= */
if (!move_uploaded_file($file['tmp_name'], $destFs)) {
    json_out(['success' => false, 'message' => 'Erro ao salvar arquivo'], 500);
}

/* =========================
   BANCO
========================= */
$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    @unlink($destFs);
    json_out(['success' => false, 'message' => 'Erro conexão DB'], 500);
}

try {
    $stmtOld = $conn->prepare("SELECT foto FROM usuarios WHERE id = :id");
    $stmtOld->execute([':id' => $userId]);
    $oldPhoto = $stmtOld->fetchColumn();

    $stmt = $conn->prepare("UPDATE usuarios SET foto = :foto WHERE id = :id");
    $stmt->execute([
        ':foto' => $destDb,
        ':id'   => $userId
    ]);

    if (
        $oldPhoto &&
        $oldPhoto !== 'includes/logos/profile-img.png' &&
        strpos($oldPhoto, 'uploads/usuarios/') === 0
    ) {
        $oldFs = $BASE_PATH . '/' . $oldPhoto;
        if (is_file($oldFs)) {
            @unlink($oldFs);
        }
    }

    json_out([
        'success' => true,
        'message' => 'Upload realizado com sucesso',
        'foto' => $destDb
    ]);

} catch (Throwable $e) {
    @unlink($destFs);
    json_out([
        'success' => false,
        'message' => 'Erro ao salvar no banco'
    ], 500);
}
