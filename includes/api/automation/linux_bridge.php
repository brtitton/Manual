<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AutomationQueue.php';
require_once __DIR__ . '/../../classes/AutomationAgent.php';

security_apply_headers();
header('Content-Type: application/json; charset=utf-8');

$configFile = __DIR__ . '/../../config/automation_config.json';

function bridge_config(string $configFile): array
{
    $default = [
        'settings' => [
            'enabled' => false,
            'api_key' => '',
            'default_ad_target' => 'cohab',
            'token_expiration_minutes' => 30,
        ],
        'automations' => [],
    ];
    if (!is_file($configFile)) {
        return $default;
    }
    $decoded = json_decode((string)file_get_contents($configFile), true);
    return is_array($decoded) ? array_replace_recursive($default, $decoded) : $default;
}

function bridge_header(string $name): string
{
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (isset($_SERVER[$serverKey])) {
        return trim((string)$_SERVER[$serverKey]);
    }
    if (function_exists('apache_request_headers')) {
        foreach (apache_request_headers() as $header => $value) {
            if (strtolower((string)$header) === strtolower($name)) {
                return trim((string)$value);
            }
        }
    }
    return '';
}

function bridge_body(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function bridge_connection(): PDO
{
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Banco de dados indisponivel.'], 500);
    }
    return $conn;
}

function bridge_enabled_automations(array $config): array
{
    $automations = $config['automations'] ?? [];
    if (!is_array($automations)) {
        return [];
    }

    return array_values(array_filter($automations, static function ($automation) {
        return is_array($automation) && !empty($automation['enabled']);
    }));
}

$config = bridge_config($configFile);
$settings = (array)($config['settings'] ?? []);

if (empty($settings['enabled'])) {
    security_json(['success' => false, 'message' => 'Automacao desativada no GLPI.'], 503);
}

$provided = bridge_header('X-Automation-Key');
if ($provided === '') {
    $auth = bridge_header('Authorization');
    if (stripos($auth, 'Bearer ') === 0) {
        $provided = trim(substr($auth, 7));
    }
}

$conn = bridge_connection();
$agent = null;
$agentRecordId = null;

if ($provided !== '') {
    $agent = AutomationAgent::getByKeyHash($conn, AutomationAgent::hashKey($provided));
    if ($agent) {
        $agentRecordId = (int)$agent['id'];
    }
}

if (!$agent) {
    $expected = trim((string)($settings['api_key'] ?? ''));
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        security_log_denied('Chave invalida na ponte do agente Python.', [
            'endpoint' => 'automation_linux_bridge',
            'ip' => security_client_ip(),
        ]);
        security_json(['success' => false, 'message' => 'Nao autorizado.'], 401);
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $stats = AutomationQueue::stats($conn);
    security_json([
        'success' => true,
        'service' => 'GLPI Automation Bridge',
        'mode' => 'agent_queue',
        'queue' => $stats['queue'],
        'last_agent' => $stats['last_agent'],
        'automations' => bridge_enabled_automations($config),
    ]);
}

if ($method !== 'POST') {
    security_json(['success' => false, 'message' => 'Metodo nao permitido.'], 405);
}

$body = bridge_body();
$action = (string)($body['action'] ?? 'poll');
$agentId = trim((string)($body['agent_id'] ?? 'agent-linux'));

if ($action === 'heartbeat') {
    AutomationQueue::heartbeat($conn, [
        'agent_id' => $agentId,
        'agent_record_id' => $agentRecordId,
        'hostname' => $body['hostname'] ?? '',
        'version' => $body['version'] ?? '',
        'status' => $body['status'] ?? 'online',
        'capabilities' => is_array($body['capabilities'] ?? null) ? $body['capabilities'] : [],
    ]);
    if ($agentRecordId !== null) {
        AutomationAgent::touch($conn, $agentRecordId, [
            'hostname' => $body['hostname'] ?? '',
            'version' => $body['version'] ?? '',
            'capabilities' => is_array($body['capabilities'] ?? null) ? $body['capabilities'] : [],
        ]);
    }
    security_json(['success' => true, 'message' => 'Heartbeat recebido.']);
}

if ($action === 'poll') {
    AutomationQueue::heartbeat($conn, [
        'agent_id' => $agentId,
        'agent_record_id' => $agentRecordId,
        'hostname' => $body['hostname'] ?? '',
        'version' => $body['version'] ?? '',
        'status' => 'online',
        'capabilities' => is_array($body['capabilities'] ?? null) ? $body['capabilities'] : [],
    ]);
    if ($agentRecordId !== null) {
        AutomationAgent::touch($conn, $agentRecordId, [
            'hostname' => $body['hostname'] ?? '',
            'version' => $body['version'] ?? '',
            'capabilities' => is_array($body['capabilities'] ?? null) ? $body['capabilities'] : [],
        ]);
    }

    $jobs = AutomationQueue::pull($conn, $agentId, (int)($body['limit'] ?? 5), $agentRecordId);
    security_json([
        'success' => true,
        'jobs' => $jobs,
        'settings' => [
            'default_ad_target' => $settings['default_ad_target'] ?? 'cohab',
            'token_expiration_minutes' => (int)($settings['token_expiration_minutes'] ?? 30),
        ],
        'automations' => bridge_enabled_automations($config),
    ]);
}

if ($action === 'complete') {
    $jobId = (int)($body['job_id'] ?? 0);
    if ($jobId <= 0) {
        security_json(['success' => false, 'message' => 'job_id invalido.'], 400);
    }

    $status = (string)($body['status'] ?? 'failed');
    $result = is_array($body['result'] ?? null) ? $body['result'] : [];
    $message = trim((string)($body['message'] ?? ''));
    AutomationQueue::complete($conn, $jobId, $agentId, $status, $result, $message);
    security_json(['success' => true, 'message' => 'Resultado registrado.']);
}

security_json(['success' => false, 'message' => 'Acao invalida.'], 400);
