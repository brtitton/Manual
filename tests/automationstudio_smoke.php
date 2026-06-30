<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/classes/AutomationStudioSecretManager.php';
require_once __DIR__ . '/../includes/classes/AutomationStudioAccessControl.php';
require_once __DIR__ . '/../includes/classes/AutomationStudioEngine.php';

function as_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] " . $message . PHP_EOL);
        exit(1);
    }
}

$masked = AutomationStudioSecretManager::maskPayload([
    'user' => 'rafael',
    'password' => 'abc',
    'nested' => ['api_key' => 'xyz', 'safe' => 'ok'],
]);
as_assert($masked['password'] === '********', 'password masked');
as_assert($masked['nested']['api_key'] === '********', 'nested api_key masked');
as_assert($masked['nested']['safe'] === 'ok', 'safe value preserved');

$encrypted = AutomationStudioSecretManager::encrypt('Segredo#123');
as_assert($encrypted !== null && $encrypted !== 'Segredo#123', 'secret encrypted');
as_assert(AutomationStudioSecretManager::decrypt($encrypted) === 'Segredo#123', 'secret decrypted');

$empty = AutomationStudioEngine::validateFlow(['nodes' => [], 'edges' => []]);
as_assert($empty['valid'] === false, 'empty flow invalid');

$valid = AutomationStudioEngine::validateFlow([
    'nodes' => [
        ['id' => 'a', 'type' => 'trigger.manual', 'position' => ['x' => 0, 'y' => 0], 'config' => []],
        ['id' => 'b', 'type' => 'control.success', 'position' => ['x' => 200, 'y' => 0], 'config' => []],
    ],
    'edges' => [['from' => 'a', 'to' => 'b', 'fromPort' => 'success', 'toPort' => 'in']],
]);
as_assert($valid['valid'] === true, 'simple flow valid');

$cycle = AutomationStudioEngine::validateFlow([
    'nodes' => [
        ['id' => 'a', 'type' => 'trigger.manual', 'config' => []],
        ['id' => 'b', 'type' => 'control.success', 'config' => []],
    ],
    'edges' => [['from' => 'a', 'to' => 'b'], ['from' => 'b', 'to' => 'a']],
]);
as_assert($cycle['valid'] === false, 'cycle invalid');

$camg = AutomationStudioEngine::validateFlow([
    'nodes' => [['id' => 'x', 'type' => 'ad.disable_account', 'config' => ['domain' => 'CAMG']]],
    'edges' => [],
]);
as_assert($camg['valid'] === false, 'CAMG unsafe action invalid');

$linux = AutomationStudioEngine::validateFlow([
    'nodes' => [['id' => 'linux', 'type' => 'linux.run_script', 'config' => ['command' => 'uname -a']]],
    'edges' => [],
]);
as_assert($linux['valid'] === false, 'linux arbitrary command invalid');

$secretConfig = AutomationStudioEngine::validateFlow([
    'nodes' => [['id' => 'secret', 'type' => 'http.internal_webhook', 'config' => ['api_key' => 'abc123']]],
    'edges' => [],
]);
as_assert($secretConfig['valid'] === false, 'secret config invalid');

$_SESSION['user_level'] = 'tecnico';
as_assert(AutomationStudioAccessControl::currentProfile() === 'technician', 'technician profile detected');
as_assert(AutomationStudioAccessControl::can('can_execute') === true, 'technician can execute');
as_assert(AutomationStudioAccessControl::can('can_manage_credentials') === false, 'technician cannot manage credentials');

echo "Automation Studio smoke tests OK" . PHP_EOL;
