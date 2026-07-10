<?php
/**
 * confirmar_recebimento.php — endpoint PÚBLICO (sem login: quem acessa é o
 * titular do contrato pelo link recebido por e-mail/WhatsApp). Marca
 * whatsapp_contratos.confirmado_em e mostra uma página simples de retorno.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/_boleto_link.php';

$token = (string)($_GET['token'] ?? '');
$dados = $token !== '' ? confirmacao_verificar_token($token) : false;

function pagina(string $titulo, string $mensagem, bool $ok): void {
    http_response_code($ok ? 200 : 400);
    header('Content-Type: text/html; charset=utf-8');
    $cor = $ok ? '#16a34a' : '#dc2626';
    $icone = $ok ? '✓' : '✕';
    echo '<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($titulo) . '</title>'
        . '<style>body{font-family:system-ui,sans-serif;background:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}'
        . '.card{background:#fff;border-radius:16px;box-shadow:0 8px 32px rgba(15,23,42,.12);padding:2.5rem 2rem;text-align:center;max-width:420px}'
        . '.icone{width:64px;height:64px;border-radius:50%;background:' . $cor . '1a;color:' . $cor . ';display:flex;align-items:center;justify-content:center;font-size:2rem;margin:0 auto 1rem}'
        . 'h1{font-size:1.15rem;color:#0f172a;margin:0 0 .5rem}p{color:#64748b;font-size:.9rem;line-height:1.5;margin:0}</style>'
        . '</head><body><div class="card"><div class="icone">' . $icone . '</div>'
        . '<h1>' . htmlspecialchars($titulo) . '</h1><p>' . htmlspecialchars($mensagem) . '</p></div></body></html>';
    exit;
}

if (!$dados) {
    pagina('Link inválido', 'Este link de confirmação é inválido ou foi corrompido.', false);
}
if ($dados['exp'] < time()) {
    pagina('Link expirado', 'Este link de confirmação já expirou.', false);
}

$db   = new Database();
$conn = $db->getConnection();
if (!$conn) {
    pagina('Erro', 'Não foi possível processar a confirmação no momento. Tente novamente mais tarde.', false);
}

// Tenta primeiro na tabela de Correios (registros do arquivo .txt); se não
// existir, cai na tabela legada whatsapp_contratos.
$stmt = $conn->prepare('SELECT id, confirmado_em, email FROM correios_registros WHERE id = ?');
$stmt->execute([$dados['id']]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$tabela = 'correios_registros';

if (!$row) {
    $stmt = $conn->prepare('SELECT id, confirmado_em, email, email_2 FROM whatsapp_contratos WHERE id = ?');
    $stmt->execute([$dados['id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $tabela = 'whatsapp_contratos';
}

if (!$row) {
    pagina('Contrato não encontrado', 'Não localizamos o registro associado a este link.', false);
}

// Confirmação de recebimento vem tipicamente do link de WhatsApp — registra o
// canal e, se houver e-mail válido no cadastro, valida também o endereço
// (double opt-in): quem confirmou o recebimento já é um contato legítimo.
if (empty($row['confirmado_em'])) {
    if ($tabela === 'correios_registros') {
        $conn->prepare("UPDATE correios_registros SET confirmado_em = NOW() WHERE id = ?")->execute([$dados['id']]);
    } else {
        $conn->prepare("UPDATE whatsapp_contratos SET confirmado_em = NOW(), confirmado_canal = 'wpp' WHERE id = ?")->execute([$dados['id']]);
    }
}
require_once __DIR__ . '/../../classes/EmailConfirmados.php';
$emails = $tabela === 'correios_registros' ? [$row['email'] ?? ''] : [$row['email'] ?? '', $row['email_2'] ?? ''];
foreach ($emails as $mail) {
    $mail = trim((string)$mail);
    if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        EmailConfirmados::registrar($conn, $mail, 'wpp', 'recebimento');
    }
}

pagina('Recebimento confirmado', 'Obrigado! Seu recebimento foi confirmado com sucesso.', true);
