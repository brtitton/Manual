<?php
/**
 * gerar_boleto_indexado.php — gera o DAE em PDF a partir de um registro já
 * extraído pelo Indexador de PDFs (extrair_pdf_info.php). Os campos vêm no
 * corpo da requisição (o index.json não é relido aqui — o preview já tem os
 * dados no client).
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/BoletoDaeRenderer.php';
require_once __DIR__ . '/../../classes/BoletoDae05Renderer.php';
require_once __DIR__ . '/../../classes/BoletoDae06Renderer.php';

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit('Acesso negado.');
}

$payload = json_decode(file_get_contents('php://input'), true) ?? [];
if (!security_validate_csrf($payload['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('CSRF inválido.');
}

$s = fn(string $k) => trim((string)($payload[$k] ?? ''));

// Modelos 5 e 6 (arquivos "Boleto_5_*"/"Boleto_6_*") têm campos próprios —
// os nomes já batem 1:1 com BoletoModelo5Parser/BoletoModelo6Parser e seus
// renderers, sem precisar remapear.
$arquivo    = (string)($payload['arquivo'] ?? '');
$isModelo5  = (bool)preg_match('/^Boleto_5_/i', $arquivo);
$isModelo6  = (bool)preg_match('/^Boleto_6_/i', $arquivo);

if ($isModelo5 || $isModelo6) {
    $dados = $payload;
    unset($dados['csrf_token']);
    $numeroDocumento = $s('contrato');
} else {
    $dados = [
        'nome'               => $s('nome_titular'),
        'endereco'           => $s('endereco'),
        'municipio'          => $s('cidade'),
        'uf'                 => $s('uf'),
        'cep'                => $s('cep'),
        'mes_ano_referencia' => $s('periodo_referencia'),
        'numero_documento'   => $s('contrato'),
        'vencimento'         => $s('vencimento'),
        'enc_mensal'         => $s('enc_mensal'),
        'dif_prestacao'      => $s('dif_prestacao'),
        'fgts_sub'           => $s('fgts_sub'),
        'acres_abat'         => $s('acres_abat'),
        'onus_atraso'        => $s('onus_atraso'),
        'total_a_pagar'      => $s('valor_total'),
        'total'              => $s('valor_total'),
        'linha_digitavel'    => $s('cod_barras'),
    ];
    $numeroDocumento = $dados['numero_documento'];
}

if ($s('nome_titular') === '' && $s('vencimento') === '') {
    http_response_code(400);
    exit('Dados insuficientes para gerar o boleto.');
}

try {
    $renderer = match (true) {
        $isModelo5 => new BoletoDae05Renderer(),
        $isModelo6 => new BoletoDae06Renderer(),
        default    => new BoletoDaeRenderer(),
    };
    $pdf = $renderer->gerarPdf($dados);
} catch (Throwable $e) {
    error_log('Erro ao gerar boleto (indexador): ' . $e->getMessage());
    http_response_code(500);
    exit('Erro ao gerar boleto: ' . $e->getMessage());
}

$nomeArquivo = 'DAE_' . preg_replace('/[^A-Za-z0-9]+/', '_', $numeroDocumento ?: 'boleto') . '.pdf';

while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
header('X-Content-Type-Options: nosniff');
echo $pdf;
