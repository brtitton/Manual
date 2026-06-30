<?php
declare(strict_types=1);

class AutomationAgent
{
    private const ALLOWED_TYPES = ['python', 'n8n', 'custom'];
    private const KEY_BYTES = 32;
    private const KEY_PREFIX = 'glpi_agent_';

    public static function list(PDO $conn): array
    {
        $stmt = $conn->query("
            SELECT id, name, agent_type, base_url, api_key_mask, capabilities_json,
                   is_active, last_seen_at, hostname, version, created_by, created_at, updated_at
              FROM automation_agents
             ORDER BY name ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(static function ($row) {
            $row['capabilities'] = self::decodeCapabilities($row['capabilities_json'] ?? null);
            unset($row['capabilities_json']);
            return $row;
        }, $rows);
    }

    public static function getById(PDO $conn, int $id): ?array
    {
        $stmt = $conn->prepare("
            SELECT id, name, agent_type, base_url, api_key_mask, capabilities_json,
                   is_active, last_seen_at, hostname, version, created_by, created_at, updated_at
              FROM automation_agents
             WHERE id = ?
             LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['capabilities'] = self::decodeCapabilities($row['capabilities_json'] ?? null);
        unset($row['capabilities_json']);
        return $row;
    }

    public static function getByKeyHash(PDO $conn, string $hash): ?array
    {
        $stmt = $conn->prepare("
            SELECT id, name, agent_type, base_url, capabilities_json, is_active
              FROM automation_agents
             WHERE api_key_hash = ?
               AND is_active = 1
             LIMIT 1
        ");
        $stmt->execute([$hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['capabilities'] = self::decodeCapabilities($row['capabilities_json'] ?? null);
        unset($row['capabilities_json']);
        return $row;
    }

    public static function save(PDO $conn, array $data, ?int $userId = null): array
    {
        $id = (int)($data['id'] ?? 0);
        $name = trim((string)($data['name'] ?? ''));
        $agentType = strtolower(trim((string)($data['agent_type'] ?? 'python')));
        $baseUrl = trim((string)($data['base_url'] ?? ''));
        $capabilities = self::sanitizeCapabilities($data['capabilities'] ?? []);
        $isActive = array_key_exists('is_active', $data) ? !empty($data['is_active']) : true;

        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Nome da conexão e obrigatório e deve ter ate 120 caracteres.');
        }
        if (!in_array($agentType, self::ALLOWED_TYPES, true)) {
            throw new InvalidArgumentException('Tipo de agente invalido.');
        }
        if ($baseUrl !== '' && !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('URL base invalida.');
        }

        $plainKey = null;
        $keyHash = null;
        $keyMask = null;
        if (!empty($data['rotate_key']) || $id <= 0) {
            $plainKey = self::generateKey();
            $keyHash = self::hashKey($plainKey);
            $keyMask = self::maskKey($plainKey);
        }

        if ($id > 0) {
            $existing = self::getById($conn, $id);
            if (!$existing) {
                throw new InvalidArgumentException('Conexão não encontrada.');
            }

            $sql = "
                UPDATE automation_agents
                   SET name = ?, agent_type = ?, base_url = ?, capabilities_json = ?, is_active = ?
            ";
            $params = [$name, $agentType, $baseUrl === '' ? null : $baseUrl, json_encode($capabilities), $isActive ? 1 : 0];

            if ($keyHash !== null) {
                $sql .= ", api_key_hash = ?, api_key_mask = ?";
                $params[] = $keyHash;
                $params[] = $keyMask;
            }

            $sql .= " WHERE id = ?";
            $params[] = $id;

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);

            return [
                'id' => $id,
                'api_key' => $plainKey,
            ];
        }

        if ($keyHash === null) {
            $plainKey = self::generateKey();
            $keyHash = self::hashKey($plainKey);
            $keyMask = self::maskKey($plainKey);
        }

        $stmt = $conn->prepare("
            INSERT INTO automation_agents (
                name, agent_type, base_url, api_key_hash, api_key_mask, capabilities_json,
                is_active, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $name,
            $agentType,
            $baseUrl === '' ? null : $baseUrl,
            $keyHash,
            $keyMask,
            json_encode($capabilities),
            $isActive ? 1 : 0,
            $userId > 0 ? $userId : null,
        ]);

        return [
            'id' => (int)$conn->lastInsertId(),
            'api_key' => $plainKey,
        ];
    }

    public static function toggle(PDO $conn, int $id, bool $active): bool
    {
        $stmt = $conn->prepare("
            UPDATE automation_agents
               SET is_active = ?
             WHERE id = ?
        ");
        $stmt->execute([$active ? 1 : 0, $id]);
        return $stmt->rowCount() > 0;
    }

    public static function delete(PDO $conn, int $id): bool
    {
        $stmt = $conn->prepare("DELETE FROM automation_agents WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public static function touch(PDO $conn, int $id, array $heartbeat): bool
    {
        $hostname = trim((string)($heartbeat['hostname'] ?? ''));
        $version = trim((string)($heartbeat['version'] ?? ''));
        $capabilities = self::sanitizeCapabilities($heartbeat['capabilities'] ?? []);

        $stmt = $conn->prepare("
            UPDATE automation_agents
               SET last_seen_at = NOW(),
                   hostname = ?,
                   version = ?,
                   capabilities_json = ?
             WHERE id = ?
        ");
        $stmt->execute([
            $hostname === '' ? null : substr($hostname, 0, 190),
            $version === '' ? null : substr($version, 0, 60),
            json_encode($capabilities),
            $id,
        ]);
        return $stmt->rowCount() > 0;
    }

    public static function generateKey(): string
    {
        return self::KEY_PREFIX . bin2hex(random_bytes(self::KEY_BYTES));
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    public static function maskKey(string $key): string
    {
        if (strlen($key) <= 8) {
            return str_repeat('*', strlen($key));
        }
        return substr($key, 0, 4) . '...' . substr($key, -4);
    }

    public static function sanitizeCapabilities($capabilities): array
    {
        if (!is_array($capabilities)) {
            $capabilities = [];
        }
        $clean = [];
        foreach ($capabilities as $capability) {
            $capability = strtolower(trim((string)$capability));
            $capability = preg_replace('/[^a-z0-9_]/', '', $capability) ?? '';
            if ($capability !== '') {
                $clean[$capability] = $capability;
            }
        }
        return array_values($clean);
    }

    private static function decodeCapabilities($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = json_decode((string)$value, true);
        return is_array($decoded) ? $decoded : [];
    }
}
