<?php
/**
 * vincular_pdf_auto.php — Vincula em lote os PDFs de contratos_pdf_import/ aos
 * contratos correspondentes (por N° Contrato ou CPF no nome do arquivo).
 *
 * A validade do link (link_exp_date) é OBRIGATÓRIA — nunca fica nula. O admin
 * informa UMA data de validade que é aplicada a TODOS os PDFs vinculados nesta
 * execução (ex.: data limite até quando os boletos deste lote podem ser pagos).
 *
 * Fluxo:
 *   1. Lê os PDFs de contratos_pdf_import/.
 *   2. Vincula ao contrato/CPF correspondente.
 *   3. Copia o arquivo para contratos_anexos/ (destino ativo do sistema).
 *   4. Se já existir um arquivo com mesmo nome em contratos_anexos/ e o
 *      conteúdo for diferente, renomeia o novo com sufixo _YYYY-MM, preservando
 *      o histórico (útil para boletos mensais com mesmo nome).
 *   5. Move o arquivo original da fila para contratos_processados/, mantendo
 *      contratos_pdf_import/ limpo e guardando o histórico de importação.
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

// Data de validade é sempre obrigatória — aplicada a todos os PDFs deste lote.
$dataValidade = trim((string)($body['data_validade'] ?? ''));
if ($dataValidade === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataValidade)) {
    exit(json_encode(['success' => false, 'message' => 'Informe a data de validade dos links deste lote (obrigatório).']));
}

$importDirPath = __DIR__ . '/../../docs/contratos_pdf_import';
if (!is_dir($importDirPath) && !@mkdir($importDirPath, 0775, true) && !is_dir($importDirPath)) {
    exit(json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar a pasta de importação.']));
}
$destDirPath = __DIR__ . '/../../docs/contratos_anexos';
if (!is_dir($destDirPath) && !@mkdir($destDirPath, 0775, true) && !is_dir($destDirPath)) {
    exit(json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar a pasta de destino.']));
}
$processedDirPath = __DIR__ . '/../../docs/contratos_processados';
if (!is_dir($processedDirPath) && !@mkdir($processedDirPath, 0775, true) && !is_dir($processedDirPath)) {
    exit(json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar a pasta de processados.']));
}
$importDir    = realpath($importDirPath);
$destDir      = realpath($destDirPath);
$processedDir = realpath($processedDirPath);

// Normaliza número de contrato: remove ., - e espaços
function normalizar_num(string $s): string {
    return preg_replace('/[.\-\s]/', '', trim($s));
}

// Carrega todos os contratos com número de contrato definido — exclui
// retidos (já enviados nesta janela, boleto ainda válido): não sobrescreve
// o PDF/validade de um contrato que está aguardando o link expirar.
$db   = new Database();
$pdo  = $db->getConnection();
$hoje = date('Y-m-d');
$stmt = $pdo->prepare("SELECT id, numero_contrato FROM whatsapp_contratos WHERE numero_contrato IS NOT NULL AND numero_contrato != '' AND (retido_ate IS NULL OR retido_ate < ?)");
$stmt->execute([$hoje]);
$contratos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Monta lookup por N° Contrato: normalizado => id
$lookup = [];
foreach ($contratos as $c) {
    $key = normalizar_num($c['numero_contrato']);
    if ($key !== '') {
        $lookup[$key] = (int)$c['id'];
    }
}

// Monta lookup por CPF (para Boleto_X_XXXXXXXXXXXXXX.pdf)
// CPF no banco: 11 dígitos. No filename: 14 dígitos = lpad(cpf, 14, '0'). Extração: substr($cpf14, 3)
$cpfLookup = [];
$stmtCpf = $pdo->prepare("SELECT id, cpf FROM whatsapp_contratos WHERE cpf IS NOT NULL AND cpf != '' AND (retido_ate IS NULL OR retido_ate < ?)");
$stmtCpf->execute([$hoje]);
foreach ($stmtCpf->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $cpf = preg_replace('/\D/', '', $row['cpf']);
    if ($cpf !== '') $cpfLookup[$cpf] = (int)$row['id'];
}

// Escaneia PDFs na pasta de importação
$pdfs = array_filter(
    glob($importDir . DIRECTORY_SEPARATOR . '*.pdf') ?: [],
    'is_file'
);

$vinculados      = [];
$nao_encontrados = [];
$erros           = [];

$stmtUpdate = $pdo->prepare(
    "UPDATE whatsapp_contratos SET arquivo_pdf = ?, link_exp_date = ? WHERE id = ?"
);

foreach ($pdfs as $srcPath) {
    $filename   = basename($srcPath);
    $semExt     = pathinfo($filename, PATHINFO_FILENAME);

    // Boleto_X_XXXXXXXXXXXXXX.pdf → extrai CPF (14 dígitos → substr(3) = 11 dígitos)
    if (preg_match('/^Boleto_\d+_(\d{14})$/', $semExt, $m)) {
        $cpf = substr($m[1], 3);
        if (!isset($cpfLookup[$cpf])) {
            $nao_encontrados[] = $filename;
            continue;
        }
        $contratoId = $cpfLookup[$cpf];
    } else {
        $chaveArq = normalizar_num($semExt);
        if (!isset($lookup[$chaveArq])) {
            $nao_encontrados[] = $filename;
            continue;
        }
        $contratoId = $lookup[$chaveArq];
    }

    // Se já existe boleto com mesmo nome em anexos e o conteúdo mudou,
    // preserva o histórico renomeando o novo arquivo com o mês atual.
    $finalFilename = $filename;
    $destPath      = $destDir . DIRECTORY_SEPARATOR . $finalFilename;
    if (is_file($destPath)) {
        $sameSize = filesize($srcPath) === filesize($destPath);
        $sameHash = $sameSize && md5_file($srcPath) === md5_file($destPath);
        if (!$sameHash) {
            $info        = pathinfo($filename);
            $finalFilename = $info['filename'] . '_' . date('Y-m') . '.' . $info['extension'];
            $destPath      = $destDir . DIRECTORY_SEPARATOR . $finalFilename;
        }
    }

    if (!copy($srcPath, $destPath)) {
        $erros[] = ['arquivo' => $filename, 'erro' => 'Falha ao copiar arquivo.'];
        continue;
    }

    // Move o arquivo original da fila de importação para a pasta de processados,
    // mantendo a fila limpa e preservando o histórico de tudo que entrou.
    // Se o nome já existir em processados, adiciona timestamp para não perder
    // versões anteriores (boletos mensais com mesmo nome).
    $processedFilename = $filename;
    $processedPath     = $processedDir . DIRECTORY_SEPARATOR . $processedFilename;
    if (is_file($processedPath)) {
        $info            = pathinfo($filename);
        $processedFilename = $info['filename'] . '_' . date('Y-m-d_H-i-s') . '.' . $info['extension'];
        $processedPath     = $processedDir . DIRECTORY_SEPARATOR . $processedFilename;
    }
    if (!rename($srcPath, $processedPath)) {
        $erros[] = ['arquivo' => $filename, 'erro' => 'Falha ao mover arquivo da fila para processados.'];
        continue;
    }

    // Caminho relativo salvo no banco (sem barra inicial)
    $caminhoDb = 'contratos_anexos/' . $finalFilename;
    $stmtUpdate->execute([$caminhoDb, $dataValidade, $contratoId]);

    $vinculados[] = ['arquivo' => $finalFilename, 'contrato_id' => $contratoId, 'validade' => $dataValidade];
}

echo json_encode([
    'success'         => true,
    'total_pdfs'      => count($pdfs),
    'data_validade'   => $dataValidade,
    'vinculados'      => $vinculados,
    'nao_encontrados' => $nao_encontrados,
    'erros'           => $erros,
], JSON_UNESCAPED_UNICODE);
