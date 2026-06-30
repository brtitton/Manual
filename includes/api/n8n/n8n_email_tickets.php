<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/TicketHistory.php';
require_once __DIR__ . '/../../classes/EmailLog.php';
require_once __DIR__ . '/../../helpers/email_dispatch.php';

security_apply_headers();
header('Content-Type: application/json; charset=utf-8');

function n8n_email_authorization_header(): string
{
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['HTTP_AUTHORIZATION'];
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'authorization') {
                return (string)$value;
            }
        }
    }
    return '';
}

function n8n_email_config(): array
{
    $path = __DIR__ . '/../../config/n8n_config.php';
    if (is_file($path)) {
        $config = require $path;
        return is_array($config) ? $config : array();
    }
    return array();
}

function n8n_email_authenticate(): void
{
    $config = n8n_email_config();

    // Verifica se integração está habilitada (arquivo de config ou AppSettings)
    $enabledInFile = !empty($config['enabled']);
    $enabledInDb   = false;
    $tokenFromDb   = '';
    try {
        $db  = new Database();
        $c   = $db->getConnection();
        if ($c) {
            $enabledInDb = (AppSettings::get($c, 'email_ticket_enabled', '0') === '1');
            $tokenFromDb = (string)AppSettings::get($c, 'email_ticket_token', '');
        }
    } catch (Throwable $e) {}

    if (!$enabledInFile && !$enabledInDb) {
        security_json(array('success' => false, 'message' => 'Integração n8n desativada.'), 503);
    }

    // Token: AppSettings tem prioridade, arquivo é fallback
    $expected = $tokenFromDb !== '' ? $tokenFromDb : (string)($config['api_token'] ?? '');

    $provided = '';
    $auth = n8n_email_authorization_header();
    if (stripos($auth, 'Bearer ') === 0) {
        $provided = trim(substr($auth, 7));
    }
    if ($provided === '' && !empty($_SERVER['HTTP_X_N8N_TOKEN'])) {
        $provided = (string)$_SERVER['HTTP_X_N8N_TOKEN'];
    }

    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        security_log_denied('Token inválido na API n8n de abertura por e-mail.', array(
            'endpoint' => 'n8n_email_tickets',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ));
        security_json(array('success' => false, 'message' => 'Não autorizado.'), 401);
    }
}

function n8n_email_input(): array
{
    $raw = file_get_contents('php://input');
    $json = $raw ? json_decode($raw, true) : null;
    if (is_array($json)) {
        return $json;
    }

    if (!empty($_POST['payload'])) {
        $payload = json_decode((string)$_POST['payload'], true);
        if (is_array($payload)) {
            return array_merge($_POST, $payload);
        }
    }

    return $_POST ?: array();
}

