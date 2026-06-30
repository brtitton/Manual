<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AutomationQueue.php';
require_once __DIR__ . '/../../classes/AutomationAgent.php';

security_start_session();
header('Content-Type: application/json; charset=utf-8');
security_require_admin_or_developer_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$configFile = __DIR__ . '/../../config/automation_config.json';

function automation_default_config(): array
{
    return [
        'settings' => [
            'enabled' => false,
            'integration_mode' => 'agent_queue',
            'api_base_url' => '',
            'api_key' => '',
            'category_name' => 'Alteracao de Senha',
            'default_ad_target' => 'cohab',
            'token_expiration_minutes' => 30,
            'glpi_tech_id' => '',
            'dry_run_expected' => true,
            'absence_start_time' => '00:00',
            'absence_return_time' => '00:01',
            'absence_ticket_status' => 'AGENDADO',
            'absence_reply_with_return_password' => true,
            'notes' => '',
        ],
        'automations' => [],
        'updated_at' => null,
        'updated_by' => null,
    ];
}

function automation_read_config(string $configFile): array
{
    if (!is_file($configFile)) {
        return automation_default_config();
    }

    $decoded = json_decode((string)file_get_contents($configFile), true);
    if (!is_array($decoded)) {
        return automation_default_config();
    }

    return array_replace_recursive(automation_default_config(), $decoded);
}

function automation_public_config(array $config): array
{
    $apiKeySet = !empty($config['settings']['api_key']);
    $config['settings']['api_key'] = '';
    $config['settings']['api_key_set'] = $apiKeySet;
    $config['settings']['integration_mode'] = 'agent_queue';
    return $config;
}

function automation_write_config(string $configFile, array $config): void
{
    $dir = dirname($configFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($configFile, $json . PHP_EOL, LOCK_EX) === false) {
        security_json(['success' => false, 'message' => 'Não foi possivel salvar a configuração de automação.'], 500);
    }
}

function automation_sanitize_settings(array $settings, array $currentSettings): array
{
    $apiKey = trim((string)($settings['api_key'] ?? ''));
    if ($apiKey === '') {
        $apiKey = (string)($currentSettings['api_key'] ?? '');
    }

    return [
        'enabled' => !empty($settings['enabled']),
        'integration_mode' => 'agent_queue',
        'api_base_url' => trim((string)($settings['api_base_url'] ?? '')),
        'api_key' => $apiKey,
        'category_name' => trim((string)($settings['category_name'] ?? 'Alteracao de Senha')),
        'default_ad_target' => in_array(($settings['default_ad_target'] ?? ''), ['cohab', 'camg'], true) ? $settings['default_ad_target'] : 'cohab',
        'token_expiration_minutes' => max(5, min(1440, (int)($settings['token_expiration_minutes'] ?? 30))),
        'glpi_tech_id' => trim((string)($settings['glpi_tech_id'] ?? '')),
        'dry_run_expected' => !empty($settings['dry_run_expected'] ?? $currentSettings['dry_run_expected'] ?? true),
        'absence_start_time' => automation_clean_time((string)($settings['absence_start_time'] ?? $currentSettings['absence_start_time'] ?? '00:00'), '00:00'),
        'absence_return_time' => automation_clean_time((string)($settings['absence_return_time'] ?? $currentSettings['absence_return_time'] ?? '00:01'), '00:01'),
        'absence_ticket_status' => 'AGENDADO',
        'absence_reply_with_return_password' => !empty($settings['absence_reply_with_return_password'] ?? $currentSettings['absence_reply_with_return_password'] ?? true),
        'notes' => trim((string)($settings['notes'] ?? '')),
    ];
}

