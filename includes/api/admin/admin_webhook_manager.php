<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/WebhookManager.php';
require_once __DIR__ . '/../../audit.php';

security_require_admin_or_developer_json();

try {
    $db   = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Erro de conexão.'], 500);
    }

    $manager = new WebhookManager($conn);
    $method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $userId  = (int)($_SESSION['user_id'] ?? 0);

    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'handlers') {
            security_json(['success' => true, 'handlers' => WebhookManager::HANDLERS]);
        }
        if ($action === 'get' && !empty($_GET['id'])) {
            $ep = $manager->get((int)$_GET['id']);
            security_json($ep ? ['success' => true, 'endpoint' => $ep] : ['success' => false, 'message' => 'Não encontrado.'], $ep ? 200 : 404);
        }
        security_json(['success' => true, 'endpoints' => $manager->list()]);
    }

    security_require_post_json();
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    security_require_csrf_json($csrfToken);

    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $endpoint = $manager->save($_POST, $userId);
        $isNew = empty($_POST['id']) || (int)$_POST['id'] === 0;
        audit_log($conn, $isNew ? 'webhook_endpoint_create' : 'webhook_endpoint_update',
            'webhook_endpoints', (string)$endpoint['id'],
            ($isNew ? 'Endpoint criado' : 'Endpoint atualizado') . ': ' . ($endpoint['name'] ?? ''),
            ['slug' => $endpoint['slug'] ?? '', 'handler' => $endpoint['handler_class'] ?? '']
        );
        security_json(['success' => true, 'endpoint' => $endpoint]);
    }

    if ($action === 'toggle' && $id > 0) {
        $endpoint = $manager->toggle($id);
        audit_log($conn, 'webhook_endpoint_toggle', 'webhook_endpoints', (string)$id,
            'Status alterado: ' . ($endpoint['name'] ?? '#' . $id),
            ['is_active' => $endpoint['is_active'] ?? null]
        );
        security_json(['success' => true, 'endpoint' => $endpoint]);
    }

    if ($action === 'rotate_token' && $id > 0) {
        $existing = $manager->get($id);
        if (!$existing) security_json(['success' => false, 'message' => 'Endpoint não encontrado.'], 404);
        $token = $manager->rotateToken($id);
        audit_log($conn, 'webhook_token_rotate', 'webhook_endpoints', (string)$id,
            'Token rotacionado: ' . ($existing['name'] ?? '#' . $id));
        security_json(['success' => true] + $token);
    }

    if ($action === 'delete' && $id > 0) {
        $existing = $manager->get($id);
        $manager->delete($id);
        audit_log($conn, 'webhook_endpoint_delete', 'webhook_endpoints', (string)$id,
            'Endpoint excluído: ' . ($existing['name'] ?? '#' . $id));
        security_json(['success' => true]);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);

} catch (InvalidArgumentException $e) {
    security_json(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('[admin_webhook_manager] ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro interno.'], 500);
}
