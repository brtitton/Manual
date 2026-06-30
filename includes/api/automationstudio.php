<?php
declare(strict_types=1);

require_once __DIR__ . '/../security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/AutomationStudioRepository.php';
require_once __DIR__ . '/../classes/AutomationStudioEngine.php';
require_once __DIR__ . '/../classes/AutomationStudioAccessControl.php';

security_start_session();
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

function automationstudio_capability_for_action(string $action): ?string
{
    $map = [
        'save_connection' => 'can_manage_credentials',
        'save_block' => 'can_edit',
        'test_connection' => 'can_manage_credentials',
        'save_flow' => 'can_edit',
        'publish_flow' => 'can_publish',
        'validate_flow' => 'can_edit',
        'rollback_flow' => 'can_rollback',
        'execute_flow' => 'can_execute',
        'executions' => 'can_view_logs',
        'flow_versions' => 'can_edit',
        'flow_compare' => 'can_edit',
    ];
    return $map[$action] ?? null;
}

function automationstudio_public_error(Throwable $e): array
{
    $message = AutomationStudioSecretManager::maskText($e->getMessage());
    $status = 500;
    if ($e instanceof InvalidArgumentException) {
        $status = 422;
    } elseif (stripos($message, 'Permissao insuficiente') !== false) {
        $status = 403;
    } elseif ($e instanceof RuntimeException) {
        $status = 400;
    }
    if (preg_match('/SQLSTATE|PDOException|SELECT |INSERT |UPDATE |DELETE |C:\\\\|\/var\//i', $message)) {
        $message = 'Falha operacional no Automacao Studio. Consulte o log do servidor com o correlation_id.';
        $status = 500;
    }
    return ['message' => $message, 'status' => $status];
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) { throw new RuntimeException('Falha ao conectar ao banco de dados.'); }
    $repo = new AutomationStudioRepository($conn);
    $action = trim((string)($_POST['action'] ?? 'dashboard'));
    $payload = json_decode((string)($_POST['payload'] ?? '{}'), true);
    if (!is_array($payload)) { $payload = []; }
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $requiredCapability = automationstudio_capability_for_action($action);
    if ($requiredCapability !== null) { AutomationStudioAccessControl::assertCan($requiredCapability); }

    switch ($action) {
        case 'dashboard': security_json(['success' => true, 'data' => $repo->dashboard()]);
        case 'permissions': security_json(['success' => true, 'data' => $repo->permissionPayload()]);
        case 'schema_report': security_json(['success' => true, 'data' => $repo->schemaReport()]);
        case 'catalog': security_json(['success' => true, 'data' => $repo->catalog()]);
        case 'save_block': security_json(['success' => true, 'id' => $repo->saveBlock($payload, $userId)]);
        case 'connections': security_json(['success' => true, 'data' => $repo->connections()]);
        case 'save_connection': security_json(['success' => true, 'id' => $repo->saveConnection($payload, $userId)]);
        case 'test_connection': security_json(['success' => true, 'data' => $repo->testConnection((int)($payload['id'] ?? 0), $userId)]);
        case 'flows': security_json(['success' => true, 'data' => $repo->flows()]);
        case 'flow': security_json(['success' => true, 'data' => $repo->flow((int)($payload['id'] ?? 0))]);
        case 'flow_versions': security_json(['success' => true, 'data' => $repo->flowVersions((int)($payload['flow_id'] ?? 0))]);
        case 'flow_compare': security_json(['success' => true, 'data' => $repo->compareVersions((int)($payload['flow_id'] ?? 0), (int)($payload['left_version_id'] ?? 0), (int)($payload['right_version_id'] ?? 0))]);
        case 'rollback_flow': security_json(['success' => true, 'version_id' => $repo->rollbackFlow((int)($payload['flow_id'] ?? 0), (int)($payload['version_id'] ?? 0), $userId)]);
        case 'save_flow': security_json(['success' => true, 'id' => $repo->saveFlow($payload, $userId, false)]);
        case 'publish_flow': security_json(['success' => true, 'id' => $repo->saveFlow($payload, $userId, true)]);
        case 'validate_flow': security_json(['success' => true, 'data' => AutomationStudioEngine::validateFlow($payload['flow_json'] ?? [])]);
        case 'execute_flow':
            $version = $repo->publishedVersion((int)($payload['flow_id'] ?? 0));
            if (!$version) { throw new RuntimeException('Publique o fluxo antes de executar.'); }
            $engine = new AutomationStudioEngine();
            security_json(['success' => true, 'data' => $engine->execute($repo, (int)$payload['flow_id'], $version, is_array($payload['context'] ?? null) ? $payload['context'] : [], $userId)]);
        case 'executions': security_json(['success' => true, 'data' => $repo->latestExecutions()]);
        default: security_json(['success' => false, 'message' => 'Acao invalida.'], 400);
    }
} catch (Throwable $e) {
    $correlation = bin2hex(random_bytes(8));
    error_log('[AutomationStudio][' . $correlation . '] ' . AutomationStudioSecretManager::maskText($e->getMessage()));
    $public = automationstudio_public_error($e);
    security_json(['success' => false, 'message' => $public['message'], 'correlation_id' => $correlation], $public['status']);
}

