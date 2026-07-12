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
require_once __DIR__ . '/_boleto_link.php';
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

$busca         = trim((string)req_val('busca', $in, ''));
$status        = trim((string)req_val('status', $in, ''));
$tipoProtocolo = trim((string)req_val('tipo_protocolo', $in, ''));
$filtroAvancado = req_val('filtro_avancado', $in, []);
if (empty($filtroAvancado) || !is_array($filtroAvancado)) {
    $filtroAvancado = [
        'campo'    => trim((string)req_val('fa_campo', $in, '')),
        'condicao' => trim((string)req_val('fa_condicao', $in, '')),
        'valor'    => trim((string)req_val('fa_valor', $in, '')),
    ];
}
$temBoleto     = trim((string)req_val('tem_boleto', $in, ''));
$canal         = trim((string)req_val('canal', $in, ''));
$retencao      = trim((string)req_val('retencao', $in, ''));

// Somente registros selecionados (lista de IDs vinda do front)
$selIds = $in['ids'] ?? [];
if (is_array($selIds) && !empty($selIds)) {
    $selIds = array_values(array_filter(array_map('intval', $selIds), fn($v) => $v > 0));
}
if (is_array($selIds) && !empty($selIds)) {
    $ph       = implode(',', array_fill(0, count($selIds), '?'));
    $where[]  = "id IN ($ph)";
    array_push($params, ...$selIds);
}

if ($busca !== '') {
    $where[]  = '(nome_titular LIKE ? OR protocolo LIKE ? OR numero_contrato LIKE ? OR email LIKE ? OR email_2 LIKE ?)';
    $like     = '%' . $busca . '%';
    for ($i = 0; $i < 5; $i++) $params[] = $like;
}
if (in_array($status, ['pendente', 'enviado', 'erro'], true)) {
    $where[]  = 'status_email = ?';
    $params[] = $status;
}

if ($tipoProtocolo === '0015') {
    $where[] = 'protocolo LIKE ?';
    $params[] = '0015-%';
} elseif ($tipoProtocolo === 'fiducial') {
    $where[] = 'protocolo LIKE ?';
    $params[] = 'Fiducial%';
} elseif ($tipoProtocolo === 'outros') {
    $where[] = "protocolo NOT LIKE ? AND protocolo NOT LIKE ?";
    $params[] = '0015-%';
    $params[] = 'Fiducial%';
}

// Filtros avançados — múltiplos critérios combinados com AND (whitelist).
$camposPermitidos = [
    'numero_contrato' => 'numero_contrato',
    'protocolo'       => 'protocolo',
    'nome_titular'    => 'nome_titular',
    'cpf'             => 'cpf',
    'email'           => 'email',
    'autorizacao'     => 'autorizacao',
    'status_email'    => 'status_email',
    'meio_envio'      => 'meio_envio',
];
$condicoesPermitidas = ['comeca_com', 'nao_comeca_com', 'contem', 'nao_contem', 'igual', 'diferente', 'vazio', 'nao_vazio'];

// Aceita lista de critérios (filtros_avancados: array OU string JSON) e, por
// compatibilidade, o critério único legado (filtro_avancado / fa_*).
$criterios = req_val('filtros_avancados', $in, null);
if (is_string($criterios)) {
    $criterios = json_decode($criterios, true);
}
if (!is_array($criterios) || empty($criterios)) {
    $criterios = [[
        'campo'    => $filtroAvancado['campo'] ?? '',
        'condicao' => $filtroAvancado['condicao'] ?? '',
        'valor'    => $filtroAvancado['valor'] ?? '',
    ]];
}

foreach ($criterios as $crit) {
    if (!is_array($crit)) continue;
    $cCampo    = $camposPermitidos[$crit['campo'] ?? ''] ?? '';
    $cCondicao = in_array($crit['condicao'] ?? '', $condicoesPermitidas, true) ? $crit['condicao'] : '';
    $cValor    = trim((string)($crit['valor'] ?? ''));
    if ($cCampo === '' || $cCondicao === '') continue;

    // Condições sem valor
    if ($cCondicao === 'vazio') {
        $where[] = "($cCampo IS NULL OR $cCampo = '')";
        continue;
    }
    if ($cCondicao === 'nao_vazio') {
        $where[] = "($cCampo IS NOT NULL AND $cCampo <> '')";
        continue;
    }

    if ($cValor === '') continue;
    // Suporta múltiplos valores separados por vírgula ou ponto-e-vírgula.
    $valores = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $cValor)), fn($v) => $v !== ''));
    if (empty($valores)) continue;

    $clausulas = [];
    $operadorLogico = 'OR';
    foreach ($valores as $v) {
        switch ($cCondicao) {
            case 'comeca_com':     $clausulas[] = "$cCampo LIKE ?";     $params[] = $v . '%'; break;
            case 'nao_comeca_com': $clausulas[] = "$cCampo NOT LIKE ?"; $params[] = $v . '%'; $operadorLogico = 'AND'; break;
            case 'contem':         $clausulas[] = "$cCampo LIKE ?";     $params[] = '%' . $v . '%'; break;
            case 'nao_contem':     $clausulas[] = "$cCampo NOT LIKE ?"; $params[] = '%' . $v . '%'; $operadorLogico = 'AND'; break;
            case 'igual':          $clausulas[] = "$cCampo = ?";        $params[] = $v; break;
            case 'diferente':      $clausulas[] = "$cCampo <> ?";       $params[] = $v; $operadorLogico = 'AND'; break;
        }
    }
    if (!empty($clausulas)) {
        $where[] = '(' . implode(" $operadorLogico ", $clausulas) . ')';
    }
}

