<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) { http_response_code(403); exit(json_encode(['success' => false, 'message' => 'Acesso negado.'])); }

// Escopo "marcados"/"desmarcados" manda a lista de IDs via POST (não cabe em
// URL/GET com milhares de registros selecionados). "todos" (padrão) segue via
// GET, respeitando busca/status da tela — comportamento original preservado.
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$body   = $isPost ? (json_decode(file_get_contents('php://input'), true) ?? []) : [];
if ($isPost) {
    security_require_csrf_json($body['csrf_token'] ?? '');
}

$formato = strtolower(trim(($isPost ? ($body['formato'] ?? '') : ($_GET['formato'] ?? '')) ?: 'csv'));
if (!in_array($formato, ['csv', 'json', 'links'], true)) { http_response_code(400); exit('Formato inválido.'); }

$modo = strtolower(trim(($isPost ? ($body['modo'] ?? '') : ($_GET['modo'] ?? '')) ?: 'todos'));
if (!in_array($modo, ['todos', 'marcados', 'desmarcados', 'sem_cpf', 'sem_boleto', 'vinculo_quebrado'], true)) { http_response_code(400); exit('Escopo inválido.'); }

$busca  = trim($_GET['busca']  ?? '');
$status = trim($_GET['status'] ?? '');

$db     = new Database();
$pdo    = $db->getConnection();
$where  = ['1=1'];
$params = [];

if ($modo === 'marcados' || $modo === 'desmarcados') {
    // Escopo por seleção ignora busca/status — refere-se à base inteira,
    // igual ao padrão já usado em "Seleção avançada"/"Ver selecionados".
    $ids = array_values(array_filter(array_map('intval', $body['ids'] ?? []), fn($v) => $v > 0));
    if ($modo === 'marcados') {
        if (empty($ids)) { http_response_code(400); exit('Nenhum registro marcado para exportar.'); }
        $ph       = implode(',', array_fill(0, count($ids), '?'));
        $where[]  = "id IN ($ph)";
        array_push($params, ...$ids);
    } else { // desmarcados
        if (!empty($ids)) {
            $ph       = implode(',', array_fill(0, count($ids), '?'));
            $where[]  = "id NOT IN ($ph)";
            array_push($params, ...$ids);
        }
    }
} elseif ($modo === 'sem_cpf') {
    // Registros de check/validate — sem CPF preenchido.
    $where[] = "(cpf IS NULL OR TRIM(cpf) = '')";
} elseif ($modo === 'sem_boleto') {
    // Com CPF, mas sem boleto vinculado.
    $where[] = "cpf IS NOT NULL AND TRIM(cpf) <> '' AND (arquivo_pdf IS NULL OR TRIM(arquivo_pdf) = '')";
} elseif ($modo === 'vinculo_quebrado') {
    // arquivo_pdf preenchido mas o arquivo não existe no disco — o filtro
    // por filesystem é aplicado depois de buscar (não dá em SQL). Aqui só
    // restringe aos que têm arquivo_pdf.
    $where[] = "arquivo_pdf IS NOT NULL AND TRIM(arquivo_pdf) <> ''";
} else {
    if ($busca !== '') {
        $where[]  = '(nome_titular LIKE ? OR protocolo LIKE ? OR numero_contrato LIKE ? OR email LIKE ? OR whatsapp LIKE ?)';
        $like     = '%' . $busca . '%';
        $params   = array_merge($params, [$like, $like, $like, $like, $like]);
    }
    if ($status !== '') {
        $where[]  = 'status_email = ?';
        $params[] = $status;
    }
}

$sql  = 'SELECT protocolo, numero_contrato, cpf, nome_titular, autorizacao, via_whatsapp, via_email,
                whatsapp, telefone, telefone_1, telefone_2, telefone_3,
                email, email_2, arquivo_pdf, link_exp_date,
                status_email, data_envio_email, observacao, created_at
         FROM whatsapp_contratos WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Modo vínculo quebrado: mantém só os que apontam para arquivo inexistente no disco.
if ($modo === 'vinculo_quebrado') {
    $anexosDir = realpath(__DIR__ . '/../../docs/contratos_anexos');
    $rows = array_values(array_filter($rows, function ($row) use ($anexosDir) {
        $basename = basename(str_replace('\\', '/', (string)($row['arquivo_pdf'] ?? '')));
        return $basename === '' || !$anexosDir || !is_file($anexosDir . DIRECTORY_SEPARATOR . $basename);
    }));
}

$labels = [
    'protocolo'       => 'Protocolo',
    'numero_contrato' => 'N° Contrato',
    'cpf'             => 'CPF',
    'nome_titular'    => 'Nome do Titular',
    'autorizacao'     => 'Autorização',
    'via_whatsapp'    => 'Via WhatsApp',
    'via_email'       => 'Via E-mail',
    'whatsapp'        => 'WhatsApp',
    'telefone'        => 'Telefone',
    'telefone_1'      => 'Telefone 1',
    'telefone_2'      => 'Telefone 2',
    'telefone_3'      => 'Telefone 3',
    'email'           => 'E-mail',
    'email_2'         => 'E-mail 2',
    'arquivo_pdf'     => 'Arquivo PDF',
    'link_exp_date'   => 'Validade do Link',
    'status_email'    => 'Status',
    'data_envio_email'=> 'Data de Envio',
    'observacao'      => 'Observação',
    'created_at'      => 'Criado em',
];

if ($formato === 'links') {
    require_once __DIR__ . '/_boleto_link.php';
    $where[] = "(arquivo_pdf IS NOT NULL AND arquivo_pdf != '')";
    $sql  = 'SELECT protocolo, numero_contrato, cpf, nome_titular, whatsapp, arquivo_pdf, link_exp_date
             FROM whatsapp_contratos WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="links_wpp_' . date('Ymd_His') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fprintf($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Protocolo', 'N° Contrato', 'CPF', 'Nome', 'WhatsApp', 'Arquivo PDF', 'Link WhatsApp', 'Validade'], ';');
    foreach ($rows as $row) {
        $arquivo = basename($row['arquivo_pdf'] ?? '');
        $expTs   = boleto_parse_date($row['link_exp_date'] ?? '');
        $link    = $arquivo !== '' ? boleto_gerar_link($arquivo, $expTs) : ['url' => '', 'exp_label' => ''];
        fputcsv($out, [
            $row['protocolo'],
            $row['numero_contrato'],
            $row['cpf'],
            $row['nome_titular'],
            $row['whatsapp'],
            $arquivo,
            $link['url'],
            $link['exp_label'],
        ], ';');
    }
    fclose($out);
    exit;
}

if ($formato === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="contratos_' . date('Ymd_His') . '.json"');
    echo json_encode(['total' => count($rows), 'exportado_em' => date('d/m/Y H:i:s'), 'registros' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// CSV — UTF-8 BOM para compatibilidade com Excel
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="contratos_' . date('Ymd_His') . '.csv"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fprintf($out, "\xEF\xBB\xBF"); // BOM UTF-8
fputcsv($out, array_values($labels), ';');

foreach ($rows as $row) {
    $line = [];
    foreach (array_keys($labels) as $key) {
        $v = $row[$key] ?? '';
        if ($key === 'via_whatsapp' || $key === 'via_email') {
            $v = $v ? 'Sim' : 'Não';
        }
        $line[] = $v;
    }
    fputcsv($out, $line, ';');
}

fclose($out);
exit;
