<?php

class AutomationQueue
{
    public static function ensureSchema(PDO $conn): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        self::checkTable($conn, 'automation_jobs');
        self::checkTable($conn, 'automation_job_logs');
        self::checkTable($conn, 'automation_agent_heartbeats');
        self::checkColumn($conn, 'automation_jobs', 'stage');
        self::checkColumn($conn, 'automation_jobs', 'approved_by');
        self::checkColumn($conn, 'automation_jobs', 'approved_at');
        self::checkColumn($conn, 'automation_jobs', 'agent_id');
        self::checkColumn($conn, 'automation_agent_heartbeats', 'agent_record_id');

        $checked = true;
    }

    public static function enqueue(PDO $conn, array $job): int
    {
        self::ensureSchema($conn);

        $payload = $job['payload'] ?? [];
        if (!is_array($payload)) {
            $payload = [];
        }

        $stmt = $conn->prepare("
            INSERT INTO automation_jobs (
                agent_id, ticket_id, automation_code, domain_target, target_login, target_email,
                status, stage, priority, max_attempts, not_before, payload_json, created_by, created_at
            ) VALUES (
                :agent_id, :ticket_id, :automation_code, :domain_target, :target_login, :target_email,
                'pending', :stage, :priority, :max_attempts, :not_before, :payload_json, :created_by, NOW()
            )
        ");
        $stmt->execute([
            ':agent_id' => self::nullableInt($job['agent_id'] ?? null),
            ':ticket_id' => self::nullableInt($job['ticket_id'] ?? null),
            ':automation_code' => self::cleanCode((string)($job['automation_code'] ?? 'RESET_SENHA')),
            ':domain_target' => self::cleanDomain((string)($job['domain_target'] ?? 'auto')),
            ':target_login' => self::nullableString($job['target_login'] ?? null, 160),
            ':target_email' => self::nullableString($job['target_email'] ?? null, 190),
            ':stage' => self::nullableString($job['stage'] ?? 'aguardando_agente', 80),
            ':priority' => max(1, min(9, (int)($job['priority'] ?? 5))),
            ':max_attempts' => max(1, min(10, (int)($job['max_attempts'] ?? 3))),
            ':not_before' => self::nullableDate($job['not_before'] ?? null),
            ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':created_by' => self::nullableInt($job['created_by'] ?? null),
        ]);

        $jobId = (int)$conn->lastInsertId();
        self::log($conn, $jobId, self::nullableInt($job['ticket_id'] ?? null), 'info', 'glpi', 'Job de automacao criado.', [
            'automation_code' => self::cleanCode((string)($job['automation_code'] ?? 'RESET_SENHA')),
            'domain_target' => self::cleanDomain((string)($job['domain_target'] ?? 'auto')),
        ]);

        return $jobId;
    }

    public static function pull(PDO $conn, string $agentId, int $limit = 5, ?int $agentRecordId = null): array
    {
        self::ensureSchema($conn);
        $agentId = self::agentId($agentId);
        $limit = max(1, min(25, $limit));

        $agentFilter = '';
        $params = [];
        if ($agentRecordId !== null && $agentRecordId > 0) {
            $agentFilter = 'AND (agent_id IS NULL OR agent_id = :agent_record_id)';
            $params[':agent_record_id'] = $agentRecordId;
        }

        $conn->beginTransaction();
        try {
            $stmt = $conn->prepare("
                SELECT *
                  FROM automation_jobs
                 WHERE status = 'pending'
                   AND (not_before IS NULL OR not_before <= NOW())
                   AND attempts < max_attempts
                   {$agentFilter}
                 ORDER BY priority ASC, id ASC
                 LIMIT " . (int)$limit . "
                 FOR UPDATE
            ");
            $stmt->execute($params);
            $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($jobs) {
                $ids = array_map('intval', array_column($jobs, 'id'));
                $conn->exec("
                    UPDATE automation_jobs
                       SET status = 'claimed',
                           locked_by = " . $conn->quote($agentId) . ",
                           locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                           attempts = attempts + 1,
                           updated_at = NOW()
                     WHERE id IN (" . implode(',', $ids) . ")
                ");
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollBack();
            throw $e;
        }

        foreach ($jobs as &$job) {
            self::log($conn, (int)$job['id'], self::nullableInt($job['ticket_id'] ?? null), 'info', 'agent', 'Job entregue ao agente.', [
                'agent_id' => $agentId,
                'agent_record_id' => $agentRecordId,
            ]);
            $job['payload'] = self::decodeJson($job['payload_json'] ?? null);
            unset($job['payload_json'], $job['result_json'], $job['error_message']);
        }
        unset($job);

        return $jobs;
    }

    public static function complete(PDO $conn, int $jobId, string $agentId, string $status, array $result = [], string $message = ''): void
    {
        self::ensureSchema($conn);
        $agentId = self::agentId($agentId);
        $status = in_array($status, ['completed', 'failed', 'cancelled'], true) ? $status : 'failed';
        $message = trim($message) !== '' ? trim($message) : ($status === 'completed' ? 'Job concluido.' : 'Job finalizado com falha.');

        $stmt = $conn->prepare("
            UPDATE automation_jobs
               SET status = :status,
                   result_json = :result_json,
                   error_message = :error_message,
                   locked_by = NULL,
                   locked_until = NULL,
                   finished_at = NOW(),
                   updated_at = NOW()
             WHERE id = :id
               AND (locked_by = :agent_id OR locked_by IS NULL)
        ");
        $stmt->execute([
            ':status' => $status,
            ':result_json' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':error_message' => $status === 'completed' ? null : $message,
            ':id' => $jobId,
            ':agent_id' => $agentId,
        ]);

        self::log($conn, $jobId, null, $status === 'completed' ? 'info' : 'error', 'agent', $message, [
            'agent_id' => $agentId,
            'status' => $status,
            'result' => $result,
        ]);
    }

    public static function heartbeat(PDO $conn, array $data): void
    {
        self::ensureSchema($conn);
        $agentId = self::agentId((string)($data['agent_id'] ?? 'agent-linux'));
        $agentRecordId = self::nullableInt($data['agent_record_id'] ?? null);
        $capabilities = $data['capabilities'] ?? [];
        if (!is_array($capabilities)) {
            $capabilities = [];
        }

        $stmt = $conn->prepare("
            INSERT INTO automation_agent_heartbeats (
                agent_id, agent_record_id, hostname, version, status, capabilities_json, last_seen_at, created_at
            ) VALUES (
                :agent_id, :agent_record_id, :hostname, :version, :status, :capabilities_json, NOW(), NOW()
            )
            ON DUPLICATE KEY UPDATE
                agent_record_id = VALUES(agent_record_id),
                hostname = VALUES(hostname),
                version = VALUES(version),
                status = VALUES(status),
                capabilities_json = VALUES(capabilities_json),
                last_seen_at = NOW(),
                updated_at = NOW()
        ");
        $stmt->execute([
            ':agent_id' => $agentId,
            ':agent_record_id' => $agentRecordId,
            ':hostname' => self::nullableString($data['hostname'] ?? null, 190),
            ':version' => self::nullableString($data['version'] ?? null, 60),
            ':status' => self::nullableString($data['status'] ?? 'online', 40) ?: 'online',
            ':capabilities_json' => json_encode($capabilities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public static function stats(PDO $conn): array
    {
        self::ensureSchema($conn);
        $rows = $conn->query("
            SELECT status, COUNT(*) total
              FROM automation_jobs
             GROUP BY status
        ")->fetchAll(PDO::FETCH_ASSOC);

        $stats = [
            'pending' => 0,
            'claimed' => 0,
            'running' => 0,
            'completed' => 0,
            'failed' => 0,
            'cancelled' => 0,
        ];
        foreach ($rows as $row) {
            $status = (string)$row['status'];
            if (array_key_exists($status, $stats)) {
                $stats[$status] = (int)$row['total'];
            }
        }
        $stats['running'] += $stats['claimed'];

        $agent = $conn->query("
            SELECT agent_id, hostname, version, status, last_seen_at
              FROM automation_agent_heartbeats
             ORDER BY last_seen_at DESC
             LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);

        return [
            'queue' => $stats,
            'last_agent' => $agent ?: null,
        ];
    }

    public static function listJobs(PDO $conn, int $limit = 20): array
    {
        self::ensureSchema($conn);
        $limit = max(1, min(100, $limit));
        $stmt = $conn->query("
            SELECT id, agent_id, ticket_id, automation_code, domain_target, target_login, target_email,
                   status, stage, priority, attempts, max_attempts, not_before, locked_by,
                   locked_until, error_message, created_at, updated_at, finished_at
              FROM automation_jobs
             ORDER BY id DESC
             LIMIT " . (int)$limit
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function agentQueues(PDO $conn, array $agents = [], int $limitPerAgent = 6): array
    {
        self::ensureSchema($conn);
        $limitPerAgent = max(1, min(12, $limitPerAgent));

        $queues = [];
        foreach ($agents as $agent) {
            $id = (int)($agent['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $queues[$id] = [
                'agent_id' => $id,
                'name' => (string)($agent['name'] ?? ('Agente #' . $id)),
                'agent_type' => (string)($agent['agent_type'] ?? 'python'),
                'is_active' => !empty($agent['is_active']),
                'last_seen_at' => $agent['last_seen_at'] ?? null,
                'hostname' => $agent['hostname'] ?? null,
                'stats' => self::emptyQueueStats(),
                'jobs' => [],
            ];
        }

        $queues[0] = [
            'agent_id' => null,
            'name' => 'Fila geral sem agente fixo',
            'agent_type' => 'shared',
            'is_active' => true,
            'last_seen_at' => null,
            'hostname' => null,
            'stats' => self::emptyQueueStats(),
            'jobs' => [],
        ];

        $statsStmt = $conn->query("
            SELECT COALESCE(agent_id, 0) agent_bucket, status, COUNT(*) total
              FROM automation_jobs
             GROUP BY COALESCE(agent_id, 0), status
        ");
        foreach (($statsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $bucket = (int)($row['agent_bucket'] ?? 0);
            if (!isset($queues[$bucket])) {
                $queues[$bucket] = [
                    'agent_id' => $bucket,
                    'name' => 'Agente #' . $bucket,
                    'agent_type' => 'unknown',
                    'is_active' => false,
                    'last_seen_at' => null,
                    'hostname' => null,
                    'stats' => self::emptyQueueStats(),
                    'jobs' => [],
                ];
            }
            $status = (string)($row['status'] ?? '');
            if (array_key_exists($status, $queues[$bucket]['stats'])) {
                $queues[$bucket]['stats'][$status] = (int)$row['total'];
            }
        }

        foreach ($queues as $bucket => &$queue) {
            $sql = "
                SELECT id, agent_id, ticket_id, automation_code, domain_target, target_login,
                       status, stage, priority, attempts, max_attempts, locked_by,
                       error_message, created_at, updated_at, finished_at
                  FROM automation_jobs
                 WHERE " . ($bucket === 0 ? "agent_id IS NULL" : "agent_id = :agent_id") . "
                 ORDER BY FIELD(status, 'pending', 'claimed', 'running', 'failed', 'cancelled', 'completed'),
                          priority ASC,
                          id DESC
                 LIMIT " . (int)$limitPerAgent;
            $stmt = $conn->prepare($sql);
            if ($bucket !== 0) {
                $stmt->bindValue(':agent_id', (int)$bucket, PDO::PARAM_INT);
            }
            $stmt->execute();
            $queue['stats']['running'] = (int)$queue['stats']['claimed'] + (int)$queue['stats']['running'];
            $queue['stats']['open'] = (int)$queue['stats']['pending'] + (int)$queue['stats']['running'];
            $queue['jobs'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        unset($queue);

        return array_values($queues);
    }

    public static function retry(PDO $conn, int $jobId): bool
    {
        self::ensureSchema($conn);
        $stmt = $conn->prepare("
            UPDATE automation_jobs
               SET status = 'pending',
                   stage = 'aguardando_agente',
                   locked_by = NULL,
                   locked_until = NULL,
                   error_message = NULL,
                   finished_at = NULL,
                   updated_at = NOW()
             WHERE id = ?
               AND status IN ('failed', 'cancelled')
        ");
        $stmt->execute([$jobId]);
        if ($stmt->rowCount() > 0) {
            self::log($conn, $jobId, null, 'info', 'glpi', 'Job reenfileirado manualmente.', []);
            return true;
        }
        return false;
    }

    public static function cancel(PDO $conn, int $jobId, string $reason = 'Cancelado manualmente.'): bool
    {
        self::ensureSchema($conn);
        $stmt = $conn->prepare("
            UPDATE automation_jobs
               SET status = 'cancelled',
                   stage = 'cancelado',
                   locked_by = NULL,
                   locked_until = NULL,
                   error_message = :reason,
                   finished_at = NOW(),
                   updated_at = NOW()
             WHERE id = :id
               AND status IN ('pending', 'claimed', 'running', 'failed')
        ");
        $stmt->execute([
            ':id' => $jobId,
            ':reason' => $reason,
        ]);
        if ($stmt->rowCount() > 0) {
            self::log($conn, $jobId, null, 'warning', 'glpi', $reason, []);
            return true;
        }
        return false;
    }

    public static function log(PDO $conn, ?int $jobId, ?int $ticketId, string $level, string $origin, string $message, array $context = []): void
    {
        self::ensureSchema($conn);
        $level = in_array($level, ['debug', 'info', 'warning', 'error'], true) ? $level : 'info';
        $stmt = $conn->prepare("
            INSERT INTO automation_job_logs (job_id, ticket_id, level, origin, message, context_json, created_at)
            VALUES (:job_id, :ticket_id, :level, :origin, :message, :context_json, NOW())
        ");
        $stmt->execute([
            ':job_id' => $jobId,
            ':ticket_id' => $ticketId,
            ':level' => $level,
            ':origin' => substr($origin, 0, 60),
            ':message' => $message,
            ':context_json' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private static function nullableInt($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $int = (int)$value;
        return $int > 0 ? $int : null;
    }

    private static function nullableString($value, int $max): ?string
    {
        $value = trim((string)$value);
        return $value === '' ? null : substr($value, 0, $max);
    }

    private static function nullableDate($value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    private static function cleanCode(string $code): string
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9_]/i', '_', trim($code)));
        return $code !== '' ? substr($code, 0, 60) : 'RESET_SENHA';
    }

    private static function cleanDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        return in_array($domain, ['auto', 'cohab', 'camg'], true) ? $domain : 'auto';
    }

    private static function agentId(string $agentId): string
    {
        $agentId = preg_replace('/[^a-zA-Z0-9_.:-]/', '-', trim($agentId));
        return substr($agentId !== '' ? $agentId : 'agent-linux', 0, 120);
    }

    private static function decodeJson($value): array
    {
        $decoded = json_decode((string)$value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function emptyQueueStats(): array
    {
        return [
            'pending' => 0,
            'claimed' => 0,
            'running' => 0,
            'completed' => 0,
            'failed' => 0,
            'cancelled' => 0,
            'open' => 0,
        ];
    }

    private static function checkColumn(PDO $conn, string $table, string $column): void
    {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $stmt = $conn->query("SHOW COLUMNS FROM `$safeTable` LIKE " . $conn->quote($column));
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            error_log("[AutomationQueue] Coluna {$safeTable}.{$column} não encontrada. Aplique a migration de schema.");
        }
    }

    private static function checkTable(PDO $conn, string $table): void
    {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :table_name
        ");
        $stmt->execute([':table_name' => $safeTable]);

        if ((int)$stmt->fetchColumn() === 0) {
            error_log("[AutomationQueue] Tabela {$safeTable} não encontrada. Aplique a migration de schema.");
        }
    }
}
