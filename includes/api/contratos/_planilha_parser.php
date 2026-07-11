<?php
/**
 * _planilha_parser.php — Lógica compartilhada de leitura/validação da planilha
 * de contratos, usada tanto por validar_planilha.php (somente leitura) quanto
 * por importar_planilha.php (grava). Mantém as DUAS etapas com as MESMAS
 * regras — evita que uma valide algo que a outra rejeita.
 *
 * As colunas são identificadas pelo TEXTO do cabeçalho (1ª linha), não pela
 * posição — planilhas de origens diferentes (COHAB, Fiducial etc.) podem ter
 * colunas em ordens diferentes; mapear por posição fixa gerava dados errados
 * (ex.: nome do titular caindo no campo "Autorização").
 */

// Limite de caracteres de cada coluna, espelhando includes/sql/whatsapp_contratos.sql
// — evita "Data too long for column" (SQL_MODE=STRICT) e aponta linha+campo exatos.
const CE_PLAN_LIMITES = [
    'protocolo'       => ['label' => 'Protocolo',      'max' => 30],
    'numero_contrato' => ['label' => 'N° Contrato',    'max' => 60],
    'autorizacao'     => ['label' => 'Autorização',    'max' => 10],
    'meio_envio'      => ['label' => 'Meio de envio',  'max' => 120],
    'nome_titular'    => ['label' => 'Nome',            'max' => 200],
    'whatsapp'        => ['label' => 'WhatsApp',        'max' => 25],
    'telefone'        => ['label' => 'Telefone',        'max' => 25],
    'telefone_1'      => ['label' => 'Tel. 1',          'max' => 25],
    'telefone_2'      => ['label' => 'Tel. 2',          'max' => 25],
    'telefone_3'      => ['label' => 'Tel. 3',          'max' => 25],
    'email'           => ['label' => 'E-mail',          'max' => 150],
    'email_2'         => ['label' => 'E-mail 2',        'max' => 150],
];

// Campos obrigatórios: sem eles não dá para identificar o registro.
const CE_PLAN_CAMPOS_OBRIGATORIOS = ['protocolo', 'numero_contrato', 'nome_titular'];

// Aliases aceitos por campo (já normalizados — ver ce_norm_header). O primeiro
// alias que bater com um cabeçalho ainda não usado "ganha" a coluna.
// 'via_whatsapp'/'via_email' são colunas boolean (Sim/Não) alternativas ao
// texto único "Meio de envio" — quando ambas existem, têm prioridade.
const CE_PLAN_ALIASES = [
    'protocolo'       => ['protocolo'],
    'numero_contrato' => ['n contrato', 'no contrato', 'numero contrato', 'num contrato', 'contrato'],
    'nome_titular'    => ['nome do titular', 'nome titular', 'nome'],
    'autorizacao'     => ['autorizacao'],
    'via_whatsapp'    => ['via whatsapp'],
    'via_email'       => ['via e mail'],
    'meio_envio'      => ['meio de envio', 'meio envio'],
    'whatsapp'        => ['whatsapp'],
    'telefone'        => ['telefone'],
    'telefone_1'      => ['telefone 1', 'tel 1', 'tel1'],
    'telefone_2'      => ['telefone 2', 'tel 2', 'tel2'],
    'telefone_3'      => ['telefone 3', 'tel 3', 'tel3'],
    'email'           => ['e mail'],
    'email_2'         => ['e mail 2'],
];

// Converte célula para string evitando notação científica quando o Excel
// armazenou um campo de texto (ex.: telefone, contrato) como número.
function ce_cell_str($v, ?bool &$eraNumerico = null): string {
    $eraNumerico = is_float($v) || is_int($v);
    if (is_float($v)) {
        if (abs($v - round($v)) < 1e-9 && abs($v) < 1e15) return number_format($v, 0, '', '');
        return rtrim(rtrim(sprintf('%.10f', $v), '0'), '.');
    }
    return trim((string)$v);
}

