<?php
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

$db  = new Database();
$pdo = $db->getConnection();

// retido_ate também é zerado aqui: retenção sem PDF vinculado não faz sentido
// (ela existe só para proteger um boleto já enviado de ser reprocessado).
if (!empty($body['action']) && $body['action'] === 'all') {
    $affected = (int)$pdo->exec(
        "UPDATE whatsapp_contratos SET arquivo_pdf = '', link_exp_date = NULL, retido_ate = NULL WHERE arquivo_pdf != ''"
    );
    exit(json_encode(['success' => true, 'message' => "$affected PDF(s) desvinculado(s).", 'affected' => $affected]));
}

$id = (int)($body['id'] ?? 0);
if (!$id) {
    exit(json_encode(['success' => false, 'message' => 'ID inválido.']));
}
$pdo->prepare(
    "UPDATE whatsapp_contratos SET arquivo_pdf = '', link_exp_date = NULL, retido_ate = NULL WHERE id = ?"
)->execute([$id]);
exit(json_encode(['success' => true, 'message' => 'PDF desvinculado.']));