function automation_catalog(): array
{
    return [
        ['code' => 'RESET_SENHA', 'label' => 'Reset de senha', 'domains' => ['auto', 'cohab', 'camg'], 'description' => 'Altera senha no AD e registra resultado.'],
        ['code' => 'DESBLOQUEIO_AD', 'label' => 'Desbloqueio AD', 'domains' => ['cohab'], 'description' => 'Desbloqueia usuário apenas no AD COHAB.'],
        ['code' => 'BLOQUEIO_AD', 'label' => 'Bloqueio AD', 'domains' => ['cohab'], 'description' => 'Bloqueia usuário apenas no AD COHAB.'],
        ['code' => 'MONITOR_DESBLOQUEIO_CAMG', 'label' => 'Monitor desbloqueio CAMG', 'domains' => ['camg'], 'description' => 'Verifica usuários CAMG especificos de tempos em tempos e desbloqueia somente se estiverem bloqueados.'],
        ['code' => 'FERIAS', 'label' => 'Ferias', 'domains' => ['auto'], 'description' => 'Agenda bloqueio COHAB, troca CAMG no inicio e retorno as 00:01.'],
        ['code' => 'ATESTADO', 'label' => 'Atestado', 'domains' => ['auto'], 'description' => 'Mesmo comportamento operacional de ferias.'],
        ['code' => 'AFASTAMENTO', 'label' => 'Afastamento', 'domains' => ['auto'], 'description' => 'Mesmo comportamento operacional de ferías.'],
        ['code' => 'REMANEJAMENTO', 'label' => 'Remanejamento', 'domains' => ['auto'], 'description' => 'Abre/encaminha demandas relacionadas a mudança de setor.'],
        ['code' => 'ABERTURA_EMAIL', 'label' => 'Abertura de e-mail', 'domains' => ['auto', 'camg'], 'description' => 'Prepara fluxo de criação/liberação de conta de e-mail.'],
        ['code' => 'CRIACAO_USUARIO', 'label' => 'Criacao de usuario', 'domains' => ['auto', 'cohab', 'camg'], 'description' => 'Cria ou prepara conta conforme regra aprovada.'],
        ['code' => 'DESLIGAMENTO', 'label' => 'Desligamento', 'domains' => ['auto'], 'description' => 'Fluxo controlado para desligamento e retirada de acessos.'],
        ['code' => 'IGNORAR', 'label' => 'Ignorar', 'domains' => ['auto'], 'description' => 'Não cria job para o agente.'],
    ];
}

function automation_catalog_item(string $code): ?array
{
    $code = strtoupper(trim($code));
    foreach (automation_catalog() as $item) {
        if ($item['code'] === $code) {
            return $item;
        }
    }
    return null;
}

function automation_clean_time(string $value, string $default): string
{
    $value = trim($value);
    return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : $default;
}

function automation_clean_status(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value) ?? '';
    return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
}

function automation_is_absence_code(string $code): bool
{
    return in_array($code, ['FERIAS', 'ATESTADO', 'AFASTAMENTO'], true);
}

function automation_is_camg_unlock_monitor(string $code): bool
{
    return $code === 'MONITOR_DESBLOQUEIO_CAMG';
}

function automation_default_response_template(string $code): string
{
    if (automation_is_absence_code($code)) {
        return 'Retorno processado pela automaçãao. Senha provisória: {{senha_provisoria}}. COHAB desbloqueado e CAMG atualizado.';
    }

    if (automation_is_camg_unlock_monitor($code)) {
        return 'Monitoramento CAMG executado. Usuários verificados: {{usuarios_verificados}}. Desbloqueios realizados: {{desbloqueios_realizados}}.';
    }

    if ($code === 'RESET_SENHA') {
        return 'Solicitação processada pela automação. Siga as orientações enviadas.';
    }

    return 'Solicitação processada pela automação. Resultado: {{resultado}}.';
}

function automation_clean_login_list($value): array
{
    if (is_array($value)) {
        $raw = implode("\n", array_map('strval', $value));
    } else {
        $raw = (string)$value;
    }

    $items = preg_split('/[\r\n,;]+/', $raw) ?: [];
    $clean = [];
    foreach ($items as $item) {
        $login = strtolower(trim((string)$item));
        $login = preg_replace('/[^a-z0-9._@\-\\\\]/', '', $login) ?? '';
        if ($login !== '') {
            $clean[$login] = $login;
        }
    }

    return array_values($clean);
}

