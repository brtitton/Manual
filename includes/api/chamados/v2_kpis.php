<?php
/**
 * API V2 — KPIs do Dashboard de Chamados
 * GET /includes/api/chamados/v2_kpis.php?periodo=30  (dias)
 */
require_once __DIR__ . '/../../security.php';
security_require_login_redirect('../../../Index.php');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';

header('Content-Type: application/json; charset=UTF-8');

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || $csrf !== $_SESSION['csrf_token']) {
    http_response_code(403); echo json_encode(['success'=>false,'message'=>'CSRF inválido']); exit;
}

$userNivel = $_SESSION['user_level'] ?? 'usuario';
$userCargo = $_SESSION['user_cargo'] ?? '';
$userId    = (int)($_SESSION['user_id'] ?? 0);
$canViewAll= Permissions::canManageTicketsFor($userNivel, $userCargo);

$db   = new Database();
$conn = $db->getConnection();

$periodo  = max(7, min(365, (int)($_GET['periodo'] ?? 30)));
$dataDe   = date('Y-m-d', strtotime("-{$periodo} days"));

// Filtro de escopo
$scopeWhere = $canViewAll ? '' : "AND c.usuario_id = $userId";

// ---- 1. Totais por status ----
$stmtTotais = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN UPPER(status) = 'ABERTO'       THEN 1 ELSE 0 END) AS aberto,
        SUM(CASE WHEN UPPER(status) = 'EM ANDAMENTO' THEN 1 ELSE 0 END) AS em_andamento,
        SUM(CASE WHEN UPPER(status) = 'AGUARDANDO'   THEN 1 ELSE 0 END) AS aguardando,
        SUM(CASE WHEN UPPER(status) IN ('RESOLVIDO','FECHADO') THEN 1 ELSE 0 END) AS resolvido,
        SUM(CASE WHEN UPPER(status) = 'CANCELADO'    THEN 1 ELSE 0 END) AS cancelado
    FROM chamados c WHERE 1=1 $scopeWhere
");
$totais = $stmtTotais->fetch(PDO::FETCH_ASSOC);

// ---- 2. Abertos no período ----
$stmtPeriodo = $conn->prepare("SELECT COUNT(*) FROM chamados c WHERE c.data_criacao >= ? $scopeWhere");
$stmtPeriodo->execute([$dataDe]);
$abertosPeriodo = (int)$stmtPeriodo->fetchColumn();

// ---- 3. Tempo médio de resolução (horas) ----
$stmtTMR = $conn->prepare("
    SELECT AVG(TIMESTAMPDIFF(HOUR, data_criacao, completed_at)) AS tmr
    FROM chamados c
    WHERE completed_at IS NOT NULL
      AND data_criacao >= ?
      $scopeWhere
");
$stmtTMR->execute([$dataDe]);
$tmr = round((float)$stmtTMR->fetchColumn(), 1);

// ---- 4. Taxa SLA (resolvidos dentro do prazo) ----
$taxaSla = null;
try {
    $stmtSla = $conn->prepare("
        SELECT
            COUNT(*) AS total_sla,
            SUM(CASE
                WHEN TIMESTAMPDIFF(HOUR, c.data_criacao, c.completed_at) <= tsr.hours THEN 1
                ELSE 0
            END) AS dentro_prazo
        FROM chamados c
        JOIN ticket_sla_rules tsr
             ON tsr.ticket_type_id = c.ticket_type_id
            AND UPPER(tsr.priority) = UPPER(c.prioridade)
            AND tsr.active = 1
        WHERE c.completed_at IS NOT NULL
          AND c.data_criacao >= ?
          $scopeWhere
    ");
    $stmtSla->execute([$dataDe]);
    $slaRow = $stmtSla->fetch(PDO::FETCH_ASSOC);
    if ($slaRow && (int)$slaRow['total_sla'] > 0) {
        $taxaSla = round((int)$slaRow['dentro_prazo'] / (int)$slaRow['total_sla'] * 100, 1);
    }
} catch (Throwable $e) {}

// ---- 5. Volume diário (últimos N dias) ----
$stmtVolume = $conn->prepare("
    SELECT DATE(data_criacao) AS dia, COUNT(*) AS qtd
    FROM chamados c
    WHERE data_criacao >= ?
    $scopeWhere
    GROUP BY DATE(data_criacao)
    ORDER BY dia ASC
");
$stmtVolume->execute([$dataDe]);
$volumeDiario = $stmtVolume->fetchAll(PDO::FETCH_ASSOC);

// ---- 6. Top tipos ----
$stmtTipos = $conn->prepare("
    SELECT COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS nome,
           COUNT(*) AS qtd
    FROM chamados c
    LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
    WHERE c.data_criacao >= ? $scopeWhere
    GROUP BY nome ORDER BY qtd DESC LIMIT 6
");
$stmtTipos->execute([$dataDe]);
$topTipos = $stmtTipos->fetchAll(PDO::FETCH_ASSOC);

// ---- 7. Top urgências ----
$stmtUrg = $conn->prepare("
    SELECT LOWER(urgencia) AS urgencia, COUNT(*) AS qtd
    FROM chamados c WHERE data_criacao >= ? $scopeWhere
    GROUP BY LOWER(urgencia) ORDER BY qtd DESC
");
$stmtUrg->execute([$dataDe]);
$urgencias = $stmtUrg->fetchAll(PDO::FETCH_ASSOC);

// ---- 8. Ranking técnicos (admin/tech only) ----
$rankingTecnicos = [];
if ($canViewAll) {
    try {
        $stmtRank = $conn->prepare("
            SELECT u.nome, u.foto,
                   COUNT(*) AS resolvidos,
                   ROUND(AVG(TIMESTAMPDIFF(HOUR, c.data_criacao, c.completed_at)),1) AS tmr_medio
            FROM chamados c
            JOIN usuarios u ON u.id = c.atendente_id
            WHERE c.completed_at IS NOT NULL
              AND c.data_criacao >= ?
            GROUP BY c.atendente_id
            ORDER BY resolvidos DESC
            LIMIT 5
        ");
        $stmtRank->execute([$dataDe]);
        $rankingTecnicos = $stmtRank->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}

// ---- 9. Nota média de satisfação ----
$satisfMedia = null;
try {
    $stmtSatisf = $conn->prepare("
        SELECT AVG(ts.nota) AS media, COUNT(*) AS total
        FROM ticket_satisfaction ts
        JOIN chamados c ON c.id = ts.chamado_id
        WHERE ts.respondido_em IS NOT NULL
          AND c.data_criacao >= ?
          $scopeWhere
    ");
    $stmtSatisf->execute([$dataDe]);
    $sfRow = $stmtSatisf->fetch(PDO::FETCH_ASSOC);
    if ($sfRow && $sfRow['total'] > 0) {
        $satisfMedia = ['media' => round((float)$sfRow['media'],1), 'total' => (int)$sfRow['total']];
    }
} catch (Throwable $e) {}

echo json_encode([
    'success'         => true,
    'periodo'         => $periodo,
    'totais'          => $totais,
    'abertos_periodo' => $abertosPeriodo,
    'tmr_horas'       => $tmr,
    'taxa_sla'        => $taxaSla,
    'volume_diario'   => $volumeDiario,
    'top_tipos'       => $topTipos,
    'urgencias'       => $urgencias,
    'ranking_tecnicos'=> $rankingTecnicos,
    'satisf_media'    => $satisfMedia,
    'can_view_all'    => $canViewAll,
], JSON_UNESCAPED_UNICODE);
