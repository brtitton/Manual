<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/SystemManifest.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_system_update_json();

function auditSystemManifest(string $action, string $description, array $metadata = []): void
{
    try {
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            audit_log($conn, $action, 'system_manifest', null, $description, $metadata);
        }
    } catch (Throwable $e) {
        error_log('[AUDIT] Falha ao auditar extrato de versão: ' . $e->getMessage());
    }
}

try {
    $service = new SystemManifest();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string)($_GET['action'] ?? $_POST['action'] ?? 'latest');

    if ($method === 'GET' && ($action === 'download' || $action === 'download_current')) {
        $file = $service->resolveDownloadFile((string)($_GET['file'] ?? ''), $action === 'download_current');

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Length: ' . filesize($file));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($file)) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    if ($method === 'GET') {
        $latest = $service->latest();
        security_json([
            'success' => true,
            'latest' => $latest,
        ]);
    }

    security_require_post_json();
    security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    if ($action === 'generate') {
        $result = $service->generateAndSave('manual_admin');
        auditSystemManifest('system_manifest_generate', 'Extrato de versão gerado manualmente.', [
            'path' => $result['path'] ?? '',
            'files' => $result['manifest']['summary']['files'] ?? null,
            'tables' => $result['manifest']['summary']['tables'] ?? null,
        ]);
        security_json([
            'success' => true,
            'result' => $result,
        ]);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('Erro no extrato de versão: ' . $e->getMessage());
    security_json(['success' => false, 'message' => $e->getMessage()], 500);
}
