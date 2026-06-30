<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/TicketHistory.php';

if (file_exists(__DIR__ . '/../../classes/AutomationEngine.php')) {
    require_once __DIR__ . '/../../classes/AutomationEngine.php';
}

security_apply_headers();

function webhook_receiver_json($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function webhook_receiver_default_settings()
{
    return array(
        'webhook_receiver_enabled' => '0',
        'webhook_receiver_token' => '',
        'webhook_receiver_allowed_ips' => '',
        'webhook_receiver_default_user_id' => '',
        'webhook_receiver_default_ticket_type_id' => '',
        'webhook_receiver_default_ticket_motive_id' => '',
        'webhook_receiver_duplicate_hours' => '24',
        'webhook_receiver_default_priority' => 'MEDIA',
        'webhook_receiver_auto_trigger_automation' => '1',
    );
}

function webhook_receiver_settings(PDO $conn)
{
    return AppSettings::getMany($conn, array_keys(webhook_receiver_default_settings()), webhook_receiver_default_settings());
}

function webhook_receiver_header($name)
{
    $target = strtolower($name);
    $headers = function_exists('getallheaders') ? getallheaders() : array();
    if (is_array($headers)) {
        foreach ($headers as $key => $value) {
            if (strtolower((string)$key) === $target) {
                return trim((string)$value);
            }
        }
    }

    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    return isset($_SERVER[$serverKey]) ? trim((string)$_SERVER[$serverKey]) : '';
}

function webhook_receiver_request_token()
{
    $token = webhook_receiver_header('X-Glpi-Webhook-Token');
    if ($token === '') {
        $token = webhook_receiver_header('X-Webhook-Token');
    }
    if ($token === '') {
        $auth = webhook_receiver_header('Authorization');
        if (stripos($auth, 'Bearer ') === 0) {
            $token = trim(substr($auth, 7));
        }
    }
    if ($token === '' && isset($_GET['token'])) {
        $token = trim((string)$_GET['token']);
    }
    return $token;
}

function webhook_receiver_split_list($value)
{
    $parts = preg_split('/[\r\n,;]+/', (string)$value);
    $out = array();
    foreach ($parts as $item) {
        $item = trim($item);
        if ($item !== '') {
            $out[] = $item;
        }
    }
    return $out;
}

function webhook_receiver_ip_in_cidr($ip, $cidr)
{
    if (strpos($cidr, '/') === false) {
        return $ip === $cidr;
    }

    list($subnet, $bits) = explode('/', $cidr, 2);
    $bits = (int)$bits;
    $ipLong = ip2long($ip);
    $subnetLong = ip2long($subnet);
    if ($ipLong === false || $subnetLong === false || $bits < 0 || $bits > 32) {
        return false;
    }
    $mask = -1 << (32 - $bits);
    return (($ipLong & $mask) === ($subnetLong & $mask));
}

function webhook_receiver_ip_allowed($clientIp, $allowedRaw)
{
    $rules = webhook_receiver_split_list($allowedRaw);
    if (empty($rules)) {
        return true;
    }

    foreach ($rules as $rule) {
        if ($rule === '*' || $rule === $clientIp) {
            return true;
        }
        if (strpos($rule, '/') !== false && webhook_receiver_ip_in_cidr($clientIp, $rule)) {
            return true;
        }
    }
    return false;
}

function webhook_receiver_redact($value)
{
    if (is_array($value)) {
        $safe = array();
        foreach ($value as $key => $item) {
            $normalized = strtolower((string)$key);
            if (preg_match('/token|senha|password|secret|credential|authorization|api[_-]?key/', $normalized)) {
                $safe[$key] = '[REDACTED]';
            } else {
                $safe[$key] = webhook_receiver_redact($item);
            }
        }
        return $safe;
    }
    return is_string($value) && strlen($value) > 2000 ? substr($value, 0, 2000) . '...' : $value;
}

function webhook_receiver_log($action, $status, array $context = array())
{
    $dir = realpath(__DIR__ . '/../../..');
    $logDir = ($dir ? $dir : (__DIR__ . '/../../..')) . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }

    $line = json_encode(array(
        'created_at' => date('c'),
        'action' => $action,
        'status' => $status,
        'ip' => function_exists('security_client_ip') ? security_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? ''),
        'context' => webhook_receiver_redact($context),
    ), JSON_UNESCAPED_UNICODE);

    @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'webhook_receiver.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function webhook_receiver_first_value(array $payload, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $payload) && $payload[$key] !== null && $payload[$key] !== '') {
            return $payload[$key];
        }
    }
    return $default;
}

