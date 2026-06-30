<?php
declare(strict_types=1);

require_once __DIR__ . '/../WebhookHandlerInterface.php';

class SghBoletoHandler implements WebhookHandlerInterface
{
    public static function label(): string
    {
        return 'COHAB - Boletos 2a via';
    }

    public function handle(PDO $conn, array $payload, array $config): array
    {
        $normalized = $this->normalize($payload);
        $errors = $this->validate($normalized);
        if ($errors) {
            return [
                'success' => false,
                'status'  => 'error',
                'message' => 'Payload inválido: ' . implode(', ', $errors),
                'data'    => ['errors' => $errors],
            ];
        }

        $hashBase = implode('|', [
            $normalized['rec1'], $normalized['rec2'], $normalized['contrato'],
            $normalized['nome'], $normalized['cpf_digits'], $normalized['telefone_digits'],
            $normalized['numero_prestacao'], $normalized['cidade'],
            $normalized['data_sql'], $normalized['hora_sql'],
        ]);
        $payloadHash = hash('sha256', $hashBase);

        if ($this->isDuplicate($conn, $payloadHash)) {
            return ['success' => true, 'status' => 'duplicate', 'message' => 'Registro duplicado ignorado.', 'data' => []];
        }

        $jsonId = date('YmdHis') . '-' . bin2hex(random_bytes(4));
        $registroJson = json_encode(array_merge(['id' => $jsonId], $normalized), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $conn->prepare("
            INSERT INTO sgh_boleto_webhook_recebidos
                (json_id, rec1, rec2, contrato, nome, cpf, cpf_digits, telefone, telefone_digits,
                 numero_prestacao, cidade, data_contato, hora_contato,
                 payload_hash, payload_raw, registro_json, origem_ip, user_agent)
            VALUES
                (:json_id, :rec1, :rec2, :contrato, :nome, :cpf, :cpf_digits, :telefone, :telefone_digits,
                 :numero_prestacao, :cidade, :data_contato, :hora_contato,
                 :payload_hash, :payload_raw, :registro_json, :origem_ip, :user_agent)
        ");
        $stmt->execute([
            ':json_id'       => $jsonId,
            ':rec1'          => $normalized['rec1'],
            ':rec2'          => $normalized['rec2'],
            ':contrato'      => $normalized['contrato'],
            ':nome'          => $normalized['nome'],
            ':cpf'           => $normalized['cpf'],
            ':cpf_digits'    => $normalized['cpf_digits'],
            ':telefone'      => $normalized['telefone'],
            ':telefone_digits'=> $normalized['telefone_digits'],
            ':numero_prestacao' => $normalized['numero_prestacao'],
            ':cidade'        => $normalized['cidade'],
            ':data_contato'  => $normalized['data_sql'],
            ':hora_contato'  => $normalized['hora_sql'],
            ':payload_hash'  => $payloadHash,
            ':payload_raw'   => json_encode($normalized['raw'] ?? null, JSON_UNESCAPED_UNICODE),
            ':registro_json' => $registroJson,
            ':origem_ip'     => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent'    => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);

        return [
            'success' => true,
            'status'  => 'processed',
            'message' => 'Registro recebido e gravado.',
            'data'    => ['json_id' => $jsonId, 'db_id' => (int)$conn->lastInsertId()],
        ];
    }

    private function normalize(array $payload): array
    {
        $sequence = count($payload) >= 10
            ? ['rec1', 'rec2', 'contrato', 'nome', 'cpf', 'telefone', 'data', 'hora', 'numero_prestacao', 'cidade']
            : ['rec1', 'rec2', 'contrato', 'nome', 'cpf', 'telefone', 'cidade', 'data', 'hora'];
        $isList = array_keys($payload) === range(0, count($payload) - 1);
        if ($isList) {
            $mapped = [];
            foreach ($sequence as $i => $key) {
                $mapped[$key] = $payload[$i] ?? '';
            }
            $payload = $mapped;
        }

        $n = [
            'rec1'     => trim((string)($payload['rec1'] ?? $payload['rec_1'] ?? '')),
            'rec2'     => trim((string)($payload['rec2'] ?? $payload['rec_2'] ?? '')),
            'contrato' => trim((string)($payload['contrato'] ?? $payload['numero_contrato'] ?? '')),
            'nome'     => trim((string)($payload['nome'] ?? $payload['nome_mutuario'] ?? '')),
            'cpf'      => trim((string)($payload['cpf'] ?? '')),
            'telefone' => trim((string)($payload['telefone'] ?? '')),
            'numero_prestacao' => trim((string)($payload['numero_prestacao'] ?? $payload['prestacao'] ?? '')),
            'cidade'   => trim((string)($payload['cidade'] ?? '')),
            'data'     => trim((string)($payload['data'] ?? $payload['data_contato'] ?? '')),
            'hora'     => trim((string)($payload['hora'] ?? $payload['hora_contato'] ?? '')),
            'raw'      => $payload,
        ];

        $n['cpf_digits']      = (string)preg_replace('/\D+/', '', $n['cpf']);
        $n['telefone_digits'] = (string)preg_replace('/\D+/', '', $n['telefone']);
        $n['data_sql']        = $this->parseDate($n['data']);
        $n['hora_sql']        = $this->parseTime($n['hora']);

        return $n;
    }

    private function validate(array $n): array
    {
        $errors = [];
        foreach (['rec1', 'rec2', 'contrato', 'nome', 'cpf', 'telefone', 'data', 'hora', 'numero_prestacao', 'cidade'] as $field) {
            if (($n[$field] ?? '') === '') {
                $errors[$field] = 'Campo obrigatório.';
            }
        }
        if ($n['cpf_digits'] !== '' && strlen($n['cpf_digits']) !== 11) {
            $errors['cpf'] = 'CPF deve ter 11 dígitos.';
        }
        if ($n['telefone_digits'] !== '' && strlen($n['telefone_digits']) < 10) {
            $errors['telefone'] = 'Telefone deve ter ao menos 10 dígitos.';
        }
        if (!$n['data_sql']) {
            $errors['data'] = 'Data inválida. Use YYYY-MM-DD ou DD/MM/YYYY.';
        }
        if (!$n['hora_sql']) {
            $errors['hora'] = 'Hora inválida. Use HH:MM ou HH:MM:SS.';
        }
        return $errors;
    }

    private function isDuplicate(PDO $conn, string $payloadHash): bool
    {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM sgh_boleto_webhook_recebidos WHERE payload_hash = :hash LIMIT 1");
        $stmt->execute([':hash' => $payloadHash]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $dt = DateTime::createFromFormat('!' . $format, $value);
            if ($dt && $dt->format($format) === $value) {
                return $dt->format('Y-m-d');
            }
        }
        return null;
    }

    private function parseTime(string $value): ?string
    {
        $value = trim($value);
        foreach (['H:i:s', 'H:i'] as $format) {
            $dt = DateTime::createFromFormat('!' . $format, $value);
            if ($dt && $dt->format($format) === $value) {
                return $dt->format('H:i:s');
            }
        }
        return null;
    }
}
