<?php
/**
 * Página pública de avaliação de satisfação
 * Acesso via link enviado por email: ?token=xxx  ou  ?token=xxx&nota=N (clique direto na estrela)
 */
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../includes/config/database.php';

$db   = new Database();
$conn = $db->getConnection();

$token    = trim($_GET['token'] ?? $_POST['token'] ?? '');
$notaGet  = (int)($_GET['nota'] ?? 0);  // clique direto no email
$submitted= false;
$errorMsg = '';
$sucesso  = false;
$chamado  = null;

// Garante tabela
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS ticket_satisfaction (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        chamado_id INT UNSIGNED NOT NULL,
        nota TINYINT UNSIGNED NOT NULL,
        comentario TEXT NULL,
        token_hash VARCHAR(128) NOT NULL,
        respondido_em DATETIME NULL,
        enviado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ts_token (token_hash),
        INDEX idx_ts_chamado (chamado_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
} catch (Throwable $e) {}

if ($token) {
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare("SELECT ts.*, c.assunto, c.id AS ticket_id FROM ticket_satisfaction ts LEFT JOIN chamados c ON c.id=ts.chamado_id WHERE ts.token_hash=? LIMIT 1");
    $stmt->execute([$hash]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $errorMsg = 'Link inválido ou expirado.';
    } elseif ($row['respondido_em']) {
        $sucesso  = true;
        $submitted= true;
        $chamado  = $row;
    } else {
        $chamado = $row;
        // Clique direto pelo email (nota via GET)
        if ($notaGet >= 1 && $notaGet <= 5 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $conn->prepare("UPDATE ticket_satisfaction SET nota=?, respondido_em=NOW() WHERE token_hash=?")->execute([$notaGet, $hash]);
            $sucesso = true; $submitted = true; $chamado['nota'] = $notaGet;
        }
        // Submit do formulário
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nota       = (int)($_POST['nota'] ?? 0);
            $comentario = trim($_POST['comentario'] ?? '');
            if ($nota < 1 || $nota > 5) {
                $errorMsg = 'Selecione uma nota de 1 a 5.';
            } else {
                $conn->prepare("UPDATE ticket_satisfaction SET nota=?, comentario=?, respondido_em=NOW() WHERE token_hash=?")->execute([$nota, $comentario, $hash]);
                $sucesso = true; $submitted = true; $chamado['nota'] = $nota;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Avaliação de Atendimento — GLPI</title>
    <link rel="stylesheet" href="../includes/css/fonts-local.css">
    <link rel="stylesheet" href="../<?= css_min('includes/css/app.css') ?>">
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <link rel="stylesheet" href="../includes/css/custom-colors.css">
    <style>
        *{ box-sizing:border-box; margin:0; padding:0; font-family:'Poppins',sans-serif; }
        body{ background:#f5f7fa; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
        .card{ background:#fff; border-radius:16px; box-shadow:0 4px 24px rgba(0,0,0,0.10); max-width:480px; width:100%; overflow:hidden; }
        .card-header{ background:var(--custom-gradient,linear-gradient(135deg,#2f86d3,#1e5a8c)); padding:28px 24px; text-align:center; }
        .card-header h1{ color:#fff; font-size:22px; margin-bottom:6px; }
        .card-header p{ color:rgba(255,255,255,0.85); font-size:14px; }
        .card-body{ padding:28px 24px; }
        .stars{ display:flex; justify-content:center; gap:8px; margin:20px 0; }
        .star-btn{ font-size:40px; cursor:pointer; background:none; border:none; transition:transform 0.1s; line-height:1; }
        .star-btn:hover,.star-btn.active{ transform:scale(1.2); }
        .star-empty{ opacity:0.3; }
        textarea{ width:100%; padding:10px 14px; border:1.5px solid #e2e8f0; border-radius:10px; font-size:14px; outline:none; resize:none; min-height:80px; font-family:inherit; margin-top:12px; }
        textarea:focus{ border-color:var(--custom-primary); }
        .btn-submit{ width:100%; padding:12px; border:none; border-radius:10px; background:var(--custom-gradient,linear-gradient(135deg,#2f86d3,#1e5a8c)); color:#fff; font-size:15px; font-weight:700; cursor:pointer; margin-top:16px; font-family:inherit; }
        .success-wrap{ text-align:center; padding:8px 0; }
        .success-wrap .big-star{ font-size:60px; display:block; margin-bottom:12px; }
        .success-wrap h2{ font-size:20px; color:#1e293b; margin-bottom:8px; }
        .success-wrap p{ font-size:14px; color:#64748b; }
        .error-wrap{ text-align:center; padding:20px; }
        .error-wrap .icon{ font-size:48px; display:block; margin-bottom:12px; }
        .error-wrap h2{ color:#dc2626; }
        label{ font-size:13px; font-weight:600; color:#374151; display:block; margin-bottom:4px; }
        .nota-label{ text-align:center; font-size:13px; color:#64748b; min-height:20px; margin-bottom:4px; }
    </style>
</head>
<body>
<div class="card">
    <div class="card-header">
        <h1>⭐ Avalie seu atendimento</h1>
        <?php if ($chamado && !empty($chamado['assunto'])): ?>
        <p>Chamado #<?= (int)$chamado['ticket_id'] ?> — <?= htmlspecialchars($chamado['assunto'],ENT_QUOTES,'UTF-8') ?></p>
        <?php else: ?>
        <p>Central de Serviços de TI</p>
        <?php endif; ?>
    </div>
    <div class="card-body">

        <?php if ($errorMsg): ?>
        <div class="error-wrap">
            <span class="icon">⚠️</span>
            <h2>Link inválido</h2>
            <p><?= htmlspecialchars($errorMsg,ENT_QUOTES,'UTF-8') ?></p>
        </div>

        <?php elseif ($sucesso && $submitted): ?>
        <div class="success-wrap">
            <?php
            $nota = (int)($chamado['nota'] ?? 0);
            $emojis = [1=>'😞',2=>'😐',3=>'🙂',4=>'😊',5=>'🤩'];
            $msgs   = [1=>'Lamentamos pela experiência.',2=>'Obrigado pelo retorno.',3=>'Agradecemos sua avaliação.',4=>'Fico feliz em saber disso!',5=>'Excelente! Obrigado! 🚀'];
            echo '<span class="big-star">'.($emojis[$nota]??'⭐').'</span>';
            ?>
            <h2><?= str_repeat('⭐',$nota) ?></h2>
            <p style="font-size:16px;font-weight:600;color:#1e293b;margin-bottom:8px;"><?= htmlspecialchars($msgs[$nota]??'Obrigado!',ENT_QUOTES,'UTF-8') ?></p>
            <p>Sua avaliação foi registrada com sucesso.<br>Ela nos ajuda a melhorar continuamente.</p>
        </div>

        <?php elseif ($chamado && !$submitted): ?>
        <form method="POST">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token,ENT_QUOTES,'UTF-8') ?>">
            <input type="hidden" name="nota" id="notaInput" value="<?= $notaGet > 0 ? $notaGet : '' ?>">

            <p style="font-size:14px;color:#374151;text-align:center;margin-bottom:4px;">Clique nas estrelas para avaliar:</p>
            <div class="nota-label" id="notaLabel"><?= $notaGet > 0 ? str_repeat('⭐',$notaGet) : 'Nenhuma nota selecionada' ?></div>
            <div class="stars" id="starsWrap">
                <?php for ($i=1;$i<=5;$i++): ?>
                <button type="button" class="star-btn <?= $i<=$notaGet?'active':'star-empty' ?>" data-nota="<?= $i ?>" onclick="selectNota(<?= $i ?>)">⭐</button>
                <?php endfor; ?>
            </div>

            <label for="comentario">Comentário (opcional)</label>
            <textarea id="comentario" name="comentario" placeholder="Conte-nos mais sobre sua experiência…"></textarea>

            <button type="submit" class="btn-submit">Enviar avaliação</button>
        </form>
        <script>
        var labels=[,'😞 Muito insatisfeito','😐 Insatisfeito','🙂 Regular','😊 Satisfeito','🤩 Muito satisfeito'];
        function selectNota(n){
            document.getElementById('notaInput').value=n;
            document.getElementById('notaLabel').textContent=labels[n];
            document.querySelectorAll('.star-btn').forEach(function(b,i){
                b.classList.toggle('active', i<n);
                b.classList.toggle('star-empty', i>=n);
            });
        }
        <?php if ($notaGet > 0): ?>selectNota(<?= $notaGet ?>);<?php endif; ?>
        </script>

        <?php else: ?>
        <div class="error-wrap">
            <span class="icon">🔗</span>
            <h2>Link expirado</h2>
            <p>Este link de avaliação não é mais válido.</p>
        </div>
        <?php endif; ?>

    </div>
</div>
</body>
</html>
