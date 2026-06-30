<?php
require_once __DIR__ . '/includes/security.php';
security_start_session();
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/TicketPasswordReset.php';

header('Content-Type: text/html; charset=utf-8');

$token = trim((string)(isset($_GET['token']) ? $_GET['token'] : (isset($_POST['token']) ? $_POST['token'] : '')));
$csrfToken = security_csrf_token();
$erro = '';
$sucesso = '';
$tokenValido = false;
$dados = null;

if ($token === '') {
    $erro = 'Link inválido. Solicite uma nova abertura de chamado.';
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    $erro = 'Erro ao conectar ao banco de dados.';
}

if ($conn && $token !== '') {
    try {
        ticket_password_reset_ensure_table($conn);
        $tokenHash = hash('sha256', $token);
        $stmt = $conn->prepare("
            SELECT
                tpr.*,
                u.nome,
                u.email,
                u.usuario,
                c.assunto,
                c.tipo_solicitacao
            FROM ticket_password_resets tpr
            JOIN usuarios u ON u.id = tpr.usuario_id
            JOIN chamados c ON c.id = tpr.chamado_id
            WHERE tpr.token_hash = ?
            LIMIT 1
        ");
        $stmt->execute([$tokenHash]);
        $dados = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$dados) {
            $erro = 'Link inválido ou inexistente.';
        } elseif (!empty($dados['usado']) || !in_array($dados['status'], ['link_enviado', 'pendente'], true)) {
            $erro = 'Este link já foi utilizado ou não está mais disponível.';
        } elseif (strtotime((string)$dados['expira_em']) < time()) {
            $conn->prepare("UPDATE ticket_password_resets SET status = 'expirado' WHERE id = ?")->execute([(int)$dados['id']]);
            $erro = 'Este link expirou. Abra uma nova solicitação ou acione o suporte.';
        } else {
            $tokenValido = true;
        }
    } catch (Throwable $e) {
        error_log('Erro ao validar token de senha do chamado: ' . $e->getMessage());
        $erro = 'Erro ao validar o link. Tente novamente mais tarde.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValido) {
    $novaSenha = (string)(isset($_POST['nova_senha']) ? $_POST['nova_senha'] : '');
    $confirmarSenha = (string)(isset($_POST['confirmar_senha']) ? $_POST['confirmar_senha'] : '');

    if (!security_validate_csrf(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    } elseif ($novaSenha === '' || $confirmarSenha === '') {
        $erro = 'Preencha todos os campos.';
    } elseif ($novaSenha !== $confirmarSenha) {
        $erro = 'As senhas não conferem.';
    } else {
        $policy = security_password_policy($novaSenha, [
            'login' => isset($dados['usuario']) ? $dados['usuario'] : '',
            'email' => isset($dados['email']) ? $dados['email'] : '',
            'name' => isset($dados['nome']) ? $dados['nome'] : '',
        ]);

        if (!$policy['valid']) {
            $erro = $policy['message'];
        } else {
            try {
                $senhaCriptografada = ticket_password_reset_encrypt($novaSenha);
                // TODO: senha_md5 é legado (32 chars) usado por workflows n8n.
                // Quando o workflow n8n for atualizado, remover esta coluna e usar
                // apenas senha_criptografada.
                $senhaMd5 = md5($novaSenha);

                $update = $conn->prepare("
                    UPDATE ticket_password_resets
                    SET
                        senha_criptografada = ?,
                        senha_md5 = ?,
                        status = 'senha_informada',
                        usado = 1,
                        usado_em = NOW(),
                        ip_uso = ?
                    WHERE id = ?
                      AND usado = 0
                      AND expira_em > NOW()
                ");
                $update->execute([
                    $senhaCriptografada,
                    $senhaMd5,
                    ticket_password_reset_client_ip(),
                    (int)$dados['id'],
                ]);

                if ($update->rowCount() < 1) {
                    throw new RuntimeException('Token já utilizado ou expirado.');
                }

                ticket_password_reset_add_history(
                    $conn,
                    (int)$dados['chamado_id'],
                    'Senha informada pelo solicitante via link seguro. A tarefa está disponível para processamento pelo n8n.'
                );

                $sucesso = 'Senha registrada com sucesso. O suporte dará continuidade ao atendimento.';
                $tokenValido = false;
            } catch (Throwable $e) {
                error_log('Erro ao registrar senha do chamado: ' . $e->getMessage());
                $erro = 'Erro ao registrar a senha. Tente novamente mais tarde.';
            }
        }
    }
}

$tituloChamado = $dados ? ('Chamado #' . (int)$dados['chamado_id']) : 'Chamado';
$motivo = isset($dados['motivo']) ? $dados['motivo'] : '';
$nome = isset($dados['nome']) ? $dados['nome'] : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Definir senha do chamado - GLPI</title>
    <link rel="stylesheet" href="includes/css/fonts-local.css">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #eef3f8;
            color: #172033;
            font-family: 'Poppins', Arial, sans-serif;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #fff;
            border: 1px solid #dbe4ef;
            border-radius: 14px;
            box-shadow: 0 18px 45px rgba(15, 23, 42, .12);
            overflow: hidden;
        }
        .card-header {
            padding: 28px 30px 20px;
            border-bottom: 1px solid #e6edf5;
            background: #f8fbff;
        }
        .eyebrow {
            color: var(--custom-primary);
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 8px;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 25px;
            line-height: 1.2;
        }
        .subtitle {
            margin: 0;
            color: #64748b;
            font-size: 14px;
            line-height: 1.5;
        }
        .card-body { padding: 26px 30px 30px; }
        .ticket-box {
            border: 1px solid #dbe4ef;
            background: #f8fafc;
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 22px;
            color: #334155;
            font-size: 14px;
        }
        .ticket-box strong { color: #0f172a; }
        .form-group { margin-bottom: 18px; }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 700;
            font-size: 13px;
        }
        .input-wrap { position: relative; }
        input[type="password"] {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            padding: 13px 14px;
            font-size: 15px;
            outline: none;
        }
        input[type="password"]:focus {
            border-color: var(--custom-primary);
            box-shadow: 0 0 0 3px rgba(var(--custom-primary-rgb, 47, 134, 211), .14);
        }
        .requirements {
            margin: 18px 0 20px;
            padding: 14px 16px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #475569;
            font-size: 13px;
            line-height: 1.6;
        }
        .alert {
            margin-bottom: 18px;
            padding: 13px 15px;
            border-radius: 9px;
            font-size: 14px;
            line-height: 1.45;
        }
        .alert-error {
            color: #991b1b;
            background: #fef2f2;
            border: 1px solid #fecaca;
        }
        .alert-success {
            color: #166534;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
        }
        .actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 22px;
        }
        .btn {
            min-height: 42px;
            border: 0;
            border-radius: 9px;
            padding: 0 18px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
        }
        .btn-primary { background: var(--custom-primary); color: #fff; }
        .btn-secondary { background: #f1f5f9; color: #1e293b; border: 1px solid #cbd5e1; }
        @media (max-width: 560px) {
            body { padding: 14px; align-items: stretch; }
            .card { margin: auto 0; }
            .card-header, .card-body { padding-left: 20px; padding-right: 20px; }
            .actions { flex-direction: column-reverse; }
            .btn { width: 100%; }
        }
    </style>
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <?php if (defined('APP_ENV') && APP_ENV === 'local'): ?>
    <script src="includes/debug_console.php?page=senha_chamado.php&v=20260515_password_ticket"></script>
    <?php endif; ?>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">
    <main class="card">
        <section class="card-header">
            <div class="eyebrow"><?= htmlspecialchars($tituloChamado, ENT_QUOTES, 'UTF-8') ?></div>
            <h1>Definir senha para atendimento</h1>
            <p class="subtitle">Informe a senha que será usada exclusivamente para processar sua solicitação técnica.</p>
        </section>
        <section class="card-body">
            <?php if ($erro): ?>
                <div class="alert alert-error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($sucesso): ?>
                <div class="alert alert-success"><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php if ($dados): ?>
                <div class="ticket-box">
                    <strong>Solicitante:</strong> <?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?><br>
                    <strong>Motivo:</strong> <?= htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') ?><br>
                    <strong>Validade:</strong> <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string)$dados['expira_em'])), ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($tokenValido): ?>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="requirements">
                        A senha deve ter pelo menos 10 caracteres, letra maiúscula, letra minúscula, número e caractere especial.
                    </div>

                    <div class="form-group">
                        <label for="nova_senha">Nova senha</label>
                        <input type="password" id="nova_senha" name="nova_senha" required minlength="10">
                    </div>
                    <div class="form-group">
                        <label for="confirmar_senha">Confirmar senha</label>
                        <input type="password" id="confirmar_senha" name="confirmar_senha" required minlength="10">
                    </div>
                    <div class="actions">
                        <a class="btn btn-secondary" href="Index.php">
                            <span class="material-symbols-outlined">arrow_back</span>
                            Voltar
                        </a>
                        <button class="btn btn-primary" type="submit">
                            <span class="material-symbols-outlined">lock_reset</span>
                            Confirmar senha
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <div class="actions">
                    <a class="btn btn-secondary" href="Index.php">
                        <span class="material-symbols-outlined">arrow_back</span>
                        Voltar ao login
                    </a>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
