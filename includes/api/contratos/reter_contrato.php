<?php
/**
 * reter_contrato.php — Marca/libera a retenção de contratos POR CANAL.
 *
 * Como o link de WhatsApp é copiado e enviado manualmente (não há envio
 * automático), a retenção por WhatsApp é uma ação explícita do admin depois
 * de mandar o link. A retenção por e-mail é marcada sozinha no envio em lote,
 * mas também pode ser ajustada aqui.
 *
 * POST JSON:
 *   canal : 'wpp' | 'email'
 *   acao  : 'reter' | 'liberar'
 *   ids   : [int, ...]           (marcados na grade)
 *   ate   : 'YYYY-MM-DD'         (obrigatório em reter; default = link_exp_date do registro)
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
security_require_csrf_json($body['csrf_token'] ?? '');

$canal = (string)($body['canal'] ?? '');
$acao  = (string)($body['acao'] ?? '');
$ids   = array_values(array_filter(array_map('intval', (array)($body['ids'] ?? [])), fn($v) => $v > 0));
$ate   = trim((string)($body['ate'] ?? ''));

if (!in_array($canal, ['wpp', 'email'], true)) {
    exit(json_encode(['success' => false, 'message' => 'Canal inválido.']));
}
if (!in_array($acao, ['reter', 'liberar'], true)) {
    exit(json_encode(['success' => false, 'message' => 'Ação inválida.']));
}
if (empty($ids)) {
    exit(json_encode(['success' => false, 'message' => 'Nenhum registro selecionado.']));
}
if ($acao === 'reter' && $ate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) {
    exit(json_encode(['success' => false, 'message' => 'Data de retenção inválida.']));
}

$coluna = $canal === 'wpp' ? 'retido_wpp_ate' : 'retido_email_ate';

$db  = new Database();
$pdo = $db->getConnection();
if (!$pdo) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão.']));
}

$ph = implode(',', array_fill(0, count($ids), '?'));

if ($acao === 'liberar') {
    $stmt = $pdo->prepare("UPDATE whatsapp_contratos SET `$coluna` = NULL WHERE id IN ($ph)");
    $stmt->execute($ids);
    exit(json_encode(['success' => true, 'message' => 'Retenção liberada.', 'afetados' => $stmt->rowCount()]));
}

// reter — se não veio data, usa o link_exp_date de cada registro (retém
// enquanto o link do boleto já enviado ainda for válido).
if ($ate !== '') {
    $params = array_merge([$ate], $ids);
    $stmt = $pdo->prepare("UPDATE whatsapp_contratos SET `$coluna` = ? WHERE id IN ($ph)");
    $stmt->execute($params);
} else {
    $stmt = $pdo->prepare(
        "UPDATE whatsapp_contratos SET `$coluna` = link_exp_date
         WHERE id IN ($ph) AND link_exp_date IS NOT NULL"
    );
    $stmt->execute($ids);
}

echo json_encode(['success' => true, 'message' => 'Contratos retidos por ' . ($canal === 'wpp' ? 'WhatsApp' : 'e-mail') . '.', 'afetados' => $stmt->rowCount()]);
