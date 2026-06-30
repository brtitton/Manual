<?php
declare(strict_types=1);

require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_admin_or_developer_json();

try {
    $db   = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Erro de conexão.'], 500);
    }

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($method === 'GET') {
        $page      = max(1, (int)($_GET['page'] ?? 1));
        $perPage   = min(100, max(10, (int)($_GET['per_page'] ?? 25)));
        $offset    = ($page - 1) * $perPage;
        $search    = trim($_GET['search'] ?? '');
        $from      = trim($_GET['from'] ?? '');
        $to        = trim($_GET['to'] ?? '');
        $exportCsv = strtolower(trim((string)($_GET['export'] ?? ''))) === 'csv';

        $where  = ['1=1'];
        $params = [];

        if ($search !== '') {
            $where[]         = '(s.nome LIKE :q OR s.cpf_digits LIKE :q OR s.contrato LIKE :q OR s.telefone_digits LIKE :q OR s.cidade LIKE :q OR s.numero_prestacao LIKE :q)';
            $params[':q']    = '%' . $search . '%';
        }
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $where[]           = 's.data_contato >= :from';
            $params[':from']   = $from;
        }
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $where[]         = 's.data_contato <= :to';
            $params[':to']   = $to;
        }

        $whereStr = implode(' AND ', $where);

        if ($exportCsv) {
            $stmt = $conn->prepare("
                SELECT s.created_at, s.rec1, s.rec2, s.contrato, s.nome, s.cpf,
                       s.telefone, s.data_contato, s.hora_contato,
                       s.numero_prestacao, s.cidade, s.origem_ip, s.json_id
                FROM sgh_boleto_webhook_recebidos s
                WHERE $whereStr
                ORDER BY s.created_at DESC
            ");
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->execute();

            $filename = 'sgh_boletos_recebidos_' . date('Ymd_His') . '.csv';
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array(
                'rec_1',
                'rec_2',
                'numero_contrato',
                'nome_mutuario',
                'cpf',
                'telefone',
                'data_contato',
                'hora_contato',
                'numero_prestacao',
                'cidade',
                'recebido_em',
                'origem_ip',
                'json_id',
            ), ';');

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, array(
                    $row['rec1'] ?? '',
                    $row['rec2'] ?? '',
                    $row['contrato'] ?? '',
                    $row['nome'] ?? '',
                    $row['cpf'] ?? '',
                    $row['telefone'] ?? '',
                    $row['data_contato'] ?? '',
                    $row['hora_contato'] ?? '',
                    $row['numero_prestacao'] ?? '',
                    $row['cidade'] ?? '',
                    $row['created_at'] ?? '',
                    $row['origem_ip'] ?? '',
                    $row['json_id'] ?? '',
                ), ';');
            }
            fclose($out);
            exit;
        }

        header('Content-Type: application/json; charset=UTF-8');

        $countStmt = $conn->prepare("SELECT COUNT(*) FROM sgh_boleto_webhook_recebidos s WHERE $whereStr");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $conn->prepare("
            SELECT s.id, s.json_id, s.rec1, s.rec2, s.contrato, s.nome,
                   s.cpf, s.telefone, s.numero_prestacao, s.cidade,
                   s.data_contato, s.hora_contato,
                   s.origem_ip, s.created_at
            FROM sgh_boleto_webhook_recebidos s
            WHERE $whereStr
            ORDER BY s.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        security_json([
            'success' => true,
            'rows'    => $rows,
            'total'   => $total,
            'page'    => $page,
            'pages'   => (int)ceil($total / $perPage),
        ]);
    }

    security_json(['success' => false, 'message' => 'Método inválido.'], 405);

} catch (Throwable $e) {
    error_log('[admin_sgh_boleto_panel] ' . $e->getMessage());
    security_json(['success' => false, 'message' => 'Erro interno.'], 500);
}
