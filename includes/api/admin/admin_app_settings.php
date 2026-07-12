<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_start_session();
header('Content-Type: application/json; charset=utf-8');

function app_settings_require_admin_json(): void
{
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Não autenticado.'));
        exit;
    }
    if (!Permissions::isAdminLevel(Permissions::currentLevel())) {
        http_response_code(403);
        echo json_encode(array('success' => false, 'message' => 'Acesso restrito a administradores.'));
        exit;
    }
}

$sensitiveKeys  = array('smtp_pass', 'n8n_api_token', 'n8n_encryption_key');
$allowedGroups  = array('system', 'smtp', 'timezone', 'n8n', 'security', 'admin_visibility');

function app_settings_mask_sensitive(array $data, array $sensitiveKeys): array
{
    foreach ($sensitiveKeys as $key) {
        if (array_key_exists($key, $data)) {
            $data[$key] = ($data[$key] !== '' && $data[$key] !== null) ? '__SET__' : '';
        }
    }
    return $data;
}

app_settings_require_admin_json();

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'message' => 'Falha na conexão com o banco.'));
    exit;
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ── GET ───────────────────────────────────────────────────────────────────────

if ($method === 'GET') {
    $group = (string)($_GET['group'] ?? '');

    // Legado: admin.php/admin_server_check.js chama GET sem group e espera {settings, options}
    if ($group === '') {
        $sys = AppSettings::getGroup($conn, 'system');
        $tz  = AppSettings::getGroup($conn, 'timezone');
        $sec = AppSettings::getGroup($conn, 'security');

        $timeoutSec = (int)($sec['session_idle_timeout_seconds'] ?? 6900);
        $settings = array(
            'session_idle_timeout_minutes' => max(1, intval(round($timeoutSec / 60))),
            'app_timezone'     => $tz['app_timezone']      ?? 'America/Sao_Paulo',
            'app_environment'  => $sys['app_environment']  ?? 'local',
            'debug_console_mode' => $sys['debug_console_mode'] ?? 'auto',
        );

        $timezones = array(
            array('value' => 'America/Sao_Paulo', 'label' => 'America/Sao_Paulo (Brasília)'),
            array('value' => 'America/Manaus',    'label' => 'America/Manaus'),
            array('value' => 'America/Belem',     'label' => 'America/Belem'),
            array('value' => 'America/Fortaleza',  'label' => 'America/Fortaleza'),
            array('value' => 'America/Recife',     'label' => 'America/Recife'),
            array('value' => 'America/Noronha',    'label' => 'America/Noronha'),
            array('value' => 'UTC',                'label' => 'UTC'),
        );
        $environments = array(
            array('value' => 'local',    'label' => 'Local (desenvolvimento)'),
            array('value' => 'homolog',  'label' => 'Homologação'),
            array('value' => 'producao', 'label' => 'Produção'),
        );
        $debugModes = array(
            array('value' => 'auto', 'label' => 'Automático (admin e localhost)'),
            array('value' => 'on',   'label' => 'Sempre ativo'),
            array('value' => 'off',  'label' => 'Desativado'),
        );

        echo json_encode(array(
            'success'  => true,
            'settings' => $settings,
            'options'  => array(
                'timezones'   => $timezones,
                'environments' => $environments,
                'debug_modes'  => $debugModes,
            ),
        ));
        exit;
    }

    if (!in_array($group, $allowedGroups, true)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Grupo inválido.'));
        exit;
    }

    $settings = AppSettings::getGroup($conn, $group);
    $settings = app_settings_mask_sensitive($settings, $sensitiveKeys);
    echo json_encode(array('success' => true, 'group' => $group, 'settings' => $settings));
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(array('success' => false, 'message' => 'Método não permitido.'));
    exit;
}

// ── POST ──────────────────────────────────────────────────────────────────────

$rawBody = (string)file_get_contents('php://input');
$body    = json_decode($rawBody, true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(array('success' => false, 'message' => 'Corpo da requisição inválido.'));
    exit;
}

$csrf = isset($body['csrf_token']) ? $body['csrf_token'] : '';
security_require_csrf_json($csrf);

$action = (string)($body['action'] ?? '');

// ── Legado: admin.php envia POST sem action (4 campos diretos) ─────────────────

if ($action === '' && isset($body['app_timezone'])) {
    $timeoutMin = max(5, min(240, (int)($body['session_idle_timeout_minutes'] ?? 15)));
    $tz = (string)($body['app_timezone'] ?? 'America/Sao_Paulo');
    try { new DateTimeZone($tz); } catch (Exception $e) { $tz = 'America/Sao_Paulo'; }

    AppSettings::set($conn, 'session_idle_timeout_seconds', (string)($timeoutMin * 60), 'security', null, $userId);
    AppSettings::set($conn, 'app_timezone',      $tz,                                         'timezone', null, $userId);
    AppSettings::set($conn, 'app_environment',   (string)($body['app_environment']   ?? 'local'), 'system', null, $userId);
    AppSettings::set($conn, 'debug_console_mode', (string)($body['debug_console_mode'] ?? 'auto'), 'system', null, $userId);

    echo json_encode(array('success' => true, 'message' => 'Configurações salvas com sucesso.'));
    exit;
}

// ── Test SMTP ─────────────────────────────────────────────────────────────────