function n8n_email_ensure_schema(PDO $conn): void
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS email_ticket_imports (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            message_id VARCHAR(255) COLLATE utf8mb4_general_ci NOT NULL,
            chamado_id INT UNSIGNED DEFAULT NULL,
            sender_email VARCHAR(190) COLLATE utf8mb4_general_ci NOT NULL,
            sender_name VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
            subject VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
            received_at DATETIME DEFAULT NULL,
            processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            status VARCHAR(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'created',
            payload_hash VARCHAR(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
            error_message TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_email_ticket_imports_message (message_id),
            KEY idx_email_ticket_imports_chamado (chamado_id),
            KEY idx_email_ticket_imports_sender (sender_email),
            KEY idx_email_ticket_imports_status (status),
            KEY idx_email_ticket_imports_processed (processed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function n8n_email_table_columns(PDO $conn, string $table): array
{
    $stmt = $conn->prepare("
        SELECT COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute(array(':table_name' => $table));
    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: array();
}

function n8n_email_normalize_priority(string $value): array
{
    $value = strtolower(trim($value));
    $map = array(
        'alta' => array('urgencia' => 'alta', 'prioridade' => 'ALTA'),
        'high' => array('urgencia' => 'alta', 'prioridade' => 'ALTA'),
        'media' => array('urgencia' => 'media', 'prioridade' => 'MEDIA'),
        'média' => array('urgencia' => 'media', 'prioridade' => 'MEDIA'),
        'medium' => array('urgencia' => 'media', 'prioridade' => 'MEDIA'),
        'baixa' => array('urgencia' => 'baixa', 'prioridade' => 'BAIXA'),
        'low' => array('urgencia' => 'baixa', 'prioridade' => 'BAIXA'),
    );
    return $map[$value] ?? array('urgencia' => 'media', 'prioridade' => 'MEDIA');
}

function n8n_email_substr(string $value, int $length): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $length, 'UTF-8');
    }
    return substr($value, 0, $length);
}

function n8n_email_find_user(PDO $conn, string $email): ?array
{
    $columns = n8n_email_table_columns($conn, 'usuarios');
    $conditions = array('LOWER(email) = LOWER(:email)');
    if (in_array('email_particular', $columns, true)) {
        $conditions[] = 'LOWER(email_particular) = LOWER(:email)';
    }

    $stmt = $conn->prepare("
        SELECT id, nome, email, usuario, foto
        FROM usuarios
        WHERE ativo = 1
          AND (" . implode(' OR ', $conditions) . ")
        LIMIT 1
    ");
    $stmt->execute(array(':email' => $email));
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    return $user ?: null;
}

function n8n_email_find_ticket_type(PDO $conn, string $name): ?array
{
    if ($name === '') {
        return null;
    }
    $stmt = $conn->prepare("SELECT id, name FROM ticket_types WHERE is_active = 1 AND LOWER(name) = LOWER(:name) LIMIT 1");
    $stmt->execute(array(':name' => $name));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function n8n_email_find_ticket_type_by_id(PDO $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $stmt = $conn->prepare("SELECT id, name FROM ticket_types WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmt->execute(array(':id' => $id));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function n8n_email_find_ticket_motive(PDO $conn, int $ticketTypeId, string $name): ?array
{
    if ($ticketTypeId <= 0 || $name === '') {
        return null;
    }
    $stmt = $conn->prepare("
        SELECT id, name
        FROM ticket_motives
        WHERE ticket_type_id = :ticket_type_id
          AND is_active = 1
          AND LOWER(name) = LOWER(:name)
        LIMIT 1
    ");
    $stmt->execute(array(':ticket_type_id' => $ticketTypeId, ':name' => $name));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function n8n_email_find_ticket_motive_by_id(PDO $conn, int $ticketTypeId, int $id): ?array
{
    if ($ticketTypeId <= 0 || $id <= 0) {
        return null;
    }
    $stmt = $conn->prepare("
        SELECT id, name
        FROM ticket_motives
        WHERE id = :id
          AND ticket_type_id = :ticket_type_id
          AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute(array(':id' => $id, ':ticket_type_id' => $ticketTypeId));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function n8n_email_safe_filename(string $name): string
{
    $name = trim($name);
    $name = preg_replace('/[^\w\-.]+/u', '_', $name) ?? 'anexo';
    $name = trim($name, '._-');
    return $name !== '' ? substr($name, 0, 120) : 'anexo';
}

function n8n_email_allowed_extension(string $filename): bool
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, array('pdf', 'jpg', 'jpeg', 'png', 'bmp', 'webp', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx'), true);
}

function n8n_email_allowed_mime(string $filename, string $bytes): bool
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $allowed = array(
        'pdf' => array('application/pdf'),
        'jpg' => array('image/jpeg'),
        'jpeg' => array('image/jpeg'),
        'png' => array('image/png'),
        'bmp' => array('image/bmp', 'image/x-ms-bmp'),
        'webp' => array('image/webp'),
        'txt' => array('text/plain'),
        'csv' => array('text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'),
        'doc' => array('application/msword', 'application/octet-stream'),
        'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'),
        'xls' => array('application/vnd.ms-excel', 'application/octet-stream'),
        'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'),
    );

    if (!isset($allowed[$ext])) {
        return false;
    }
    if (!function_exists('finfo_open')) {
        return true;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$finfo) {
        return true;
    }
    $mime = finfo_buffer($finfo, $bytes) ?: '';
    finfo_close($finfo);

    return $mime === '' || in_array($mime, $allowed[$ext], true);
}

function n8n_email_store_bytes(string $bytes, string $originalName): string
{
    if ($bytes === '' || strlen($bytes) > 10 * 1024 * 1024) {
        throw new RuntimeException('Anexo vazio ou maior que 10MB.');
    }
    if (!n8n_email_allowed_extension($originalName)) {
        throw new RuntimeException('Tipo de anexo não permitido: ' . $originalName);
    }
    if (!n8n_email_allowed_mime($originalName, $bytes)) {
        throw new RuntimeException('Conteúdo do anexo não confere com a extensão: ' . $originalName);
    }

    $dir = __DIR__ . '/../../../uploads/chamados';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta de anexos.');
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Pasta de anexos sem permissão de escrita.');
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $base = pathinfo(n8n_email_safe_filename($originalName), PATHINFO_FILENAME);
    $filename = 'email_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '_' . $base . '.' . $ext;
    $target = $dir . '/' . $filename;

    if (file_put_contents($target, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('Não foi possível salvar o anexo.');
    }

    return 'uploads/chamados/' . $filename;
}

function n8n_email_collect_attachments(array $input): array
{
    $stored = array();

    if (!empty($_FILES['attachments']) && is_array($_FILES['attachments'])) {
        $files = $_FILES['attachments'];
        if (!is_array($files['name'] ?? null)) {
            $files = array(
                'name' => array($files['name'] ?? 'anexo'),
                'type' => array($files['type'] ?? ''),
                'tmp_name' => array($files['tmp_name'] ?? ''),
                'error' => array($files['error'] ?? UPLOAD_ERR_NO_FILE),
                'size' => array($files['size'] ?? 0),
            );
        }
        $count = is_array($files['name'] ?? null) ? count($files['name']) : 0;
        for ($i = 0; $i < $count; $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Erro no upload do anexo.');
            }
            $tmp = (string)($files['tmp_name'][$i] ?? '');
            $name = (string)($files['name'][$i] ?? 'anexo');
            if (!is_uploaded_file($tmp) || !is_readable($tmp)) {
                throw new RuntimeException('Anexo inválido.');
            }
            $bytes = file_get_contents($tmp);
            $stored[] = n8n_email_store_bytes($bytes === false ? '' : $bytes, $name);
        }
    }

    $jsonAttachments = $input['attachments'] ?? array();
    if (is_array($jsonAttachments)) {
        foreach ($jsonAttachments as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = (string)($item['filename'] ?? $item['name'] ?? 'anexo');
            $content = (string)($item['content_base64'] ?? $item['data'] ?? '');
            if ($content === '') {
                continue;
            }
            if (strpos($content, 'base64,') !== false) {
                $content = substr($content, (int)strpos($content, 'base64,') + 7);
            }
            $bytes = base64_decode($content, true);
            if ($bytes === false) {
                throw new RuntimeException('Anexo base64 inválido: ' . $name);
            }
            $stored[] = n8n_email_store_bytes($bytes, $name);
        }
    }

    return $stored;
}

n8n_email_authenticate();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    security_json(array('success' => false, 'message' => 'Método não permitido.'), 405);
}

try {
    $input = n8n_email_input();
    $messageId = trim((string)($input['message_id'] ?? $input['messageId'] ?? ''));
    $fromEmail = trim((string)($input['from_email'] ?? $input['fromEmail'] ?? $input['sender_email'] ?? ''));
    $fromName = trim((string)($input['from_name'] ?? $input['fromName'] ?? $input['sender_name'] ?? ''));
    $subject = trim((string)($input['subject'] ?? ''));
    $body = trim((string)($input['body_text'] ?? $input['body'] ?? $input['text'] ?? ''));
    $receivedAt = trim((string)($input['received_at'] ?? ''));

    if ($messageId === '') {
        $messageId = hash('sha256', $fromEmail . '|' . $subject . '|' . $receivedAt . '|' . $body);
    }
    $messageId = substr($messageId, 0, 255);
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        security_json(array('success' => false, 'message' => 'E-mail do remetente inválido.'), 400);
    }
    if ($subject === '') {
        $subject = 'Solicitação recebida por e-mail';
    }
    if ($body === '') {
        $body = '(E-mail sem corpo de mensagem.)';
    }

    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(array('success' => false, 'message' => 'Erro de conexão com o banco.'), 500);
    }

    n8n_email_ensure_schema($conn);

    $existing = $conn->prepare("SELECT chamado_id, status FROM email_ticket_imports WHERE message_id = :message_id LIMIT 1");
    $existing->execute(array(':message_id' => $messageId));
    $row = $existing->fetch(PDO::FETCH_ASSOC);
    if ($row && !empty($row['chamado_id'])) {
        security_json(array(
            'success' => true,
            'duplicate' => true,
            'message' => 'E-mail já importado.',
            'chamado_id' => (int)$row['chamado_id'],
            'status' => $row['status'] ?? 'created',
        ));
    }

    $user = n8n_email_find_user($conn, $fromEmail);
    $typeId = (int)($input['ticket_type_id'] ?? 0);
    $motiveId = (int)($input['ticket_motive_id'] ?? 0);
    $typeName = trim((string)($input['ticket_type'] ?? $input['tipo_solicitacao'] ?? 'E-mail'));
    $motiveName = trim((string)($input['ticket_motive'] ?? $input['motivo'] ?? 'Solicitação recebida por e-mail'));
    $type = $typeId > 0 ? n8n_email_find_ticket_type_by_id($conn, $typeId) : n8n_email_find_ticket_type($conn, $typeName);
    $motive = null;
    if ($type) {
        $motive = $motiveId > 0
            ? n8n_email_find_ticket_motive_by_id($conn, (int)$type['id'], $motiveId)
            : n8n_email_find_ticket_motive($conn, (int)$type['id'], $motiveName);
    }
    $priority = n8n_email_normalize_priority((string)($input['priority'] ?? $input['urgencia'] ?? 'media'));
    $attachments = n8n_email_collect_attachments($input);
    $mainAttachment = $attachments[0] ?? null;

    $solicitante = $user ? (string)$user['nome'] : ($fromName !== '' ? $fromName : $fromEmail);
    $email = $user ? (string)$user['email'] : $fromEmail;
    $description = "Chamado criado automaticamente a partir de e-mail recebido.\n\n";
    $description .= "Remetente: " . ($fromName !== '' ? $fromName . ' <' . $fromEmail . '>' : $fromEmail) . "\n";
    $description .= "Message-ID: " . $messageId . "\n";
    if ($receivedAt !== '') {
        $description .= "Recebido em: " . $receivedAt . "\n";
    }
    $description .= "\n" . $body;

    $conn->beginTransaction();

    $insertTicket = $conn->prepare("
        INSERT INTO chamados (
            solicitante, email, assunto, descricao, motivo, quem, status,
            responsavel, urgencia, tipo_solicitacao, ticket_type_id, ticket_motive_id,
            avatar, usuario_id, atendente_id, prioridade, anexo
        ) VALUES (
            :solicitante, :email, :assunto, :descricao, :motivo, :quem, :status,
            :responsavel, :urgencia, :tipo_solicitacao, :ticket_type_id, :ticket_motive_id,
            :avatar, :usuario_id, :atendente_id, :prioridade, :anexo
        )
    ");
    $insertTicket->execute(array(
        ':solicitante' => $solicitante,
        ':email' => $email,
        ':assunto' => '[E-mail] ' . n8n_email_substr($subject, 180),
        ':descricao' => $description,
        ':motivo' => $motive ? $motive['name'] : $motiveName,
        ':quem' => 'Solicitante por e-mail',
        ':status' => 'ABERTO',
        ':responsavel' => null,
        ':urgencia' => $priority['urgencia'],
        ':tipo_solicitacao' => $type ? $type['name'] : $typeName,
        ':ticket_type_id' => $type ? (int)$type['id'] : null,
        ':ticket_motive_id' => $motive ? (int)$motive['id'] : null,
        ':avatar' => $user && !empty($user['foto']) ? $user['foto'] : 'includes/logos/profile-img.png',
        ':usuario_id' => $user ? (int)$user['id'] : null,
        ':atendente_id' => null,
        ':prioridade' => $priority['prioridade'],
        ':anexo' => $mainAttachment,
    ));
    $ticketId = (int)$conn->lastInsertId();

    // Registra no ticket_logs (tabela genérica)
    try {
        $insertTicketLog = $conn->prepare("
            INSERT INTO ticket_logs (ticket_id, user_id, action, description)
            VALUES (:ticket_id, :user_id, :action, :description)
        ");
        $insertTicketLog->execute(array(
            ':ticket_id'   => $ticketId,
            ':user_id'     => null,
            ':action'      => 'create_by_email_n8n',
            ':description' => 'Chamado criado automaticamente a partir do e-mail ' . $messageId,
        ));
    } catch (Throwable $e) {
        error_log('[n8n_email_tickets] ticket_logs insert: ' . $e->getMessage());
    }

    // Registra no TicketHistory avançado
    try {
        TicketHistory::record(
            $conn, $ticketId,
            TicketHistory::ACTION_CREATION,
            $solicitante,
            $user ? (int)$user['id'] : null,
            null,
            '[E-mail] ' . n8n_email_substr($subject, 180),
            array('source' => 'email', 'message_id' => $messageId, 'from_email' => $fromEmail)
        );
    } catch (Throwable $e) {
        error_log('[n8n_email_tickets] TicketHistory: ' . $e->getMessage());
    }

    // Notificação interna ao solicitante (se usuário cadastrado)
    if ($user) {
        try {
            $notifyRequester = $conn->prepare("
                INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read)
                VALUES (:user_id, :ticket_id, :title, :message, 'ticket', 'nova', 0)
            ");
            $notifyRequester->execute(array(
                ':user_id'   => (int)$user['id'],
                ':ticket_id' => $ticketId,
                ':title'     => 'Chamado #' . $ticketId . ' criado por e-mail',
                ':message'   => 'Seu e-mail "' . n8n_email_substr($subject, 120) . '" foi convertido em chamado.',
            ));
        } catch (Throwable $e) {}
    }

    // Notificação interna para admins e técnicos
    try {
        $stmtStaff = $conn->prepare("
            SELECT id FROM usuarios
            WHERE ativo = 1
              AND (
                LOWER(COALESCE(nivel,'')) IN ('admin','desenvolvedor','developer','dev')
                OR LOWER(COALESCE(cargo,'')) IN ('técnico','tecnico','suporte','helpdesk','ti')
              )
        ");
        $stmtStaff->execute();
        $staffList = $stmtStaff->fetchAll(PDO::FETCH_ASSOC);
        if ($staffList) {
            $notifyStaff = $conn->prepare("
                INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read)
                VALUES (:user_id, :ticket_id, :title, :message, 'ticket', 'nova', 0)
            ");
            foreach ($staffList as $staff) {
                if ($user && (int)$staff['id'] === (int)$user['id']) continue;
                $notifyStaff->execute(array(
                    ':user_id'   => (int)$staff['id'],
                    ':ticket_id' => $ticketId,
                    ':title'     => 'Novo chamado por e-mail #' . $ticketId,
                    ':message'   => 'E-mail de ' . $fromEmail . ': "' . n8n_email_substr($subject, 80) . '".',
                ));
            }
        }
    } catch (Throwable $e) {}

    $payloadHash = hash('sha256', json_encode(array(
        'message_id' => $messageId,
        'from_email' => $fromEmail,
        'subject' => $subject,
        'received_at' => $receivedAt,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $insertImport = $conn->prepare("
        INSERT INTO email_ticket_imports
            (message_id, chamado_id, sender_email, sender_name, subject, received_at, processed_at, status, payload_hash)
        VALUES
            (:message_id, :chamado_id, :sender_email, :sender_name, :subject, :received_at, NOW(), 'created', :payload_hash)
    ");
    $insertImport->execute(array(
        ':message_id' => $messageId,
        ':chamado_id' => $ticketId,
        ':sender_email' => $fromEmail,
        ':sender_name' => $fromName !== '' ? $fromName : null,
        ':subject' => $subject,
        ':received_at' => $receivedAt !== '' ? date('Y-m-d H:i:s', strtotime($receivedAt) ?: time()) : null,
        ':payload_hash' => $payloadHash,
    ));

    if (count($attachments) > 1) {
        $insertHistory = $conn->prepare("
            INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
            VALUES (:chamado_id, :autor, :mensagem, :anexo, NOW())
        ");
        foreach (array_slice($attachments, 1) as $attachmentPath) {
            $insertHistory->execute(array(
                ':chamado_id' => $ticketId,
                ':autor' => 'n8n',
                ':mensagem' => 'Anexo adicional importado do e-mail de origem.',
                ':anexo' => $attachmentPath,
            ));
        }
    }

    $conn->commit();

    audit_log($conn, 'ticket_create_email_n8n', 'ticket', $ticketId, 'Chamado criado automaticamente por e-mail.', array(
        'message_id'      => $messageId,
        'sender_email'    => $fromEmail,
        'matched_user_id' => $user ? (int)$user['id'] : null,
        'attachments'     => count($attachments),
    ));

    // ── E-mail de confirmação ao remetente ────────────────────────────────────
    // Enviado FORA da transação para não bloquear rollback em caso de falha SMTP
    try {
        require_once __DIR__ . '/../email/enviar_email.php';

        $confirmSubject = '[Chamado #' . $ticketId . '] Recebemos sua solicitação';
        $confirmHtml = '
            <div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto">
              <div style="background:#2f86d3;padding:24px;border-radius:10px 10px 0 0">
                <h2 style="color:#fff;margin:0">Chamado recebido com sucesso</h2>
              </div>
              <div style="background:#f9fafb;padding:24px;border-radius:0 0 10px 10px;border:1px solid #e5e7eb">
                <p>Olá, <strong>' . htmlspecialchars($solicitante) . '</strong>!</p>
                <p>Recebemos o seu e-mail e abrimos um chamado na nossa central de suporte:</p>
                <div style="background:#fff;border:1px solid #d1d5db;border-radius:8px;padding:16px;margin:16px 0">
                  <strong>Chamado #' . $ticketId . '</strong><br>
                  <strong>Assunto:</strong> ' . htmlspecialchars(n8n_email_substr($subject, 180)) . '<br>
                  <strong>Status:</strong> Aberto<br>
                  <strong>Tipo:</strong> ' . htmlspecialchars($type ? $type['name'] : $typeName) . '
                </div>
                <p>Você receberá atualizações neste endereço de e-mail conforme o chamado for atendido.</p>
                <p style="color:#6b7280;font-size:12px">
                  Para adicionar informações, responda a este e-mail ou acesse o portal.<br>
                  Este é um e-mail automático — não responda diretamente a esta mensagem.
                </p>
                <hr style="border:none;border-top:1px solid #e5e7eb">
                <p style="color:#9ca3af;font-size:11px;margin:0">
                  COHAB MG — Central de Suporte de TI &nbsp;|&nbsp; tihelpdesk@cohab.mg.gov.br
                </p>
              </div>
            </div>
        ';

        // Respeita toggle "opening → user" do painel de Configurações de Envio
        if (email_dispatch_allowed($conn, 'opening', 'user')) {
            EmailLog::record('opening', 'ini', [
                'to' => $fromEmail,
                'extra' => ['ticket_id' => $ticketId, 'recipient' => 'user', 'source' => 'n8n_email'],
            ]);
            $r = enviarEmail($fromEmail, $confirmSubject, $confirmHtml, $solicitante, null);
            EmailLog::record('opening', !empty($r['success']) ? 'ok' : 'fail', [
                'to' => $fromEmail,
                'error' => !empty($r['success']) ? null : ($r['message'] ?? '(sem detalhe)'),
                'extra' => ['ticket_id' => $ticketId, 'recipient' => 'user', 'source' => 'n8n_email'],
            ]);
        } else {
            EmailLog::record('opening', 'skip', [
                'to' => $fromEmail,
                'extra' => ['ticket_id' => $ticketId, 'recipient' => 'user', 'source' => 'n8n_email', 'reason' => 'toggle off'],
            ]);
        }

    } catch (Throwable $e) {
        error_log('[n8n_email_tickets] Falha ao enviar e-mail de confirmação #' . $ticketId . ': ' . $e->getMessage());
        EmailLog::record('opening', 'fail', [
            'to' => $fromEmail ?? null,
            'error' => $e->getMessage(),
            'extra' => ['ticket_id' => $ticketId ?? null, 'recipient' => 'user', 'source' => 'n8n_email'],
        ]);
    }

    security_json(array(
        'success'          => true,
        'duplicate'        => false,
        'message'          => 'Chamado #' . $ticketId . ' criado com sucesso.',
        'chamado_id'       => $ticketId,
        'matched_user_id'  => $user ? (int)$user['id'] : null,
        'attachments'      => $attachments,
        'confirmation_sent'=> true,
    ), 201);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('[n8n_email_tickets] ' . $e->getMessage());
    security_json(array('success' => false, 'message' => 'Erro ao criar chamado por e-mail.'), 500);
}
