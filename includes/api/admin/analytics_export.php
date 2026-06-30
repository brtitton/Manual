<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_start_session();
security_require_login_redirect('../../../Index.php');

$csrfToken = $_GET['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!security_validate_csrf($csrfToken)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Token CSRF inválido.');
}

$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    http_response_code(500);
    exit('Erro de conexão com o banco.');
}

$userId = (int)(isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0);
$isAdmin = security_is_admin();

$chamadoSetorFiltro = trim((string)(isset($_GET['chamado_setor']) ? $_GET['chamado_setor'] : ''));
$chamadoTipoFiltro = trim((string)(isset($_GET['chamado_tipo']) ? $_GET['chamado_tipo'] : ''));
$chamadoUsuarioFiltro = (int)(isset($_GET['chamado_usuario']) ? $_GET['chamado_usuario'] : 0);

$where = $isAdmin ? '' : ' AND c.usuario_id = :scope_user_id';
$params = $isAdmin ? [] : [':scope_user_id' => $userId];

if ($chamadoSetorFiltro !== '') {
    $where .= " AND COALESCE(NULLIF(TRIM(u.setor), ''), 'Sem setor') = :chamado_setor";
    $params[':chamado_setor'] = $chamadoSetorFiltro;
}

if ($chamadoTipoFiltro !== '') {
    $where .= " AND COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') = :chamado_tipo";
    $params[':chamado_tipo'] = $chamadoTipoFiltro;
}

if ($isAdmin && $chamadoUsuarioFiltro > 0) {
    $where .= " AND c.usuario_id = :chamado_usuario";
    $params[':chamado_usuario'] = $chamadoUsuarioFiltro;
}

$stmt = $conn->prepare("
    SELECT
        c.id,
        COALESCE(u.nome, c.solicitante, 'Sem usuário') AS solicitante,
        COALESCE(u.email, c.email, '') AS email,
        COALESCE(NULLIF(TRIM(u.setor), ''), 'Sem setor') AS setor,
        COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_solicitacao,
        c.motivo,
        c.assunto,
        c.status,
        c.prioridade,
        c.urgencia,
        c.data_criacao,
        COALESCE(c.completed_at, c.data_atualizacao) AS data_conclusao,
        CASE
            WHEN COALESCE(c.completed_at, c.data_atualizacao) IS NOT NULL
            THEN TIMESTAMPDIFF(HOUR, c.data_criacao, COALESCE(c.completed_at, c.data_atualizacao))
            ELSE NULL
        END AS tempo_atendimento_horas
    FROM chamados c
    LEFT JOIN usuarios u ON u.id = c.usuario_id
    LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
    WHERE 1 = 1
    {$where}
    ORDER BY c.data_criacao DESC, c.id DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$filename = 'analytics_dashboard_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, [
    'ID',
    'Solicitante',
    'E-mail',
    'Setor',
    'Tipo de solicitação',
    'Motivo',
    'Assunto',
    'Status',
    'Prioridade',
    'Urgência',
    'Data de criação',
    'Data de conclusão',
    'Tempo atendimento (horas)',
], ';');

foreach ($rows as $row) {
    fputcsv($out, [
        isset($row['id']) ? $row['id'] : '',
        isset($row['solicitante']) ? $row['solicitante'] : '',
        isset($row['email']) ? $row['email'] : '',
        isset($row['setor']) ? $row['setor'] : '',
        isset($row['tipo_solicitacao']) ? $row['tipo_solicitacao'] : '',
        isset($row['motivo']) ? $row['motivo'] : '',
        isset($row['assunto']) ? $row['assunto'] : '',
        isset($row['status']) ? $row['status'] : '',
        isset($row['prioridade']) ? $row['prioridade'] : '',
        isset($row['urgencia']) ? $row['urgencia'] : '',
        isset($row['data_criacao']) ? $row['data_criacao'] : '',
        isset($row['data_conclusao']) ? $row['data_conclusao'] : '',
        isset($row['tempo_atendimento_horas']) ? $row['tempo_atendimento_horas'] : '',
    ], ';');
}

fclose($out);
exit;