function webhook_receiver_priority($severity, $fallback)
{
    $severity = strtolower(trim((string)$severity));
    $map = array(
        'disaster' => 'ALTA',
        'critical' => 'ALTA',
        'critico' => 'ALTA',
        'crítico' => 'ALTA',
        'high' => 'ALTA',
        'alta' => 'ALTA',
        'average' => 'MEDIA',
        'medium' => 'MEDIA',
        'media' => 'MEDIA',
        'média' => 'MEDIA',
        'warning' => 'MEDIA',
        'low' => 'BAIXA',
        'baixa' => 'BAIXA',
        'info' => 'BAIXA',
        'information' => 'BAIXA',
        'not classified' => 'BAIXA',
    );
    return isset($map[$severity]) ? $map[$severity] : (in_array($fallback, array('BAIXA', 'MEDIA', 'ALTA'), true) ? $fallback : 'MEDIA');
}

function webhook_receiver_find_user(PDO $conn, $value, $defaultUserId)
{
    $value = trim((string)$value);
    $user = null;

    if ($value !== '') {
        if (ctype_digit($value)) {
            $st = $conn->prepare("SELECT id, nome, email, usuario, foto FROM usuarios WHERE id = ? AND ativo = 1 LIMIT 1");
            $st->execute(array((int)$value));
            $user = $st->fetch(PDO::FETCH_ASSOC);
        }
        if (!$user && filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $st = $conn->prepare("SELECT id, nome, email, usuario, foto FROM usuarios WHERE email = ? AND ativo = 1 LIMIT 1");
            $st->execute(array($value));
            $user = $st->fetch(PDO::FETCH_ASSOC);
        }
        if (!$user) {
            $st = $conn->prepare("SELECT id, nome, email, usuario, foto FROM usuarios WHERE (usuario = ? OR nome LIKE ?) AND ativo = 1 ORDER BY id LIMIT 1");
            $st->execute(array($value, '%' . $value . '%'));
            $user = $st->fetch(PDO::FETCH_ASSOC);
        }
    }

    if (!$user && (int)$defaultUserId > 0) {
        $st = $conn->prepare("SELECT id, nome, email, usuario, foto FROM usuarios WHERE id = ? AND ativo = 1 LIMIT 1");
        $st->execute(array((int)$defaultUserId));
        $user = $st->fetch(PDO::FETCH_ASSOC);
    }

    if (!$user) {
        $st = $conn->query("SELECT id, nome, email, usuario, foto FROM usuarios WHERE ativo = 1 ORDER BY CASE WHEN LOWER(COALESCE(nivel, '')) IN ('admin','dev','developer','desenvolvedor') THEN 0 ELSE 1 END, id LIMIT 1");
        $user = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
    }

    if (!$user) {
        return array(
            'id' => null,
            'nome' => 'Webhook Externo',
            'email' => 'webhook@localhost',
            'usuario' => 'webhook',
            'foto' => null,
        );
    }

    if (empty($user['email'])) {
        $user['email'] = 'webhook@localhost';
    }
    return $user;
}

function webhook_receiver_find_ticket_type(PDO $conn, $id, $term)
{
    $id = (int)$id;
    if ($id > 0) {
        $st = $conn->prepare("SELECT id, name FROM ticket_types WHERE id = ? AND is_active = 1 LIMIT 1");
        $st->execute(array($id));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }

    $term = trim((string)$term);
    if ($term !== '') {
        $st = $conn->prepare("SELECT id, name FROM ticket_types WHERE is_active = 1 AND LOWER(name) LIKE LOWER(?) ORDER BY sort_order, id LIMIT 1");
        $st->execute(array('%' . $term . '%'));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }

    $st = $conn->query("SELECT id, name FROM ticket_types WHERE is_active = 1 ORDER BY sort_order, id LIMIT 1");
    return $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
}

