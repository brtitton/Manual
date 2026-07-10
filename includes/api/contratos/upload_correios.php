<?php
/**
 * upload_correios.php — Recebe o arquivo de serviço "e-Carta" dos Correios
 * (.txt, pipe-delimited), salva em includes/correios/ e importa todos os
 * registros para a tabela correios_registros.
 *
 * Também permite, via JSON, definir o modelo padrão de um arquivo já salvo.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/CorreiosMeta.php';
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

$input = [];
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw = (string) file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];
} else {
    $input = $_POST;
}

$csrfToken = $input['csrf_token'] ?? '';
if ($csrfToken !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

$acao = $input['acao'] ?? '';
if ($acao === 'definir_modelo_padrao') {
    $arquivo = trim((string)($input['arquivo'] ?? ''));
    $modelo  = trim((string)($input['modelo_padrao'] ?? ''));
    if ($arquivo === '') {
        echo json_encode(['success' => false, 'message' => 'Arquivo não informado.']);
        exit;
    }
    $safeName = basename($arquivo);
    $destDirPath = __DIR__ . '/../../correios';
    $destPath = $destDirPath . '/' . $safeName;
    if (!is_file($destPath)) {
        echo json_encode(['success' => false, 'message' => 'Arquivo não encontrado.']);
        exit;
    }

    $meta = CorreiosMeta::ler($safeName);
    $meta['modelo'] = $modelo;
    CorreiosMeta::salvar($safeName, $meta);

    echo json_encode(['success' => true, 'message' => 'Modelo padrão salvo.', 'modelo' => $modelo]);
    exit;
}

// Upload de arquivo
if (empty($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Nenhum arquivo ou erro no upload.']);
    exit;
}

$ext = strtolower(pathinfo($_FILES['arquivo']['name'], PATHINFO_EXTENSION));
if ($ext !== 'txt') {
    echo json_encode(['success' => false, 'message' => 'Extensão não permitida. Use um arquivo .txt.']);
    exit;
}

$mimeReal = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['arquivo']['tmp_name']);
if (!in_array($mimeReal, ['text/plain', 'text/csv'], true)) {
    echo json_encode(['success' => false, 'message' => "Conteúdo do arquivo não parece ser texto puro (detectado: $mimeReal)."]);
    exit;
}

$destDirPath = __DIR__ . '/../../correios';
if (!is_dir($destDirPath) && !@mkdir($destDirPath, 0775, true) && !is_dir($destDirPath)) {
    echo json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar a pasta de destino.']);
    exit;
}
$destDir = realpath($destDirPath);

$safeName = preg_replace('/[^a-zA-Z0-9._\-]/', '_', basename($_FILES['arquivo']['name']));
$destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;

if (file_exists($destPath)) {
    $safeName = pathinfo($safeName, PATHINFO_FILENAME) . '_' . time() . '.txt';
    $destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;
}

if (!move_uploaded_file($_FILES['arquivo']['tmp_name'], $destPath)) {
    echo json_encode(['success' => false, 'message' => 'Falha ao salvar o arquivo.']);
    exit;
}

// Modelo padrão informado no upload
$modeloPadrao = trim((string)($input['modelo_padrao'] ?? ''));
if ($modeloPadrao !== '') {
    CorreiosMeta::salvar($safeName, ['modelo' => $modeloPadrao]);
}

// Importa registros para o banco
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/CorreiosServicoParser.php';

$db = new Database();
$conn = $db->getConnection();
$importados = 0;
if ($conn) {
    $registros = CorreiosServicoParser::listarTodos($destPath);

    $sql = "INSERT INTO correios_registros (
        nome_arquivo, linha_arquivo,
        nome, endereco, bairro, municipio, uf, cep, prt,
        enc_mensal, dif_prestacao, fgts_sub, acres_abat, onus_atraso,
        mes_ano_referencia, vencimento, total_a_pagar,
        numero_documento, numero_contrato, linha_digitavel,
        campos_json, modelo
    ) VALUES (
        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
    )
    ON DUPLICATE KEY UPDATE
        nome = VALUES(nome), endereco = VALUES(endereco), bairro = VALUES(bairro),
        municipio = VALUES(municipio), uf = VALUES(uf), cep = VALUES(cep), prt = VALUES(prt),
        enc_mensal = VALUES(enc_mensal), dif_prestacao = VALUES(dif_prestacao),
        fgts_sub = VALUES(fgts_sub), acres_abat = VALUES(acres_abat), onus_atraso = VALUES(onus_atraso),
        mes_ano_referencia = VALUES(mes_ano_referencia), vencimento = VALUES(vencimento),
        total_a_pagar = VALUES(total_a_pagar), numero_documento = VALUES(numero_documento),
        numero_contrato = VALUES(numero_contrato), linha_digitavel = VALUES(linha_digitavel),
        campos_json = VALUES(campos_json), modelo = VALUES(modelo)";

    $stmt = $conn->prepare($sql);

    foreach ($registros as $i => $r) {
        $valores = [
            $safeName,
            $i,
            $r['nome'] ?? '',
            $r['endereco'] ?? '',
            $r['bairro'] ?? '',
            $r['municipio'] ?? '',
            $r['uf'] ?? '',
            $r['cep'] ?? '',
            $r['prt'] ?? '',
            is_numeric($r['enc_mensal'] ?? '') ? (float) $r['enc_mensal'] : null,
            is_numeric($r['dif_prestacao'] ?? '') ? (float) $r['dif_prestacao'] : null,
            is_numeric($r['fgts_sub'] ?? '') ? (float) $r['fgts_sub'] : null,
            is_numeric($r['acres_abat'] ?? '') ? (float) $r['acres_abat'] : null,
            is_numeric($r['onus_atraso'] ?? '') ? (float) $r['onus_atraso'] : null,
            $r['mes_ano_referencia'] ?? '',
            $r['vencimento'] ?? '',
            is_numeric($r['total_a_pagar'] ?? '') ? (float) $r['total_a_pagar'] : null,
            $r['numero_documento'] ?? '',
            $r['numero_contrato'] ?? '',
            $r['linha_digitavel'] ?? '',
            json_encode($r['campos_raw'] ?? [], JSON_UNESCAPED_UNICODE),
            $modeloPadrao,
        ];
        $stmt->execute($valores);
        $importados++;
    }
}

echo json_encode([
    'success'    => true,
    'message'    => "Arquivo enviado com sucesso. {$importados} registro(s) importado(s).",
    'name'       => $safeName,
    'size'       => filesize($destPath),
    'modelo'     => $modeloPadrao,
    'importados' => $importados,
]);
