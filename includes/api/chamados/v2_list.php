<?php
/**
 * API V2 — Listagem paginada de chamados
 * GET /includes/api/chamados/v2_list.php
 *
 * Parâmetros GET:
 *   page        int     Página atual (default 1)
 *   per_page    int     Itens por página: 10|25|50|100 (default 25)
 *   status      string  ABERTO|EM ANDAMENTO|AGUARDANDO|AGENDADO|RESOLVIDO|CANCELADO|'' (todos)
 *   urgencia    string  baixa|media|alta|''
 *   tipo_id     int     ticket_type_id
 *   atendente_id int    Filtrar por atendente
 *   busca       string  Fulltext em assunto/descrição
 *   order_by    string  data_criacao|urgencia|status|assunto (default data_criacao)
 *   order_dir   string  DESC|ASC (default DESC)
 */

require_once __DIR__ . '/../../security.php';
security_require_login_redirect('../../../Index.php');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/chamados_v2_config.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';

header('Content-Type: application/json; charset=UTF-8');

// --- CSRF (header ou POST body) ---
$csrfReq = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || $csrfReq !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF inválido']);
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

$userId   = (int)($_SESSION['user_id'] ?? 0);
$userNivel = $_SESSION['user_level'] ?? 'usuario';
$userCargo = $_SESSION['user_cargo'] ?? '';
$userGrupo = $_SESSION['user_grupo'] ?? '';

// Se grupo não está na sessão, busca do banco (necessário para verificar acesso a sigilosos)
if ($userGrupo === '' && $userId > 0) {
    try {
        $stG = $conn->prepare("SELECT grupo, nivel, cargo FROM usuarios WHERE id = ? LIMIT 1");
        $stG->execute([$userId]);
        $uRow = $stG->fetch(PDO::FETCH_ASSOC);
        if ($uRow) {
            $userGrupo = $uRow['grupo'] ?? '';
            if ($userNivel === 'usuario') $userNivel = $uRow['nivel'] ?? $userNivel;
            if ($userCargo === '')        $userCargo = $uRow['cargo'] ?? $userCargo;
        }
    } catch (Throwable $e) {}
}

$canViewAll = Permissions::canManageTicketsFor($userNivel, $userCargo);
$isAdmin    = Permissions::isAdminLevel($userNivel);
$isTech     = Permissions::isTechnicianLevel($userNivel) || Permissions::isTechnicalCargo($userCargo);

// --- Parâmetros ---
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = (int)($_GET['per_page'] ?? CHAMADOS_V2_PER_PAGE_DEFAULT);
$allowedPP  = [10, 25, 50, 100];
if (!in_array($perPage, $allowedPP, true)) {
    $perPage = CHAMADOS_V2_PER_PAGE_DEFAULT;
}
$offset = ($page - 1) * $perPage;

$status      = trim($_GET['status']      ?? '');
$urgencia    = trim($_GET['urgencia']    ?? '');
$tipoId      = (int)($_GET['tipo_id']   ?? 0);
$atendenteId = (int)($_GET['atendente_id'] ?? 0);
$busca       = trim($_GET['busca']       ?? '');

$allowedOrder = ['data_criacao', 'urgencia', 'status', 'assunto', 'updated_at'];
$orderBy  = in_array($_GET['order_by'] ?? '', $allowedOrder, true)
            ? $_GET['order_by']
            : 'data_criacao';
