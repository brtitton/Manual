<?php
declare(strict_types=1);
/**
 * restaurar_whatsapp_contratos_resolver.php — Restauração de snapshot da tabela
 * whatsapp_contratos em DUAS FASES, para resolver conflitos de chave única
 * (uk_protocolo_contrato) escolhendo qual registro manter.
 *
 * action=analyze : carrega o snapshot (upload OU backup do servidor) numa
 *                  tabela de staging SEM a chave única, detecta os grupos
 *                  duplicados e devolve os registros conflitantes + um token.
 * action=commit  : recebe o token e a lista de ids a excluir (os "perdedores"
 *                  de cada conflito), faz backup do estado atual e grava só os
 *                  registros escolhidos na tabela real.
 *
 * O snapshot só é gravado na tabela real na fase commit; analyze não altera nada.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_require_login_redirect('../../../Index.php');
header('Content-Type: application/json; charset=UTF-8');

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

$backupDir = __DIR__ . '/../../../includes/backups';

// ── Entrada (multipart para upload, ou JSON para commit / backup do servidor) ──
$json = [];
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $json = json_decode((string)file_get_contents('php://input'), true) ?: [];
}
$get = fn(string $k, $def = '') => $json[$k] ?? $_POST[$k] ?? $def;

$csrf = (string)$get('csrf_token');
if ($csrf !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

$action = (string)$get('action', 'analyze');

$db   = new Database();
$conn = $db->getConnection();
if (!$conn instanceof PDO) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro de conexão.']);
    exit;
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/** Quebra o conteúdo .sql em comandos (uma instrução por ';' no fim da linha). */
function _resolver_parse_comandos(string $conteudo): array
{
    $comandos = [];
    $atual = '';
    foreach (explode("\n", $conteudo) as $linha) {
        $linha = trim($linha);
        if ($linha === '' || strpos($linha, '--') === 0) continue;
        $atual .= ' ' . $linha;
        if (substr($linha, -1) === ';') {
            $comandos[] = trim($atual);
            $atual = '';
        }
    }
    return $comandos;
}

