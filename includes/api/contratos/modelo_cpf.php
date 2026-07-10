<?php
/**
 * modelo_cpf.php — Gera e baixa o modelo .xlsx padrão para importação de CPFs.
 * Colunas na MESMA ordem esperada por importar_cpf.php: a chave composta
 * CODEMP|REGIAO|NUCLEO|CONTRATO casa com o N° Contrato dos registros.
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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$headers = ['CODEMP', 'REGIAO', 'NUCLEO', 'CONTRATO', 'DATU_CGC_CPF', 'STATUS'];
$exemplo = ['2', '6', '33', '000000008-2', '12345678901', 'Ativo'];

$ss    = new Spreadsheet();
$sheet = $ss->getActiveSheet();
$sheet->setTitle('CPFs');

$col = 1;
foreach ($headers as $h) {
    $sheet->setCellValueByColumnAndRow($col, 1, $h);
    $col++;
}

$lastCol   = Coordinate::stringFromColumnIndex(count($headers));
$headStyle = $sheet->getStyle("A1:{$lastCol}1");
$headStyle->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$headStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('16A34A');

$col = 1;
foreach ($exemplo as $v) {
    $sheet->setCellValueExplicitByColumnAndRow($col, 2, $v, DataType::TYPE_STRING);
    $col++;
}

for ($c = 1; $c <= count($headers); $c++) {
    $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
}
$sheet->freezePane('A2');

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="modelo_cpfs_importacao.xlsx"');
header('Cache-Control: max-age=0');

(new Xlsx($ss))->save('php://output');
exit;
