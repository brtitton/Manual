<?php
/**
 * BoletoDae05Renderer — preenche o modelo DAE 5 (COHAB/MG, arquivos
 * "Boleto_5_*.pdf", modelo com histórico do financiamento + demonstrativo de
 * encargos + linhas digitáveis com/sem desconto) e gera um PDF.
 *
 * Coordenadas calibradas para includes/modelos/modelo_5.png (2482x3508px,
 * extraído do PDF original fornecido pelo usuário) a partir das posições
 * exatas (x,y) confirmadas em 3 arquivos reais via BoletoModelo5Parser — se
 * o modelo visual mudar, as coordenadas em CAMPOS/CAMPOS_DIREITA precisam
 * ser recalibradas. Fontes aumentadas e texto/código de barras separados
 * verticalmente em 05/07/2026 (estavam sobrepondo dentro das caixas
 * "Pagamento SEM/COM desconto").
 */
require_once __DIR__ . '/BarcodeITF.php';

class BoletoDae05Renderer
{
    private string $templatePath;

    /**
     * Código de barras gráfico (ITF) — um código DENTRO de cada caixa
     * "Pagamento SEM/COM desconto", ABAIXO da linha digitável em texto (que
     * também mora nesta caixa) — antes as duas coordenadas quase coincidiam
     * e o código de barras cobria o texto. Mais ALTO e mais ESTREITO (não
     * mais esticado na largura toda da caixa) e centralizado nela. Caixas
     * confirmadas por varredura de pixel em 05/07/2026: ambas vão de x=184
     * a x=2302; "SEM desconto" tem a área em branco (abaixo do rótulo/Data
     * Limite) de y=2862 a y=3062; "COM desconto" de y=3239 a y=3454.
     */
    private const BARCODE_CENTRO_X    = 1243;
    private const BARCODE_LARGURA_MAX = 1300;
    private const BARCODE_ALTURA      = 110;
    private const BARCODE_Y_SEM       = 2935;
    private const BARCODE_Y_COM       = 3312;

    /** Linha digitável (texto) DENTRO da caixa de pagamento — acima do código de barras, centralizada. */
    private const LINHA_PGTO_CENTRO_X = 1243;
    private const LINHA_PGTO_TAMANHO  = 22;
    private const LINHA_PGTO_Y_SEM    = 2900;
    private const LINHA_PGTO_Y_COM    = 3277;

    /**
     * Campos alinhados à ESQUERDA — [x, y, tamanho_fonte]. Coordenadas
     * recalculadas a partir da matriz "cm" real de posicionamento da imagem
     * de fundo no PDF original (594.709 0 0 747.213 -20.126 91.843 cm),
     * pois a imagem NÃO ocupa a página inteira — usar escala/offset da
     * página diretamente gera desalinhamento crescente de cima para baixo.
     */
    private const CAMPOS = [
        'tipo'                 => [[1562, 244, 19]],
        'numero_identificacao' => [[1783, 244, 19], [1783, 2124, 19]],
        'nome_titular'         => [[291, 322, 21], [291, 2248, 21]],
        'endereco'             => [[291, 420, 20], [291, 2347, 20]],
        'mes_ano_referencia'   => [[1562, 436, 19], [1562, 2225, 19]],
        'cidade'               => [[282, 525, 19], [282, 2456, 19]],
        'uf'                   => [[970, 525, 19], [995, 2456, 19]],
        'cep'                  => [[1118, 525, 19], [1118, 2456, 19]],
        'numero_documento'     => [[1610, 525, 19]],
        /*
         * HISTÓRICO — todas na MESMA coluna x=760 (05/07/2026: antes cada
         * campo usava a posição exata do PDF original, que varia bastante
         * de um campo pro outro — "solto"/desalinhado. x=760 foi calculado
         * para ficar sempre à direita do rótulo mais longo da coluna
         * ("ÍNDICE REAJUSTE PRESTAÇÃO DO MÊS", termina em x=708).
         */
        'contrato'             => [[760, 704, 19]],
        'numero_prestacao'     => [[760, 778, 19]],
        'vencimento'           => [[760, 829, 19]],
        'prazo_financiamento'  => [[760, 902, 19]],
        'indice_reajuste'      => [[760, 980, 19]],
        'plano'                => [[760, 1031, 19]],
        'mes_reajuste'         => [[760, 1105, 19]],
        'linha_sem_desconto'   => [[1020, 1516, 21]],
        'linha_com_desconto'   => [[1020, 1569, 21]],
        'data_sem_desconto'    => [[1118, 2846, 27]],
        'data_com_desconto'    => [[1118, 3224, 27]],
    ];

