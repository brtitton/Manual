<?php
require_once __DIR__ . '/../../security.php';

security_start_session();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    security_json(['success' => false, 'message' => 'Método não permitido'], 405);
}

// Recria o token quando a página ficou aberta e a sessão anterior já não existe mais.
unset($_SESSION['csrf_token']);

security_json([
    'success' => true,
    'csrf_token' => security_csrf_token(),
    'generated_at' => time(),
]);