function automation_sanitize_custom_fields(string $code, array $fields): array
{
    if (automation_is_camg_unlock_monitor($code)) {
        $users = automation_clean_login_list($fields['camg_user_logins'] ?? '');
        if (!$users) {
            security_json(['success' => false, 'message' => 'Informe ao menos um usuário CAMG para monitorar.'], 400);
        }

        return [
            'interval_minutes' => max(1, min(1440, (int)($fields['interval_minutes'] ?? 15))),
            'camg_user_logins' => $users,
            'check_locked_only' => true,
            'policy' => 'CAMG_DESBLOQUEAR_SOMENTE_SE_BLOQUEADO',
        ];
    }

    if (!automation_is_absence_code($code)) {
        return [];
    }

    return [
        'schedule_start_time' => automation_clean_time((string)($fields['schedule_start_time'] ?? '00:00'), '00:00'),
        'schedule_return_time' => automation_clean_time((string)($fields['schedule_return_time'] ?? '00:01'), '00:01'),
        'start_policy' => 'COHAB_BLOQUEAR_CAMG_SENHA_ALEATORIA',
        'return_policy' => 'CAMG_TROCAR_SENHA_RESPONDER_COHAB_DESBLOQUEAR',
        'return_reply_with_password' => !array_key_exists('return_reply_with_password', $fields) || !empty($fields['return_reply_with_password']),
    ];
}

function automation_sanitize_rule(array $rule): array
{
    $name = trim((string)($rule['name'] ?? ''));
    $category = trim((string)($rule['category_name'] ?? ''));

    if ($name === '' || $category === '') {
        security_json(['success' => false, 'message' => 'Nome e categoria da automação são obrigatorios.'], 400);
    }

    $now = date('c');
    $code = strtoupper(trim((string)($rule['automation_code'] ?? 'RESET_SENHA')));
    $catalogItem = automation_catalog_item($code);
    if (!$catalogItem) {
        security_json(['success' => false, 'message' => 'Tipo de automação invalido.'], 400);
    }

    $adTarget = in_array(($rule['ad_target'] ?? ''), ['auto', 'cohab', 'camg'], true) ? $rule['ad_target'] : 'auto';
    if (automation_is_camg_unlock_monitor($code)) {
        $adTarget = 'camg';
    }
    if (!in_array($adTarget, $catalogItem['domains'], true)) {
        security_json(['success' => false, 'message' => 'Destino AD nao permitido para este tipo de automação.'], 400);
    }

    $executorType = (string)($rule['executor_type'] ?? 'python_agent');
    if (!in_array($executorType, ['python_agent', 'n8n_webhook', 'hybrid'], true)) {
        $executorType = 'python_agent';
    }

    $n8nWebhookType = (string)($rule['n8n_webhook_type'] ?? '');
    if (!in_array($n8nWebhookType, ['', 'user_create', 'group_access', 'email_create', 'vpn', 'custom'], true)) {
        $n8nWebhookType = '';
    }

    $webhookUrl = trim((string)($rule['webhook_url'] ?? ''));
    if (strlen($webhookUrl) > 255) {
        $webhookUrl = substr($webhookUrl, 0, 255);
    }
    if ($webhookUrl !== '' && !filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
        security_json(['success' => false, 'message' => 'Webhook customizado invalido. Informe uma URL completa.'], 400);
    }

    $ticketStatusOnCreate = automation_clean_status((string)($rule['ticket_status_on_create'] ?? ''));
    $ticketStatusOnSuccess = automation_clean_status((string)($rule['ticket_status_on_success'] ?? ''));
    if (automation_is_absence_code($code) && $ticketStatusOnCreate === '') {
        $ticketStatusOnCreate = 'AGENDADO';
    }
    if (automation_is_camg_unlock_monitor($code)) {
        $ticketStatusOnCreate = '';
        $ticketStatusOnSuccess = '';
    }

    $responseTemplate = trim((string)($rule['response_template'] ?? ''));
    if ($responseTemplate === '') {
        $responseTemplate = automation_default_response_template($code);
    }

    return [
        'id' => preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($rule['id'] ?? 'auto_' . bin2hex(random_bytes(6)))),
        'name' => $name,
        'automation_code' => $code,
        'automation_label' => (string)$catalogItem['label'],
        'category_name' => $category,
        'ticket_type_id' => max(0, (int)($rule['ticket_type_id'] ?? 0)),
        'ticket_type_name' => trim((string)($rule['ticket_type_name'] ?? $category)),
        'ticket_motive_id' => max(0, (int)($rule['ticket_motive_id'] ?? 0)),
        'ticket_motive_name' => trim((string)($rule['ticket_motive_name'] ?? '')),
        'enabled' => !empty($rule['enabled']),
        'executor_type' => $executorType,
        'executor_agent_id' => max(0, (int)($rule['executor_agent_id'] ?? 0)),
        'n8n_webhook_type' => $n8nWebhookType,
        'webhook_url' => $webhookUrl,
        'email_source' => in_array(($rule['email_source'] ?? ''), ['requester_email', 'ticket_field'], true) ? $rule['email_source'] : 'requester_email',
        'login_source' => in_array(($rule['login_source'] ?? ''), ['requester_login', 'ticket_field'], true) ? $rule['login_source'] : 'requester_login',
        'ad_target' => $adTarget,
        'auto_execute' => !empty($rule['auto_execute']),
        'approval_required' => !empty($rule['approval_required']),
        'reply_requester' => !empty($rule['reply_requester']),
        'close_ticket_on_success' => !empty($rule['close_ticket_on_success']),
        'ticket_status_on_create' => $ticketStatusOnCreate,
        'ticket_status_on_success' => $ticketStatusOnSuccess,
        'response_template' => $responseTemplate,
        'custom_fields' => automation_sanitize_custom_fields($code, (array)($rule['custom_fields'] ?? [])),
        'max_attempts' => max(1, min(10, (int)($rule['max_attempts'] ?? 3))),
        'keywords' => trim((string)($rule['keywords'] ?? '')),
        'description' => trim((string)($rule['description'] ?? '')),
        'created_at' => (string)($rule['created_at'] ?? $now),
        'updated_at' => $now,
    ];
}

