<?php
/**
 * API V2 — Detalhe completo de um chamado
 * GET /includes/api/chamados/v2_detail.php?id=X
 */
require_once __DIR__ . '/../../security.php';
security_require_login_redirect('../../../Index.php');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/ConfidentialTickets.php';
require_once __DIR__ . '/../../classes/TicketHistory.php';
require_once __DIR__ . '/../../classes/WorkflowEngine.php';
require_once __DIR__ . '/../../sla.php';

header('Content-Type: application/json; charset=UTF-8');

$csrfReq = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || $csrfReq !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF inválido']);
    exit;
}

$id     = (int)($_GET['id'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'ID inválido']);
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

try { ConfidentialTickets::ensureSchema($conn); } catch (Throwable $e) {}

$userNivel = $_SESSION['user_level'] ?? 'usuario';
$userCargo = $_SESSION['user_cargo'] ?? '';
$userGrupo = $_SESSION['user_grupo'] ?? '';

// Garante grupo do banco (necessário para acesso a chamados sigilosos)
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

// --- Busca chamado ---
try {
    $stmt = $conn->prepare("
        SELECT
            c.*,
            us.id    AS sol_id,
            us.nome  AS sol_nome,
            us.email AS sol_email,
            us.cargo AS sol_cargo,
            us.foto  AS sol_foto,
            us.usuario AS sol_login,
            ua.id    AS atd_id,
            ua.nome  AS atd_nome,
            ua.email AS atd_email,
            ua.foto  AS atd_foto,
            tt.name  AS tipo_nome,
            tt.icon  AS tipo_icone,
            tt.color AS tipo_cor,
            tsr.hours AS sla_horas
        FROM chamados c
        LEFT JOIN usuarios us ON us.id = c.usuario_id
        LEFT JOIN usuarios ua ON ua.id = c.atendente_id
        LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
        LEFT JOIN ticket_sla_rules tsr
               ON tsr.ticket_type_id = c.ticket_type_id
              AND UPPER(tsr.priority) = UPPER(c.prioridade)
              AND tsr.active = 1
        WHERE c.id = :id
        LIMIT 1
    ");
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $chamado = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

if (!$chamado) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Chamado não encontrado.']);
    exit;
}

// --- Controle de acesso ---
$isOwner = (int)($chamado['usuario_id'] ?? 0) === $userId;

if (!$canViewAll && !$isOwner) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

if (!empty($chamado['is_confidential'])) {
    if (!ConfidentialTickets::currentUserCanViewTicket($conn, $chamado)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Chamado confidencial — acesso restrito.']);
        exit;
    }
}

// --- Histórico/Timeline ---
try {
    $stHist = $conn->prepare("
        SELECT id, autor, mensagem, anexo, data
        FROM atualizacoes_chamado
        WHERE chamado_id = :id
        ORDER BY data ASC
    ");
    $stHist->bindValue(':id', $id, PDO::PARAM_INT);
    $stHist->execute();
    $historico = $stHist->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $historico = [];
}

// --- Chamados anteriores do solicitante ---
$chamadosAnteriores = [];
try {
    if (!empty($chamado['usuario_id'])) {
        $stAnts = $conn->prepare("
            SELECT id, assunto, status, urgencia, data_criacao
            FROM chamados
            WHERE usuario_id = :uid AND id != :id
            ORDER BY data_criacao DESC
            LIMIT 5
        ");
        $stAnts->execute([':uid' => $chamado['usuario_id'], ':id' => $id]);
        $chamadosAnteriores = $stAnts->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {}

// --- Formulário dinâmico (respostas) ---
// --- Formulário dinâmico (respostas simples, melhoradas) ---
$dynamicAnswers = [];
try {
    $stDA = $conn->prepare("
        SELECT
            tda.field_key,
            tda.value_text,
            tda.field_id,
            dff.label,
            dff.field_type,
            dff.is_active,
            dff.sort_order,
            dff.help_text,
            dff.show_if_field_id,
            dff.show_if_value
        FROM ticket_dynamic_answers tda
        LEFT JOIN dynamic_form_fields dff ON dff.id = tda.field_id
        WHERE tda.chamado_id = :id
        ORDER BY COALESCE(dff.sort_order, 9999) ASC, tda.id ASC
    ");
    $stDA->bindValue(':id', $id, PDO::PARAM_INT);
    $stDA->execute();
    $dynamicAnswers = $stDA->fetchAll(PDO::FETCH_ASSOC);

    // Resolve labels de campos SELECT consultando dynamic_form_field_options
    $fieldIds = array_values(array_unique(array_filter(array_map(function ($r) {
        return isset($r['field_type']) && in_array($r['field_type'], ['select', 'radio'], true)
               ? (int)$r['field_id'] : null;
    }, $dynamicAnswers))));
    $optionsMap = [];
    if (!empty($fieldIds)) {
        $ph = implode(',', array_fill(0, count($fieldIds), '?'));
        $stOpt = $conn->prepare("
            SELECT field_id, value, label
            FROM dynamic_form_field_options
            WHERE field_id IN ($ph)
        ");
        $stOpt->execute($fieldIds);
        foreach ($stOpt->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $optionsMap[(int)$o['field_id']][(string)$o['value']] = (string)$o['label'];
        }
    }
    foreach ($dynamicAnswers as &$ans) {
        if (in_array($ans['field_type'] ?? '', ['select', 'radio'], true)) {
            $fid = (int)($ans['field_id'] ?? 0);
            $val = (string)($ans['value_text'] ?? '');
            if (isset($optionsMap[$fid][$val])) {
                $ans['value_label'] = $optionsMap[$fid][$val];
            }
        }
    }
    unset($ans);
} catch (Throwable $e) {}

// --- Grids do formulário dinâmico — usuário/período (férias/afastamento) ---
$dynamicGridRows = [];
try {
    $stG = $conn->prepare("
        SELECT field_key, row_index, usuario_acesso, usuario_nome, usuario_email,
               usuario_matricula, usuario_setor, tipo_registro,
               data_inicio, quantidade_dias, data_final, observacao
        FROM ticket_dynamic_grid_rows
        WHERE chamado_id = :id
        ORDER BY field_key, row_index
    ");
    $stG->bindValue(':id', $id, PDO::PARAM_INT);
    $stG->execute();
    foreach ($stG->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dynamicGridRows[$r['field_key']][] = $r;
    }
} catch (Throwable $e) {}

// --- Grids do formulário dinâmico — patrimônio/rede ---
$dynamicAssetGridRows = [];
try {
    $stAG = $conn->prepare("
        SELECT field_key, row_index, usuario_acesso, usuario_nome,
               patrimonio, mac_address, estacao_origem, estacao_destino, observacao
        FROM ticket_dynamic_asset_grid_rows
        WHERE chamado_id = :id
        ORDER BY field_key, row_index
    ");
    $stAG->bindValue(':id', $id, PDO::PARAM_INT);
    $stAG->execute();
    foreach ($stAG->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dynamicAssetGridRows[$r['field_key']][] = $r;
    }
} catch (Throwable $e) {}

// --- Legados V1: chamado_novo_usuario + novo_usuario_acessos ---
$novoUsuario = null;
$acessosSolicitados = [];
try {
    $stNU = $conn->prepare("SELECT * FROM chamado_novo_usuario WHERE chamado_id = :id LIMIT 1");
    $stNU->bindValue(':id', $id, PDO::PARAM_INT);
    $stNU->execute();
    $novoUsuario = $stNU->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($novoUsuario) {
        $stNUA = $conn->prepare("
            SELECT id, sistema, perfil, observacao
            FROM novo_usuario_acessos
            WHERE chamado_novo_usuario_id = :nuid
            ORDER BY id ASC
        ");
        $stNUA->bindValue(':nuid', (int)$novoUsuario['id'], PDO::PARAM_INT);
        $stNUA->execute();
        $acessosSolicitados = $stNUA->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {}

// --- Legado V1: chamado_acessos_solicitados (acessos genéricos) ---
$acessosLegado = [];
try {
    $stAL = $conn->prepare("
        SELECT *
        FROM chamado_acessos_solicitados
        WHERE chamado_id = :id
        ORDER BY id ASC
    ");
    $stAL->bindValue(':id', $id, PDO::PARAM_INT);
    $stAL->execute();
    $acessosLegado = $stAL->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// --- Origem: e-mail (se chamado veio via tihelpdesk) ---
$emailOrigem = null;
try {
    $stEO = $conn->prepare("
        SELECT message_id, sender_email, sender_name, subject, received_at, status
        FROM email_ticket_imports
        WHERE ticket_id = :id
        ORDER BY id DESC LIMIT 1
    ");
    $stEO->bindValue(':id', $id, PDO::PARAM_INT);
    $stEO->execute();
    $emailOrigem = $stEO->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {}

// --- Pesquisa de satisfação respondida ---
$satisfaction = null;
try {
    $stSat = $conn->prepare("
        SELECT rating, comment, answered_at
        FROM ticket_satisfaction
        WHERE chamado_id = :id
        ORDER BY id DESC LIMIT 1
    ");
    $stSat->bindValue(':id', $id, PDO::PARAM_INT);
    $stSat->execute();
    $satisfaction = $stSat->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {}

// Timeline avançada
$timeline = array();
try {
    $timeline = TicketHistory::timeline($conn, $id);
    // Adiciona metadados de ação para o frontend
    foreach ($timeline as &$ev) {
        $ev['action_meta'] = TicketHistory::actionMeta($ev['action_type']);
    }
    unset($ev);
} catch (Throwable $e) {}

// Status configurados para o pipeline
$workflowStatuses = array();
try {
    WorkflowEngine::ensureSchema($conn);
    $workflowStatuses = WorkflowEngine::allStatuses($conn);
} catch (Throwable $e) {}

echo json_encode([
    'success'                => true,
    'chamado'                => $chamado,
    'historico'              => $historico,
    'timeline'               => $timeline,
    'chamados_anteriores'    => $chamadosAnteriores,
    'dynamic_answers'        => $dynamicAnswers,
    'dynamic_grid_rows'      => $dynamicGridRows,
    'dynamic_asset_grid_rows'=> $dynamicAssetGridRows,
    'novo_usuario'           => $novoUsuario,
    'acessos_solicitados'    => $acessosSolicitados,
    'acessos_legado'         => $acessosLegado,
    'email_origem'           => $emailOrigem,
    'satisfaction'           => $satisfaction,
    'workflow_statuses'      => $workflowStatuses,
    'permissions'        => [
        'can_manage'   => $canViewAll || $isTech,
        'can_close'    => $canViewAll || $isTech,
        'is_owner'     => $isOwner,
        'is_admin'     => $isAdmin,
    ],
], JSON_UNESCAPED_UNICODE);
