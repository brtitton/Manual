<?php
/**
 * CorreiosServicoParser — lê o arquivo de serviço "e-Carta" dos Correios
 * (pipe-delimited, sem cabeçalho, layout fixo) usado para o envio postal dos
 * carnês/DAE da COHAB. Mapeamento de colunas confirmado com o usuário em
 * 04/07/2026 (ver includes/correios/e-Carta_*_servico.txt).
 *
 * Índices (0-based) confirmados como campo do DAE (confiança alta):
 *   10 nome | 11 endereco | 14 bairro | 15 municipio | 16 uf | 17 cep
 *   23 prt | 24 enc_mensal | 25 dif_prestacao | 26 fgts_sub | 27 acres_abat
 *   30 onus_atraso | 31 mes_ano_referencia | 33/34 linha_digitavel (1/2)
 *   35 vencimento | 36 total_a_pagar | 42 numero_documento | 51 numero_contrato
 */
class CorreiosServicoParser
{
    private const CAMPO_INDICE = [
        'nome'               => 10,
        'endereco'           => 11,
        'bairro'             => 14,
        'municipio'          => 15,
        'uf'                 => 16,
        'cep'                => 17,
        'prt'                => 23,
        'enc_mensal'         => 24,
        'dif_prestacao'      => 25,
        'fgts_sub'           => 26,
        'acres_abat'         => 27,
        'onus_atraso'        => 30,
        'mes_ano_referencia' => 31,
        'vencimento'         => 35,
        'total_a_pagar'      => 36,
        'numero_documento'   => 42,
        'numero_contrato'    => 51,
    ];

    public static function parseLinha(string $linha): array
    {
        $campos = array_map('trim', explode('|', rtrim($linha, "\r\n")));

        $dados = [];
        foreach (self::CAMPO_INDICE as $nome => $idx) {
            $dados[$nome] = $campos[$idx] ?? '';
        }

        // Formata datas no formato AAAAMMDD para DD/MM/AAAA
        $vencimentoRaw = $dados['vencimento'] ?? '';
        if (preg_match('/^(\d{8})$/', $vencimentoRaw) && $vencimentoRaw !== '00000000') {
            $dados['vencimento'] = substr($vencimentoRaw, 6, 2) . '/' . substr($vencimentoRaw, 4, 2) . '/' . substr($vencimentoRaw, 0, 4);
        }

        // Torna todos os campos brutos da planilha acessíveis no registro
        $dados['campos_raw'] = $campos;
        foreach ($campos as $idx => $valor) {
            $dados['campo_' . $idx] = $valor;
        }

        $ld1 = $campos[33] ?? '';
        $ld2 = $campos[34] ?? '';
        $dados['linha_digitavel'] = trim($ld1 . ($ld2 !== '' ? '  /  ' . $ld2 : ''));
        $dados['total']           = $dados['total_a_pagar'];

        return $dados;
    }

    /** Lê e conta o total de linhas não vazias do arquivo (custo O(n), sem carregar tudo). */
    public static function contarLinhas(string $path): int
    {
        $total = 0;
        $fh = fopen($path, 'r');
        if (!$fh) return 0;
        while (($linha = fgets($fh)) !== false) {
            if (trim($linha) !== '') $total++;
        }
        fclose($fh);
        return $total;
    }

    /** Lista uma página de registros já parseados (offset/limit em nº de linhas). */
    public static function listar(string $path, int $offset, int $limit): array
    {
        $resultado = [];
        $fh = fopen($path, 'r');
        if (!$fh) return $resultado;

        $i = 0;
        while (($linha = fgets($fh)) !== false) {
            if (trim($linha) === '') continue;
            if ($i >= $offset && ($limit <= 0 || count($resultado) < $limit)) {
                $dados = self::parseLinha($linha);
                $dados['_linha'] = $i;
                $resultado[] = $dados;
            }
            $i++;
            if ($limit > 0 && count($resultado) >= $limit) break;
        }
        fclose($fh);
        return $resultado;
    }

    /** Retorna todos os registros do arquivo. */
    public static function listarTodos(string $path): array
    {
        return self::listar($path, 0, 0);
    }

    /** Retorna uma única linha (0-based) já parseada, ou null se não existir. */
    public static function obterLinha(string $path, int $indice): ?array
    {
        $fh = fopen($path, 'r');
        if (!$fh) return null;

        $i = 0;
        $encontrada = null;
        while (($linha = fgets($fh)) !== false) {
            if (trim($linha) === '') continue;
            if ($i === $indice) {
                $encontrada = self::parseLinha($linha);
                $encontrada['_linha'] = $i;
                break;
            }
            $i++;
        }
        fclose($fh);
        return $encontrada;
    }
}
