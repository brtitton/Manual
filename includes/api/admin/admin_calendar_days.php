<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/SystemCalendar.php';
require_once __DIR__ . '/../../audit.php';

security_require_manage_system_settings_json();

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Banco de dados indisponível.'], 500);
    }

    $calendar = new SystemCalendar($conn);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $year = (int)($_GET['year'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int)date('Y');
        }

        security_json([
            'success' => true,
            'year' => $year,
            'days' => $calendar->list($year),
        ]);
    }

    security_require_post_json();
    security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    $action = (string)($_POST['action'] ?? '');
    $userId = (int)($_SESSION['user_id'] ?? 0) ?: null;

    if ($action === 'save') {
        $day = $calendar->save($_POST, $userId);
        audit_log($conn, 'calendar_day_save', 'system_calendar_day', $day['id'] ?? null, 'Dia operacional salvo no calendário.', [
            'calendar_date' => $day['calendar_date'] ?? null,
            'day_type' => $day['day_type'] ?? null,
        ]);
        security_json(['success' => true, 'day' => $day]);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            security_json(['success' => false, 'message' => 'Registro inválido.'], 400);
        }
        $calendar->delete($id);
        audit_log($conn, 'calendar_day_delete', 'system_calendar_day', $id, 'Dia operacional removido do calendário.');
        security_json(['success' => true]);
    }

    if ($action === 'seed_fixed_holidays') {
        $year = (int)($_POST['year'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int)date('Y');
        }
        $created = $calendar->seedBrazilFixedHolidays($year, $userId);
        audit_log($conn, 'calendar_seed_holidays', 'system_calendar_day', null, 'Feriados fixos nacionais carregados.', [
            'year' => $year,
            'created' => $created,
        ]);
        security_json(['success' => true, 'created' => $created, 'days' => $calendar->list($year)]);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('[CALENDAR] ' . $e->getMessage());
    security_json(['success' => false, 'message' => $e->getMessage()], 500);
}
