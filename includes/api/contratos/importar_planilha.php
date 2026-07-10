<?php
/**
 * importar_planilha.php — Importação real (grava no banco). Sempre revalida
 * a planilha do zero (mesmas regras de validar_planilha.php — nunca confia
 * apenas na validação já feita no front-end). Só grava se TODAS as linhas
 * passarem. Antes de apagar a tabela atual, salva um backup JSON em
 * includes/exports/contratos_backups/ e só então roda DELETE+INSERT dentro
 * de uma transação — qualquer falha durante a gravação desfaz tudo
 * (ROLLBACK), preservando os dados anteriores.
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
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

if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token inválido.']);
    exit;
}

if (empty($_FILES['planilha']) || $_FILES['planilha']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Nenhum arquivo enviado ou erro no upload.']);
    exit;
}

$ext = strtolower(pathinfo($_FILES['planilha']['name'], PATHINFO_EXTENSION));
if ($ext !== 'xlsx') {
    echo json_encode(['success' => false, 'message' => 'Apenas arquivos .xlsx são aceitos.']);
    exit;
}

require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/_planilha_parser.php';

try {
    $rows = ce_carregar_planilha($_FILES['planilha']['tmp_name']);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' =>
        'Não foi possível ler a planilha. Confirme que é um .xlsx no padrão esperado '
        . '(cabeçalho na 1ª linha, dados a partir da 2ª). Clique em "Ver planilha padrão" abaixo do botão. '
        . 'Detalhe técnico: ' . $e->getMessage()]);
    exit;
}

$colMap = ce_mapear_colunas(array_values($rows[0] ?? []));

if ($erroEstrutura = ce_validar_estrutura($rows, $colMap)) {
    echo json_encode(['success' => false, 'message' => $erroEstrutura]);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
$db   = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão com o banco.']);
    exit;
}

// PASSO 1 — valida TODAS as linhas contra o schema. Nada é apagado/alterado
// se houver qualquer erro (mesma regra usada em validar_planilha.php).
$res    = ce_validar_linhas($rows, $colMap);
$parsed = $res['parsed'];
$errors = $res['errors'];

if (!empty($errors)) {
    $total = count($errors);
    echo json_encode([
        'success'       => false,
        'message'       => "A planilha tem $total campo(s) fora do padrão (ver detalhes). Nenhum dado foi alterado.",
        'errors'        => array_slice($errors, 0, 50),
        'total_errors'  => $total,
        'preview'       => ce_preview_linhas($parsed, 3),
        'aviso_colunas' => ce_detectar_desalinhamento($parsed),
        'cabecalho'     => ce_extrair_cabecalho($rows),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($parsed)) {
    echo json_encode(['success' => false, 'message' => 'Nenhuma linha com dados válidos foi encontrada na planilha.']);
    exit;
}

// Preserva CPF, arquivo_pdf e link_exp_date antes de reimportar
$preservados = [];
$rows_antes = $conn->query(
    "SELECT numero_contrato, cpf, arquivo_pdf, link_exp_date FROM whatsapp_contratos
     WHERE (cpf IS NOT NULL AND cpf != '') OR (arquivo_pdf IS NOT NULL AND arquivo_pdf != '')"
)->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows_antes as $cr) {
    $seg  = substr($cr['numero_contrato'], (int)strrpos($cr['numero_contrato'], '.') + 1);
    $key  = str_replace('-', '', $seg);
    $data = ['cpf' => $cr['cpf'], 'arquivo_pdf' => $cr['arquivo_pdf'], 'link_exp_date' => $cr['link_exp_date']];
    $preservados[$key]              = $data;
    $preservados[ltrim($key, '0')] = $data;
}

// PASSO 2 — backup de segurança da tabela ATUAL antes de qualquer gravação
// (rede de segurança extra além da transação: sobrevive mesmo a uma falha
// grave no meio do processo, tipo queda do MySQL).
$backupFile = null;
try {
    $backupDir = __DIR__ . '/../../exports/contratos_backups';
    if (!is_dir($backupDir)) mkdir($backupDir, 0775, true);

    $todosAtuais = $conn->query('SELECT * FROM whatsapp_contratos')->fetchAll(PDO::FETCH_ASSOC);
    $backupFile  = 'whatsapp_contratos_' . date('Ymd_His') . '.json';
    file_put_contents(
        $backupDir . '/' . $backupFile,
        json_encode($todosAtuais, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );

    // Retenção: mantém só os 15 backups mais recentes
    $arquivos = glob($backupDir . '/whatsapp_contratos_*.json') ?: [];
    rsort($arquivos);
    foreach (array_slice($arquivos, 15) as $antigo) { @unlink($antigo); }
} catch (Throwable $e) {
    // Backup é best-effort — não bloqueia a importação, mas fica registrado
    error_log('contratos: falha ao gerar backup pré-importação: ' . $e->getMessage());
    $backupFile = null;
}

// PASSO 3 — grava em transação (DELETE, não TRUNCATE, para poder desfazer
// com segurança via ROLLBACK se algo falhar no meio).
$stmt = $conn->prepare(
    'INSERT IGNORE INTO whatsapp_contratos
       (protocolo, numero_contrato, cpf, autorizacao, meio_envio, via_whatsapp, via_email,
        nome_titular, whatsapp, telefone, telefone_1, telefone_2, telefone_3, email, email_2,
        arquivo_pdf, link_exp_date)
     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
);

$conn->beginTransaction();
try {
    $conn->exec('DELETE FROM whatsapp_contratos');

    $inserted = 0;
    foreach ($parsed as $pRow) {
        $c = $pRow['campos'];

        $meio_lower   = mb_strtolower($c['meio_envio']);
        $via_whatsapp = (int)(str_contains($meio_lower, 'whatsapp'));
        $via_email    = (int)(str_contains($meio_lower, 'e-mail') || str_contains($meio_lower, 'email'));

        // Restaura CPF, arquivo_pdf e link_exp_date salvos antes da reimportação
        $seg = substr($c['numero_contrato'], (int)strrpos($c['numero_contrato'], '.') + 1);
        $p   = $preservados[str_replace('-', '', $seg)] ?? [];
        $cpf           = $p['cpf']           ?? null;
        $arquivo_pdf   = $p['arquivo_pdf']   ?? '';   // coluna NOT NULL DEFAULT ''
        $link_exp_date = $p['link_exp_date'] ?? null;

        $stmt->execute([
            $c['protocolo'], $c['numero_contrato'], $cpf, $c['autorizacao'], $c['meio_envio'],
            $via_whatsapp, $via_email, $c['nome_titular'], $c['whatsapp'],
            $c['telefone'], $c['telefone_1'], $c['telefone_2'], $c['telefone_3'], $c['email'], $c['email_2'],
            $arquivo_pdf, $link_exp_date,
        ]);
        $inserted++;
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao gravar linha ' . ($pRow['linha'] ?? '?') . ' no banco: ' . $e->getMessage()
            . '. Nenhum dado foi alterado (importação cancelada, ROLLBACK aplicado).'
            . ($backupFile ? " Backup de segurança salvo em includes/exports/contratos_backups/$backupFile." : ''),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$msg = "Importação concluída. $inserted registros inseridos.";
if ($backupFile) $msg .= " Backup da base anterior salvo em includes/exports/contratos_backups/$backupFile.";

echo json_encode(['success' => true, 'message' => $msg, 'total' => $inserted, 'backup' => $backupFile]);
