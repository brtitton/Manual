<?php
/**
 * API — Disparar webhook n8n a partir de um chamado "Usuário Novo"
 * POST — técnico/admin only
 *
 * POST fields:
 *   csrf_token   string
 *   webhook_type string  (user_create | group_access | email_create | vpn)
 *   chamado_id   int     (opcional — preenche payload com dados do chamado)
 *   payload      JSON    (opcional — dados extras)
 */
require_once __DIR__ . '/../../security.php';
security_require_login_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/N8nClient.php';

header('Content-Type: application/json; charset=UTF-8');

$userNivel = $_SESSION['user_level'] ?? $_SESSION['user_nivel'] ?? 'usuario';
$userCargo = $_SESSION['user_cargo'] ?? '';

if (!Permissions::canManageTicketsFor($userNivel, $userCargo)) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'message' => 'Acesso negado.'));
    exit;
}

$type      = trim($_POST['webhook_type'] ?? '');
$chamadoId = (int)($_POST['chamado_id'] ?? 0);
$extra     = array();

$rawPayload = $_POST['payload'] ?? '';
if (!empty($rawPayload)) {
    $decoded = json_decode($rawPayload, true);
    if (is_array($decoded)) $extra = $decoded;
}

$allowed = array(
    N8nClient::TYPE_USER_CREATE,
    N8nClient::TYPE_GROUP_ACCESS,
    N8nClient::TYPE_EMAIL_CREATE,
    N8nClient::TYPE_VPN,
);
if (!in_array($type, $allowed, true)) {
    http_response_code(400);
    echo json_encode(array('success' => false, 'message' => 'Tipo de webhook inválido.'));
    exit;
}

$db   = new Database();
$conn = $db->getConnection();

// Monta payload base a partir do chamado
$payload = $extra;
if ($chamadoId > 0) {
    try {
        $st = $conn->prepare("
            SELECT c.id, c.assunto, c.descricao, c.status,
                   u.nome, u.email, u.matricula, u.cpf, u.cargo, u.setor
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.usuario_id
            WHERE c.id = ?
            LIMIT 1
        ");
        $st->execute(array($chamadoId));
        $ch = $st->fetch(PDO::FETCH_ASSOC);
        if ($ch) {
            $payload = array_merge(array(
                'chamado_id'    => $chamadoId,
                'assunto'       => $ch['assunto'],
                'nome'          => $ch['nome'],
                'email'         => $ch['email'],
                'matricula'     => $ch['matricula'],
                'cpf'           => $ch['cpf'],
                'cargo'         => $ch['cargo'],
                'setor'         => $ch['setor'],
                'disparado_em'  => date('Y-m-d H:i:s'),
                'disparado_por' => (int)$_SESSION['user_id'],
            ), $extra);
        }

        // Tenta pegar respostas do formulário dinâmico
        $stDA = $conn->prepare("
            SELECT tda.field_key, tda.value_text, dff.label
            FROM ticket_dynamic_answers tda
            LEFT JOIN dynamic_form_fields dff ON dff.id = tda.field_id
            WHERE tda.chamado_id = ?
        ");
        $stDA->execute(array($chamadoId));
        $respostas = $stDA->fetchAll(PDO::FETCH_ASSOC);
        foreach ($respostas as $r) {
            $key = $r['field_key'] ?: ('campo_' . $r['label']);
            $payload['formulario'][$key] = $r['value_text'];
        }

    } catch (Throwable $e) {
        error_log('[disparar_webhook.php] ' . $e->getMessage());
    }
}

$client = N8nClient::fromSettings($conn);
$result = $client->dispatch($type, $payload);

// Registra no histórico do chamado
if ($chamadoId > 0) {
    try {
        require_once __DIR__ . '/../../classes/TicketHistory.php';
        $label = array(
            N8nClient::TYPE_USER_CREATE  => 'Criar usuário',
            N8nClient::TYPE_GROUP_ACCESS => 'Liberar grupo',
            N8nClient::TYPE_EMAIL_CREATE => 'Criar e-mail',
            N8nClient::TYPE_VPN          => 'Liberar VPN',
        );
        $userId   = (int)($_SESSION['user_id'] ?? 0);
        $userNome = $_SESSION['user_nome'] ?? 'Técnico';
        TicketHistory::record(
            $conn, $chamadoId,
            'automation',
            $userNome,
            $userId,
            null,
            ($label[$type] ?? $type) . ' — ' . ($result['success'] ? 'OK' : 'ERRO'),
            array('type' => $type, 'success' => $result['success'], 'status' => $result['status'])
        );
    } catch (Throwable $e) {}
}

echo json_encode($result);
