<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_require_admin_or_developer_json();

function webhook_admin_json($data, $status = 200)
{
    security_json($data, $status);
}

function webhook_admin_defaults()
{
    return array(
        'webhook_receiver_enabled' => '0',
        'webhook_receiver_token' => '',
        'webhook_receiver_allowed_ips' => '',
        'webhook_receiver_endpoint_url_custom' => '',
        'webhook_receiver_default_user_id' => '',
        'webhook_receiver_default_ticket_type_id' => '',
        'webhook_receiver_default_ticket_motive_id' => '',
        'webhook_receiver_duplicate_hours' => '24',
        'webhook_receiver_default_priority' => 'MEDIA',
        'webhook_receiver_auto_trigger_automation' => '1',
        'webhook_receiver_payload_example' => json_encode(array(
            'action' => 'create',
            'title' => 'Alerta externo',
            'description' => 'Falha detectada',
            'severity' => 'high',
            'host' => 'srv-01',
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
}

function webhook_admin_default_endpoint_url()
{
    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $script = str_replace('\\', '/', isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '');
    $basePath = preg_replace('~/includes/api/admin/[^/]+$~', '', $script);
    return ($https ? 'https' : 'http') . '://' . $host . rtrim($basePath, '/') . '/includes/api/automation/webhook_receiver.php';
}

function webhook_admin_endpoint_url(array $settings = null)
{
    $custom = $settings ? trim((string)($settings['webhook_receiver_endpoint_url_custom'] ?? '')) : '';
    return $custom !== '' ? $custom : webhook_admin_default_endpoint_url();
}

function webhook_admin_settings(PDO $conn)
{
    return AppSettings::getMany($conn, array_keys(webhook_admin_defaults()), webhook_admin_defaults());
}

function webhook_admin_mask_settings(array $settings)
{
    $token = (string)($settings['webhook_receiver_token'] ?? '');
    $settings['webhook_receiver_token'] = '';
    $settings['webhook_receiver_token_set'] = $token !== '1' && $token !== '';
    $settings['webhook_receiver_token_hint'] = $token !== '' ? substr($token, 0, 6) . '...' . substr($token, -4) : 'Nenhum token salvo';
    return $settings;
}

function webhook_admin_catalog(PDO $conn)
{
    $users = array();
    $types = array();
    $motives = array();

    try {
        $st = $conn->query("SELECT id, nome, email, usuario FROM usuarios WHERE ativo = 1 ORDER BY nome LIMIT 250");
        $users = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
    } catch (Throwable $e) {
        $users = array();
    }

    try {
        $st = $conn->query("SELECT id, name FROM ticket_types WHERE is_active = 1 ORDER BY sort_order, name");
        $types = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
    } catch (Throwable $e) {
        $types = array();
    }

    try {
        $st = $conn->query("SELECT id, ticket_type_id, name FROM ticket_motives WHERE is_active = 1 ORDER BY ticket_type_id, sort_order, name");
        $motives = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
    } catch (Throwable $e) {
        $motives = array();
    }

    return array(
        'users' => $users,
        'ticket_types' => $types,
        'ticket_motives' => $motives,
        'priorities' => array('BAIXA', 'MEDIA', 'ALTA'),
    );
}

function webhook_admin_bool($value)
{
    return in_array(strtolower(trim((string)$value)), array('1', 'true', 'on', 'yes', 'sim'), true) ? '1' : '0';
}

function webhook_admin_generate_token()
{
    return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn instanceof PDO) {
    webhook_admin_json(array('success' => false, 'message' => 'Falha na conexão com o banco.'), 500);
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $settings = webhook_admin_settings($conn);
    webhook_admin_json(array(
        'success' => true,
        'endpoint_url' => webhook_admin_endpoint_url($settings),
        'default_endpoint_url' => webhook_admin_default_endpoint_url(),
        'settings' => webhook_admin_mask_settings($settings),
        'options' => webhook_admin_catalog($conn),
        'examples' => array(
            'headers' => array('X-Glpi-Webhook-Token: <seu-token>'),
            'create' => array(
                'action' => 'create',
                'title' => 'Alerta externo',
                'description' => 'Descrição do evento',
                'severity' => 'high',
                'host' => 'servidor-01',
            ),
            'update' => array('action' => 'update', 'ticket_id' => 123, 'message' => 'Evento normalizado.'),
            'close' => array('action' => 'close', 'ticket_id' => 123, 'solution' => 'Incidente resolvido automaticamente.'),
        ),
    ));
}

if ($method !== 'POST') {
    webhook_admin_json(array('success' => false, 'message' => 'Método não permitido.'), 405);
}

$rawBody = (string)file_get_contents('php://input');
$body = json_decode($rawBody, true);
if (!is_array($body)) {
    webhook_admin_json(array('success' => false, 'message' => 'Corpo JSON inválido.'), 400);
}

$csrf = isset($body['csrf_token']) ? $body['csrf_token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');
security_require_csrf_json($csrf);

$action = (string)($body['action'] ?? '');
$current = webhook_admin_settings($conn);

if ($action === 'rotate_token') {
    $token = webhook_admin_generate_token();
    AppSettings::set($conn, 'webhook_receiver_token', $token, 'automation_webhook', 'Token do Webhook Receptor GLPI', $userId);
    webhook_admin_json(array(
        'success' => true,
        'message' => 'Token gerado e salvo com sucesso.',
        'token' => $token,
        'settings' => webhook_admin_mask_settings(webhook_admin_settings($conn)),
    ));
}

if ($action === 'test') {
    $settings = webhook_admin_settings($conn);
    $errors = array();
    if ((string)$settings['webhook_receiver_enabled'] !== '1') {
        $errors[] = 'O receptor está desativado.';
    }
    if (trim((string)$settings['webhook_receiver_token']) === '') {
        $errors[] = 'O token ainda não foi gerado.';
    }
    if ((int)$settings['webhook_receiver_duplicate_hours'] < 1) {
        $errors[] = 'A janela anti-duplicidade precisa ser maior que zero.';
    }

    if (!empty($errors)) {
        webhook_admin_json(array(
            'success' => false,
            'message' => implode(' ', $errors),
            'endpoint_url' => webhook_admin_endpoint_url($settings),
        ), 422);
    }

    webhook_admin_json(array(
        'success' => true,
        'message' => 'Configuração válida. O receptor está pronto para receber POST externo com X-Glpi-Webhook-Token.',
        'endpoint_url' => webhook_admin_endpoint_url($settings),
        'header' => 'X-Glpi-Webhook-Token',
    ));
}

if ($action === 'save') {
    $incoming = isset($body['settings']) && is_array($body['settings']) ? $body['settings'] : array();

    $priority = strtoupper(trim((string)($incoming['webhook_receiver_default_priority'] ?? $current['webhook_receiver_default_priority'])));
    if (!in_array($priority, array('BAIXA', 'MEDIA', 'ALTA'), true)) {
        $priority = 'MEDIA';
    }

    $duplicateHours = max(1, min(168, (int)($incoming['webhook_receiver_duplicate_hours'] ?? $current['webhook_receiver_duplicate_hours'])));
    $enabled = webhook_admin_bool($incoming['webhook_receiver_enabled'] ?? $current['webhook_receiver_enabled']);
    $token = trim((string)($incoming['webhook_receiver_token'] ?? ''));
    $endpointUrl = trim((string)($incoming['webhook_receiver_endpoint_url_custom'] ?? $current['webhook_receiver_endpoint_url_custom']));
    $payloadExample = trim((string)($incoming['webhook_receiver_payload_example'] ?? $current['webhook_receiver_payload_example']));

    if ($enabled === '1' && $token === '' && trim((string)$current['webhook_receiver_token']) === '') {
        webhook_admin_json(array('success' => false, 'message' => 'Nao foi salvo: gere ou informe um token antes de ativar o receptor.'), 422);
    }

    if ($endpointUrl !== '') {
        $parts = parse_url($endpointUrl);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!$parts || !in_array($scheme, array('http', 'https'), true) || empty($parts['host'])) {
            webhook_admin_json(array('success' => false, 'message' => 'Endpoint publico invalido. Use uma URL http:// ou https:// completa.'), 422);
        }
    }

    if ($payloadExample === '') {
        $payloadExample = webhook_admin_defaults()['webhook_receiver_payload_example'];
    }
    json_decode($payloadExample, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        webhook_admin_json(array('success' => false, 'message' => 'Payload minimo invalido: informe um JSON valido.'), 422);
    }

    $toSave = array(
        'webhook_receiver_enabled' => $enabled,
        'webhook_receiver_endpoint_url_custom' => $endpointUrl,
        'webhook_receiver_allowed_ips' => trim((string)($incoming['webhook_receiver_allowed_ips'] ?? '')),
        'webhook_receiver_default_user_id' => (string)max(0, (int)($incoming['webhook_receiver_default_user_id'] ?? 0)),
        'webhook_receiver_default_ticket_type_id' => (string)max(0, (int)($incoming['webhook_receiver_default_ticket_type_id'] ?? 0)),
        'webhook_receiver_default_ticket_motive_id' => (string)max(0, (int)($incoming['webhook_receiver_default_ticket_motive_id'] ?? 0)),
        'webhook_receiver_duplicate_hours' => (string)$duplicateHours,
        'webhook_receiver_default_priority' => $priority,
        'webhook_receiver_auto_trigger_automation' => webhook_admin_bool($incoming['webhook_receiver_auto_trigger_automation'] ?? $current['webhook_receiver_auto_trigger_automation']),
        'webhook_receiver_payload_example' => $payloadExample,
    );

    if ($token !== '') {
        $toSave['webhook_receiver_token'] = $token;
    }

    foreach ($toSave as $key => $value) {
        AppSettings::set($conn, $key, $value, 'automation_webhook', null, $userId);
    }

    $savedSettings = webhook_admin_settings($conn);
    webhook_admin_json(array(
        'success' => true,
        'message' => 'Webhook receptor salvo com sucesso.',
        'endpoint_url' => webhook_admin_endpoint_url($savedSettings),
        'default_endpoint_url' => webhook_admin_default_endpoint_url(),
        'settings' => webhook_admin_mask_settings($savedSettings),
        'options' => webhook_admin_catalog($conn),
    ));
}

webhook_admin_json(array('success' => false, 'message' => 'Ação inválida.'), 400);
