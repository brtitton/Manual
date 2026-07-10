<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'message' => 'Método não permitido.']));
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Token inválido.']));
}

if (empty($_FILES['planilha_cpf']) || $_FILES['planilha_cpf']['error'] !== UPLOAD_ERR_OK) {
    exit(json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado ou erro no upload.']));
}

$ext = strtolower(pathinfo($_FILES['planilha_cpf']['name'], PATHINFO_EXTENSION));
if ($ext !== 'xlsx') {
    exit(json_encode(['success' => false, 'message' => 'Apenas arquivos .xlsx são aceitos.']));
}

require_once __DIR__ . '/../../../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

try {
    $spreadsheet = IOFactory::load($_FILES['planilha_cpf']['tmp_name']);
    $sheet = $spreadsheet->getActiveSheet();
    $rows  = $sheet->toArray(null, true, true, false);
} catch (Throwable $e) {
    exit(json_encode(['success' => false, 'message' =>
        'Não foi possível ler a planilha. Confirme que é um .xlsx no padrão de CPFs '
        . '(colunas CODEMP, REGIAO, NUCLEO, CONTRATO, DATU_CGC_CPF, STATUS). Use "Ver planilha padrão" no modal. '
        . 'Detalhe técnico: ' . $e->getMessage()]));
}

if (count($rows) < 2 || count(array_values($rows[0] ?? [])) < 5) {
    exit(json_encode(['success' => false, 'message' =>
        'A planilha não parece estar no padrão esperado. São esperadas as colunas: '
        . 'CODEMP, REGIAO, NUCLEO, CONTRATO, DATU_CGC_CPF, STATUS (STATUS opcional) — cabeçalho na 1ª linha e dados a partir da 2ª. '
        . 'Baixe o modelo no botão "Baixar modelo .xlsx".']));
}

require_once __DIR__ . '/../../config/database.php';
$db   = new Database();
$conn = $db->getConnection();

// Converte célula para string evitando notação científica quando o Excel
// armazenou CODEMP/REGIAO/NUCLEO/CONTRATO/CPF como número em vez de texto.
function cellStr($v): string {
    if (is_float($v)) {
        if (abs($v - round($v)) < 1e-9 && abs($v) < 1e15) return number_format($v, 0, '', '');
        return rtrim(rtrim(sprintf('%.10f', $v), '0'), '.');
    }
    return trim((string)$v);
}

// Normaliza um valor numérico: remove pontuação e zeros à esquerda
function normNum(string $v): string {
    return ltrim(preg_replace('/[.\-\s]/', '', trim($v)), '0') ?: '0';
}

// Monta lookup com chave composta: "CODEMP|REGIAO|NUCLEO|CONTRATO" (todos sem zeros)
// Ex: "002.006.0033.000000008-2" → partes: 002, 006, 0033, 000000008-2
//     → chave "2|6|33|82"
// Excel entrega CODEMP=2, REGIAO=6, NUCLEO=33, CONTRATO=82 → mesmo "2|6|33|82" ✓
$lookup = [];
$stmt = $conn->query("SELECT id, numero_contrato FROM whatsapp_contratos WHERE numero_contrato != ''");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $parts = explode('.', $row['numero_contrato']);
    if (count($parts) < 4) continue;
    [$p1, $p2, $p3, $p4] = $parts;
    $key = normNum($p1) . '|' . normNum($p2) . '|' . normNum($p3) . '|' . normNum($p4);
    $lookup[$key] = (int)$row['id'];
}

const CPF_MAX    = 20; // whatsapp_contratos.cpf VARCHAR(20)
const STATUS_MAX = 60; // whatsapp_contratos.status_contrato VARCHAR(60)

$atualizados     = 0;
$nao_encontrados = [];
$erros           = [];

foreach ($rows as $rowIndex => $row) {
    if ($rowIndex === 0) continue; // cabeçalho
    $excelLinha = $rowIndex + 1;

    $cols = array_values($row);
    // colunas: CODEMP(0) REGIAO(1) NUCLEO(2) CONTRATO(3) DATU_CGC_CPF(4) STATUS(5, opcional)
    $codemp   = cellStr($cols[0] ?? '');
    $regiao   = cellStr($cols[1] ?? '');
    $nucleo   = cellStr($cols[2] ?? '');
    $contrato = cellStr($cols[3] ?? '');
    $cpf      = cellStr($cols[4] ?? '');
    $status   = cellStr($cols[5] ?? '');

    if ($contrato === '' && $cpf === '' && $status === '') continue; // linha em branco

    if (mb_strlen($cpf) > CPF_MAX) {
        $erros[] = "Linha $excelLinha: CPF excede " . CPF_MAX . " caracteres (" . mb_strlen($cpf) . " informados: \"$cpf\").";
        continue;
    }
    if (mb_strlen($status) > STATUS_MAX) {
        $erros[] = "Linha $excelLinha: STATUS excede " . STATUS_MAX . " caracteres (" . mb_strlen($status) . " informados: \"$status\").";
        continue;
    }

    $key = normNum($codemp) . '|' . normNum($regiao) . '|' . normNum($nucleo) . '|' . normNum($contrato);
    $id  = $lookup[$key] ?? null;

    if (!$id) {
        $nao_encontrados[] = "Linha $excelLinha: $codemp|$regiao|$nucleo|$contrato (contrato não encontrado)";
        continue;
    }

    // Atualiza apenas os campos informados (não sobrescreve com vazio).
    $sets = [];
    $vals = [];
    if ($cpf !== '')    { $sets[] = 'cpf = ?';             $vals[] = $cpf; }
    if ($status !== '') { $sets[] = 'status_contrato = ?'; $vals[] = $status; }
    if (empty($sets)) continue; // nada a gravar nesta linha

    try {
        $vals[] = $id;
        $conn->prepare("UPDATE whatsapp_contratos SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
        $atualizados++;
    } catch (Throwable $e) {
        $erros[] = "Linha $excelLinha: erro ao gravar — " . $e->getMessage();
    }
}

exit(json_encode([
    'success'         => true,
    'atualizados'     => $atualizados,
    'nao_encontrados' => $nao_encontrados,
    'erros'           => $erros,
], JSON_UNESCAPED_UNICODE));
