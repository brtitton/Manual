<?php
declare(strict_types=1);

require_once __DIR__ . '/AutomationStudioSecretManager.php';
require_once __DIR__ . '/AutomationStudioEngine.php';
require_once __DIR__ . '/AutomationStudioAccessControl.php';

class AutomationStudioRepository
{
    private PDO $conn;
    private array $tables = [
        'glpi_plugin_automationstudio_connections', 'glpi_plugin_automationstudio_blocks',
        'glpi_plugin_automationstudio_flows', 'glpi_plugin_automationstudio_flowversions',
        'glpi_plugin_automationstudio_executions', 'glpi_plugin_automationstudio_executionlogs',
        'glpi_plugin_automationstudio_permissions_audit'
    ];

    public function __construct(PDO $conn) { $this->conn = $conn; }

    public function schemaReady(): bool
    {
        foreach ($this->tables as $table) {
            $st = $this->conn->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
            $st->execute([':t' => $table]);
            if ((int)$st->fetchColumn() === 0) { return false; }
        }
        return true;
    }

    public function requireSchema(): void
    {
        if (!$this->schemaReady()) {
            throw new RuntimeException('Aplique as migrations database/migrations/20260625_automationstudio.sql e database/migrations/20260627_automationstudio_phase6_security.sql.');
        }
    }

    public function schemaReport(): array
    {
        $expectedColumns = [
            'glpi_plugin_automationstudio_connections' => ['id','name','code','type','environment','host','port','username','password_encrypted','last_test_status','last_test_at'],
            'glpi_plugin_automationstudio_flows' => ['id','name','code','current_version_id','published_version_id'],
            'glpi_plugin_automationstudio_flowversions' => ['id','plugin_automationstudio_flows_id','version_number','status','flow_json','validation_json'],
            'glpi_plugin_automationstudio_executions' => ['id','plugin_automationstudio_flows_id','plugin_automationstudio_flowversions_id','status','context_json'],
            'glpi_plugin_automationstudio_executionlogs' => ['id','plugin_automationstudio_executions_id','payload_masked_json'],
            'glpi_plugin_automationstudio_permissions_audit' => ['id','users_id','action','object_type','metadata_json'],
        ];
        $missingTables = [];
        $missingColumns = [];
        foreach ($expectedColumns as $table => $columns) {
            $st = $this->conn->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
            $st->execute([':t' => $table]);
            if ((int)$st->fetchColumn() === 0) {
                $missingTables[] = $table;
                continue;
            }
            foreach ($columns as $column) {
                $cs = $this->conn->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
                $cs->execute([':t' => $table, ':c' => $column]);
                if ((int)$cs->fetchColumn() === 0) {
                    $missingColumns[] = $table . '.' . $column;
                }
            }
        }
        $enumReady = false;
        try {
            $st = $this->conn->prepare("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'glpi_plugin_automationstudio_connections' AND COLUMN_NAME = 'type' LIMIT 1");
            $st->execute();
            $columnType = (string)$st->fetchColumn();
            $enumReady = strpos($columnType, "'n8n'") !== false && strpos($columnType, "'whatsapp'") !== false && strpos($columnType, "'sgh'") !== false && strpos($columnType, "'glpi'") !== false;
        } catch (Throwable $e) {}
        $ok = count($missingTables) === 0 && count($missingColumns) === 0 && $enumReady;
        return [
            'ok' => $ok,
            'schema_ready' => $this->schemaReady(),
            'missing_tables' => $missingTables,
            'missing_columns' => $missingColumns,
            'connection_type_enum_ready' => $enumReady,
            'migration_required' => $ok ? null : 'database/migrations/20260627_automationstudio_phase6_security.sql',
            'notes' => [
                'Cofre interno usa password_encrypted e nunca retorna senha para o front.',
                'Tipos novos de integraÃ§Ã£o exigem a migration da fase 6 antes do cadastro.',
            ],
            'secret_key' => AutomationStudioSecretManager::keyHealth(),
        ];
    }

    public function dashboard(): array
    {
        if (!$this->schemaReady()) { return ['schema_ready' => false]; }
        $data = [
            'schema_ready' => true,
            'published_flows' => $this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_flows WHERE published_version_id IS NOT NULL AND is_active = 1"),
            'draft_flows' => $this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_flows WHERE published_version_id IS NULL OR published_version_id = 0"),
            'executions_24h' => $this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_executions WHERE date_creation >= DATE_SUB(NOW(), INTERVAL 1 DAY)"),
            'success_rate' => $this->successRate(),
            'active_connections' => $this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_connections WHERE is_active = 1"),
            'last_failures' => $this->rows("SELECT id, correlation_id, result_summary, error_message, date_creation FROM glpi_plugin_automationstudio_executions WHERE status = 'error' ORDER BY id DESC LIMIT 5"),
            'top_blocks' => $this->rows("SELECT node_code, COUNT(*) total FROM glpi_plugin_automationstudio_executionlogs WHERE node_code IS NOT NULL GROUP BY node_code ORDER BY total DESC LIMIT 5"),
            'automation_user' => $this->automationUser(false),
            'catalog_total' => $this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_blocks WHERE is_active = 1"),
            'guardrails' => [
                'N8n e o usuario operacional para chamados automatizados',
                'AD CAMG nunca deve ser bloqueado, desativado ou desabilitado',
                'Senhas, tokens e segredos sao mascarados nos logs',
                'Fluxos publicados versionam validacao e execucao'
            ],
        ];
        $data['permissions'] = $this->permissionPayload();
        $data['schema_report'] = $this->schemaReport();
        return $data;
    }

    public function catalog(): array { $this->requireSchema(); return $this->rows('SELECT * FROM glpi_plugin_automationstudio_blocks WHERE is_active = 1 ORDER BY category, provider, name'); }
    public function flows(): array { $this->requireSchema(); return $this->rows('SELECT f.*, v.version_number published_version FROM glpi_plugin_automationstudio_flows f LEFT JOIN glpi_plugin_automationstudio_flowversions v ON v.id = f.published_version_id ORDER BY f.date_mod DESC, f.id DESC'); }
    public function latestExecutions(): array { $this->requireSchema(); return $this->rows('SELECT e.*, f.name flow_name FROM glpi_plugin_automationstudio_executions e JOIN glpi_plugin_automationstudio_flows f ON f.id = e.plugin_automationstudio_flows_id ORDER BY e.id DESC LIMIT 40'); }

    public function connections(): array
    {
        $this->requireSchema();
        $rows = $this->rows('SELECT * FROM glpi_plugin_automationstudio_connections ORDER BY is_active DESC, name ASC');
        foreach ($rows as &$row) { $row['has_password'] = !empty($row['password_encrypted']); $row['password_masked'] = !empty($row['password_encrypted']) ? '********' : ''; unset($row['password_encrypted']); }
        return $rows;
    }

    public function permissionPayload(): array
    {
        $profile = AutomationStudioAccessControl::currentProfile();
        return ['profile' => $profile, 'current' => AutomationStudioAccessControl::capabilities($profile), 'matrix' => AutomationStudioAccessControl::matrix()];
    }