// "16" é valor nulo conforme padrão da exportação
function ce_limpar(string $v): string {
    $v = trim($v);
    return ($v === '16' || $v === '') ? '' : $v;
}

// Normaliza texto de cabeçalho para comparação: minúsculas, sem acento,
// pontuação vira espaço, espaços colapsados. "N° Contrato" -> "n contrato".
function ce_norm_header(string $s): string {
    $s = trim($s);
    $s = mb_strtolower($s, 'UTF-8');
    $comAcento = ['á','à','ã','â','ä','é','ê','è','ë','í','ì','î','ï','ó','ò','õ','ô','ö','ú','ù','û','ü','ç','ñ'];
    $semAcento = ['a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c','n'];
    $s = str_replace($comAcento, $semAcento, $s);
    $s = str_replace(['°', 'º', 'ª', '-', '_', '.', ','], ' ', $s);
    $s = preg_replace('/\s+/', ' ', $s);
    return trim($s);
}

/**
 * Mapeia cada campo interno à posição (índice de coluna) correspondente no
 * cabeçalho real da planilha, usando CE_PLAN_ALIASES. Cada coluna do arquivo
 * só é usada por um campo (evita, por ex., "Telefone" e "Telefone 1"
 * disputarem a mesma coluna).
 */
function ce_mapear_colunas(array $headerRow): array {
    $normalizado = array_map('ce_norm_header', $headerRow);
    $usado = array_fill(0, count($normalizado), false);
    $map = [];
    foreach (CE_PLAN_ALIASES as $campo => $aliases) {
        foreach ($aliases as $alias) {
            $idx = array_search($alias, $normalizado, true);
            if ($idx !== false && !$usado[$idx]) {
                $map[$campo] = $idx;
                $usado[$idx] = true;
                break;
            }
        }
    }
    return $map;
}

/**
 * Carrega o arquivo .xlsx e retorna as linhas brutas da aba de dados.
 * Lança Exception em caso de arquivo inválido/corrompido.
 */
function ce_carregar_planilha(string $tmpPath): array {
    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpPath);
    // Aba de dados: usa a 2ª aba quando existir (padrão antigo COHAB, 2 abas);
    // caso contrário a 1ª aba (padrão atual, aba única).
    $idx   = $spreadsheet->getSheetCount() > 1 ? 1 : 0;
    $sheet = $spreadsheet->getSheet($idx);
    return $sheet->toArray(null, true, true, false);
}

/**
 * Extrai o cabeçalho (1ª linha) tal como está na planilha, com a letra da
 * coluna (A, B, C…) — usado para o usuário comparar visualmente com o padrão
 * esperado quando o layout não bate.
 */
function ce_extrair_cabecalho(array $rows): array {
    $header = array_values($rows[0] ?? []);
    $out = [];
    foreach ($header as $i => $v) {
        $letra = '';
        $n = $i + 1;
        while ($n > 0) {
            $n--;
            $letra = chr(65 + ($n % 26)) . $letra;
            $n = intdiv($n, 26);
        }
        $out[] = ['coluna' => $letra, 'texto' => trim((string)$v)];
    }
    return $out;
}

/**
 * Valida a estrutura básica: precisa ter cabeçalho + pelo menos uma linha de
 * dados, e os campos OBRIGATÓRIOS precisam ser localizáveis pelo nome da
 * coluna. Retorna string com o erro (citando os cabeçalhos reais encontrados
 * para diagnóstico), ou null se estiver ok.
 */
