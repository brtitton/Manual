<?php
require_once __DIR__ . '/../../security.php';
security_require_login_json();
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true) ?? [];

if ($method !== 'GET') {
    security_require_manage_ticket_types_json();
    security_require_csrf_json($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
}

require_once __DIR__ . '/../../config/database.php';
$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Erro de banco de dados'], JSON_UNESCAPED_UNICODE);
    exit;
}

function require_novo_usuario_acessos_schema(PDO $conn): void
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute([':table_name' => 'novo_usuario_acessos']);
    if ((int)$stmt->fetchColumn() === 0) {
        throw new RuntimeException(
            'Tabela novo_usuario_acessos não existe. Aplique a migration 20260712_novo_usuario_acessos.sql.'
        );
    }
}

try {
    require_novo_usuario_acessos_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

switch ($method) {
    case 'GET':
        $soAtivos = isset($_GET['ativos']) && $_GET['ativos'] === '1';
        $sql = "SELECT * FROM novo_usuario_acessos" . ($soAtivos ? " WHERE ativo = 1" : "") . " ORDER BY ordem ASC, id ASC";
        $stmt = $conn->query($sql);
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
        break;

    case 'POST':
        $nome = trim($input['nome'] ?? '');
        if (!$nome) {
            echo json_encode(['ok' => false, 'error' => 'Nome obrigatório'], JSON_UNESCAPED_UNICODE);
            break;
        }
        $exige = (int)($input['exige_perfil'] ?? 0);
        $ativo = (int)($input['ativo'] ?? 1);
        $ordem = (int)($input['ordem'] ?? 0);
        $stmt = $conn->prepare("INSERT INTO novo_usuario_acessos (nome, exige_perfil, ativo, ordem) VALUES (?, ?, ?, ?)");
        $stmt->execute([$nome, $exige, $ativo, $ordem]);
        echo json_encode(['ok' => true, 'id' => (int)$conn->lastInsertId()], JSON_UNESCAPED_UNICODE);
        break;

    case 'PUT':
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok' => false, 'error' => 'ID obrigatório'], JSON_UNESCAPED_UNICODE); break; }
        $fields = [];
        $params = [];
        if (isset($input['nome']))        { $fields[] = 'nome = ?';         $params[] = trim($input['nome']); }
        if (isset($input['exige_perfil'])){ $fields[] = 'exige_perfil = ?'; $params[] = (int)$input['exige_perfil']; }
        if (isset($input['ativo']))       { $fields[] = 'ativo = ?';        $params[] = (int)$input['ativo']; }
        if (isset($input['ordem']))       { $fields[] = 'ordem = ?';        $params[] = (int)$input['ordem']; }
        if (!$fields) { echo json_encode(['ok' => false, 'error' => 'Nada para atualizar'], JSON_UNESCAPED_UNICODE); break; }
        $params[] = $id;
        $stmt = $conn->prepare("UPDATE novo_usuario_acessos SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($params);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        break;

    case 'DELETE':
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok' => false, 'error' => 'ID obrigatório'], JSON_UNESCAPED_UNICODE); break; }
        $stmt = $conn->prepare("DELETE FROM novo_usuario_acessos WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        break;

    default:
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Método não suportado'], JSON_UNESCAPED_UNICODE);
}
