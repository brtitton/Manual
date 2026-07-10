<?php
/**
 * desvincular_link.php — Desativa apenas o link público de acesso ao boleto,
 * mantendo o PDF vinculado ao contrato. Reaproveita o mecanismo de expiração:
 * seta link_exp_date para ontem, o que faz doc.php responder HTTP 410 (link
 * expirado) para quem tentar acessar — mas arquivo_pdf continua intacto, então
 * o admin ainda vê/edita o PDF normalmente. Reversível: basta editar o
 * contrato e colocar uma validade futura de novo.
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

$id = (int)($body['id'] ?? 0);
if (!$id) {
    exit(json_encode(['success' => false, 'message' => 'ID inválido.']));
}

$db  = new Database();
$pdo = $db->getConnection();

// retido_ate também é zerado: com o link desativado não há mais boleto ativo
// para proteger de reenvio, então o contrato volta para a fila normal.
$stmt = $pdo->prepare(
    "UPDATE whatsapp_contratos SET link_exp_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), retido_ate = NULL
     WHERE id = ? AND arquivo_pdf IS NOT NULL AND arquivo_pdf != ''"
);
$stmt->execute([$id]);

if ($stmt->rowCount() === 0) {
    exit(json_encode(['success' => false, 'message' => 'Contrato sem PDF vinculado ou não encontrado.']));
}

exit(json_encode(['success' => true, 'message' => 'Link desativado. O PDF continua vinculado ao contrato.']));
