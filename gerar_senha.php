<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';
header('Content-Type: text/html; charset=UTF-8');

$hash = '';
$erro = '';
$csrfToken = security_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!security_validate_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Token CSRF inválido. Atualize a página e tente novamente.';
    } else {
        $senha = $_POST['senha'] ?? '';

        // =========================
        // VALIDAÇÃO DE SENHA FORTE
        // =========================
        if (strlen($senha) < 8) {
            $erro = "A senha deve ter no mínimo 8 caracteres.";
        } elseif (!preg_match('/[A-Z]/', $senha)) {
            $erro = "A senha deve conter pelo menos uma letra maiúscula.";
        } elseif (!preg_match('/[a-z]/', $senha)) {
            $erro = "A senha deve conter pelo menos uma letra minúscula.";
        } elseif (!preg_match('/[0-9]/', $senha)) {
            $erro = "A senha deve conter pelo menos um número.";
        } elseif (!preg_match('/[\W]/', $senha)) {
            $erro = "A senha deve conter pelo menos um caractere especial.";
        } else {
            // gera bcrypt
            $hash = password_hash($senha, PASSWORD_BCRYPT);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<title>Gerador de Hash Bcrypt</title>
<style>
body { font-family: Arial; padding: 30px; }
input { padding: 10px; width: 300px; }
button { padding: 10px 20px; margin-top: 10px; }
textarea { width: 100%; margin-top: 15px; }
.erro { color: red; }
.sucesso { color: green; }
</style>
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">

<h2>Gerador de Hash Bcrypt</h2>

<form method="post">

    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <label>Digite uma senha forte:</label><br>
    <input type="text" name="senha" required>
    <br>
    <button type="submit">Gerar Hash</button>

</form>

<?php if ($erro): ?>
    <div class="erro"><?php echo e($erro); ?></div>
<?php endif; ?>

<?php if ($hash): ?>
    <div class="sucesso">Hash gerado com sucesso:</div>
    <textarea rows="3" readonly><?php echo e($hash); ?></textarea>
<?php endif; ?>

</body>
</html>