function automation_connection(): PDO
{
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Banco de dados indisponivel para automação.'], 500);
    }
    return $conn;
}

function automation_ticket_catalog(PDO $conn): array
{
    $stmt = $conn->query("
        SELECT id, name, icon, sort_order
          FROM ticket_types
         WHERE is_active = 1
         ORDER BY sort_order ASC, id ASC
    ");
    $types = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $ids = array_map(static fn($row) => (int)$row['id'], $types);
    $motivesByType = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $motiveStmt = $conn->prepare("
            SELECT id, ticket_type_id, name, sort_order
              FROM ticket_motives
             WHERE is_active = 1
               AND ticket_type_id IN ($in)
             ORDER BY ticket_type_id ASC, sort_order ASC, id ASC
        ");
        $motiveStmt->execute($ids);
        while ($row = $motiveStmt->fetch(PDO::FETCH_ASSOC)) {
            $typeId = (int)$row['ticket_type_id'];
            if (!isset($motivesByType[$typeId])) {
                $motivesByType[$typeId] = [];
            }
            $motivesByType[$typeId][] = [
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
            ];
        }
    }

    return array_map(static function ($type) use ($motivesByType) {
        $id = (int)$type['id'];
        return [
            'id' => $id,
            'name' => (string)$type['name'],
            'icon' => (string)($type['icon'] ?? ''),
            'motives' => $motivesByType[$id] ?? [],
        ];
    }, $types);
}

function automation_status_catalog(PDO $conn): array
{
    try {
        $stmt = $conn->query("
            SELECT id, name, slug, sort_order
              FROM ticket_statuses
             WHERE is_active = 1
             ORDER BY sort_order ASC, id ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }

    if (!$rows) {
        $rows = [
            ['id' => 0, 'name' => 'Aberto', 'slug' => 'aberto'],
            ['id' => 0, 'name' => 'Em Andamento', 'slug' => 'em_andamento'],
            ['id' => 0, 'name' => 'Aguardando', 'slug' => 'aguardando'],
            ['id' => 0, 'name' => 'Agendado', 'slug' => 'agendado'],
            ['id' => 0, 'name' => 'Resolvido', 'slug' => 'resolvido'],
            ['id' => 0, 'name' => 'Cancelado', 'slug' => 'cancelado'],
        ];
    }

    return array_map(static function ($row) {
        $name = trim((string)($row['name'] ?? ''));
        return [
            'id' => (int)($row['id'] ?? 0),
            'name' => $name,
            'slug' => (string)($row['slug'] ?? ''),
            'value' => automation_clean_status($name),
        ];
    }, $rows);
}

function automation_hydrate_ticket_binding(PDO $conn, array $rule): array
{
    $typeId = (int)($rule['ticket_type_id'] ?? 0);
    $motiveId = (int)($rule['ticket_motive_id'] ?? 0);

    if ($typeId > 0) {
        $stmt = $conn->prepare("SELECT id, name FROM ticket_types WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$typeId]);
        $type = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$type) {
            security_json(['success' => false, 'message' => 'Tipo de chamado selecionado nao existe ou esta inativo.'], 400);
        }
        $rule['ticket_type_id'] = (int)$type['id'];
        $rule['ticket_type_name'] = (string)$type['name'];
        $rule['category_name'] = (string)$type['name'];
    }

    if ($motiveId > 0) {
        $stmt = $conn->prepare("
            SELECT id, ticket_type_id, name
              FROM ticket_motives
             WHERE id = ?
               AND is_active = 1
             LIMIT 1
        ");
        $stmt->execute([$motiveId]);
        $motive = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$motive) {
            security_json(['success' => false, 'message' => 'Motivo selecionado nao existe ou esta inativo.'], 400);
        }
        if ($typeId > 0 && (int)$motive['ticket_type_id'] !== $typeId) {
            security_json(['success' => false, 'message' => 'Motivo selecionado nao pertence ao tipo de chamado escolhido.'], 400);
        }
        $rule['ticket_motive_id'] = (int)$motive['id'];
        $rule['ticket_motive_name'] = (string)$motive['name'];
    }

    return $rule;
}

function automation_validate_statuses(PDO $conn, array $rule): array
{
    $allowed = array_column(automation_status_catalog($conn), 'value');
    foreach (['ticket_status_on_create', 'ticket_status_on_success'] as $field) {
        $status = automation_clean_status((string)($rule[$field] ?? ''));
        if ($status !== '' && !in_array($status, $allowed, true)) {
            security_json(['success' => false, 'message' => 'Status do chamado invalido para a automação.'], 400);
        }
        $rule[$field] = $status;
    }

    return $rule;
}

if ($method === 'GET') {
    $conn = automation_connection();
    $agents = AutomationAgent::list($conn);
    security_json([
        'success' => true,
        'config' => automation_public_config(automation_read_config($configFile)),
        'catalog' => automation_ticket_catalog($conn),
        'status_catalog' => automation_status_catalog($conn),
        'automation_catalog' => automation_catalog(),
        'agents' => $agents,
        'agent_queues' => AutomationQueue::agentQueues($conn, $agents),
    ]);
}

if ($method !== 'POST') {
    security_json(['success' => false, 'message' => 'Metodo nao permitido.'], 405);
}

$body = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($body)) {
    security_json(['success' => false, 'message' => 'Corpo da requisição invalido.'], 400);
}

security_require_csrf_json((string)($body['csrf_token'] ?? ''));

$action = (string)($body['action'] ?? '');
$config = automation_read_config($configFile);

if ($action === 'save_settings') {
    $config['settings'] = automation_sanitize_settings((array)($body['settings'] ?? []), (array)($config['settings'] ?? []));
} elseif ($action === 'create_rule') {
    $conn = automation_connection();
    $ruleInput = automation_hydrate_ticket_binding($conn, (array)($body['rule'] ?? []));
    $ruleInput = automation_validate_statuses($conn, $ruleInput);
    $config['automations'][] = automation_sanitize_rule($ruleInput);
} elseif ($action === 'update_rule') {
    $conn = automation_connection();
    $ruleInput = automation_hydrate_ticket_binding($conn, (array)($body['rule'] ?? []));
    $ruleInput = automation_validate_statuses($conn, $ruleInput);
    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($ruleInput['id'] ?? ''));
    if ($id === '') {
        security_json(['success' => false, 'message' => 'Automação inválida para edição.'], 400);
    }

    $updated = false;
    foreach ($config['automations'] as &$existingRule) {
        if (($existingRule['id'] ?? '') !== $id) {
            continue;
        }
        if (!empty($existingRule['enabled'])) {
            security_json(['success' => false, 'message' => 'Pause a automação antes de editar.'], 400);
        }
        $ruleInput['id'] = $id;
        $ruleInput['enabled'] = false;
        $ruleInput['created_at'] = (string)($existingRule['created_at'] ?? date('c'));
        $existingRule = automation_sanitize_rule($ruleInput);
        $updated = true;
        break;
    }
    unset($existingRule);

    if (!$updated) {
        security_json(['success' => false, 'message' => 'Automação não encontrada.'], 404);
    }
} elseif ($action === 'toggle_rule') {
    $id = (string)($body['id'] ?? '');
    foreach ($config['automations'] as &$rule) {
        if (($rule['id'] ?? '') === $id) {
            $rule['enabled'] = !empty($body['enabled']);
            $rule['updated_at'] = date('c');
            break;
        }
    }
    unset($rule);
} elseif ($action === 'delete_rule') {
    $id = (string)($body['id'] ?? '');
    $config['automations'] = array_values(array_filter($config['automations'], static function ($rule) use ($id) {
        return ($rule['id'] ?? '') !== $id;
    }));
} elseif ($action === 'list_jobs') {
    $conn = automation_connection();
    $agents = AutomationAgent::list($conn);
    security_json([
        'success' => true,
        'jobs' => AutomationQueue::listJobs($conn, (int)($body['limit'] ?? 20)),
        'agent_queues' => AutomationQueue::agentQueues($conn, $agents),
    ]);
} elseif ($action === 'retry_job') {
    $jobId = (int)($body['job_id'] ?? 0);
    if ($jobId <= 0) {
        security_json(['success' => false, 'message' => 'Job invalido.'], 400);
    }
    if (!AutomationQueue::retry(automation_connection(), $jobId)) {
        security_json(['success' => false, 'message' => 'Somente jobs com erro ou cancelados podem ser reprocessados.'], 400);
    }
    security_json(['success' => true, 'message' => 'Job reenfileirado.']);
} elseif ($action === 'cancel_job') {
    $jobId = (int)($body['job_id'] ?? 0);
    if ($jobId <= 0) {
        security_json(['success' => false, 'message' => 'Job invalido.'], 400);
    }
    if (!AutomationQueue::cancel(automation_connection(), $jobId, 'Job cancelado manualmente pelo painel de automacao.')) {
        security_json(['success' => false, 'message' => 'Não foi possivel cancelar este job.'], 400);
    }
    security_json(['success' => true, 'message' => 'Job cancelado.']);
} elseif ($action === 'list_agents') {
    security_json([
        'success' => true,
        'agents' => AutomationAgent::list(automation_connection()),
    ]);
} elseif ($action === 'save_agent') {
    $conn = automation_connection();
    $agentInput = (array)($body['agent'] ?? []);
    $agentInput['rotate_key'] = !empty($body['rotate_key']);
    try {
        $result = AutomationAgent::save($conn, $agentInput, (int)($_SESSION['user_id'] ?? 0));
        security_json([
            'success' => true,
            'agent' => AutomationAgent::getById($conn, $result['id']),
            'api_key' => $result['api_key'],
            'agents' => AutomationAgent::list($conn),
        ]);
    } catch (Throwable $e) {
        security_json(['success' => false, 'message' => $e->getMessage()], 400);
    }
} elseif ($action === 'toggle_agent') {
    $conn = automation_connection();
    $agentId = (int)($body['agent_id'] ?? 0);
    if ($agentId <= 0 || !AutomationAgent::toggle($conn, $agentId, !empty($body['enabled']))) {
        security_json(['success' => false, 'message' => 'Conexão não encontrada.'], 400);
    }
    security_json([
        'success' => true,
        'agents' => AutomationAgent::list($conn),
    ]);
} elseif ($action === 'delete_agent') {
    $conn = automation_connection();
    $agentId = (int)($body['agent_id'] ?? 0);
    if ($agentId <= 0 || !AutomationAgent::delete($conn, $agentId)) {
        security_json(['success' => false, 'message' => 'Conexão não encontrada.'], 400);
    }
    security_json([
        'success' => true,
        'agents' => AutomationAgent::list($conn),
    ]);
} elseif ($action === 'rotate_agent_key') {
    $conn = automation_connection();
    $agentId = (int)($body['agent_id'] ?? 0);
    if ($agentId <= 0) {
        security_json(['success' => false, 'message' => 'Conexão invalida.'], 400);
    }
    $existing = AutomationAgent::getById($conn, $agentId);
    if (!$existing) {
        security_json(['success' => false, 'message' => 'Conexão não encontrada.'], 400);
    }
    try {
        $result = AutomationAgent::save($conn, [
            'id' => $agentId,
            'name' => $existing['name'],
            'agent_type' => $existing['agent_type'],
            'base_url' => $existing['base_url'] ?? '',
            'capabilities' => $existing['capabilities'] ?? [],
            'is_active' => !empty($existing['is_active']),
            'rotate_key' => true,
        ], (int)($_SESSION['user_id'] ?? 0));
        security_json([
            'success' => true,
            'api_key' => $result['api_key'],
            'agents' => AutomationAgent::list($conn),
        ]);
    } catch (Throwable $e) {
        security_json(['success' => false, 'message' => $e->getMessage()], 400);
    }
} elseif ($action === 'health_check') {
    $stats = AutomationQueue::stats(automation_connection());
    security_json([
        'success' => true,
        'health' => [
            'service' => 'GLPI Automation Bridge',
            'mode' => 'agent_queue',
            'queue' => $stats['queue'],
            'last_agent' => $stats['last_agent'],
        ],
    ]);
} elseif ($action === 'test_create') {
    $ticketId = (int)($body['ticket_id'] ?? 0);
    $userEmail = trim((string)($body['user_email'] ?? ''));
    $userLogin = trim((string)($body['user_login'] ?? ''));
    $adTarget = strtolower(trim((string)($body['ad_target'] ?? 'auto')));
    if (!in_array($adTarget, ['auto', 'cohab', 'camg'], true)) {
        $adTarget = 'auto';
    }

    if ($ticketId <= 0 || $userEmail === '' || $userLogin === '') {
        security_json(['success' => false, 'message' => 'Informe ticket, e-mail e login para criar o job de teste.'], 400);
    }

    $jobId = AutomationQueue::enqueue(automation_connection(), [
        'ticket_id' => $ticketId,
        'automation_code' => 'RESET_SENHA',
        'domain_target' => $adTarget,
        'target_login' => $userLogin,
        'target_email' => $userEmail,
        'created_by' => (int)($_SESSION['user_id'] ?? 0),
        'payload' => [
            'source' => 'admin_test',
            'delivery_mode' => 'glpi',
            'dry_run_expected' => true,
            'requested_by' => (int)($_SESSION['user_id'] ?? 0),
        ],
    ]);

    security_json(['success' => true, 'result' => [
        'job_id' => $jobId,
        'ticket_id' => $ticketId,
        'status' => 'pending',
        'ad_target' => $adTarget,
    ]]);
} else {
    security_json(['success' => false, 'message' => 'Ação invalida.'], 400);
}

$config['updated_at'] = date('c');
$config['updated_by'] = (int)($_SESSION['user_id'] ?? 0);
automation_write_config($configFile, $config);

security_json(['success' => true, 'config' => automation_public_config($config)]);
