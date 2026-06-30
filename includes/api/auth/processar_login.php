<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Auth.php';

security_start_session();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    security_log_denied('Método inválido no login.', ['method' => $_SERVER['REQUEST_METHOD'] ?? '']);
    security_json(['success' => false, 'message' => 'Método não permitido'], 405);
}

if (!security_validate_csrf($_POST['csrf_token'] ?? null)) {
    security_log_denied('Token CSRF inválido no login.', ['login' => $_POST['username'] ?? '']);
    security_json([
        'success' => false,
        'type' => 'session',
        'code' => 'csrf_expired',
        'title' => 'Sessão expirada',
        'message' => 'Sua tela de login ficou aberta por muito tempo. Atualize a página e tente novamente.',
    ], 403);
}

$usuario = trim((string)($_POST['username'] ?? ''));
$senha = (string)($_POST['password'] ?? '');

if ($usuario === '' || $senha === '') {
    security_json(['success' => false, 'message' => 'Preencha todos os campos'], 400);
}

$auth = new Auth();
$result = $auth->login($usuario, $senha);

if (!empty($result['success'])) {
    $result['redirect'] = 'home.php';
}

security_json($result);
