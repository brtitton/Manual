<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/BoletoModelo5Parser.php';
require_once __DIR__ . '/../../classes/BoletoModelo6Parser.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

if (!security_validate_csrf($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'CSRF inválido.']));
}

// ── localizar pdftotext ──────────────────────────────────────────────────────
// O PATH do processo do servidor web (Apache/PHP-FPM) NÃO é o mesmo do shell
// interativo do admin — "pdftotext" pode existir no terminal e ainda assim não
// ser encontrado pelo shell_exec() daqui. Por isso testa também caminhos
// absolutos comuns (Linux/poppler-utils) antes de desistir.
function _pdftotext_bin(): string|false {
    $candidatos = [
        'pdftotext',
        '/usr/bin/pdftotext',
        '/usr/local/bin/pdftotext',
        'C:\\poppler\\Library\\bin\\pdftotext.exe',
    ];
    foreach ($candidatos as $bin) {
        if (is_file($bin) || $bin === 'pdftotext') {
            $out = shell_exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null')
                ?: shell_exec('where ' . escapeshellarg($bin) . ' 2>NUL');
            if (trim((string)$out) !== '' || is_file($bin)) return $bin;
        }
    }
    return false;
}

function pdf_to_text(string $path, string $bin): string|false {
    $redir  = PHP_OS_FAMILY === 'Windows' ? '2>NUL' : '2>/dev/null';
    $cmd    = escapeshellarg($bin) . ' -enc UTF-8 -nopgbrk ' . escapeshellarg($path) . ' - ' . $redir;
    $text   = shell_exec($cmd);
    return ($text === null || trim($text) === '') ? false : $text;
}

