<?php
/**
 * importar_cpf.php — Importação de CPF/status por planilha, em 2 fases para
 * dar progresso real (X/Y) ao invés de um spinner cego numa request única:
 *   acao=iniciar  — lê o .xlsx, resolve cada linha contra a base (uma vez só,
 *                   sem gravar nada) e guarda o resultado em sessão sob um
 *                   token. Responde {token, total}.
 *   acao=lote     — recebe {token, offset, limit}, grava só essa fatia
 *                   (UPDATE por linha já resolvida) e devolve os contadores
 *                   DESSE lote. O front chama em loop e soma, atualizando a
 *                   barra a cada resposta.
 * Sessão suporta 1 importação de CPF em andamento por vez; expira em 30 min.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_redirect('../../../Index.php');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'message' => 'Método não permitido.']));
}

if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Token inválido.']));
}

const CPF_MAX      = 20; // whatsapp_contratos.cpf VARCHAR(20)
const STATUS_MAX   = 60; // whatsapp_contratos.status_contrato VARCHAR(60)
const CE_CPF_STASH = 'ce_cpf_import';
const CE_CPF_TTL   = 1800; // 30 min

// Converte célula para string evitando notação científica quando o Excel
// armazenou CODEMP/REGIAO/NUCLEO/CONTRATO/CPF como número em vez de texto.
function cellStr($v): string {
    if (is_float($v)) {
        if (abs($v - round($v)) < 1e-9 && abs($v) < 1e15) return number_format($v, 0, '', '');
        return rtrim(rtrim(sprintf('%.10f', $v), '0'), '.');
    }
    return trim((string)$v);
}

// Normaliza um valor numérico: remove pontuação e zeros à esquerda
function normNum(string $v): string {
    return ltrim(preg_replace('/[.\-\s]/', '', trim($v)), '0') ?: '0';
}

$acao = $_POST['acao'] ?? 'iniciar';

/* =========================================================================
   acao=iniciar — lê a planilha, resolve tudo contra a base (sem gravar) e
   guarda o resultado por linha na sessão.
   ========================================================================= */
if ($acao === 'iniciar') {
    if (empty($_FILES['planilha_cpf']) || $_FILES['planilha_cpf']['error'] !== UPLOAD_ERR_OK) {
        exit(json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado ou erro no upload.']));
    }

    $ext = strtolower(pathinfo($_FILES['planilha_cpf']['name'], PATHINFO_EXTENSION));
    if ($ext !== 'xlsx') {
        exit(json_encode(['success' => false, 'message' => 'Apenas arquivos .xlsx são aceitos.']));
    }

    require_once __DIR__ . '/../../../vendor/autoload.php';

    try {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['planilha_cpf']['tmp_name']);
        $sheet = $spreadsheet->getActiveSheet();
        $rows  = $sheet->toArray(null, true, true, false);
    } catch (Throwable $e) {
        exit(json_encode(['success' => false, 'message' =>
            'Não foi possível ler a planilha. Confirme que é um .xlsx no padrão de CPFs '
            . '(colunas CODEMP, REGIAO, NUCLEO, CONTRATO, DATU_CGC_CPF, STATUS). Use "Ver planilha padrão" no modal. '
            . 'Detalhe técnico: ' . $e->getMessage()]));
    }

    if (count($rows) < 2 || count(array_values($rows[0] ?? [])) < 5) {
        exit(json_encode(['success' => false, 'message' =>
            'A planilha não parece estar no padrão esperado. São esperadas as colunas: '
            . 'CODEMP, REGIAO, NUCLEO, CONTRATO, DATU_CGC_CPF, STATUS (STATUS opcional) — cabeçalho na 1ª linha e dados a partir da 2ª. '
            . 'Baixe o modelo no botão "Baixar modelo .xlsx".']));
    }

    require_once __DIR__ . '/../../config/database.php';
    $db   = new Database();
    $conn = $db->getConnection();

    // Monta lookup com chave composta: "CODEMP|REGIAO|NUCLEO|CONTRATO" (todos sem zeros)
    $lookup = [];
    $stmt = $conn->query("SELECT id, numero_contrato FROM whatsapp_contratos WHERE numero_contrato != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $parts = explode('.', $row['numero_contrato']);
        if (count($parts) < 4) continue;
        [$p1, $p2, $p3, $p4] = $parts;
        $key = normNum($p1) . '|' . normNum($p2) . '|' . normNum($p3) . '|' . normNum($p4);
        $lookup[$key] = (int)$row['id'];
    }

    // Resolve TODAS as linhas agora (rápido — sem I/O de escrita). Cada linha
    // fica pronta para o passo de gravação: 'ok' (tem id + campos a gravar),
    // 'nao_encontrado' ou 'erro' (já com a mensagem pronta).
    $resolvidas = [];
    foreach ($rows as $rowIndex => $row) {
        if ($rowIndex === 0) continue; // cabeçalho
        $excelLinha = $rowIndex + 1;

        $cols = array_values($row);
        // colunas: CODEMP(0) REGIAO(1) NUCLEO(2) CONTRATO(3) DATU_CGC_CPF(4) STATUS(5, opcional)
        $codemp   = cellStr($cols[0] ?? '');
        $regiao   = cellStr($cols[1] ?? '');
        $nucleo   = cellStr($cols[2] ?? '');
        $contrato = cellStr($cols[3] ?? '');
        $cpf      = cellStr($cols[4] ?? '');
        $status   = cellStr($cols[5] ?? '');

        if ($contrato === '' && $cpf === '' && $status === '') continue; // linha em branco

        if (mb_strlen($cpf) > CPF_MAX) {
            $resolvidas[] = ['linha' => $excelLinha, 'tipo' => 'erro',
                'msg' => "Linha $excelLinha: CPF excede " . CPF_MAX . " caracteres (" . mb_strlen($cpf) . " informados: \"$cpf\")."];
            continue;
        }
        if (mb_strlen($status) > STATUS_MAX) {
            $resolvidas[] = ['linha' => $excelLinha, 'tipo' => 'erro',
                'msg' => "Linha $excelLinha: STATUS excede " . STATUS_MAX . " caracteres (" . mb_strlen($status) . " informados: \"$status\")."];
            continue;
        }

        $key = normNum($codemp) . '|' . normNum($regiao) . '|' . normNum($nucleo) . '|' . normNum($contrato);
        $id  = $lookup[$key] ?? null;

        if (!$id) {
            $resolvidas[] = ['linha' => $excelLinha, 'tipo' => 'nao_encontrado',
                'msg' => "Linha $excelLinha: $codemp|$regiao|$nucleo|$contrato (contrato não encontrado)"];
            continue;
        }

        $sets = [];
        $vals = [];
        if ($cpf !== '')    { $sets[] = 'cpf = ?';             $vals[] = $cpf; }
        if ($status !== '') { $sets[] = 'status_contrato = ?'; $vals[] = $status; }
        if (empty($sets)) continue; // nada a gravar nesta linha

        $resolvidas[] = ['linha' => $excelLinha, 'tipo' => 'ok', 'id' => $id, 'sets' => $sets, 'vals' => $vals];
    }

    $token = bin2hex(random_bytes(16));
    $_SESSION[CE_CPF_STASH] = ['token' => $token, 'rows' => $resolvidas, 'ts' => time()];

    exit(json_encode([
        'success' => true,
        'token'   => $token,
        'total'   => count($resolvidas),
    ], JSON_UNESCAPED_UNICODE));
}

