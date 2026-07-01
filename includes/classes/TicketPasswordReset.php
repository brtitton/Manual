<?php

require_once __DIR__ . '/../api/email/enviar_email_simples.php';
require_once __DIR__ . '/../helpers/email_template.php';

function ticket_password_reset_config()
{
    $path = __DIR__ . '/../config/n8n_config.php';
    if (!is_file($path)) {
        return [
            'enabled' => false,
            'api_token' => '',
            'encryption_key' => '',
            'password_link_ttl_minutes' => 30,
            'password_task_limit' => 20,
        ];
    }

    $config = require $path;
    if (!is_array($config)) {
        $config = [];
    }

    // DB-first: o banco (app_settings, grupo n8n) é a fonte; o arquivo é fallback.
    try {
        require_once __DIR__ . '/../config/database.php';
        require_once __DIR__ . '/AppSettings.php';
        $conn = (new Database())->getConnection();
        if ($conn instanceof PDO) {
            $db = AppSettings::getMany($conn, [
                'n8n_api_token', 'n8n_encryption_key',
                'n8n_password_link_ttl', 'n8n_password_task_limit',
            ]);
            if (!empty($db['n8n_api_token']))           $config['api_token'] = $db['n8n_api_token'];
            if (!empty($db['n8n_encryption_key']))      $config['encryption_key'] = $db['n8n_encryption_key'];
            if (!empty($db['n8n_password_link_ttl']))   $config['password_link_ttl_minutes'] = (int)$db['n8n_password_link_ttl'];
            if (!empty($db['n8n_password_task_limit'])) $config['password_task_limit'] = (int)$db['n8n_password_task_limit'];
        }
    } catch (Throwable $e) {
        // Mantém os valores do arquivo se o banco não estiver acessível.
    }

    return $config;
}

function ticket_password_reset_random_hex($bytes = 32)
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes($bytes));
    }

    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes($bytes));
    }

    $value = '';
    for ($i = 0; $i < $bytes; $i++) {
        $value .= chr(mt_rand(0, 255));
    }
    return bin2hex($value);
}

function ticket_password_reset_normalize($value)
{
    $value = trim($value);
    if (function_exists('mb_strtolower')) {
        $value = mb_strtolower($value, 'UTF-8');
    } else {
        $value = strtolower($value);
    }

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            $value = $converted;
        }
    }

    return preg_replace('/[^a-z0-9]+/', '', $value);
}

function ticket_password_reset_should_trigger($tipo, $motivo, $quem)
{
    $tipoNorm = ticket_password_reset_normalize($tipo);
    $motivoNorm = ticket_password_reset_normalize($motivo);
    $quemNorm = ticket_password_reset_normalize($quem);

    return strpos($tipoNorm, 'senha') !== false
        && strpos($motivoNorm, 'alterarsenha') !== false
        && in_array($quemNorm, ['eu', 'paramim'], true);
}

function ticket_password_reset_ensure_table($conn)
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'ticket_password_resets'
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() === 0) {
        error_log('[ticket_password_reset] Tabela ticket_password_resets nao encontrada. Aplique a migration de schema.');
    }

    $checked = true;
}

function ticket_password_reset_base_url()
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    if (function_exists('app_base_path')) {
        $basePath = app_base_path();
    } else {
        $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/openticket.php';
        $basePath = rtrim(str_replace('\\', '/', dirname($script)), '/');
    }
    return $scheme . '://' . $host . ($basePath === '' ? '' : $basePath);
}

function ticket_password_reset_client_ip()
{
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
}

