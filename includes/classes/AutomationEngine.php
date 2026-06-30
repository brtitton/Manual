<?php

class AutomationEngine
{
    private const CONFIG_PATH = __DIR__ . '/../config/automation_config.json';

    public static function processPasswordResetTicket(PDO $conn, array $ticket): array
    {
        $config = self::readConfig();
        $settings = $config['settings'] ?? [];

        if (empty($settings['enabled'])) {
            return ['success' => false, 'skipped' => true, 'message' => 'Automação desativada.'];
        }

        $rule = self::matchRule($config, $ticket);
        if (!$rule) {
            return ['success' => false, 'skipped' => true, 'message' => 'Nenhuma regra de automação compatível.'];
        }

        $apiBaseUrl = rtrim(trim((string)($settings['api_base_url'] ?? '')), '/');
        if ($apiBaseUrl === '') {
            self::addHistory($conn, (int)$ticket['ticket_id'], 'Automação de senha não executada: URL da API Linux não configurada.');
            return ['success' => false, 'message' => 'URL da API Linux não configurada.'];
        }

        $userEmail = trim((string)($ticket['user_email'] ?? ''));
        $userLogin = trim((string)($ticket['user_login'] ?? ''));
        $ticketId = (int)($ticket['ticket_id'] ?? 0);

        if ($ticketId <= 0 || !filter_var($userEmail, FILTER_VALIDATE_EMAIL) || $userLogin === '') {
            self::addHistory($conn, $ticketId, 'Automação de senha não executada: ticket, e-mail ou login do usuário inválido.');
            return ['success' => false, 'message' => 'Dados insuficientes para automação.'];
        }

        $adTarget = self::resolveAdTarget($rule, $settings, $ticket);
        $deliveryMode = strtolower(trim((string)($ticket['delivery_mode'] ?? 'email')));
        if (!in_array($deliveryMode, ['email', 'glpi'], true)) {
            $deliveryMode = 'email';
        }
        $headers = [];
        if (!empty($settings['api_key'])) {
            $headers[] = 'X-Automation-Key: ' . $settings['api_key'];
        }

        $response = self::httpJson('POST', $apiBaseUrl . '/password-reset/create', $headers, [
            'ticket_id' => $ticketId,
            'user_email' => $userEmail,
            'user_login' => $userLogin,
            'ad_target' => $adTarget,
            'delivery_mode' => $deliveryMode,
        ]);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            $message = self::responseMessage($response);
            self::addHistory($conn, $ticketId, 'Automação de senha falhou ao chamar a API Linux. Retorno: ' . $message);
            return ['success' => false, 'message' => $message, 'status' => $response['status'], 'ad_target' => $adTarget];
        }

        if ($deliveryMode === 'glpi') {
            $resetUrl = is_array($response['json']) ? trim((string)($response['json']['reset_url'] ?? '')) : '';
            if ($resetUrl !== '') {
                self::addHistory($conn, $ticketId, 'Link seguro de alteração de senha gerado e exibido ao solicitante pelo GLPI.');
            } else {
                self::addHistory($conn, $ticketId, 'Automação de alteração de senha acionada para entrega pelo GLPI. Destino AD: ' . strtoupper($adTarget) . '.');
            }
        } else {
            self::addHistory($conn, $ticketId, 'Automação de alteração de senha acionada. Destino AD: ' . strtoupper($adTarget) . '.');
        }

