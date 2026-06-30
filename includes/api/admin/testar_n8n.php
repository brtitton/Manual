<?php
/**
 * API — Testar conectividade com o n8n
 * POST JSON — admin only
 */
require_once __DIR__ . '/../../security.php';
security_require_login_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/N8nClient.php';

header('Content-Type: application/json; charset=UTF-8');

$userNivel = $_SESSION['user_level'] ?? 'usuario';
if (!Permissions::isAdminLevel($userNivel) && !Permissions::isDeveloperLevel($userNivel)) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'message' => 'Acesso negado.'));
    exit;
}

// Suporta POST form-data e JSON
$input    = json_decode(file_get_contents('php://input'), true);
$baseUrl  = trim(($input['base_url'] ?? $_POST['base_url'] ?? ''));

if (empty($baseUrl)) {
    $db      = new Database();
    $conn    = $db->getConnection();
    $baseUrl = AppSettings::get($conn, 'n8n_base_url', 'http://localhost:5678');
}

$client = new N8nClient($baseUrl);
$result = $client->ping();

echo json_encode($result);
