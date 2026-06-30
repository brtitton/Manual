<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_view_audit_json();

function audit_export_value($value): string {
    if (is_array($value)) {
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }
    return trim(str_replace(["\r", "\n", "\t"], ' ', (string)$value));
}

function audit_export_filename(string $extension): string {
    return 'auditoria_sistema_' . date('Ymd_His') . '.' . $extension;
}

function audit_stream_export(array $rows, string $format): void {
    $headers = ['Data', 'Usuário', 'Perfil', 'Ação', 'Entidade', 'ID Entidade', 'Descrição', 'IP', 'Navegador', 'Metadados'];
    $filename = audit_export_filename($format === 'txt' ? 'txt' : 'csv');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if ($format === 'txt') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "Auditoria do Sistema" . PHP_EOL;
        echo "Gerado em: " . date('d/m/Y H:i:s') . PHP_EOL;
        echo "Total de registros: " . count($rows) . PHP_EOL;
        echo str_repeat('=', 110) . PHP_EOL . PHP_EOL;

        foreach ($rows as $row) {
            echo 'Data: ' . audit_export_value($row['created_at'] ?? '') . PHP_EOL;
            echo 'Usuário: ' . audit_export_value($row['user_name'] ?? 'Sistema') . ' | Perfil: ' . audit_export_value($row['user_level'] ?? '') . PHP_EOL;
            echo 'Ação: ' . audit_export_value($row['action_label'] ?? $row['action'] ?? '') . ' | Entidade: ' . audit_export_value($row['entity_type'] ?? '') . ' #' . audit_export_value($row['entity_id'] ?? '') . PHP_EOL;
            echo 'Descrição: ' . audit_export_value($row['description'] ?? '') . PHP_EOL;
            echo 'Origem: ' . audit_export_value($row['ip_address'] ?? '') . ' | ' . audit_export_value($row['user_agent'] ?? '') . PHP_EOL;
            echo 'Metadados: ' . audit_export_value($row['metadata'] ?? []) . PHP_EOL;
            echo str_repeat('-', 110) . PHP_EOL;
        }
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";

    $fh = fopen('php://output', 'wb');
    fputcsv($fh, $headers, ';');
    foreach ($rows as $row) {
        fputcsv($fh, [
            audit_export_value($row['created_at'] ?? ''),
            audit_export_value($row['user_name'] ?? 'Sistema'),
            audit_export_value($row['user_level'] ?? ''),
            audit_export_value($row['action_label'] ?? $row['action'] ?? ''),
            audit_export_value($row['entity_type'] ?? ''),
            audit_export_value($row['entity_id'] ?? ''),
            audit_export_value($row['description'] ?? ''),
            audit_export_value($row['ip_address'] ?? ''),
            audit_export_value($row['user_agent'] ?? ''),
            audit_export_value($row['metadata'] ?? []),
        ], ';');
    }
    fclose($fh);
    exit;
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        security_json(['success' => false, 'message' => 'Erro de conexão com banco de dados.'], 500);
    }

    audit_ensure_table($conn);

    $limit = (int)($_GET['limit'] ?? 50);
    if ($limit < 10) $limit = 10;
    if ($limit > 200) $limit = 200;

    $offset = (int)($_GET['offset'] ?? 0);
    if ($offset < 0) $offset = 0;

    $action = trim((string)($_GET['action'] ?? ''));
    $entity = trim((string)($_GET['entity'] ?? ''));
    $userFilter = (int)($_GET['user_id'] ?? 0);
    $ipFilter = trim((string)($_GET['ip'] ?? ''));
    $criticalOnly = (string)($_GET['critical'] ?? '') === '1';
    $query = trim((string)($_GET['q'] ?? ''));
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    $export = strtolower(trim((string)($_GET['export'] ?? '')));

    $where = [];
    $params = [];

    if ($action !== '') {
        $where[] = 'action = :action';
        $params[':action'] = $action;
    }

    if ($entity !== '') {
        $where[] = 'entity_type = :entity';
        $params[':entity'] = $entity;
    }

    if ($userFilter > 0) {
        $where[] = 'user_id = :user_id';
        $params[':user_id'] = $userFilter;
    }

    if ($ipFilter !== '') {
        $where[] = 'ip_address LIKE :ip';
        $params[':ip'] = '%' . $ipFilter . '%';
    }

    if ($criticalOnly) {
        $where[] = "action IN ('ticket_delete','user_delete','login_failed')";
    }

    if ($query !== '') {
        $where[] = '(description LIKE :q OR user_name LIKE :q OR entity_id LIKE :q OR action LIKE :q)';
        $params[':q'] = '%' . $query . '%';
    }

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[] = 'created_at >= :date_from';
        $params[':date_from'] = $dateFrom . ' 00:00:00';
    }

    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[] = 'created_at <= :date_to';
        $params[':date_to'] = $dateTo . ' 23:59:59';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    if (in_array($export, ['csv', 'txt'], true)) {
        $exportStmt = $conn->prepare("
            SELECT id, user_id, user_name, user_level, action, entity_type, entity_id,
                   description, metadata_json, ip_address, user_agent, created_at
            FROM audit_logs
            {$whereSql}
            ORDER BY created_at DESC, id DESC
            LIMIT 50000
        ");
        foreach ($params as $key => $value) {
            $exportStmt->bindValue($key, $value);
        }
        $exportStmt->execute();
        $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($exportRows as &$row) {
            $row['action_label'] = audit_action_label((string)$row['action']);
            $row['metadata'] = [];
            if (!empty($row['metadata_json'])) {
                $decoded = json_decode((string)$row['metadata_json'], true);
                $row['metadata'] = is_array($decoded) ? $decoded : [];
            }
            unset($row['metadata_json']);
        }
        unset($row);

        audit_stream_export($exportRows, $export);
    }

    $countStmt = $conn->prepare("SELECT COUNT(*) FROM audit_logs {$whereSql}");
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $total = (int)$countStmt->fetchColumn();

    $stmt = $conn->prepare("
        SELECT id, user_id, user_name, user_level, action, entity_type, entity_id,
               description, metadata_json, ip_address, user_agent, created_at
        FROM audit_logs
        {$whereSql}
        ORDER BY created_at DESC, id DESC
        LIMIT :limit OFFSET :offset
    ");

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($logs as &$log) {
        $log['action_label'] = audit_action_label((string)$log['action']);
        $log['metadata'] = [];
        if (!empty($log['metadata_json'])) {
            $decoded = json_decode((string)$log['metadata_json'], true);
            $log['metadata'] = is_array($decoded) ? $decoded : [];
        }
        unset($log['metadata_json']);
    }
    unset($log);

    $stats = [
        'total' => $total,
        'today' => 0,
        'users' => 0,
        'critical' => 0,
    ];

    $stats['today'] = (int)$conn->query("SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $stats['users'] = (int)$conn->query("SELECT COUNT(DISTINCT user_id) FROM audit_logs WHERE user_id IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
    $stats['critical'] = (int)$conn->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('ticket_delete','user_delete','login_failed') AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();

    $actions = $conn->query("SELECT action, COUNT(*) total FROM audit_logs GROUP BY action ORDER BY action ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($actions as &$item) {
        $item['label'] = audit_action_label((string)$item['action']);
    }
    unset($item);

    $users = $conn->query("
        SELECT user_id, COALESCE(NULLIF(user_name, ''), CONCAT('Usuário #', user_id)) AS user_name, COUNT(*) AS total
        FROM audit_logs
        WHERE user_id IS NOT NULL
        GROUP BY user_id, COALESCE(NULLIF(user_name, ''), CONCAT('Usuário #', user_id))
        ORDER BY user_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    security_json([
        'success' => true,
        'logs' => $logs,
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => ($offset + $limit) < $total,
        'stats' => $stats,
        'actions' => $actions,
        'users' => $users,
    ]);
} catch (Throwable $e) {
    error_log('Erro ao listar auditoria: ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro ao listar auditoria: ' . $e->getMessage()], 500);
}
