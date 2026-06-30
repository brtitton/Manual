<?php
require_once __DIR__ . '/../security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../audit.php';
require_once __DIR__ . '/SystemMailer.php';
require_once __DIR__ . '/AppSettings.php';

class Auth {
    private $conn;
    
    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
        security_start_session();
    }
    
    // Login do usuário
    public function login($usuario, $senha) {
        try {
            $usuario = trim((string)$usuario);

            // ── Check anti-brute-force por IP (antes de qualquer query) ──
            @require_once __DIR__ . '/IpBlacklist.php';
            $clientIp = function_exists('security_client_ip') ? security_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');
            $ipDetail = null;
            if (IpBlacklist::isBlocked($this->conn, $clientIp, $ipDetail)) {
                audit_log($this->conn, 'login_blocked_ip', 'auth', null, 'Login recusado: IP em blacklist.', [
                    'login' => $usuario, 'ip' => $clientIp, 'source' => $ipDetail['source'] ?? '?',
                    'reason' => $ipDetail['reason'] ?? '',
                ]);
                return [
                    'success' => false,
                    'message' => 'Acesso temporariamente bloqueado por motivos de segurança. Procure o suporte.',
                ];
            }

            $lock = security_login_lock_status($this->conn, $usuario);
            if (!empty($lock['locked'])) {
                audit_log($this->conn, 'login_blocked', 'auth', null, 'Login bloqueado temporariamente por excesso de tentativas.', [
                    'login' => $usuario,
                    'remaining_minutes' => (int)($lock['remaining_minutes'] ?? 0),
                ]);

                return [
                    'success' => false,
                    'message' => 'Muitas tentativas de login. Aguarde ' . (int)$lock['remaining_minutes'] . ' minuto(s) e tente novamente.'
                ];
            }

            $query = "SELECT id, nome, email, usuario, cargo, grupo, foto, senha, nivel, ativo
                      FROM usuarios 
                      WHERE (usuario = :usuario1 OR email = :usuario2) AND ativo = 1";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([':usuario1' => $usuario, ':usuario2' => $usuario]);
            
            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch();
                if (password_verify($senha, $user['senha'])) {
                    security_register_login_attempt($this->conn, $usuario, true);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['nome'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_level'] = $user['nivel'];
                    $_SESSION['user_cargo'] = $user['cargo'];
                    $_SESSION['user_group'] = $user['grupo'] ?? '';
                    $_SESSION['user_foto'] = $user['foto'];  
                    $_SESSION['logged_in'] = true;
                    $_SESSION['last_activity_at'] = time();
                    $_SESSION['cache_v'] = time();
                    if ($this->isMaintenanceBlockedForUser((string)$user['nivel'])) {
                        audit_log($this->conn, 'login_maintenance_blocked', 'auth', $user['id'], 'Login bloqueado por modo manutenção.', ['usuario' => $user['usuario']]);
                        $this->logout();
                        return [
                            'success' => false,
                            'type' => 'maintenance',
                            'title' => 'Atualização programada em andamento',
                            'message' => 'O sistema está temporariamente indisponível para usuários comuns enquanto a atualização é concluída. Tente novamente em alguns instantes.'
                        ];
                    }
                    $this->updateLastLogin($user['id']);
                    audit_log($this->conn, 'login_success', 'auth', $user['id'], 'Login realizado com sucesso.', ['usuario' => $user['usuario'], 'email' => $user['email']]);
                    return ['success' => true, 'user' => $user];
                } else {
                    security_register_login_attempt($this->conn, $usuario, false);
                    IpBlacklist::recordFailureAndAutoBlock($this->conn, $clientIp, $usuario);
                    $this->notifySupportIfLoginWasLocked($usuario);
                    audit_log($this->conn, 'login_failed', 'auth', null, 'Tentativa de login recusada.', ['login' => $usuario, 'ip' => $clientIp]);

                    return ['success' => false, 'message' => 'Usuário ou senha inválidos'];
                }
            } else {
                security_register_login_attempt($this->conn, $usuario, false);
                IpBlacklist::recordFailureAndAutoBlock($this->conn, $clientIp, $usuario);
                $this->notifySupportIfLoginWasLocked($usuario);
                audit_log($this->conn, 'login_failed', 'auth', null, 'Tentativa de login recusada.', ['login' => $usuario, 'ip' => $clientIp]);

                return ['success' => false, 'message' => 'Usuário ou senha inválidos'];
            }
        } catch(PDOException $e) {
            error_log('Erro no login: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Erro no sistema'];
        }
    }

    private function isMaintenanceBlockedForUser($nivel) {
        try {
            $maintenanceEnabled = AppSettings::getBool($this->conn, 'system_maintenance_enabled', false);
            if (!$maintenanceEnabled) {
                return false;
            }

            return !Permissions::isDeveloperLevel((string)$nivel);
        } catch (Throwable $e) {
            error_log('[AUTH] Falha ao consultar modo manutenção: ' . $e->getMessage());
            return false;
        }
    }

    private function notifySupportIfLoginWasLocked($usuario) {
        try {
            $lock = security_login_lock_status($this->conn, $usuario);
            $maxAttempts = defined('LOGIN_MAX_FAILED_ATTEMPTS') ? (int)LOGIN_MAX_FAILED_ATTEMPTS : 3;

            // Gatilho: só dispara quando attempts == threshold (primeira vez do ciclo).
            // Tentativas adicionais durante o lock NÃO disparam de novo (premissa: 1 e-mail por bloqueio).
            if (empty($lock['locked']) || (int)($lock['attempts'] ?? 0) !== $maxAttempts) {
                return;
            }

            // ─── Coleta de dados técnicos ───
            $supportEmail = defined('LOGIN_LOCK_SUPPORT_EMAIL') ? LOGIN_LOCK_SUPPORT_EMAIL : 'tihelpdesk@cohab.mg.gov.br';
            $ip           = function_exists('security_client_ip') ? security_client_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
            $userAgent    = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Indisponível';
            $when         = date('d/m/Y H:i:s');
            $remaining    = (int)($lock['remaining_minutes'] ?? 0);
            $attempts     = (int)($lock['attempts'] ?? 0);
            $login        = (string)$usuario;

            // ─── Busca dados do usuário bloqueado (e-mail + nome) ───
            $userEmail = null;
            $userName  = null;
            try {
                $stU = $this->conn->prepare(
                    "SELECT nome, email FROM usuarios WHERE usuario = :login LIMIT 1"
                );
                $stU->execute([':login' => $login]);
                $rowU = $stU->fetch(PDO::FETCH_ASSOC);
                if ($rowU) {
                    $userName  = trim((string)($rowU['nome']  ?? '')) ?: null;
                    $userEmail = trim((string)($rowU['email'] ?? '')) ?: null;
                }
            } catch (Throwable $eU) {
                error_log('[AUTH] Falha ao buscar dados do usuário bloqueado: ' . $eU->getMessage());
            }

            $loginExists   = $userEmail !== null;
            $primaryColor  = '#2f86d3';
            $primaryDark   = '#266aa7';

            // ─── Helpers de escape ───
            $esc = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

            // ═════════════════════════════════════════════════════════════════
            // TEMPLATE 1 — para o USUÁRIO BLOQUEADO (amigável, sem dados técnicos
            //                                       sensíveis, sem link clicável)
            // ═════════════════════════════════════════════════════════════════
            $buildUserHtml = function () use ($esc, $userName, $remaining, $when, $primaryColor, $primaryDark) {
                $greeting = $userName ? 'Olá <strong>' . $esc($userName) . '</strong>,' : 'Olá,';
                // SVG inline (cadeado) — renderiza em 100% dos clientes modernos
                $lockSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="' . $primaryDark . '" style="display:block;">'
                         . '<path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5zm0 2a3 3 0 0 1 3 3v3H9V7a3 3 0 0 1 3-3zm0 10a2 2 0 0 1 2 2 2 2 0 0 1-1 1.73V19h-2v-1.27A2 2 0 0 1 10 16a2 2 0 0 1 2-2z"/>'
                         . '</svg>';
                return '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f8;padding:24px;">'
                  . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:620px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;border:1px solid #e0e0e0;box-shadow:0 4px 12px rgba(0,0,0,.05);">'
                  // ── HEADER (cor sólida + bgcolor para compatibilidade Outlook) ──
                  . '<tr><td bgcolor="' . $primaryColor . '" align="center" style="background-color:' . $primaryColor . ';color:#fff;padding:32px 24px;">'
                  // Badge circular branco com SVG centralizado (tabela aninhada — bulletproof email)
                  . '<table cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 14px;">'
                  . '<tr><td bgcolor="#ffffff" align="center" valign="middle" width="64" height="64" style="background-color:#ffffff;border-radius:50%;width:64px;height:64px;text-align:center;line-height:64px;">'
                  . $lockSvg
                  . '</td></tr></table>'
                  . '<h1 style="margin:0 0 6px;font-size:22px;font-weight:700;color:#fff;font-family:Arial,Helvetica,sans-serif;">Acesso temporariamente bloqueado</h1>'
                  . '<p style="margin:0;font-size:14px;color:#dbeafe;font-family:Arial,Helvetica,sans-serif;">Sistema GLPI — COHAB</p>'
                  . '</td></tr>'
                  // Corpo
                  . '<tr><td style="padding:28px 28px 8px;color:#1e293b;font-size:14px;line-height:1.65;">'
                  . '<p style="margin:0 0 14px;">' . $greeting . '</p>'
                  . '<p style="margin:0 0 14px;">Detectamos várias tentativas de acesso ao seu usuário no sistema GLPI utilizando senha incorreta. Por segurança, sua conta foi bloqueada <strong>temporariamente</strong>.</p>'
                  // Banner amarelo de alerta
                  . '<div style="background:#fef9c3;border-left:4px solid #f59e0b;padding:14px 16px;border-radius:6px;margin:18px 0;">'
                  . '<p style="margin:0;font-weight:600;color:#92400e;">Sua conta será desbloqueada automaticamente em ' . (int)$remaining . ' minuto(s).</p>'
                  . '</div>'
                  // O que fazer
                  . '<h3 style="margin:22px 0 10px;font-size:15px;color:#1e293b;border-bottom:2px solid #eef2f7;padding-bottom:6px;">O que fazer agora?</h3>'
                  . '<ol style="margin:0;padding-left:22px;color:#334155;">'
                  . '<li style="margin-bottom:8px;"><strong>Aguarde o desbloqueio automático</strong> (' . (int)$remaining . ' minuto(s)).</li>'
                  . '<li style="margin-bottom:8px;">Após esse tempo, acesse novamente o sistema GLPI e tente o login.</li>'
                  . '<li style="margin-bottom:8px;">Se não conseguir lembrar da senha, na tela de login utilize a opção <strong>"Esqueceu a Senha?"</strong> para receber por e-mail as instruções de redefinição.</li>'
                  . '<li style="margin-bottom:8px;">Se você <strong>não tentou</strong> acessar o sistema agora, isso pode indicar uma tentativa de acesso não autorizado à sua conta. Entre em contato com o suporte de TI para verificação.</li>'
                  . '</ol>'
                  // Quando aconteceu
                  . '<h3 style="margin:22px 0 10px;font-size:15px;color:#1e293b;border-bottom:2px solid #eef2f7;padding-bottom:6px;">Detalhes</h3>'
                  . '<table cellpadding="6" cellspacing="0" style="width:100%;font-size:13px;">'
                  . '<tr><td style="color:#64748b;width:42%;">Data e hora do bloqueio</td><td style="color:#1e293b;font-weight:600;">' . $esc($when) . '</td></tr>'
                  . '<tr><td style="color:#64748b;">Tempo total de bloqueio</td><td style="color:#1e293b;font-weight:600;">' . (int)$remaining . ' minuto(s)</td></tr>'
                  . '</table>'
                  . '</td></tr>'
                  // Footer
                  . '<tr><td style="background:#f8fafc;padding:16px 24px;text-align:center;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;">'
                  . '<p style="margin:0 0 4px;">Esta é uma mensagem automática de segurança — por favor não responda diretamente a este e-mail.</p>'
                  . '<p style="margin:0;">Em caso de dúvidas, contate: <a href="mailto:tihelpdesk@cohab.mg.gov.br" style="color:' . $primaryDark . ';font-weight:600;text-decoration:none;">tihelpdesk@cohab.mg.gov.br</a></p>'
                  . '</td></tr>'
                  . '</table></div>';
            };

            // ═════════════════════════════════════════════════════════════════
            // TEMPLATE 2 — para o SUPORTE (profissional, com dados técnicos
            //                              completos para auditoria/segurança)
            // ═════════════════════════════════════════════════════════════════
            $buildSupportHtml = function () use ($esc, $login, $userName, $userEmail, $ip, $userAgent, $when, $remaining, $attempts, $loginExists, $primaryColor, $primaryDark) {
                $loginStatusBadge = $loginExists
                    ? '<span style="display:inline-block;padding:3px 10px;border-radius:20px;background:#dcfce7;color:#166534;font-size:11px;font-weight:700;letter-spacing:.5px;">USUÁRIO CADASTRADO</span>'
                    : '<span style="display:inline-block;padding:4px 12px;border-radius:20px;background:#fee2e2;color:#991b1b;font-size:11px;font-weight:700;letter-spacing:.5px;">LOGIN NÃO CADASTRADO</span>';

                $userInfoRows = '';
                if ($loginExists) {
                    $userInfoRows .= '<tr><td style="padding:8px 12px;color:#64748b;width:38%;">Nome do usuário</td><td style="padding:8px 12px;color:#1e293b;font-weight:600;">' . $esc($userName ?: '—') . '</td></tr>';
                    $userInfoRows .= '<tr><td style="padding:8px 12px;color:#64748b;">E-mail cadastrado</td><td style="padding:8px 12px;color:#1e293b;font-weight:600;font-family:monospace;">' . $esc($userEmail) . '</td></tr>';
                }

                // SVG inline (triângulo de alerta com exclamação)
                $alertSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="#dc2626" style="display:block;">'
                          . '<path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/>'
                          . '</svg>';
                return '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f8;padding:24px;">'
                  . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:680px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;border:1px solid #e0e0e0;box-shadow:0 4px 12px rgba(0,0,0,.05);">'
                  // ── HEADER (cor sólida + bgcolor para compatibilidade Outlook) ──
                  . '<tr><td bgcolor="#dc2626" align="center" style="background-color:#dc2626;color:#fff;padding:32px 24px;">'
                  . '<table cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 14px;">'
                  . '<tr><td bgcolor="#ffffff" align="center" valign="middle" width="64" height="64" style="background-color:#ffffff;border-radius:50%;width:64px;height:64px;text-align:center;line-height:64px;">'
                  . $alertSvg
                  . '</td></tr></table>'
                  . '<h1 style="margin:0 0 6px;font-size:22px;font-weight:700;color:#fff;font-family:Arial,Helvetica,sans-serif;">Alerta de Segurança</h1>'
                  . '<p style="margin:0;font-size:14px;color:#fecaca;font-family:Arial,Helvetica,sans-serif;">Bloqueio de login por tentativas inválidas</p>'
                  . '</td></tr>'
                  // Status badge
                  . '<tr><td style="padding:18px 24px 0;text-align:center;">' . $loginStatusBadge . '</td></tr>'
                  // Resumo
                  . '<tr><td style="padding:18px 28px 8px;color:#1e293b;font-size:14px;line-height:1.55;">'
                  . '<p style="margin:0;">O sistema bloqueou automaticamente um usuário após o limite de tentativas inválidas de senha. '
                  . ($loginExists
                      ? 'O usuário cadastrado foi notificado por e-mail.'
                      : '<strong style="color:#991b1b;">O login informado não corresponde a um usuário cadastrado</strong> — possível tentativa de invasão ou enumeração de usuários.')
                  . '</p></td></tr>'
                  // Dados do acesso bloqueado
                  . '<tr><td style="padding:8px 28px;">'
                  . '<h3 style="margin:18px 0 8px;font-size:14px;color:#1e293b;border-bottom:2px solid #eef2f7;padding-bottom:6px;text-transform:uppercase;letter-spacing:.5px;">Dados do bloqueio</h3>'
                  . '<table cellpadding="0" cellspacing="0" style="width:100%;font-size:13px;border-collapse:separate;border-spacing:0;">'
                  . '<tr><td style="padding:8px 12px;color:#64748b;width:38%;background:#f8fafc;border-radius:6px 0 0 6px;">Login informado</td><td style="padding:8px 12px;color:#1e293b;font-weight:600;font-family:monospace;background:#f8fafc;border-radius:0 6px 6px 0;">' . $esc($login) . '</td></tr>'
                  . $userInfoRows
                  . '<tr><td style="padding:8px 12px;color:#64748b;">Data e hora</td><td style="padding:8px 12px;color:#1e293b;font-weight:600;">' . $esc($when) . '</td></tr>'
                  . '<tr><td style="padding:8px 12px;color:#64748b;background:#f8fafc;border-radius:6px 0 0 6px;">Tentativas</td><td style="padding:8px 12px;color:#dc2626;font-weight:700;background:#f8fafc;border-radius:0 6px 6px 0;">' . (int)$attempts . '</td></tr>'
                  . '<tr><td style="padding:8px 12px;color:#64748b;">Bloqueio restante</td><td style="padding:8px 12px;color:#1e293b;font-weight:600;">' . (int)$remaining . ' minuto(s)</td></tr>'
                  . '</table>'
                  . '</td></tr>'
                  // Dados técnicos
                  . '<tr><td style="padding:8px 28px 8px;">'
                  . '<h3 style="margin:18px 0 8px;font-size:14px;color:#1e293b;border-bottom:2px solid #eef2f7;padding-bottom:6px;text-transform:uppercase;letter-spacing:.5px;">Dados técnicos</h3>'
                  . '<table cellpadding="0" cellspacing="0" style="width:100%;font-size:12px;border-collapse:separate;border-spacing:0;">'
                  . '<tr><td style="padding:8px 12px;color:#64748b;width:38%;background:#f8fafc;border-radius:6px 0 0 6px;">Endereço IP</td><td style="padding:8px 12px;color:#1e293b;font-weight:600;font-family:monospace;background:#f8fafc;border-radius:0 6px 6px 0;">' . $esc($ip ?: '—') . '</td></tr>'
                  . '<tr><td style="padding:8px 12px;color:#64748b;vertical-align:top;">User-Agent</td><td style="padding:8px 12px;color:#475569;font-family:monospace;font-size:11px;word-break:break-all;">' . $esc($userAgent) . '</td></tr>'
                  . '</table></td></tr>'
                  // Recomendações
                  . '<tr><td style="padding:8px 28px 24px;">'
                  . '<div style="background:#eff6ff;border-left:4px solid ' . $primaryColor . ';padding:14px 16px;border-radius:6px;margin-top:18px;">'
                  . '<strong style="color:#1e40af;font-size:13px;">Recomendações de verificação</strong>'
                  . '<ul style="margin:8px 0 0;padding-left:20px;color:#1e3a8a;font-size:13px;line-height:1.55;">'
                  . '<li>Verifique no painel admin se há outros bloqueios deste IP nas últimas 24h.</li>'
                  . '<li>' . ($loginExists ? 'Caso o usuário relate desconhecimento desta tentativa, considere forçar redefinição de senha.' : 'Considere bloquear este IP no nginx/firewall se o padrão se repetir.') . '</li>'
                  . '<li>Audit logs em <em>configuracoes.php → Auditoria</em>.</li>'
                  . '</ul></div>'
                  . '</td></tr>'
                  // Footer
                  . '<tr><td style="background:#f8fafc;padding:16px 24px;text-align:center;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;">'
                  . '<p style="margin:0;">Mensagem automática do sistema de segurança — GLPI COHAB</p>'
                  . '</td></tr>'
                  . '</table></div>';
            };

            // Toggles do painel "Configurações de Envio de E-mail" (E)
            @require_once __DIR__ . '/../helpers/email_dispatch.php';
            @require_once __DIR__ . '/EmailLog.php';
            $sendUser    = function_exists('email_dispatch_allowed') ? email_dispatch_allowed($this->conn, 'authblock', 'user',    true) : true;
            $sendSupport = function_exists('email_dispatch_allowed') ? email_dispatch_allowed($this->conn, 'authblock', 'support', true) : true;

            // ─── ENVIO 1: USUÁRIO BLOQUEADO (se cadastrado, com e-mail válido e toggle ON) ───
            if ($sendUser && $loginExists && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
                EmailLog::record('authblock', 'ini', ['to' => $userEmail, 'extra' => ['login' => $login, 'recipient' => 'user', 'attempts' => $attempts, 'ip' => $ip]]);
                try {
                    $userSubject = 'Sua conta foi bloqueada temporariamente — Sistema GLPI';
                    $userHtml    = $buildUserHtml();
                    $userResult  = SystemMailer::send(
                        [$userEmail => $userName ?: 'Usuário'],
                        $userSubject,
                        $userHtml
                    );
                    EmailLog::record('authblock', !empty($userResult['success']) ? 'ok' : 'fail', [
                        'to'    => $userEmail,
                        'error' => !empty($userResult['success']) ? null : ($userResult['message'] ?? '(sem detalhe)'),
                        'extra' => ['login' => $login, 'recipient' => 'user', 'attempts' => $attempts, 'ip' => $ip],
                    ]);
                    audit_log($this->conn, 'login_lock_alert_email_user', 'auth', null,
                        'Aviso de bloqueio enviado ao usuário.',
                        [
                            'login'        => $login,
                            'user_email'   => $userEmail,
                            'sent'         => !empty($userResult['success']),
                            'message'      => isset($userResult['message']) ? $userResult['message'] : '',
                        ]
                    );
                } catch (Throwable $eUserMail) {
                    error_log('[AUTH] Falha ao enviar aviso de bloqueio ao usuário: ' . $eUserMail->getMessage());
                    EmailLog::record('authblock', 'fail', ['to' => $userEmail, 'error' => $eUserMail->getMessage(), 'extra' => ['recipient' => 'user']]);
                }
            } else if (!$sendUser) {
                EmailLog::record('authblock', 'skip', ['to' => $userEmail, 'extra' => ['login' => $login, 'recipient' => 'user', 'reason' => 'toggle off']]);
            }

            // ─── ENVIO 2: SUPORTE TI (toggle authblock_support — crítico) ───
            if ($sendSupport) {
                EmailLog::record('authblock', 'ini', ['to' => $supportEmail, 'extra' => ['login' => $login, 'recipient' => 'support', 'attempts' => $attempts, 'ip' => $ip, 'login_exists' => $loginExists]]);
                try {
                    $supportSubject = ($loginExists
                        ? 'Alerta de segurança: usuário bloqueado por tentativas inválidas — '
                        : 'Alerta de segurança: tentativa de login em conta inexistente — ')
                        . $login;
                    $supportHtml = $buildSupportHtml();
                    $supportResult = SystemMailer::send(
                        [$supportEmail => 'Suporte TI'],
                        $supportSubject,
                        $supportHtml
                    );
                    EmailLog::record('authblock', !empty($supportResult['success']) ? 'ok' : 'fail', [
                        'to'    => $supportEmail,
                        'error' => !empty($supportResult['success']) ? null : ($supportResult['message'] ?? '(sem detalhe)'),
                        'extra' => ['login' => $login, 'recipient' => 'support', 'attempts' => $attempts, 'ip' => $ip, 'login_exists' => $loginExists],
                    ]);
                    audit_log($this->conn, 'login_lock_alert_email', 'auth', null,
                        'Alerta de bloqueio de login enviado ao suporte.',
                        [
                            'login'         => $login,
                            'login_exists'  => $loginExists,
                            'support_email' => $supportEmail,
                            'sent'          => !empty($supportResult['success']),
                            'message'       => isset($supportResult['message']) ? $supportResult['message'] : '',
                        ]
                    );
                } catch (Throwable $eSupportMail) {
                    error_log('[AUTH] Falha ao enviar alerta ao suporte: ' . $eSupportMail->getMessage());
                    EmailLog::record('authblock', 'fail', ['to' => $supportEmail, 'error' => $eSupportMail->getMessage(), 'extra' => ['recipient' => 'support']]);
                }
            } else {
                EmailLog::record('authblock', 'skip', ['to' => $supportEmail, 'extra' => ['login' => $login, 'recipient' => 'support', 'reason' => 'toggle off']]);
            }

        } catch (Exception $e) {
            error_log('[AUTH] Falha ao processar notificação de bloqueio de login: ' . $e->getMessage());
        } catch (Throwable $e) {
            error_log('[AUTH] Falha ao processar notificação de bloqueio de login: ' . $e->getMessage());
        }
    }
    
    public function isLoggedIn() {
        return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
    }
    
    public function logout() {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        return true;
    }
    
    public function generatePasswordResetToken($email) {
        try {
            $query = "SELECT id FROM usuarios WHERE email = :email AND ativo = 1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch();
                $token = bin2hex(random_bytes(32));
                $expira_em = date('Y-m-d H:i:s', strtotime('+1 hour'));
                $query = "INSERT INTO tokens_recuperacao (usuario_id, token, expira_em) 
                          VALUES (:usuario_id, :token, :expira_em)";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':usuario_id', $user['id']);
                $stmt->bindParam(':token', $token);
                $stmt->bindParam(':expira_em', $expira_em);
                $stmt->execute();
                return ['success' => true, 'token' => $token];
            } else {
                return ['success' => false, 'message' => 'Email não encontrado'];
            }
        } catch(PDOException $e) {
            return ['success' => false, 'message' => 'Erro no sistema'];
        }
    }
    
    private function updateLastLogin($user_id) {
        $query = "UPDATE usuarios SET ultimo_acesso = NOW() WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $user_id);
        $stmt->execute();
    }
}
?>
