<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
security_require_manage_knowledge_base_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

try {
    $articleId = filter_var($_POST['article_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$articleId || !isset($_FILES['file'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Dados inválidos'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $file = $_FILES['file'];

    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Erro no upload do arquivo'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || !is_readable($file['tmp_name'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Arquivo temporário inválido'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Validar tamanho (máx 10MB)
    if (($file['size'] ?? 0) <= 0 || $file['size'] > 10 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Arquivo vazio ou muito grande (máximo 10MB)'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $allowedMimes = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp'],
        'webp' => ['image/webp'],
        'txt' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
    ];

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowedMimes[$extension])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Tipo de arquivo não permitido'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
    if (!in_array($detectedMime, $allowedMimes[$extension], true)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'O conteúdo do arquivo não corresponde à extensão informada'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Conexão (também usada para resolver a aplicação do artigo)
    $database = new Database();
    $db = $database->getConnection();

    // Resolve a aplicação do artigo (artigo -> categoria -> aplicação) para
    // organizar os arquivos em subpasta por aplicação.
    $appSlug = '';
    try {
        $stApp = $db->prepare(
            "SELECT app.slug
             FROM kb_articles art
             JOIN kb_categories c   ON c.id = art.category_id
             JOIN kb_applications app ON app.id = c.application_id
             WHERE art.id = ? LIMIT 1"
        );
        $stApp->execute([$articleId]);
        $appSlug = (string)($stApp->fetchColumn() ?: '');
    } catch (Throwable $e) {
        $appSlug = '';
    }
    // sanitiza o slug para uso seguro em path
    $appSlug = preg_replace('/[^a-z0-9-]/', '', strtolower($appSlug));

    // Diretório base + subpasta da aplicação (se houver)
    $baseDir   = __DIR__ . '/../../../uploads/kb_attachments/';
    $uploadDir = $baseDir . ($appSlug !== '' ? $appSlug . '/' : '');
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    if (!is_writable($uploadDir)) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Pasta de upload sem permissão de escrita'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Gerar nome único. stored_name guarda o caminho relativo (com subpasta),
    // para preview/download/delete resolverem direto via baseDir . stored_name.
    $fileName   = uniqid('kb_') . '_' . time() . '.' . $extension;
    $storedName = ($appSlug !== '' ? $appSlug . '/' : '') . $fileName;
    $targetPath = $baseDir . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Erro ao salvar arquivo'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Salvar no banco (conexão $db já criada acima)
    $query = "INSERT INTO kb_attachments (article_id, original_name, stored_name, mime_type, file_size)
              VALUES (:article_id, :original_name, :stored_name, :mime_type, :file_size)";

    $stmt = $db->prepare($query);
    $stmt->execute([
        'article_id' => $articleId,
        'original_name' => basename((string)$file['name']),
        'stored_name' => $storedName,
        'mime_type' => $detectedMime,
        'file_size' => $file['size']
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Arquivo enviado com sucesso',
        'attachment_id' => $db->lastInsertId(),
        'stored_name' => $storedName
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao fazer upload de anexo KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao processar upload'
    ], JSON_UNESCAPED_UNICODE);
}
