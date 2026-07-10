<?php
/**
 * modelo_planilha.php — Gera e baixa o modelo .xlsx padrão para importação de
 * contratos (aba única, cabeçalho na 1ª linha, dados a partir da 2ª).
 * Mantém a MESMA ordem de colunas esperada por importar_planilha.php.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
security_require_login_redirect('../../../Index.php');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit('Acesso negado.');
}

require_once __DIR__ . '/../../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;

$headers = [
    'Protocolo', 'N° Contrato', 'Autorização', 'Meio de envio', 'Nome',
    'WhatsApp', 'Telefone', 'Tel. 1', 'Tel. 2', 'Tel. 3', 'E-mail', 'E-mail 2',
];

$exemplo = [
    '0015-2509250000060', '000.001.0187.000000076-4', 'Sim', 'WhatsApp e E-mail',
    'FULANO DE TAL DA SILVA', '35999998888', '3533334444', '', '', '',
    'fulano@exemplo.com', '',
];

$ss    = new Spreadsheet();
$sheet = $ss->getActiveSheet();
$sheet->setTitle('Contratos');

// Cabeçalho
$col = 1;
foreach ($headers as $h) {
    $sheet->setCellValueByColumnAndRow($col, 1, $h);
    $col++;
}

// Estilo do cabeçalho (negrito + fundo verde do tema)
$lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
$headStyle = $sheet->getStyle("A1:{$lastColLetter}1");
$headStyle->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$headStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('16A34A');

// Linha de exemplo
$col = 1;
foreach ($exemplo as $v) {
    $sheet->setCellValueExplicitByColumnAndRow(
        $col, 2, $v,
        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
    );
    $col++;
}

// Auto-largura
for ($c = 1; $c <= count($headers); $c++) {
    $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
}

// Congela cabeçalho
$sheet->freezePane('A2');

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="modelo_contratos_importacao.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($ss);
$writer->save('php://output');
exit;
