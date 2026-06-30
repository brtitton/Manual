<?php
declare(strict_types=1);

class AutomationStudioSecretManager
{
    private const DEFAULT_KEY = 'local-automationstudio-change-me';
    private const SENSITIVE_KEYS = [
        'password', 'new_password', 'secret', 'token', 'api_key', 'bind_password',
        'senha', 'nova_senha', 'access_token', 'refresh_token', 'authorization',
        'credential', 'credentials', 'private_key', 'client_secret'
    ];

    public static function maskPayload(array $payload, array $extraKeys = []): array
    {
        $keys = array_map('strtolower', array_merge(self::SENSITIVE_KEYS, $extraKeys));
        foreach ($payload as $key => $value) {
            $normalized = strtolower((string)$key);
            if (in_array($normalized, $keys, true) || self::looksSensitive($normalized)) {
                $payload[$key] = self::maskValue($value);
                continue;
            }
            if (is_array($value)) {
                $payload[$key] = self::maskPayload($value, $extraKeys);
            }
        }
        return $payload;
    }

    public static function maskText(string $value): string
    {
        foreach (self::SENSITIVE_KEYS as $key) {
            $value = preg_replace('/(' . preg_quote($key, '/') . '\s*[:=]\s*)([^\s,;}&]+)/i', '$1********', $value) ?? $value;
        }
        return $value;
    }

    public static function encrypt(?string $value): ?string
    {
        $value = (string)$value;
        if ($value === '') { return null; }

        $key = self::key();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'automationstudio');
        if ($cipher === false || $tag === '') {
            throw new RuntimeException('Falha ao criptografar segredo.');
        }
        return 'v2:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') { return null; }

        if (strpos($value, 'v2:') === 0) {
            $raw = base64_decode(substr($value, 3), true);
            if ($raw === false || strlen($raw) <= 28) { return null; }
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $cipher = substr($raw, 28);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'automationstudio');
            return $plain === false ? null : $plain;
        }

        $raw = base64_decode($value, true);
        if ($raw === false || strlen($raw) <= 16) { return null; }
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, $iv);
        return $plain === false ? null : $plain;
    }

    public static function keyHealth(): array
    {
        $configured = self::configuredSeed();
        return [
            'configured' => $configured !== self::DEFAULT_KEY,
            'status' => $configured === self::DEFAULT_KEY ? 'warning' : 'ok',
            'message' => $configured === self::DEFAULT_KEY
                ? 'Defina GLPI_AUTOMATIONSTUDIO_KEY no ambiente antes da homologacao.'
                : 'Chave de cofre configurada por variavel de ambiente.',
        ];
    }

    private static function key(): string
    {
        return hash('sha256', self::configuredSeed(), true);
    }

    private static function configuredSeed(): string
    {
        return (string)(getenv('GLPI_AUTOMATIONSTUDIO_KEY') ?: getenv('GLPI_N8N_ENCRYPTION_KEY') ?: self::DEFAULT_KEY);
    }

    private static function looksSensitive(string $key): bool
    {
        return strpos($key, 'senha') !== false
            || strpos($key, 'password') !== false
            || strpos($key, 'token') !== false
            || strpos($key, 'secret') !== false
            || strpos($key, 'authorization') !== false
            || strpos($key, 'credential') !== false
            || strpos($key, 'private_key') !== false;
    }

    private static function maskValue($value): string
    {
        return ($value === null || $value === '') ? '' : '********';
    }
}
