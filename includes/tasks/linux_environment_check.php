<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI.' . PHP_EOL);
}

require_once __DIR__ . '/../classes/ServerCheck.php';

$result = ServerCheck::run();
$root = $result['project_root'];

echo 'GLPI - Checklist Linux' . PHP_EOL;
echo 'Projeto: ' . $root . PHP_EOL;
echo 'PHP CLI: ' . $result['php_version'] . PHP_EOL;
echo PHP_EOL;

foreach ($result['items'] as $item) {
    $status = strtoupper($item['status'] === 'warning' ? 'AVISO' : ($item['status'] === 'ok' ? 'OK' : 'ERRO'));
    echo '[' . $status . '] ' . $item['group'] . ' / ' . $item['label'] . ' - ' . $item['message'] . PHP_EOL;
}

echo PHP_EOL . 'Cron esperado' . PHP_EOL;
echo $result['cron'] . PHP_EOL;

echo PHP_EOL . 'Checklist concluído.' . PHP_EOL;
