<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/ScheduledTasks.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_manage_scheduled_tasks_json();

function auditScheduledTask(string $action, $taskId, string $description, array $metadata = []): void
{
    try {
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn) {
            audit_log($conn, $action, 'scheduled_task', $taskId, $description, $metadata);
        }
    } catch (Throwable $e) {
        error_log('[AUDIT] Falha ao auditar tarefa agendada: ' . $e->getMessage());
    }
}

try {
    $service = new ScheduledTasks();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        security_json([
            'success' => true,
            'tasks' => $service->list(),
        ]);
    }

    security_require_post_json();
    security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $task = $service->save($_POST, (int)($_SESSION['user_id'] ?? 0));
        auditScheduledTask('scheduled_task_save', $task['id'] ?? null, 'Tarefa agendada salva: ' . ($task['name'] ?? ''), ['task_key' => $task['task_key'] ?? '', 'frequency' => $task['frequency'] ?? '']);
        security_json(['success' => true, 'task' => $task]);
    }

    if ($action === 'toggle' && $id > 0) {
        $task = $service->toggle($id);
        auditScheduledTask('scheduled_task_toggle', $id, 'Status de tarefa agendada alterado: ' . ($task['name'] ?? '#' . $id), ['active' => $task['active'] ?? null]);
        security_json(['success' => true, 'task' => $task]);
    }

    if ($action === 'delete' && $id > 0) {
        $service->delete($id);
        auditScheduledTask('scheduled_task_delete', $id, 'Tarefa agendada excluída.');
        security_json(['success' => true]);
    }

    if ($action === 'run' && $id > 0) {
        $result = $service->runNow($id);
        auditScheduledTask('scheduled_task_run', $id, 'Tarefa agendada executada manualmente.', ['success' => $result['success'] ?? false, 'message' => $result['message'] ?? '']);
        security_json(['success' => $result['success'], 'result' => $result], $result['success'] ? 200 : 500);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('Erro em tarefas agendadas: ' . $e->getMessage());
    security_json(['success' => false, 'message' => $e->getMessage()], 500);
}
