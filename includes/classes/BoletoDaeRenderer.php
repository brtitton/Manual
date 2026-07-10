<?php
/**
 * BoletoDaeRenderer — preenche o modelo DAE (Documento de Arrecadação
 * Estadual, COHAB/MG) com os dados de um contrato e gera um PDF.
 *
 * Usa GD para escrever o texto sobre o modelo (imagem) e o FPDF (vendor/) só
 * para empacotar o resultado final num PDF de 1 página. As coordenadas são
 * calibradas para includes/modelos/modelo_1_a4.png (1240x1656px, gerado a
 * partir do scan original em alta resolução) — se o arquivo do modelo for
 * trocado, as coordenadas em CAMPOS precisam ser recalibradas.
 *
 * Campos aceitos em preencher() — todos opcionais, mas nome/endereco/
 * municipio/valor_total/vencimento são os essenciais do DAE:
 *   nome, endereco, municipio, uf, cep, mes_ano_referencia, numero_documento,
 *   prt, vencimento, enc_mensal, dif_prestacao, fgts_sub, acres_abat,
 *   onus_atraso, total_a_pagar, linha_digitavel
 */
require_once __DIR__ . '/BarcodeITF.php';

class BoletoDaeRenderer
{
    private string $templatePath;

    /**
     * Código de barras gráfico (ITF) — desenhado no espaço em branco da
     * faixa "ATENÇÃO Sr. Caixa" da 1ª via, logo abaixo da linha digitável e
     * do texto de instrução (identificado por varredura de pixel: a faixa
     * vai de y=910 a y=974, texto ocupa só até ~y=930).
     */
    private const BARCODE_X = 15;
    private const BARCODE_Y = 938;
    private const BARCODE_LARGURA_MAX = 1100;
    private const BARCODE_ALTURA = 30;

    /**
     * Campos alinhados à ESQUERDA — [x, y, tamanho_fonte] no espaço do
     * template (1240x1656px). Cada chave pode ter mais de uma posição: o
     * modelo tem 2 vias idênticas (1ª via contribuinte / 2ª via banco) e
     * nome/endereço/município/UF/CEP se repetem em ambas (offset vertical
     * de +1100px entre as vias, calibrado via grid-overlay).
     */
    private const CAMPOS = [
        'nome'                => [[15, 187, 12], [15, 1287, 12]],
        'endereco'            => [[15, 250, 11], [15, 1350, 11]],
        'municipio'           => [[15, 312, 11], [15, 1412, 11]],
        'uf'                  => [[470, 312, 11], [470, 1412, 11]],
        'cep'                 => [[540, 312, 11], [540, 1412, 11]],
        'mes_ano_referencia'  => [[660, 250, 11]],
        'numero_documento'    => [[660, 312, 11]],
        'prt'                 => [[10, 470, 10]],
        'vencimento'          => [[70, 470, 10]],
        'linha_digitavel'     => [[15, 918, 10], [15, 1485, 9]],
    ];

    /**
     * Campos MONETÁRIOS — alinhados à DIREITA (evita estourar a coluna
     * quando o valor tem mais dígitos do que o testado). [x_direita, y,
     * tamanho_fonte]. acres_abat/onus_atraso/total_a_pagar também
     * preenchem os campos análogos da 2ª via (ACRÉSCIMOS/JUROS/TOTAL).
     */
    private const CAMPOS_DIREITA = [
        'enc_mensal'          => [[325, 470, 10]],
        'dif_prestacao'       => [[485, 470, 10]],
        'fgts_sub'            => [[650, 470, 10]],
        'acres_abat'          => [[815, 470, 10], [1225, 1450, 10]],
        'onus_atraso'         => [[1040, 470, 10], [1225, 1525, 10]],
        'total_a_pagar'       => [[1225, 470, 11], [1225, 1412, 11]],
        'total'               => [[1225, 1012, 13], [1225, 1615, 14]],
    ];

