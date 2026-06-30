<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_users_json();

try {
    require_once __DIR__ . '/../../config/database.php';

    $q = trim($_GET['q'] ?? '');

    if (mb_strlen($q) < 2) {
        echo json_encode([
            'success' => true,
            'items' => []
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        throw new Exception('Falha na conexão com o banco.');
    }

    $like = '%' . $q . '%';

    $sql = "
        SELECT
            id,
            nome,
            email,
            usuario,
            nivel,
            ativo
        FROM usuarios
        WHERE ativo = 1
          AND (
                nome LIKE :q_nome
             OR usuario LIKE :q_usuario
             OR email LIKE :q_email
          )
        ORDER BY nome ASC
        LIMIT 15
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bindValue(':q_nome', $like, PDO::PARAM_STR);
    $stmt->bindValue(':q_usuario', $like, PDO::PARAM_STR);
    $stmt->bindValue(':q_email', $like, PDO::PARAM_STR);
    $stmt->execute();

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'items' => $items
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao buscar usuários.',
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