function ticket_password_reset_add_history($conn, $chamadoId, $message)
{
    $stmt = $conn->prepare("
        INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
        VALUES (?, 'Sistema', ?, NULL, NOW())
    ");
    $stmt->execute([$chamadoId, $message]);
}

function ticket_password_reset_create_for_ticket($conn, $chamadoId, $usuarioId, $nome, $email, $motivo)
{
    $config = ticket_password_reset_config();
    if (empty($config['enabled'])) {
        return ['success' => false, 'message' => 'Integração n8n desativada.'];
    }

    ticket_password_reset_ensure_table($conn);

    $conn->prepare("
        UPDATE ticket_password_resets
        SET status = 'expirado'
        WHERE chamado_id = ? AND status IN ('pendente', 'link_enviado')
    ")->execute([$chamadoId]);

    $token = ticket_password_reset_random_hex(32);
    $tokenHash = hash('sha256', $token);
    $ttl = max(5, (int)(isset($config['password_link_ttl_minutes']) ? $config['password_link_ttl_minutes'] : 30));
    $expiraEm = date('Y-m-d H:i:s', strtotime('+' . $ttl . ' minutes'));

    $stmt = $conn->prepare("
        INSERT INTO ticket_password_resets
            (chamado_id, usuario_id, token_hash, motivo, status, expira_em, ip_criacao, criado_em)
        VALUES
            (?, ?, ?, ?, 'link_enviado', ?, ?, NOW())
    ");
    $stmt->execute([$chamadoId, $usuarioId, $tokenHash, $motivo, $expiraEm, ticket_password_reset_client_ip()]);

    $link = ticket_password_reset_base_url() . '/senha_chamado.php?token=' . urlencode($token);
    $nomeHtml = htmlspecialchars($nome, ENT_QUOTES, 'UTF-8');
    $motivoHtml = htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8');
    $linkHtml = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
    $chamadoHtml = htmlspecialchars((string)$chamadoId, ENT_QUOTES, 'UTF-8');

    $assunto = 'Definição de senha - Chamado #' . $chamadoId;

    $colorTpr = email_color_for_user($conn, (int)$usuarioId);

    $bodyTpr = '<p style="margin:0 0 12px;">Olá <strong>' . $nomeHtml . '</strong>,</p>'
             . '<p style="margin:0 0 12px;">Recebemos sua solicitação de alteração de senha no chamado <strong>#' . $chamadoHtml . '</strong>.</p>'
             . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0 16px;font-size:14px;">'
             . '<tr><td style="padding:6px 0;color:#64748b;width:120px;">Motivo</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $motivoHtml . '</td></tr>'
             . '<tr><td style="padding:6px 0;color:#64748b;">Validade</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . (int)$ttl . ' minutos</td></tr>'
             . '</table>'
             . '<p style="margin:0 0 12px;">Clique no botão abaixo para informar a senha que será usada no atendimento técnico:</p>'
             . '<p style="margin:18px 0;text-align:center;">'
             . '<a href="' . $linkHtml . '" style="display:inline-block;padding:14px 28px;background:' . $colorTpr['primary'] . ';color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;font-size:14px;">Informar nova senha</a>'
             . '</p>'
             . '<p style="margin:0 0 6px;color:#475569;font-size:13px;">Se o botão não funcionar, copie e cole este link no navegador:</p>'
             . '<p style="margin:0 0 16px;word-break:break-all;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:10px 12px;font-family:monospace;font-size:12px;color:#1e293b;">' . $linkHtml . '</p>'
             . '<p style="margin:14px 0 0;color:#64748b;font-size:12px;">Se você <strong>não abriu</strong> esta solicitação, ignore este e-mail e avise o suporte.</p>';

    $mensagemHTML = email_render_html(
        'Link seguro para definição de senha — válido por ' . (int)$ttl . ' minutos',
        'Definição de senha',
        $bodyTpr,
        $colorTpr,
        ['status_badge' => ['label' => 'Ação necessária', 'kind' => 'warning']]
    );

    $mensagemTexto = "Definição de senha - Chamado #{$chamadoId}\n\n";
    $mensagemTexto .= "Olá {$nome},\n\n";
    $mensagemTexto .= "Recebemos sua solicitação: {$motivo}\n";
    $mensagemTexto .= "Acesse o link abaixo para informar a nova senha. Validade: {$ttl} minutos.\n";
    $mensagemTexto .= "{$link}\n\n";
    $mensagemTexto .= "Se você não abriu esta solicitação, ignore este e-mail e avise o suporte.\n";

    $resultado = enviarEmailSMTP($email, $assunto, $mensagemHTML, $nome, $mensagemTexto);

    if (!empty($resultado['success'])) {
        ticket_password_reset_add_history($conn, $chamadoId, 'Link seguro para definição de senha enviado ao solicitante. Validade: ' . $ttl . ' minutos.');
        return ['success' => true, 'message' => 'Link de senha enviado.'];
    }

    $conn->prepare("
        UPDATE ticket_password_resets
        SET status = 'erro', erro_processamento = ?
        WHERE token_hash = ?
    ")->execute([isset($resultado['message']) ? $resultado['message'] : 'Falha no envio de e-mail.', $tokenHash]);

    ticket_password_reset_add_history($conn, $chamadoId, 'Não foi possível enviar o link seguro de senha ao solicitante.');
    return ['success' => false, 'message' => isset($resultado['message']) ? $resultado['message'] : 'Falha no envio de e-mail.'];
}

function ticket_password_reset_create_direct(PDO $conn, int $chamadoId, int $usuarioId, string $motivo): array
{
    ticket_password_reset_ensure_table($conn);

    $conn->prepare("
        UPDATE ticket_password_resets
        SET status = 'expirado'
        WHERE chamado_id = ? AND status IN ('pendente','link_enviado')
    ")->execute([$chamadoId]);

    $token    = ticket_password_reset_random_hex(32);
    $tokenHash = hash('sha256', $token);
    $config   = ticket_password_reset_config();
    $ttl      = max(5, (int)($config['password_link_ttl_minutes'] ?? 30));
    $expiraEm = date('Y-m-d H:i:s', strtotime('+' . $ttl . ' minutes'));

    $conn->prepare("
        INSERT INTO ticket_password_resets
            (chamado_id, usuario_id, token_hash, motivo, status, expira_em, ip_criacao, criado_em)
        VALUES (?, ?, ?, ?, 'pendente', ?, ?, NOW())
    ")->execute([$chamadoId, $usuarioId, $tokenHash, $motivo, $expiraEm, ticket_password_reset_client_ip()]);

    $link = ticket_password_reset_base_url() . '/senha_chamado.php?token=' . urlencode($token);
    ticket_password_reset_add_history($conn, $chamadoId, 'Link de alteração de senha gerado para preenchimento direto pelo solicitante.');

    return ['success' => true, 'link' => $link];
}

function ticket_password_reset_crypto_key()
{
    $config = ticket_password_reset_config();
    $key = (string)(isset($config['encryption_key']) ? $config['encryption_key'] : '');
    $decoded = base64_decode($key, true);
    if ($decoded !== false && strlen($decoded) >= 32) {
        return substr($decoded, 0, 32);
    }

    return substr(hash('sha256', $key, true), 0, 32);
}

function ticket_password_reset_encrypt($plain)
{
    if (!function_exists('openssl_encrypt')) {
        throw new RuntimeException('Extensão OpenSSL indisponível para criptografia.');
    }

    $key = ticket_password_reset_crypto_key();
    $iv = function_exists('random_bytes') ? random_bytes(16) : openssl_random_pseudo_bytes(16);
    $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        throw new RuntimeException('Não foi possível criptografar a senha.');
    }
    $mac = hash_hmac('sha256', $iv . $cipher, $key, true);

    return base64_encode(json_encode([
        'v' => 1,
        'iv' => base64_encode($iv),
        'mac' => base64_encode($mac),
        'data' => base64_encode($cipher),
    ]));
}

function ticket_password_reset_decrypt($payload)
{
    if (!function_exists('openssl_decrypt')) {
        throw new RuntimeException('Extensão OpenSSL indisponível para descriptografia.');
    }

    $json = base64_decode($payload, true);
    $data = $json ? json_decode($json, true) : null;
    if (!is_array($data) || empty($data['iv']) || empty($data['mac']) || empty($data['data'])) {
        throw new RuntimeException('Payload de senha inválido.');
    }

    $key = ticket_password_reset_crypto_key();
    $iv = base64_decode($data['iv']);
    $cipher = base64_decode($data['data']);
    $mac = base64_decode($data['mac']);
    $expectedMac = hash_hmac('sha256', $iv . $cipher, $key, true);
    if (!hash_equals($expectedMac, $mac)) {
        throw new RuntimeException('Assinatura da senha inválida.');
    }

    $plain = openssl_decrypt(
        $cipher,
        'aes-256-cbc',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($plain === false) {
        throw new RuntimeException('Não foi possível descriptografar a senha.');
    }

    return $plain;
}

function ticket_password_reset_claim_tasks($conn, $limit)
{
    ticket_password_reset_ensure_table($conn);
    $limit = max(1, min(100, $limit));

    $stmt = $conn->prepare("
        SELECT
            tpr.id,
            tpr.chamado_id,
            tpr.usuario_id,
            tpr.motivo,
            tpr.senha_criptografada,
            tpr.senha_md5,
            tpr.criado_em,
            tpr.usado_em,
            u.nome,
            u.email,
            u.usuario,
            u.cpf,
            u.setor,
            c.assunto,
            c.tipo_solicitacao
        FROM ticket_password_resets tpr
        JOIN usuarios u ON u.id = tpr.usuario_id
        JOIN chamados c ON c.id = tpr.chamado_id
        WHERE tpr.status = 'senha_informada'
          AND tpr.senha_criptografada IS NOT NULL
        ORDER BY tpr.usado_em ASC, tpr.id ASC
        LIMIT {$limit}
    ");
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
        return [];
    }

    $ids = array_map(function ($row) {
        return (int)$row['id'];
    }, $rows);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $update = $conn->prepare("
        UPDATE ticket_password_resets
        SET status = 'processando', entregue_em = NOW()
        WHERE id IN ({$placeholders}) AND status = 'senha_informada'
    ");
    $update->execute($ids);

    $tasks = [];
    foreach ($rows as $row) {
        $tasks[] = [
            'id' => (int)$row['id'],
            'chamado_id' => (int)$row['chamado_id'],
            'usuario_id' => (int)$row['usuario_id'],
            'nome' => $row['nome'],
            'email' => $row['email'],
            'usuario' => $row['usuario'],
            'cpf' => $row['cpf'],
            'setor' => $row['setor'],
            'tipo_solicitacao' => $row['tipo_solicitacao'],
            'motivo' => $row['motivo'],
            'assunto' => $row['assunto'],
            'senha' => ticket_password_reset_decrypt($row['senha_criptografada']),
            // TODO: senha_md5 é legado usado por workflows n8n. Remover quando
            // o workflow for atualizado para não depender deste campo.
            'senha_md5' => $row['senha_md5'],
            'criado_em' => $row['criado_em'],
            'senha_informada_em' => $row['usado_em'],
        ];
    }

    return $tasks;
}
