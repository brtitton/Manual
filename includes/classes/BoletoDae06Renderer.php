<?php
/**
 * BoletoDae06Renderer — preenche o modelo DAE 6 (COHAB/MG, arquivos
 * "Boleto_6_*.pdf", com "Vencimento"/"Valor a pagar" em caixas destacadas e
 * uma única linha digitável) e gera um PDF.
 *
 * Coordenadas calibradas para includes/modelos/modelo_6.png (826x1169px —
 * resolução NATIVA da imagem embutida nos PDFs reais deste modelo, ~100dpi.
 * O modelo_06.jpg fornecido pelo usuário (2481x3508) tem corte/margem
 * diferentes da imagem que o sistema realmente usa — testado e descartado
 * em 04/07/2026 por desalinhar todos os campos; a imagem nativa extraída
 * direto do PDF é a única que bate com as coordenadas de texto.
 *
 * Tamanhos de fonte calibrados para impressão em A4 real — como a imagem é
 * só ~100dpi, um tamanho em pixel "pequeno" (ex.: 5px) já corresponde a
 * ~3,6pt impresso (ilegível). Ajustado em 04/07/2026 após feedback de
 * impressão real: fontes maiores, caixa "Vencimento" centralizada e caixa
 * "Valor a pagar" com âncora de alinhamento à direita corrigida (a caixa
 * vai de x=634 a x=751 — a âncora antiga em x=618 ficava FORA da caixa).
 * Bordas das caixas identificadas por varredura de pixel em 04/07/2026.
 */
require_once __DIR__ . '/BarcodeITF.php';

class BoletoDae06Renderer
{
    private string $templatePath;

    /**
     * Código de barras gráfico (ITF) — desenhado dentro da caixa "canhoto"
     * entre as 2 vias (mesma caixa onde a linha digitável já se repete em
     * texto), logo abaixo dela. Caixa confirmada por varredura de pixel:
     * borda esquerda real em x=62 (não 0 como assumido antes), y=746 a
     * y=833. Ajustado em 05/07/2026: ancorado perto da borda esquerda (não
     * mais centralizado) — a margem esquerda tinha folga demais; largura e
     * altura do código continuam as mesmas.
     */
    private const BARCODE_X = 66;
    private const BARCODE_Y = 785;
    private const BARCODE_LARGURA_MAX = 680;
    private const BARCODE_ALTURA = 38;

    /** Campos alinhados à ESQUERDA — [x, y, tamanho_fonte]. */
    private const CAMPOS = [
        'validade'              => [[479, 42, 9]],
        'tipo'                  => [[511, 70, 9], [511, 924, 9]],
        'numero_identificacao'  => [[593, 70, 9], [593, 924, 9]],
        'nome_titular'          => [[85, 108, 10], [85, 982, 10]],
        'mes_ano_referencia'    => [[511, 138, 9]],
        'endereco'              => [[85, 141, 9], [85, 1014, 9]],
        'cidade'                => [[85, 169, 9], [85, 1049, 9]],
        'uf'                    => [[315, 169, 9], [315, 1049, 9]],
        'cep'                   => [[372, 169, 9], [356, 1049, 9]],
        'numero_documento'      => [[536, 169, 9], [536, 982, 9]],
        'contrato'              => [[167, 244, 9]],
        'vencimento_canhoto'    => [[495, 886, 9]],
        'numero_prestacao'      => [[315, 269, 9]],
        'prazo_financiamento'   => [[315, 291, 9]],
        'indice_reajuste'       => [[241, 312, 9]],
        'plano'                 => [[208, 340, 9]],
        'mes_reajuste'          => [[241, 362, 9]],
        'periodo_fgts'          => [[241, 387, 9]],
        'linha_digitavel'       => [[200, 624, 11]],
    ];

    /**
     * Campo(s) CENTRALIZADO(S) na caixa — [x_centro, y, tamanho_fonte].
     * total/valor_a_pagar(2ª via): caixas estreitas de valor sem espaço
     * sobrando para alinhar à direita com folga — centralizadas e com fonte
     * padronizada (13px) entre si. Coordenadas por varredura de pixel:
     * caixa TOTAL da 1ª via vai de x=452 a x=772 (rótulo ocupa até ~x=532);
     * coluna de valor da 2ª via (VALOR/ACRÉSCIMOS/JUROS/TOTAL) vai de
     * x=565 a x=758.
     */
    private const CAMPOS_CENTRO = [
        'vencimento'               => [[692, 253, 15]],
        'total'                    => [[652, 680, 13], [662, 1113, 13]],
        'valor_a_pagar_2'          => [[662, 1009, 13]],
        'linha_digitavel_canhoto'  => [[415, 768, 11]],
    ];

    /**
     * Campos MONETÁRIOS — alinhados à DIREITA; [x_direita, y, tamanho_fonte].
     * valor_a_pagar: caixa vai de x=634 a x=751 — âncora em 743 (751-8 de
     * respiro), não mais 618 (que ficava fora da caixa).
     */
    private const CAMPOS_DIREITA = [
        'prestacao_valor'       => [[600, 244, 9]],
        'seguro'                => [[600, 269, 9]],
        'taxa_adm'              => [[600, 291, 9]],
        'fcvs'                  => [[600, 321, 9]],
        'fgts'                  => [[600, 340, 9]],
        'juros_correcao'        => [[600, 362, 9]],
        'complemento_devolucao' => [[600, 387, 9]],
        'valor_a_pagar'         => [[743, 317, 15]],
    ];

    public function __construct(?string $templatePath = null)
    {
        $this->templatePath = $templatePath ?? __DIR__ . '/../modelos/modelo_6.png';
        if (!is_file($this->templatePath)) {
            throw new RuntimeException('Modelo de boleto (modelo 6) não encontrado: ' . $this->templatePath);
        }
    }

    /**
     * @param array<string,string> $dados Valores por campo (ver CAMPOS/CAMPOS_CENTRO/CAMPOS_DIREITA).
     *   'vencimento_canhoto' não vem do parser — preenchido aqui a partir de 'vencimento'.
     * @return string Caminho do PNG composto (chamador decide se converte a PDF)
     */
    public function compor(array $dados): string
    {
        $dados['vencimento_canhoto']       ??= $dados['vencimento'] ?? '';
        $dados['valor_a_pagar_2']          ??= $dados['valor_a_pagar'] ?? '';
        $dados['linha_digitavel_canhoto']  ??= $dados['linha_digitavel'] ?? '';

        $im = imagecreatefrompng($this->templatePath);
        if (!$im) {
            throw new RuntimeException('Falha ao abrir o modelo de boleto (modelo 6).');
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

        $codBarras = preg_replace('/\D/', '', (string)($dados['cod_barras'] ?? $dados['linha_digitavel'] ?? ''));
        if ($codBarras !== '' && strlen($codBarras) % 2 === 0) {
            BarcodeITF::desenhar($im, $codBarras, self::BARCODE_X, self::BARCODE_Y, self::BARCODE_LARGURA_MAX, self::BARCODE_ALTURA, $preto);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dae6_') . '.png';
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
            imagestring($im, 3, $x, $y - 8, $valor, $cor);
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
