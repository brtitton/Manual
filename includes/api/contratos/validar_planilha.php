<?php
/**
 * validar_planilha.php — Analisa a planilha de importação contra o schema da
 * tabela (colunas, tipos, tamanhos) SEM gravar nada no banco. Usado como
 * etapa "Analisando padrão…" antes de o usuário confirmar a importação real
 * em importar_planilha.php. Faz apenas SELECT (leitura) para calcular quantos
 * contratos serão atualizados vs. novos — nunca DELETE/INSERT/UPDATE.
 */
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

if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

if (empty($_FILES['planilha']) || $_FILES['planilha']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado ou erro no upload.']);
    exit;
}

$ext = strtolower(pathinfo($_FILES['planilha']['name'], PATHINFO_EXTENSION));
if ($ext !== 'xlsx') {
    echo json_encode(['success' => false, 'message' => 'Apenas arquivos .xlsx são aceitos.']);
    exit;
}

require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/_planilha_parser.php';

try {
    $rows = ce_carregar_planilha($_FILES['planilha']['tmp_name']);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' =>
        'Não foi possível ler a planilha. Confirme que é um .xlsx no padrão esperado '
        . '(cabeçalho na 1ª linha, dados a partir da 2ª). Clique em "Ver planilha padrão" abaixo do botão. '
        . 'Detalhe técnico: ' . $e->getMessage()]);
    exit;
}

$colMap = ce_mapear_colunas(array_values($rows[0] ?? []));

if ($erroEstrutura = ce_validar_estrutura($rows, $colMap)) {
    echo json_encode(['success' => false, 'message' => $erroEstrutura]);
    exit;
}

$res    = ce_validar_linhas($rows, $colMap);
$parsed = $res['parsed'];
$errors = $res['errors'];
$avisos = $res['avisos'];

if (empty($parsed) && empty($errors)) {
    echo json_encode(['success' => false, 'message' => 'Nenhuma linha com dados válidos foi encontrada na planilha.']);
    exit;
}

if (!empty($errors)) {
    $total = count($errors);
    echo json_encode([
        'success'        => false,
        'message'        => "A planilha tem $total campo(s) fora do padrão (ver detalhes). Nada foi importado.",
        'errors'         => array_slice($errors, 0, 50),
        'total_errors'   => $total,
        'preview'        => ce_preview_linhas($parsed, 3),
        'aviso_colunas'  => ce_detectar_desalinhamento($parsed),
        'cabecalho'      => ce_extrair_cabecalho($rows),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Planilha validada — calcula resumo comparando com a base atual (somente leitura)
require_once __DIR__ . '/../../config/database.php';
$db   = new Database();
$conn = $db->getConnection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão com o banco.']);
    exit;
}

$existentes = [];
$stmtSel = $conn->query("SELECT numero_contrato FROM whatsapp_contratos WHERE numero_contrato != ''");
foreach ($stmtSel->fetchAll(PDO::FETCH_COLUMN) as $nc) {
    $seg = substr($nc, (int)strrpos($nc, '.') + 1);
    $existentes[str_replace('-', '', $seg)] = true;
}

$atualizacoes = 0;
foreach ($parsed as $pRow) {
    $seg = substr($pRow['campos']['numero_contrato'], (int)strrpos($pRow['campos']['numero_contrato'], '.') + 1);
    if (isset($existentes[str_replace('-', '', $seg)])) $atualizacoes++;
}

$totalAtual = (int)$conn->query('SELECT COUNT(*) FROM whatsapp_contratos')->fetchColumn();

// Linhas com o mesmo protocolo+contrato dentro da própria planilha — a
// tabela tem unique key nessa dupla, então o usuário precisa escolher qual
// manter antes de confirmar a importação.
$duplicatas = ce_detectar_duplicatas_internas($parsed);

echo json_encode([
    'success'     => true,
    'message'     => 'Planilha validada com sucesso.',
    'resumo'      => [
        'total_linhas'    => count($parsed),
        'novos_contratos' => count($parsed) - $atualizacoes,
        'atualizacoes'    => $atualizacoes,
        'total_atual_base'=> $totalAtual,
    ],
    'avisos'      => $avisos,
    'duplicatas'  => $duplicatas,
], JSON_UNESCAPED_UNICODE);
