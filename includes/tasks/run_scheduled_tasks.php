<?php
require_once __DIR__ . '/../classes/ScheduledTasks.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI.');
}

$lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'glpi_scheduled_tasks.lock';
$lock = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo 'Executor já está em andamento.' . PHP_EOL;
    exit(0);
}

try {
    $service = new ScheduledTasks();
    $results = $service->runDue();
} catch (Throwable $e) {
    error_log('[SCHEDULED_TASKS] ' . $e->getMessage());
    echo '[ERRO] ' . $e->getMessage() . PHP_EOL;
    flock($lock, LOCK_UN);
    fclose($lock);
    exit(1);
}

foreach ($results as $result) {
    echo '[' . ($result['success'] ? 'OK' : 'ERRO') . '] Tarefa #' . $result['id'] . ' - ' . $result['message'] . PHP_EOL;
}

if (!$results) {
    echo 'Nenhuma tarefa pendente.' . PHP_EOL;
}

flock($lock, LOCK_UN);
fclose($lock);