if ($temBoleto === 'sim') {
    $where[] = "arquivo_pdf <> ''";
} elseif ($temBoleto === 'nao') {
    $where[] = "arquivo_pdf = ''";
}

if ($canal === 'whatsapp') {
    $where[] = 'via_whatsapp = 1';
} elseif ($canal === 'email') {
    $where[] = 'via_email = 1';
}

if ($retencao === 'retidos') {
    $where[] = "retido_ate IS NOT NULL AND retido_ate >= CURDATE()";
} elseif ($retencao === 'ativos') {
    $where[] = "(retido_ate IS NULL OR retido_ate < CURDATE())";
}

$whereStr = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Modo "selecionar todos do filtro" — retorna só os IDs de TODA a base que
// atende ao filtro atual (não pagina). Usado pelo checkbox de cabeçalho para
// marcar além da página exibida. Exclui os retidos (não entram no envio em
// massa), coerente com os checkboxes desabilitados na grade.
if ((int)req_val('only_ids', $in, 0) === 1) {
    $stmtIds = $conn->prepare(
        "SELECT id FROM whatsapp_contratos $whereStr"
        . ($whereStr ? ' AND ' : ' WHERE ')
        . "(retido_ate IS NULL OR retido_ate < CURDATE())"
    );
    $stmtIds->execute($params);
    $ids = array_map('intval', $stmtIds->fetchAll(PDO::FETCH_COLUMN));
    echo json_encode(['success' => true, 'ids' => $ids, 'total' => count($ids)]);
    exit;
}

$stmtCount = $conn->prepare("SELECT COUNT(*) FROM whatsapp_contratos $whereStr");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();

$stmtRows = $conn->prepare("SELECT * FROM whatsapp_contratos $whereStr ORDER BY id ASC LIMIT $limit OFFSET $offset");
$stmtRows->execute($params);
$rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

// Adiciona link_pdf assinado com expiração por linha (usa link_exp_date do contrato)
foreach ($rows as &$row) {
    $arq = $row['arquivo_pdf'] ?? '';
    if ($arq !== '') {
        $expTs            = boleto_parse_date($row['link_exp_date'] ?? '');
        $link             = boleto_gerar_link(basename($arq), $expTs);
        $row['link_pdf']  = $link['url'];
        $row['link_exp']  = $link['exp_label'];
    } else {
        $row['link_pdf'] = '';
        $row['link_exp'] = '';
    }
}
unset($row);

// Adiciona flag de e-mail confirmado (double opt-in) para cada registro.
$emailsConfirmados = [];
if ($rows) {
    $emails = array_values(array_unique(array_filter(array_map(function ($r) {
        return strtolower(trim($r['email'] ?? ''));
    }, $rows))));
    if ($emails) {
        $ph = implode(',', array_fill(0, count($emails), '?'));
        $stmtConf = $conn->prepare("SELECT LOWER(email) AS email FROM email_confirmados WHERE email IN ($ph)");
        $stmtConf->execute($emails);
        $emailsConfirmados = array_flip(array_map('strval', $stmtConf->fetchAll(PDO::FETCH_COLUMN)));
    }
}
foreach ($rows as &$row) {
    $emailKey = strtolower(trim($row['email'] ?? ''));
    $row['email_confirmado'] = isset($emailsConfirmados[$emailKey]) ? 1 : 0;
}
unset($row);

$stmtStats = $conn->query("SELECT status_email, COUNT(*) as n FROM whatsapp_contratos GROUP BY status_email");
$stats = ['pendente' => 0, 'enviado' => 0, 'erro' => 0, 'total' => 0];
foreach ($stmtStats->fetchAll(PDO::FETCH_ASSOC) as $s) {
    $stats[$s['status_email']] = (int)$s['n'];
    $stats['total'] += (int)$s['n'];
}

// Último snapshot restaurado (exibido na grid como referência).
require_once __DIR__ . '/../../classes/AppSettings.php';
$lastSnapshot   = (string)AppSettings::get($conn, 'wc_last_snapshot', '');
$lastSnapshotAt = (string)AppSettings::get($conn, 'wc_last_snapshot_at', '');

echo json_encode([
    'success'          => true,
    'rows'             => $rows,
    'total'            => $total,
    'page'             => $page,
    'pages'            => (int)ceil($total / $limit),
    'stats'            => $stats,
    'last_snapshot'    => $lastSnapshot,
    'last_snapshot_at' => $lastSnapshotAt,
]);
