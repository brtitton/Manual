<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
security_require_csrf_json($body['csrf_token'] ?? '');

$ops = $body['ops'] ?? [];
if (empty($ops) || !is_array($ops)) {
    exit(json_encode(['success' => false, 'message' => 'Nenhuma operação selecionada.']));
}

$db  = new Database();
$pdo = $db->getConnection();

// Helpers de formatação
function fmt_cpf(string $v): string {
    $d = preg_replace('/\D/', '', $v);
    if (strlen($d) !== 11) return $v;
    return substr($d,0,3).'.'.substr($d,3,3).'.'.substr($d,6,3).'-'.substr($d,9,2);
}

function fmt_tel(string $v): string {
    $d = preg_replace('/\D/', '', $v);
    $l = strlen($d);
    if ($l === 11) return '('.substr($d,0,2).') '.substr($d,2,5).'-'.substr($d,7);
    if ($l === 10) return '('.substr($d,0,2).') '.substr($d,2,4).'-'.substr($d,6);
    return $v; // não altera se número de dígitos inesperado
}

$nome_maiusculo  = in_array('nome_maiusculo',  $ops, true);
$cpf_mascara     = in_array('cpf_mascara',     $ops, true);
$email_minusculo = in_array('email_minusculo', $ops, true);
$tel_mascara     = in_array('tel_mascara',     $ops, true);
$tel_de_wpp      = in_array('tel_de_wpp',      $ops, true);

$rows = $pdo->query(
    "SELECT id, nome_titular, cpf, email, email_2, whatsapp, telefone, telefone_1, telefone_2, telefone_3
     FROM whatsapp_contratos"
)->fetchAll(PDO::FETCH_ASSOC);

$stmtUpd = $pdo->prepare(
    "UPDATE whatsapp_contratos
     SET nome_titular=?, cpf=?, email=?, email_2=?, whatsapp=?, telefone=?, telefone_1=?, telefone_2=?, telefone_3=?
     WHERE id=?"
);

$alterados = 0;
foreach ($rows as $r) {
    $nome  = $nome_maiusculo  ? mb_strtoupper($r['nome_titular'], 'UTF-8') : $r['nome_titular'];
    $cpf   = $cpf_mascara     ? fmt_cpf($r['cpf'])   : $r['cpf'];
    $email = $email_minusculo ? mb_strtolower($r['email'],   'UTF-8') : $r['email'];
    $em2   = $email_minusculo ? mb_strtolower($r['email_2'], 'UTF-8') : $r['email_2'];
    $wpp   = $tel_mascara ? fmt_tel($r['whatsapp'])   : $r['whatsapp'];
    $tel   = $r['telefone'];
    if ($tel_de_wpp && trim($tel) === '' && trim($r['whatsapp']) !== '') $tel = $r['whatsapp'];
    if ($tel_mascara) $tel = fmt_tel($tel);
    $tel1  = $tel_mascara ? fmt_tel($r['telefone_1']) : $r['telefone_1'];
    $tel2  = $tel_mascara ? fmt_tel($r['telefone_2']) : $r['telefone_2'];
    $tel3  = $tel_mascara ? fmt_tel($r['telefone_3']) : $r['telefone_3'];

    // Só executa UPDATE se algo mudou
    if ($nome !== $r['nome_titular'] || $cpf !== $r['cpf'] || $email !== $r['email']
        || $em2 !== $r['email_2'] || $wpp !== $r['whatsapp'] || $tel !== $r['telefone']
        || $tel1 !== $r['telefone_1'] || $tel2 !== $r['telefone_2'] || $tel3 !== $r['telefone_3']
    ) {
        $stmtUpd->execute([$nome, $cpf, $email, $em2, $wpp, $tel, $tel1, $tel2, $tel3, $r['id']]);
        $alterados++;
    }
}

exit(json_encode([
    'success'   => true,
    'total'     => count($rows),
    'alterados' => $alterados,
    'message'   => "$alterados de " . count($rows) . " registros padronizados.",
], JSON_UNESCAPED_UNICODE));