    /**
     * Campo(s) CENTRALIZADO(S) na caixa — [x_centro, y, tamanho_fonte].
     * data_sem/com_desconto_topo e valor_sem/com_desconto_topo: caixas
     * "DATA VALIDADE X VALOR / X VALOR" (1ª e 2ª via) — coluna de data
     * (rótulo) vai de x=1334 a x=1728, coluna de valor de x=1728 a
     * x=2278 — antes a data ficava perto da esquerda da 1ª coluna e o
     * valor perto da esquerda da 2ª, sem alinhamento consistente entre si.
     */
    private const CAMPOS_CENTRO = [
        'linha_sem_desconto_pgto' => [[self::LINHA_PGTO_CENTRO_X, self::LINHA_PGTO_Y_SEM, self::LINHA_PGTO_TAMANHO]],
        'linha_com_desconto_pgto' => [[self::LINHA_PGTO_CENTRO_X, self::LINHA_PGTO_Y_COM, self::LINHA_PGTO_TAMANHO]],
        'data_sem_desconto_topo'  => [[1531, 1695, 19], [1531, 2377, 19]],
        'data_com_desconto_topo'  => [[1531, 1796, 19], [1531, 2456, 19]],
        'valor_sem_desconto_topo' => [[2003, 1702, 20], [2003, 2381, 20]],
        'valor_com_desconto_topo' => [[2003, 1803, 20], [2003, 2460, 20]],
    ];

    /** Campos MONETÁRIOS — alinhados à DIREITA; [x_direita, y, tamanho_fonte]. */
    private const CAMPOS_DIREITA = [
        'prestacao_valor'     => [[1931, 778, 19]],
        'seguro'              => [[1931, 829, 19]],
        'taxa_adm'            => [[1931, 902, 19]],
        'fcvs'                => [[1931, 980, 19]],
        'fgts'                => [[1931, 1055, 19]],
        'juros_correcao'      => [[1931, 1109, 19]],
        'valor_sem_desconto'  => [[1635, 2853, 29]],
        'valor_com_desconto'  => [[1808, 3231, 29]],
    ];

    public function __construct(?string $templatePath = null)
    {
        $this->templatePath = $templatePath ?? __DIR__ . '/../modelos/modelo_5.png';
        if (!is_file($this->templatePath)) {
            throw new RuntimeException('Modelo de boleto (modelo 5) não encontrado: ' . $this->templatePath);
        }
    }

