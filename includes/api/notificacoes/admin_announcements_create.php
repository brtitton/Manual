<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_announcements_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';

try {
    $title        = trim($_POST['titulo'] ?? '');
    $message      = trim($_POST['mensagem'] ?? '');
    $type         = trim($_POST['tipo'] ?? 'global');
    $targetType   = trim($_POST['destino'] ?? 'all');
    $targetUserId = (int)($_POST['user_id'] ?? 0);
    $createdBy    = (int)($_SESSION['user_id'] ?? 0);

    if ($title === '' || $message === '') {
        throw new Exception('Preencha título e mensagem.');
    }

    if ($createdBy <= 0) {
        throw new Exception('Usuário admin inválido.');
    }

    if ($targetType === 'user' && $targetUserId <= 0) {
        throw new Exception('Informe um usuário válido.');
    }

    $imagePath = null;

    if (
        isset($_FILES['imagem']) &&
        is_array($_FILES['imagem']) &&
        ($_FILES['imagem']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ) {
        $file = $_FILES['imagem'];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new Exception('Erro no upload da imagem. Código: ' . ($file['error'] ?? 'desconhecido'));
        }

        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('Arquivo de imagem inválido.');
        }

        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new Exception('A imagem deve ter no máximo 5MB.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $permitidos = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($permitidos[$mime])) {
            throw new Exception('Formato inválido. Use JPG, PNG ou WEBP.');
        }

        if (@getimagesize($file['tmp_name']) === false) {
            throw new Exception('O arquivo enviado não é uma imagem válida.');
        }

        $ext = $permitidos[$mime];

        // 3 níveis acima: notificacoes/ → api/ → includes/ → projeto root
        $uploadDir = dirname(__DIR__, 3) . '/uploads/avisos/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                throw new Exception('Não foi possível criar a pasta de upload.');
            }
        }

        if (!is_writable($uploadDir)) {
            throw new Exception('Pasta de upload sem permissão de escrita.');
        }

        $newName = 'aviso_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $fullPath = $uploadDir . $newName;

        if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
            throw new Exception('Falha ao salvar a imagem.');
        }

        $imagePath = 'uploads/avisos/' . $newName;
    }

    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare("
        INSERT INTO admin_announcements
        (title, message, image, type, target_type, target_user_id, created_by, created_at, is_active)
        VALUES
        (:title, :message, :image, :type, :target_type, :target_user_id, :created_by, NOW(), 1)
    ");

    $stmt->execute([
        ':title'          => $title,
        ':message'        => $message,
        ':image'          => $imagePath,
        ':type'           => $type,
        ':target_type'    => $targetType,
        ':target_user_id' => $targetType === 'user' ? $targetUserId : null,
        ':created_by'     => $createdBy
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Aviso enviado com sucesso.',
        'image'   => $imagePath
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
