<?php
/**
 * API V2 — Templates de resposta rápida
 * GET    ?action=list
 * POST   action=create  { titulo, conteudo, tipo }
 * POST   action=update  { id, titulo, conteudo, tipo, ativo }
 * POST   action=delete  { id }
 */
require_once __DIR__ . '/../../security.php';
security_require_login_redirect('../../../Index.php');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';

header('Content-Type: application/json; charset=UTF-8');

// CSRF só para ações de ESCRITA (create/update/delete); leituras (list/abertura) não precisam.
function _tpl_require_csrf() {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || $csrf !== $_SESSION['csrf_token']) {
        http_response_code(403); echo json_encode(['success'=>false,'message'=>'CSRF inválido']); exit;
    }
}

$userNivel = $_SESSION['user_level'] ?? $_SESSION['user_nivel'] ?? 'usuario';
$userCargo = $_SESSION['user_cargo'] ?? '';
$canManage = Permissions::canManageTicketsFor($userNivel, $userCargo);

$db   = new Database();
$conn = $db->getConnection();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

function require_ticket_response_templates_schema(PDO $conn): void
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute([':table_name' => 'ticket_response_templates']);
    if ((int)$stmt->fetchColumn() === 0) {
        throw new RuntimeException(
            'Tabela ticket_response_templates não existe. Aplique a migration 20260712_ticket_response_templates.sql.'
        );
    }
}

try {
    require_ticket_response_templates_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

if ($action === 'list') {
    // Qualquer usuário logado pode listar (para usar no chat)
    $ativo = isset($_GET['all']) && $canManage ? '' : 'WHERE ativo = 1';
    $rows = $conn->query("SELECT id,titulo,conteudo,tipo,ticket_type_id,ativo,created_at FROM ticket_response_templates $ativo ORDER BY tipo ASC, titulo ASC")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success'=>true,'data'=>$rows]); exit;
}

// Mensagens de ABERTURA para ajudar o usuário no formulário (leitura p/ qualquer logado):
//   globais (ticket_type_id NULL) + as do tipo selecionado (tipo_id).
if ($action === 'abertura') {
    $tipoId = (isset($_GET['tipo_id']) && $_GET['tipo_id'] !== '') ? (int)$_GET['tipo_id'] : 0;
    if ($tipoId > 0) {
        $stmt = $conn->prepare(
            "SELECT id,titulo,conteudo,ticket_type_id FROM ticket_response_templates
             WHERE ativo=1 AND tipo='abertura' AND (ticket_type_id IS NULL OR ticket_type_id=?)
             ORDER BY (ticket_type_id IS NULL) DESC, titulo ASC"
        );
        $stmt->execute([$tipoId]);
    } else {
        $stmt = $conn->query(
            "SELECT id,titulo,conteudo,ticket_type_id FROM ticket_response_templates
             WHERE ativo=1 AND tipo='abertura' AND ticket_type_id IS NULL ORDER BY titulo ASC"
        );
    }
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]); exit;
}

// Ações de escrita: exigem CSRF + permissão
_tpl_require_csrf();
if (!$canManage) {
    http_response_code(403); echo json_encode(['success'=>false,'message'=>'Sem permissão.']); exit;
}

if ($action === 'create') {
    $titulo   = trim($_POST['titulo']   ?? '');
    $conteudo = trim($_POST['conteudo'] ?? '');
    $tipo     = in_array($_POST['tipo']??'', ['geral','fechamento','aguardando','pendente','abertura']) ? $_POST['tipo'] : 'geral';
    // ticket_type_id só faz sentido para 'abertura' (modelo por tipo); '' = global/chip
    $ticketTypeId = ($tipo === 'abertura' && isset($_POST['ticket_type_id']) && $_POST['ticket_type_id'] !== '') ? (int)$_POST['ticket_type_id'] : null;
    if (!$titulo || !$conteudo) { echo json_encode(['success'=>false,'message'=>'Título e conteúdo obrigatórios.']); exit; }
    $stmt = $conn->prepare("INSERT INTO ticket_response_templates (titulo,conteudo,tipo,ticket_type_id,criado_por) VALUES (?,?,?,?,?)");
    $stmt->execute([$titulo,$conteudo,$tipo,$ticketTypeId,(int)($_SESSION['user_id']??0)]);
    echo json_encode(['success'=>true,'id'=>$conn->lastInsertId()]); exit;
}

if ($action === 'update') {
    $id       = (int)($_POST['id']??0);
    $titulo   = trim($_POST['titulo']   ?? '');
    $conteudo = trim($_POST['conteudo'] ?? '');
    $tipo     = in_array($_POST['tipo']??'', ['geral','fechamento','aguardando','pendente','abertura']) ? $_POST['tipo'] : 'geral';
    $ticketTypeId = ($tipo === 'abertura' && isset($_POST['ticket_type_id']) && $_POST['ticket_type_id'] !== '') ? (int)$_POST['ticket_type_id'] : null;
    $ativo    = (int)($_POST['ativo']??1) === 1 ? 1 : 0;
    if (!$id || !$titulo || !$conteudo) { echo json_encode(['success'=>false,'message'=>'Dados inválidos.']); exit; }
    $conn->prepare("UPDATE ticket_response_templates SET titulo=?,conteudo=?,tipo=?,ticket_type_id=?,ativo=? WHERE id=?")->execute([$titulo,$conteudo,$tipo,$ticketTypeId,$ativo,$id]);
    echo json_encode(['success'=>true]); exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id']??0);
    if (!$id) { echo json_encode(['success'=>false,'message'=>'ID inválido.']); exit; }
    $conn->prepare("UPDATE ticket_response_templates SET ativo=0 WHERE id=?")->execute([$id]);
    echo json_encode(['success'=>true]); exit;
}

echo json_encode(['success'=>false,'message'=>'Ação desconhecida.']);