// ── parser ───────────────────────────────────────────────────────────────────
function parse_boleto_text(string $text): array {
    $lines = array_values(array_filter(
        array_map('trim', explode("\n", str_replace("\r", '', $text))),
        fn($l) => $l !== ''
    ));

    // Nome/endereço/cidade: existem (pelo menos) 2 modelos de boleto entre os
    // arquivos importados — um traz "NOME ENDEREÇO CIDADE" tudo na linha 0
    // (separa pelo primeiro keyword de logradouro), outro traz cada campo em
    // uma linha própria (linha 0=nome, 1=endereço, 2=cidade). Tenta o primeiro
    // padrão; se não achar keyword de logradouro na linha 0, cai no segundo.
    $linha0      = $lines[0] ?? '';
    $linha1      = $lines[1] ?? '';
    $linha2      = $lines[2] ?? '';
    $logradouros = ['RUA ', 'R. ', 'AV. ', 'AV ', 'AVENIDA ', 'TRAVESSA ', 'ALAMEDA ',
                    'ESTRADA ', 'RODOVIA ', 'ROD. ', 'LARGO ', 'PRAÇA ', 'QUADRA ',
                    'QD ', 'SETOR ', 'LOT. ', 'LOTEAMENTO ', 'VL ', 'VILA '];
    $ehUfOuCep = fn($l) => preg_match('/^[A-Z]{2}$/', $l) || preg_match('/^\d{5}-\d{3}$/', $l);

    $nome     = $linha0;
    $endereco = '';
    $cidade   = '';
    $achouNaLinha0 = false;
    foreach ($logradouros as $kw) {
        $pos = strpos($linha0, $kw);
        if ($pos !== false) {
            $nome  = trim(substr($linha0, 0, $pos));
            $resto = substr($linha0, $pos);
            $parts = explode(' ', $resto);
            $cidade   = (string)array_pop($parts);
            $endereco = implode(' ', $parts);
            $achouNaLinha0 = true;
            break;
        }
    }
    if (!$achouNaLinha0 && $linha1 !== '' && !$ehUfOuCep($linha1)) {
        $endereco = $linha1;
        if ($linha2 !== '' && !$ehUfOuCep($linha2)) {
            $cidade = $linha2;
        }
    }

    // UF — linha com exatamente 2 letras maiúsculas
    $uf = '';
    foreach ($lines as $l) {
        if (preg_match('/^[A-Z]{2}$/', $l)) { $uf = $l; break; }
    }

    // CEP
    $cep = '';
    foreach ($lines as $l) {
        if (preg_match('/^\d{5}-\d{3}$/', $l)) { $cep = $l; break; }
    }

    // Contrato — padrão COHAB: ddd.dddd.dddddddddd-d
    $contrato = '';
    foreach ($lines as $l) {
        if (preg_match('/^\d{3}\.\d{4}\.\d{6,12}-\d+$/', $l)) { $contrato = $l; break; }
    }

    // Tipo (ex: CONF. DIVIDA, NORMAL)
    $tipo = '';
    foreach ($lines as $l) {
        if (preg_match('/^(CONF\.\s*D[IÍ]V|NORMAL|REFINANC|REPARC)/i', $l)) { $tipo = $l; break; }
    }

    // Banco — primeiro token da linha "ddd ddd 0,000000"
    $banco = '';
    foreach ($lines as $l) {
        if (preg_match('/^(\d{3})\s+\d+\s+\d+,\d+/', $l, $m)) { $banco = $m[1]; break; }
    }

    // Vencimento — primeira ocorrência de DD/MM/YYYY no documento (início de
    // linha, não precisa estar isolada). Testado contra os 4 modelos de boleto
    // em uso: a 1ª ocorrência é sempre o vencimento real; datas repetidas mais
    // adiante costumam ser a validade estendida do carnê (data diferente), não
    // o vencimento original — exigir a linha "só a data" pegava a errada.
    $vencimento = '';
    foreach ($lines as $l) {
        if (preg_match('/^(\d{2}\/\d{2}\/\d{4})\b/', $l, $m)) { $vencimento = $m[1]; break; }
    }

    // Valor total — linha "DD/MM/YYYY VALOR"
    $valorTotal = '';
    foreach ($lines as $l) {
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}\s+([\d.]+,\d{2})$/', $l, $m)) {
            $valorTotal = $m[1]; break;
        }
    }

    // Colunas financeiras do meio da tabela — ENC.MENSAL, DIF.PRESTACAO,
    // FGTS/SUB, ACRES/ABAT, ONUS ATRASO — aparecem na mesma linha de
    // breakdown "V1 V2 0,00 [V4] [V5]" (o 3º valor, FGTS/SUB, é sempre 0,00
    // nos modelos "CONF. DIVIDA" testados). Ordem confirmada com o usuário
    // em 04/07/2026 a partir do PDF real (Boleto_2_00008201411609.pdf).
    $valorPrincipal = $encMensal = $difPrestacao = $fgtsSub = $acresAbat = $onusAtraso = '';
    foreach ($lines as $l) {
        if (preg_match('/^([\d.]+,\d{2})\s+([\d.]+,\d{2})\s+(0,00)(?:\s+([\d.]+,\d{2}))?(?:\s+([\d.]+,\d{2}))?/', $l, $m)) {
            $encMensal      = $m[1];
            $difPrestacao   = $m[2];
            $fgtsSub        = $m[3];
            $acresAbat      = $m[4] ?? '0,00';
            $onusAtraso     = $m[5] ?? '0,00';
            $valorPrincipal = $encMensal; // compat com campo já persistido em index.json
            break;
        }
    }

    // Período de referência — após "DE:"
    $periodo = '';
    foreach ($lines as $l) {
        if (preg_match('/DE:\s*(.+)$/i', $l, $m)) { $periodo = trim($m[1]); break; }
    }

    // Código de barras: alguns boletos têm DUAS opções de pagamento
    // (vencimento original + validade estendida com juros), cada uma com sua
    // PRÓPRIA linha digitável. Elas aparecem em trios isolados e consecutivos:
    // [data, valor, código]. Busca o trio cuja data bate com $vencimento (já
    // identificado corretamente) — sem isso, pegava sempre a 1ª linha de 4
    // grupos que aparece, que é a da validade estendida (data ERRADA,
    // descasada do campo "vencimento"). De brinde, também completa
    // "valor_total" quando esse trio existir e o valor ainda estiver vazio.
    $codBarras = '';
    $n = count($lines);
    for ($i = 0; $i < $n - 2; $i++) {
        if (preg_match('/^(\d{2}\/\d{2}\/\d{4})$/', $lines[$i], $md)
            && preg_match('/^[\d.]+,\d{2}$/', $lines[$i + 1])
            && preg_match('/^(\d{12}\s+){3}\d{12}$/', $lines[$i + 2])
        ) {
            if ($md[1] === $vencimento) {
                $codBarras = preg_replace('/\s+/', '', $lines[$i + 2]);
                if ($valorTotal === '') $valorTotal = $lines[$i + 1];
                break;
            }
        }
    }
    // Fallback: modelos de data única (1ª linha solta com 4 grupos de 12 dígitos)
    if ($codBarras === '') {
        foreach ($lines as $l) {
            if (preg_match('/^(\d{12})\s+(\d{12})\s+(\d{12})\s+(\d{12})$/', $l, $m)) {
                $codBarras = $m[1] . $m[2] . $m[3] . $m[4]; break;
            }
        }
    }

    // Sinaliza quando os campos essenciais não foram reconhecidos — mesmo com o
    // parser adaptativo, um modelo de boleto totalmente novo pode não bater com
    // nenhuma das regras. Não há geração automática de um "modelo" via IA aqui;
    // isso apenas marca o arquivo para revisão manual (dá pra achar no index.json
    // filtrando por "campos_faltantes" não vazio).
    $camposEssenciais = ['nome_titular' => $nome, 'vencimento' => $vencimento, 'contrato' => $contrato, 'cep' => $cep];
    $camposFaltantes  = array_keys(array_filter($camposEssenciais, fn($v) => $v === ''));

    return [
        'nome_titular'      => $nome,
        'endereco'          => $endereco,
        'cidade'            => $cidade,
        'uf'                => $uf,
        'cep'               => $cep,
        'contrato'          => $contrato,
        'tipo'              => $tipo,
        'banco'             => $banco,
        'vencimento'        => $vencimento,
        'valor_principal'   => $valorPrincipal,
        'enc_mensal'        => $encMensal,
        'dif_prestacao'     => $difPrestacao,
        'fgts_sub'          => $fgtsSub,
        'acres_abat'        => $acresAbat,
        'onus_atraso'       => $onusAtraso,
        'valor_total'       => $valorTotal,
        'periodo_referencia' => $periodo,
        'cod_barras'        => $codBarras,
        'campos_faltantes'  => $camposFaltantes,
    ];
}

