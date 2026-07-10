<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
$db   = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

// Aceita filtro por IDs selecionados via POST (lista longa não cabe em GET)
$in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true) ?? [];
}
function req_val(string $k, array $in, $def = '') {
    return $in[$k] ?? $_GET[$k] ?? $def;
}

$page   = max(1, (int)req_val('page', $in, 1));
$limit  = 50;
$offset = ($page - 1) * $limit;

$where  = [];
$params = [];

$busca  = trim((string)req_val('busca', $in, ''));
$nivel  = trim((string)req_val('nivel', $in, ''));
$ativo  = trim((string)req_val('ativo', $in, ''));
$setor  = trim((string)req_val('setor', $in, ''));

$selIds = $in['ids'] ?? [];
if (is_array($selIds) && !empty($selIds)) {
    $selIds = array_values(array_filter(array_map('intval', $selIds), fn($v) => $v > 0));
}
if (is_array($selIds) && !empty($selIds)) {
    $ph      = implode(',', array_fill(0, count($selIds), '?'));
    $where[] = "id IN ($ph)";
    array_push($params, ...$selIds);
}

if ($busca !== '') {
    $where[] = '(nome LIKE ? OR cpf LIKE ? OR matricula LIKE ? OR email LIKE ? OR email_particular LIKE ? OR usuario LIKE ?)';
    $like    = '%' . $busca . '%';
    for ($i = 0; $i < 6; $i++) $params[] = $like;
}
if (in_array($nivel, ['admin', 'tecnico', 'usuario', 'dev'], true)) {
    $where[]  = 'nivel = ?';
    $params[] = $nivel;
}
if ($ativo === 'sim') {
    $where[] = 'ativo = 1';
} elseif ($ativo === 'nao') {
    $where[] = 'ativo = 0';
}
if ($setor !== '') {
    $where[]  = 'setor = ?';
    $params[] = $setor;
}

$whereStr = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Modo "selecionar todos do filtro" — só os IDs de toda a base filtrada.
if ((int)req_val('only_ids', $in, 0) === 1) {
    $stmtIds = $conn->prepare("SELECT id FROM usuarios $whereStr");
    $stmtIds->execute($params);
    $ids = array_map('intval', $stmtIds->fetchAll(PDO::FETCH_COLUMN));
    echo json_encode(['success' => true, 'ids' => $ids, 'total' => count($ids)]);
    exit;
}

$stmtCount = $conn->prepare("SELECT COUNT(*) FROM usuarios $whereStr");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();

$stmtRows = $conn->prepare(
    "SELECT id, nome, cpf, matricula, email, email_particular, telefone, telefone_particular, cargo, setor, nivel, ativo
     FROM usuarios $whereStr ORDER BY nome ASC LIMIT $limit OFFSET $offset"
);
$stmtRows->execute($params);
$rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'success' => true,
    'rows'    => $rows,
    'total'   => $total,
    'page'    => $page,
    'pages'   => max(1, (int)ceil($total / $limit)),
]);
