<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/enviar_email_simples.php';
require_once __DIR__ . '/../../helpers/email_template.php';
require_once __DIR__ . '/../../helpers/email_dispatch.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/EmailLog.php';

security_start_session();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    security_log_denied('Método inválido na recuperação de senha.', ['method' => $_SERVER['REQUEST_METHOD'] ?? '']);
    security_json(['success' => false, 'message' => 'Método não permitido'], 405);
}

if (!security_validate_csrf($_POST['csrf_token'] ?? null)) {
    security_log_denied('Token CSRF inválido na recuperação de senha.', ['email' => $_POST['email'] ?? '']);
    security_json(['success' => false, 'message' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
}

$email = trim((string)($_POST['email'] ?? ''));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    security_json(['success' => false, 'message' => 'E-mail inválido'], 400);
}

$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    error_log('Erro na conexão com banco de dados durante recuperação de senha.');
    security_json(['success' => false, 'message' => 'Erro no servidor.'], 500);
}

try {
    $stmt = $conn->prepare("SELECT id, nome, email FROM usuarios WHERE email = ? AND ativo = 1 LIMIT 1");
    $stmt->execute([$email]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        security_json(['success' => true, 'message' => 'Se o e-mail existir, você receberá instruções em breve.']);
    }

    $token = bin2hex(random_bytes(32));
    $expiraEm = date('Y-m-d H:i:s', strtotime('+30 minutes'));

    $conn->prepare("UPDATE tokens_recuperacao SET usado = 1 WHERE usuario_id = ?")->execute([$usuario['id']]);

    $insert = $conn->prepare("INSERT INTO tokens_recuperacao (usuario_id, token, expira_em) VALUES (?, ?, ?)");
    $insert->execute([$usuario['id'], $token, $expiraEm]);

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    // Base web do app (/auto). app_base_path() é derivada de DOCUMENT_ROOT;
    // fallback: 4 níveis de dirname pois o arquivo está em includes/api/email/.
    $basePath = function_exists('app_base_path')
        ? app_base_path()
        : rtrim(str_replace('\\', '/', dirname(dirname(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''))))), '/');
    $link = $scheme . '://' . $host . $basePath . '/redefinir_senha.php?token=' . urlencode($token);

    $nome     = htmlspecialchars((string)$usuario['nome'], ENT_QUOTES, 'UTF-8');
    $linkHtml = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

    $color = email_color_for_user($conn, (int)$usuario['id']);

    $body = '<p style="margin:0 0 12px;">Olá <strong>' . $nome . '</strong>,</p>'
          . '<p style="margin:0 0 16px;">Recebemos uma solicitação para redefinir sua senha. Clique no botão abaixo para criar uma nova senha:</p>'
          . '<p style="margin:18px 0;text-align:center;">'
          . '<a href="' . $linkHtml . '" style="display:inline-block;padding:14px 28px;background:' . $color['primary'] . ';color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;font-size:14px;">Redefinir senha</a>'
          . '</p>'
          . '<p style="margin:0 0 6px;color:#475569;font-size:13px;">Este link é válido por <strong>30 minutos</strong>.</p>'
          . '<p style="margin:0 0 12px;color:#475569;font-size:13px;">Se o botão não funcionar, copie e cole este link no navegador:</p>'
          . '<p style="margin:0 0 16px;word-break:break-all;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:10px 12px;font-family:monospace;font-size:12px;color:#1e293b;">' . $linkHtml . '</p>'
          . '<p style="margin:18px 0 0;color:#64748b;font-size:12px;">Se você <strong>não solicitou</strong> esta recuperação, ignore este e-mail — sua senha continua a mesma.</p>';

    $assunto = 'Redefinição de senha — Sistema GLPI';
    $html = email_render_html(
        'Solicitação de redefinição de senha — link válido por 30 minutos',
        'Redefinição de senha',
        $body,
        $color,
        ['status_badge' => ['label' => 'Ação necessária', 'kind' => 'warning']]
    );

    $mensagemTexto  = "Redefinição de Senha — Sistema GLPI\n\n";
    $mensagemTexto .= "Olá {$usuario['nome']},\n\n";
    $mensagemTexto .= "Recebemos uma solicitação para redefinir sua senha.\n\n";
    $mensagemTexto .= "Acesse o link abaixo (válido por 30 minutos):\n{$link}\n\n";
    $mensagemTexto .= "Se você não solicitou esta recuperação, ignore este e-mail.\n";

    // Log de auditoria — antes de tentar enviar (rastreia bloqueios silenciosos)
    error_log("[enviar_recuperacao] início: user_id={$usuario['id']} email={$usuario['email']}");
    EmailLog::record('recovery', 'ini', ['to' => $usuario['email'], 'user_id' => (int)$usuario['id']]);

    $resultado = enviarEmailSMTP(
        $usuario['email'],
        $assunto,
        $html,
        $usuario['nome'],
        $mensagemTexto
    );

    if (empty($resultado['success'])) {
        error_log('[enviar_recuperacao] FALHA SMTP user=' . $usuario['email'] . ' erro=' . ($resultado['message'] ?? '(sem detalhe)'));
        EmailLog::record('recovery', 'fail', [
            'to'      => $usuario['email'],
            'user_id' => (int)$usuario['id'],
            'error'   => $resultado['message'] ?? '(sem detalhe)',
        ]);
        security_json(['success' => false, 'message' => 'Erro ao enviar e-mail. Tente novamente mais tarde.'], 500);
    }
    error_log('[enviar_recuperacao] OK envio user=' . $usuario['email']);
    EmailLog::record('recovery', 'ok', ['to' => $usuario['email'], 'user_id' => (int)$usuario['id']]);

    // Cópia para o suporte (auditoria) — sem o link de reset, apenas registro
    try {
        if (email_dispatch_allowed($conn, 'recovery', 'support')) {
            $supportEmail = (string)AppSettings::get($conn, 'tihelpdesk_archive_email', 'tihelpdesk@cohab.mg.gov.br');
            if (filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                $auditBody = '<p style="margin:0 0 12px;">Esta é uma <strong>notificação de auditoria</strong> — o link de redefinição foi enviado apenas ao usuário.</p>'
                           . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0;font-size:14px;">'
                           . '<tr><td style="padding:6px 0;color:#64748b;width:120px;">Usuário</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . $nome . '</td></tr>'
                           . '<tr><td style="padding:6px 0;color:#64748b;">E-mail</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . htmlspecialchars($usuario['email'], ENT_QUOTES, 'UTF-8') . '</td></tr>'
                           . '<tr><td style="padding:6px 0;color:#64748b;">Solicitado em</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . date('d/m/Y H:i') . '</td></tr>'
                           . '<tr><td style="padding:6px 0;color:#64748b;">IP de origem</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . htmlspecialchars($_SERVER['REMOTE_ADDR'] ?? '-', ENT_QUOTES, 'UTF-8') . '</td></tr>'
                           . '</table>'
                           . '<p style="margin:14px 0 0;color:#64748b;font-size:12px;">Se identificar atividade suspeita, contate o usuário para confirmar a solicitação.</p>';
                $copyHtml = email_render_html(
                    'Auditoria: solicitação de recuperação de senha',
                    'Solicitação de recuperação de senha',
                    $auditBody,
                    $color,
                    ['status_badge' => ['label' => 'Auditoria', 'kind' => 'info']]
                );
                enviarEmailSMTP($supportEmail, '[AUDITORIA] Recuperação de senha — ' . $usuario['nome'], $copyHtml, 'TI Helpdesk');
            }
        }
    } catch (Throwable $eCopy) {
        error_log('[enviar_recuperacao] cópia auditoria falhou: ' . $eCopy->getMessage());
    }

    security_json(['success' => true, 'message' => 'Se o e-mail existir, você receberá instruções em breve.']);
} catch (Throwable $e) {
    error_log('Erro na recuperação de senha: ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro no servidor.'], 500);
}
