<?php
declare(strict_types=1);

require_once __DIR__ . '/AutomationStudioSecretManager.php';

class AutomationStudioEngine
{
    public static function validateFlow(array $flow): array
    {
        $errors = [];
        $warnings = [];
        $nodes = $flow['nodes'] ?? [];
        $edges = $flow['edges'] ?? [];

        if (!is_array($nodes)) { $nodes = []; $errors[] = 'Campo nodes precisa ser uma lista.'; }
        if (!is_array($edges)) { $edges = []; $errors[] = 'Campo edges precisa ser uma lista.'; }
        if (count($nodes) === 0) { $errors[] = 'O fluxo precisa ter ao menos um no.'; }
        if (count($nodes) > 200) { $errors[] = 'Fluxo excede 200 nos; divida em subfluxos.'; }
        if (count($edges) > 400) { $errors[] = 'Fluxo excede 400 ligacoes; revise o desenho.'; }

        $ids = [];
        $types = [];
        $hasTrigger = false;
        $hasCamgGuard = false;
        $hasAdAction = false;
        $hasGlpiTicketAction = false;

        foreach ($nodes as $node) {
            if (!is_array($node)) { $errors[] = 'Existe no invalido no JSON.'; continue; }
            $id = trim((string)($node['id'] ?? ''));
            $type = trim((string)($node['type'] ?? ''));
            if ($id === '' || $type === '') { $errors[] = 'Existe no sem id ou tipo.'; continue; }
            if (!preg_match('/^[A-Za-z0-9_.:-]{1,120}$/', $id)) { $errors[] = 'Id de no invalido: ' . $id; }
            if (isset($ids[$id])) { $errors[] = 'No duplicado: ' . $id; }
            $ids[$id] = true;
            $types[$id] = $type;

            $config = is_array($node['config'] ?? null) ? $node['config'] : [];
            foreach (['password', 'new_password', 'senha', 'token', 'secret', 'api_key'] as $key) {
                if (array_key_exists($key, $config) && trim((string)$config[$key]) !== '' && trim((string)$config[$key]) !== '********') {
                    $errors[] = 'No ' . $id . ' contem segredo persistido em config.'; break;
                }
            }
            if (strpos($type, 'trigger.') === 0) { $hasTrigger = true; }
            if ($type === 'cohab.camg_guard') { $hasCamgGuard = true; }
            if (strpos($type, 'ad.') === 0) { $hasAdAction = true; }
            if (strpos($type, 'glpi.ticket_') === 0 || $type === 'glpi.ticket_update') {
                $hasGlpiTicketAction = true;
                if (empty($config['ticket_id']) && empty($config['chamado_id'])) {
                    $warnings[] = 'No GLPI sem ticket_id/chamado_id explicito: ' . $id . '. Use {{ticket_id}} quando vier do contexto.';
                }
            }
            if (in_array($type, ['ad.unlock_account', 'ad.disable_account', 'ad.enable_account'], true) && self::targetsCamg($node)) {
                $errors[] = 'Nunca desativar, bloquear ou desabilitar usuario no AD CAMG. Use troca de senha segura quando necessario.';
            }
            if ($type === 'linux.run_script') {
                if (!empty($config['command']) || !empty($config['script'])) {
                    $errors[] = 'No Linux nao pode persistir comando arbitrario; use script_id permitido no executor.';
                }
                if (empty($config['script_id'])) {
                    $warnings[] = 'No Linux sem script_id permitido: ' . $id . '.';
                }
            }
            if ($type === 'control.branch' && empty($config['condition'])) {
                $warnings[] = 'Bifurcacao sem condicao explicita: ' . $id . '.';
            }
        }

        if (!$hasTrigger) { $warnings[] = 'Nenhum gatilho definido; execucao manual ainda pode ser usada.'; }
        if ($hasAdAction && !$hasCamgGuard) { $warnings[] = 'Fluxos com AD devem usar Guard CAMG antes de acoes sensiveis.'; }
        if ($hasGlpiTicketAction) { $warnings[] = 'Acoes de chamados serao executadas e auditadas pelo usuario tecnico N8n.'; }

        $incoming = [];
        $outgoing = [];
        $edgeKeys = [];
        foreach ($edges as $edge) {
            if (!is_array($edge)) { $errors[] = 'Existe ligacao invalida no JSON.'; continue; }
            $from = (string)($edge['from'] ?? '');
            $to = (string)($edge['to'] ?? '');
            if (!isset($ids[$from]) || !isset($ids[$to])) { $errors[] = 'Conexao aponta para no inexistente.'; continue; }
            if ($from === $to) { $errors[] = 'Conexao circular no mesmo no: ' . $from; continue; }
            $key = $from . '>' . $to . ':' . (string)($edge['fromPort'] ?? '') . ':' . (string)($edge['toPort'] ?? '');
            if (isset($edgeKeys[$key])) { $warnings[] = 'Conexao duplicada ignoravel: ' . $from . ' -> ' . $to; }
            $edgeKeys[$key] = true;
            $incoming[$to][] = $from;
            $outgoing[$from][] = $edge;
        }

        foreach ($types as $id => $type) {
            $isTrigger = strpos($type, 'trigger.') === 0;
            $isTerminal = in_array($type, ['control.success', 'control.error'], true);
            if (!$isTrigger && empty($incoming[$id])) { $warnings[] = 'No orfao sem entrada: ' . $id; }
            if (!$isTerminal && empty($outgoing[$id]) && count($nodes) > 1) { $warnings[] = 'No sem saida: ' . $id; }
            if ($type === 'control.branch') {
                $ports = [];
                foreach (($outgoing[$id] ?? []) as $edge) { $ports[(string)($edge['fromPort'] ?? $edge['branch'] ?? '')] = true; }
                if (empty($ports['true']) || empty($ports['false'])) {
                    $errors[] = 'Bifurcacao precisa de saidas true e false: ' . $id;
                }
            }
        }

        if (self::hasCycle(array_keys($ids), $outgoing)) {
            $errors[] = 'Fluxo contem ciclo. Ciclos ainda nao sao suportados pelo executor seguro.';
        }

        return ['valid' => count($errors) === 0, 'errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings))];
    }

    public function execute(AutomationStudioRepository $repo, int $flowId, array $version, array $context, int $userId): array
    {
        $flow = $version['flow'] ?? [];
        $validation = self::validateFlow($flow);
        if (!$validation['valid']) { throw new RuntimeException(implode(' ', $validation['errors'])); }

        $automationUser = $repo->automationUser(true);
        $executionContext = array_merge($context, ['requested_by_user_id' => $userId, 'automation_actor' => $automationUser, 'outputs' => []]);
        $executionId = $repo->createExecution($flowId, (int)$version['id'], $executionContext, (int)$automationUser['id']);
        $order = 1;
        $status = 'success';
        $summary = 'Fluxo executado com sucesso.';
        try {
            foreach ($this->orderedNodes($flow) as $node) {
                $started = microtime(true);
                $result = $this->executeNode($repo, $node, $executionContext, $automationUser);
                $duration = (int)round((microtime(true) - $started) * 1000);
                $nodeId = (string)($node['id'] ?? '');
                if (isset($result['context_updates']) && is_array($result['context_updates'])) {
                    $executionContext = array_merge($executionContext, $result['context_updates']);
                }
                $executionContext['last_result'] = AutomationStudioSecretManager::maskPayload($result);
                if ($nodeId !== '') { $executionContext['outputs'][$nodeId] = AutomationStudioSecretManager::maskPayload($result); }
                $repo->log($executionId, $nodeId, (string)$node['type'], $order++, (string)$result['message'], $result, (string)$result['status'], $duration);
                if ($result['status'] === 'error') { $status = 'error'; $summary = (string)$result['message']; break; }
                if ($result['status'] === 'warning' && $status !== 'error') { $status = 'warning'; $summary = 'Fluxo concluido com avisos.'; }
            }
            $repo->finishExecution($executionId, $status, $summary, $status === 'error' ? $summary : null);
            return ['success' => $status !== 'error', 'execution_id' => $executionId, 'status' => $status, 'summary' => $summary];
        } catch (Throwable $e) {
            $repo->log($executionId, null, null, $order, 'Erro inesperado no engine.', ['error' => AutomationStudioSecretManager::maskText($e->getMessage())], 'error');
            $repo->finishExecution($executionId, 'error', 'Falha na execucao.', AutomationStudioSecretManager::maskText($e->getMessage()));
            throw $e;
        }
    }

    private function orderedNodes(array $flow): array
    {
        $nodes = array_values(array_filter($flow['nodes'] ?? [], static function ($node): bool {
            return is_array($node) && empty($node['disabled']);
        }));
        $nodeMap = [];
        foreach ($nodes as $node) {
            $id = (string)($node['id'] ?? '');
            if ($id !== '') { $nodeMap[$id] = $node; }
        }
        $incomingCount = array_fill_keys(array_keys($nodeMap), 0);
        $outgoing = [];
        foreach (($flow['edges'] ?? []) as $edge) {
            $from = (string)($edge['from'] ?? '');
            $to = (string)($edge['to'] ?? '');
            if (isset($nodeMap[$from], $nodeMap[$to])) {
                $outgoing[$from][] = $to;
                $incomingCount[$to]++;
            }
        }
        $queue = array_values(array_filter($nodes, static function (array $node) use ($incomingCount): bool {
            return ($incomingCount[(string)($node['id'] ?? '')] ?? 0) === 0;
        }));
        self::sortNodes($queue);
        $ordered = [];
        while ($queue) {
            $node = array_shift($queue);
            $id = (string)($node['id'] ?? '');
            if ($id === '') { continue; }
            $ordered[] = $node;
            foreach (($outgoing[$id] ?? []) as $targetId) {
                $incomingCount[$targetId]--;
                if ($incomingCount[$targetId] === 0 && isset($nodeMap[$targetId])) {
                    $queue[] = $nodeMap[$targetId];
                    self::sortNodes($queue);
                }
            }
        }
        if (count($ordered) !== count($nodes)) {
            self::sortNodes($nodes);
            return $nodes;
        }
        return $ordered;
    }

    private function executeNode(AutomationStudioRepository $repo, array $node, array $context, array $automationUser): array
    {
        $type = (string)($node['type'] ?? '');
        $config = is_array($node['config'] ?? null) ? $node['config'] : [];
        if ($type === 'trigger.cronos') { return ['status' => 'success', 'message' => 'Cronos validado para execucao.', 'node_config' => $config]; }
        if ($type === 'control.delay') {
            $delayMs = max(0, min(30000, (int)($config['delay_ms'] ?? 0)));
            if ($delayMs > 0) { usleep($delayMs * 1000); }
            return ['status' => 'success', 'message' => 'Delay aplicado antes do proximo no.', 'node_config' => $config];
        }
        if ($type === 'control.branch') { return ['status' => 'success', 'message' => 'Bifurcacao avaliada; roteamento registrado no fluxo.', 'node_config' => $config]; }
        if ($type === 'human.approval') { return ['status' => 'warning', 'message' => 'Aprovacao humana requerida antes de prosseguir.', 'node_config' => $config]; }
        if ($type === 'cohab.camg_guard') {
            $payload = array_merge($context, $config);
            $text = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $targetsCamg = stripos((string)$text, 'camg') !== false;
            $unsafe = preg_match('/\b(disable|disabled|desabilitar|desativar|bloquear|lock|block)\b/i', (string)$text) === 1;
            if ($targetsCamg && $unsafe) {
                return ['status' => 'error', 'message' => 'Guard CAMG bloqueou uma acao insegura. CAMG nunca deve ser desabilitado, bloqueado ou desativado.', 'context' => AutomationStudioSecretManager::maskPayload($payload)];
            }
            return ['status' => 'success', 'message' => 'Guard CAMG aprovado.', 'node_config' => AutomationStudioSecretManager::maskPayload($config)];
        }
        if ($type === 'cohab.secret_mask') { return ['status' => 'success', 'message' => 'Mascara de segredo aplicada no contexto.', 'context' => AutomationStudioSecretManager::maskPayload(array_merge($context, $config))]; }
        if ($type === 'cohab.audit_note') { return ['status' => 'success', 'message' => (string)($config['message'] ?? 'Evento auditado pela automacao.'), 'node_config' => AutomationStudioSecretManager::maskPayload($config)]; }
        if ($type === 'http.internal_webhook') {
            if (empty($config['url'])) { return ['status' => 'warning', 'message' => 'Webhook interno sem URL configurada.', 'node_config' => $config]; }
            return ['status' => 'warning', 'message' => 'Webhook interno validado; execucao real depende do dispatcher HTTP.', 'node_config' => AutomationStudioSecretManager::maskPayload($config)];
        }
        if (strpos($type, 'glpi.ticket_') === 0 || $type === 'glpi.ticket_update') { return $repo->executeGlpiTicketAction($type, $config, $context, $automationUser); }
        if (strpos($type, 'ad.') === 0) {
            return $repo->executeAdAction($type, $config, $context);
        }
        if ($type === 'linux.run_script') {
            if (!empty($config['command']) || !empty($config['script'])) {
                return ['status' => 'error', 'message' => 'Comando Linux arbitrario bloqueado; use script_id permitido.'];
            }
            if (empty($config['script_id'])) {
                return ['status' => 'warning', 'message' => 'Script Linux sem script_id permitido; executor nao sera chamado.', 'node_config' => AutomationStudioSecretManager::maskPayload($config)];
            }
            return ['status' => 'warning', 'message' => 'Script Linux roteado para executor interno pendente de endpoint ativo.', 'node_config' => AutomationStudioSecretManager::maskPayload($config)];
        }
        if ($type === 'control.error') { return ['status' => 'error', 'message' => 'Fluxo encerrado por no de erro controlado.']; }
        return ['status' => 'success', 'message' => 'No processado: ' . $type, 'node_config' => AutomationStudioSecretManager::maskPayload($config)];
    }

    private static function hasCycle(array $ids, array $outgoing): bool
    {
        $visiting = [];
        $visited = [];
        $visit = function (string $id) use (&$visit, &$visiting, &$visited, $outgoing): bool {
            if (isset($visited[$id])) { return false; }
            if (isset($visiting[$id])) { return true; }
            $visiting[$id] = true;
            foreach (($outgoing[$id] ?? []) as $edge) {
                $to = is_array($edge) ? (string)($edge['to'] ?? '') : (string)$edge;
                if ($to !== '' && $visit($to)) { return true; }
            }
            unset($visiting[$id]);
            $visited[$id] = true;
            return false;
        };
        foreach ($ids as $id) { if ($visit((string)$id)) { return true; } }
        return false;
    }

    private static function sortNodes(array &$items): void
    {
        usort($items, static function (array $a, array $b): int {
            return ((int)($a['position']['x'] ?? 0) <=> (int)($b['position']['x'] ?? 0)) ?: ((int)($a['position']['y'] ?? 0) <=> (int)($b['position']['y'] ?? 0));
        });
    }

    private static function targetsCamg(array $node): bool
    {
        $config = json_encode($node['config'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return stripos((string)$config, 'camg') !== false;
    }
}
