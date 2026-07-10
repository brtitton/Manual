<?php
/**
 * BoletoModelo5Parser — extrai os dados de um boleto DAE modelo 5 (arquivos
 * "Boleto_5_*.pdf", produzidos pelo Synactis PDF In-The-Box). Diferente do
 * parser genérico de extrair_pdf_info.php (que lê o texto "corrido" via
 * pdftotext e adivinha os campos pela ordem das linhas), este modelo tem o
 * texto gravado em posições fixas (comandos "x y Td (texto) Tj" no content
 * stream do PDF) — por isso a extração é por COORDENADA exata, confirmada
 * comparando 3 arquivos reais em 04/07/2026 (mesma posição em todos, só o
 * texto muda).
 */
class BoletoModelo5Parser
{
    /** [x, y] em pontos PDF (origem inferior-esquerda, página 595.276x841.89pt). */
    private const CAMPOS = [
        'tipo'                 => [354.05, 787.10],
        'numero_identificacao' => [407.06, 787.10],
        'nome_titular'         => [49.61, 770.38],
        'endereco'             => [49.61, 749.66],
        'mes_ano_referencia'   => [354.05, 746.28],
        'cidade'               => [47.34, 727.29],
        'uf'                   => [212.31, 727.29],
        'cep'                  => [247.75, 727.29],
        'numero_documento'     => [365.67, 727.29],
        'contrato'             => [147.40, 689.20],
        'numero_prestacao'     => [230.17, 673.33],
        'prestacao_valor'      => [442.49, 673.33],
        'vencimento'           => [194.74, 662.56],
        'seguro'               => [442.49, 662.56],
        'prazo_financiamento'  => [230.17, 646.97],
        'taxa_adm'             => [442.49, 646.97],
        'indice_reajuste'      => [188.79, 630.24],
        'fcvs'                 => [442.49, 630.24],
        'plano'                => [182.84, 619.47],
        'fgts'                 => [442.49, 614.37],
        'mes_reajuste'         => [230.17, 603.60],
        'juros_correcao'       => [442.49, 602.75],
        'linha_sem_desconto'   => [224.22, 516.13],
        'linha_com_desconto'   => [224.22, 504.80],
        'data_sem_desconto'    => [336.19, 478.12],
        'valor_sem_desconto'   => [413.01, 476.47],
        'data_com_desconto'    => [336.19, 456.58],
        'valor_com_desconto'   => [454.39, 454.93],
    ];

    /** Tolerância (pontos PDF) para casar um par (x,y) extraído com um campo. */
    private const TOLERANCIA = 1.0;

    /** @return array<string,string>|false false quando o PDF não tem o content stream esperado (modelo diferente). */
    public function parse(string $absPath): array|false
    {
        $data = file_get_contents($absPath);
        if ($data === false) return false;

        if (!preg_match_all('/([\d.]+)\s+([\d.]+)\s+Td\s*\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj/', $data, $m, PREG_SET_ORDER)) {
            return false;
        }

        $pares = [];
        foreach ($m as $item) {
            $texto = str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $item[3]);
            $conv  = @iconv('CP1252', 'UTF-8//IGNORE', $texto);
            if ($conv !== false && $conv !== '') $texto = $conv;
            $texto = trim($texto);
            if ($texto === '') continue;
            $pares[] = [(float)$item[1], (float)$item[2], $texto];
        }
        if (!$pares) return false;

        $campos = [];
        foreach (self::CAMPOS as $chave => [$xAlvo, $yAlvo]) {
            foreach ($pares as [$x, $y, $texto]) {
                if (abs($x - $xAlvo) <= self::TOLERANCIA && abs($y - $yAlvo) <= self::TOLERANCIA) {
                    $campos[$chave] = $texto;
                    break;
                }
            }
        }

        // Campos essenciais para considerar o arquivo "reconhecido" — mesmo
        // critério de extrair_pdf_info.php (nome/vencimento/contrato/cep).
        $essenciais = ['nome_titular', 'vencimento', 'contrato', 'cep'];
        $faltantes  = array_values(array_filter($essenciais, fn($k) => empty($campos[$k])));
        if (count($faltantes) === count($essenciais)) {
            // Nenhum campo essencial batido — não é este modelo (ou layout mudou).
            return false;
        }

        $campos['campos_faltantes'] = $faltantes;
        return $campos;
    }
}
