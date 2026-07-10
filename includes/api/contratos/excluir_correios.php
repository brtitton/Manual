<?php
/**
 * excluir_correios.php — Exclui dados do arquivo e-Carta dos Correios.
 *
 * acao=arquivo : move o .txt inteiro para includes/correios/excluidos/ e
 *                remove todos os registros vinculados do banco.
 * acao=linha   : remove UM registro do banco e reescreve o .txt.
 * acao=linhas  : remove VÁRIOS registros do banco e reescreve o .txt.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';
security_require_login_redirect('../../../Index.php');

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true) ?? [];
if (($payload['csrf_token'] ?? '') !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

$dir = realpath(__DIR__ . '/../../correios');
if (!$dir || !is_dir($dir)) {
    echo json_encode(['success' => false, 'message' => 'Pasta includes/correios não encontrada.']);
    exit;
}

$arquivo = basename((string)($payload['arquivo'] ?? ''));
$path    = $arquivo !== '' ? realpath($dir . DIRECTORY_SEPARATOR . $arquivo) : false;
if ($arquivo === '' || substr(strtolower($arquivo), -4) !== '.txt' || !$path || strpos($path, $dir) !== 0 || !is_file($path)) {
    echo json_encode(['success' => false, 'message' => 'Arquivo inválido ou não encontrado.']);
    exit;
}

$acao = (string)($payload['acao'] ?? '');

function dbConn(): ?PDO {
    try {
        $db = new Database();
        return $db->getConnection();
    } catch (Throwable $e) {
        return null;
    }
}

function excluirRegistrosDoBanco(string $arquivo, ?int $linha = null, ?array $linhas = null): void {
    $conn = dbConn();
    if (!$conn) return;
    if ($linhas) {
        $placeholders = implode(',', array_fill(0, count($linhas), '?'));
        $stmt = $conn->prepare("DELETE FROM correios_registros WHERE nome_arquivo = ? AND linha_arquivo IN ($placeholders)");
        $stmt->execute(array_merge([$arquivo], $linhas));
    } elseif ($linha !== null) {
        $stmt = $conn->prepare("DELETE FROM correios_registros WHERE nome_arquivo = ? AND linha_arquivo = ?");
        $stmt->execute([$arquivo, $linha]);
    } else {
        $stmt = $conn->prepare("DELETE FROM correios_registros WHERE nome_arquivo = ?");
        $stmt->execute([$arquivo]);
    }
}

function reescreverArquivoRemovendoLinhas(string $path, array $alvos): int {
    $origem = fopen($path, 'r');
    if (!$origem || !flock($origem, LOCK_EX)) {
        if ($origem) fclose($origem);
        return -1;
    }

    $tmpPath = $path . '.tmp';
    $tmp = fopen($tmpPath, 'w');
    if (!$tmp) {
        flock($origem, LOCK_UN);
        fclose($origem);
        return -1;
    }

    $i = 0;
    $removidos = 0;
    while (($linha = fgets($origem)) !== false) {
        if (trim($linha) !== '') {
            if (in_array($i, $alvos, true)) {
                $removidos++;
                $i++;
                continue;
            }
            $i++;
        }
        fwrite($tmp, $linha);
    }
    fclose($tmp);
    flock($origem, LOCK_UN);
    fclose($origem);

    if (!$removidos) {
        @unlink($tmpPath);
        return 0;
    }
    if (!rename($tmpPath, $path)) {
        @unlink($tmpPath);
        return -1;
    }
    return $removidos;
}

if ($acao === 'arquivo') {
    excluirRegistrosDoBanco($arquivo);
    $destDir = $dir . DIRECTORY_SEPARATOR . 'excluidos';
    if (!is_dir($destDir) && !@mkdir($destDir, 0775, true) && !is_dir($destDir)) {
        echo json_encode(['success' => false, 'message' => 'Não foi possível criar a pasta de excluídos.']);
        exit;
    }
    $destino = $destDir . DIRECTORY_SEPARATOR
        . pathinfo($arquivo, PATHINFO_FILENAME) . '_' . date('Ymd_His') . '.txt';
    if (!rename($path, $destino)) {
        echo json_encode(['success' => false, 'message' => 'Falha ao mover o arquivo.']);
        exit;
    }
    echo json_encode(['success' => true, 'message' => "Arquivo \"$arquivo\" excluído (movido para excluidos/) e registros removidos do banco."]);
    exit;
}

if ($acao === 'linha') {
    $alvo = (int)($payload['linha'] ?? -1);
    if ($alvo < 0) {
        echo json_encode(['success' => false, 'message' => 'Registro inválido.']);
        exit;
    }

    $removidos = reescreverArquivoRemovendoLinhas($path, [$alvo]);
    if ($removidos === -1) {
        echo json_encode(['success' => false, 'message' => 'Não foi possível editar o arquivo.']);
        exit;
    }
    if ($removidos === 0) {
        echo json_encode(['success' => false, 'message' => 'Registro não encontrado no arquivo (a lista pode estar desatualizada — recarregue).']);
        exit;
    }
    excluirRegistrosDoBanco($arquivo, $alvo);
    echo json_encode(['success' => true, 'message' => 'Registro excluído do arquivo e do banco.']);
    exit;
}

if ($acao === 'linhas') {
    $alvos = isset($payload['linhas']) && is_array($payload['linhas']) ? array_map('intval', $payload['linhas']) : [];
    if (!$alvos) {
        echo json_encode(['success' => false, 'message' => 'Nenhum registro informado.']);
        exit;
    }
    sort($alvos, SORT_NUMERIC);

    $removidos = reescreverArquivoRemovendoLinhas($path, $alvos);
    if ($removidos === -1) {
        echo json_encode(['success' => false, 'message' => 'Não foi possível editar o arquivo.']);
        exit;
    }
    if ($removidos === 0) {
        echo json_encode(['success' => false, 'message' => 'Nenhum registro encontrado no arquivo (a lista pode estar desatualizada — recarregue).']);
        exit;
    }
    excluirRegistrosDoBanco($arquivo, null, $alvos);
    echo json_encode(['success' => true, 'message' => "$removidos registro(s) excluído(s) do arquivo e do banco."]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Ação inválida.']);
