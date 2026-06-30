<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

try {
    $attachmentId = $_GET['id'] ?? null;

    if (!$attachmentId) {
        http_response_code(400);
        die('ID do anexo não informado');
    }

    $database = new Database();
    $db = $database->getConnection();

    // Buscar informações do anexo
    $query = "SELECT a.*, art.title as article_title, art.status AS article_status
              FROM kb_attachments a
              INNER JOIN kb_articles art ON a.article_id = art.id
              WHERE a.id = :id";

    $stmt = $db->prepare($query);
    $stmt->execute(['id' => $attachmentId]);
    $attachment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$attachment) {
        http_response_code(404);
        die('Anexo não encontrado');
    }

    if (($attachment['article_status'] ?? '') !== 'published' && !Permissions::canManageKnowledgeBase()) {
        http_response_code(403);
        die('Acesso negado ao anexo');
    }

    // Caminho do arquivo
    $uploadDir = __DIR__ . '/../../../uploads/kb_attachments/';
    $filePath = realpath($uploadDir . $attachment['stored_name']);
    $uploadRoot = realpath($uploadDir);

    if (!$filePath || !$uploadRoot || strpos($filePath, $uploadRoot) !== 0 || !is_file($filePath)) {
        error_log("[download_anexo.php] Arquivo não encontrado: " . ($attachment['stored_name'] ?? ''));
        http_response_code(404);
        die('Arquivo não encontrado no servidor');
    }

    $downloadName = basename((string)$attachment['original_name']);
    $downloadName = str_replace(["\r", "\n", '"'], '_', $downloadName);

    // Definir headers para download
    header('Content-Type: ' . $attachment['mime_type']);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($filePath));
    header('Cache-Control: private, max-age=3600');
    header('Pragma: public');

    // Limpar buffer de saída
    if (ob_get_level()) {
        ob_end_clean();
    }

    // Enviar arquivo
    readfile($filePath);

    error_log("[download_anexo.php] Download do anexo #{$attachmentId} por usuário ID: " . ($_SESSION['user_id'] ?? 'desconhecido'));

    exit;

} catch (Exception $e) {
    error_log("[download_anexo.php] Erro: " . $e->getMessage());
    http_response_code(500);
    die('Erro ao fazer download do arquivo');
}
