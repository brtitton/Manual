<?php
require_once __DIR__ . '/../security.php';
require_once __DIR__ . '/../config/database.php';

function bi_require_access() {
    security_require_login_json();

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        security_json(['success' => false, 'message' => 'Erro de conexão.'], 500);
    }

    $userId = (int)(isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0);
    $stmt = $conn->prepare("SELECT grupo, nivel FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $grupo = strtoupper(trim((string)(isset($user['grupo']) ? $user['grupo'] : '')));

    if (strpos($grupo, 'X') === false) {
        security_json(['success' => false, 'message' => 'Acesso não autorizado à extração de dados.'], 403);
    }

    return $conn;
}
