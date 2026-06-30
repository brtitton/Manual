<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_start_session();
security_require_technical_export_json();

function technical_exports_json(array $payload, int $status = 200): void
{
    security_json($payload, $status);
    exit;
}

function technical_exports_password_matches(string $stored, string $password): bool
{
    $stored = trim($stored);
    if ($stored === '' || $password === '') {
        return false;
    }

    if (str_starts_with($stored, '$') && password_verify($password, $stored)) {
        return true;
    }

    if (preg_match('/^[a-f0-9]{32}$/i', $stored) && hash_equals(strtolower($stored), md5($password))) {
        return true;
    }

    return false;
}

$action = (string)($_POST['action'] ?? $_GET['action'] ?? 'status');

if ($action === 'status') {
    technical_exports_json([
        'success' => true,
        'unlocked' => security_technical_exports_unlocked(),
        'expires_at' => (int)($_SESSION['technical_exports_unlocked_until'] ?? 0),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    technical_exports_json(['success' => false, 'message' => 'Método inválido.'], 405);
}

security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

if ($action === 'lock') {
    security_lock_technical_exports();
    technical_exports_json(['success' => true, 'unlocked' => false]);
}

if ($action !== 'unlock') {
    technical_exports_json(['success' => false, 'message' => 'Ação inválida.'], 400);
}

$password = (string)($_POST['password'] ?? '');
if ($password === '') {
    technical_exports_json(['success' => false, 'message' => 'Informe a senha para liberar o acesso.'], 422);
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco de dados.');
    }

    $stmt = $conn->prepare('SELECT senha FROM usuarios WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => Permissions::currentUserId()]);
    $stored = (string)($stmt->fetchColumn() ?: '');

    if (!technical_exports_password_matches($stored, $password)) {
        security_log_denied('Senha inválida ao liberar exportações técnicas.', [
            'user_id' => Permissions::currentUserId(),
        ]);
        technical_exports_json(['success' => false, 'message' => 'Senha inválida.'], 403);
    }

    security_unlock_technical_exports(900);
    technical_exports_json([
        'success' => true,
        'unlocked' => true,
        'expires_at' => (int)$_SESSION['technical_exports_unlocked_until'],
    ]);
} catch (Throwable $e) {
    error_log('Erro ao liberar exportações técnicas: ' . $e->getMessage());
    technical_exports_json(['success' => false, 'message' => 'Erro ao validar senha.'], 500);
}
