<?php
declare(strict_types=1);

/**
 * Teste de multiplas conexoes de agente via HTTP.
 * Cria 3 agentes (python, n8n, custom), envia requisicoes reais para a ponte,
 * cria um job, puxa e completa.
 *
 * Execute com PHP 8.1+:
 *   php database/migrations/tests/test_multi_agent.php
 */

require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/classes/AutomationAgent.php';
require_once __DIR__ . '/../../../includes/classes/AutomationQueue.php';

function testConnection(): PDO
{
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Nao foi possivel conectar ao banco de dados.');
    }
    return $conn;
}

function discoverBridgeUrl(): string
{
    $candidates = [
        'http://localhost/glpi/includes/api/automation/linux_bridge.php',
        'http://localhost/includes/api/automation/linux_bridge.php',
        'http://glpi.test/includes/api/automation/linux_bridge.php',
        'http://glpi.local/includes/api/automation/linux_bridge.php',
        'http://127.0.0.1/glpi/includes/api/automation/linux_bridge.php',
    ];

    $fakeKey = 'glpi_agent_invalid_key_for_discovery';

    foreach ($candidates as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['X-Automation-Key: ' . $fakeKey],
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Endpoint existe se retornar 401 (nao autorizado), 403 (proibido) ou 503 (automacao desativada).
        // 404 significa URL errada.
        if ($httpCode === 401 || $httpCode === 403 || $httpCode === 503) {
            return $url;
        }

        // Tambem aceita resposta JSON valida com success=false (chave invalida)
        if ($response !== false) {
            $decoded = json_decode($response, true);
            if (is_array($decoded) && isset($decoded['success']) && $decoded['success'] === false) {
                return $url;
            }
        }
    }

    throw new RuntimeException('Nao foi possivel descobrir a URL da ponte. URLs testadas: ' . implode(', ', $candidates));
}

function callBridge(string $url, string $method, string $key, array $body = []): array
{
    $ch = curl_init($url);
    $headers = [
        'Content-Type: application/json',
        'X-Automation-Key: ' . $key,
    ];

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
    ];

    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return ['success' => false, 'message' => 'cURL error: ' . $error];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['success' => false, 'message' => 'Resposta invalida da ponte (HTTP ' . $httpCode . '): ' . substr($response, 0, 500)];
    }

    return $decoded;
}

$conn = testConnection();
$createdIds = [];
$createdJobIds = [];

try {
    echo "=== Teste de multiplas conexoes de agente ===\n\n";

    $bridgeUrl = discoverBridgeUrl();
    echo "Ponte encontrada: $bridgeUrl\n\n";

    // Cria 3 agentes com nomes unicos
    $suffix = date('YmdHis');
    $agents = [
        ['name' => "Agente Python Principal {$suffix}", 'agent_type' => 'python', 'base_url' => 'http://agente-python.local:8080', 'capabilities' => ['ad', 'email']],
        ['name' => "Workflow n8n {$suffix}", 'agent_type' => 'n8n', 'base_url' => 'https://n8n.cohab.mg.gov.br', 'capabilities' => ['email', 'webhook']],
        ['name' => "Ferramenta Custom {$suffix}", 'agent_type' => 'custom', 'base_url' => '', 'capabilities' => ['camg_unlock']],
    ];

    $keys = [];
    foreach ($agents as $agent) {
        $result = AutomationAgent::save($conn, $agent, 1);
        $createdIds[] = $result['id'];
        $keys[$result['id']] = $result['api_key'];
        echo "Criado agente #{$result['id']} - {$agent['name']} - chave: {$result['api_key']}\n";
    }

    echo "\n";

    // Testa autenticacao de cada agente na ponte
    foreach ($keys as $id => $key) {
        $response = callBridge($bridgeUrl, 'GET', $key);
        $status = ($response['success'] ?? false) ? 'OK' : 'FALHA';
        echo "Autenticacao agente #$id: $status\n";
        if (!$response['success']) {
            echo "  Erro: " . ($response['message'] ?? json_encode($response)) . "\n";
        }
    }

    echo "\n";

    // Testa heartbeat de cada agente
    foreach ($keys as $id => $key) {
        $response = callBridge($bridgeUrl, 'POST', $key, [
            'action' => 'heartbeat',
            'agent_id' => "agent-{$id}",
            'hostname' => "host-{$id}",
            'version' => '1.0.0',
            'capabilities' => ['ad'],
        ]);
        $status = ($response['success'] ?? false) ? 'OK' : 'FALHA';
        echo "Heartbeat agente #$id: $status\n";
        if (!$response['success']) {
            echo "  Erro: " . ($response['message'] ?? json_encode($response)) . "\n";
        }
    }

    echo "\n";

    // Cria um job de teste
    $jobId = AutomationQueue::enqueue($conn, [
        'ticket_id' => 999999,
        'automation_code' => 'RESET_SENHA',
        'domain_target' => 'cohab',
        'target_login' => 'teste.automacao',
        'target_email' => 'teste@cohab.mg.gov.br',
        'created_by' => 1,
        'payload' => ['source' => 'test_multi_agent'],
    ]);
    $createdJobIds[] = $jobId;
    echo "Job de teste criado: #$jobId\n\n";

    // Cada agente tenta puxar o job
    foreach ($keys as $id => $key) {
        $response = callBridge($bridgeUrl, 'POST', $key, [
            'action' => 'poll',
            'agent_id' => "agent-{$id}",
            'hostname' => "host-{$id}",
            'version' => '1.0.0',
            'capabilities' => ['ad'],
            'limit' => 5,
        ]);
        $jobs = $response['jobs'] ?? [];
        $found = false;
        foreach ($jobs as $job) {
            if ((int)$job['id'] === $jobId) {
                $found = true;
                break;
            }
        }
        $status = $found ? 'OK (puxou o job)' : 'OK (fila vazia ou job ja pego)';
        echo "Poll agente #$id: $status\n";
    }

    echo "\n";

    // Completa o job com o primeiro agente
    $firstAgentId = array_keys($keys)[0];
    $firstKey = $keys[$firstAgentId];
    $response = callBridge($bridgeUrl, 'POST', $firstKey, [
        'action' => 'complete',
        'agent_id' => "agent-{$firstAgentId}",
        'job_id' => $jobId,
        'status' => 'completed',
        'result' => ['senha_provisoria' => 'Teste123!'],
        'message' => 'Job completado via teste multi-agente.',
    ]);
    $status = ($response['success'] ?? false) ? 'OK' : 'FALHA';
    echo "Complete job #$jobId com agente #$firstAgentId: $status\n";
    if (!$response['success']) {
        echo "  Erro: " . ($response['message'] ?? json_encode($response)) . "\n";
    }

    echo "\n=== Teste finalizado ===\n";

} catch (Throwable $e) {
    echo "\nERRO: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    $keepData = in_array('--keep-data', $argv ?? [], true);
    if (isset($conn) && $conn instanceof PDO && !$keepData) {
        foreach ($createdJobIds as $jobId) {
            $conn->prepare("DELETE FROM automation_job_logs WHERE job_id = ?")->execute([$jobId]);
            $conn->prepare("DELETE FROM automation_jobs WHERE id = ?")->execute([$jobId]);
        }
        foreach ($createdIds as $agentId) {
            $conn->prepare("DELETE FROM automation_agents WHERE id = ?")->execute([$agentId]);
        }
        echo "\nDados de teste removidos.\n";
    } elseif ($keepData && !empty($createdIds)) {
        echo "\nDados de teste preservados. Agentes criados: " . implode(', ', $createdIds) . "\n";
    }
}
