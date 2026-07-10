<?php
/**
 * importar_boletos_upload.php — recebe um LOTE de PDFs já casados no
 * navegador (ver "Importar Boletos" em admin_contratos_envio.js) contra os
 * registros do grid pelo padrão Boleto_X_<cpf 14 dígitos>.pdf. O matching
 * em si já aconteceu no client; aqui só valida de novo (defesa em
 * profundidade) e grava.
 *
 * POST:
 *   csrf_token
 *   data_validade   (YYYY-MM-DD, aplicada a todo o lote)
 *   mapeamento      JSON: [{"campo":"arquivo_0","id":123}, ...]
 *   arquivo_0, arquivo_1, ... (arquivos do lote)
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

if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Token inválido.']));
}

$dataValidade = trim((string)($_POST['data_validade'] ?? ''));
if ($dataValidade === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataValidade)) {
    exit(json_encode(['success' => false, 'message' => 'Informe a data de validade do link.']));
}

$mapeamento = json_decode((string)($_POST['mapeamento'] ?? '[]'), true);
if (!is_array($mapeamento) || !count($mapeamento)) {
    exit(json_encode(['success' => false, 'message' => 'Nenhum arquivo mapeado neste lote.']));
}

$destDirPath = __DIR__ . '/../../docs/contratos_anexos';
if (!is_dir($destDirPath) && !@mkdir($destDirPath, 0775, true) && !is_dir($destDirPath)) {
    exit(json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar a pasta de destino.']));
}
$destDir = realpath($destDirPath);

$db   = new Database();
$conn = $db->getConnection();
if (!$conn) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão.']));
}

$stmtSel = $conn->prepare('SELECT id, cpf, nome_titular, arquivo_pdf, retido_ate FROM whatsapp_contratos WHERE id = ?');
$stmtUpd = $conn->prepare('UPDATE whatsapp_contratos SET arquivo_pdf = ?, link_exp_date = ? WHERE id = ?');

$importados = [];
$erros      = [];
$hoje       = date('Y-m-d');

foreach ($mapeamento as $item) {
    $campo = (string)($item['campo'] ?? '');
    $id    = (int)($item['id'] ?? 0);

    if ($campo === '' || $id <= 0 || empty($_FILES[$campo]) || $_FILES[$campo]['error'] !== UPLOAD_ERR_OK) {
        $erros[] = ['id' => $id, 'erro' => 'Arquivo ausente ou falha no upload.'];
        continue;
    }

    $ext = strtolower(pathinfo($_FILES[$campo]['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        $erros[] = ['id' => $id, 'erro' => 'Extensão inválida (' . $ext . ').'];
        continue;
    }

    $stmtSel->execute([$id]);
    $registro = $stmtSel->fetch(PDO::FETCH_ASSOC);
    if (!$registro) {
        $erros[] = ['id' => $id, 'erro' => 'Registro não encontrado.'];
        continue;
    }
    if (trim((string)$registro['cpf']) === '') {
        $erros[] = ['id' => $id, 'erro' => 'Registro sem CPF cadastrado.'];
        continue;
    }
    if (!empty($registro['retido_ate']) && $registro['retido_ate'] >= $hoje) {
        $erros[] = ['id' => $id, 'nome' => $registro['nome_titular'], 'erro' => 'Contrato retido até ' . $registro['retido_ate'] . '.'];
        continue;
    }

    $safeName = preg_replace('/[^a-zA-Z0-9._\-]/', '_', basename($_FILES[$campo]['name']));
    $destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;
    if (file_exists($destPath)) {
        $safeName = pathinfo($safeName, PATHINFO_FILENAME) . '_' . time() . '_' . $id . '.pdf';
        $destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;
    }

    if (!move_uploaded_file($_FILES[$campo]['tmp_name'], $destPath)) {
        $erros[] = ['id' => $id, 'nome' => $registro['nome_titular'], 'erro' => 'Falha ao salvar o arquivo.'];
        continue;
    }

    $caminhoDb = 'contratos_anexos/' . $safeName;
    $stmtUpd->execute([$caminhoDb, $dataValidade, $id]);

    $importados[] = [
        'id'          => $id,
        'nome'        => $registro['nome_titular'],
        'arquivo'     => $safeName,
        'substituido' => $registro['arquivo_pdf'] !== '',
    ];
}

echo json_encode([
    'success'    => true,
    'importados' => $importados,
    'erros'      => $erros,
], JSON_UNESCAPED_UNICODE);
