<?php
require_once __DIR__ . '/bi_auth.php';
require_once __DIR__ . '/BIEngine.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$conn = bi_require_access();
$tabela = isset($_GET['tabela']) ? $_GET['tabela'] : 'chamados';
$meta = BIEngine::tableMeta($conn, $tabela);

$data = BIEngine::extrair($conn, $tabela, $_GET);

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheetTitle = substr(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $meta['label']), 0, 31);
$sheet->setTitle($sheetTitle ?: 'Extracao');

if (!empty($data)) {
    $sheet->fromArray(array_keys($data[0]), NULL, 'A1');
    $sheet->fromArray($data, NULL, 'A2');
    $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
    foreach (range('A', $sheet->getHighestColumn()) as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
} else {
    $sheet->setCellValue('A1', 'Nenhum dado encontrado para os filtros informados.');
}

$writer = new Xlsx($spreadsheet);

// 🔴 IMPORTANTE: nenhum echo antes disso!
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
$fileTable = preg_replace('/[^a-zA-Z0-9_]+/', '_', $tabela);
header('Content-Disposition: attachment;filename="extracao_' . $fileTable . '_' . date('Ymd_His') . '.xlsx"');
header('Cache-Control: max-age=0');

$writer->save('php://output');
exit;