    /**
     * @param array<string,string> $dados Valores por campo (ver CAMPOS/CAMPOS_CENTRO/CAMPOS_DIREITA).
     *   Campos "_pgto"/"_topo" não vêm do parser — preenchidos aqui a partir dos originais.
     * @return string Caminho do PNG composto (chamador decide se converte a PDF)
     */
    public function compor(array $dados): string
    {
        $dados['linha_sem_desconto_pgto'] ??= $dados['linha_sem_desconto'] ?? '';
        $dados['linha_com_desconto_pgto'] ??= $dados['linha_com_desconto'] ?? '';
        $dados['data_sem_desconto_topo']  ??= $dados['data_sem_desconto'] ?? '';
        $dados['data_com_desconto_topo']  ??= $dados['data_com_desconto'] ?? '';
        $dados['valor_sem_desconto_topo'] ??= $dados['valor_sem_desconto'] ?? '';
        $dados['valor_com_desconto_topo'] ??= $dados['valor_com_desconto'] ?? '';

        $im = imagecreatefrompng($this->templatePath);
        if (!$im) {
            throw new RuntimeException('Falha ao abrir o modelo de boleto (modelo 5).');
        }

        $preto  = imagecolorallocate($im, 0, 0, 0);
        $fonte  = __DIR__ . '/../webfonts/OpenSans-Regular.ttf';
        $usaTtf = is_file($fonte);

        foreach (self::CAMPOS as $campo => $posicoes) {
            $valor = trim((string)($dados[$campo] ?? ''));
            if ($valor === '') continue;
            foreach ($posicoes as [$x, $y, $tamanho]) {
                $this->desenharTexto($im, $fonte, $usaTtf, $valor, $x, $y, $tamanho, 'esquerda', $preto);
            }
        }

        foreach (self::CAMPOS_CENTRO as $campo => $posicoes) {
            $valor = trim((string)($dados[$campo] ?? ''));
            if ($valor === '') continue;
            foreach ($posicoes as [$xCentro, $y, $tamanho]) {
                $this->desenharTexto($im, $fonte, $usaTtf, $valor, $xCentro, $y, $tamanho, 'centro', $preto);
            }
        }

        foreach (self::CAMPOS_DIREITA as $campo => $posicoes) {
            $valor = trim((string)($dados[$campo] ?? ''));
            if ($valor === '') continue;
            foreach ($posicoes as [$xDireita, $y, $tamanho]) {
                $this->desenharTexto($im, $fonte, $usaTtf, $valor, $xDireita, $y, $tamanho, 'direita', $preto);
            }
        }

        $barcodeX = self::BARCODE_CENTRO_X - (int)round(self::BARCODE_LARGURA_MAX / 2);

        $codSem = preg_replace('/\D/', '', (string)($dados['linha_sem_desconto'] ?? ''));
        if ($codSem !== '' && strlen($codSem) % 2 === 0) {
            BarcodeITF::desenhar($im, $codSem, $barcodeX, self::BARCODE_Y_SEM, self::BARCODE_LARGURA_MAX, self::BARCODE_ALTURA, $preto);
        }
        $codCom = preg_replace('/\D/', '', (string)($dados['linha_com_desconto'] ?? ''));
        if ($codCom !== '' && strlen($codCom) % 2 === 0) {
            BarcodeITF::desenhar($im, $codCom, $barcodeX, self::BARCODE_Y_COM, self::BARCODE_LARGURA_MAX, self::BARCODE_ALTURA, $preto);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dae5_') . '.png';
        imagepng($im, $tmp);
        imagedestroy($im);

        return $tmp;
    }

    private function desenharTexto($im, string $fonte, bool $usaTtf, string $valor, int $x, int $y, int $tamanho, string $alinhamento, int $cor): void
    {
        if ($alinhamento !== 'esquerda') {
            if ($usaTtf) {
                $bbox = imagettfbbox($tamanho, 0, $fonte, $valor);
                $largura = abs($bbox[2] - $bbox[0]);
            } else {
                $largura = strlen($valor) * imagefontwidth(5);
            }
            $x -= $alinhamento === 'centro' ? (int)round($largura / 2) : (int)$largura;
        }

        if ($usaTtf) {
            imagettftext($im, $tamanho, 0, $x, $y, $cor, $fonte, $valor);
        } else {
            imagestring($im, 5, $x, $y - 12, $valor, $cor);
        }
    }

    /** Compõe e empacota num PDF de 1 página (A4), retornando os bytes do PDF. */
    public function gerarPdf(array $dados): string
    {
        require_once __DIR__ . '/../../vendor/autoload.php';

        $png = $this->compor($dados);
        try {
            [$w, $h] = getimagesize($png);
            $pdf = new FPDF('P', 'mm', 'A4');
            $pdf->SetAutoPageBreak(false);
            $pdf->AddPage();
            $pdf->Image($png, 0, 0, 210, 210 * $h / $w);
            return $pdf->Output('S');
        } finally {
            @unlink($png);
        }
    }
}
