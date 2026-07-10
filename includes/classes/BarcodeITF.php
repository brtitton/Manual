<?php
/**
 * BarcodeITF — gera o código de barras gráfico padrão Interleaved 2 of 5
 * (ITF), usado por boletos bancários e documentos de arrecadação estadual
 * (DAE/GARE) no Brasil. NÃO é Code128 — bancos/caixas leem especificamente
 * ITF nesses documentos; um Code128 não seria reconhecido como boleto
 * válido pelo leitor.
 *
 * Exige uma quantidade PAR de dígitos (a linha digitável dos boletos aqui
 * já tem 44 dígitos, então nenhum padding é necessário).
 */
class BarcodeITF
{
    /** Padrão de cada dígito: 5 elementos, 0=estreito, 1=largo. */
    private const PADROES = [
        '0' => [0, 0, 1, 1, 0],
        '1' => [1, 0, 0, 0, 1],
        '2' => [0, 1, 0, 0, 1],
        '3' => [1, 1, 0, 0, 0],
        '4' => [0, 0, 1, 0, 1],
        '5' => [1, 0, 1, 0, 0],
        '6' => [0, 1, 1, 0, 0],
        '7' => [0, 0, 0, 1, 1],
        '8' => [1, 0, 0, 1, 0],
        '9' => [0, 1, 0, 1, 0],
    ];

    /**
     * Monta a sequência de elementos (barra/espaço, estreito/largo) do
     * código completo: início + dígitos intercalados + fim.
     * @return array<int, array{0: bool, 1: bool}> lista de [ehBarra, ehLargo]
     */
    private static function montarElementos(string $digitos): array
    {
        $elementos = [];
        // Início: barra-espaço-barra-espaço, todos estreitos.
        $elementos[] = [true, false];
        $elementos[] = [false, false];
        $elementos[] = [true, false];
        $elementos[] = [false, false];

        for ($i = 0; $i < strlen($digitos); $i += 2) {
            $padraoBarras  = self::PADROES[$digitos[$i]];
            $padraoEspacos = self::PADROES[$digitos[$i + 1]];
            for ($j = 0; $j < 5; $j++) {
                $elementos[] = [true, (bool)$padraoBarras[$j]];
                $elementos[] = [false, (bool)$padraoEspacos[$j]];
            }
        }

        // Fim: barra larga, espaço estreito, barra estreita.
        $elementos[] = [true, true];
        $elementos[] = [false, false];
        $elementos[] = [true, false];

        return $elementos;
    }

    /**
     * Desenha o código de barras em $im (recurso GD já existente).
     *
     * @param string $digitos     Somente dígitos, quantidade PAR (ex.: 44 para boletos).
     * @param int    $x           Canto esquerdo (px, respeita a quiet zone à esquerda automaticamente).
     * @param int    $y           Topo do código (px).
     * @param int    $larguraMax  Largura máxima disponível (px) — a largura do módulo estreito é calculada para caber.
     * @param int    $altura      Altura das barras (px).
     * @param int    $cor         Cor GD (imagecolorallocate) das barras.
     * @return int Largura efetivamente usada (px), incluindo quiet zones.
     */
    public static function desenhar($im, string $digitos, int $x, int $y, int $larguraMax, int $altura, int $cor): int
    {
        $digitos = preg_replace('/\D/', '', $digitos);
        if (strlen($digitos) % 2 !== 0) {
            throw new InvalidArgumentException('BarcodeITF requer quantidade par de dígitos, recebido: ' . strlen($digitos));
        }
        if ($digitos === '') return 0;

        $elementos = self::montarElementos($digitos);

        // Conta unidades estreitas totais (largo = 2.5x estreito, padrão Febraban/ITF).
        $razaoLargoEstreito = 2.5;
        $unidadesTotais = 0.0;
        foreach ($elementos as [$ehBarra, $ehLargo]) {
            $unidadesTotais += $ehLargo ? $razaoLargoEstreito : 1.0;
        }

        $quietZoneUnidades = 10; // quiet zone mínima recomendada (cada lado) em módulos estreitos
        $unidadesComQuietZones = $unidadesTotais + (2 * $quietZoneUnidades);
        $larguraModuloEstreito = max(1.0, $larguraMax / $unidadesComQuietZones);

        // Arredonda pela posição IDEAL acumulada (float), não por incremento —
        // arredondar cada elemento isoladamente e somar os arredondados deriva
        // (~250 elementos, cada um podendo "sobrar" até 0,5px) e o código de
        // barras acaba ultrapassando $larguraMax em várias dezenas de pixels.
        $posicaoIdeal = (float)$quietZoneUnidades * $larguraModuloEstreito;
        $xAnterior    = $x + (int)round($posicaoIdeal);
        foreach ($elementos as [$ehBarra, $ehLargo]) {
            $posicaoIdeal += ($ehLargo ? $razaoLargoEstreito : 1.0) * $larguraModuloEstreito;
            $xAtual         = $x + (int)round($posicaoIdeal);
            $larguraElemento = max(1, $xAtual - $xAnterior);
            if ($ehBarra) {
                imagefilledrectangle($im, $xAnterior, $y, $xAnterior + $larguraElemento - 1, $y + $altura, $cor);
            }
            $xAnterior = $xAtual;
        }

        return (int)round($unidadesComQuietZones * $larguraModuloEstreito);
    }
}
