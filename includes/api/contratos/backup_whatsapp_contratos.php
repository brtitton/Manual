<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

$backupDir = __DIR__ . '/../../../includes/backups';
if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Não foi possível criar o diretório de backups.']);
    exit;
}

try {
    $db   = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new Exception('Erro de conexão.');
    }

    $stmt = $conn->query('SELECT * FROM whatsapp_contratos ORDER BY id ASC');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $columns = $rows ? array_keys($rows[0]) : [];
    $colList = $columns ? implode(', ', array_map(fn($c) => "`$c`", $columns)) : '';

    function _backup_sql_escape($v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        return "'" . str_replace(["\\", "'", "\n", "\r"], ["\\\\", "\\'", "\\n", "\\r"], (string)$v) . "'";
    }

    $lines = [];
    $lines[] = '-- Backup whatsapp_contratos gerado em ' . date('Y-m-d H:i:s');
    $lines[] = '-- Sistema: GLPI/COHAB';
    $lines[] = '';
    $lines[] = 'SET FOREIGN_KEY_CHECKS=0;';
    $lines[] = '';
    $lines[] = 'DELETE FROM `whatsapp_contratos`;';
    $lines[] = '';

    foreach ($rows as $row) {
        $values = array_map('_backup_sql_escape', array_values($row));
        $lines[] = 'INSERT INTO `whatsapp_contratos` (' . $colList . ') VALUES (' . implode(', ', $values) . ');';
    }

    $lines[] = '';
    $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';

    $filename = 'whatsapp_contratos_' . date('Ymd_His') . '.sql';
    $filepath = $backupDir . '/' . $filename;
    $written  = file_put_contents($filepath, implode("\n", $lines), LOCK_EX);

    if ($written === false) {
        throw new Exception('Falha ao escrever arquivo de backup.');
    }

    // Mantém apenas os 20 backups mais recentes
    $arquivos = glob($backupDir . '/whatsapp_contratos_*.sql') ?: [];
    usort($arquivos, fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($arquivos, 20) as $antigo) {
        @unlink($antigo);
    }

    $content = file_get_contents($filepath);
    if ($content === false) {
        throw new Exception('Falha ao ler arquivo de backup gerado.');
    }

    echo json_encode([
        'success'   => true,
        'message'   => 'Backup salvo: ' . $filename,
        'filename'  => $filename,
        'registros' => count($rows),
        'content'   => base64_encode($content),
    ]);
} catch (Throwable $e) {
    error_log('[backup_whatsapp_contratos] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao gerar backup.']);
}
