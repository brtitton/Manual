<?php
require_once __DIR__ . '/../../security.php';
security_start_session();

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');
security_require_developer_tools_json();

function responder($success, $message, $statusCode = 200)
{
    http_response_code($statusCode);

    echo json_encode([
        'success' => $success,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

function buscarUsuarioPorIdOuLogin($conn, $target)
{
    $target = trim($target);

    if ($target === '') {
        return false;
    }

    if (ctype_digit($target)) {
        $stmt = $conn->prepare("
            SELECT id, nome, email, usuario, nivel, cargo
            FROM usuarios
            WHERE id = :id
            LIMIT 1
        ");

        $stmt->execute([
            ':id' => (int)$target
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    $stmt = $conn->prepare("
        SELECT id, nome, email, usuario, nivel, cargo
        FROM usuarios
        WHERE usuario = :usuario
        LIMIT 1
    ");

    $stmt->execute([
        ':usuario' => $target
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function garantirTabelaInsignias(PDO $conn): void
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS usuario_insignias (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            usuario_id INT UNSIGNED NOT NULL,
            insignia VARCHAR(80) NOT NULL,
            criado_por INT UNSIGNED DEFAULT NULL,
            criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_usuario_insignia (usuario_id, insignia),
            KEY idx_usuario_insignias_usuario (usuario_id),
            KEY idx_usuario_insignias_insignia (insignia)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

if (!is_array($input)) {
    responder(false, 'JSON inválido recebido pela API.', 400);
}

$csrf = $input['csrf_token'] ?? '';
$command = trim($input['command'] ?? '');

if (!security_validate_csrf($csrf)) {
    responder(false, 'Token CSRF inválido.', 403);
}

if ($command === '') {
    responder(false, 'Comando vazio.');
}

if (strtolower($command) === 'help') {
    responder(true, '
        Comandos disponíveis:<br><br>

        <b>help</b><br>
        <b>/userinfo ID</b><br>
        <b>/userinfo LOGIN</b><br>
        <b>/badgeadd ID INSIGNIA</b><br>
        <b>/badgeadd LOGIN INSIGNIA</b><br>
        <b>/badgeremove ID INSIGNIA</b><br>
        <b>/badgeremove LOGIN INSIGNIA</b><br>
        <b>clear</b><br><br>

        Exemplos:<br>
        /userinfo 4<br>
        /userinfo philippe.oliveira<br>
        /badgeadd 4 suporte<br>
        /badgeadd philippe.oliveira suporte
    ');
}

$parts = preg_split('/\s+/', $command);
$main = strtolower($parts[0] ?? '');

try {
    require_once __DIR__ . '/../../config/database.php';

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        responder(false, 'Erro ao conectar no banco de dados.', 500);
    }

    garantirTabelaInsignias($conn);

    if ($main === '/userinfo') {
        $target = trim($parts[1] ?? '');

        if ($target === '') {
            responder(false, 'Use: /userinfo ID ou LOGIN');
        }

        $user = buscarUsuarioPorIdOuLogin($conn, $target);

        if (!$user) {
            responder(false, 'Usuário não encontrado.');
        }

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'type'    => 'userinfo',
            'data'    => [
                'id'      => (int)$user['id'],
                'nome'    => htmlspecialchars((string)$user['nome'],   ENT_QUOTES, 'UTF-8'),
                'usuario' => htmlspecialchars((string)$user['usuario'], ENT_QUOTES, 'UTF-8'),
                'email'   => htmlspecialchars((string)$user['email'],   ENT_QUOTES, 'UTF-8'),
                'nivel'   => htmlspecialchars((string)$user['nivel'],   ENT_QUOTES, 'UTF-8'),
                'cargo'   => htmlspecialchars((string)$user['cargo'],   ENT_QUOTES, 'UTF-8'),
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($main === '/badgeadd') {
        $target = trim($parts[1] ?? '');
        $badge = strtolower(trim($parts[2] ?? ''));

        if ($target === '' || $badge === '') {
            responder(false, 'Use: /badgeadd ID_OU_LOGIN INSIGNIA');
        }

        if (!preg_match('/^[a-z0-9_\-]+$/', $badge)) {
            responder(false, 'Nome da insígnia inválido.');
        }

        $user = buscarUsuarioPorIdOuLogin($conn, $target);

        if (!$user) {
            responder(false, 'Usuário não encontrado.');
        }

        $userId = (int)$user['id'];

        $stmt = $conn->prepare("
            INSERT INTO usuario_insignias
            (
                usuario_id,
                insignia,
                criado_por,
                criado_em
            )
            VALUES
            (
                :usuario_id,
                :insignia,
                :criado_por,
                NOW()
            )
        ");

        try {
            $stmt->execute([
                ':usuario_id' => $userId,
                ':insignia' => $badge,
                ':criado_por' => $_SESSION['user_id'] ?? null
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }

        responder(true,
            'Insígnia <b>' . htmlspecialchars($badge) . '</b> adicionada ao usuário <b>' .
            htmlspecialchars($user['usuario']) . '</b> ID ' . $userId . '.'
        );
    }

    if ($main === '/badgeremove') {
        $target = trim($parts[1] ?? '');
        $badge = strtolower(trim($parts[2] ?? ''));

        if ($target === '' || $badge === '') {
            responder(false, 'Use: /badgeremove ID_OU_LOGIN INSIGNIA');
        }

        $user = buscarUsuarioPorIdOuLogin($conn, $target);

        if (!$user) {
            responder(false, 'Usuário não encontrado.');
        }

        $userId = (int)$user['id'];

        $stmt = $conn->prepare("
            DELETE FROM usuario_insignias
            WHERE usuario_id = :usuario_id
            AND insignia = :insignia
        ");

        $stmt->execute([
            ':usuario_id' => $userId,
            ':insignia' => $badge
        ]);

        responder(true,
            'Insígnia <b>' . htmlspecialchars($badge) . '</b> removida do usuário <b>' .
            htmlspecialchars($user['usuario']) . '</b> ID ' . $userId . '.'
        );
    }

    responder(false, 'Comando não reconhecido. Digite: help');

} catch (Throwable $e) {
    responder(
        false,
        'Erro interno na API:<br><br>' . htmlspecialchars($e->getMessage()),
        500
    );
}
