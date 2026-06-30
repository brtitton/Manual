<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/WebhookManager.php';
require_once __DIR__ . '/../../classes/WebhookHandlerInterface.php';

security_rate_limit('webhook_ip_' . (trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0])), 120, 60);

$timeStart = microtime(true);

header('Content-Type: application/json; charset=utf-8');

function wh_json(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function wh_client_ip(): string
{
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $key) {
        $val = $_SERVER[$key] ?? '';
        if ($val !== '') {
            return trim(explode(',', $val)[0]);
        }
    }
    return '';
}

function wh_header(string $name): string
{
    $target = strtolower($name);
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    if (is_array($headers)) {
        foreach ($headers as $key => $value) {
            if (strtolower((string)$key) === $target) {
                return trim((string)$value);
            }
        }
    }

    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    return trim((string)($_SERVER[$serverKey] ?? ''));
}

function wh_request_token(): string
{
    foreach (['x-api-key', 'X-API-Key', 'X-Webhook-Token', 'X-Glpi-Webhook-Token', 'X-GLPI-Webhook-Token'] as $header) {
        $token = wh_header($header);
        if ($token !== '') {
            return $token;
        }
    }

    $authorization = wh_header('Authorization');
    if (stripos($authorization, 'Bearer ') === 0) {
        return trim(substr($authorization, 7));
    }

    return trim((string)($_GET['token'] ?? ''));
}

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    wh_json(['success' => false, 'message' => 'Método não permitido.'], 405);
}

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') {
    wh_json(['success' => false, 'message' => 'Parâmetro slug ausente.'], 400);
}

try {
    $db   = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        wh_json(['success' => false, 'message' => 'Erro de conexão.'], 500);
    }

    $manager  = new WebhookManager($conn);
    $endpoint = $manager->findBySlug($slug);

    if (!$endpoint) {
        wh_json(['success' => false, 'message' => 'Endpoint não encontrado.'], 404);
    }

    $clientIp = wh_client_ip();

    // Valida IP whitelist
    if (!$manager->validateIp($endpoint, $clientIp)) {
        $manager->logRequest((int)$endpoint['id'], $slug, [
            'ip' => $clientIp, 'status' => 'unauthorized', 'response_code' => 403,
            'error_msg' => 'IP não autorizado.',
        ]);
        $manager->updateStats((int)$endpoint['id'], true);
        wh_json(['success' => false, 'message' => 'IP não autorizado.'], 403);
    }

    // Valida token. Suporta x-api-key, X-Webhook-Token, X-Glpi-Webhook-Token, Bearer e ?token para testes locais.
    $receivedToken = wh_request_token();
    if (!$manager->validateToken($endpoint, $receivedToken)) {
        $manager->logRequest((int)$endpoint['id'], $slug, [
            'ip' => $clientIp, 'status' => 'unauthorized', 'response_code' => 401,
            'error_msg' => 'Token inválido.',
        ]);
        $manager->updateStats((int)$endpoint['id'], true);
        wh_json(['success' => false, 'message' => 'Token inválido.'], 401);
    }

    // Lê e decodifica payload
    $rawBody    = file_get_contents('php://input') ?: '';
    $rawBody    = (string)preg_replace('/^\xEF\xBB\xBF/', '', $rawBody);
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));

    $payload = [];
    if (str_contains($contentType, 'application/json') || trim($rawBody) !== '') {
        $decoded = json_decode($rawBody, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $payload = $decoded;
        }
    }
    if (empty($payload)) {
        $payload = $_POST;
    }

    $payloadHash = hash('sha256', $rawBody);

    // Resolve e executa handler
    $handlerClass = $endpoint['handler_class'];
    $handlerFile  = __DIR__ . '/../../classes/webhook_handlers/' . $handlerClass . '.php';
    if (!is_file($handlerFile)) {
        $manager->logRequest((int)$endpoint['id'], $slug, [
            'ip' => $clientIp, 'status' => 'error', 'response_code' => 500,
            'error_msg' => "Handler {$handlerClass} não encontrado.",
        ]);
        $manager->updateStats((int)$endpoint['id'], true);
        wh_json(['success' => false, 'message' => 'Handler não configurado.'], 500);
    }

    require_once $handlerFile;
    if (!class_exists($handlerClass) || !is_subclass_of($handlerClass, WebhookHandlerInterface::class)) {
        $manager->logRequest((int)$endpoint['id'], $slug, [
            'ip' => $clientIp, 'status' => 'error', 'response_code' => 500,
            'error_msg' => "Handler {$handlerClass} invalido.",
        ]);
        $manager->updateStats((int)$endpoint['id'], true);
        wh_json(['success' => false, 'message' => 'Handler invalido.'], 500);
    }

    $handler = new $handlerClass();
    $config  = json_decode((string)($endpoint['config_json'] ?? '{}'), true) ?: [];
    $config['__endpoint_id'] = (int)$endpoint['id'];
    $config['__endpoint_slug'] = $slug;
    $config['__payload_hash'] = $payloadHash;
    $config['__client_ip'] = $clientIp;

    $result = $handler->handle($conn, $payload, $config);

    $processingMs = (int)round((microtime(true) - $timeStart) * 1000);
    $isError      = !($result['success'] ?? false);
    $status       = $result['status'] ?? ($isError ? 'error' : 'processed');
    $responseCode = match ($status) {
        'processed'    => 201,
        'duplicate'    => 200,
        'error'        => 422,
        'unauthorized' => 401,
        default        => 200,
    };

    $manager->logRequest((int)$endpoint['id'], $slug, [
        'ip'             => $clientIp,
        'status'         => $status,
        'response_code'  => $responseCode,
        'processing_ms'  => $processingMs,
        'payload_hash'   => $payloadHash,
        'error_msg'      => $isError ? ($result['message'] ?? null) : null,
        'handler_result' => $result['data'] ?? null,
    ]);
    $manager->updateStats((int)$endpoint['id'], $isError);

    wh_json([
        'success' => $result['success'],
        'message' => $result['message'] ?? '',
        'status'  => $status,
    ], $responseCode);

} catch (Throwable $e) {
    error_log('[webhook/receive] ' . $e->getMessage());
    wh_json(['success' => false, 'message' => 'Erro interno.'], 500);
}
