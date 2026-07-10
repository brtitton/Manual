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

$input   = json_decode(file_get_contents('php://input'), true) ?? [];
$filename = preg_replace('/[^a-zA-Z0-9_.\-]/', '', basename((string)($input['filename'] ?? '')));

// Aceita o snapshot manual (whatsapp_contratos_YYYYMMDD_HHMMSS.sql) e também
// os backups automáticos (whatsapp_contratos_auto_antes_upload_... e
// _auto_antes_restaurar_...), que também aparecem na lista do servidor.
if ($filename === '' || !preg_match('/^whatsapp_contratos_[a-z_]*\d{8}_\d{6}\.sql$/', $filename)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Arquivo de backup inválido.']);
    exit;
}

$filepath = $backupDir . '/' . $filename;
if (!is_file($filepath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Arquivo de backup não encontrado.']);
    exit;
}

$db   = new Database();
$conn = $db->getConnection();
if (!$conn instanceof PDO) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro de conexão.']);
    exit;
}

try {
    // 1) Backup automático do estado atual antes de substituir
    $stmtAtual = $conn->query('SELECT * FROM whatsapp_contratos ORDER BY id ASC');
    $rowsAtual = $stmtAtual->fetchAll(PDO::FETCH_ASSOC);
    $columns   = $rowsAtual ? array_keys($rowsAtual[0]) : [];
    $colList   = $columns ? implode(', ', array_map(fn($c) => "`$c`", $columns)) : '';

    function _restore_sql_escape($v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        return "'" . str_replace(["\\", "'", "\n", "\r"], ["\\\\", "\\'", "\\n", "\\r"], (string)$v) . "'";
    }

    $linesAtual = [];
    $linesAtual[] = '-- Backup automático gerado antes da restauração em ' . date('Y-m-d H:i:s');
    $linesAtual[] = '';
    $linesAtual[] = 'SET FOREIGN_KEY_CHECKS=0;';
    $linesAtual[] = '';
    $linesAtual[] = 'DELETE FROM `whatsapp_contratos`;';
    $linesAtual[] = '';
    foreach ($rowsAtual as $row) {
        $values = array_map('_restore_sql_escape', array_values($row));
        $linesAtual[] = 'INSERT INTO `whatsapp_contratos` (' . $colList . ') VALUES (' . implode(', ', $values) . ');';
    }
    $linesAtual[] = '';
    $linesAtual[] = 'SET FOREIGN_KEY_CHECKS=1;';

    $autoFilename = 'whatsapp_contratos_auto_antes_restaurar_' . date('Ymd_His') . '.sql';
    file_put_contents($backupDir . '/' . $autoFilename, implode("\n", $linesAtual), LOCK_EX);

    // 2) Lê e valida o arquivo de restauração
    $conteudo = file_get_contents($filepath);
    if ($conteudo === false) {
        throw new Exception('Não foi possível ler o arquivo de backup.');
    }

    $linhas = explode("\n", $conteudo);
    $comandos = [];
    $comandoAtual = '';
    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha === '' || strpos($linha, '--') === 0) {
            continue;
        }
        $comandoAtual .= ' ' . $linha;
        if (substr($linha, -1) === ';') {
            $comandos[] = trim($comandoAtual);
            $comandoAtual = '';
        }
    }

    // 3) Executa apenas comandos permitidos
    $conn->beginTransaction();
    try {
        $conn->exec('SET FOREIGN_KEY_CHECKS=0');
        // Garante tabela vazia antes dos INSERTs (evita colisão na chave única).
        $conn->exec('DELETE FROM `whatsapp_contratos`');

        $inseridos = 0;
        $ignorados = 0;
        $exemplos  = [];
        foreach ($comandos as $cmd) {
            $cmdUpper = strtoupper(substr($cmd, 0, 120));
            if (
                strpos($cmdUpper, 'SET FOREIGN_KEY_CHECKS') === 0 ||
                preg_match('/^DELETE\s+FROM\s+`?whatsapp_contratos`?/i', $cmd) ||
                preg_match('/^TRUNCATE\s+TABLE\s+`?whatsapp_contratos`?/i', $cmd)
            ) {
                $conn->exec($cmd);
            } elseif (preg_match('/^INSERT\s+INTO\s+`?whatsapp_contratos`?/i', $cmd)) {
                // Backups antigos (anteriores à chave única uk_protocolo_contrato)
                // podem ter linhas duplicadas — pula e informa em vez de abortar.
                try {
                    $conn->exec($cmd);
                    $inseridos++;
                } catch (PDOException $ex) {
                    if ($ex->getCode() === '23000' || strpos($ex->getMessage(), '1062') !== false) {
                        $ignorados++;
                        if (count($exemplos) < 5 && preg_match("/Duplicate entry '([^']+)'/", $ex->getMessage(), $mm)) {
                            $exemplos[] = $mm[1];
                        }
                    } else {
                        throw $ex;
                    }
                }
            } else {
                throw new Exception('Comando não permitido no arquivo de backup: ' . substr($cmd, 0, 80));
            }
        }

        $conn->exec('SET FOREIGN_KEY_CHECKS=1');
        $conn->commit();

        // Mantém apenas os 20 backups mais recentes
        $arquivos = glob($backupDir . '/whatsapp_contratos_*.sql') ?: [];
        usort($arquivos, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($arquivos, 20) as $antigo) {
            @unlink($antigo);
        }

        $msg = "Backup restaurado: $inseridos registro(s)";
        if ($ignorados > 0) {
            $msg .= "; $ignorados linha(s) ignorada(s) por protocolo/contrato duplicado";
            if ($exemplos) $msg .= ' (ex.: ' . implode(', ', array_slice($exemplos, 0, 3)) . ')';
        }
        $msg .= '. Estado anterior salvo em: ' . $autoFilename;

        echo json_encode([
            'success'     => true,
            'message'     => $msg,
            'auto_backup' => $autoFilename,
            'inseridos'   => $inseridos,
            'ignorados'   => $ignorados,
        ]);
    } catch (Throwable $e) {
        $conn->rollBack();
        throw $e;
    }
} catch (Throwable $e) {
    error_log('[restaurar_whatsapp_contratos] ' . $e->getMessage());
    http_response_code(500);
    if (strpos($e->getMessage(), '1062') !== false || stripos($e->getMessage(), 'Duplicate entry') !== false) {
        echo json_encode(['success' => false, 'message' => 'O backup contém registros duplicados (mesmo protocolo/contrato) e não pôde ser restaurado. O estado atual não foi alterado.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Não foi possível restaurar o backup. O estado atual não foi alterado.']);
    }
}
