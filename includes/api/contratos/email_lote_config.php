<?php
/**
 * email_lote_config.php — lê/grava os parâmetros do envio em lote de e-mail
 * (compartilhados pelos accordions de Contratos e de Usuários):
 *   email_lote_tamanho   : quantos e-mails por lote (1..200)
 *   email_lote_pausa_seg : segundos de pausa entre lotes (0..600)
 *
 * GET  → retorna os valores atuais.
 * POST → salva (admin + CSRF).
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$db  = new Database();
$pdo = $db->getConnection();
if (!$pdo) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão.']));
}

const LOTE_DEFAULT  = 30;
const PAUSA_DEFAULT = 30;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    security_require_csrf_json($body['csrf_token'] ?? '');

    $tamanho = max(1, min(200, (int)($body['tamanho'] ?? LOTE_DEFAULT)));
    $pausa   = max(0, min(600, (int)($body['pausa'] ?? PAUSA_DEFAULT)));

    $uid = (int)($_SESSION['user_id'] ?? 0);
    AppSettings::set($pdo, 'email_lote_tamanho', (string)$tamanho, 'email_lote', 'E-mails por lote no envio em massa', $uid);
    AppSettings::set($pdo, 'email_lote_pausa_seg', (string)$pausa, 'email_lote', 'Pausa (segundos) entre lotes de envio', $uid);

    echo json_encode(['success' => true, 'message' => 'Configuração salva.', 'tamanho' => $tamanho, 'pausa' => $pausa]);
    exit;
}

$tamanho = max(1, min(200, (int)AppSettings::get($pdo, 'email_lote_tamanho', (string)LOTE_DEFAULT)));
$pausa   = max(0, min(600, (int)AppSettings::get($pdo, 'email_lote_pausa_seg', (string)PAUSA_DEFAULT)));

echo json_encode(['success' => true, 'tamanho' => $tamanho, 'pausa' => $pausa]);
