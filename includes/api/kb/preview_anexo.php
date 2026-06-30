<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../security.php';
security_require_login_redirect('../../../Index.php');

try {
    $attachmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if (!$attachmentId) {
        http_response_code(400);
        die('ID do anexo não informado');
    }

    $database = new Database();
    $db = $database->getConnection();

    $query = "SELECT a.*, art.status
              FROM kb_attachments a
              INNER JOIN kb_articles art ON a.article_id = art.id
              WHERE a.id = :id";

    $stmt = $db->prepare($query);
    $stmt->execute(['id' => $attachmentId]);
    $attachment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$attachment || $attachment['status'] !== 'published') {
        if (function_exists('security_require_manage_knowledge_base_json')) {
            // Mantém a visualização pública restrita a publicados. Admin usa download/gestão.
        }
        http_response_code(404);
        die('Anexo não encontrado');
    }

    $uploadDir = __DIR__ . '/../../../uploads/kb_attachments/';
    $filePath = realpath($uploadDir . $attachment['stored_name']);
    $uploadRoot = realpath($uploadDir);

    if (!$filePath || !$uploadRoot || strpos($filePath, $uploadRoot) !== 0 || !is_file($filePath)) {
        error_log("[preview_anexo.php] Arquivo não encontrado: " . ($attachment['stored_name'] ?? ''));
        http_response_code(404);
        die('Arquivo não encontrado no servidor');
    }

    $allowedPreviewMimes = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/bmp',
        'image/x-ms-bmp',
        'image/webp',
        'text/plain',
    ];

    $mime = (string)($attachment['mime_type'] ?? 'application/octet-stream');
    if (!in_array($mime, $allowedPreviewMimes, true)) {
        http_response_code(415);
        die('Visualização não disponível para este tipo de arquivo');
    }

    $displayName = basename((string)$attachment['original_name']);
    $displayName = str_replace(["\r", "\n", '"'], '_', $displayName);

    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . $displayName . '"');
    header('Content-Length: ' . filesize($filePath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');

    if (ob_get_level()) {
        ob_end_clean();
    }

    readfile($filePath);
    exit;
} catch (Exception $e) {
    error_log("[preview_anexo.php] Erro: " . $e->getMessage());
    http_response_code(500);
    die('Erro ao visualizar arquivo');
}
