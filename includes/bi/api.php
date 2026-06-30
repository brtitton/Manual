<?php
require_once __DIR__ . '/bi_auth.php';

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/BIEngine.php';

try {

    $conn = bi_require_access();

    $tabela = isset($_GET['tabela']) ? $_GET['tabela'] : 'chamados';

    $data = BIEngine::extrair($conn, $tabela, $_GET);

    security_json([
        'success' => true,
        'total' => count($data),
        'data' => $data
    ]);

} catch (Throwable $e) {
    error_log('Erro BI api: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => 'Erro ao extrair dados.'
    ], 500);
}
