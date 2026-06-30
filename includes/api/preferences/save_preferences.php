<?php
/**
 * API: Salvar Preferências Visuais do Usuário
 * Sincroniza preferências entre dispositivos
 */

require_once __DIR__ . '/../../security.php';
security_require_login_json();

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../../config/database.php';

$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro de conexão com banco de dados'
    ]);
    exit;
}

// Apenas POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Método não permitido'
    ]);
    exit;
}

// Validar CSRF
$inputJSON = file_get_contents('php://input');
$input = json_decode($inputJSON, true);

if (!isset($input['csrf_token']) || !security_validate_csrf($input['csrf_token'])) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Token CSRF inválido'
    ]);
    exit;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($userId === 0) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Usuário não autenticado'
    ]);
    exit;
}

// Validar dados
$preferences = $input['preferences'] ?? [];

if (empty($preferences) || !is_array($preferences)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Preferências inválidas'
    ]);
    exit;
}

// Keys permitidas
$allowedKeys = ['color', 'font', 'size', 'icons', 'theme'];

try {
    $conn->beginTransaction();

    $saved = [];
    $errors = [];

    foreach ($preferences as $key => $value) {
        // Validar key
        if (!in_array($key, $allowedKeys)) {
            $errors[] = "Chave inválida: $key";
            continue;
        }

        // Validar value
        if (!is_string($value) || strlen($value) > 255) {
            $errors[] = "Valor inválido para: $key";
            continue;
        }

        // INSERT ou UPDATE
        $stmt = $conn->prepare("
            INSERT INTO user_preferences (user_id, preference_key, preference_value)
            VALUES (:user_id, :key, :value)
            ON DUPLICATE KEY UPDATE
                preference_value = VALUES(preference_value),
                updated_at = CURRENT_TIMESTAMP
        ");

        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':key', $key, PDO::PARAM_STR);
        $stmt->bindValue(':value', $value, PDO::PARAM_STR);
        $stmt->execute();

        $saved[] = $key;
    }

    $conn->commit();

    // Atualizar sessão imediatamente — user_theme.php lê de $_SESSION['user_prefs']
    // Isso garante que a PRÓXIMA página já renderize com a cor correta (sem nova consulta ao banco)
    if (!isset($_SESSION['user_prefs']) || !is_array($_SESSION['user_prefs'])) {
        $_SESSION['user_prefs'] = array('color' => 'green', 'font' => 'system', 'size' => 'medium');
    }
    foreach ($saved as $key) {
        if (isset($preferences[$key])) {
            $_SESSION['user_prefs'][$key] = $preferences[$key];
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Preferências salvas com sucesso',
        'saved' => $saved,
        'errors' => $errors
    ]);

} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $diagnosticId = 'PREFSAVE-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    $message = $e->getMessage();

    error_log("[save_preferences.php][$diagnosticId] Erro ao salvar preferências: " . $message);

    echo json_encode([
        'success' => false,
        'message' => 'Erro ao salvar preferência no banco de dados.',
        'saved' => [],
        'errors' => [$message],
        'diagnostic_code' => $diagnosticId
    ], JSON_UNESCAPED_UNICODE);
}
