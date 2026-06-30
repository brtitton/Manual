<?php
declare(strict_types=1);

class WebhookManager
{
    private PDO $conn;

    /** Handlers disponíveis: class => label */
    public const HANDLERS = [
        'UniversalWebhookHandler' => 'Entrada universal - WhatsApp, n8n, APIs',
        'SghBoletoHandler' => 'COHAB - Boletos 2a via',
    ];

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
        $this->ensureSchema();
    }

    // ─── CRUD de Endpoints ───────────────────────────────────────────────────

    public function list(): array
    {
        $stmt = $this->conn->query("
            SELECT id, name, slug, description, handler_class, token_hint,
                   config_json, allowed_ips, is_active, last_received_at,
                   total_received, total_errors, created_at, updated_at
            FROM webhook_endpoints
            ORDER BY name ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function get(int $id): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM webhook_endpoints WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM webhook_endpoints WHERE slug = :slug AND is_active = 1 LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function save(array $data, int $userId): array
    {
        $id = (int)($data['id'] ?? 0);
        $name = trim((string)($data['name'] ?? ''));
        $slug = $this->normalizeSlug(trim((string)($data['slug'] ?? '')));
        $description = trim((string)($data['description'] ?? ''));
        $handlerClass = trim((string)($data['handler_class'] ?? ''));
        $allowedIps = trim((string)($data['allowed_ips'] ?? ''));
        $configJson = isset($data['config_json']) ? (string)$data['config_json'] : null;
        $isActive = isset($data['is_active']) ? ((int)$data['is_active'] === 1 ? 1 : 0) : 1;

        if ($name === '' || $slug === '' || $handlerClass === '') {
            throw new InvalidArgumentException('Nome, slug e handler são obrigatórios.');
        }
        if (!array_key_exists($handlerClass, self::HANDLERS)) {
            throw new InvalidArgumentException('Handler inválido.');
        }

        $slugOwner = $this->getBySlugAnyStatus($slug);
        if ($slugOwner && (int)$slugOwner['id'] !== $id) {
            throw new InvalidArgumentException('Este slug ja esta sendo usado por outro receptor.');
        }

        if ($id > 0) {
            $existing = $this->get($id);
            if (!$existing) {
                throw new RuntimeException('Endpoint não encontrado.');
            }
            $this->conn->prepare("
                UPDATE webhook_endpoints
                SET name=:name, slug=:slug, description=:desc, handler_class=:handler,
                    config_json=:config, allowed_ips=:ips, is_active=:active, updated_at=NOW()
                WHERE id=:id
            ")->execute([
                ':name'    => $name,
                ':slug'    => $slug,
                ':desc'    => $description ?: null,
                ':handler' => $handlerClass,
                ':config'  => $configJson,
                ':ips'     => $allowedIps ?: null,
                ':active'  => $isActive,
                ':id'      => $id,
            ]);
            return $this->get($id) + ['token_plain' => null];
        }

        $token = $this->generateToken();
        $this->conn->prepare("
            INSERT INTO webhook_endpoints
                (name, slug, description, token_hash, token_hint, handler_class,
                 config_json, allowed_ips, is_active, created_by)
            VALUES
                (:name, :slug, :desc, :hash, :hint, :handler,
                 :config, :ips, :active, :created_by)
        ")->execute([
            ':name'       => $name,
            ':slug'       => $slug,
            ':desc'       => $description ?: null,
            ':hash'       => $token['hash'],
            ':hint'       => $token['hint'],
            ':handler'    => $handlerClass,
            ':config'     => $configJson,
            ':ips'        => $allowedIps ?: null,
            ':active'     => $isActive,
            ':created_by' => $userId ?: null,
        ]);
        $newId = (int)$this->conn->lastInsertId();
        return $this->get($newId) + ['token_plain' => $token['plain']];
    }

    public function delete(int $id): void
    {
        $this->conn->prepare("DELETE FROM webhook_endpoints WHERE id = :id")->execute([':id' => $id]);
    }

    public function toggle(int $id): array
    {
        $this->conn->prepare("
            UPDATE webhook_endpoints SET is_active = 1 - is_active WHERE id = :id
        ")->execute([':id' => $id]);
        return $this->get($id) ?? [];
    }

    public function rotateToken(int $id): array
    {
        $token = $this->generateToken();
        $this->conn->prepare("
            UPDATE webhook_endpoints
            SET token_hash=:hash, token_hint=:hint, updated_at=NOW()
            WHERE id=:id
        ")->execute([':hash' => $token['hash'], ':hint' => $token['hint'], ':id' => $id]);
        return ['token_plain' => $token['plain'], 'token_hint' => $token['hint']];
    }

    // ─── Logs ────────────────────────────────────────────────────────────────

    public function logRequest(int $endpointId, string $slug, array $data): void
    {
        $this->conn->prepare("
            INSERT INTO webhook_logs
                (endpoint_id, endpoint_slug, ip, status, response_code,
                 processing_ms, payload_hash, error_msg, handler_result_json)
            VALUES
                (:eid, :slug, :ip, :status, :code, :ms, :hash, :err, :result)
        ")->execute([
            ':eid'    => $endpointId,
            ':slug'   => $slug,
            ':ip'     => $data['ip'] ?? null,
            ':status' => $data['status'] ?? 'received',
            ':code'   => $data['response_code'] ?? null,
            ':ms'     => $data['processing_ms'] ?? null,
            ':hash'   => $data['payload_hash'] ?? null,
            ':err'    => $data['error_msg'] ?? null,
            ':result' => isset($data['handler_result']) ? json_encode($data['handler_result'], JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    public function updateStats(int $endpointId, bool $isError): void
    {
        $this->conn->prepare("
            UPDATE webhook_endpoints
            SET total_received = total_received + 1,
                total_errors = total_errors + :err,
                last_received_at = NOW()
            WHERE id = :id
        ")->execute([':err' => $isError ? 1 : 0, ':id' => $endpointId]);
    }

    public function getLogs(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['endpoint_id'])) {
            $where[] = 'wl.endpoint_id = :eid';
            $params[':eid'] = (int)$filters['endpoint_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'wl.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['from'])) {
            $where[] = 'wl.received_at >= :from';
            $params[':from'] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where[] = 'wl.received_at <= :to';
            $params[':to'] = $filters['to'] . ' 23:59:59';
        }

        $page  = max(1, (int)($filters['page'] ?? 1));
        $limit = 50;
        $offset = ($page - 1) * $limit;

        $sql = "
            SELECT wl.*,
                   sgh.payload_raw AS received_payload_json,
                   sgh.registro_json AS normalized_payload_json,
                   sgh.json_id AS received_json_id
            FROM webhook_logs wl
            LEFT JOIN sgh_boleto_webhook_recebidos sgh
              ON sgh.payload_hash = wl.payload_hash
              OR sgh.id = CAST(JSON_UNQUOTE(JSON_EXTRACT(wl.handler_result_json, '$.db_id')) AS UNSIGNED)
            WHERE " . implode(' AND ', $where) . "
            ORDER BY wl.received_at DESC
            LIMIT {$limit} OFFSET {$offset}
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $countSql = "SELECT COUNT(*) FROM webhook_logs wl WHERE " . implode(' AND ', $where);
        $cStmt = $this->conn->prepare($countSql);
        $cStmt->execute($params);
        $total = (int)$cStmt->fetchColumn();

        return ['logs' => $rows, 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total / $limit)];
    }

    public function pruneOldLogs(int $days = 90): int
    {
        $stmt = $this->conn->prepare("DELETE FROM webhook_logs WHERE received_at < DATE_SUB(NOW(), INTERVAL :days DAY)");
        $stmt->execute([':days' => $days]);
        return $stmt->rowCount();
    }

    // ─── Autenticação ────────────────────────────────────────────────────────

    public function validateToken(array $endpoint, string $receivedToken): bool
    {
        if ($receivedToken === '') return false;
        return hash_equals($endpoint['token_hash'], hash('sha256', $receivedToken));
    }

    public function validateIp(array $endpoint, string $ip): bool
    {
        $allowedIps = trim((string)($endpoint['allowed_ips'] ?? ''));
        if ($allowedIps === '') return true;

        $ranges = array_filter(array_map('trim', explode("\n", str_replace(',', "\n", $allowedIps))));
        foreach ($ranges as $range) {
            if ($range === '*' || $this->ipInCidr($ip, $range)) {
                return true;
            }
        }
        return false;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function generateToken(): array
    {
        $plain = bin2hex(random_bytes(24)); // 48 chars hex
        return [
            'plain' => $plain,
            'hash'  => hash('sha256', $plain),
            'hint'  => substr($plain, 0, 8) . '...',
        ];
    }

    public function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
        return trim($slug, '-');
    }

    private function getBySlugAnyStatus(string $slug): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM webhook_endpoints WHERE slug = :slug LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return $ip === $cidr;
        }
        [$subnet, $bits] = explode('/', $cidr, 2);
        $bits = (int)$bits;
        if (!filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $ipLong     = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false) return false;
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits));
        return ($ipLong & $mask) === ($subnetLong & $mask);
    }

    private function ensureSchema(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        $stmt = $this->conn->prepare("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'webhook_endpoints'
        ");
        $stmt->execute();
        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[WebhookManager] Tabela webhook_endpoints não encontrada. Execute a migration 20260620_0000.');
        }
    }
}
