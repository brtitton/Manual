<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_announcements_json();

require_once __DIR__ . '/../../config/database.php';

try {
    $db = new Database();
    $conn = $db->getConnection();

    $sql = "
        SELECT
            a.id,
            a.title,
            a.message,
            a.type,
            a.target_type,
            a.target_user_id,
            a.created_by,
            a.created_at
        FROM admin_announcements a
        WHERE a.deleted_at IS NULL
          AND a.is_active = 1
        ORDER BY a.created_at DESC
        LIMIT 100
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    $total = count($rows);
    $globais = 0;

    foreach ($rows as $row) {
        $tipo = strtolower((string)($row['type'] ?? 'global'));
        $tipoLabel = 'Sistema';

        switch ($tipo) {
            case 'ticket':
                $tipoLabel = 'Chamado';
                break;
            case 'admin':
                $tipoLabel = 'Usuário';
                break;
            case 'global':
                $tipoLabel = 'Sistema';
                break;
            case 'access':
                $tipoLabel = 'Acesso';
                break;
        }

        $destino = strtolower((string)($row['target_type'] ?? 'all'));
        $destinoLabel = 'Todos os usuários';

        switch ($destino) {
            case 'admins':
                $destinoLabel = 'Somente admins';
                break;
            case 'user':
                $destinoLabel = 'Usuário ID ' . (int)($row['target_user_id'] ?? 0);
                break;
            case 'all':
            default:
                $destinoLabel = 'Todos os usuários';
                break;
        }

        if ($destino === 'all') {
            $globais++;
        }

        $items[] = [
            'id' => (int)$row['id'],
            'titulo' => $row['title'] ?? '',
            'mensagem' => $row['message'] ?? '',
            'tipo_label' => $tipoLabel,
            'destino_label' => $destinoLabel,
            'is_read' => false,
            'data' => !empty($row['created_at']) ? date('d/m/Y H:i', strtotime($row['created_at'])) : '-'
        ];
    }

    echo json_encode([
        'success' => true,
        'items' => $items,
        'summary' => [
            'total' => $total,
            'nao_lidos' => 0,
            'lidos' => 0,
            'globais' => $globais
        ]
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar avisos.',
        'debug' => $e->getMessage()
    ]);
}