if ($action === 'test_smtp') {
    $to = filter_var((string)($body['test_to'] ?? ''), FILTER_VALIDATE_EMAIL);
    if (!$to) {
        echo json_encode(array('success' => false, 'message' => 'Informe um e-mail de destino válido.'));
        exit;
    }

    $smtpSettings = AppSettings::getGroup($conn, 'smtp');

    require_once __DIR__ . '/../../phpmailer/PHPMailer.php';
    require_once __DIR__ . '/../../phpmailer/SMTP.php';
    require_once __DIR__ . '/../../phpmailer/Exception.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host     = (string)($smtpSettings['smtp_host'] ?? 'localhost');
        $mail->Port     = (int)($smtpSettings['smtp_port'] ?? 25);
        $mail->SMTPAuth = filter_var($smtpSettings['smtp_auth'] ?? '0', FILTER_VALIDATE_BOOLEAN);
        $mail->CharSet  = 'UTF-8';
        $mail->Timeout  = 15;

        $secure = (string)($smtpSettings['smtp_secure'] ?? '');
        if ($secure !== '') {
            $mail->SMTPSecure = $secure;
        }

        if ($mail->SMTPAuth) {
            $mail->Username = (string)($smtpSettings['smtp_user'] ?? '');
            $mail->Password = (string)($smtpSettings['smtp_pass'] ?? '');
        }

        $from     = (string)($smtpSettings['smtp_from_email'] ?? 'suporte@localhost');
        $fromName = (string)($smtpSettings['smtp_from_name'] ?? 'Sistema GLPI');
        $mail->setFrom($from, $fromName);
        $mail->addAddress($to);
        $mail->Subject = 'Teste SMTP — Central de Configurações GLPI';
        $mail->isHTML(true);
        $mail->Body    = '<p>Este é um e-mail de teste enviado pela <strong>Central de Configurações</strong> do GLPI.</p>';
        $mail->AltBody = 'Teste SMTP — Central de Configurações do GLPI.';
        $mail->send();
        echo json_encode(array('success' => true, 'message' => 'E-mail de teste enviado para ' . $to . '.'));
    } catch (Exception $e) {
        echo json_encode(array('success' => false, 'message' => 'Falha no envio: ' . $mail->ErrorInfo));
    }
    exit;
}

// ── Save group ────────────────────────────────────────────────────────────────

if ($action === 'save') {
    $group = (string)($body['group'] ?? '');
    if (!in_array($group, $allowedGroups, true)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Grupo inválido.'));
        exit;
    }

    $incoming = (isset($body['settings']) && is_array($body['settings'])) ? $body['settings'] : array();
    $errors   = array();

    if ($group === 'timezone') {
        $tz = (string)($incoming['app_timezone'] ?? '');
        if ($tz !== '') {
            try {
                new DateTimeZone($tz);
            } catch (Exception $e) {
                $errors[] = 'Timezone inválido: ' . htmlspecialchars($tz, ENT_QUOTES, 'UTF-8');
            }
        }
    }

    if ($group === 'smtp') {
        $port = (int)($incoming['smtp_port'] ?? 0);
        if ($port < 1 || $port > 65535) {
            $errors[] = 'Porta SMTP inválida (1–65535).';
        }
        if (!empty($incoming['smtp_from_email']) && !filter_var($incoming['smtp_from_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'E-mail remetente inválido.';
        }
        if (!in_array((string)($incoming['smtp_secure'] ?? ''), array('', 'tls', 'ssl'), true)) {
            $errors[] = 'Segurança SMTP inválida (use tls, ssl ou deixe em branco).';
        }
    }

    if ($group === 'security') {
        $timeout = (int)($incoming['session_idle_timeout_seconds'] ?? 0);
        if ($timeout < 300 || $timeout > 86400) {
            $errors[] = 'Timeout de sessão deve ser entre 300 e 86400 segundos.';
        }
        $maxAttempts = (int)($incoming['login_max_attempts'] ?? 0);
        if ($maxAttempts !== 0 && ($maxAttempts < 3 || $maxAttempts > 20)) {
            $errors[] = 'Máximo de tentativas de login deve ser entre 3 e 20.';
        }
        $linkMin = (int)($incoming['password_link_min_seconds'] ?? 0);
        $linkMax = (int)($incoming['password_link_max_seconds'] ?? 0);
        if ($linkMin < 10 || $linkMax > 3600 || $linkMin >= $linkMax) {
            $errors[] = 'Tempo da página de senha inválido (mínimo e máximo devem estar entre 10 e 3600 segundos e mínimo deve ser menor que o máximo).';
        }
    }

    if ($group === 'admin_visibility') {
        foreach ($incoming as $k => $v) {
            $prefixOk = (strpos($k, 'admin_vis_') === 0) || (strpos($k, 'sidebar_') === 0);
            if (!$prefixOk) {
                $errors[] = 'Chave de visibilidade inválida: ' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8');
            }
            if (!in_array((string)$v, array('0', '1'), true)) {
                $errors[] = 'Valor inválido para ' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . ': use 0 ou 1.';
            }
        }
    }

    if (!empty($errors)) {
        echo json_encode(array('success' => false, 'message' => implode(' ', $errors)));
        exit;
    }

    $toSave = array();
    foreach ($incoming as $key => $value) {
        // Campos sensíveis: só salvar se veio com conteúdo real (não placeholder)
        if (in_array($key, $sensitiveKeys, true)) {
            if ($value === '__SET__' || $value === '') {
                continue;
            }
        }
        $toSave[$key] = (string)$value;
    }

    AppSettings::setMultiple($conn, $toSave, $group, $userId);
    echo json_encode(array('success' => true, 'message' => 'Configurações salvas com sucesso.'));
    exit;
}

http_response_code(400);
echo json_encode(array('success' => false, 'message' => 'Ação inválida.'));
