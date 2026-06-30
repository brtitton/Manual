<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_tickets_json();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';

try {
    $db = new Database();
    $conn = $db->getConnection();
    ConfidentialTickets::ensureSchema($conn);

    $sql = "
        SELECT
            c.id, c.usuario_id, c.is_confidential, c.solicitante,
            c.tipo_solicitacao, c.assunto, c.responsavel, c.status, c.atendente_id
        FROM chamados c
        ORDER BY c.id DESC
        LIMIT 200
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    $pendentes = 0;
    $concluidos = 0;
    $tecnicosIds = [];

    foreach ($rows as $row) {
        $restricted = ConfidentialTickets::isTicketConfidential($row) && !ConfidentialTickets::currentUserCanViewTicket($conn, $row);
        $statusRaw = strtoupper(trim((string)($row['status'] ?? '')));
        $statusKey = 'pendente';
        $statusLabel = 'Pendente';

        if (in_array($statusRaw, ['FECHADO', 'CONCLUIDO', 'CONCLUÍDO'], true)) {
            $statusKey = 'concluido';
            $statusLabel = 'Concluído';
            $concluidos++;
        } elseif (in_array($statusRaw, ['EM ANDAMENTO', 'EM_ANDAMENTO'], true)) {
            $statusKey = 'em_andamento';
            $statusLabel = 'Em andamento';
            $pendentes++;
        } else {
            $statusKey = 'pendente';
            $statusLabel = $statusRaw !== '' ? ucfirst(strtolower($statusRaw)) : 'Pendente';
            $pendentes++;
        }

        if (!empty($row['atendente_id'])) {
            $tecnicosIds[] = (int)$row['atendente_id'];
        }

        $items[] = [
            'id' => (int)$row['id'],
            'sigiloso' => ConfidentialTickets::isTicketConfidential($row),
            'restrito' => $restricted,
            'solicitante' => $restricted ? 'Chamado sigiloso' : ($row['solicitante'] ?? '-'),
            'tipo' => $restricted ? 'Sigiloso' : ($row['tipo_solicitacao'] ?? '-'),
            'titulo' => $restricted ? 'Conteúdo restrito' : ($row['assunto'] ?? '-'),
            'tecnico' => $row['responsavel'] ?? 'Não atribuído',
            'status' => $statusKey,
            'status_label' => $statusLabel,
            'data' => 'Chamado #' . (int)$row['id']
        ];
    }

    echo json_encode([
        'success' => true,
        'items' => $items,
        'summary' => [
            'total' => count($items),
            'pendentes' => $pendentes,
            'concluidos' => $concluidos,
            'tecnicos' => count(array_unique($tecnicosIds))
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar chamados.',
        'debug' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