// ── varredura recursiva ───────────────────────────────────────────────────────
// Escaneia contratos_anexos/ por padrão (arquivos já vinculados aos contratos),
// não mais contratos_pdf_import/ (pasta de estágio temporário, normalmente
// vazia depois que "Vincular PDFs"/"Importar Boletos" move os arquivos casados
// pra lá). O diretório pode ser alterado via $_POST['diretorio'], mas fica
// restrito a subpastas de includes/docs/ (evita varredura de caminho arbitrário
// no servidor).
$docsBase = realpath(__DIR__ . '/../../docs');
$diretorioParam = trim(str_replace('\\', '/', (string)($_POST['diretorio'] ?? '')), '/');
if ($diretorioParam === '') $diretorioParam = 'contratos_anexos';

$importDirPath = $docsBase . '/' . $diretorioParam;
if (!is_dir($importDirPath) && !@mkdir($importDirPath, 0775, true) && !is_dir($importDirPath)) {
    exit(json_encode(['success' => false, 'message' => 'Não foi possível criar/acessar o diretório informado.']));
}
$importDir = realpath($importDirPath);
if (!$importDir || !is_dir($importDir) || strpos($importDir, $docsBase) !== 0) {
    exit(json_encode(['success' => false, 'message' => 'Diretório inválido — deve estar dentro de includes/docs/.']));
}
$diretorioRel = trim(str_replace('\\', '/', substr($importDir, strlen($docsBase))), '/');
$diretorioLabel = 'includes/docs/' . $diretorioRel . '/';

$pdftotextBin = _pdftotext_bin();
if ($pdftotextBin === false) {
    exit(json_encode([
        'success' => false,
        'message' => 'pdftotext não encontrado no servidor (poppler-utils). Instale com: sudo apt-get install poppler-utils',
    ]));
}

$root   = realpath(__DIR__ . '/../../..');
$rit    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($importDir));
$pdfs   = [];
foreach ($rit as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'pdf') {
        $pdfs[] = $file->getRealPath();
    }
}
sort($pdfs);

$resultados     = [];
$falhas         = [];
$parserModelo5  = new BoletoModelo5Parser();
$parserModelo6  = new BoletoModelo6Parser();