    public function saveConnection(array $input, int $userId): int
    {
        $this->requireSchema();
        $id = max(0, (int)($input['id'] ?? 0));
        $data = [
            ':name' => $this->text($input['name'] ?? '', 160), ':code' => $this->code($input['code'] ?? $input['name'] ?? ''),
            ':type' => $this->enum($input['type'] ?? 'custom', ['ad','glpi','linux_executor','http_api','ssh','ldap','sgh','whatsapp','n8n','custom'], 'custom'),
            ':environment' => $this->enum($input['environment'] ?? 'hml', ['prod','hml','dev'], 'hml'),
            ':host' => $this->nullableText($input['host'] ?? null, 255), ':port' => $this->nullableInt($input['port'] ?? null),
            ':base_dn' => $this->nullableText($input['base_dn'] ?? null, 255), ':domain_name' => $this->nullableText($input['domain_name'] ?? null, 160),
            ':username' => $this->nullableText($input['username'] ?? null, 190), ':auth_mode' => $this->nullableText($input['auth_mode'] ?? null, 80),
            ':extra_config_json' => $this->json($input['extra_config'] ?? []), ':is_active' => !empty($input['is_active']) ? 1 : 0, ':users_id' => $userId > 0 ? $userId : null,
        ];
        if ($data[':name'] === '' || $data[':code'] === '') { throw new InvalidArgumentException('Nome e codigo sao obrigatorios.'); }
        $password = array_key_exists('password', $input) ? trim((string)$input['password']) : '';
        if ($password === '********') { $password = ''; }
        $this->validateConnectionTarget((string)$data[':type'], $data[':host'], $data[':port']);
        if ($id > 0) {
            $sqlPass = $password !== '' ? ', password_encrypted = :password_encrypted' : '';
            if ($password !== '') { $data[':password_encrypted'] = AutomationStudioSecretManager::encrypt($password); }
            $data[':id'] = $id;
            $this->conn->prepare("UPDATE glpi_plugin_automationstudio_connections SET name=:name, code=:code, type=:type, environment=:environment, host=:host, port=:port, base_dn=:base_dn, domain_name=:domain_name, username=:username, auth_mode=:auth_mode, extra_config_json=:extra_config_json, is_active=:is_active, users_id=:users_id {$sqlPass} WHERE id=:id")->execute($data);
            return $id;
        }
        $data[':password_encrypted'] = $password !== '' ? AutomationStudioSecretManager::encrypt($password) : null;
        $this->conn->prepare('INSERT INTO glpi_plugin_automationstudio_connections (name, code, type, environment, host, port, base_dn, domain_name, username, password_encrypted, auth_mode, extra_config_json, is_active, users_id) VALUES (:name, :code, :type, :environment, :host, :port, :base_dn, :domain_name, :username, :password_encrypted, :auth_mode, :extra_config_json, :is_active, :users_id)')->execute($data);
        return (int)$this->conn->lastInsertId();
    }

