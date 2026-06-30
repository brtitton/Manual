<?php
/**
 * API: Obter Preferências Visuais do Usuário
 * Permite sincronização entre dispositivos
 */

require_once __DIR__ . '/../../security.php';
security_require_login_json();

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../../config/database.php';

$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    echo json_encode([
        'success' => true,
        'preferences' => [],
        'count' => 0,
        'warning' => 'Conexão com banco indisponível. Usando preferências locais.'
    ]);
    exit;
}

// Apenas GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Método não permitido'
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

try {
    $stmt = $conn->prepare("
        SELECT preference_key, preference_value, updated_at
        FROM user_preferences
        WHERE user_id = :user_id
    ");

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Transformar em objeto chave-valor
    $preferences = [];
    foreach ($rows as $row) {
        $preferences[$row['preference_key']] = $row['preference_value'];
    }

    // Se usuário não tem preferências salvas, retorna os padrões do projeto
    $defaults = array(
        'color' => 'green',
        'font'  => 'system',
        'size'  => 'medium',
    );
    foreach ($defaults as $key => $value) {
        if (!isset($preferences[$key])) {
            $preferences[$key] = $value;
        }
    }

    echo json_encode([
        'success' => true,
        'preferences' => $preferences,
        'count' => count($preferences)
    ]);

} catch (Throwable $e) {
    $diagnosticId = 'PREF-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    $message = $e->getMessage();

    error_log("[get_preferences.php][$diagnosticId] Erro ao obter preferências: " . $message);

    echo json_encode([
        'success' => true,
        'preferences' => [],
        'count' => 0,
        'warning' => 'Preferências visuais indisponíveis no banco. Usando preferências locais do navegador.',
        'diagnostic_code' => $diagnosticId
    ], JSON_UNESCAPED_UNICODE);
}
