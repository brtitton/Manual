<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_start_session();

security_require_manage_scheduled_tasks_json();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('Arquivo inválido');
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare("SELECT last_output_path FROM scheduled_tasks WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $relative = (string)$stmt->fetchColumn();

    if ($relative === '') {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    $base = realpath(__DIR__ . '/../../..');
    $file = realpath($base . '/' . ltrim(str_replace('\\', '/', $relative), '/'));
    $allowedRoots = [
        realpath($base . '/includes/exports/scheduled_reports'),
        realpath($base . '/includes/exports/version_manifest'),
        realpath($base . '/backup/scheduled'),
    ];

    $allowed = false;
    foreach ($allowedRoots as $root) {
        if ($root && $file && strpos($file, $root) === 0) {
            $allowed = true;
            break;
        }
    }

    if (!$allowed || !$file || !is_file($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mime = $ext === 'csv'
        ? 'text/csv; charset=UTF-8'
        : ($ext === 'json' ? 'application/json; charset=UTF-8' : 'application/sql; charset=UTF-8');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($file)) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
} catch (Throwable $e) {
    error_log('Erro ao baixar saída de tarefa: ' . $e->getMessage());
    http_response_code(500);
    exit('Erro ao baixar arquivo');
}
