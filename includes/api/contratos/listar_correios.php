<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/CorreiosMeta.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$input = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = (string) file_get_contents('php://input');
    $input = json_decode($raw, true) ?: [];
} else {
    $input = $_GET;
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão com o banco.']));
}

// Lista de arquivos físicos (para o seletor)
$dir = realpath(__DIR__ . '/../../correios');
$arquivos = [];
if ($dir && is_dir($dir)) {
    $arquivos = array_values(array_filter(scandir($dir) ?: [], fn($f) => substr(strtolower($f), -4) === '.txt'));
}

$arquivoParam = basename((string)($input['arquivo'] ?? ''));
if ($arquivoParam !== '' && in_array($arquivoParam, $arquivos, true)) {
    $arquivo = $arquivoParam;
} else {
    $arquivo = $arquivos[0] ?? '';
}

$meta = $arquivo !== '' ? CorreiosMeta::ler($arquivo) : ['modelo' => ''];
$modeloPadrao = $meta['modelo'] ?? '';

$page  = max(1, (int)($input['page'] ?? 1));
$limit = 50;
$busca = trim((string)($input['busca'] ?? ''));
$filtroModelo = trim((string)($input['modelo'] ?? ''));
$filtroGerado = trim((string)($input['gerado'] ?? ''));
$onlyLinhas = !empty($input['only_linhas']);
$linhasSelecionadas = isset($input['linhas']) && is_array($input['linhas']) ? array_map('intval', $input['linhas']) : [];

// Constrói WHERE
$where = ['nome_arquivo = ?'];
$params = [$arquivo];

if ($busca !== '') {
    $where[] = "(nome LIKE ? OR numero_contrato LIKE ? OR numero_documento LIKE ? OR municipio LIKE ? OR uf LIKE ?)";
    $like = '%' . $busca . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($filtroModelo !== '') {
    $where[] = "modelo = ?";
    $params[] = $filtroModelo;
}
if ($filtroGerado === 'sim') {
    $where[] = "boleto_gerado = 1";
} elseif ($filtroGerado === 'nao') {
    $where[] = "boleto_gerado = 0";
}
if ($linhasSelecionadas) {
    $placeholders = implode(',', array_fill(0, count($linhasSelecionadas), '?'));
    $where[] = "linha_arquivo IN ($placeholders)";
    $params = array_merge($params, $linhasSelecionadas);
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

if ($onlyLinhas) {
    $stmt = $conn->prepare("SELECT linha_arquivo FROM correios_registros $whereSql");
    $stmt->execute($params);
    $linhas = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    exit(json_encode(['success' => true, 'total' => count($linhas), 'linhas' => $linhas]));
}

// Total e estatísticas
$stmtTotal = $conn->prepare("SELECT COUNT(*) FROM correios_registros $whereSql");
$stmtTotal->execute($params);
$total = (int) $stmtTotal->fetchColumn();

$stats = [
    'total' => $total,
    'gerados' => 0,
    'pendentes' => 0,
];
$stmtStats = $conn->prepare("SELECT boleto_gerado, COUNT(*) AS qtd FROM correios_registros WHERE nome_arquivo = ? GROUP BY boleto_gerado");
$stmtStats->execute([$arquivo]);
foreach ($stmtStats->fetchAll() as $row) {
    if ((int)$row['boleto_gerado'] === 1) {
        $stats['gerados'] = (int)$row['qtd'];
    } else {
        $stats['pendentes'] = (int)$row['qtd'];
    }
}

// Página
$offset = ($page - 1) * $limit;
$orderBy = "ORDER BY id ASC LIMIT $limit OFFSET $offset";
$stmt = $conn->prepare("SELECT * FROM correios_registros $whereSql $orderBy");
$stmt->execute($params);
$registros = $stmt->fetchAll();


foreach ($registros as &$r) {
    $r['_linha'] = (int) $r['linha_arquivo'];
    $r['modelo'] = $r['modelo'] ?: $modeloPadrao;
    $r['campos_raw'] = json_decode($r['campos_json'] ?? '[]', true) ?: [];
    foreach ($r['campos_raw'] as $idx => $valor) {
        $r['campo_' . $idx] = $valor;
    }
}
unset($r);

// Templates de e-mail disponíveis
$templates = [];
try {
    $tplStmt = $conn->query("SELECT id, nome, assunto, canal FROM contratos_email_template ORDER BY nome ASC");
    $templates = $tplStmt->fetchAll();
} catch (Throwable $e) {
    $templates = [];
}

echo json_encode([
    'success'       => true,
    'arquivos'      => $arquivos,
    'arquivo'       => $arquivo,
    'modelo'        => $modeloPadrao,
    'modelo_padrao' => $modeloPadrao,
    'total'         => $total,
    'stats'         => $stats,
    'page'          => $page,
    'pages'         => (int)ceil($total / $limit),
    'templates'     => $templates,
    'registros'     => $registros,
], JSON_UNESCAPED_UNICODE);
