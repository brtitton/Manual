<?php
/**
 * BoletoModelo6Parser — extrai os dados de um boleto DAE modelo 6 (arquivos
 * "Boleto_6_*.pdf", produzidos pelo Synactis PDF In-The-Box, mesma família
 * do modelo 5 mas com "Vencimento"/"Valor a pagar" em caixas destacadas e
 * uma única linha digitável). Extração por COORDENADA exata (não por linha
 * de texto) — confirmada comparando 3 arquivos reais em 04/07/2026 (mesma
 * posição em todos, só o texto muda; a soma PRESTAÇÃO+SEGURO+TAXA ADM. bate
 * com "Valor a pagar" quando não há atraso acumulado).
 */
class BoletoModelo6Parser
{
    /** [x, y] em pontos PDF (origem inferior-esquerda, página 595.276x841.89pt). */
    private const CAMPOS = [
        'validade'              => [324.567, 813.746],
        'tipo'                  => [348.094, 795.321],
        'numero_identificacao'  => [407.055, 795.321],
        'nome_titular'          => [41.386, 770.376],
        'mes_ano_referencia'    => [348.094, 752.235],
        'endereco'              => [41.386, 749.658],
        'cidade'                => [41.386, 732.959],
        'uf'                    => [206.362, 732.959],
        'cep'                   => [247.748, 732.959],
        'numero_documento'      => [365.669, 732.959],
        'contrato'              => [100.346, 684.203],
        'prestacao_valor'       => [354.047, 684.383],
        'vencimento'            => [442.488, 679.281],
        'numero_prestacao'      => [206.362, 668.509],
        'seguro'                => [354.047, 668.509],
        'prazo_financiamento'   => [206.362, 654.336],
        'taxa_adm'              => [354.047, 654.336],
        'indice_reajuste'       => [153.354, 641.013],
        'fcvs'                  => [354.047, 635.344],
        'valor_a_pagar'         => [424.913, 635.392],
        'plano'                 => [129.827, 622.871],
        'fgts'                  => [354.047, 622.871],
        'juros_correcao'        => [354.047, 608.698],
        'mes_reajuste'          => [153.354, 608.698],
        'complemento_devolucao' => [354.047, 592.824],
        'periodo_fgts'          => [153.354, 592.824],
        'linha_digitavel'       => [123.874, 441.608],
        'total'                 => [407.055, 390.868],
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

        $essenciais = ['nome_titular', 'vencimento', 'contrato', 'cep'];
        $faltantes  = array_values(array_filter($essenciais, fn($k) => empty($campos[$k])));
        if (count($faltantes) === count($essenciais)) {
            return false;
        }

        $campos['campos_faltantes'] = $faltantes;
        return $campos;
    }
}
