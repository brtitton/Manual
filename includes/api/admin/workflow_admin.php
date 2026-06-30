<?php
/**
 * API Admin: CRUD de status e transições do workflow.
 * POST: csrf_token + action + dados
 *
 * Actions:
 *   status_create  — cria status
 *   status_update  — atualiza status
 *   status_toggle  — ativa/desativa
 *   trans_create   — cria transição
 *   trans_delete   — remove transição
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/WorkflowEngine.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
header('Content-Type: application/json; charset=utf-8');

// Somente admin/dev
$nivel = Permissions::currentLevel();
if (!Permissions::isAdminLevel($nivel)) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'message' => 'Acesso negado.'), JSON_UNESCAPED_UNICODE);
    exit;
}

$db   = new Database();
$conn = $db->getConnection();
try { WorkflowEngine::ensureSchema($conn); } catch (Throwable $e) {}

$action = trim($_POST['action'] ?? '');

try {
    switch ($action) {

        // ---- Criar status ----
        case 'status_create': {
            $slug  = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['slug'] ?? '')));
            $name  = trim($_POST['name'] ?? '');
            $color = trim($_POST['color'] ?? '#6c757d');
            $icon  = trim($_POST['icon'] ?? 'radio_button_unchecked');
            $order = (int)($_POST['sort_order'] ?? 10);
            $init  = (int)($_POST['is_initial'] ?? 0) === 1 ? 1 : 0;
            $final = (int)($_POST['is_final'] ?? 0) === 1 ? 1 : 0;
            $roles = $_POST['allowed_roles'] ?? '[]';

            if ($slug === '' || $name === '') {
                echo json_encode(array('success' => false, 'message' => 'Slug e nome são obrigatórios.'), JSON_UNESCAPED_UNICODE);
                exit;
            }

            $st = $conn->prepare("INSERT INTO ticket_statuses (slug,name,color,icon,sort_order,is_initial,is_final,allowed_roles) VALUES (?,?,?,?,?,?,?,?)");
            $st->execute(array($slug, $name, $color, $icon, $order, $init, $final, $roles));
            echo json_encode(array('success' => true, 'message' => 'Status criado com sucesso.', 'id' => (int)$conn->lastInsertId()), JSON_UNESCAPED_UNICODE);
            break;
        }

        // ---- Atualizar status ----
        case 'status_update': {
            $id    = (int)($_POST['id'] ?? 0);
            $name  = trim($_POST['name'] ?? '');
            $color = trim($_POST['color'] ?? '#6c757d');
            $icon  = trim($_POST['icon'] ?? 'radio_button_unchecked');
            $order = (int)($_POST['sort_order'] ?? 10);
            $init  = (int)($_POST['is_initial'] ?? 0) === 1 ? 1 : 0;
            $final = (int)($_POST['is_final'] ?? 0) === 1 ? 1 : 0;
            $roles = $_POST['allowed_roles'] ?? '[]';

            if ($id <= 0 || $name === '') {
                echo json_encode(array('success' => false, 'message' => 'Dados inválidos.'), JSON_UNESCAPED_UNICODE);
                exit;
            }

            $st = $conn->prepare("UPDATE ticket_statuses SET name=?,color=?,icon=?,sort_order=?,is_initial=?,is_final=?,allowed_roles=?,updated_at=NOW() WHERE id=?");
            $st->execute(array($name, $color, $icon, $order, $init, $final, $roles, $id));
            echo json_encode(array('success' => true, 'message' => 'Status atualizado.'), JSON_UNESCAPED_UNICODE);
            break;
        }

        // ---- Toggle ativo ----
        case 'status_toggle': {
            $id     = (int)($_POST['id'] ?? 0);
            $active = (int)($_POST['active'] ?? 0) === 1 ? 0 : 1; // inverte
            if ($id <= 0) {
                echo json_encode(array('success' => false, 'message' => 'ID inválido.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $st = $conn->prepare("UPDATE ticket_statuses SET is_active=?,updated_at=NOW() WHERE id=?");
            $st->execute(array($active, $id));
            echo json_encode(array('success' => true, 'message' => $active ? 'Status ativado.' : 'Status desativado.'), JSON_UNESCAPED_UNICODE);
            break;
        }

        // ---- Criar transição ----
        case 'trans_create': {
            $from  = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['from_slug'] ?? '')));
            $to    = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['to_slug'] ?? '')));
            $roles = $_POST['allowed_roles'] ?? '["admin","tecnico"]';

            if ($from === '' || $to === '' || $from === $to) {
                echo json_encode(array('success' => false, 'message' => 'Origem e destino inválidos.'), JSON_UNESCAPED_UNICODE);
                exit;
            }

            $st = $conn->prepare("INSERT IGNORE INTO ticket_status_transitions (from_slug,to_slug,allowed_roles) VALUES (?,?,?)");
            $st->execute(array($from, $to, $roles));
            echo json_encode(array('success' => true, 'message' => 'Transição criada.'), JSON_UNESCAPED_UNICODE);
            break;
        }

        // ---- Deletar transição ----
        case 'trans_delete': {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(array('success' => false, 'message' => 'ID inválido.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $st = $conn->prepare("DELETE FROM ticket_status_transitions WHERE id = ?");
            $st->execute(array($id));
            echo json_encode(array('success' => true, 'message' => 'Transição removida.'), JSON_UNESCAPED_UNICODE);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(array('success' => false, 'message' => 'Ação inválida: ' . htmlspecialchars($action)), JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    error_log('[workflow_admin] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(array('success' => false, 'message' => 'Erro interno: ' . $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
