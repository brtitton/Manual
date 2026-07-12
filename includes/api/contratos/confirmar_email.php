<?php
declare(strict_types=1);

/**
 * confirmar_email.php — endpoint PÚBLICO (sem login): quem acessa é o titular
 * pelo link de VALIDAÇÃO de e-mail recebido. Registra o endereço em
 * email_confirmados e mostra uma página simples de retorno. A partir daí, o
 * endereço passa a receber os e-mails principais nas próximas cargas.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/EmailConfirmados.php';
require_once __DIR__ . '/_boleto_link.php';

$token = (string)($_GET['token'] ?? '');
$dados = $token !== '' ? validacao_email_verificar_token($token) : false;

function pagina_email(string $titulo, string $mensagem, bool $ok): void {
    http_response_code($ok ? 200 : 400);
    header('Content-Type: text/html; charset=utf-8');
    $cor   = $ok ? '#16a34a' : '#dc2626';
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
    pagina_email('Link inválido', 'Este link de validação é inválido ou foi corrompido.', false);
}
if ($dados['exp'] < time()) {
    pagina_email('Link expirado', 'Este link de validação já expirou. Solicite um novo ao setor de atendimento.', false);
}

$db   = new Database();
$conn = $db->getConnection();
if (!$conn) {
    pagina_email('Erro', 'Não foi possível processar a confirmação no momento. Tente novamente mais tarde.', false);
}

EmailConfirmados::registrar($conn, $dados['email'], 'email', 'link');

pagina_email('E-mail confirmado', 'Obrigado! Seu e-mail foi validado com sucesso. Você receberá as próximas comunicações normalmente.', true);