foreach ($pdfs as $absPath) {
    $rel    = str_replace('\\', '/', ltrim(str_replace($root, '', $absPath), '/\\'));
    $base   = basename($absPath);
    $tamanho = filesize($absPath);

    // Arquivos "Boleto_5_*"/"Boleto_6_*" usam um modelo com texto em posição
    // fixa (não scan) — extração por coordenada exata é mais confiável que
    // o parser genérico baseado em pdftotext. Ver BoletoModelo5Parser/
    // BoletoModelo6Parser.
    if (preg_match('/^Boleto_5_/i', $base)) {
        $campos5 = $parserModelo5->parse($absPath);
        if ($campos5 !== false) {
            $campos5['valor_total']       = $campos5['valor_sem_desconto'] ?? '';
            $campos5['periodo_referencia'] = $campos5['mes_ano_referencia'] ?? '';
            $campos5['cod_barras']        = preg_replace('/\s+/', '', $campos5['linha_sem_desconto'] ?? '');
            $resultados[] = array_merge([
                'arquivo'       => $base,
                'caminho'       => $rel,
                'tamanho_bytes' => $tamanho,
            ], $campos5);
            continue;
        }
        // Não bateu com o layout esperado do modelo 5 — cai no parser
        // genérico abaixo como último recurso.
    }

    if (preg_match('/^Boleto_6_/i', $base)) {
        $campos6 = $parserModelo6->parse($absPath);
        if ($campos6 !== false) {
            $campos6['valor_total']       = $campos6['valor_a_pagar'] ?? '';
            $campos6['periodo_referencia'] = $campos6['mes_ano_referencia'] ?? '';
            $campos6['cod_barras']        = preg_replace('/\s+/', '', $campos6['linha_digitavel'] ?? '');
            $resultados[] = array_merge([
                'arquivo'       => $base,
                'caminho'       => $rel,
                'tamanho_bytes' => $tamanho,
            ], $campos6);
            continue;
        }
        // Não bateu com o layout esperado do modelo 6 — cai no parser
        // genérico abaixo como último recurso.
    }

    $text = pdf_to_text($absPath, $pdftotextBin);
    if ($text === false) {
        $falhas[] = $base;
        $resultados[] = [
            'arquivo'        => $base,
            'caminho'        => $rel,
            'tamanho_bytes'  => $tamanho,
            'erro'           => 'pdftotext falhou ou retornou texto vazio',
        ];
        continue;
    }

    $campos = parse_boleto_text($text);
    $resultados[] = array_merge([
        'arquivo'       => $base,
        'caminho'       => $rel,
        'tamanho_bytes' => $tamanho,
    ], $campos);
}

// Arquivos onde o parser não reconheceu campos essenciais (modelo de boleto
// diferente dos já tratados) — para revisão manual, não é geração automática.
$naoReconhecidos = array_values(array_filter($resultados, fn($r) => !empty($r['campos_faltantes'])));

$indexJson = [
    'indexado_em'  => date('d/m/Y H:i:s'),
    'total'        => count($resultados),
    'sucesso'      => count($resultados) - count($falhas),
    'falhas'       => count($falhas),
    'nao_reconhecidos' => count($naoReconhecidos),
    'arquivos_com_falha' => $falhas,
    'arquivos'     => $resultados,
];

$indexPath = $importDir . DIRECTORY_SEPARATOR . 'index.json';
$gravado   = @file_put_contents($indexPath, json_encode($indexJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
if ($gravado === false) {
    exit(json_encode([
        'success' => false,
        'message' => 'Não foi possível gravar index.json em ' . $indexPath . ' — verifique a permissão de escrita da pasta.',
    ]));
}

echo json_encode([
    'success'            => true,
    'total'              => $indexJson['total'],
    'sucesso'            => $indexJson['sucesso'],
    'falhas'             => $indexJson['falhas'],
    'nao_reconhecidos'   => $indexJson['nao_reconhecidos'],
    'arquivos_com_falha' => $falhas,
    'diretorio'          => $diretorioLabel,
    'index_path'         => $diretorioLabel . 'index.json',
    'preview'            => array_slice($resultados, 0, 3),
    'exemplos_nao_reconhecidos' => array_slice(array_map(fn($r) => $r['arquivo'], $naoReconhecidos), 0, 10),
]);
