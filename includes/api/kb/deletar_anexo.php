<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
security_require_manage_knowledge_base_json();
security_require_post_json();
security_require_csrf_json(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');

try {
    $attachmentId = (int)(isset($_POST['attachment_id']) ? $_POST['attachment_id'] : 0);

    if ($attachmentId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID de anexo inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $database = new Database();
    $db = $database->getConnection();

    // Buscar dados do arquivo para deletar do disco
    $stmt = $db->prepare("SELECT stored_name FROM kb_attachments WHERE id = ?");
    $stmt->execute([$attachmentId]);
    $attachment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$attachment) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Anexo não encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Deletar do banco
    $db->prepare("DELETE FROM kb_attachments WHERE id = ?")->execute([$attachmentId]);

    // Deletar arquivo do disco
    $filePath = __DIR__ . '/../../../uploads/kb_attachments/' . $attachment['stored_name'];
    if (is_file($filePath)) {
        @unlink($filePath);
    }

    echo json_encode(['success' => true, 'message' => 'Anexo removido com sucesso.'], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao deletar anexo KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao remover anexo.'], JSON_UNESCAPED_UNICODE);
}