function ce_validar_estrutura(array $rows, array $colMap): ?string {
    if (count($rows) < 2) {
        return 'A planilha não tem linhas de dados (apenas cabeçalho, ou está vazia).';
    }
    $faltando = [];
    foreach (CE_PLAN_CAMPOS_OBRIGATORIOS as $campo) {
        if (!isset($colMap[$campo])) {
            $faltando[] = CE_PLAN_LIMITES[$campo]['label'] ?? $campo;
        }
    }
    if (!empty($faltando)) {
        $cab = ce_extrair_cabecalho($rows);
        $cabTxt = implode(' | ', array_map(fn($c) => "{$c['coluna']}: " . ($c['texto'] !== '' ? $c['texto'] : '(vazio)'), $cab));
        return 'Não foi possível localizar a(s) coluna(s) obrigatória(s) ' . implode(', ', $faltando)
            . ' no cabeçalho da planilha (1ª linha). Cabeçalho encontrado: ' . $cabTxt
            . '. Renomeie a coluna correspondente ou veja "Ver planilha padrão" abaixo do botão.';
    }
    return null;
}

/**
 * Percorre as linhas de dados, monta os campos tipados (usando o mapeamento
 * de colunas por nome) e valida contra os limites de coluna do banco.
 * Retorna: ['parsed' => [...], 'errors' => [...], 'avisos' => [...]]
 */
function ce_validar_linhas(array $rows, array $colMap): array {
    $parsed = [];
    $errors = [];
    $avisosNumericos = []; // campo => contador de células numéricas convertidas

    // Se a planilha trouxer colunas separadas "Via WhatsApp"/"Via E-mail"
    // (Sim/Não), elas têm prioridade sobre um eventual "Meio de envio" único.
    $usaViaSeparado = isset($colMap['via_whatsapp']) || isset($colMap['via_email']);

    foreach ($rows as $rowIndex => $row) {
        if ($rowIndex === 0) continue; // cabeçalho
        $excelLinha = $rowIndex + 1;   // linha real na planilha (1-based)

        $cols = array_values($row);
        $get = function (string $campo) use ($cols, $colMap): string {
            $idx = $colMap[$campo] ?? null;
            return $idx === null ? '' : ce_cell_str($cols[$idx] ?? '');
        };

        $numerico = [];
        $bruto = [];
        foreach (array_keys(CE_PLAN_LIMITES) as $campo) {
            if ($campo === 'meio_envio' && $usaViaSeparado) { $bruto[$campo] = ''; continue; }
            $idx = $colMap[$campo] ?? null;
            $bruto[$campo] = $idx === null ? '' : ce_cell_str($cols[$idx] ?? '', $numerico[$campo]);
        }
        if ($usaViaSeparado) {
            $viaWpp = strtolower($get('via_whatsapp'));
            $viaEml = strtolower($get('via_email'));
            $simWpp = in_array($viaWpp, ['sim', 's', '1', 'true', 'x'], true);
            $simEml = in_array($viaEml, ['sim', 's', '1', 'true', 'x'], true);
            $bruto['meio_envio'] = trim(($simWpp ? 'WhatsApp' : '') . ($simWpp && $simEml ? ' e ' : '') . ($simEml ? 'E-mail' : ''));
        }

        $campos = $bruto;
        foreach (['whatsapp','telefone','telefone_1','telefone_2','telefone_3','email','email_2'] as $k) {
            $campos[$k] = ce_limpar($campos[$k]);
        }

        // Linha totalmente vazia (planilha com linhas em branco no final) — ignora silenciosamente
        if ($campos['protocolo'] === '' && $campos['nome_titular'] === '') continue;

        foreach ($numerico as $campo => $eraNum) {
            if ($eraNum && $campos[$campo] !== '') {
                $avisosNumericos[$campo] = ($avisosNumericos[$campo] ?? 0) + 1;
            }
        }

        foreach (CE_PLAN_LIMITES as $campo => $def) {
            $valor = $campos[$campo];
            if (mb_strlen($valor) > $def['max']) {
                $errors[] = [
                    'linha'  => $excelLinha,
                    'campo'  => $def['label'],
                    'motivo' => "Excede {$def['max']} caracteres (" . mb_strlen($valor) . ' informados).',
                    'valor'  => mb_strlen($valor) > 60 ? (mb_substr($valor, 0, 57) . '…') : $valor,
                ];
            }
        }

        $parsed[] = ['linha' => $excelLinha, 'campos' => $campos];
    }

    $avisos = [];
    foreach ($avisosNumericos as $campo => $n) {
        $label = CE_PLAN_LIMITES[$campo]['label'] ?? $campo;
        $avisos[] = "Coluna \"$label\": $n célula(s) estavam formatadas como número no Excel — convertidas automaticamente para texto.";
    }

    return ['parsed' => $parsed, 'errors' => $errors, 'avisos' => $avisos];
}

