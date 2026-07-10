<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true) ?? [];
$csrf    = $payload['csrf_token'] ?? '';

if ($csrf !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

$id = (int)($payload['id'] ?? 0);

$s         = fn(string $k) => trim((string)($payload[$k] ?? ''));
$via_wpp   = isset($payload['via_whatsapp']) ? (int)(bool)$payload['via_whatsapp'] : 0;
$via_email = isset($payload['via_email'])    ? (int)(bool)$payload['via_email']    : 0;

// Valida path do arquivo PDF — resolve pelo basename contra a pasta real de
// anexos, pois o valor salvo no banco pode vir em dois formatos distintos
// (curto "contratos_anexos/x.pdf", gravado pelo vincular_pdf_auto.php, ou
// longo "includes/docs/contratos_anexos/x.pdf", devolvido pelo upload_anexo.php).
// Resolver por prefixo relativo à raiz do projeto quebrava o formato curto e
// apagava o vínculo silenciosamente a cada edição do registro.
$arquivo_pdf = $s('arquivo_pdf');
if ($arquivo_pdf !== '') {
    $base     = realpath(__DIR__ . '/../../docs/contratos_anexos/');
    $basename = basename(str_replace('\\', '/', $arquivo_pdf));
    $absFile  = $base ? realpath($base . DIRECTORY_SEPARATOR . $basename) : false;
    $arquivo_pdf = ($absFile && strpos($absFile, $base) === 0) ? 'contratos_anexos/' . $basename : '';
}

// Validade do link é obrigatória sempre que houver PDF vinculado — o link de
// acesso não pode ficar sem data (defesa em profundidade; a UI já bloqueia isso).
$link_exp_date = $s('link_exp_date');
if ($arquivo_pdf !== '' && $link_exp_date === '') {
    echo json_encode(['success' => false, 'message' => 'Informe a validade do link antes de vincular o PDF.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
$db   = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

if ($id > 0) {
    $stmtRetido = $conn->prepare('SELECT retido_ate FROM whatsapp_contratos WHERE id = ?');
    $stmtRetido->execute([$id]);
    $retidoAte = $stmtRetido->fetchColumn();
    if ($retidoAte && $retidoAte >= date('Y-m-d')) {
        echo json_encode(['success' => false, 'message' => 'Este contrato está retido até ' . $retidoAte . ' (já enviado nesta janela) — não é possível editar agora.']);
        exit;
    }
}

$fields = [
    'protocolo'      => $s('protocolo'),
    'numero_contrato'=> $s('numero_contrato'),
    'nome_titular'   => $s('nome_titular'),
    'autorizacao'    => $s('autorizacao'),
    'meio_envio'     => $s('meio_envio'),
    'via_whatsapp'   => $via_wpp,
    'via_email'      => $via_email,
    'whatsapp'       => $s('whatsapp'),
    'telefone'       => $s('telefone'),
    'telefone_1'     => $s('telefone_1'),
    'telefone_2'     => $s('telefone_2'),
    'telefone_3'     => $s('telefone_3'),
    'email'          => $s('email'),
    'email_2'        => $s('email_2'),
    'arquivo_pdf'    => $arquivo_pdf,
    'link_exp_date'  => $link_exp_date ?: null,
    'status_contrato'=> mb_substr($s('status_contrato'), 0, 60),
    'observacao'     => $s('observacao'),
];

$check = $conn->prepare('SELECT id FROM whatsapp_contratos WHERE protocolo = ? AND numero_contrato = ? LIMIT 1');
$check->execute([$fields['protocolo'], $fields['numero_contrato']]);
$existe = $check->fetchColumn();
if ($existe !== false && (int)$existe !== $id) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Já existe um contrato com este protocolo e número.']);
    exit;
}

if ($id > 0) {
    $setClauses = implode(', ', array_map(fn($k) => "`$k`=?", array_keys($fields)));
    $values     = array_values($fields);
    $values[]   = $id;
    $conn->prepare("UPDATE whatsapp_contratos SET $setClauses WHERE id=?")->execute($values);
    echo json_encode(['success' => true, 'message' => 'Registro atualizado.', 'id' => $id]);
} else {
    $cols   = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
    $marks  = implode(', ', array_fill(0, count($fields), '?'));
    $stmt   = $conn->prepare("INSERT INTO whatsapp_contratos ($cols) VALUES ($marks)");
    $stmt->execute(array_values($fields));
    echo json_encode(['success' => true, 'message' => 'Contrato criado.', 'id' => (int)$conn->lastInsertId()]);
}
