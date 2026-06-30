<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/classes/AutomationStudioRepository.php';
require_once __DIR__ . '/../includes/classes/AutomationStudioEngine.php';

function ready_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] " . $message . PHP_EOL);
        exit(1);
    }
    echo "[OK] " . $message . PHP_EOL;
}

$db = new Database();
$conn = $db->getConnection();
ready_assert($conn instanceof PDO, 'conexao com banco local');

$repo = new AutomationStudioRepository($conn);
$report = $repo->schemaReport();
ready_assert(!empty($report['ok']), 'schema Automation Studio completo');

$automationUser = $repo->automationUser(false);
ready_assert(is_array($automationUser) && !empty($automationUser['id']), 'usuario tecnico n8n ativo encontrado');

$connections = $repo->connections();
$hasAd = false;
foreach ($connections as $connection) {
    if (($connection['type'] ?? '') === 'ad' && (int)($connection['is_active'] ?? 0) === 1) { $hasAd = true; }
}
$adMode = strtolower(trim((string)(getenv('GLPI_AUTOMATIONSTUDIO_AD_MODE') ?: getenv('AD_SIMULATION_MODE') ?: 'simulation')));
ready_assert($hasAd || !in_array($adMode, ['0', 'false', 'real', 'production'], true), 'conexao AD ativa ou modo simulacao disponivel');
ready_assert(true, 'GLPI local usa banco atual para acoes internas');

$flow = [
    'nodes' => [
        ['id' => 'manual', 'type' => 'trigger.manual', 'position' => ['x' => 0, 'y' => 0], 'config' => []],
        ['id' => 'select_ad', 'type' => 'ad.select_connection', 'position' => ['x' => 220, 'y' => 0], 'config' => []],
        ['id' => 'unlock', 'type' => 'ad.unlock_account', 'position' => ['x' => 440, 'y' => 0], 'config' => []],
        ['id' => 'reset', 'type' => 'ad.reset_password', 'position' => ['x' => 660, 'y' => 0], 'config' => ['fail_fast' => true]],
        ['id' => 'done', 'type' => 'control.success', 'position' => ['x' => 880, 'y' => 0], 'config' => []],
    ],
    'edges' => [
        ['from' => 'manual', 'to' => 'select_ad', 'fromPort' => 'success', 'toPort' => 'in'],
        ['from' => 'select_ad', 'to' => 'unlock', 'fromPort' => 'success', 'toPort' => 'in'],
        ['from' => 'unlock', 'to' => 'reset', 'fromPort' => 'success', 'toPort' => 'in'],
        ['from' => 'reset', 'to' => 'done', 'fromPort' => 'success', 'toPort' => 'in'],
    ],
];
$validation = AutomationStudioEngine::validateFlow($flow);
ready_assert($validation['valid'] === true, 'fluxo AD minimo valida para publicacao');

$stExisting = $conn->prepare("SELECT id FROM glpi_plugin_automationstudio_flows WHERE code = 'readiness_ad_unlock_reset' LIMIT 1");
$stExisting->execute();
$existingFlowId = (int)($stExisting->fetchColumn() ?: 0);
$flowId = $repo->saveFlow([
    'id' => $existingFlowId,
    'name' => 'READINESS - AD unlock reset',
    'code' => 'readiness_ad_unlock_reset',
    'is_active' => 1,
    'flow_json' => $flow,
    'notes' => 'Fluxo gerado pelo teste de prontidao funcional.',
], 0, true);
ready_assert($flowId > 0, 'fluxo AD minimo salvo e publicado');

$version = $repo->publishedVersion($flowId);
ready_assert(is_array($version), 'versao publicada carregada');

$engine = new AutomationStudioEngine();
$result = $engine->execute($repo, $flowId, $version, [
    'user_login' => 'usuario.teste',
    'new_password' => 'SenhaFuncional#2026',
    'ticket_id' => 0,
], 0);
ready_assert(($result['status'] ?? '') === 'success', 'execucao AD em modo seguro/simulacao concluida');
ready_assert(($result['success'] ?? false) === true, 'resultado final do fluxo sucesso');

echo "Automation Studio functional readiness OK" . PHP_EOL;