    public function __construct(?string $templatePath = null, ?string $modelo = null)
    {
        if ($templatePath !== null) {
            $this->templatePath = $templatePath;
        } else {
            $modelo = strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$modelo));
            $candidato = __DIR__ . '/../modelos/modelo_' . $modelo . '_a4.png';
            $this->templatePath = is_file($candidato) ? $candidato : __DIR__ . '/../modelos/modelo_1_a4.png';
        }
        if (!is_file($this->templatePath)) {
            throw new RuntimeException('Modelo de boleto não encontrado: ' . $this->templatePath);
        }
    }

    /**
     * @param array<string,string> $dados Valores por campo (ver CAMPOS)
     * @return string Caminho do PNG composto (chamador decide se converte a PDF)
     */
    public function compor(array $dados): string
    {
        $im = imagecreatefrompng($this->templatePath);
        if (!$im) {
            throw new RuntimeException('Falha ao abrir o modelo de boleto.');
        }

        $preto = imagecolorallocate($im, 0, 0, 0);
        // Reaproveita fonte já usada no projeto (includes/webfonts) — evita
        // empacotar mais uma fonte só para isso.
        $fonte = __DIR__ . '/../webfonts/OpenSans-Regular.ttf';
        $usaTtf = is_file($fonte);

        foreach (self::CAMPOS as $campo => $posicoes) {
            $valor = trim((string)($dados[$campo] ?? ''));
            if ($valor === '') continue;
            foreach ($posicoes as [$x, $y, $tamanho]) {
                $this->desenharTexto($im, $fonte, $usaTtf, $valor, $x, $y, $tamanho, false, $preto);
            }
        }

        foreach (self::CAMPOS_DIREITA as $campo => $posicoes) {
            $valor = trim((string)($dados[$campo] ?? ''));
            if ($valor === '') continue;
            foreach ($posicoes as [$xDireita, $y, $tamanho]) {
                $this->desenharTexto($im, $fonte, $usaTtf, $valor, $xDireita, $y, $tamanho, true, $preto);
            }
        }

        // linha_digitavel pode trazer 2 códigos separados por "/" (fluxo
        // Correios, quando há validade estendida) — usa só o primeiro.
        $linhaBruta = (string)($dados['cod_barras'] ?? $dados['linha_digitavel'] ?? '');
        $primeiroCodigo = explode('/', $linhaBruta)[0];
        $codBarras = preg_replace('/\D/', '', $primeiroCodigo);
        if ($codBarras !== '' && strlen($codBarras) % 2 === 0) {
            BarcodeITF::desenhar($im, $codBarras, self::BARCODE_X, self::BARCODE_Y, self::BARCODE_LARGURA_MAX, self::BARCODE_ALTURA, $preto);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dae_') . '.png';
        imagepng($im, $tmp);
        imagedestroy($im);

        return $tmp;
    }

    /**
     * Desenha $valor em ($x,$y). Quando $alinhaDireita=true, $x é tratado
     * como a borda DIREITA da coluna — o texto é deslocado para a esquerda
     * pela sua própria largura, evitando estourar a coluna com valores
     * maiores (mais dígitos) do que os testados originalmente.
     */
    private function desenharTexto($im, string $fonte, bool $usaTtf, string $valor, int $x, int $y, int $tamanho, bool $alinhaDireita, int $cor): void
    {
        if ($alinhaDireita) {
            if ($usaTtf) {
                $bbox = imagettfbbox($tamanho, 0, $fonte, $valor);
                $largura = abs($bbox[2] - $bbox[0]);
            } else {
                $largura = strlen($valor) * imagefontwidth(5);
            }
            $x -= (int)$largura;
        }

        if ($usaTtf) {
            imagettftext($im, $tamanho, 0, $x, $y, $cor, $fonte, $valor);
        } else {
            // Fallback sem TTF: fonte bitmap interna do GD (sem acento correto,
            // mas nunca falha por falta de arquivo de fonte).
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
