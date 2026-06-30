<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
security_require_manage_knowledge_base_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

try {
    $id = $_POST['id'] ?? null;

    if (!$id) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'ID do artigo não informado'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $database = new Database();
    $db = $database->getConnection();

    // Remove os arquivos físicos dos anexos antes (o DELETE faz CASCADE nas linhas,
    // mas não nos arquivos — evita lixo em uploads/kb_attachments/<app>/).
    $baseDir = realpath(__DIR__ . '/../../../uploads/kb_attachments');
    if ($baseDir) {
        $axStmt = $db->prepare("SELECT stored_name FROM kb_attachments WHERE article_id = :id");
        $axStmt->execute(['id' => $id]);
        foreach ($axStmt->fetchAll(PDO::FETCH_COLUMN) as $stored) {
            $fp = realpath($baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string)$stored));
            // só apaga se o caminho resolvido estiver dentro da pasta de anexos
            if ($fp && strpos($fp, $baseDir) === 0 && is_file($fp)) {
                @unlink($fp);
            }
        }
    }

    $query = "DELETE FROM kb_articles WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->execute(['id' => $id]);

    echo json_encode([
        'success' => true,
        'message' => 'Artigo deletado com sucesso'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Erro ao deletar artigo KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao deletar artigo'
    ], JSON_UNESCAPED_UNICODE);
}
