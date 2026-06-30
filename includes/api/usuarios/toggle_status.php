<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_users_json();
header('Content-Type: application/json; charset=utf-8');

// Incluir conexão com banco de dados
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_csrf_json($_POST['csrf_token'] ?? null);

// Validar ID
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar status
$ativo = isset($_POST['ativo']) ? (int)$_POST['ativo'] : -1;
if ($ativo !== 0 && $ativo !== 1) {
    echo json_encode(['success' => false, 'message' => 'Status inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Impedir desativar o próprio usuário
if ($id == $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Você não pode alterar seu próprio status'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    // Verificar se o usuário existe
    $checkStmt = $conn->prepare("SELECT id, nome FROM usuarios WHERE id = ?");
    $checkStmt->execute([$id]);

    if ($checkStmt->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Usuário não encontrado'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $usuario = $checkStmt->fetch(PDO::FETCH_ASSOC);

    // Atualizar status
    $stmt = $conn->prepare("UPDATE usuarios SET ativo = ? WHERE id = ?");
    $stmt->execute([$ativo, $id]);

    $mensagem = $ativo ? 'Usuário ativado com sucesso' : 'Usuário desativado com sucesso';
    audit_log($conn, 'user_status_update', 'user', $id, ($ativo ? 'Usuário ativado: ' : 'Usuário desativado: ') . ($usuario['nome'] ?? ''), ['ativo' => $ativo]);

    echo json_encode(['success' => true, 'message' => $mensagem], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    error_log("[toggle_status.php] Erro ao alterar status do usuário: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro interno ao alterar status.'], JSON_UNESCAPED_UNICODE);
}
?>
