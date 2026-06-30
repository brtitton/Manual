<?php
/**
 * API — Salvar configurações centrais da aplicação
 * POST — admin only
 */
require_once __DIR__ . '/../../security.php';
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

header('Content-Type: application/json; charset=UTF-8');

$userNivel = $_SESSION['user_level'] ?? 'usuario';
if (!Permissions::isAdminLevel($userNivel) && !Permissions::isDeveloperLevel($userNivel)) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'message' => 'Acesso restrito a administradores ou desenvolvedores.'));
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

$section = trim($_POST['section'] ?? '');
$map = array();

// NOTA: as seções 'geral', 'smtp' e 'senha' foram removidas (commit de limpeza).
// Elas pertenciam ao antigo configuracoes.php (aposentado). As versões VIVAS são:
//   - SMTP / timezone / política de senha → admin_app_settings.php (grupos smtp/security/timezone)
//   - SystemMailer lê group 'smtp' (key smtp_from_email), não as keys daqui.
// Restam apenas as seções com UI viva: 'n8n' (webhooks) e 'emailticket'.

if ($section === 'n8n') {
    $allowed = array('n8n_base_url','n8n_webhook_user_create','n8n_webhook_group_access','n8n_webhook_email','n8n_webhook_vpn');
    foreach ($allowed as $k) {
        if (isset($_POST[$k])) $map[$k] = trim($_POST[$k]);
    }
    if (!empty($_POST['n8n_api_token'])) {
        $map['n8n_api_token'] = trim($_POST['n8n_api_token']);
    }

} elseif ($section === 'emailticket') {
    $map['email_ticket_mailbox'] = trim($_POST['email_ticket_mailbox'] ?? 'tihelpdesk@cohab.mg.gov.br');
    // Lê o VALOR (não isset) — JS pode enviar email_ticket_enabled=0
    $map['email_ticket_enabled'] = ((string)($_POST['email_ticket_enabled'] ?? '0') === '1') ? '1' : '0';
    // Token só atualiza se preenchido
    if (!empty($_POST['email_ticket_token'])) {
        $map['email_ticket_token'] = trim($_POST['email_ticket_token']);
    }

} elseif ($section === 'email_dispatch') {
    // Matriz de quais e-mails são enviados (por evento × destinatário).
    // Recuperação→usuário NÃO é toggle (quebraria o login). As demais são sim/não.
    $keys = array(
        'email_send_resolved_support', 'email_send_resolved_user',
        'email_send_recovery_support',
        'email_send_opening_support',  'email_send_opening_user',
        'email_send_performance_support',
        'email_send_authblock_support', 'email_send_authblock_user',
    );
    foreach ($keys as $k) {
        $map[$k] = ((string)($_POST[$k] ?? '0') === '1') ? '1' : '0';
    }

} else {
    http_response_code(400);
    echo json_encode(array('success' => false, 'message' => 'Seção inválida.'));
    exit;
}

if (empty($map)) {
    echo json_encode(array('success' => false, 'message' => 'Nenhum dado para salvar.'));
    exit;
}

$ok = AppSettings::setMany($conn, $map);
echo json_encode(array(
    'success' => $ok,
    'message' => $ok ? 'Configurações salvas com sucesso.' : 'Erro ao salvar. Verifique os logs.',
));