        return [
            'success' => true,
            'message' => 'Automação acionada com sucesso.',
            'status' => $response['status'],
            'ad_target' => $adTarget,
            'delivery_mode' => $deliveryMode,
            'reset_url' => is_array($response['json']) ? ($response['json']['reset_url'] ?? null) : null,
            'response' => $response['json'],
        ];
    }

    private static function readConfig(): array
    {
        if (!is_file(self::CONFIG_PATH)) {
            return self::defaultConfig();
        }

        $decoded = json_decode((string)file_get_contents(self::CONFIG_PATH), true);
        if (!is_array($decoded)) {
            return self::defaultConfig();
        }

        return array_replace_recursive(self::defaultConfig(), $decoded);
    }

    private static function defaultConfig(): array
    {
        return [
            'settings' => [
                'enabled' => false,
                'api_base_url' => '',
                'api_key' => '',
                'category_name' => 'Alteração de Senha',
                'default_ad_target' => 'cohab',
            ],
            'automations' => [],
        ];
    }

    private static function matchRule(array $config, array $ticket): ?array
    {
        $rules = $config['automations'] ?? [];
        if (!$rules) {
            $rules = [[
                'name' => 'Alteração de senha AD',
                'category_name' => $config['settings']['category_name'] ?? 'Alteração de Senha',
                'enabled' => true,
                'ad_target' => 'auto',
                'keywords' => 'rede, meu rh, meurh, email, e-mail, vpn, correio',
            ]];
        }

        $haystack = self::normalize(implode(' ', [
            $ticket['ticket_type'] ?? '',
            $ticket['motive'] ?? '',
            $ticket['subject'] ?? '',
            $ticket['description'] ?? '',
        ]));

        if (self::looksLikePasswordReset($haystack)) {
            foreach ($rules as $rule) {
                if (!empty($rule['enabled'])) {
                    return $rule;
                }
            }
        }

        foreach ($rules as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }

            $category = self::normalize((string)($rule['category_name'] ?? ''));
            if ($category !== '' && strpos($haystack, $category) !== false) {
                return $rule;
            }
        }

        return null;
    }

    private static function looksLikePasswordReset(string $haystack): bool
    {
        return strpos($haystack, 'senha') !== false
            && (
                strpos($haystack, 'alter') !== false
                || strpos($haystack, 'troca') !== false
                || strpos($haystack, 'reset') !== false
                || strpos($haystack, 'redefin') !== false
            );
    }

    private static function resolveAdTarget(array $rule, array $settings, array $ticket): string
    {
        $target = strtolower(trim((string)($rule['ad_target'] ?? 'auto')));
        if (in_array($target, ['cohab', 'camg'], true)) {
            return $target;
        }

        $motive = self::normalize((string)($ticket['motive'] ?? ''));
        $targetByMotive = self::targetFromPasswordMotive($motive);
        if ($targetByMotive !== null) {
            return $targetByMotive;
        }

        $haystack = self::normalize(implode(' ', [
            $ticket['ticket_type'] ?? '',
            $ticket['motive'] ?? '',
            $ticket['subject'] ?? '',
            $ticket['description'] ?? '',
        ]));

        $targetByText = self::targetFromPasswordMotive($haystack);
        if ($targetByText !== null) {
            return $targetByText;
        }

        $default = strtolower(trim((string)($settings['default_ad_target'] ?? 'cohab')));
        return in_array($default, ['cohab', 'camg'], true) ? $default : 'cohab';
    }

    private static function targetFromPasswordMotive(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        if (preg_match('/\b(e mail|email|mail|vpn|correio)\b/', $text)) {
            return 'camg';
        }

        if (preg_match('/\b(rede|meu rh|meurh)\b/', $text)) {
            return 'cohab';
        }

        return null;
    }

    private static function normalize(string $value): string
    {
        $value = strtolower(trim($value));
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if ($converted !== false) {
                $value = $converted;
            }
        }
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value);
        return trim((string)preg_replace('/\s+/', ' ', (string)$value));
    }

    private static function httpJson(string $method, string $url, array $headers, array $payload): array
    {
        $headerLines = array_merge(['Content-Type: application/json'], $headers);
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headerLines,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 12,
            ]);
            $raw = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($raw === false) {
                return ['status' => 0, 'json' => null, 'raw' => '', 'error' => $error ?: 'Falha HTTP.'];
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => $method,
                    'header' => implode("\r\n", $headerLines),
                    'content' => $body ?: '',
                    'timeout' => 12,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = @file_get_contents($url, false, $context);
            $status = 0;
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $status = (int)$m[1];
            }
            if ($raw === false) {
                return ['status' => $status, 'json' => null, 'raw' => '', 'error' => 'Falha HTTP.'];
            }
        }

        $decoded = json_decode((string)$raw, true);
        return ['status' => $status, 'json' => is_array($decoded) ? $decoded : null, 'raw' => (string)$raw, 'error' => null];
    }

    private static function responseMessage(array $response): string
    {
        if (!empty($response['error'])) {
            return (string)$response['error'];
        }
        if (is_array($response['json'])) {
            return (string)($response['json']['message'] ?? $response['json']['detail'] ?? json_encode($response['json'], JSON_UNESCAPED_UNICODE));
        }
        return trim((string)($response['raw'] ?? '')) ?: 'HTTP ' . (int)($response['status'] ?? 0);
    }

    private static function addHistory(PDO $conn, int $ticketId, string $message): void
    {
        if ($ticketId <= 0) {
            return;
        }
        $stmt = $conn->prepare("
            INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
            VALUES (?, 'Sistema', ?, NULL, NOW())
        ");
        $stmt->execute([$ticketId, $message]);
    }
}