    public function testConnection(int $id, int $userId): array
    {
        $this->requireSchema();
        $st = $this->conn->prepare('SELECT * FROM glpi_plugin_automationstudio_connections WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) { throw new RuntimeException('ConexÃ£o nÃ£o encontrada.'); }
        $type = strtolower((string)$row['type']);
        $host = trim((string)($row['host'] ?? ''));
        $target = $this->hostFromConnection($host);
        $port = (int)($row['port'] ?: ($target['port'] ?? $this->defaultPortFor($type, $host)));
        $this->validateConnectionTarget($type, $host, $port);
        $status = 'warning';
        $message = 'ConfiguraÃ§Ã£o validada, teste externo nÃ£o executado.';
        $latency = null;
        $started = microtime(true);
        if ($type === 'glpi') {
            $ok = $this->count("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chamados'") > 0;
            $status = $ok ? 'success' : 'error';
            $message = $ok ? 'GLPI local acessÃ­vel e tabela de chamados encontrada.' : 'Tabela chamados nÃ£o encontrada.';
        } elseif ($host !== '') {
            $errno = 0; $errstr = '';
            $socket = @fsockopen($target['host'], $port, $errno, $errstr, 2.5);
            if (is_resource($socket)) {
                fclose($socket);
                $status = 'success';
                $message = strtoupper($type) . ' respondeu em ' . $target['host'] . ':' . $port . '.';
            } else {
                $status = 'error';
                $message = 'Falha ao conectar em ' . $target['host'] . ':' . $port . ($errstr ? ' - ' . $errstr : '');
            }
        } else {
            $status = 'warning';
            $message = 'Informe host/URL para testar esta conexÃ£o.';
        }
        $latency = (int)round((microtime(true) - $started) * 1000);
        $this->updateConnectionTest($id, $status, $message);
        $this->auditPermission($userId, 'test_connection', 'connection', $id, ['type' => $type, 'status' => $status, 'latency_ms' => $latency]);
        return ['id' => $id, 'type' => $type, 'status' => $status, 'message' => $message, 'latency_ms' => $latency, 'tested_at' => date('Y-m-d H:i:s'), 'secret_exposed' => false];
    }

    private function updateConnectionTest(int $id, string $status, string $message): void
    {
        try {
            $hasMessage = $this->columnExists('glpi_plugin_automationstudio_connections', 'last_test_message');
            $sql = $hasMessage
                ? 'UPDATE glpi_plugin_automationstudio_connections SET last_test_status = :status, last_test_at = NOW(), last_test_message = :message WHERE id = :id'
                : 'UPDATE glpi_plugin_automationstudio_connections SET last_test_status = :status, last_test_at = NOW() WHERE id = :id';
            $params = [':status' => $status, ':id' => $id];
            if ($hasMessage) { $params[':message'] = mb_substr($message, 0, 255); }
            $this->conn->prepare($sql)->execute($params);
        } catch (Throwable $e) {}
    }

    private function defaultPortFor(string $type, string $host): int
    {
        if (stripos($host, 'https://') === 0) { return 443; }
        if (stripos($host, 'http://') === 0) { return 80; }
        return ['ad' => 389, 'ldap' => 389, 'linux_executor' => 22, 'ssh' => 22, 'http_api' => 443, 'sgh' => 443, 'whatsapp' => 443, 'n8n' => 5678, 'glpi' => 443][$type] ?? 443;
    }

    private function hostFromConnection(string $host): array
    {
        $host = trim($host);
        if (preg_match('~^https?://~i', $host)) {
            $parts = parse_url($host);
            return ['host' => (string)($parts['host'] ?? $host), 'port' => isset($parts['port']) ? (int)$parts['port'] : null];
        }
        return ['host' => preg_replace('~^/+|/+$~', '', $host), 'port' => null];
    }

    private function validateConnectionTarget(string $type, ?string $host, ?int $port): void
    {
        $host = trim((string)$host);
        if ($host === '') { return; }
        if ($port !== null && ($port < 1 || $port > 65535)) {
            throw new InvalidArgumentException('Porta de conexao invalida.');
        }
        $target = $this->hostFromConnection($host);
        $targetHost = strtolower((string)($target['host'] ?? ''));
        $blockedHosts = ['169.254.169.254', 'metadata.google.internal', '0.0.0.0', '255.255.255.255'];
        if (in_array($targetHost, $blockedHosts, true)) {
            throw new InvalidArgumentException('Destino bloqueado por politica anti-SSRF.');
        }
        if (filter_var($targetHost, FILTER_VALIDATE_IP)) {
            if (preg_match('/^(22[4-9]|23[0-9])\./', $targetHost) || strpos($targetHost, '169.254.') === 0) {
                throw new InvalidArgumentException('Destino de rede reservado bloqueado por politica anti-SSRF.');
            }
        }
    }



    public function executeAdAction(string $nodeType, array $config, array $context): array
    {
        $connection = $this->resolveAdConnection($config, $context);
        if (!$connection && $this->adSimulationMode()) {
            $connection = $this->simulatedAdConnection();
        }
        if (!$connection) {
            return ['status' => 'error', 'message' => 'Conexao AD ativa nao encontrada para o no.', 'node_config' => AutomationStudioSecretManager::maskPayload($config)];
        }

        if ($nodeType === 'ad.select_connection') {
            return [
                'status' => 'success',
                'message' => 'Conexao AD selecionada: ' . (string)$connection['code'],
                'context_updates' => [
                    'selected_ad_connection_id' => (int)$connection['id'],
                    'selected_ad_connection_code' => (string)$connection['code'],
                    'selected_ad_domain' => (string)($connection['domain_name'] ?? ''),
                ],
                'connection' => $this->safeConnectionPayload($connection),
            ];
        }

        $login = $this->contextText($config, $context, ['user_login', 'login', 'samaccountname', 'username']);
        if ($login === '') {
            return ['status' => 'error', 'message' => 'Login alvo nao informado para acao AD.', 'connection' => $this->safeConnectionPayload($connection)];
        }

        if ($nodeType === 'ad.validate_user') {
            return $this->runAdOperation('validate_user', $connection, $login, null);
        }

        if ($nodeType === 'ad.unlock_account') {
            if ($this->connectionTargetsCamg($connection, $config, $context)) {
                return ['status' => 'error', 'message' => 'Desbloqueio CAMG bloqueado por politica. CAMG nunca deve ser bloqueado/desbloqueado por acao de conta.', 'connection' => $this->safeConnectionPayload($connection)];
            }
            return $this->runAdOperation('unlock_account', $connection, $login, null);
        }

        if ($nodeType === 'ad.reset_password') {
            $newPassword = $this->contextText($config, $context, ['new_password', 'nova_senha']);
            if ($newPassword === '') {
                return ['status' => 'error', 'message' => 'Nova senha nao informada para troca de senha AD.', 'connection' => $this->safeConnectionPayload($connection)];
            }
            return $this->runAdOperation('reset_password', $connection, $login, $newPassword);
        }

        return ['status' => 'success', 'message' => 'Acao AD registrada: ' . $nodeType, 'connection' => $this->safeConnectionPayload($connection)];
    }

    private function resolveAdConnection(array $config, array $context): ?array
    {
        $codes = [];
        foreach (['connection_code', 'ad_connection', 'selected_ad_connection_code'] as $key) {
            if (!empty($config[$key])) { $codes[] = (string)$config[$key]; }
            if (!empty($context[$key])) { $codes[] = (string)$context[$key]; }
        }
        if (!empty($config['allowed_connections']) && is_array($config['allowed_connections'])) {
            foreach ($config['allowed_connections'] as $code) { $codes[] = (string)$code; }
        }
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes))));
        foreach ($codes as $code) {
            $connection = $this->connectionByCode($code, 'ad');
            if ($connection) { return $connection; }
        }
        $rows = $this->rows("SELECT * FROM glpi_plugin_automationstudio_connections WHERE type = 'ad' AND is_active = 1 ORDER BY environment = 'prod', name ASC LIMIT 1");
        return $rows[0] ?? null;
    }

    private function simulatedAdConnection(): array
    {
        return [
            'id' => 0,
            'name' => 'AD Simulado HML',
            'code' => 'ad_simulado_hml',
            'type' => 'ad',
            'environment' => 'hml',
            'host' => 'simulation.local',
            'port' => 389,
            'base_dn' => '',
            'domain_name' => 'SIMULACAO',
            'username' => '',
            'password_encrypted' => null,
            'is_active' => 1,
        ];
    }

    private function connectionByCode(string $code, string $type): ?array
    {
        if ($code === '') { return null; }
        $st = $this->conn->prepare('SELECT * FROM glpi_plugin_automationstudio_connections WHERE code = :code AND type = :type AND is_active = 1 LIMIT 1');
        $st->execute([':code' => $code, ':type' => $type]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function runAdOperation(string $operation, array $connection, string $login, ?string $newPassword): array
    {
        if ($this->adSimulationMode()) {
            return [
                'status' => 'success',
                'message' => 'AD ' . $operation . ' validado em modo simulacao para ' . $login . '.',
                'simulated' => true,
                'operation' => $operation,
                'target_login' => $login,
                'connection' => $this->safeConnectionPayload($connection),
            ];
        }

        if (!function_exists('proc_open')) {
            return ['status' => 'error', 'message' => 'proc_open indisponivel para executor AD real.', 'connection' => $this->safeConnectionPayload($connection)];
        }

        $script = $this->adPowerShellScript($operation);
        $tmp = tempnam(sys_get_temp_dir(), 'as_ad_');
        if ($tmp === false) { return ['status' => 'error', 'message' => 'Falha ao preparar script temporario AD.']; }
        $scriptPath = $tmp . '.ps1';
        @rename($tmp, $scriptPath);
        file_put_contents($scriptPath, $script);
        $password = AutomationStudioSecretManager::decrypt($connection['password_encrypted'] ?? null) ?? '';
        $env = array_merge($_ENV, [
            'AS_AD_SERVER' => (string)($connection['host'] ?? ''),
            'AS_AD_DOMAIN' => (string)($connection['domain_name'] ?? ''),
            'AS_AD_BASE_DN' => (string)($connection['base_dn'] ?? ''),
            'AS_AD_BIND_USER' => (string)($connection['username'] ?? ''),
            'AS_AD_BIND_PASSWORD' => $password,
            'AS_AD_USER' => $login,
            'AS_AD_NEW_PASSWORD' => (string)$newPassword,
        ]);
        $cmd = 'powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File ' . escapeshellarg($scriptPath);
        $pipes = [];
        $process = @proc_open($cmd, [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes, null, $env);
        if (!is_resource($process)) {
            @unlink($scriptPath);
            return ['status' => 'error', 'message' => 'Nao foi possivel iniciar PowerShell para AD.', 'connection' => $this->safeConnectionPayload($connection)];
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code = proc_close($process);
        @unlink($scriptPath);
        if ($code !== 0) {
            return ['status' => 'error', 'message' => 'Falha AD real: ' . AutomationStudioSecretManager::maskText(trim((string)$stderr) ?: trim((string)$stdout)), 'operation' => $operation, 'connection' => $this->safeConnectionPayload($connection)];
        }
        return ['status' => 'success', 'message' => 'AD ' . $operation . ' executado para ' . $login . '.', 'operation' => $operation, 'target_login' => $login, 'output' => AutomationStudioSecretManager::maskText(trim((string)$stdout)), 'connection' => $this->safeConnectionPayload($connection)];
    }

    private function adPowerShellScript(string $operation): string
    {
        $operation = preg_replace('/[^a-z_]/', '', $operation) ?: 'validate_user';
        $template = <<<'PS1'
$ErrorActionPreference = 'Stop'
Import-Module ActiveDirectory
$server = $env:AS_AD_SERVER
$identity = $env:AS_AD_USER
$bindUser = $env:AS_AD_BIND_USER
$bindPass = $env:AS_AD_BIND_PASSWORD
$credential = $null
if ($bindUser -and $bindPass) {
  $secureBind = ConvertTo-SecureString $bindPass -AsPlainText -Force
  $credential = New-Object System.Management.Automation.PSCredential($bindUser, $secureBind)
}
$common = @{}
if ($server) { $common['Server'] = $server }
if ($credential) { $common['Credential'] = $credential }
if ('__OPERATION__' -eq 'validate_user') {
  $u = Get-ADUser -Identity $identity @common -Properties Enabled,LockedOut
  Write-Output ("OK validate_user " + $u.SamAccountName + " enabled=" + $u.Enabled + " locked=" + $u.LockedOut)
  exit 0
}
if ('__OPERATION__' -eq 'unlock_account') {
  Unlock-ADAccount -Identity $identity @common
  Write-Output ("OK unlock_account " + $identity)
  exit 0
}
if ('__OPERATION__' -eq 'reset_password') {
  $newPass = ConvertTo-SecureString $env:AS_AD_NEW_PASSWORD -AsPlainText -Force
  Set-ADAccountPassword -Identity $identity -Reset -NewPassword $newPass @common
  Unlock-ADAccount -Identity $identity @common
  Write-Output ("OK reset_password " + $identity)
  exit 0
}
throw "Operacao AD invalida"
PS1;
        return str_replace('__OPERATION__', $operation, $template);
    }

    private function adSimulationMode(): bool
    {
        $mode = strtolower(trim((string)(getenv('GLPI_AUTOMATIONSTUDIO_AD_MODE') ?: getenv('AD_SIMULATION_MODE') ?: 'simulation')));
        return !in_array($mode, ['0', 'false', 'real', 'production'], true);
    }

    private function contextText(array $config, array $context, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($context[$key]) && is_scalar($context[$key]) && trim((string)$context[$key]) !== '') { return trim((string)$context[$key]); }
            if (isset($config[$key]) && is_scalar($config[$key]) && trim((string)$config[$key]) !== '') { return trim((string)$config[$key]); }
        }
        return '';
    }

    private function safeConnectionPayload(array $connection): array
    {
        return [
            'id' => (int)($connection['id'] ?? 0),
            'code' => (string)($connection['code'] ?? ''),
            'name' => (string)($connection['name'] ?? ''),
            'type' => (string)($connection['type'] ?? ''),
            'environment' => (string)($connection['environment'] ?? ''),
            'host' => (string)($connection['host'] ?? ''),
            'domain_name' => (string)($connection['domain_name'] ?? ''),
        ];
    }

    private function connectionTargetsCamg(array $connection, array $config, array $context): bool
    {
        $text = json_encode([$connection['code'] ?? '', $connection['name'] ?? '', $connection['domain_name'] ?? '', $config, $context], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return stripos((string)$text, 'camg') !== false;
    }

    public function automationUser(bool $required = true): ?array
    {
        $sql = "
            SELECT id, nome, usuario, email, nivel, cargo, ativo
            FROM usuarios
            WHERE ativo = 1
              AND (
                    LOWER(usuario) IN ('n8n', 'n8n.n8n')
                 OR LOWER(email) = 'n8n@n8n.com'
                 OR LOWER(nome) = 'n8n'
              )
            ORDER BY CASE WHEN LOWER(usuario) = 'n8n.n8n' THEN 0 ELSE 1 END, id
            LIMIT 1
        ";
        $row = $this->conn->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row && $required) {
            throw new RuntimeException('Usuario tecnico n8n nao encontrado ou inativo. Cadastre/ative o usuario n8n.n8n antes de executar automacoes de chamados.');
        }
        return $row;
    }

    public function executeGlpiTicketAction(string $nodeType, array $config, array $context, array $actor): array
    {
        $ticketId = $this->ticketIdFrom($config, $context);
        if ($ticketId <= 0) {
            return ['status' => 'error', 'message' => 'ticket_id/chamado_id nao informado para acao GLPI.', 'actor' => $this->actorPayload($actor)];
        }

        $ticket = $this->ticket($ticketId);
        if (!$ticket) {
            return ['status' => 'error', 'message' => 'Chamado nao encontrado: #' . $ticketId, 'actor' => $this->actorPayload($actor)];
        }

        $action = $this->glpiActionFor($nodeType, $config);
        $actorId = (int)$actor['id'];
        $actorName = trim((string)($actor['nome'] ?? 'N8n')) ?: 'N8n';
        $details = ['ticket_id' => $ticketId, 'action' => $action, 'actor' => $this->actorPayload($actor)];

        $ownsTransaction = !$this->conn->inTransaction();
        if ($ownsTransaction) {
            $this->conn->beginTransaction();
        }
        try {
            if ($action === 'assume') {
                $this->assumeTicketAs($ticketId, $actorId, $actorName, $config);
            } elseif ($action === 'reply') {
                $message = $this->renderTemplate((string)($config['message'] ?? $config['reply'] ?? ''), $context, $ticket, $actor);
                if (trim($message) === '') {
                    throw new InvalidArgumentException('Mensagem de resposta vazia.');
                }
                $this->addTicketMessage($ticketId, $actorName, $message);
                $details['message'] = $message;
            } elseif ($action === 'status') {
                $status = $this->normalizeTicketStatus((string)($config['status'] ?? $context['status'] ?? 'EM ANDAMENTO'));
                $this->updateTicketStatusAs($ticketId, $status, $actorId, $actorName, (string)($config['reason'] ?? 'Status alterado pela automacao.'));
                $details['status_to'] = $status;
            } elseif ($action === 'close') {
                $reason = $this->renderTemplate((string)($config['reason'] ?? $config['message'] ?? 'Chamado fechado pela automacao.'), $context, $ticket, $actor);
                $this->closeTicketAs($ticketId, $actorId, $actorName, $reason);
                $details['reason'] = $reason;
            } else {
                throw new InvalidArgumentException('Acao GLPI invalida: ' . $action);
            }
            if ($ownsTransaction) {
                $this->conn->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }

        return ['status' => 'success', 'message' => 'Acao GLPI executada por ' . $actorName . ': ' . $action . ' no chamado #' . $ticketId, 'details' => $details];
    }

    private function ticketIdFrom(array $config, array $context): int
    {
        foreach (['ticket_id', 'chamado_id', 'id_chamado'] as $key) {
            if (isset($config[$key]) && is_numeric($config[$key])) { return (int)$config[$key]; }
            if (isset($context[$key]) && is_numeric($context[$key])) { return (int)$context[$key]; }
        }
        return 0;
    }

    private function ticket(int $ticketId): ?array
    {
        $st = $this->conn->prepare('SELECT * FROM chamados WHERE id = :id LIMIT 1');
        $st->execute([':id' => $ticketId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function glpiActionFor(string $nodeType, array $config): string
    {
        $explicit = strtolower(trim((string)($config['action'] ?? '')));
        if ($explicit !== '') { return $explicit; }
        if ($nodeType === 'glpi.ticket_assume') { return 'assume'; }
        if ($nodeType === 'glpi.ticket_reply') { return 'reply'; }
        if ($nodeType === 'glpi.ticket_status') { return 'status'; }
        if ($nodeType === 'glpi.ticket_close') { return 'close'; }
        if (!empty($config['close']) || array_key_exists('closed_reason', $config)) { return 'close'; }
        if (array_key_exists('status', $config)) { return 'status'; }
        if (array_key_exists('message', $config) || array_key_exists('reply', $config)) { return 'reply'; }
        if (!empty($config['assume'])) { return 'assume'; }
        return 'status';
    }

    private function assumeTicketAs(int $ticketId, int $actorId, string $actorName, array $config): void
    {
        $status = $this->normalizeTicketStatus((string)($config['status_on_assume'] ?? 'EM ANDAMENTO'));
        $st = $this->conn->prepare('UPDATE chamados SET atendente_id = :actor, status = :status, updated_at = NOW(), data_atualizacao = NOW() WHERE id = :id');
        $st->execute([':actor' => $actorId, ':status' => $status, ':id' => $ticketId]);
        $this->addSystemHistory($ticketId, 'O tecnico ' . $actorName . ' assumiu o chamado via Automacao Studio.');
        $this->addTicketLog($ticketId, $actorId, 'automation_assume', 'Chamado assumido pela automacao como ' . $actorName . '.');
    }

    private function addTicketMessage(int $ticketId, string $actorName, string $message): void
    {
        $st = $this->conn->prepare('INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data) VALUES (:ticket_id, :actor, :message, NULL, NOW())');
        $st->execute([':ticket_id' => $ticketId, ':actor' => $actorName, ':message' => $message]);
        $this->touchTicket($ticketId);
    }

    private function updateTicketStatusAs(int $ticketId, string $status, int $actorId, string $actorName, string $reason): void
    {
        if (in_array($status, ['RESOLVIDO', 'FECHADO', 'CLOSED'], true)) {
            $this->closeTicketAs($ticketId, $actorId, $actorName, $reason);
            return;
        }
        $st = $this->conn->prepare('UPDATE chamados SET status = :status, atendente_id = COALESCE(NULLIF(atendente_id, 0), :actor), updated_at = NOW(), data_atualizacao = NOW() WHERE id = :id');
        $st->execute([':status' => $status, ':actor' => $actorId, ':id' => $ticketId]);
        $this->addSystemHistory($ticketId, 'Status alterado para ' . $status . ' pela automacao (' . $actorName . ').');
        $this->addTicketLog($ticketId, $actorId, 'automation_status', $reason);
    }

    private function closeTicketAs(int $ticketId, int $actorId, string $actorName, string $reason): void
    {
        $st = $this->conn->prepare('UPDATE chamados SET status = :status, atendente_id = :actor, completed_at = NOW(), closed_reason = :reason, updated_at = NOW(), data_atualizacao = NOW() WHERE id = :id');
        $st->execute([':status' => 'RESOLVIDO', ':actor' => $actorId, ':reason' => $reason, ':id' => $ticketId]);
        if (trim($reason) !== '') {
            $this->addTicketMessage($ticketId, $actorName, $reason);
        }
        $this->addSystemHistory($ticketId, 'Chamado fechado pela automacao como ' . $actorName . '.');
        $this->addTicketLog($ticketId, $actorId, 'automation_close', $reason);
    }

    private function normalizeTicketStatus(string $status): string
    {
        $key = strtolower(trim($status));
        $map = [
            'aberto' => 'ABERTO',
            'open' => 'ABERTO',
            'atendimento' => 'EM ANDAMENTO',
            'em_atendimento' => 'EM ANDAMENTO',
            'em andamento' => 'EM ANDAMENTO',
            'em_andamento' => 'EM ANDAMENTO',
            'andamento' => 'EM ANDAMENTO',
            'aguardando' => 'AGUARDANDO',
            'resolvido' => 'RESOLVIDO',
            'fechado' => 'RESOLVIDO',
            'closed' => 'RESOLVIDO',
            'cancelado' => 'CANCELADO',
        ];
        return $map[$key] ?? mb_strtoupper(trim($status) ?: 'EM ANDAMENTO', 'UTF-8');
    }

    private function renderTemplate(string $template, array $context, array $ticket, array $actor): string
    {
        $values = array_merge($context, [
            'ticket_id' => $ticket['id'] ?? '',
            'chamado_id' => $ticket['id'] ?? '',
            'assunto' => $ticket['assunto'] ?? '',
            'solicitante' => $ticket['solicitante'] ?? '',
            'status' => $ticket['status'] ?? '',
            'automation_user' => $actor['nome'] ?? 'N8n',
        ]);
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/', static function (array $match) use ($values): string {
            $key = $match[1];
            $value = $values[$key] ?? '';
            return is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $template) ?? $template;
    }

    private function addSystemHistory(int $ticketId, string $message): void
    {
        $st = $this->conn->prepare("INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data) VALUES (:ticket_id, 'Sistema', :message, NULL, NOW())");
        $st->execute([':ticket_id' => $ticketId, ':message' => $message]);
    }

    private function touchTicket(int $ticketId): void
    {
        $st = $this->conn->prepare('UPDATE chamados SET data_atualizacao = NOW(), updated_at = NOW() WHERE id = :id');
        $st->execute([':id' => $ticketId]);
    }

    private function addTicketLog(int $ticketId, int $actorId, string $action, string $description): void
    {
        try {
            $st = $this->conn->prepare('INSERT INTO ticket_logs (ticket_id, user_id, action, description, created_at) VALUES (:ticket_id, :user_id, :action, :description, NOW())');
            $st->execute([':ticket_id' => $ticketId, ':user_id' => $actorId, ':action' => $action, ':description' => $description]);
        } catch (Throwable $e) {
            // Historico em atualizacoes_chamado e a fonte principal; ticket_logs pode nao existir em bases antigas.
        }
    }

    private function actorPayload(array $actor): array
    {
        return [
            'id' => (int)($actor['id'] ?? 0),
            'nome' => (string)($actor['nome'] ?? ''),
            'usuario' => (string)($actor['usuario'] ?? ''),
            'email' => (string)($actor['email'] ?? ''),
            'nivel' => (string)($actor['nivel'] ?? ''),
            'cargo' => (string)($actor['cargo'] ?? ''),
        ];
    }

    public function flow(int $id): ?array
    {
        $this->requireSchema();
        $st = $this->conn->prepare('SELECT * FROM glpi_plugin_automationstudio_flows WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $flow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$flow) { return null; }
        $versionId = (int)($flow['current_version_id'] ?: $flow['published_version_id']);
        $flow['version'] = $versionId > 0 ? $this->version($versionId) : null;
        return $flow;
    }
    public function saveBlock(array $input, int $userId): int
    {
        $this->requireSchema();
        $id = max(0, (int)($input['id'] ?? 0));
        $name = $this->text($input['name'] ?? '', 160);
        $code = $this->code($input['code'] ?? $name);
        if ($name === '' || $code === '') { throw new InvalidArgumentException('Nome e codigo do bloco sao obrigatorios.'); }
        $category = $this->enum($input['category'] ?? 'action', ['trigger','action','condition','control','integration'], 'action');
        $provider = $this->code($input['provider'] ?? 'custom');
        $icon = $this->nullableText($input['icon'] ?? 'extension', 80);
        $description = $this->nullableText($input['description'] ?? null, 5000);
        $schema = $this->jsonInput($input['schema_json'] ?? []);
        $uiSchema = $this->jsonInput($input['ui_schema_json'] ?? []);
        $outputSchema = $this->jsonInput($input['output_schema_json'] ?? []);
        $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : 1;

        $dupe = $this->conn->prepare('SELECT id FROM glpi_plugin_automationstudio_blocks WHERE code = :code AND id <> :id LIMIT 1');
        $dupe->execute([':code' => $code, ':id' => $id]);
        if ($dupe->fetchColumn()) { throw new InvalidArgumentException('Ja existe um bloco com este codigo.'); }

        if ($id > 0) {
            $current = $this->conn->prepare('SELECT is_system FROM glpi_plugin_automationstudio_blocks WHERE id = :id LIMIT 1');
            $current->execute([':id' => $id]);
            $row = $current->fetch(PDO::FETCH_ASSOC);
            if (!$row) { throw new RuntimeException('Bloco nao encontrado.'); }
            if ((int)($row['is_system'] ?? 0) === 1) { throw new RuntimeException('Blocos de sistema nao podem ser alterados por esta tela.'); }
            $this->conn->prepare('UPDATE glpi_plugin_automationstudio_blocks SET code=:code, name=:name, category=:category, provider=:provider, icon=:icon, description=:description, schema_json=:schema_json, ui_schema_json=:ui_schema_json, output_schema_json=:output_schema_json, is_active=:is_active WHERE id=:id')->execute([
                ':code'=>$code, ':name'=>$name, ':category'=>$category, ':provider'=>$provider, ':icon'=>$icon, ':description'=>$description,
                ':schema_json'=>$this->json($schema), ':ui_schema_json'=>$this->json($uiSchema), ':output_schema_json'=>$this->json($outputSchema), ':is_active'=>$isActive, ':id'=>$id
            ]);
            $this->auditPermission($userId, 'save_block', 'block', $id, ['code' => $code, 'category' => $category, 'provider' => $provider]);
            return $id;
        }

        $this->conn->prepare('INSERT INTO glpi_plugin_automationstudio_blocks (code, name, category, provider, icon, description, schema_json, ui_schema_json, output_schema_json, is_system, is_active) VALUES (:code, :name, :category, :provider, :icon, :description, :schema_json, :ui_schema_json, :output_schema_json, 0, :is_active)')->execute([
            ':code'=>$code, ':name'=>$name, ':category'=>$category, ':provider'=>$provider, ':icon'=>$icon, ':description'=>$description,
            ':schema_json'=>$this->json($schema), ':ui_schema_json'=>$this->json($uiSchema), ':output_schema_json'=>$this->json($outputSchema), ':is_active'=>$isActive
        ]);
        $id = (int)$this->conn->lastInsertId();
        $this->auditPermission($userId, 'save_block', 'block', $id, ['code' => $code, 'category' => $category, 'provider' => $provider]);
        return $id;
    }

    public function saveFlow(array $input, int $userId, bool $publish = false): int
    {
        $this->requireSchema();
        $id = max(0, (int)($input['id'] ?? 0));
        $flowJson = $input['flow_json'] ?? ['nodes' => [], 'edges' => []];
        if (is_string($flowJson)) { $flowJson = json_decode($flowJson, true); }
        if (!is_array($flowJson)) { throw new InvalidArgumentException('JSON do fluxo invalido.'); }
        $rawValidation = AutomationStudioEngine::validateFlow($flowJson);
        $flowJson = $this->normalizeFlowJson($flowJson);
        $validation = AutomationStudioEngine::validateFlow($flowJson);
        if (!empty($rawValidation['errors'])) {
            $validation['errors'] = array_values(array_unique(array_merge($validation['errors'] ?? [], $rawValidation['errors'])));
            $validation['valid'] = false;
        }
        if (!empty($rawValidation['warnings'])) {
            $validation['warnings'] = array_values(array_unique(array_merge($validation['warnings'] ?? [], $rawValidation['warnings'])));
        }
        if ($publish && !$validation['valid']) {
            throw new InvalidArgumentException('Fluxo invalido nao pode ser publicado: ' . implode(' ', $validation['errors'] ?? []));
        }
        $name = $this->text($input['name'] ?? 'Novo fluxo', 180);
        if ($name === '') { throw new InvalidArgumentException('Nome do fluxo e obrigatorio.'); }
        $code = $this->code($input['code'] ?? $name);
        $trigger = $this->firstTrigger($flowJson);
        $ownsTransaction = !$this->conn->inTransaction();
        if ($ownsTransaction) { $this->conn->beginTransaction(); }
        try {
            if ($id <= 0) {
                $this->conn->prepare('INSERT INTO glpi_plugin_automationstudio_flows (name, code, description, is_active, trigger_type, created_by, updated_by) VALUES (:name, :code, :description, :is_active, :trigger_type, :created_by, :updated_by)')->execute([':name'=>$name, ':code'=>$code, ':description'=>$this->nullableText($input['description'] ?? null, 5000), ':is_active'=>!empty($input['is_active']) ? 1 : 0, ':trigger_type'=>$trigger, ':created_by'=>$userId, ':updated_by'=>$userId]);
                $id = (int)$this->conn->lastInsertId();
            } else {
                $this->conn->prepare('UPDATE glpi_plugin_automationstudio_flows SET name=:name, code=:code, description=:description, is_active=:is_active, trigger_type=:trigger_type, updated_by=:updated_by WHERE id=:id')->execute([':name'=>$name, ':code'=>$code, ':description'=>$this->nullableText($input['description'] ?? null, 5000), ':is_active'=>!empty($input['is_active']) ? 1 : 0, ':trigger_type'=>$trigger, ':updated_by'=>$userId, ':id'=>$id]);
            }
            if ($publish) { $this->conn->prepare("UPDATE glpi_plugin_automationstudio_flowversions SET status = 'archived' WHERE plugin_automationstudio_flows_id = :id AND status = 'published'")->execute([':id'=>$id]); }
            $versionNumber = $this->nextVersion($id);
            $status = $publish ? 'published' : 'draft';
            $this->conn->prepare('INSERT INTO glpi_plugin_automationstudio_flowversions (plugin_automationstudio_flows_id, version_number, status, flow_json, validation_json, notes, created_by, published_by, published_at) VALUES (:flow_id, :version_number, :status, :flow_json, :validation_json, :notes, :created_by, :published_by, :published_at)')->execute([':flow_id'=>$id, ':version_number'=>$versionNumber, ':status'=>$status, ':flow_json'=>$this->json($flowJson), ':validation_json'=>$this->json($validation), ':notes'=>$this->nullableText($input['notes'] ?? null, 5000), ':created_by'=>$userId, ':published_by'=>$publish ? $userId : null, ':published_at'=>$publish ? date('Y-m-d H:i:s') : null]);
            $versionId = (int)$this->conn->lastInsertId();
            $this->conn->prepare('UPDATE glpi_plugin_automationstudio_flows SET current_version_id=:current_version_id, published_version_id=IF(:published = 1, :published_version_id, published_version_id) WHERE id=:id')->execute([':current_version_id'=>$versionId, ':published'=>$publish ? 1 : 0, ':published_version_id'=>$versionId, ':id'=>$id]);
            $this->auditPermission($userId, $publish ? 'publish_flow' : 'save_flow', 'flow', $id, ['version_id' => $versionId, 'valid' => $validation['valid']]);
            if ($ownsTransaction) { $this->conn->commit(); }
            return $id;
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->conn->inTransaction()) { $this->conn->rollBack(); }
            throw $e;
        }
    }

    public function publishedVersion(int $flowId): ?array { $flow = $this->flow($flowId); return (!$flow || empty($flow['published_version_id'])) ? null : $this->version((int)$flow['published_version_id']); }

    public function flowVersions(int $flowId): array
    {
        $this->requireSchema();
        $st = $this->conn->prepare('SELECT id, version_number, status, validation_json, notes, created_by, published_by, published_at, date_creation FROM glpi_plugin_automationstudio_flowversions WHERE plugin_automationstudio_flows_id = :id ORDER BY version_number DESC');
        $st->execute([':id' => $flowId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['validation'] = json_decode((string)($row['validation_json'] ?? '{}'), true) ?: [];
            unset($row['validation_json']);
        }
        return $rows;
    }

    public function compareVersions(int $flowId, int $leftId, int $rightId): array
    {
        $left = $this->version($leftId);
        $right = $this->version($rightId);
        if (!$left || !$right || (int)$left['plugin_automationstudio_flows_id'] !== $flowId || (int)$right['plugin_automationstudio_flows_id'] !== $flowId) {
            throw new RuntimeException('VersÃµes invÃ¡lidas para comparaÃ§Ã£o.');
        }
        $a = $left['flow'];
        $b = $right['flow'];
        $leftNodes = $this->indexNodes($a['nodes'] ?? []);
        $rightNodes = $this->indexNodes($b['nodes'] ?? []);
        $added = array_values(array_diff(array_keys($rightNodes), array_keys($leftNodes)));
        $removed = array_values(array_diff(array_keys($leftNodes), array_keys($rightNodes)));
        $changed = [];
        foreach ($leftNodes as $id => $node) {
            if (isset($rightNodes[$id]) && $this->json($node) !== $this->json($rightNodes[$id])) { $changed[] = $id; }
        }
        return [
            'left' => ['id' => (int)$left['id'], 'version_number' => (int)$left['version_number'], 'status' => $left['status']],
            'right' => ['id' => (int)$right['id'], 'version_number' => (int)$right['version_number'], 'status' => $right['status']],
            'nodes_added' => $added,
            'nodes_removed' => $removed,
            'nodes_changed' => $changed,
            'edges_left' => count($a['edges'] ?? []),
            'edges_right' => count($b['edges'] ?? []),
        ];
    }

    public function rollbackFlow(int $flowId, int $versionId, int $userId): int
    {
        $this->requireSchema();
        $target = $this->version($versionId);
        if (!$target || (int)$target['plugin_automationstudio_flows_id'] !== $flowId) { throw new RuntimeException('VersÃ£o de rollback invÃ¡lida.'); }
        $this->conn->prepare("UPDATE glpi_plugin_automationstudio_flowversions SET status = 'archived' WHERE plugin_automationstudio_flows_id = :id AND status = 'published'")->execute([':id' => $flowId]);
        $versionNumber = $this->nextVersion($flowId);
        $validation = AutomationStudioEngine::validateFlow($target['flow']);
        $this->conn->prepare('INSERT INTO glpi_plugin_automationstudio_flowversions (plugin_automationstudio_flows_id, version_number, status, flow_json, validation_json, notes, created_by, published_by, published_at) VALUES (:flow_id, :version_number, \'published\', :flow_json, :validation_json, :notes, :created_by, :published_by, NOW())')->execute([
            ':flow_id' => $flowId,
            ':version_number' => $versionNumber,
            ':flow_json' => $this->json($target['flow']),
            ':validation_json' => $this->json($validation),
            ':notes' => 'Rollback da versÃ£o ' . (int)$target['version_number'],
            ':created_by' => $userId,
            ':published_by' => $userId,
        ]);
        $newVersionId = (int)$this->conn->lastInsertId();
        $this->conn->prepare('UPDATE glpi_plugin_automationstudio_flows SET current_version_id = :version_id, published_version_id = :version_id, updated_by = :user_id WHERE id = :flow_id')->execute([':version_id' => $newVersionId, ':user_id' => $userId, ':flow_id' => $flowId]);
        $this->auditPermission($userId, 'rollback_flow', 'flow', $flowId, ['from_version_id' => $versionId, 'new_version_id' => $newVersionId]);
        return $newVersionId;
    }

    public function createExecution(int $flowId, int $versionId, array $context, int $userId): int
    {
        $this->conn->prepare("INSERT INTO glpi_plugin_automationstudio_executions (plugin_automationstudio_flows_id, plugin_automationstudio_flowversions_id, trigger_source, context_json, started_at, status, requested_by, correlation_id) VALUES (:flow_id, :version_id, 'manual', :context_json, NOW(), 'running', :requested_by, :correlation_id)")->execute([':flow_id'=>$flowId, ':version_id'=>$versionId, ':context_json'=>$this->json(AutomationStudioSecretManager::maskPayload($context)), ':requested_by'=>$userId, ':correlation_id'=>bin2hex(random_bytes(16))]);
        return (int)$this->conn->lastInsertId();
    }
    public function finishExecution(int $executionId, string $status, string $summary, ?string $error = null): void { $this->conn->prepare('UPDATE glpi_plugin_automationstudio_executions SET status=:status, result_summary=:summary, error_message=:error, finished_at=NOW() WHERE id=:id')->execute([':status'=>in_array($status, ['success','warning','error','cancelled'], true) ? $status : 'error', ':summary'=>AutomationStudioSecretManager::maskText($summary), ':error'=>$error === null ? null : AutomationStudioSecretManager::maskText($error), ':id'=>$executionId]); }
    public function log(int $executionId, ?string $nodeId, ?string $nodeCode, int $order, string $message, array $payload, string $status = 'info', int $durationMs = 0): void { $this->conn->prepare("INSERT INTO glpi_plugin_automationstudio_executionlogs (plugin_automationstudio_executions_id, node_id, node_code, step_order, direction, message, payload_masked_json, status, duration_ms) VALUES (:execution_id, :node_id, :node_code, :step_order, 'internal', :message, :payload, :status, :duration_ms)")->execute([':execution_id'=>$executionId, ':node_id'=>$nodeId, ':node_code'=>$nodeCode, ':step_order'=>$order, ':message'=>$message, ':payload'=>$this->json(AutomationStudioSecretManager::maskPayload($payload)), ':status'=>$status, ':duration_ms'=>$durationMs]); }

    private function version(int $id): ?array { $st=$this->conn->prepare('SELECT * FROM glpi_plugin_automationstudio_flowversions WHERE id=:id LIMIT 1'); $st->execute([':id'=>$id]); $row=$st->fetch(PDO::FETCH_ASSOC) ?: null; if($row){$row['flow']=json_decode((string)$row['flow_json'], true) ?: ['nodes'=>[], 'edges'=>[]];} return $row; }
    private function nextVersion(int $flowId): int { $st=$this->conn->prepare('SELECT COALESCE(MAX(version_number), 0) + 1 FROM glpi_plugin_automationstudio_flowversions WHERE plugin_automationstudio_flows_id=:id'); $st->execute([':id'=>$flowId]); return (int)$st->fetchColumn(); }
    private function successRate(): int { $total=$this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_executions WHERE date_creation >= DATE_SUB(NOW(), INTERVAL 7 DAY)"); if($total===0){return 0;} $ok=$this->count("SELECT COUNT(*) FROM glpi_plugin_automationstudio_executions WHERE status = 'success' AND date_creation >= DATE_SUB(NOW(), INTERVAL 7 DAY)"); return (int)round(($ok/$total)*100); }
    private function firstTrigger(array $flow): ?string { foreach(($flow['nodes'] ?? []) as $node){$type=(string)($node['type'] ?? ''); if(strpos($type, 'trigger.') === 0){return $type;}} return null; }
    private function normalizeFlowJson(array $flow): array { $nodes = []; $known = []; foreach (($flow['nodes'] ?? []) as $node) { if (!is_array($node)) { continue; } $node['id'] = trim((string)($node['id'] ?? '')); if ($node['id'] === '') { $node['id'] = 'node_' . bin2hex(random_bytes(4)); } $node['type'] = trim((string)($node['type'] ?? '')); $node['position'] = is_array($node['position'] ?? null) ? $node['position'] : ['x' => 40, 'y' => 40]; $node['position']['x'] = max(0, (int)($node['position']['x'] ?? 40)); $node['position']['y'] = max(0, (int)($node['position']['y'] ?? 40)); $node['config'] = is_array($node['config'] ?? null) ? AutomationStudioSecretManager::maskPayload($node['config']) : []; $nodes[] = $node; $known[$node['id']] = true; } $edges = []; foreach (($flow['edges'] ?? []) as $edge) { if (!is_array($edge)) { continue; } $from = (string)($edge['from'] ?? ''); $to = (string)($edge['to'] ?? ''); if ($from !== '' && $to !== '' && isset($known[$from], $known[$to])) { $edges[] = ['from' => $from, 'to' => $to, 'fromPort' => (string)($edge['fromPort'] ?? 'success'), 'toPort' => (string)($edge['toPort'] ?? 'in'), 'label' => (string)($edge['label'] ?? ''), 'branch' => (string)($edge['branch'] ?? '')]; } } return ['nodes' => $nodes, 'edges' => $edges, 'meta' => is_array($flow['meta'] ?? null) ? $flow['meta'] : []]; }
    private function indexNodes(array $nodes): array { $out = []; foreach ($nodes as $node) { $id = (string)($node['id'] ?? ''); if ($id !== '') { $out[$id] = $node; } } return $out; }
    private function columnExists(string $table, string $column): bool { $st = $this->conn->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'); $st->execute([':t' => $table, ':c' => $column]); return (int)$st->fetchColumn() > 0; }
    public function auditPermission(int $userId, string $action, string $objectType, ?int $objectId = null, array $metadata = []): void { try { $profile = AutomationStudioAccessControl::currentProfile(); $hasProfile = $this->columnExists('glpi_plugin_automationstudio_permissions_audit', 'profile'); $sql = $hasProfile ? 'INSERT INTO glpi_plugin_automationstudio_permissions_audit (users_id, profile, action, object_type, object_id, metadata_json) VALUES (:user, :profile, :action, :type, :id, :meta)' : 'INSERT INTO glpi_plugin_automationstudio_permissions_audit (users_id, action, object_type, object_id, metadata_json) VALUES (:user, :action, :type, :id, :meta)'; $params = [':user' => $userId ?: null, ':action' => $action, ':type' => $objectType, ':id' => $objectId, ':meta' => $this->json(AutomationStudioSecretManager::maskPayload($metadata))]; if ($hasProfile) { $params[':profile'] = $profile; } $this->conn->prepare($sql)->execute($params); } catch (Throwable $e) {} }
    private function rows(string $sql): array { return $this->conn->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
    private function count(string $sql): int { return (int)$this->conn->query($sql)->fetchColumn(); }
    private function json($value): string { return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
    private function jsonInput($value): array { if (is_array($value)) { return $value; } $text = trim((string)$value); if ($text === '') { return []; } $decoded = json_decode($text, true); if (!is_array($decoded)) { throw new InvalidArgumentException('JSON do bloco invalido.'); } return $decoded; }
    private function text($value, int $max): string { return mb_substr(trim((string)$value), 0, $max); }
    private function nullableText($value, int $max): ?string { $v=$this->text($value, $max); return $v === '' ? null : $v; }
    private function nullableInt($value): ?int { return is_numeric($value) ? (int)$value : null; }
    private function enum($value, array $allowed, string $default): string { $v=strtolower(trim((string)$value)); return in_array($v, $allowed, true) ? $v : $default; }
    private function code($value): string { $v=strtolower(trim((string)$value)); $v=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$v) ?: $v; $v=preg_replace('/[^a-z0-9_]+/','_',$v); return trim((string)$v,'_') ?: 'item_' . time(); }
}