/** Backup do estado atual antes de substituir (mesmo formato dos demais). */
function _resolver_backup_atual(PDO $conn, string $backupDir): string
{
    $rows = $conn->query('SELECT * FROM whatsapp_contratos ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
    $cols = $rows ? array_keys($rows[0]) : [];
    $colList = $cols ? implode(', ', array_map(fn($c) => "`$c`", $cols)) : '';
    $esc = function ($v): string {
        if ($v === null) return 'NULL';
        return "'" . str_replace(["\\", "'", "\n", "\r"], ["\\\\", "\\'", "\\n", "\\r"], (string)$v) . "'";
    };
    $lines = [
        '-- Backup automático gerado antes da restauração em ' . date('Y-m-d H:i:s'),
        '', 'SET FOREIGN_KEY_CHECKS=0;', '', 'DELETE FROM `whatsapp_contratos`;', '',
    ];
    foreach ($rows as $row) {
        $lines[] = 'INSERT INTO `whatsapp_contratos` (' . $colList . ') VALUES (' . implode(', ', array_map($esc, array_values($row))) . ');';
    }
    $lines[] = '';
    $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
    $name = 'whatsapp_contratos_auto_antes_restaurar_' . date('Ymd_His') . '.sql';
    file_put_contents($backupDir . '/' . $name, implode("\n", $lines), LOCK_EX);
    return $name;
}

try {
    // ═══════════════════════════ FASE 1 — ANALYZE ═══════════════════════════
    if ($action === 'analyze') {
        // Origem do snapshot: upload (arquivo) ou backup do servidor (filename)
        $conteudo = null;
        $origem   = '';
        if (!empty($_FILES['arquivo']) && $_FILES['arquivo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['arquivo']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'sql') {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Apenas arquivos .sql são permitidos.']);
                exit;
            }
            $conteudo = file_get_contents($_FILES['arquivo']['tmp_name']);
            $origem   = basename((string)$_FILES['arquivo']['name']);
        } else {
            $filename = preg_replace('/[^a-zA-Z0-9_.\-]/', '', basename((string)$get('filename')));
            if ($filename === '' || !preg_match('/^whatsapp_contratos_[a-z_]*\d{8}_\d{6}\.sql$/', $filename)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Arquivo de backup inválido.']);
                exit;
            }
            $fp = $backupDir . '/' . $filename;
            if (!is_file($fp)) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Arquivo de backup não encontrado.']);
                exit;
            }
            $conteudo = file_get_contents($fp);
            $origem   = $filename;
        }
        if ($conteudo === false || strlen($conteudo) < 30) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Arquivo vazio ou ilegível.']);
            exit;
        }

        // Token e tabela de staging exclusiva desta análise
        $token = bin2hex(random_bytes(8));
        $stg   = 'wc_restore_stg_' . $token;

        // Limpa stagings órfãs antigas (segurança/higiene)
        foreach ($conn->query("SHOW TABLES LIKE 'wc_restore_stg_%'")->fetchAll(PDO::FETCH_COLUMN) as $orf) {
            $conn->exec('DROP TABLE IF EXISTS `' . $orf . '`');
        }

        $conn->exec("CREATE TABLE `$stg` LIKE whatsapp_contratos");
        // Remove a chave única para todas as linhas do snapshot caberem
        try { $conn->exec("ALTER TABLE `$stg` DROP INDEX uk_protocolo_contrato"); } catch (Throwable $e) { /* pode não existir */ }

        // Carrega os INSERTs do snapshot na staging (redireciona a tabela alvo)
        $comandos = _resolver_parse_comandos($conteudo);
        $totalIns = 0;
        foreach ($comandos as $cmd) {
            if (preg_match('/^INSERT\s+INTO\s+`?whatsapp_contratos`?/i', $cmd)) {
                $cmdStg = preg_replace('/^INSERT\s+INTO\s+`?whatsapp_contratos`?/i', "INSERT INTO `$stg`", $cmd, 1);
                $conn->exec($cmdStg);
                $totalIns++;
            }
            // DELETE/TRUNCATE/SET do arquivo são ignorados (staging já está limpa)
        }

        // Detecta os grupos duplicados por (protocolo, numero_contrato)
        $grupos = $conn->query(
            "SELECT protocolo, numero_contrato, COUNT(*) n
             FROM `$stg`
             GROUP BY protocolo, numero_contrato HAVING n > 1
             ORDER BY protocolo, numero_contrato"
        )->fetchAll(PDO::FETCH_ASSOC);

        $conflicts = [];
        $stRows = $conn->prepare(
            "SELECT id, protocolo, numero_contrato, nome_titular, cpf, email, whatsapp,
                    status_email, data_envio_email, arquivo_pdf, created_at
             FROM `$stg` WHERE protocolo <=> ? AND numero_contrato <=> ? ORDER BY id"
        );
        foreach ($grupos as $g) {
            $stRows->execute([$g['protocolo'], $g['numero_contrato']]);
            $conflicts[] = [
                'protocolo'       => $g['protocolo'],
                'numero_contrato' => $g['numero_contrato'],
                'rows'            => $stRows->fetchAll(PDO::FETCH_ASSOC),
            ];
        }

        $_SESSION['wc_restore'] = ['token' => $token, 'stg' => $stg, 'ts' => time(), 'origem' => $origem];

        echo json_encode([
            'success'       => true,
            'token'         => $token,
            'total_rows'    => $totalIns,
            'has_conflicts' => count($conflicts) > 0,
            'conflicts'     => $conflicts,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ═══════════════════════════ FASE 2 — COMMIT ═══════════════════════════
    if ($action === 'commit') {
        $token = (string)$get('token');
        $sess  = $_SESSION['wc_restore'] ?? null;
        if (!$sess || !hash_equals((string)$sess['token'], $token)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Sessão de restauração inválida ou expirada. Recomece a restauração.']);
            exit;
        }
        $stg = (string)$sess['stg'];
        if (!$conn->query("SHOW TABLES LIKE " . $conn->quote($stg))->fetchColumn()) {
            unset($_SESSION['wc_restore']);
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Dados da análise não encontrados. Recomece a restauração.']);
            exit;
        }

        // ids a excluir (perdedores dos conflitos, escolhidos pelo usuário)
        $excluir = array_values(array_filter(array_map('intval', (array)$get('excluir', [])), fn($v) => $v > 0));

        $autoName = _resolver_backup_atual($conn, $backupDir);

        $conn->beginTransaction();
        try {
            $conn->exec('SET FOREIGN_KEY_CHECKS=0');
            $conn->exec('DELETE FROM `whatsapp_contratos`');
            if ($excluir) {
                $ph = implode(',', array_fill(0, count($excluir), '?'));
                $stmt = $conn->prepare("INSERT INTO whatsapp_contratos SELECT * FROM `$stg` WHERE id NOT IN ($ph)");
                $stmt->execute($excluir);
            } else {
                $conn->exec("INSERT INTO whatsapp_contratos SELECT * FROM `$stg`");
            }
            $inseridos = (int)$conn->query('SELECT COUNT(*) FROM whatsapp_contratos')->fetchColumn();
            $conn->exec('SET FOREIGN_KEY_CHECKS=1');
            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            throw $e;
        }

        $conn->exec("DROP TABLE IF EXISTS `$stg`");

        // Registra qual snapshot foi carregado (exibido na grid).
        $origem = (string)($sess['origem'] ?? '');
        $uid = (int)($_SESSION['user_id'] ?? 0);
        AppSettings::set($conn, 'wc_last_snapshot', $origem, 'contratos', 'Último snapshot restaurado em whatsapp_contratos', $uid);
        AppSettings::set($conn, 'wc_last_snapshot_at', date('Y-m-d H:i:s'), 'contratos', 'Data da última restauração', $uid);

        unset($_SESSION['wc_restore']);

        // Mantém só os 20 backups mais recentes
        $arqs = glob($backupDir . '/whatsapp_contratos_*.sql') ?: [];
        usort($arqs, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($arqs, 20) as $antigo) @unlink($antigo);

        $desc = count($excluir);
        $msg = "Restauração concluída: $inseridos registro(s)";
        if ($desc > 0) $msg .= "; $desc descartado(s) por sua escolha nos conflitos";
        $msg .= '. Estado anterior salvo em: ' . $autoName;

        echo json_encode(['success' => true, 'message' => $msg, 'inseridos' => $inseridos, 'descartados' => $desc]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ação inválida.']);
} catch (Throwable $e) {
    error_log('[restaurar_whatsapp_contratos_resolver] ' . $e->getMessage());
    // Tenta limpar staging da sessão em caso de erro
    if (!empty($_SESSION['wc_restore']['stg'])) {
        try { $conn->exec('DROP TABLE IF EXISTS `' . $_SESSION['wc_restore']['stg'] . '`'); } catch (Throwable $x) {}
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Falha ao processar a restauração. O estado atual não foi alterado.']);
}
