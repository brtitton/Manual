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
$maxSize = 50 * 1024 * 1024; // 50 MB

if (empty($_FILES['arquivo']) || !is_array($_FILES['arquivo'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado.']);
    exit;
}

$file = $_FILES['arquivo'];
if (!empty($file['error'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Erro no upload: ' . $file['error']]);
    exit;
}
if ($file['size'] > $maxSize) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Arquivo muito grande. Máximo: 50 MB.']);
    exit;
}
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($ext !== 'sql') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Apenas arquivos .sql são permitidos.']);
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
    // 1) Backup automático do estado atual
    $stmtAtual = $conn->query('SELECT * FROM whatsapp_contratos ORDER BY id ASC');
    $rowsAtual = $stmtAtual->fetchAll(PDO::FETCH_ASSOC);
    $columns   = $rowsAtual ? array_keys($rowsAtual[0]) : [];
    $colList   = $columns ? implode(', ', array_map(fn($c) => "`$c`", $columns)) : '';

    function _restore_upload_sql_escape($v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        return "'" . str_replace(["\\", "'", "\n", "\r"], ["\\\\", "\\'", "\\n", "\\r"], (string)$v) . "'";
    }

    $linesAtual = [];
    $linesAtual[] = '-- Backup automático gerado antes da restauração via upload em ' . date('Y-m-d H:i:s');
    $linesAtual[] = '';
    $linesAtual[] = 'SET FOREIGN_KEY_CHECKS=0;';
    $linesAtual[] = '';
    $linesAtual[] = 'DELETE FROM `whatsapp_contratos`;';
    $linesAtual[] = '';
    foreach ($rowsAtual as $row) {
        $values = array_map('_restore_upload_sql_escape', array_values($row));
        $linesAtual[] = 'INSERT INTO `whatsapp_contratos` (' . $colList . ') VALUES (' . implode(', ', $values) . ');';
    }
    $linesAtual[] = '';
    $linesAtual[] = 'SET FOREIGN_KEY_CHECKS=1;';

    $autoFilename = 'whatsapp_contratos_auto_antes_upload_' . date('Ymd_His') . '.sql';
    file_put_contents($backupDir . '/' . $autoFilename, implode("\n", $linesAtual), LOCK_EX);

    // 2) Lê e valida o arquivo enviado
    $conteudo = file_get_contents($file['tmp_name']);
    if ($conteudo === false) {
        throw new Exception('Não foi possível ler o arquivo enviado.');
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
        // Garante tabela vazia antes dos INSERTs — snapshots externos podem não
        // trazer o DELETE, e sem isso os INSERTs colidem na chave única
        // (uk_protocolo_contrato). Executar de novo o DELETE do arquivo é inócuo.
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
                // Snapshots antigos (anteriores à chave única uk_protocolo_contrato)
                // podem ter linhas com o mesmo protocolo/contrato. Em vez de abortar
                // toda a restauração, pula a linha duplicada e informa quantas/quais.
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
                throw new Exception('Comando não permitido no arquivo: ' . substr($cmd, 0, 80));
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

        $msg = "Snapshot carregado: $inseridos registro(s) restaurado(s)";
        if ($ignorados > 0) {
            $msg .= "; $ignorados linha(s) do arquivo ignorada(s) por protocolo/contrato duplicado";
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
    error_log('[restaurar_whatsapp_contratos_upload] ' . $e->getMessage());
    http_response_code(500);
    // Erro de chave única (protocolo/contrato duplicado no próprio arquivo)
    if (strpos($e->getMessage(), '1062') !== false || stripos($e->getMessage(), 'Duplicate entry') !== false) {
        echo json_encode(['success' => false, 'message' => 'O snapshot contém registros duplicados (mesmo protocolo/contrato) e não pôde ser carregado. O estado atual não foi alterado.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Não foi possível carregar o snapshot. O estado atual não foi alterado.']);
    }
}