/* =========================================================================
   acao=lote — grava só a fatia [offset, offset+limit) da sessão já resolvida.
   ========================================================================= */
if ($acao === 'lote') {
    $stash = $_SESSION[CE_CPF_STASH] ?? null;
    $token = (string)($_POST['token'] ?? '');

    if (!$stash || !hash_equals($stash['token'], $token)) {
        exit(json_encode(['success' => false, 'message' => 'Sessão de importação não encontrada. Envie a planilha novamente.']));
    }
    if ((time() - $stash['ts']) > CE_CPF_TTL) {
        unset($_SESSION[CE_CPF_STASH]);
        exit(json_encode(['success' => false, 'message' => 'Sessão de importação expirou (mais de 30 min). Envie a planilha novamente.']));
    }

    $offset = max(0, (int)($_POST['offset'] ?? 0));
    $limit  = max(1, min(500, (int)($_POST['limit'] ?? 100)));
    $rows   = $stash['rows'];
    $total  = count($rows);
    $fatia  = array_slice($rows, $offset, $limit);

    require_once __DIR__ . '/../../config/database.php';
    $db   = new Database();
    $conn = $db->getConnection();

    $atualizados     = 0;
    $nao_encontrados = [];
    $erros           = [];

    foreach ($fatia as $r) {
        if ($r['tipo'] === 'erro')           { $erros[] = $r['msg']; continue; }
        if ($r['tipo'] === 'nao_encontrado') { $nao_encontrados[] = $r['msg']; continue; }
        try {
            $vals   = $r['vals'];
            $vals[] = $r['id'];
            $conn->prepare("UPDATE whatsapp_contratos SET " . implode(', ', $r['sets']) . " WHERE id = ?")->execute($vals);
            $atualizados++;
        } catch (Throwable $e) {
            $erros[] = "Linha {$r['linha']}: erro ao gravar — " . $e->getMessage();
        }
    }

    $processado = min($offset + $limit, $total);
    if ($processado >= $total) {
        unset($_SESSION[CE_CPF_STASH]); // concluído — libera a sessão
    }

    exit(json_encode([
        'success'         => true,
        'processado'      => $processado,
        'total'           => $total,
        'atualizados'     => $atualizados,
        'nao_encontrados' => $nao_encontrados,
        'erros'           => $erros,
    ], JSON_UNESCAPED_UNICODE));
}

http_response_code(400);
exit(json_encode(['success' => false, 'message' => 'Ação inválida.']));
