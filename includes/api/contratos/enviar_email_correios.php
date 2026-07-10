<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/SystemMailer.php';
require_once __DIR__ . '/../../classes/EmailValidator.php';
require_once __DIR__ . '/../../classes/EmailLog.php';
require_once __DIR__ . '/../../classes/BoletoDaeRenderer.php';
require_once __DIR__ . '/../../classes/CorreiosMeta.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/_boleto_link.php';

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

$ids = array_map('intval', (array)($payload['ids'] ?? []));
if (!$ids) {
    echo json_encode(['success' => false, 'message' => 'Nenhum registro selecionado.']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Falha na conexão.']);
    exit;
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $conn->prepare("SELECT r.*, t.nome AS tpl_nome, t.assunto, t.corpo_html, t.arquivo_anexo
    FROM correios_registros r
    LEFT JOIN contratos_email_template t ON t.id = r.template_email_id
    WHERE r.id IN ($placeholders)");
$stmt->execute($ids);
$registros = $stmt->fetchAll();

if (!$registros) {
    echo json_encode(['success' => false, 'message' => 'Nenhum registro encontrado.']);
    exit;
}

$sucesso = 0;
$falha = 0;
$erros = [];

foreach ($registros as $r) {
    $email = trim((string)$r['email']);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $falha++;
        $erros[] = "Contrato {$r['numero_contrato']}: e-mail inválido.";
        continue;
    }

    if (empty($r['tpl_nome'])) {
        $falha++;
        $erros[] = "Contrato {$r['numero_contrato']}: sem modelo de e-mail vinculado.";
        continue;
    }

    // Gera boleto PDF
    try {
        $dados = $r;
        $dados['_linha'] = (int) $r['linha_arquivo'];
        $dados['campos_raw'] = json_decode($r['campos_json'] ?? '[]', true) ?: [];
        foreach ($dados['campos_raw'] as $idx => $valor) {
            $dados['campo_' . $idx] = $valor;
        }
        $dados['modelo'] = $r['modelo'] ?: CorreiosMeta::ler($r['nome_arquivo'])['modelo'] ?? '';

        $renderer = new BoletoDaeRenderer(null, $dados['modelo'] ?? '');
        $pdf = $renderer->gerarPdf($dados);
    } catch (Throwable $e) {
        $falha++;
        $erros[] = "Contrato {$r['numero_contrato']}: erro ao gerar boleto.";
        continue;
    }

    // Link de confirmação
    $exp = $r['validade_link'] ? boleto_parse_date($r['validade_link']) : null;
    $linkConfirmacao = confirmacao_gerar_link((int)$r['id'], $exp);

    // Substitui placeholders
    $corpo = $r['corpo_html'];
    $vars = [
        '{nome}' => $r['nome'],
        '{contrato}' => $r['numero_contrato'],
        '{documento}' => $r['numero_documento'],
        '{vencimento}' => $r['vencimento'],
        '{total}' => $r['total_a_pagar'],
        '{municipio}' => $r['municipio'],
        '{uf}' => $r['uf'],
        '{link_confirmacao}' => $linkConfirmacao,
        '{link_boleto}' => $linkConfirmacao,
    ];
    $corpo = strtr($corpo, $vars);

    $attachments = [];
    $tmpPdf = tempnam(sys_get_temp_dir(), 'dae_') . '.pdf';
    file_put_contents($tmpPdf, $pdf);
    $attachments[] = ['path' => $tmpPdf, 'name' => 'DAE_' . preg_replace('/[^A-Za-z0-9]+/', '_', $r['numero_documento'] ?: $r['numero_contrato']) . '.pdf'];

    try {
        $result = SystemMailer::send([$email => ''], $r['assunto'], $corpo, '', $attachments, $conn);
        if (!$result['success']) {
            throw new Exception($result['message']);
        }

        $upd = $conn->prepare("UPDATE correios_registros SET email_enviado = 1, email_enviado_em = NOW(), email_status = 'enviado' WHERE id = ?");
        $upd->execute([$r['id']]);
        $sucesso++;
    } catch (Throwable $e) {
        $falha++;
        $erros[] = "Contrato {$r['numero_contrato']}: " . $e->getMessage();
        $upd = $conn->prepare("UPDATE correios_registros SET email_status = ? WHERE id = ?");
        $upd->execute(['erro: ' . substr($e->getMessage(), 0, 100), $r['id']]);
    }

    @unlink($tmpPdf);
}

echo json_encode([
    'success' => $sucesso > 0,
    'message' => "{$sucesso} enviado(s), {$falha} falha(s).",
    'sucesso' => $sucesso,
    'falha' => $falha,
    'erros' => $erros,
]);
