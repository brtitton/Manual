<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_apply_headers();
header('Content-Type: application/json; charset=utf-8');

function n8n_periodos_authorization_header(): string
{
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['HTTP_AUTHORIZATION'];
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'authorization') {
                return (string)$value;
            }
        }
    }
    return '';
}

function n8n_periodos_config(): array
{
    $path = __DIR__ . '/../../config/n8n_config.php';
    $config = array();
    if (is_file($path)) {
        $loaded = require $path;
        if (is_array($loaded)) {
            $config = $loaded;
        }
    }

    // DB-first: token do banco (app_settings, grupo n8n) tem prioridade; arquivo é fallback.
    try {
        require_once __DIR__ . '/../../config/database.php';
        require_once __DIR__ . '/../../classes/AppSettings.php';
        $conn = (new Database())->getConnection();
        if ($conn instanceof PDO) {
            $token = AppSettings::get($conn, 'n8n_api_token', '');
            if (!empty($token)) {
                $config['api_token'] = $token;
            }
        }
    } catch (Throwable $e) {
        // Mantém o token do arquivo se o banco não estiver acessível.
    }

    return $config;
}

function n8n_periodos_authenticate(): void
{
    $config = n8n_periodos_config();
    if (empty($config['enabled'])) {
        security_json(array('success' => false, 'message' => 'Integração n8n desativada.'), 503);
    }

    $expected = (string)($config['api_token'] ?? '');
    $provided = '';
    $auth = n8n_periodos_authorization_header();

    if (stripos($auth, 'Bearer ') === 0) {
        $provided = trim(substr($auth, 7));
    }
    if ($provided === '' && !empty($_SERVER['HTTP_X_N8N_TOKEN'])) {
        $provided = (string)$_SERVER['HTTP_X_N8N_TOKEN'];
    }

    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        security_log_denied('Token inválido na API n8n de períodos de usuários.', array(
            'endpoint' => 'n8n_periodos_usuarios',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ));
        security_json(array('success' => false, 'message' => 'Não autorizado.'), 401);
    }
}

function n8n_periodos_normalize_tipo($value): string
{
    $tipo = strtoupper(trim((string)$value));
    return in_array($tipo, array('FERIAS', 'ATESTADO', 'LICENCA', 'OUTRO'), true) ? $tipo : '';
}

n8n_periodos_authenticate();

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(array('success' => false, 'message' => 'Erro de conexão com o banco.'), 500);
    }

    $tipo = n8n_periodos_normalize_tipo($_GET['tipo_registro'] ?? '');
    $status = strtoupper(trim((string)($_GET['status'] ?? '')));
    $fromId = max(0, (int)($_GET['from_id'] ?? 0));
    $chamadoId = max(0, (int)($_GET['chamado_id'] ?? 0));
    $limit = (int)($_GET['limit'] ?? 100);
    if ($limit <= 0 || $limit > 500) {
        $limit = 100;
    }

    $where = array('1 = 1');
    $params = array();
    if ($tipo !== '') {
        $where[] = 'r.tipo_registro = :tipo_registro';
        $params[':tipo_registro'] = $tipo;
    }
    if ($status !== '') {
        $where[] = 'UPPER(c.status) = :status';
        $params[':status'] = $status;
    }
    if ($fromId > 0) {
        $where[] = 'r.id > :from_id';
        $params[':from_id'] = $fromId;
    }
    if ($chamadoId > 0) {
        $where[] = 'r.chamado_id = :chamado_id';
        $params[':chamado_id'] = $chamadoId;
    }

    $sql = "
        SELECT
            r.id AS row_id,
            r.chamado_id,
            r.form_id,
            r.field_id,
            r.field_key,
            r.row_index,
            r.usuario_id,
            r.usuario_acesso,
            r.usuario_nome,
            r.usuario_email,
            r.usuario_matricula,
            r.usuario_setor,
            r.tipo_registro,
            r.data_inicio,
            r.quantidade_dias,
            r.data_final,
            r.observacao,
            r.created_at AS row_created_at,
            c.status,
            c.urgencia,
            c.motivo,
            c.tipo_solicitacao,
            c.assunto,
            c.solicitante,
            c.email AS solicitante_email,
            c.anexo,
            c.data_criacao AS chamado_criado_em
        FROM ticket_dynamic_grid_rows r
        INNER JOIN chamados c ON c.id = r.chamado_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY r.id ASC
        LIMIT " . (int)$limit;

    $stmt = $conn->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    security_json(array(
        'success' => true,
        'count' => count($rows),
        'data' => $rows,
    ));
} catch (Throwable $e) {
    error_log('Erro na API n8n_periodos_usuarios: ' . $e->getMessage());
    security_json(array('success' => false, 'message' => 'Erro interno.'), 500);
}