function webhook_receiver_find_ticket_motive(PDO $conn, $id, $ticketTypeId, $term)
{
    if ((int)$ticketTypeId <= 0) {
        return null;
    }

    $id = (int)$id;
    if ($id > 0) {
        $st = $conn->prepare("SELECT id, name FROM ticket_motives WHERE id = ? AND ticket_type_id = ? AND is_active = 1 LIMIT 1");
        $st->execute(array($id, (int)$ticketTypeId));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }

    $term = trim((string)$term);
    if ($term !== '') {
        $st = $conn->prepare("SELECT id, name FROM ticket_motives WHERE ticket_type_id = ? AND is_active = 1 AND LOWER(name) LIKE LOWER(?) ORDER BY sort_order, id LIMIT 1");
        $st->execute(array((int)$ticketTypeId, '%' . $term . '%'));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }
    return null;
}

function webhook_receiver_find_duplicate(PDO $conn, $subject, $host, $externalId, $hours)
{
    $hours = max(1, min(168, (int)$hours));
    $conditions = array('assunto = :subject');
    $params = array(':subject' => substr((string)$subject, 0, 255));

    if ((string)$host !== '') {
        $conditions[] = 'descricao LIKE :host';
        $params[':host'] = '%' . (string)$host . '%';
    }
    if ((string)$externalId !== '') {
        $conditions[] = 'descricao LIKE :external_id';
        $params[':external_id'] = '%' . (string)$externalId . '%';
    }

    $sql = "
        SELECT id, status
        FROM chamados
        WHERE UPPER(COALESCE(status, '')) NOT IN ('FECHADO', 'RESOLVIDO', 'CANCELADO', 'CLOSED')
          AND data_criacao >= DATE_SUB(NOW(), INTERVAL " . $hours . " HOUR)
          AND (" . implode(' OR ', $conditions) . ")
        ORDER BY id DESC
        LIMIT 1
    ";
    $st = $conn->prepare($sql);
    $st->execute($params);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ? (int)$row['id'] : 0;
}

