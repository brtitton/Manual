<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_start_session();
security_require_login_json();

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q, 'UTF-8') < 2) {
    security_json(array('success' => true, 'items' => array()));
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco.');
    }

    $columns = $conn->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
    $selectMatricula = in_array('matricula', $columns, true) ? 'matricula' : "'' AS matricula";
    $like = '%' . $q . '%';

    $stmt = $conn->prepare("
        SELECT
            id,
            nome,
            email,
            usuario,
            setor,
            $selectMatricula
        FROM usuarios
        WHERE ativo = 1
          AND (
                nome LIKE :q_nome
             OR usuario LIKE :q_usuario
             OR email LIKE :q_email
             OR setor LIKE :q_setor
          )
        ORDER BY nome ASC
        LIMIT 20
    ");
    $stmt->execute(array(
        ':q_nome' => $like,
        ':q_usuario' => $like,
        ':q_email' => $like,
        ':q_setor' => $like,
    ));

    security_json(array(
        'success' => true,
        'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ));
} catch (Throwable $e) {
    error_log('Erro ao buscar usuários para formulário dinâmico: ' . $e->getMessage());
    security_json(array('success' => false, 'message' => 'Erro ao buscar usuários.'), 500);
}
