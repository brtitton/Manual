<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/environment.php';
security_start_session();
require_once 'includes/config/database.php';

header('Content-Type: text/html; charset=utf-8');

$token = $_GET['token'] ?? '';
$erro = '';
$sucesso = '';
$token_valido = false;
$usuario_id = null;

// Se não houver token, redireciona
if (empty($token)) {
    header('Location: Index.php');
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Verificar token
try {
    $stmt = $conn->prepare("
        SELECT tr.*, u.id as user_id, u.nome, u.email
        FROM tokens_recuperacao tr
        JOIN usuarios u ON u.id = tr.usuario_id
        WHERE tr.token = ? AND tr.usado = 0 AND tr.expira_em > NOW()
    ");
    $stmt->execute([$token]);
    $token_data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($token_data) {
        $token_valido = true;
        $usuario_id = $token_data['user_id'];
        $nome_usuario = $token_data['nome'];
    } else {
        $erro = "Token inválido ou expirado. Solicite uma nova recuperação de senha.";
    }
} catch (PDOException $e) {
    error_log("Erro ao verificar token: " . $e->getMessage());
    $erro = "Erro ao verificar token. Tente novamente mais tarde.";
}

// Processar formulário de redefinição
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token_valido) {
    $nova_senha = $_POST['nova_senha'] ?? '';
    $confirmar_senha = $_POST['confirmar_senha'] ?? '';
    $passwordPolicy = security_password_policy($nova_senha, [
        'email' => $token_data['email'] ?? '',
        'name' => $token_data['nome'] ?? '',
    ]);
    
    // Validações
    if (empty($nova_senha) || empty($confirmar_senha)) {
        $erro = "Preencha todos os campos.";
    } elseif ($nova_senha !== $confirmar_senha) {
        $erro = "As senhas não conferem.";
    } elseif (!$passwordPolicy['valid']) {
        $erro = $passwordPolicy['message'];
    } else {
        try {
            // Hash da nova senha
            $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
            
            // Atualizar senha do usuário
            $update = $conn->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
            $update->execute([$senha_hash, $usuario_id]);
            
            // Marcar token como usado
            $marcar = $conn->prepare("UPDATE tokens_recuperacao SET usado = 1 WHERE id = ?");
            $marcar->execute([$token_data['id']]);
            
            $sucesso = "Senha redefinida com sucesso! Você já pode fazer login com sua nova senha.";
            
        } catch (PDOException $e) {
            error_log("Erro ao redefinir senha: " . $e->getMessage());
            $erro = "Erro ao redefinir senha. Tente novamente mais tarde.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redefinir Senha - GLPI</title>
    <link rel="stylesheet" href="includes/css/fonts-local.css">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        /* ──────────────────────────────────────────────────────────────────
           Paleta default — mesma usada em login.css (Index.php).
           Esta página é standalone (sem user_theme.php), então definimos
           as variáveis aqui para consistência visual com a tela de login.
           ────────────────────────────────────────────────────────────────── */
        :root {
            --custom-gradient:        linear-gradient(135deg, #2f86d3 0%, #266aa7 100%);
            --custom-primary:         #2f86d3;
            --custom-primary-dark:    #266aa7;
            --custom-primary-soft:    rgba(47, 134, 211, 0.10);
            --custom-primary-soft-2:  rgba(47, 134, 211, 0.16);
            --custom-primary-soft-3:  rgba(47, 134, 211, 0.22);
            --custom-primary-border:  rgba(47, 134, 211, 0.24);
            --custom-primary-hover:   rgba(47, 134, 211, 0.12);
            --custom-primary-shadow:  rgba(47, 134, 211, 0.18);
            --custom-primary-text:    #266aa7;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--bg, #f0f4f8);
            font-family: var(--custom-font-family, 'Segoe UI', Arial, sans-serif);
            padding: 24px;
        }

        /* ── Card ── */
        .rp-card {
            width: 100%;
            max-width: 460px;
            background: var(--card, #fff);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.16);
            overflow: hidden;
        }

        /* ── Header com gradiente do sistema ── */
        .rp-header {
            background: var(--custom-gradient, linear-gradient(135deg, #2f86d3, #1a4f8a));
            padding: 30px 32px 26px;
            text-align: center;
            color: #fff;
        }

        .rp-header-icon {
            width: 58px;
            height: 58px;
            background: rgba(255,255,255,0.18);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 14px;
        }

        .rp-header-icon .material-icons {
            font-size: 28px;
            color: #fff;
        }

        /* Fallback SVG */
        .rp-header-icon svg { width: 28px; height: 28px; fill: #fff; }

        .rp-header h1 {
            font-size: 21px;
            font-weight: 700;
            letter-spacing: -0.2px;
            margin-bottom: 5px;
            color: #fff;
        }

        .rp-header p {
            font-size: 13px;
            opacity: 0.85;
            color: #fff;
        }

        /* ── Body ── */
        .rp-body { padding: 26px 30px 30px; }

        /* ── Alertas ── */
        .rp-alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 13px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 13.5px;
            line-height: 1.5;
        }

        .rp-alert svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; }
        .rp-alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .rp-alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
        .rp-alert-info    { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }

        /* ── Requisitos ── */
        .rp-reqs { margin-bottom: 22px; }

        .rp-reqs-label {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #6b7280;
            margin-bottom: 10px;
        }

        .rp-reqs-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
        }

        .rp-req {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 7px 10px;
            border-radius: 8px;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            font-size: 12px;
            color: #9ca3af;
            transition: background 0.2s, color 0.2s, border-color 0.2s;
        }

        .rp-req.met {
            background: #f0fdf4;
            border-color: #86efac;
            color: #15803d;
        }

        .rp-req svg { width: 14px; height: 14px; flex-shrink: 0; }

        .rp-req:last-child:nth-child(odd) { grid-column: span 2; }

        /* ── Label ── */
        .rp-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
        }

        /* ── Input field ── */
        .rp-field { margin-bottom: 16px; }

        .rp-input-wrap {
            display: flex;
            align-items: center;
            border: 1.5px solid #d1d5db;
            border-radius: 10px;
            padding: 0 12px;
            background: #fff;
            transition: border-color 0.2s, box-shadow 0.2s;
            gap: 8px;
        }

        .rp-input-wrap:focus-within {
            border-color: var(--custom-primary, #2f86d3);
            box-shadow: 0 0 0 3px rgba(47,134,211,0.12);
        }

        /* BUG FIX: SVG fill="currentColor" usa 'color', não 'fill' CSS */
        .rp-input-icon {
            width: 18px;
            height: 18px;
            color: #9ca3af;        /* ← color, não fill */
            fill: currentColor;
            flex-shrink: 0;
            transition: color 0.2s;
        }
        .rp-input-wrap:focus-within .rp-input-icon {
            color: var(--custom-primary, #2f86d3);
        }

        .rp-input-wrap input {
            flex: 1;
            border: none;
            outline: none;
            background: transparent;
            padding: 12px 0;
            font-size: 14px;
            color: var(--text, #111827);
            font-family: inherit;
        }

        /* BUG FIX: botão olho — 'color' em vez de 'fill' */
        .rp-eye {
            width: 32px;
            height: 32px;
            color: #9ca3af;        /* ← color, não fill */
            cursor: pointer;
            flex-shrink: 0;
            transition: color 0.2s, background 0.15s;
            border: none;
            background: none;
            border-radius: 6px;
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .rp-eye svg {
            width: 18px;
            height: 18px;
            fill: currentColor;   /* herda 'color' do botão */
            pointer-events: none;
        }

        .rp-eye:hover {
            color: var(--custom-primary, #2f86d3);
            background: rgba(47,134,211,0.08);
        }

        /* ── Barra de força ── */
        .rp-strength { margin-top: 8px; }

        .rp-strength-bar {
            display: flex;
            gap: 4px;
            margin-bottom: 5px;
        }

        .rp-strength-bar span {
            height: 4px;
            flex: 1;
            border-radius: 4px;
            background: #e5e7eb;
            transition: background 0.3s;
        }

        .rp-strength-label {
            font-size: 11px;
            font-weight: 600;
            color: #9ca3af;
            text-align: right;
        }

        /* ── Botão submit ── */
        .rp-btn {
            width: 100%;
            padding: 13px;
            background: var(--custom-gradient, linear-gradient(135deg, #2f86d3, #1a4f8a));
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            letter-spacing: 0.2px;
            transition: filter 0.2s, transform 0.15s, box-shadow 0.2s;
            margin-top: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .rp-btn .material-icons { font-size: 20px; }

        .rp-btn:hover:not(:disabled) {
            filter: brightness(1.08);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.2);
        }

        .rp-btn:disabled {
            background: #d1d5db;
            cursor: not-allowed;
            filter: none;
            transform: none;
        }

        /* ── Separador ── */
        .rp-divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0;
            color: #9ca3af;
            font-size: 12px;
        }
        .rp-divider::before, .rp-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e5e7eb;
        }

        /* ── Link voltar ── */
        .rp-back {
            text-align: center;
            margin-top: 18px;
            font-size: 13px;
        }

        .rp-back a {
            color: var(--custom-primary, #2f86d3);
            text-decoration: none;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .rp-back a:hover { text-decoration: underline; }
    </style>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">
    <div class="rp-card">

        <!-- Cabeçalho -->
        <div class="rp-header">
            <div class="rp-header-icon">
                <span class="material-icons">lock_reset</span>
            </div>
            <h1>Redefinir Senha</h1>
            <p><?php if ($token_valido && !$sucesso): ?>Crie uma nova senha segura para sua conta<?php else: ?>Suporte T.I<?php endif; ?></p>
        </div>

        <!-- Corpo -->
        <div class="rp-body">

            <?php if ($erro): ?>
            <div class="rp-alert rp-alert-error">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                <?= htmlspecialchars($erro) ?>
            </div>
            <?php endif; ?>

            <?php if ($sucesso): ?>
            <div class="rp-alert rp-alert-success">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                <?= e($sucesso) ?>
            </div>
            <div class="rp-back"><a href="Index.php"><span class="material-icons" style="font-size:15px">arrow_back</span> Voltar para o login</a></div>

            <?php elseif ($token_valido): ?>

            <!-- Requisitos -->
            <div class="rp-reqs">
                <div class="rp-reqs-label">Requisitos da senha</div>
                <div class="rp-reqs-grid">
                    <div class="rp-req" id="req-length">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg>
                        Mín. 10 caracteres
                    </div>
                    <div class="rp-req" id="req-upper">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg>
                        Letra maiúscula
                    </div>
                    <div class="rp-req" id="req-lower">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg>
                        Letra minúscula
                    </div>
                    <div class="rp-req" id="req-number">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg>
                        Um número
                    </div>
                    <div class="rp-req" id="req-special">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg>
                        Caractere especial
                    </div>
                </div>
            </div>

            <form method="POST" id="resetForm">

                <!-- Nova Senha -->
                <div class="rp-field">
                    <label class="rp-label" for="nova_senha">Nova Senha</label>
                    <div class="rp-input-wrap">
                        <svg class="rp-input-icon" viewBox="0 0 24 24"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                        <input type="password" id="nova_senha" name="nova_senha" placeholder="Digite sua nova senha" required>
                        <button type="button" class="rp-eye" id="toggle1" title="Mostrar/ocultar senha" aria-label="Mostrar senha">
                            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                        </button>
                    </div>
                    <!-- Barra de força -->
                    <div class="rp-strength" id="strengthArea" style="display:none">
                        <div class="rp-strength-bar">
                            <span id="sb1"></span><span id="sb2"></span><span id="sb3"></span><span id="sb4"></span><span id="sb5"></span>
                        </div>
                        <div class="rp-strength-label" id="strengthLabel"></div>
                    </div>
                </div>

                <!-- Confirmar Senha -->
                <div class="rp-field">
                    <label class="rp-label" for="confirmar_senha">Confirmar Nova Senha</label>
                    <div class="rp-input-wrap">
                        <svg class="rp-input-icon" viewBox="0 0 24 24"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                        <input type="password" id="confirmar_senha" name="confirmar_senha" placeholder="Confirme a nova senha" required>
                        <button type="button" class="rp-eye" id="toggle2" title="Mostrar/ocultar senha" aria-label="Mostrar senha">
                            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="rp-btn" id="submitBtn" disabled>
                    <span class="material-icons">lock_reset</span>
                    Redefinir Senha
                </button>
            </form>

            <?php else: ?>
            <div class="rp-alert rp-alert-info">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                Token inválido ou expirado. Solicite uma nova recuperação de senha.
            </div>
            <div class="rp-back"><a href="Index.php">← Voltar para o login</a></div>
            <?php endif; ?>

        </div><!-- /rp-body -->
    </div><!-- /rp-card -->

    <script>
    // SVG paths para olho aberto/fechado
    const SVG_EYE_ON  = '<path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>';
    const SVG_EYE_OFF = '<path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z"/>';
    const SVG_CHECK   = '<path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/>';
    const SVG_CIRCLE  = '<path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>';

    function makeEyeVisible(btn, state) {
        const svg = btn.querySelector('svg');
        if (svg) svg.innerHTML = state ? SVG_EYE_OFF : SVG_EYE_ON;
        btn.setAttribute('title', state ? 'Ocultar senha' : 'Mostrar senha');
    }

    function setupToggle(inputId, btnId) {
        const field = document.getElementById(inputId);
        const btn   = document.getElementById(btnId);
        if (!field || !btn) return;
        // começa com olho fechado (senha oculta)
        makeEyeVisible(btn, true);
        btn.addEventListener('click', () => {
            const hidden = field.type === 'password';
            field.type = hidden ? 'text' : 'password';
            makeEyeVisible(btn, !hidden);
        });
    }

    setupToggle('nova_senha', 'toggle1');
    setupToggle('confirmar_senha', 'toggle2');

    // Cores da barra de força por quantidade de requisitos atendidos
    const STRENGTH_COLORS = ['', '#ef4444', '#ef4444', '#f59e0b', '#f59e0b', '#22c55e'];
    const STRENGTH_LABELS = ['', 'Fraca', 'Fraca', 'Média', 'Média', 'Forte'];

    const reqs = [
        { id: 'req-length',  test: s => s.length >= 10 },
        { id: 'req-upper',   test: s => /[A-Z]/.test(s) },
        { id: 'req-lower',   test: s => /[a-z]/.test(s) },
        { id: 'req-number',  test: s => /[0-9]/.test(s) },
        { id: 'req-special', test: s => /[!@#$%^&*()\-_=+\[\]{};:'",.<>/?\\|`~]/.test(s) }
    ];

    const bars         = [1,2,3,4,5].map(i => document.getElementById('sb' + i));
    const strengthArea = document.getElementById('strengthArea');
    const strengthLbl  = document.getElementById('strengthLabel');
    const novaSenha    = document.getElementById('nova_senha');
    const confSenha    = document.getElementById('confirmar_senha');
    const submitBtn    = document.getElementById('submitBtn');

    function checkStrength(senha) {
        let met = 0;
        reqs.forEach(({ id, test }) => {
            const ok  = test(senha);
            if (ok) met++;
            const el  = document.getElementById(id);
            const svg = el.querySelector('svg');
            el.classList.toggle('met', ok);
            if (svg) svg.innerHTML = ok ? SVG_CHECK : SVG_CIRCLE;
        });

        if (senha.length === 0) {
            if (strengthArea) strengthArea.style.display = 'none';
            return 0;
        }

        if (strengthArea) strengthArea.style.display = '';
        const color = STRENGTH_COLORS[met] || '';
        bars.forEach((b, i) => { if (b) b.style.background = i < met ? color : '#e5e7eb'; });
        if (strengthLbl) {
            strengthLbl.textContent = STRENGTH_LABELS[met] || '';
            strengthLbl.style.color = color;
        }

        return met;
    }

    function validate() {
        if (!novaSenha || !confSenha || !submitBtn) return;
        const met = checkStrength(novaSenha.value);
        submitBtn.disabled = !(met === 5 && confSenha.value === novaSenha.value && novaSenha.value.length > 0);
    }

    if (novaSenha)  novaSenha.addEventListener('input', validate);
    if (confSenha)  confSenha.addEventListener('input', validate);
    </script>
</body>
</html>
