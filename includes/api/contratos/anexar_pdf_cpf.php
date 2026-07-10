<?php
/**
 * anexar_pdf_cpf.php — Vincula um único PDF (já enviado via upload_anexo.php)
 * a UM contrato específico. Só permite a vinculação se o contrato já tiver
 * CPF cadastrado — evita repetir o problema do vincular_pdf_auto.php, onde
 * arquivos sem CPF correspondente ficam parados em contratos_pdf_import/
 * sobrecarregando o diretório sem necessidade.
 */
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

$id = (int)($body['id'] ?? 0);
if (!$id) {
    exit(json_encode(['success' => false, 'message' => 'ID inválido.']));
}

$linkExpDate = trim((string)($body['link_exp_date'] ?? ''));
if ($linkExpDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $linkExpDate)) {
    exit(json_encode(['success' => false, 'message' => 'Informe a data de validade do link.']));
}

$arquivoPdf = trim((string)($body['arquivo_pdf'] ?? ''));
if ($arquivoPdf === '') {
    exit(json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado.']));
}

// Resolve pelo basename contra a pasta real de anexos (não pelo prefixo
// relativo à raiz do projeto) — arquivo_pdf pode estar em dois formatos
// distintos no banco: "contratos_anexos/x.pdf" (vincular_pdf_auto.php) ou
// "includes/docs/contratos_anexos/x.pdf" (upload_anexo.php).
$base     = realpath(__DIR__ . '/../../docs/contratos_anexos/');
$basename = basename(str_replace('\\', '/', $arquivoPdf));
$absFile  = $base ? realpath($base . DIRECTORY_SEPARATOR . $basename) : false;
if (!$absFile || strpos($absFile, $base) !== 0) {
    exit(json_encode(['success' => false, 'message' => 'Arquivo inválido.']));
}
$arquivoPdf = 'contratos_anexos/' . $basename;

$db   = new Database();
$conn = $db->getConnection();
if (!$conn) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão.']));
}

$stmt = $conn->prepare('SELECT cpf, retido_ate FROM whatsapp_contratos WHERE id = ?');
$stmt->execute([$id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row === false) {
    exit(json_encode(['success' => false, 'message' => 'Contrato não encontrado.']));
}
if (trim((string)$row['cpf']) === '') {
    exit(json_encode(['success' => false, 'message' => 'Este contrato não possui CPF cadastrado. Cadastre o CPF (via "Importar CPFs") antes de anexar o PDF.']));
}
if (!empty($row['retido_ate']) && $row['retido_ate'] >= date('Y-m-d')) {
    exit(json_encode(['success' => false, 'message' => 'Este contrato está retido até ' . $row['retido_ate'] . ' (já enviado nesta janela) — não é possível alterar o PDF agora.']));
}

$conn->prepare('UPDATE whatsapp_contratos SET arquivo_pdf = ?, link_exp_date = ? WHERE id = ?')
    ->execute([$arquivoPdf, $linkExpDate, $id]);

echo json_encode(['success' => true, 'message' => 'PDF anexado com sucesso.']);