$orderDir = strtoupper($_GET['order_dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

// --- Build WHERE ---
$where  = [];
$params = [];

if (!$canViewAll) {
    $where[]  = 'c.usuario_id = :uid';
    $params[':uid'] = $userId;
}

if ($status !== '') {
    $where[]  = 'c.status = :status';
    $params[':status'] = strtoupper($status);
}

if ($urgencia !== '') {
    $where[]  = 'LOWER(c.urgencia) = :urgencia';
    $params[':urgencia'] = strtolower($urgencia);
}

if ($tipoId > 0) {
    $where[]  = 'c.ticket_type_id = :tipo_id';
    $params[':tipo_id'] = $tipoId;
}

if ($atendenteId > 0) {
    $where[]  = 'c.atendente_id = :atendente_id';
    $params[':atendente_id'] = $atendenteId;
}

// Busca: tenta FULLTEXT, cai em LIKE se não tiver índice
$useFt = false;
if ($busca !== '') {
    try {
        $testFt = $conn->prepare("SELECT MATCH(assunto, descricao) AGAINST (:q IN BOOLEAN MODE) FROM chamados LIMIT 1");
        $testFt->execute([':q' => $busca]);
        $useFt = true;
    } catch (Throwable $e) {
        $useFt = false;
    }

    if ($useFt) {
        $where[]  = 'MATCH(c.assunto, c.descricao) AGAINST (:busca IN BOOLEAN MODE)';
        $params[':busca'] = $busca . '*';
    } else {
        $where[]  = '(c.assunto LIKE :busca OR c.descricao LIKE :busca OR c.solicitante LIKE :busca)';
        $params[':busca'] = '%' . $busca . '%';
    }
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// --- Contagem total ---
try {
    $stmtCount = $conn->prepare("SELECT COUNT(*) FROM chamados c $whereSql");
    $stmtCount->execute($params);
    $total = (int)$stmtCount->fetchColumn();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao contar registros: ' . $e->getMessage()]);
    exit;
}

$totalPages = $total > 0 ? (int)ceil($total / $perPage) : 1;

// --- Urgência order helper ---
$urgenciaOrder = "CASE LOWER(c.urgencia) WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END";

// Ordenação especial para urgência
$orderSql = ($orderBy === 'urgencia')
    ? "$urgenciaOrder $orderDir"
    : "c.$orderBy $orderDir";

// --- Busca principal ---
try {
    $sql = "
        SELECT
            c.id,
            c.assunto,
            c.status,
            c.urgencia,
            c.prioridade,
            c.motivo,
            c.tipo_solicitacao,
            c.ticket_type_id,
            c.ticket_motive_id,
            c.data_criacao,
            c.updated_at,
            c.completed_at,
            c.data_agendamento,
            c.is_confidential,
            c.atendente_id,
            c.usuario_id,
            c.satisfaction_sent,
            c.tags,
            us.nome  AS solicitante_nome,
            us.email AS solicitante_email,
            us.foto  AS solicitante_foto,
            ua.nome  AS atendente_nome,
            ua.email AS atendente_email,
            tt.name  AS tipo_nome,
            tt.icon  AS tipo_icone,
            tt.color AS tipo_cor,
            (SELECT COUNT(*) FROM atualizacoes_chamado ac WHERE ac.chamado_id = c.id) AS total_atualizacoes,
            tsr.hours AS sla_horas
        FROM chamados c
        LEFT JOIN usuarios us ON us.id = c.usuario_id
        LEFT JOIN usuarios ua ON ua.id = c.atendente_id
        LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
        LEFT JOIN ticket_sla_rules tsr
               ON tsr.ticket_type_id = c.ticket_type_id
              AND UPPER(tsr.priority) = UPPER(c.prioridade)
              AND tsr.active = 1
        $whereSql
        ORDER BY $orderSql
        LIMIT :limit OFFSET :offset
    ";

    $stmtList = $conn->prepare($sql);
    foreach ($params as $k => $v) {
        $stmtList->bindValue($k, $v);
    }
    $stmtList->bindValue(':limit',  $perPage, PDO::PARAM_INT);
    $stmtList->bindValue(':offset', $offset,  PDO::PARAM_INT);
    $stmtList->execute();

    $chamados = $stmtList->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro ao buscar chamados: ' . $e->getMessage()]);
    exit;
}

// --- Contagem de status para pipeline ---
try {
    $statusParams = [];
    $statusWhere = '';
    if (!$canViewAll) {
        $statusWhere = 'WHERE c.usuario_id = :uid';
        $statusParams[':uid'] = $userId;
    }
    $stmtStatus = $conn->prepare("
        SELECT
            SUM(CASE WHEN UPPER(c.status) = 'ABERTO'        THEN 1 ELSE 0 END) AS aberto,
            SUM(CASE WHEN UPPER(c.status) = 'EM ANDAMENTO'  THEN 1 ELSE 0 END) AS em_andamento,
            SUM(CASE WHEN UPPER(c.status) = 'AGUARDANDO'    THEN 1 ELSE 0 END) AS aguardando,
            SUM(CASE WHEN UPPER(c.status) = 'AGENDADO'      THEN 1 ELSE 0 END) AS agendado,
            SUM(CASE WHEN UPPER(c.status) IN ('RESOLVIDO','FECHADO','CONCLUÍDO','FINALIZADO') THEN 1 ELSE 0 END) AS resolvido,
            SUM(CASE WHEN UPPER(c.status) = 'CANCELADO'     THEN 1 ELSE 0 END) AS cancelado,
            COUNT(*) AS total
        FROM chamados c
        $statusWhere
    ");
    $stmtStatus->execute($statusParams);
    $statusCounts = $stmtStatus->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $statusCounts = [];
}

// --- Filtrar sigilosos da lista (usuário sem permissão não vê) ---
$podeAcessarSigiloso = ConfidentialTickets::groupAllowsAccess($userGrupo);
$chamadosFiltrados = [];
foreach ($chamados as $c) {
    if (!empty($c['is_confidential']) && !$canViewAll && !$podeAcessarSigiloso) {
        // Oculta conteúdo mas mantém o registro para contagem
        $c['assunto']          = '🔒 Chamado confidencial';
        $c['motivo']           = '';
        $c['tipo_solicitacao'] = '';
        $c['solicitante_nome'] = '—';
        $c['solicitante_email']= '';
        $c['solicitante_foto'] = '';
        $c['_restrito']        = true;
    } else {
        $c['_restrito'] = false;
    }
    $chamadosFiltrados[] = $c;
}

echo json_encode([
    'success'      => true,
    'data'         => $chamadosFiltrados,
    'pagination'   => [
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => $totalPages,
    ],
    'status_counts' => $statusCounts,
    'can_view_all'  => $canViewAll,
    'is_admin'      => $isAdmin,
]);
