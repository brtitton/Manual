<?php
/**
 * listar_pdf_index.php — lê o index.json já gerado (persistido em disco por
 * extrair_pdf_info.php) e retorna uma página de registros. Diferente do
 * retorno de extrair_pdf_info.php (que só devolve um preview de 3 itens),
 * este endpoint serve a listagem completa sem precisar reindexar.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$docsBase = realpath(__DIR__ . '/../../docs');
$diretorioParam = trim(str_replace('\\', '/', (string)($_GET['diretorio'] ?? '')), '/');
if ($diretorioParam === '') $diretorioParam = 'contratos_anexos';

$importDirPath  = $docsBase . '/' . $diretorioParam;
$importDirReal  = realpath($importDirPath);
if ($importDirReal && strpos($importDirReal, $docsBase) !== 0) $importDirReal = false;
$diretorioLabel = 'includes/docs/' . $diretorioParam . '/';

$indexPath = $importDirPath . DIRECTORY_SEPARATOR . 'index.json';
if (!$importDirReal || !is_file($indexPath)) {
    echo json_encode([
        'success'    => true,
        'diretorio'  => $diretorioLabel,
        'indexado_em' => null,
        'total'      => 0,
        'page'       => 1,
        'pages'      => 1,
        'registros'  => [],
    ]);
    exit;
}

$conteudo = json_decode(file_get_contents($indexPath), true);
$arquivos = is_array($conteudo['arquivos'] ?? null) ? $conteudo['arquivos'] : [];

$busca = trim((string)($_GET['busca'] ?? ''));
if ($busca !== '') {
    $needle = mb_strtolower($busca);
    $arquivos = array_values(array_filter($arquivos, function ($r) use ($needle) {
        $alvo = mb_strtolower(($r['nome_titular'] ?? '') . ' ' . ($r['contrato'] ?? '') . ' ' . ($r['arquivo'] ?? ''));
        return mb_strpos($alvo, $needle) !== false;
    }));
}

$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = 50;
$total = count($arquivos);
$pages = max(1, (int)ceil($total / $limit));
$page  = min($page, $pages);

$registros = array_slice($arquivos, ($page - 1) * $limit, $limit);

echo json_encode([
    'success'     => true,
    'diretorio'   => $diretorioLabel,
    'indexado_em' => $conteudo['indexado_em'] ?? null,
    'total'       => $total,
    'page'        => $page,
    'pages'       => $pages,
    'registros'   => $registros,
], JSON_UNESCAPED_UNICODE);
