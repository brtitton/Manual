<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_users_json();
header('Content-Type: application/json; charset=utf-8');

// Incluir conexão com banco de dados
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

// Validar ID
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Impedir exclusão do próprio usuário
if ($id == $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Você não pode excluir seu próprio usuário'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    // Verificar se o usuário existe
    $checkStmt = $conn->prepare("SELECT id, nome, nivel FROM usuarios WHERE id = ?");
    $checkStmt->execute([$id]);

    if ($checkStmt->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Usuário não encontrado'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $usuario = $checkStmt->fetch(PDO::FETCH_ASSOC);

    // Verificar se é soft delete ou hard delete
    $hard = isset($_POST['hard']) ? filter_var($_POST['hard'], FILTER_VALIDATE_BOOLEAN) : false;

    if ($hard) {
        // Hard delete - apagar permanentemente
        // Primeiro, atualizar registros relacionados
        $conn->prepare("DELETE FROM tokens_recuperacao WHERE usuario_id = ?")->execute([$id]);
        $conn->prepare("UPDATE chamados SET atendente_id = NULL WHERE atendente_id = ?")->execute([$id]);
        $conn->prepare("UPDATE chamados SET usuario_id = NULL WHERE usuario_id = ?")->execute([$id]);

        // Depois apagar o usuário
        $stmt = $conn->prepare("DELETE FROM usuarios WHERE id = ?");
        $stmt->execute([$id]);

        audit_log($conn, 'user_delete', 'user', $id, 'Usuário excluído permanentemente: ' . ($usuario['nome'] ?? ''), ['nivel' => $usuario['nivel'] ?? '', 'hard' => true]);
        echo json_encode(['success' => true, 'message' => 'Usuário excluído permanentemente'], JSON_UNESCAPED_UNICODE);

    } else {
        // Soft delete - apenas desativar
        $stmt = $conn->prepare("UPDATE usuarios SET ativo = 0 WHERE id = ?");
        $stmt->execute([$id]);

        audit_log($conn, 'user_delete', 'user', $id, 'Usuário desativado: ' . ($usuario['nome'] ?? ''), ['nivel' => $usuario['nivel'] ?? '', 'hard' => false]);
        echo json_encode(['success' => true, 'message' => 'Usuário desativado com sucesso'], JSON_UNESCAPED_UNICODE);
    }

} catch (PDOException $e) {
    error_log("[excluir_usuario.php] Erro ao excluir usuário: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro interno ao excluir usuário.'], JSON_UNESCAPED_UNICODE);
}
?>