function webhook_receiver_description(array $payload, $source, $severity, $host, $externalId, $message)
{
    $safePayload = webhook_receiver_redact($payload);
    $extra = json_encode($safePayload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (strlen((string)$extra) > 5000) {
        $extra = substr((string)$extra, 0, 5000) . "\n...";
    }

    $lines = array(
        'Evento recebido via Webhook Receptor GLPI.',
        '',
        'Origem: ' . ($source !== '' ? $source : 'Não informada'),
        'Host/Objeto: ' . ($host !== '' ? $host : 'Não informado'),
        'Severidade: ' . ($severity !== '' ? $severity : 'Não informada'),
    );
    if ($externalId !== '') {
        $lines[] = 'ID externo: ' . $externalId;
    }
    $lines[] = '';
    $lines[] = 'Descrição:';
    $lines[] = (string)$message;
    $lines[] = '';
    $lines[] = 'Payload seguro:';
    $lines[] = (string)$extra;
    return implode("\n", $lines);
}

function webhook_receiver_notify(PDO $conn, $ticketId, array $user, $subject)
{
    try {
        if (!empty($user['id'])) {
            $st = $conn->prepare("INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read) VALUES (?, ?, ?, ?, 'ticket', 'nova', 0)");
            $st->execute(array((int)$user['id'], (int)$ticketId, 'Chamado criado via webhook', 'O chamado "' . $subject . '" foi criado por integração externa.'));
        }

        $admins = $conn->query("SELECT id FROM usuarios WHERE ativo = 1 AND LOWER(COALESCE(nivel, '')) IN ('admin', 'desenvolvedor', 'developer', 'dev')");
        $rows = $admins ? $admins->fetchAll(PDO::FETCH_ASSOC) : array();
        if ($rows) {
            $st = $conn->prepare("INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read) VALUES (?, ?, ?, ?, 'ticket', 'nova', 0)");
            foreach ($rows as $admin) {
                $st->execute(array((int)$admin['id'], (int)$ticketId, 'Novo chamado via webhook', 'Integração externa abriu o chamado "' . $subject . '".'));
            }
        }
    } catch (Throwable $e) {
        error_log('[WEBHOOK_RECEIVER_NOTIFY] ' . $e->getMessage());
    }
}

function webhook_receiver_ticket_log(PDO $conn, $ticketId, $action, $description)
{
    try {
        $st = $conn->prepare("INSERT INTO ticket_logs (ticket_id, user_id, action, description) VALUES (?, NULL, ?, ?)");
        $st->execute(array((int)$ticketId, (string)$action, (string)$description));
    } catch (Throwable $e) {
        error_log('[WEBHOOK_RECEIVER_TICKET_LOG] ' . $e->getMessage());
    }
}

function webhook_receiver_create_ticket(PDO $conn, array $settings, array $payload)
{
    $subject = trim((string)webhook_receiver_first_value($payload, array('titulo', 'title', 'subject', 'assunto'), 'Ticket via Webhook'));
    $subject = substr($subject !== '' ? $subject : 'Ticket via Webhook', 0, 255);
    $message = (string)webhook_receiver_first_value($payload, array('descricao', 'description', 'body', 'message', 'mensagem'), 'Sem descrição informada.');
    $severityRaw = (string)webhook_receiver_first_value($payload, array('severidade', 'severity', 'level', 'prioridade'), '');
    $priority = webhook_receiver_priority($severityRaw, (string)$settings['webhook_receiver_default_priority']);
    $source = (string)webhook_receiver_first_value($payload, array('origem', 'source', 'sistema', 'system'), 'webhook');
    $host = (string)webhook_receiver_first_value($payload, array('host', 'hostname', 'object', 'objeto', 'equipamento'), '');
    $externalId = (string)webhook_receiver_first_value($payload, array('external_id', 'event_id', 'trigger_id', 'id_externo'), '');

    $duplicate = webhook_receiver_find_duplicate($conn, $subject, $host, $externalId, $settings['webhook_receiver_duplicate_hours']);
    if ($duplicate > 0) {
        TicketHistory::record($conn, $duplicate, TicketHistory::ACTION_COMMENT, 'Webhook', null, null, 'Evento duplicado recebido pelo webhook e vinculado a este chamado.', array(
            'source' => $source,
            'host' => $host,
            'external_id' => $externalId,
            'payload' => webhook_receiver_redact($payload),
        ));
        return array('duplicate' => true, 'ticket_id' => $duplicate);
    }

    $requesterValue = webhook_receiver_first_value($payload, array('usuario_id', 'solicitante_id', 'solicitante', 'requester', 'user', 'email', 'user_email'), '');
    $user = webhook_receiver_find_user($conn, $requesterValue, $settings['webhook_receiver_default_user_id']);

    $typeTerm = (string)webhook_receiver_first_value($payload, array('tipo', 'type', 'ticket_type', 'categoria', 'category'), '');
    $typeId = webhook_receiver_first_value($payload, array('ticket_type_id', 'tipo_chamado_id'), $settings['webhook_receiver_default_ticket_type_id']);
    $type = webhook_receiver_find_ticket_type($conn, $typeId, $typeTerm);

    $motiveTerm = (string)webhook_receiver_first_value($payload, array('motivo', 'motive', 'subcategoria', 'subcategory'), '');
    $motiveId = webhook_receiver_first_value($payload, array('ticket_motive_id', 'motivo_id'), $settings['webhook_receiver_default_ticket_motive_id']);
    $motive = $type ? webhook_receiver_find_ticket_motive($conn, $motiveId, $type['id'], $motiveTerm) : null;

    $description = webhook_receiver_description($payload, $source, $severityRaw, $host, $externalId, $message);
    $tags = array_filter(array('webhook', $source, $host));
    $tags = substr(implode(',', array_unique($tags)), 0, 255);

    $conn->beginTransaction();
    try {
        $st = $conn->prepare("
            INSERT INTO chamados (
                solicitante, email, assunto, descricao, motivo, quem, status,
                responsavel, urgencia, tipo_solicitacao, ticket_type_id, ticket_motive_id,
                avatar, usuario_id, atendente_id, prioridade, anexo, tags
            ) VALUES (
                :solicitante, :email, :assunto, :descricao, :motivo, :quem, 'ABERTO',
                NULL, :urgencia, :tipo_solicitacao, :ticket_type_id, :ticket_motive_id,
                :avatar, :usuario_id, NULL, :prioridade, NULL, :tags
            )
        ");
        $st->execute(array(
            ':solicitante' => substr((string)$user['nome'], 0, 100),
            ':email' => substr((string)$user['email'], 0, 150),
            ':assunto' => $subject,
            ':descricao' => $description,
            ':motivo' => $motive ? $motive['name'] : ($motiveTerm !== '' ? substr($motiveTerm, 0, 255) : null),
            ':quem' => 'webhook',
            ':urgencia' => strtolower($priority),
            ':tipo_solicitacao' => $type ? $type['name'] : ($typeTerm !== '' ? substr($typeTerm, 0, 100) : 'Webhook'),
            ':ticket_type_id' => $type ? (int)$type['id'] : null,
            ':ticket_motive_id' => $motive ? (int)$motive['id'] : null,
            ':avatar' => isset($user['foto']) ? $user['foto'] : null,
            ':usuario_id' => !empty($user['id']) ? (int)$user['id'] : null,
            ':prioridade' => $priority,
            ':tags' => $tags !== '' ? $tags : null,
        ));

        $ticketId = (int)$conn->lastInsertId();
        TicketHistory::record($conn, $ticketId, TicketHistory::ACTION_CREATION, 'Webhook', null, null, 'Chamado criado por webhook externo.', array(
            'source' => $source,
            'host' => $host,
            'external_id' => $externalId,
            'payload' => webhook_receiver_redact($payload),
        ));
        webhook_receiver_ticket_log($conn, $ticketId, 'webhook_create', 'Chamado criado pelo Webhook Receptor GLPI.');
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }

    webhook_receiver_notify($conn, $ticketId, $user, $subject);

    $automationResult = null;
    if ((string)$settings['webhook_receiver_auto_trigger_automation'] === '1' && class_exists('AutomationEngine')) {
        try {
            $automationResult = AutomationEngine::processPasswordResetTicket($conn, array(
                'ticket_id' => $ticketId,
                'user_id' => !empty($user['id']) ? (int)$user['id'] : null,
                'user_name' => (string)$user['nome'],
                'user_email' => (string)$user['email'],
                'user_login' => (string)($user['usuario'] ?? ''),
                'ticket_type' => $type ? (string)$type['name'] : $typeTerm,
                'motive' => $motive ? (string)$motive['name'] : $motiveTerm,
                'subject' => $subject,
                'description' => $description,
            ));
        } catch (Throwable $e) {
            $automationResult = array('success' => false, 'message' => $e->getMessage());
        }
    }

    return array(
        'duplicate' => false,
        'ticket_id' => $ticketId,
        'automation' => $automationResult,
    );
}

function webhook_receiver_update_ticket(PDO $conn, array $payload)
{
    $ticketId = (int)webhook_receiver_first_value($payload, array('ticket_id', 'chamado_id', 'id'), 0);
    if ($ticketId <= 0) {
        webhook_receiver_json(array('success' => false, 'message' => 'Informe ticket_id/chamado_id para atualizar.'), 422);
    }

    $st = $conn->prepare("SELECT id, status FROM chamados WHERE id = ? LIMIT 1");
    $st->execute(array($ticketId));
    $ticket = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ticket) {
        webhook_receiver_json(array('success' => false, 'message' => 'Chamado não encontrado.'), 404);
    }

    $message = (string)webhook_receiver_first_value($payload, array('mensagem', 'message', 'description', 'followup', 'comentario'), 'Atualização recebida via webhook.');
    $conn->prepare("UPDATE chamados SET data_atualizacao = NOW() WHERE id = ?")->execute(array($ticketId));
    TicketHistory::record($conn, $ticketId, TicketHistory::ACTION_COMMENT, 'Webhook', null, null, $message, array(
        'payload' => webhook_receiver_redact($payload),
    ));
    webhook_receiver_ticket_log($conn, $ticketId, 'webhook_update', 'Atualização recebida pelo Webhook Receptor GLPI.');

    return array('ticket_id' => $ticketId);
}

function webhook_receiver_close_ticket(PDO $conn, array $payload)
{
    $ticketId = (int)webhook_receiver_first_value($payload, array('ticket_id', 'chamado_id', 'id'), 0);
    if ($ticketId <= 0) {
        webhook_receiver_json(array('success' => false, 'message' => 'Informe ticket_id/chamado_id para fechar.'), 422);
    }

    $st = $conn->prepare("SELECT id, status FROM chamados WHERE id = ? LIMIT 1");
    $st->execute(array($ticketId));
    $ticket = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ticket) {
        webhook_receiver_json(array('success' => false, 'message' => 'Chamado não encontrado.'), 404);
    }

    $solution = (string)webhook_receiver_first_value($payload, array('solucao', 'solution', 'message', 'mensagem'), 'Chamado fechado por webhook externo.');
    $conn->prepare("UPDATE chamados SET status = 'FECHADO', completed_at = NOW(), closed_reason = ? WHERE id = ?")->execute(array($solution, $ticketId));
    TicketHistory::record($conn, $ticketId, TicketHistory::ACTION_CLOSE, 'Webhook', null, $ticket['status'], 'FECHADO', array(
        'solution' => $solution,
        'payload' => webhook_receiver_redact($payload),
    ));
    webhook_receiver_ticket_log($conn, $ticketId, 'webhook_close', 'Chamado fechado pelo Webhook Receptor GLPI.');

    return array('ticket_id' => $ticketId);
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        webhook_receiver_json(array('success' => false, 'message' => 'Falha na conexão com o banco.'), 500);
    }

    $settings = webhook_receiver_settings($conn);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $enabled = (string)$settings['webhook_receiver_enabled'] === '1';
    $configuredToken = trim((string)$settings['webhook_receiver_token']);
    $clientIp = function_exists('security_client_ip') ? security_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');

    if (!$enabled) {
        webhook_receiver_json(array('success' => false, 'message' => 'Webhook receptor está desativado no painel Automação.'), 503);
    }
    if ($configuredToken === '') {
        webhook_receiver_json(array('success' => false, 'message' => 'Webhook receptor sem token configurado.'), 503);
    }
    if (!webhook_receiver_ip_allowed($clientIp, $settings['webhook_receiver_allowed_ips'])) {
        webhook_receiver_log('auth', 'denied_ip', array('ip' => $clientIp));
        webhook_receiver_json(array('success' => false, 'message' => 'IP não autorizado para este webhook.'), 403);
    }
    if (!hash_equals($configuredToken, webhook_receiver_request_token())) {
        webhook_receiver_log('auth', 'invalid_token', array('ip' => $clientIp));
        webhook_receiver_json(array('success' => false, 'message' => 'Token inválido.'), 401);
    }

    if ($method === 'GET') {
        webhook_receiver_json(array(
            'success' => true,
            'service' => 'GLPI Webhook Receiver',
            'status' => 'ready',
            'actions' => array('create', 'update', 'close'),
            'auth_header' => 'X-Glpi-Webhook-Token',
        ));
    }

    if ($method !== 'POST') {
        webhook_receiver_json(array('success' => false, 'message' => 'Método não permitido.'), 405);
    }

    $raw = (string)file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        webhook_receiver_json(array('success' => false, 'message' => 'JSON inválido.'), 400);
    }

    $action = strtolower(trim((string)webhook_receiver_first_value($payload, array('acao', 'action', 'event_action'), 'create')));
    if (in_array($action, array('new', 'create_ticket', 'open'), true)) {
        $action = 'create';
    } elseif (in_array($action, array('comment', 'followup', 'add_followup'), true)) {
        $action = 'update';
    } elseif (in_array($action, array('resolve', 'resolved', 'closed'), true)) {
        $action = 'close';
    }

    if ($action === 'create') {
        $result = webhook_receiver_create_ticket($conn, $settings, $payload);
        webhook_receiver_log('create', 'success', array('ticket_id' => $result['ticket_id'], 'duplicate' => $result['duplicate']));
        webhook_receiver_json(array(
            'success' => true,
            'action' => 'create',
            'duplicate' => $result['duplicate'],
            'ticket_id' => $result['ticket_id'],
            'automation' => $result['automation'],
        ), $result['duplicate'] ? 200 : 201);
    }

    if ($action === 'update') {
        $result = webhook_receiver_update_ticket($conn, $payload);
        webhook_receiver_log('update', 'success', array('ticket_id' => $result['ticket_id']));
        webhook_receiver_json(array('success' => true, 'action' => 'update', 'ticket_id' => $result['ticket_id']));
    }

    if ($action === 'close') {
        $result = webhook_receiver_close_ticket($conn, $payload);
        webhook_receiver_log('close', 'success', array('ticket_id' => $result['ticket_id']));
        webhook_receiver_json(array('success' => true, 'action' => 'close', 'ticket_id' => $result['ticket_id']));
    }

    webhook_receiver_json(array('success' => false, 'message' => 'Ação inválida. Use create, update ou close.'), 422);
} catch (Throwable $e) {
    webhook_receiver_log('exception', 'error', array('message' => $e->getMessage()));
    webhook_receiver_json(array('success' => false, 'message' => 'Falha no receptor webhook: ' . $e->getMessage()), 500);
}