/**
 * Detecta linhas com a mesma chave (protocolo + número do contrato) dentro
 * da PRÓPRIA planilha — a tabela tem unique key (protocolo, numero_contrato),
 * então duas linhas assim colidem. Retorna só os grupos com mais de 1 linha,
 * com os campos necessários para o usuário escolher qual manter.
 */
function ce_detectar_duplicatas_internas(array $parsed): array {
    $grupos = [];
    foreach ($parsed as $row) {
        $c   = $row['campos'];
        $key = trim($c['protocolo']) . '|' . trim($c['numero_contrato']);
        if (trim($c['protocolo']) === '' && trim($c['numero_contrato']) === '') continue;
        $grupos[$key][] = [
            'linha'           => $row['linha'],
            'protocolo'       => $c['protocolo'],
            'numero_contrato' => $c['numero_contrato'],
            'nome_titular'    => $c['nome_titular'],
            'meio_envio'      => $c['meio_envio'],
            'whatsapp'        => $c['whatsapp'],
            'email'           => $c['email'],
        ];
    }

    $duplicatas = [];
    foreach ($grupos as $key => $linhas) {
        if (count($linhas) > 1) {
            $duplicatas[] = [
                'protocolo'       => $linhas[0]['protocolo'],
                'numero_contrato' => $linhas[0]['numero_contrato'],
                'linhas'          => $linhas,
            ];
        }
    }
    return $duplicatas;
}

/**
 * Monta um preview das primeiras N linhas já interpretadas (campo => valor,
 * com o rótulo de exibição) para o usuário CONFERIR visualmente o que caiu
 * em cada coluna — essencial quando o erro é causado por colunas fora de
 * ordem (ex.: um nome caindo no campo "Autorização").
 */
function ce_preview_linhas(array $parsed, int $n = 3): array {
    $out = [];
    foreach (array_slice($parsed, 0, $n) as $row) {
        $linha = ['linha' => $row['linha']];
        foreach (CE_PLAN_LIMITES as $campo => $def) {
            $linha[$def['label']] = $row['campos'][$campo];
        }
        $out[] = $linha;
    }
    return $out;
}

/**
 * Heurística: a coluna "Autorização" deveria conter valores curtos (Sim/Não).
 * Se a maioria das linhas tem ali um texto longo/com várias palavras, é sinal
 * de que a coluna mapeada como "Autorização" não é realmente essa (cabeçalho
 * ambíguo/repetido) — mesmo com mapeamento por nome, avisa por segurança.
 */
function ce_detectar_desalinhamento(array $parsed): ?string {
    $amostra = array_slice($parsed, 0, 200);
    $suspeitas = 0;
    $total = 0;
    foreach ($amostra as $row) {
        $v = trim($row['campos']['autorizacao'] ?? '');
        if ($v === '') continue;
        $total++;
        $palavras = preg_split('/\s+/', $v);
        if (mb_strlen($v) > 15 || count($palavras) >= 3) $suspeitas++;
    }
    if ($total > 0 && ($suspeitas / $total) > 0.5) {
        return 'A coluna identificada como "Autorização" contém valores que parecem nomes ou textos longos, '
            . 'não "Sim"/"Não". Confira no preview abaixo o que cada coluna sua virou — pode haver duas colunas '
            . 'com nomes parecidos no cabeçalho e o mapeamento pegou a errada.';
    }
    return null;
}
