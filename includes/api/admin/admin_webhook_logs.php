<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/WebhookManager.php';
require_once __DIR__ . '/../../classes/WebhookHandlerInterface.php';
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

    if ($method === 'GET') {
        $filters = [
            'endpoint_id' => (int)($_GET['endpoint_id'] ?? 0) ?: null,
            'status'      => $_GET['status'] ?? '',
            'from'        => $_GET['from'] ?? '',
            'to'          => $_GET['to'] ?? '',
            'page'        => (int)($_GET['page'] ?? 1),
        ];
        $result = $manager->getLogs(array_filter($filters, fn($v) => $v !== null && $v !== '' && $v !== 0));
        security_json(['success' => true] + $result);
    }

    security_require_post_json();
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    security_require_csrf_json($csrfToken);

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'prune') {
        $days    = max(7, (int)($_POST['days'] ?? 90));
        $deleted = $manager->pruneOldLogs($days);
        audit_log($conn, 'webhook_logs_prune', 'webhook_logs', null,
            "Logs limpos: {$deleted} registros anteriores a {$days} dias.");
        security_json(['success' => true, 'deleted' => $deleted]);
    }

    if ($action === 'retry') {
        $logId = (int)($_POST['log_id'] ?? 0);
        if ($logId <= 0) security_json(['success' => false, 'message' => 'ID inválido.'], 400);

        $logStmt = $conn->prepare("
            SELECT wl.id, wl.endpoint_id, wl.endpoint_slug, wl.payload_hash, wl.status
            FROM webhook_logs wl
            WHERE wl.id = :id AND wl.status = 'error'
            LIMIT 1
        ");
        $logStmt->execute([':id' => $logId]);
        $log = $logStmt->fetch(PDO::FETCH_ASSOC);

        if (!$log) security_json(['success' => false, 'message' => 'Log não encontrado ou status não é error.'], 404);

        $endpoint = $manager->get((int)$log['endpoint_id']);
        if (!$endpoint || !(int)$endpoint['is_active']) {
            security_json(['success' => false, 'message' => 'Endpoint não encontrado ou inativo.'], 404);
        }

        $handlerClass = $endpoint['handler_class'] ?? '';
        $handlerFile  = __DIR__ . '/../../classes/webhook_handlers/' . basename($handlerClass) . '.php';
        if (!file_exists($handlerFile)) {
            security_json(['success' => false, 'message' => 'Handler não encontrado.'], 500);
        }
        require_once $handlerFile;
        if (!class_exists($handlerClass) || !is_subclass_of($handlerClass, 'WebhookHandlerInterface')) {
            security_json(['success' => false, 'message' => 'Handler inválido.'], 500);
        }

        // Busca payload salvo na tabela do handler pelo payload_hash
        $payloadHash = (string)($log['payload_hash'] ?? '');
        $rawPayload  = null;
        if ($payloadHash !== '' && $handlerClass === 'SghBoletoHandler') {
            $ps = $conn->prepare("SELECT payload_raw FROM sgh_boleto_webhook_recebidos WHERE payload_hash = :h ORDER BY id DESC LIMIT 1");
            $ps->execute([':h' => $payloadHash]);
            $rawPayload = $ps->fetchColumn();
        }

        if ($rawPayload === null || $rawPayload === false) {
            security_json(['success' => false, 'message' => 'Payload original não encontrado para retry.'], 422);
        }

        $payload = json_decode((string)$rawPayload, true);
        if (!is_array($payload)) {
            security_json(['success' => false, 'message' => 'Payload inválido para retry.'], 422);
        }

        /** @var WebhookHandlerInterface $handler */
        $handler = new $handlerClass();
        $config  = json_decode((string)($endpoint['config_json'] ?? '{}'), true) ?: [];
        $result  = $handler->handle($conn, $payload, $config);

        $newStatus = $result['status'] ?? ($result['success'] ? 'processed' : 'error');
        $conn->prepare("UPDATE webhook_logs SET status = :s, error_msg = :e WHERE id = :id")
             ->execute([':s' => $newStatus, ':e' => ($result['message'] ?? null), ':id' => $logId]);

        audit_log($conn, 'webhook_retry', 'webhook_logs', $logId,
            "Retry do log #{$logId} (endpoint: {$log['endpoint_slug']}): {$newStatus}");

        security_json(['success' => (bool)$result['success'], 'new_status' => $newStatus, 'message' => $result['message'] ?? '']);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);

} catch (Throwable $e) {
    error_log('[admin_webhook_logs] ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro interno.'], 500);
}
