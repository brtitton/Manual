<?php
declare(strict_types=1);

require_once __DIR__ . '/../WebhookHandlerInterface.php';

class UniversalWebhookHandler implements WebhookHandlerInterface
{
    public static function label(): string
    {
        return 'Entrada universal - WhatsApp, n8n, APIs';
    }

    public function handle(PDO $conn, array $payload, array $config): array
    {
        if (empty($payload)) {
            return [
                'success' => false,
                'status' => 'error',
                'message' => 'Payload vazio. Envie JSON ou formulario HTTP POST.',
                'data' => [],
            ];
        }

        $endpointId = (int)($config['__endpoint_id'] ?? 0);
        $payloadHash = (string)($config['__payload_hash'] ?? '');
        if ($endpointId > 0 && $payloadHash !== '' && $this->isDuplicate($conn, $endpointId, $payloadHash)) {
            return [
                'success' => true,
                'status' => 'duplicate',
                'message' => 'Evento duplicado ignorado.',
                'data' => [
                    'event_id' => $payloadHash,
                    'duplicate' => true,
                ],
            ];
        }

        $normalized = $this->normalize($payload, $config);

        return [
            'success' => true,
            'status' => 'processed',
            'message' => 'Evento recebido e registrado.',
            'data' => [
                'event_id' => $normalized['event_id'],
                'platform' => $normalized['platform'],
                'action' => $normalized['action'],
                'summary' => $normalized['summary'],
                'normalized' => $normalized,
                'payload' => $this->redact($this->limitPayload($payload)),
            ],
        ];
    }

    private function normalize(array $payload, array $config): array
    {
        $platform = strtolower(trim((string)($config['platform'] ?? '')));
        if ($platform === '' || $platform === 'auto') {
            $platform = strtolower((string)$this->first($payload, [
                'platform', 'plataforma', 'source', 'origem', 'system', 'sistema',
                'instance', 'provider',
            ], 'generic'));
        }

        $action = strtolower((string)$this->first($payload, [
            'action', 'acao', 'event', 'evento', 'type', 'tipo',
        ], 'received'));

        $title = (string)$this->first($payload, [
            'title', 'titulo', 'subject', 'assunto', 'name', 'nome',
            'data.title', 'payload.title',
        ], '');

        $message = (string)$this->first($payload, [
            'message', 'mensagem', 'body', 'text', 'descricao', 'description',
            'data.message', 'data.text', 'payload.message', 'payload.text',
            'message.body', 'message.text', 'messages.0.text.body',
            'data.messages.0.text.body', 'event.message.text',
        ], '');

        $phone = (string)$this->first($payload, [
            'telefone', 'phone', 'celular', 'from', 'sender', 'remoteJid',
            'key.remoteJid', 'data.key.remoteJid', 'message.from',
            'payload.from', 'contact.phone',
        ], '');

        $email = (string)$this->first($payload, [
            'email', 'user_email', 'requester_email', 'solicitante_email',
            'contact.email', 'payload.email',
        ], '');

        $externalId = (string)$this->first($payload, [
            'external_id', 'event_id', 'id_externo', 'id', 'message_id',
            'key.id', 'data.key.id', 'payload.id',
        ], '');

        $payloadHash = (string)($config['__payload_hash'] ?? '');
        $eventId = $externalId !== '' ? $externalId : ($payloadHash !== '' ? $payloadHash : hash('sha256', json_encode($payload)));

        $cleanPhone = preg_replace('/@.+$/', '', $phone);
        $cleanPhone = trim((string)$cleanPhone);

        $summaryParts = array_filter([$title, $message, $cleanPhone, $email], fn($v) => trim((string)$v) !== '');
        $summary = trim(implode(' | ', array_slice($summaryParts, 0, 3)));
        if ($summary === '') {
            $summary = 'Evento webhook recebido';
        }

        return [
            'event_id' => substr($eventId, 0, 120),
            'platform' => substr($platform !== '' ? $platform : 'generic', 0, 50),
            'endpoint_slug' => (string)($config['__endpoint_slug'] ?? ''),
            'client_ip' => (string)($config['__client_ip'] ?? ''),
            'action' => substr($action !== '' ? $action : 'received', 0, 50),
            'title' => substr($title, 0, 255),
            'message' => $message,
            'sender_phone' => substr($cleanPhone, 0, 40),
            'sender_email' => substr($email, 0, 150),
            'summary' => substr($summary, 0, 500),
            'received_at' => date('c'),
        ];
    }

    private function isDuplicate(PDO $conn, int $endpointId, string $payloadHash): bool
    {
        $stmt = $conn->prepare("
            SELECT COUNT(*)
              FROM webhook_logs
             WHERE endpoint_id = :endpoint_id
               AND payload_hash = :payload_hash
               AND status IN ('processed', 'duplicate')
             LIMIT 1
        ");
        $stmt->execute([
            ':endpoint_id' => $endpointId,
            ':payload_hash' => $payloadHash,
        ]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function first(array $payload, array $paths, mixed $default = ''): mixed
    {
        foreach ($paths as $path) {
            $value = $this->getPath($payload, (string)$path);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }
        return $default;
    }

    private function getPath(array $payload, string $path): mixed
    {
        $current = $payload;
        foreach (explode('.', $path) as $part) {
            if (is_array($current) && array_key_exists($part, $current)) {
                $current = $current[$part];
                continue;
            }
            if (is_array($current) && ctype_digit($part) && array_key_exists((int)$part, $current)) {
                $current = $current[(int)$part];
                continue;
            }
            return null;
        }
        if (is_array($current) || is_object($current)) {
            return json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $current;
    }

    private function redact(mixed $value): mixed
    {
        if (is_array($value)) {
            $safe = [];
            foreach ($value as $key => $item) {
                if (preg_match('/token|senha|password|secret|credential|authorization|api[_-]?key/i', (string)$key)) {
                    $safe[$key] = '[REDACTED]';
                    continue;
                }
                $safe[$key] = $this->redact($item);
            }
            return $safe;
        }
        if (is_string($value) && strlen($value) > 2000) {
            return substr($value, 0, 2000) . '...';
        }
        return $value;
    }

    private function limitPayload(array $payload): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false && strlen($json) > 20000) {
            return ['payload_excerpt' => substr($json, 0, 20000) . '...'];
        }
        return $payload;
    }
}
