<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/TicketPasswordReset.php';

security_apply_headers();
header('Content-Type: application/json; charset=utf-8');

function n8n_password_tasks_authorization_header()
{
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['HTTP_AUTHORIZATION'];
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'authorization') {
                return (string)$value;
            }
        }
    }
    return '';
}

function n8n_password_tasks_input()
{
    $raw = file_get_contents('php://input');
    $json = $raw ? json_decode($raw, true) : null;
    if (is_array($json)) {
        return $json;
    }
    return $_POST ? $_POST : [];
}

function n8n_password_tasks_authenticate()
{
    $config = ticket_password_reset_config();
    if (empty($config['enabled'])) {
        security_json(['success' => false, 'message' => 'Integração n8n desativada.'], 503);
    }

    $expected = (string)(isset($config['api_token']) ? $config['api_token'] : '');
    $provided = '';
    $auth = n8n_password_tasks_authorization_header();

    if (stripos($auth, 'Bearer ') === 0) {
        $provided = trim(substr($auth, 7));
    }
    if ($provided === '' && !empty($_SERVER['HTTP_X_N8N_TOKEN'])) {
        $provided = (string)$_SERVER['HTTP_X_N8N_TOKEN'];
    }

    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        security_log_denied('Token inválido na API n8n de senhas.', [
            'endpoint' => 'n8n_password_tasks',
            'ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
        ]);
        security_json(['success' => false, 'message' => 'Não autorizado.'], 401);
    }
}

n8n_password_tasks_authenticate();

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    security_json(['success' => false, 'message' => 'Erro de conexão com o banco.'], 500);
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$action = strtolower(trim((string)(isset($_GET['action']) ? $_GET['action'] : (isset($_POST['action']) ? $_POST['action'] : 'list'))));
$input = n8n_password_tasks_input();

try {
    if ($action === 'list') {
        if (!in_array($method, ['GET', 'POST'], true)) {
            security_json(['success' => false, 'message' => 'Método não permitido.'], 405);
        }

        $config = ticket_password_reset_config();
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : (int)(isset($config['password_task_limit']) ? $config['password_task_limit'] : 20);
        $tasks = ticket_password_reset_claim_tasks($conn, $limit);

        security_json([
            'success' => true,
            'count' => count($tasks),
            'data' => $tasks,
        ]);
    }

    if ($action === 'complete') {
        if ($method !== 'POST') {
            security_json(['success' => false, 'message' => 'Método não permitido.'], 405);
        }

        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        $message = trim((string)(isset($input['message']) ? $input['message'] : 'Tarefa de senha concluída pelo n8n.'));
        if ($id <= 0) {
            security_json(['success' => false, 'message' => 'Informe o ID da tarefa.'], 400);
        }

        $stmt = $conn->prepare("SELECT id, chamado_id FROM ticket_password_resets WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            security_json(['success' => false, 'message' => 'Tarefa não encontrada.'], 404);
        }

        $update = $conn->prepare("
            UPDATE ticket_password_resets
            SET status = 'concluido',
                senha_criptografada = NULL,
                erro_processamento = NULL,
                processado_em = NOW()
            WHERE id = ?
        ");
        $update->execute([$id]);

        ticket_password_reset_add_history($conn, (int)$task['chamado_id'], $message);
        security_json(['success' => true, 'message' => 'Tarefa concluída.']);
    }

    if ($action === 'fail') {
        if ($method !== 'POST') {
            security_json(['success' => false, 'message' => 'Método não permitido.'], 405);
        }

        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        $error = trim((string)(isset($input['error']) ? $input['error'] : 'Erro informado pelo n8n.'));
        if ($id <= 0) {
            security_json(['success' => false, 'message' => 'Informe o ID da tarefa.'], 400);
        }

        $stmt = $conn->prepare("SELECT id, chamado_id FROM ticket_password_resets WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            security_json(['success' => false, 'message' => 'Tarefa não encontrada.'], 404);
        }

        $update = $conn->prepare("
            UPDATE ticket_password_resets
            SET status = 'erro',
                erro_processamento = ?,
                processado_em = NOW()
            WHERE id = ?
        ");
        $update->execute([$error, $id]);

        ticket_password_reset_add_history($conn, (int)$task['chamado_id'], 'n8n informou erro no processamento da senha: ' . $error);
        security_json(['success' => true, 'message' => 'Erro registrado.']);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('Erro na API n8n_password_tasks: ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro interno.'], 500);
}
