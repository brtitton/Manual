<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/CorreiosServicoParser.php';
require_once __DIR__ . '/../../classes/CorreiosMeta.php';
require_once __DIR__ . '/../../classes/BoletoDaeRenderer.php';
require_once __DIR__ . '/../../config/database.php';

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit('Acesso negado.');
}

$dir      = realpath(__DIR__ . '/../../correios');
$arquivo  = basename((string)($_GET['arquivo'] ?? ''));
$linha    = (int)($_GET['linha'] ?? -1);
$modelo   = trim((string)($_GET['modelo'] ?? ''));

if (!$dir || $arquivo === '' || $linha < 0) {
    http_response_code(400);
    exit('Parâmetros inválidos.');
}

$path = realpath($dir . DIRECTORY_SEPARATOR . $arquivo);
if (!$path || strpos($path, $dir) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

// Tenta ler o registro do banco primeiro; se não existir, lê do arquivo.
$db = new Database();
$conn = $db->getConnection();
$dados = null;
if ($conn) {
    $stmt = $conn->prepare("SELECT * FROM correios_registros WHERE nome_arquivo = ? AND linha_arquivo = ? LIMIT 1");
    $stmt->execute([$arquivo, $linha]);
    $reg = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($reg) {
        $dados = $reg;
        $dados['_linha'] = (int) $reg['linha_arquivo'];
        $dados['campos_raw'] = json_decode($reg['campos_json'] ?? '[]', true) ?: [];
        foreach ($dados['campos_raw'] as $idx => $valor) {
            $dados['campo_' . $idx] = $valor;
        }
    }
}

if (!$dados) {
    $dados = CorreiosServicoParser::obterLinha($path, $linha);
}

if (!$dados) {
    http_response_code(404);
    exit('Registro não encontrado.');
}

if ($modelo !== '') {
    $dados['modelo'] = $modelo;
}

try {
    $renderer = new BoletoDaeRenderer(null, $dados['modelo'] ?? '');
    $pdf      = $renderer->gerarPdf($dados);
} catch (Throwable $e) {
    error_log('Erro ao gerar boleto (correios): ' . $e->getMessage());
    http_response_code(500);
    exit('Erro ao gerar boleto: ' . $e->getMessage());
}

// Marca o registro como gerado no banco.
if ($conn) {
    $stmt = $conn->prepare("UPDATE correios_registros SET boleto_gerado = 1, boleto_gerado_em = NOW() WHERE nome_arquivo = ? AND linha_arquivo = ?");
    $stmt->execute([$arquivo, $linha]);
}

$nomeArquivo = 'DAE_' . preg_replace('/[^A-Za-z0-9]+/', '_', $dados['numero_documento'] ?: ('linha_' . $linha)) . '.pdf';

while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
header('X-Content-Type-Options: nosniff');
echo $pdf;
