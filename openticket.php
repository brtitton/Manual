<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

// CSRF token para segurança
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/classes/AppSettings.php';
require_once __DIR__ . '/includes/classes/ConfidentialTickets.php';
require_once __DIR__ . '/includes/classes/AutomationEngine.php';
require_once __DIR__ . '/includes/classes/TicketPasswordReset.php';
require_once __DIR__ . '/includes/classes/TicketHistory.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

// Ativar exibição de erros apenas para desenvolvimento (remover em produção)
ini_set('display_errors', 0);
error_reporting(E_ALL);

$db = new Database();
$conn = $db->getConnection();
if (!$conn) {
    error_log('[openticket.php] Falha ao conectar ao banco de dados.');
    http_response_code(503);
    exit;
}
require_once __DIR__ . '/includes/components/perf_poll_inject.php';

try {
    ConfidentialTickets::ensureSchema($conn);
} catch (Throwable $e) {
    error_log('Erro ao preparar estrutura de chamados sigilosos: ' . $e->getMessage());
}

$dynamicFormsOpenTicketEnabled = false;
try {
    $dynamicFormsOpenTicketEnabled = AppSettings::getBool($conn, 'dynamic_forms_open_ticket_enabled', false);
} catch (Throwable $e) {
    error_log('Erro ao carregar configuração de formulários dinâmicos: ' . $e->getMessage());
}

function saveDynamicFormAnswers(PDO $conn, $chamadoId, $formId, array $answers, $ticketTypeId, $ticketMotiveId)
{
    if ($chamadoId <= 0 || $formId <= 0) {
        return;
    }

    if (dynamicTableExists($conn, 'dynamic_form_motives')) {
        $stmt = $conn->prepare("
            SELECT f.id
            FROM dynamic_forms f
            WHERE f.id = :form_id
              AND f.is_active = 1
              AND f.ticket_type_id = :ticket_type_id
              AND (
                EXISTS (
                    SELECT 1
                    FROM dynamic_form_motives dfm
                    WHERE dfm.form_id = f.id
                      AND dfm.ticket_motive_id = :ticket_motive_id
                )
                OR f.ticket_motive_id = :ticket_motive_legacy
                OR (
                    f.ticket_motive_id IS NULL
                    AND NOT EXISTS (
                        SELECT 1
                        FROM dynamic_form_motives dfm_any
                        WHERE dfm_any.form_id = f.id
                    )
                )
              )
            LIMIT 1
        ");
        $stmt->execute(array(
            ':form_id' => $formId,
            ':ticket_type_id' => $ticketTypeId,
            ':ticket_motive_id' => $ticketMotiveId,
            ':ticket_motive_legacy' => $ticketMotiveId,
        ));
    } else {
        $stmt = $conn->prepare("
            SELECT id
            FROM dynamic_forms
            WHERE id = :form_id
              AND is_active = 1
              AND ticket_type_id = :ticket_type_id
              AND (ticket_motive_id = :ticket_motive_id OR ticket_motive_id IS NULL)
            LIMIT 1
        ");
        $stmt->execute(array(
            ':form_id' => $formId,
            ':ticket_type_id' => $ticketTypeId,
            ':ticket_motive_id' => $ticketMotiveId,
        ));
    }

    if (!$stmt->fetchColumn()) {
        throw new Exception('Formulário dinâmico inválido para o tipo/motivo selecionado.');
    }

    $stmt = $conn->prepare("
        SELECT id, form_id, label, field_key, field_type, is_required, show_if_field_id, show_if_value
        FROM dynamic_form_fields
        WHERE form_id = :form_id
          AND is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");
    $stmt->execute(array(':form_id' => $formId));
    $fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $answersById = array();
    foreach ($answers as $answer) {
        if (!is_array($answer) || empty($answer['field_id'])) {
            continue;
        }
        $answersById[(int)$answer['field_id']] = $answer;
    }

    $insert = $conn->prepare("
        INSERT INTO ticket_dynamic_answers
            (chamado_id, form_id, field_id, field_key, value_text)
        VALUES
            (:chamado_id, :form_id, :field_id, :field_key, :value_text)
    ");

    ensureDynamicGridRowsTable($conn);
    ensureDynamicAssetGridRowsTable($conn);
    $insertGridRow = $conn->prepare("
        INSERT INTO ticket_dynamic_grid_rows
            (chamado_id, form_id, field_id, field_key, row_index,
             usuario_id, usuario_acesso, usuario_nome, usuario_email, usuario_matricula, usuario_setor,
             tipo_registro, data_inicio, quantidade_dias, data_final, observacao)
        VALUES
            (:chamado_id, :form_id, :field_id, :field_key, :row_index,
             :usuario_id, :usuario_acesso, :usuario_nome, :usuario_email, :usuario_matricula, :usuario_setor,
             :tipo_registro, :data_inicio, :quantidade_dias, :data_final, :observacao)
    ");
    $insertAssetGridRow = $conn->prepare("
        INSERT INTO ticket_dynamic_asset_grid_rows
            (chamado_id, form_id, field_id, field_key, row_index,
             usuario_id, usuario_nome, usuario_acesso, usuario_email,
             patrimonio, mac_address, estacao_origem, ponto_rede_origem,
             estacao_destino, ponto_rede_destino, telefone)
        VALUES
            (:chamado_id, :form_id, :field_id, :field_key, :row_index,
             :usuario_id, :usuario_nome, :usuario_acesso, :usuario_email,
             :patrimonio, :mac_address, :estacao_origem, :ponto_rede_origem,
             :estacao_destino, :ponto_rede_destino, :telefone)
    ");

    foreach ($fields as $field) {
        $fieldId = (int)$field['id'];
        $answer = isset($answersById[$fieldId]) ? $answersById[$fieldId] : array();
        $rawValue = isset($answer['value']) ? $answer['value'] : '';
        $value = dynamicAnswerValueToText($rawValue);

        $isVisible = true;
        if (!empty($field['show_if_field_id'])) {
            $dependencyId = (int)$field['show_if_field_id'];
            $dependency = isset($answersById[$dependencyId]) ? $answersById[$dependencyId] : array();
            $dependencyValue = isset($dependency['value']) ? $dependency['value'] : '';
            $isVisible = dynamicAnswerValueToText($dependencyValue) === trim((string)$field['show_if_value']);
        }

        if ($isVisible && (int)$field['is_required'] === 1 && $value === '') {
            throw new Exception('Campo obrigatório não preenchido: ' . $field['label']);
        }

        if ((string)$field['field_type'] === 'user_period_grid') {
            $rows = dynamicGridRowsFromAnswer($answer);
            $validRows = dynamicNormalizeGridRows($conn, $rows);

            if ($isVisible && (int)$field['is_required'] === 1 && count($validRows) === 0) {
                throw new Exception('Informe ao menos um usuário na grid: ' . $field['label']);
            }

            if (!$isVisible || count($validRows) === 0) {
                continue;
            }

            foreach ($validRows as $index => $row) {
                $insertGridRow->execute(array(
                    ':chamado_id' => $chamadoId,
                    ':form_id' => (int)$field['form_id'],
                    ':field_id' => $fieldId,
                    ':field_key' => $field['field_key'],
                    ':row_index' => $index + 1,
                    ':usuario_id' => $row['usuario_id'],
                    ':usuario_acesso' => $row['usuario_acesso'],
                    ':usuario_nome' => $row['usuario_nome'],
                    ':usuario_email' => $row['usuario_email'],
                    ':usuario_matricula' => $row['usuario_matricula'],
                    ':usuario_setor' => $row['usuario_setor'],
                    ':tipo_registro' => $row['tipo_registro'],
                    ':data_inicio' => $row['data_inicio'],
                    ':quantidade_dias' => $row['quantidade_dias'],
                    ':data_final' => $row['data_final'],
                    ':observacao' => $row['observacao'],
                ));
            }

            $insert->execute(array(
                ':chamado_id' => $chamadoId,
                ':form_id' => (int)$field['form_id'],
                ':field_id' => $fieldId,
                ':field_key' => $field['field_key'],
                ':value_text' => count($validRows) . ' registro(s) na grid de usuários/período',
            ));
            continue;
        }

        if ((string)$field['field_type'] === 'asset_network_grid') {
            $rows = dynamicGridRowsFromAnswer($answer);
            $validRows = dynamicNormalizeAssetGridRows($conn, $rows);

            if ($isVisible && (int)$field['is_required'] === 1 && count($validRows) === 0) {
                throw new Exception('Informe ao menos uma linha na grid: ' . $field['label']);
            }

            if (!$isVisible || count($validRows) === 0) {
                continue;
            }

            foreach ($validRows as $index => $row) {
                $insertAssetGridRow->execute(array(
                    ':chamado_id' => $chamadoId,
                    ':form_id' => (int)$field['form_id'],
                    ':field_id' => $fieldId,
                    ':field_key' => $field['field_key'],
                    ':row_index' => $index + 1,
                    ':usuario_id' => $row['usuario_id'],
                    ':usuario_nome' => $row['usuario_nome'],
                    ':usuario_acesso' => $row['usuario_acesso'],
                    ':usuario_email' => $row['usuario_email'],
                    ':patrimonio' => $row['patrimonio'],
                    ':mac_address' => $row['mac_address'],
                    ':estacao_origem' => $row['estacao_origem'],
                    ':ponto_rede_origem' => $row['ponto_rede_origem'],
                    ':estacao_destino' => $row['estacao_destino'],
                    ':ponto_rede_destino' => $row['ponto_rede_destino'],
                    ':telefone' => $row['telefone'],
                ));
            }

            $insert->execute(array(
                ':chamado_id' => $chamadoId,
                ':form_id' => (int)$field['form_id'],
                ':field_id' => $fieldId,
                ':field_key' => $field['field_key'],
                ':value_text' => count($validRows) . ' registro(s) na grid de usuários/equipamento/rede',
            ));
            continue;
        }

        if ($value === '') {
            continue;
        }

        $insert->execute(array(
            ':chamado_id' => $chamadoId,
            ':form_id' => (int)$field['form_id'],
            ':field_id' => $fieldId,
            ':field_key' => $field['field_key'],
            ':value_text' => $value,
        ));
    }
}

function dynamicTableExists(PDO $conn, string $table): bool
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute(array(':table_name' => $table));
    return ((int)$stmt->fetchColumn()) > 0;
}

function dynamicColumnExists(PDO $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
          AND COLUMN_NAME = :column_name
    ");
    $stmt->execute(array(
        ':table_name' => $table,
        ':column_name' => $column,
    ));
    return ((int)$stmt->fetchColumn()) > 0;
}

function dynamicFormDisplaySettings(PDO $conn, int $formId): array
{
    if ($formId <= 0 || !dynamicTableExists($conn, 'dynamic_forms')) {
        return array('show_subject' => true, 'show_description' => true);
    }

    $hasSubject = dynamicColumnExists($conn, 'dynamic_forms', 'show_standard_subject');
    $hasDescription = dynamicColumnExists($conn, 'dynamic_forms', 'show_standard_description');
    if (!$hasSubject || !$hasDescription) {
        return array('show_subject' => true, 'show_description' => true);
    }

    $stmt = $conn->prepare("
        SELECT show_standard_subject, show_standard_description
        FROM dynamic_forms
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute(array(':id' => $formId));
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: array();

    return array(
        'show_subject' => ((int)($row['show_standard_subject'] ?? 1)) === 1,
        'show_description' => ((int)($row['show_standard_description'] ?? 1)) === 1,
    );
}

function dynamicAnswerValueToText($value)
{
    if (!is_array($value)) {
        return trim((string)$value);
    }

    $parts = array();
    $iterator = new RecursiveIteratorIterator(new RecursiveArrayIterator($value));
    foreach ($iterator as $item) {
        if (is_scalar($item) || $item === null) {
            $text = trim((string)$item);
            if ($text !== '') {
                $parts[] = $text;
            }
        }
    }

    return implode(', ', $parts);
}

function ensureDynamicGridRowsTable(PDO $conn): void
{
    static $done = false;
    if ($done || dynamicTableExists($conn, 'ticket_dynamic_grid_rows')) {
        $done = true;
        return;
    }
    $done = true;

    $conn->exec("
        CREATE TABLE IF NOT EXISTS ticket_dynamic_grid_rows (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            chamado_id INT UNSIGNED NOT NULL,
            form_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NOT NULL,
            field_key VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
            row_index INT UNSIGNED NOT NULL DEFAULT 0,
            usuario_id INT UNSIGNED NULL,
            usuario_acesso VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
            usuario_nome VARCHAR(150) COLLATE utf8mb4_general_ci NOT NULL,
            usuario_email VARCHAR(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
            usuario_matricula VARCHAR(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
            usuario_setor VARCHAR(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
            tipo_registro VARCHAR(50) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'OUTRO',
            data_inicio DATE NOT NULL,
            quantidade_dias INT UNSIGNED NOT NULL,
            data_final DATE NOT NULL,
            observacao TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ticket_dynamic_grid_chamado (chamado_id),
            KEY idx_ticket_dynamic_grid_form (form_id),
            KEY idx_ticket_dynamic_grid_field (field_id),
            KEY idx_ticket_dynamic_grid_usuario_id (usuario_id),
            KEY idx_ticket_dynamic_grid_usuario_acesso (usuario_acesso),
            KEY idx_ticket_dynamic_grid_periodo (data_inicio, data_final),
            KEY idx_ticket_dynamic_grid_tipo_periodo (tipo_registro, data_inicio, data_final)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function ensureDynamicAssetGridRowsTable(PDO $conn): void
{
    static $done = false;
    if ($done || dynamicTableExists($conn, 'ticket_dynamic_asset_grid_rows')) {
        $done = true;
        return;
    }
    $done = true;

    $conn->exec("
        CREATE TABLE IF NOT EXISTS ticket_dynamic_asset_grid_rows (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            chamado_id INT UNSIGNED NOT NULL,
            form_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NOT NULL,
            field_key VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
            row_index INT UNSIGNED NOT NULL DEFAULT 0,
            usuario_id INT UNSIGNED NULL,
            usuario_nome VARCHAR(150) COLLATE utf8mb4_general_ci NOT NULL,
            usuario_acesso VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
            usuario_email VARCHAR(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
            patrimonio VARCHAR(60) COLLATE utf8mb4_general_ci NOT NULL,
            mac_address VARCHAR(40) COLLATE utf8mb4_general_ci NOT NULL,
            estacao_origem VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
            ponto_rede_origem VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
            estacao_destino VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
            ponto_rede_destino VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
            telefone VARCHAR(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ticket_asset_grid_chamado (chamado_id),
            KEY idx_ticket_asset_grid_form (form_id),
            KEY idx_ticket_asset_grid_field (field_id),
            KEY idx_ticket_asset_grid_usuario_id (usuario_id),
            KEY idx_ticket_asset_grid_usuario_acesso (usuario_acesso),
            KEY idx_ticket_asset_grid_patrimonio (patrimonio),
            KEY idx_ticket_asset_grid_origem_destino (estacao_origem, estacao_destino)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function dynamicGridRowsFromAnswer(array $answer)
{
    if (isset($answer['rows']) && is_array($answer['rows'])) {
        return $answer['rows'];
    }

    if (isset($answer['value']) && is_array($answer['value'])) {
        return $answer['value'];
    }

    return array();
}

function dynamicNormalizeGridRows(PDO $conn, array $rows)
{
    $valid = array();
    if (!$rows) {
        return $valid;
    }

    $columns = $conn->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
    $selectMatricula = in_array('matricula', $columns, true) ? 'matricula' : "'' AS matricula";
    $stmtUser = $conn->prepare("
        SELECT id, nome, email, usuario, setor, $selectMatricula
        FROM usuarios
        WHERE ativo = 1
          AND (
                (:usuario_id_check > 0 AND id = :usuario_id_value)
             OR (:usuario_acesso_check <> '' AND usuario = :usuario_acesso_value)
          )
        LIMIT 1
    ");

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $usuarioId = (int)($row['usuario_id'] ?? 0);
        $usuarioAcesso = trim((string)($row['usuario_acesso'] ?? ''));
        $usuarioMatricula = trim((string)($row['usuario_matricula'] ?? ''));
        $usuarioNomeInformado = trim((string)($row['usuario_nome'] ?? ''));
        $dataInicio = dynamicValidDate((string)($row['data_inicio'] ?? ''));
        $dias = (int)($row['quantidade_dias'] ?? 0);
        $tipo = strtoupper(trim((string)($row['tipo_registro'] ?? 'OUTRO')));
        $observacao = trim((string)($row['observacao'] ?? ''));

        if ($usuarioId <= 0 && $usuarioAcesso === '' && $usuarioMatricula === '') {
            continue;
        }
        if ($dataInicio === null || $dias <= 0 || $dias > 366) {
            continue;
        }
        if (!in_array($tipo, array('ATESTADO', 'FERIAS', 'LICENCA', 'OUTRO'), true)) {
            $tipo = 'OUTRO';
        }

        $user = null;
        if ($usuarioId > 0 || $usuarioAcesso !== '') {
            $stmtUser->execute(array(
                ':usuario_id_check' => $usuarioId,
                ':usuario_id_value' => $usuarioId,
                ':usuario_acesso_check' => $usuarioAcesso,
                ':usuario_acesso_value' => $usuarioAcesso,
            ));
            $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
            if (!$user) {
                throw new Exception('Usuário de acesso não encontrado na grid dinâmica: ' . ($usuarioAcesso ?: ('#' . $usuarioId)));
            }
        }

        $valid[] = array(
            'usuario_id' => $user ? (int)$user['id'] : null,
            'usuario_acesso' => $user ? (string)$user['usuario'] : $usuarioMatricula,
            'usuario_nome' => $user ? (string)$user['nome'] : ($usuarioNomeInformado !== '' ? $usuarioNomeInformado : $usuarioMatricula),
            'usuario_email' => $user ? (string)($user['email'] ?? '') : '',
            'usuario_matricula' => $user ? (string)($user['matricula'] ?? $usuarioMatricula) : $usuarioMatricula,
            'usuario_setor' => $user ? (string)($user['setor'] ?? '') : '',
            'tipo_registro' => $tipo,
            'data_inicio' => $dataInicio,
            'quantidade_dias' => $dias,
            'data_final' => dynamicDateAddDays($dataInicio, $dias),
            'observacao' => $observacao,
        );
    }

    return $valid;
}

function dynamicNormalizeStationCode($value)
{
    $value = strtoupper(trim((string)$value));
    $value = preg_replace('/[^A-Z0-9]/', '', $value);
    if (preg_match('/^14\d{4}$/', $value)) {
        return 'G' . $value;
    }
    if (preg_match('/^\d{1,4}$/', $value)) {
        return 'G14' . str_pad($value, 4, '0', STR_PAD_LEFT);
    }
    return $value;
}

function dynamicNormalizeMacAddress($value)
{
    $value = strtoupper(trim((string)$value));
    $value = preg_replace('/[^A-F0-9]/', '', $value);
    if (strlen($value) === 12) {
        return implode(':', str_split($value, 2));
    }
    return strtoupper(trim((string)$value));
}

function dynamicNormalizePhone($value)
{
    $digits = preg_replace('/\D+/', '', (string)$value);
    return substr((string)$digits, 0, 20);
}

function dynamicNormalizeAssetGridRows(PDO $conn, array $rows)
{
    $valid = array();
    if (!$rows) {
        return $valid;
    }

    $columns = $conn->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
    $stmtUser = $conn->prepare("
        SELECT id, nome, email, usuario
        FROM usuarios
        WHERE ativo = 1
          AND (
                (:usuario_id_check > 0 AND id = :usuario_id_value)
             OR (:usuario_acesso_check <> '' AND usuario = :usuario_acesso_value)
          )
        LIMIT 1
    ");

    $hasAssets = dynamicTableExists($conn, 'asset_inventory');
    $stmtAsset = $hasAssets ? $conn->prepare("
        SELECT patrimonio, mac_address
        FROM asset_inventory
        WHERE ativo = 1
          AND patrimonio = :patrimonio
        LIMIT 1
    ") : null;

    $hasNetworkPoints = dynamicTableExists($conn, 'network_points');
    $stmtStation = $hasNetworkPoints ? $conn->prepare("
        SELECT estacao, ponto_rede
        FROM network_points
        WHERE ativo = 1
          AND estacao = :estacao
        LIMIT 1
    ") : null;

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $usuarioId = (int)($row['usuario_id'] ?? 0);
        $usuarioAcesso = trim((string)($row['usuario_acesso'] ?? ''));
        $usuarioNome = trim((string)($row['usuario_nome'] ?? ''));
        $usuarioEmail = trim((string)($row['usuario_email'] ?? ''));
        $patrimonio = trim((string)($row['patrimonio'] ?? ''));
        $mac = dynamicNormalizeMacAddress($row['mac_address'] ?? '');
        $origem = dynamicNormalizeStationCode($row['estacao_origem'] ?? '');
        $destino = dynamicNormalizeStationCode($row['estacao_destino'] ?? '');
        $pontoOrigem = trim((string)($row['ponto_rede_origem'] ?? ''));
        $pontoDestino = trim((string)($row['ponto_rede_destino'] ?? ''));
        $telefone = dynamicNormalizePhone($row['telefone'] ?? '');

        if (($usuarioId <= 0 && $usuarioAcesso === '') || $patrimonio === '' || $mac === '' || $origem === '' || $destino === '') {
            continue;
        }
        if (!preg_match('/^G14\d{4}$/', $origem) || !preg_match('/^G14\d{4}$/', $destino)) {
            throw new Exception('As estações de origem e destino devem seguir o padrão G14 seguido de quatro dígitos.');
        }

        $stmtUser->execute(array(
            ':usuario_id_check' => $usuarioId,
            ':usuario_id_value' => $usuarioId,
            ':usuario_acesso_check' => $usuarioAcesso,
            ':usuario_acesso_value' => $usuarioAcesso,
        ));
        $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            throw new Exception('Usuário de acesso não encontrado na grid de equipamentos: ' . ($usuarioAcesso ?: ('#' . $usuarioId)));
        }

        if ($stmtAsset) {
            $stmtAsset->execute(array(':patrimonio' => $patrimonio));
            $asset = $stmtAsset->fetch(PDO::FETCH_ASSOC);
            if ($asset) {
                $mac = dynamicNormalizeMacAddress($asset['mac_address'] ?? $mac);
            }
        }

        if ($stmtStation) {
            $stmtStation->execute(array(':estacao' => $origem));
            $station = $stmtStation->fetch(PDO::FETCH_ASSOC);
            if ($station) {
                $pontoOrigem = (string)($station['ponto_rede'] ?? $pontoOrigem);
            }

            $stmtStation->execute(array(':estacao' => $destino));
            $station = $stmtStation->fetch(PDO::FETCH_ASSOC);
            if ($station) {
                $pontoDestino = (string)($station['ponto_rede'] ?? $pontoDestino);
            }
        }

        $valid[] = array(
            'usuario_id' => (int)$user['id'],
            'usuario_nome' => (string)$user['nome'],
            'usuario_acesso' => (string)$user['usuario'],
            'usuario_email' => (string)($user['email'] ?? $usuarioEmail),
            'patrimonio' => $patrimonio,
            'mac_address' => $mac,
            'estacao_origem' => $origem,
            'ponto_rede_origem' => $pontoOrigem,
            'estacao_destino' => $destino,
            'ponto_rede_destino' => $pontoDestino,
            'telefone' => $telefone,
        );
    }

    return $valid;
}

function dynamicValidDate($value)
{
    $value = trim((string)$value);
    $date = DateTime::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
}

function dynamicDateAddDays($date, $days)
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    $dt->modify('+' . max(((int)$days) - 1, 0) . ' days');
    return $dt->format('Y-m-d');
}

function ticketNormalizeText($value): string
{
    $text = strtolower(trim((string)$value));
    $map = array(
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c',
    );
    return strtr($text, $map);
}

function ticketIsFeriasMotive($motivo): bool
{
    return strpos(ticketNormalizeText($motivo), 'ferias') !== false;
}

function automationTicketAddHistory(PDO $conn, int $chamadoId, string $message): void
{
    if ($chamadoId <= 0 || trim($message) === '') {
        return;
    }

    $stmt = $conn->prepare("
        INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
        VALUES (?, 'Sistema', ?, NULL, NOW())
    ");
    $stmt->execute([$chamadoId, $message]);
}

function automationTicketShouldTriggerPasswordReset($tipo, $motivo, $quem): bool
{
    $haystack = ticketNormalizeText($tipo . ' ' . $motivo . ' ' . $quem);
    return strpos($haystack, 'senha') !== false
        && (
            strpos($haystack, 'alter') !== false
            || strpos($haystack, 'troca') !== false
            || strpos($haystack, 'reset') !== false
            || strpos($haystack, 'redefin') !== false
        );
}

function dynamicBrDateToIso($value): ?string
{
    $value = trim((string)$value);
    $date = DateTime::createFromFormat('d/m/Y', $value);
    if (!$date || $date->format('d/m/Y') !== $value) {
        return null;
    }
    return $date->format('Y-m-d');
}

function dynamicDatasulNumberToInt($value): int
{
    $normalized = str_replace('.', '', trim((string)$value));
    $normalized = str_replace(',', '.', $normalized);
    return (int)round((float)$normalized);
}

function dynamicParseDatasulFeriasTxt(string $absolutePath): array
{
    if (!is_file($absolutePath) || !is_readable($absolutePath)) {
        throw new RuntimeException('Arquivo TXT de férias não encontrado ou sem permissão de leitura.');
    }

    $lines = file($absolutePath, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        throw new RuntimeException('Não foi possível ler o arquivo TXT de férias.');
    }

    $rows = array();
    foreach ($lines as $line) {
        $line = rtrim((string)$line);
        if (!preg_match('/^\s*(\d{1,6}-\d)\s+(.{1,21})\s+\d{2}\/\d{2}\/\d{4}\s+\d{2}\/\d{2}\/\d{4}\s+[\d,.]+\s+[\d,.]+\s+(\d{2}\/\d{2}\/\d{4})\s+\S+\s+([\d,.]+)/u', $line, $matches)) {
            continue;
        }

        $matricula = trim($matches[1]);
        $nomeRelatorio = trim(preg_replace('/\s+/', ' ', $matches[2]));
        $dataInicio = dynamicBrDateToIso($matches[3]);
        $dias = dynamicDatasulNumberToInt($matches[4]);

        if ($matricula === '' || $dataInicio === null || $dias <= 0 || $dias > 366) {
            continue;
        }

        $rows[] = array(
            'usuario_id' => 0,
            'usuario_acesso' => '',
            'usuario_nome' => $nomeRelatorio,
            'usuario_email' => '',
            'usuario_matricula' => $matricula,
            'usuario_setor' => '',
            'tipo_registro' => 'FERIAS',
            'data_inicio' => $dataInicio,
            'quantidade_dias' => $dias,
            'data_final' => dynamicDateAddDays($dataInicio, $dias),
            'observacao' => 'Origem: arquivo DATASUL TXT',
        );
    }

    if (!$rows) {
        throw new RuntimeException('Nenhuma linha válida de férias foi encontrada no arquivo TXT.');
    }

    return $rows;
}

function dynamicEnrichFeriasRowsFromMatricula(PDO $conn, array $rows): array
{
    if (!$rows) {
        return $rows;
    }

    $columns = $conn->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('matricula', $columns, true)) {
        return $rows;
    }

    $stmt = $conn->prepare("
        SELECT id, usuario, email, setor
        FROM usuarios
        WHERE ativo = 1
          AND matricula LIKE :prefixo
        ORDER BY id ASC
        LIMIT 1
    ");

    foreach ($rows as &$row) {
        $matriculaTxt = trim((string)($row['usuario_matricula'] ?? ''));
        if ($matriculaTxt === '') {
            continue;
        }

        // Extrai dígitos antes do primeiro '-': '211-2' → '211', '1234-5' → '1234'
        $prefixo = preg_replace('/-.*$/', '', $matriculaTxt);
        $prefixo = preg_replace('/\D/', '', $prefixo);
        if ($prefixo === '') {
            continue;
        }

        $stmt->execute([':prefixo' => $prefixo . '%']);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $row['usuario_id']     = (int)$user['id'];
            $row['usuario_acesso'] = (string)$user['usuario'];
            $row['usuario_email']  = (string)($user['email'] ?? '');
            $row['usuario_setor']  = (string)($user['setor'] ?? '');
        }
    }
    unset($row);

    return $rows;
}

function dynamicAttachGridRowsToAnswers(PDO $conn, int $formId, array $answers, array $rows): array
{
    if (!$rows) {
        return $answers;
    }

    $stmt = $conn->prepare("
        SELECT id, field_key, label
        FROM dynamic_form_fields
        WHERE form_id = :form_id
          AND field_type = 'user_period_grid'
          AND is_active = 1
        ORDER BY sort_order ASC, id ASC
        LIMIT 1
    ");
    $stmt->execute(array(':form_id' => $formId));
    $field = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$field) {
        throw new RuntimeException('O formulário dinâmico não possui campo grid para receber o arquivo TXT.');
    }

    $fieldId = (int)$field['id'];
    $updated = false;
    foreach ($answers as &$answer) {
        if (is_array($answer) && (int)($answer['field_id'] ?? 0) === $fieldId) {
            $answer['value'] = $rows;
            $answer['rows'] = $rows;
            $updated = true;
            break;
        }
    }
    unset($answer);

    if (!$updated) {
        $answers[] = array(
            'field_id' => $fieldId,
            'field_key' => (string)$field['field_key'],
            'label' => (string)$field['label'],
            'value' => $rows,
            'rows' => $rows,
        );
    }

    return $answers;
}

function dynamicFindUserPeriodGridField(PDO $conn, int $formId)
{
    $stmt = $conn->prepare("
        SELECT id, field_key, label
        FROM dynamic_form_fields
        WHERE form_id = :form_id
          AND field_type = 'user_period_grid'
          AND is_active = 1
        ORDER BY sort_order ASC, id ASC
        LIMIT 1
    ");
    $stmt->execute(array(':form_id' => $formId));
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function dynamicMonthYearFromAnswers(PDO $conn, int $formId, array $answers): ?string
{
    if ($formId <= 0 || !$answers) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT id
        FROM dynamic_form_fields
        WHERE form_id = :form_id
          AND field_type = 'month_year'
          AND is_active = 1
        ORDER BY sort_order ASC, id ASC
        LIMIT 1
    ");
    $stmt->execute(array(':form_id' => $formId));
    $fieldId = (int)$stmt->fetchColumn();
    if ($fieldId <= 0) {
        return null;
    }

    foreach ($answers as $answer) {
        if (!is_array($answer) || (int)($answer['field_id'] ?? 0) !== $fieldId) {
            continue;
        }
        $value = trim((string)($answer['value'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            return $value;
        }
        if (preg_match('/^(\d{2})\/(\d{4})$/', $value, $matches)) {
            return $matches[2] . '-' . $matches[1];
        }
    }

    return null;
}

function dynamicFormHasMonthYearField(PDO $conn, int $formId): bool
{
    if ($formId <= 0) {
        return false;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM dynamic_form_fields
        WHERE form_id = :form_id
          AND field_type = 'month_year'
          AND is_active = 1
    ");
    $stmt->execute(array(':form_id' => $formId));
    return ((int)$stmt->fetchColumn()) > 0;
}

function dynamicValidateFeriasRowsMonth(array $rows, ?string $monthYear): void
{
    if ($monthYear === null || $monthYear === '') {
        throw new RuntimeException('Informe o campo Mês/Ano para validar o arquivo TXT de férias.');
    }

    foreach ($rows as $row) {
        $dataInicio = (string)($row['data_inicio'] ?? '');
        if (substr($dataInicio, 0, 7) !== $monthYear) {
            throw new RuntimeException('O arquivo TXT possui férias fora do mês/ano informado. Competência esperada: ' . substr($monthYear, 5, 2) . '/' . substr($monthYear, 0, 4) . '.');
        }
    }
}

function dynamicInsertImportedGridRows(PDO $conn, int $chamadoId, int $formId, array $rows, ?array $gridField = null): void
{
    if ($chamadoId <= 0 || $formId <= 0 || !$rows) {
        return;
    }

    ensureDynamicGridRowsTable($conn);
    $fieldId = $gridField ? (int)$gridField['id'] : 0;
    $fieldKey = $gridField ? (string)$gridField['field_key'] : 'ferias_txt';
    $insertGridRow = $conn->prepare("
        INSERT INTO ticket_dynamic_grid_rows
            (chamado_id, form_id, field_id, field_key, row_index,
             usuario_id, usuario_acesso, usuario_nome, usuario_email, usuario_matricula, usuario_setor,
             tipo_registro, data_inicio, quantidade_dias, data_final, observacao)
        VALUES
            (:chamado_id, :form_id, :field_id, :field_key, :row_index,
             :usuario_id, :usuario_acesso, :usuario_nome, :usuario_email, :usuario_matricula, :usuario_setor,
             :tipo_registro, :data_inicio, :quantidade_dias, :data_final, :observacao)
    ");

    foreach (dynamicNormalizeGridRows($conn, $rows) as $index => $row) {
        $insertGridRow->execute(array(
            ':chamado_id' => $chamadoId,
            ':form_id' => $formId,
            ':field_id' => $fieldId,
            ':field_key' => $fieldKey,
            ':row_index' => $index + 1,
            ':usuario_id' => $row['usuario_id'],
            ':usuario_acesso' => $row['usuario_acesso'],
            ':usuario_nome' => $row['usuario_nome'],
            ':usuario_email' => $row['usuario_email'],
            ':usuario_matricula' => $row['usuario_matricula'],
            ':usuario_setor' => $row['usuario_setor'],
            ':tipo_registro' => $row['tipo_registro'],
            ':data_inicio' => $row['data_inicio'],
            ':quantidade_dias' => $row['quantidade_dias'],
            ':data_final' => $row['data_final'],
            ':observacao' => $row['observacao'],
        ));
    }
}

// =========================
// DADOS DO USUÁRIO PARA NAVBAR
// =========================
$userId = (int) ($_SESSION['user_id'] ?? 0);

$userNome  = 'Usuário';
$userEmail = 'Sem email';
$userEmailParticular = '';
$userConcordaEmailParticular = 'NAO';
$userCargo = 'Cargo';
$userNivel = 'usuario';
$userFoto  = 'includes/logos/profile-img.png';
$userLogin = '-';
$userGrupo = '';

if ($userId > 0) {
    try {
        $stmtUser = $conn->prepare("
            SELECT nome, email, email_particular, concorda_email_particular, usuario, nivel, cargo, foto, grupo
            FROM usuarios
            WHERE id = :id
            LIMIT 1
        ");
        $stmtUser->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmtUser->execute();

        $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);

        if ($userData) {
            $userNome  = $userData['nome'] ?? $userNome;
            $userEmail = $userData['email'] ?? $userEmail;
            $userEmailParticular = $userData['email_particular'] ?? '';
            $userConcordaEmailParticular = $userData['concorda_email_particular'] ?? 'NAO';
            $userCargo = $userData['cargo'] ?? $userCargo;
            $userNivel = $userData['nivel'] ?? $userNivel;
            $userFoto  = !empty($userData['foto']) ? $userData['foto'] : $userFoto;
            $userLogin = $userData['usuario'] ?? $userLogin;
            $userGrupo = $userData['grupo'] ?? $userGrupo;
        }
    } catch (Throwable $e) {
        // mantém padrão se der erro
    }
	error_log("[openticket.php] Sessão carregada para abertura de chamado " . json_encode([
        'usuario_id' => $userId,
        'nivel' => $userNivel,
    ], JSON_UNESCAPED_UNICODE));

}

$canOpenConfidentialTicket = ConfidentialTickets::groupAllowsAccess($userGrupo);

function ensure_ticket_type_visibility_columns(PDO $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $count = (int)$conn->query("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'ticket_types'
          AND COLUMN_NAME IN ('visibility_mode','visibility_groups','visibility_users')
    ")->fetchColumn();
    if ($count >= 3) return;

    if ($count < 1) {
        $conn->exec("ALTER TABLE ticket_types ADD COLUMN visibility_mode VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all' AFTER color");
    }
    if ($count < 2) {
        try { $conn->exec("ALTER TABLE ticket_types ADD COLUMN visibility_groups VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_mode"); } catch (Throwable $e) {}
    }
    try { $conn->exec("ALTER TABLE ticket_types ADD COLUMN visibility_users TEXT COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_groups"); } catch (Throwable $e) {}
}

function ticket_type_visible_for_user(array $row, $userGrupo, $userId = null, $userLogin = '', $userEmail = '', $userNivel = '')
{
    $level = Permissions::normalizeLevel((string)$userNivel);
    if (Permissions::isDeveloperLevel($level)) {
        return true;
    }

    $mode = strtolower(trim((string)($row['visibility_mode'] ?? 'all')));
    if ($mode === '' || $mode === 'all') {
        return true;
    }

    if ($mode === 'groups' || $mode === 'groups_users') {
        $allowedRaw = strtoupper((string)($row['visibility_groups'] ?? ''));
        $userGroup = strtoupper(trim((string)$userGrupo . ' ' . (string)$userNivel));
        if (Permissions::isAdminLevel($level)) {
            $userGroup .= ' ADMIN';
        }
        if (Permissions::isDeveloperLevel($level)) {
            $userGroup .= ' DEV DESENVOLVEDOR';
        }
        if (trim($allowedRaw) !== '' && trim($userGroup) !== '') {
            $groups = preg_split('/[,;\s]+/', $allowedRaw);
            foreach ($groups as $group) {
                $group = trim((string)$group);
                if ($group !== '' && strpos($userGroup, $group) !== false) {
                    return true;
                }
            }
        }
    }

    if ($mode === 'users' || $mode === 'groups_users') {
        $allowedUsers = preg_split('/[,;\s]+/', strtolower((string)($row['visibility_users'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $candidates = array_filter(array_unique(array(
            strtolower(trim((string)$userId)),
            strtolower(trim((string)$userLogin)),
            strtolower(trim((string)$userEmail)),
        )));
        foreach ($allowedUsers ?: array() as $allowedUser) {
            if (in_array(strtolower(trim((string)$allowedUser)), $candidates, true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * ✅ Carrega os tipos do banco com seus respectivos motivos ativos
 */
$tipos = [];
try {
    ensure_ticket_type_visibility_columns($conn);
    $stmt = $conn->query("
        SELECT
            tt.id,
            tt.name,
            tt.icon,
            tt.color,
            tt.form_type,
            tt.visibility_mode,
            tt.visibility_groups,
            tt.visibility_users,
            tm.id AS motive_id,
            tm.name AS motive_name
        FROM ticket_types tt
        LEFT JOIN ticket_motives tm
            ON tm.ticket_type_id = tt.id
           AND tm.is_active = 1
        WHERE tt.is_active = 1
        ORDER BY tt.sort_order ASC, tt.name ASC, tm.sort_order ASC, tm.name ASC
    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        if (!ticket_type_visible_for_user($row, $userGrupo, $userId, $userLogin, $userEmail, $userNivel)) {
            continue;
        }

        $tipoId = (int)$row['id'];

        if (!isset($tipos[$tipoId])) {
            $tipos[$tipoId] = [
                'id'        => $tipoId,
                'name'      => $row['name'],
                'icon'      => $row['icon'] ?: 'help',
                'color'     => $row['color'] ?: '#6c757d',
                'form_type' => $row['form_type'] ?? '',
                'motivos'   => []
            ];
        }

        if (!empty($row['motive_name'])) {
            $tipos[$tipoId]['motivos'][] = $row['motive_name'];
        }
    }

    $tipos = array_values($tipos);
} catch (Throwable $e) {
    $tipos = [];
}

// Tabelas criadas via migration 20260620_0002 — CREATE IF NOT EXISTS mantido como safety net
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS novo_usuario_acessos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(100) NOT NULL,
            exige_perfil TINYINT(1) NOT NULL DEFAULT 0,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            ordem INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $conn->exec("
        CREATE TABLE IF NOT EXISTS chamado_novo_usuario (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chamado_id INT NOT NULL,
            nome VARCHAR(200) NOT NULL,
            cargo VARCHAR(200),
            cpf VARCHAR(20),
            matricula VARCHAR(50),
            email_pessoal VARCHAR(200),
            telefone VARCHAR(30),
            concorda_email VARCHAR(3) DEFAULT 'nao',
            concorda_tel VARCHAR(3) DEFAULT 'nao',
            trabalhou_camg TINYINT(1) NOT NULL DEFAULT 0,
            usuario_camg VARCHAR(100),
            setor VARCHAR(200),
            tipo_funcionario VARCHAR(50) DEFAULT 'empregado',
            possui_masp TINYINT(1) NOT NULL DEFAULT 0,
            numero_masp VARCHAR(50),
            termo_aceito TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $conn->exec("
        CREATE TABLE IF NOT EXISTS chamado_acessos_solicitados (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chamado_id INT NOT NULL,
            acesso_id INT NOT NULL,
            acesso_nome VARCHAR(100),
            perfil_solicitado VARCHAR(500),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Throwable $e) {}

// Auto-create "Usuário Novo" ticket type if it doesn't exist
try {
    $stCheck = $conn->prepare("SELECT id FROM ticket_types WHERE name = 'Usuário Novo' LIMIT 1");
    $stCheck->execute();
    if (!$stCheck->fetch()) {
        $conn->exec("INSERT INTO ticket_types (name, icon, color, is_active, sort_order) VALUES ('Usuário Novo', 'person_add', '#2563eb', 1, 99)");
    }
} catch (Throwable $e) {}

// Load active acessos for the Usuário Novo form
$acessos = [];
try {
    $stmtAcessos = $conn->query("SELECT id, nome, exige_perfil FROM novo_usuario_acessos WHERE ativo = 1 ORDER BY ordem ASC, id ASC");
    $acessos = $stmtAcessos->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

/**
 * ✅ Carrega motivos baseado no tipo selecionado
 */
function getMotivosByTipoId(PDO $conn, int $tipoId): array {
    try {
        $stmt = $conn->prepare("
            SELECT id, name
            FROM ticket_motives
            WHERE ticket_type_id = :tipo_id AND is_active = 1
            ORDER BY sort_order ASC, name ASC
        ");
        $stmt->execute([':tipo_id' => $tipoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * ✅ Helper: transforma tipo_solicitacao (ID ou nome) em NOME válido
 */
function resolveTipoNome(PDO $conn, string $raw): string {
    $raw = trim($raw);
    if ($raw === '') return '';

    // Se veio ID numérico, busca nome
    if (ctype_digit($raw)) {
        $id = (int)$raw;
        $st = $conn->prepare("SELECT name FROM ticket_types WHERE id = ? AND is_active = 1 LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row['name'] ?? '';
    }

    // Se veio nome, valida se existe ativo
    $st = $conn->prepare("SELECT name FROM ticket_types WHERE name = ? AND is_active = 1 LIMIT 1");
    $st->execute([$raw]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row['name'] ?? '';
}

/**
 * Upload opcional de imagem ou PDF.
 */
function uploadErrorMessage(int $code): string {
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'O arquivo excede o limite configurado no servidor.',
        UPLOAD_ERR_FORM_SIZE => 'O arquivo excede o limite permitido pelo formulário.',
        UPLOAD_ERR_PARTIAL => 'O arquivo foi enviado apenas parcialmente. Tente anexar novamente.',
        UPLOAD_ERR_NO_FILE => 'Nenhum arquivo foi selecionado.',
        UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária de upload não encontrada no servidor.',
        UPLOAD_ERR_CANT_WRITE => 'Não foi possível gravar o arquivo no servidor.',
        UPLOAD_ERR_EXTENSION => 'Uma extensão do PHP bloqueou o upload do arquivo.',
    ];

    return $messages[$code] ?? 'Erro desconhecido no upload do arquivo.';
}

function handleUpload(?array $file, bool $allowText = false): ?string {
    if (!$file || (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
        return null;
    }

    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(uploadErrorMessage($error));
    }

    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || !is_readable($file['tmp_name'])) {
        throw new RuntimeException('O arquivo anexado não chegou corretamente ao servidor. Tente anexar novamente.');
    }

    $maxSize = 10 * 1024 * 1024;
    if ((int)($file['size'] ?? 0) <= 0 || (int)($file['size'] ?? 0) > $maxSize) {
        throw new RuntimeException('O anexo deve ter conteúdo e no máximo 10MB.');
    }

    $originalName = (string)($file['name'] ?? '');
    $originalExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/bmp'  => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'application/x-pdf' => 'pdf',
    ];

    if ($allowText) {
        $allowed['text/plain'] = 'txt';
        $allowed['text/x-dos'] = 'txt';
        $allowed['text/x-windows'] = 'txt';
    }

    $ext = $allowed[$mime] ?? null;

    if (!$ext && $originalExt === 'pdf') {
        $fh = fopen($file['tmp_name'], 'rb');
        $signature = $fh ? fread($fh, 4) : '';
        if ($fh) fclose($fh);
        if ($signature === '%PDF') {
            $ext = 'pdf';
        }
    }

    if (!$ext && $allowText && $originalExt === 'txt') {
        $ext = 'txt';
    }

    if (!$ext) {
        error_log('Upload recusado em chamado. Extensão=' . $ext . ' MIME=' . $mime . ' Tamanho=' . (int)$file['size']);
        $allowedMessage = $allowText ? 'PDF, TXT, JPG, PNG, BMP ou WEBP' : 'PDF, JPG, PNG, BMP ou WEBP';
        throw new RuntimeException('Formato de anexo inválido. Use ' . $allowedMessage . '.');
    }

    $dir = __DIR__ . '/uploads/chamados';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta de anexos do chamado.');
    }

    if (!is_writable($dir)) {
        throw new RuntimeException('A pasta de anexos do chamado não possui permissão de gravação.');
    }

    $name = 'chamado_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $path = $dir . '/' . $name;

    if (!move_uploaded_file($file['tmp_name'], $path)) {
        throw new RuntimeException('Não foi possível salvar o anexo no servidor.');
    }

    return 'uploads/chamados/' . $name;
}
// POST (envio do chamado)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    error_log("[CHAMADO RECEBIDO] " . json_encode([
        'hora' => date('Y-m-d H:i:s'),
        'usuario_id' => $_SESSION['user_id'] ?? null,
        'flow_type' => $_POST['flow_type'] ?? 'normal',
        'tipo_solicitacao' => $_POST['tipo_solicitacao'] ?? null,
        'has_upload' => !empty($_FILES),
        'upload_errors' => array_map(static function ($file) {
            return is_array($file) ? ($file['error'] ?? null) : null;
        }, $_FILES),
    ], JSON_UNESCAPED_UNICODE));
    // ============================================================
    // FLUXO: USUÁRIO NOVO
    // ============================================================
    if (($_POST['flow_type'] ?? '') === 'novo_usuario') {

        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $solicitante = trim($_SESSION['user_name'] ?? '');
        $usuario_id  = $_SESSION['user_id'] ?? null;

        // Dados do usuário novo
        $nu_nome             = trim($_POST['nu_nome'] ?? '');
        $nu_cargo            = trim($_POST['nu_cargo'] ?? '');
        $nu_cpf              = trim($_POST['nu_cpf'] ?? '');
        $nu_matricula        = trim($_POST['nu_matricula'] ?? '');
        $nu_email            = trim($_POST['nu_email'] ?? '');
        $nu_telefone         = trim($_POST['nu_telefone'] ?? '');
        $nu_trabalhou_camg   = (int)($_POST['nu_trabalhou_camg'] ?? 0);
        $nu_usuario_camg     = trim($_POST['nu_usuario_camg'] ?? '');
        $nu_setor            = trim($_POST['nu_setor'] ?? '');
        $nu_tipo_funcionario = trim($_POST['nu_tipo_funcionario'] ?? 'empregado');
        $nu_possui_masp      = (int)($_POST['nu_possui_masp'] ?? 0);
        $nu_numero_masp      = trim($_POST['nu_numero_masp'] ?? '');
        $nu_concorda_email   = in_array(trim($_POST['nu_concorda_email'] ?? ''), ['sim','nao']) ? trim($_POST['nu_concorda_email']) : 'nao';
        $nu_concorda_tel     = in_array(trim($_POST['nu_concorda_tel']   ?? ''), ['sim','nao']) ? trim($_POST['nu_concorda_tel'])   : 'nao';
        $nu_termo_aceito     = isset($_POST['nu_termo_aceito']) ? 1 : 0;
        $acessos_ids         = array_map('intval', (array)($_POST['acessos'] ?? []));
        $tipo_raw            = (string)($_POST['tipo_solicitacao'] ?? '');

        $erros_nu = [];
        if (!$nu_nome)         $erros_nu[] = "nome";
        if (!$nu_cargo)        $erros_nu[] = "cargo";
        if (!$nu_cpf)          $erros_nu[] = "CPF";
        if (!$nu_setor)        $erros_nu[] = "setor";
        if (!$nu_tipo_funcionario) $erros_nu[] = "tipo de funcionário";

        if (!empty($erros_nu)) {
            $_SESSION['flash_message'] = "Campos obrigatórios não preenchidos: " . implode(', ', $erros_nu) . ".";
            $_SESSION['flash_type'] = "error";
            header("Location: openticket.php");
            exit;
        }
        if (!$nu_termo_aceito) {
            $_SESSION['flash_message'] = "É obrigatório aceitar o Termo de Uso.";
            $_SESSION['flash_type'] = "error";
            header("Location: openticket.php");
            exit;
        }

        try {
            $conn->beginTransaction();

            // Resolve tipo
            $tipo_id = null;
            $tipo_solicitacao = 'Usuário Novo';
            if (!empty($tipo_raw) && is_numeric($tipo_raw)) {
                $st = $conn->prepare("SELECT id, name, visibility_mode, visibility_groups, visibility_users FROM ticket_types WHERE id = ? AND is_active = 1");
                $st->execute([$tipo_raw]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                if ($r) {
                    if (!ticket_type_visible_for_user($r, $userGrupo, $usuario_id, $userLogin, $userEmail, $userNivel)) {
                        throw new Exception("Tipo de solicitação não autorizado para seu grupo de usuário.");
                    }
                    $tipo_id = $r['id'];
                    $tipo_solicitacao = $r['name'];
                }
            }

            // Sem anexo no fluxo Novo Usuário
            $anexo = null;

            // Build auto description
            $descricao_auto = "Cadastro de novo usuário solicitado por: $solicitante\n";
            $descricao_auto .= "Nome: $nu_nome | Cargo: $nu_cargo\n";
            if ($nu_cpf)       $descricao_auto .= "CPF: $nu_cpf\n";
            if ($nu_matricula) $descricao_auto .= "Matrícula: $nu_matricula\n";
            $descricao_auto .= "Setor: $nu_setor | Tipo: $nu_tipo_funcionario\n";
            if ($nu_email)     $descricao_auto .= "E-mail pessoal: $nu_email\n";
            if ($nu_telefone)  $descricao_auto .= "Telefone: $nu_telefone\n";

            // Insert chamado
            $stmt = $conn->prepare("
                INSERT INTO chamados
                    (usuario_id, solicitante, email, tipo_solicitacao, ticket_type_id,
                     status, urgencia, motivo, quem, assunto, descricao, anexo, data_criacao, prioridade)
                VALUES
                    (:usuario_id, :solicitante, :email, :tipo_solicitacao, :ticket_type_id,
                     :status, :urgencia, :motivo, :quem, :assunto, :descricao, :anexo, NOW(), :prioridade)
            ");
            $stmt->execute([
                ':usuario_id'       => $usuario_id,
                ':solicitante'      => $solicitante,
                ':email'            => $userEmail ?? '',
                ':tipo_solicitacao' => $tipo_solicitacao,
                ':ticket_type_id'   => $tipo_id,
                ':status'           => 'ABERTO',
                ':urgencia'         => 'media',
                ':motivo'           => 'Cadastro de Usuário Novo',
                ':quem'             => 'terceiros',
                ':assunto'          => 'Novo Usuário: ' . $nu_nome,
                ':descricao'        => $descricao_auto,
                ':anexo'            => $anexo,
                ':prioridade'       => 'MEDIA',
            ]);
            $novo_id = (int)$conn->lastInsertId();

            // Insert dados do usuário novo
            $stmtNU = $conn->prepare("
                INSERT INTO chamado_novo_usuario
                    (chamado_id, nome, cargo, cpf, matricula, email_pessoal, telefone,
                     concorda_email, concorda_tel,
                     trabalhou_camg, usuario_camg, setor, tipo_funcionario, possui_masp, numero_masp, termo_aceito)
                VALUES
                    (:chamado_id, :nome, :cargo, :cpf, :matricula, :email_pessoal, :telefone,
                     :concorda_email, :concorda_tel,
                     :trabalhou_camg, :usuario_camg, :setor, :tipo_funcionario, :possui_masp, :numero_masp, :termo_aceito)
            ");
            $stmtNU->execute([
                ':chamado_id'       => $novo_id,
                ':nome'             => $nu_nome,
                ':cargo'            => $nu_cargo,
                ':cpf'              => $nu_cpf,
                ':matricula'        => $nu_matricula,
                ':email_pessoal'    => $nu_email,
                ':telefone'         => $nu_telefone,
                ':concorda_email'   => $nu_concorda_email,
                ':concorda_tel'     => $nu_concorda_tel,
                ':trabalhou_camg'   => $nu_trabalhou_camg,
                ':usuario_camg'     => $nu_usuario_camg,
                ':setor'            => $nu_setor,
                ':tipo_funcionario' => $nu_tipo_funcionario,
                ':possui_masp'      => $nu_possui_masp,
                ':numero_masp'      => $nu_numero_masp,
                ':termo_aceito'     => $nu_termo_aceito,
            ]);

            // Insert acessos solicitados
            if (!empty($acessos_ids)) {
                $stmtAcesso = $conn->prepare("
                    INSERT INTO chamado_acessos_solicitados (chamado_id, acesso_id, acesso_nome, perfil_solicitado)
                    VALUES (:chamado_id, :acesso_id, :acesso_nome, :perfil_solicitado)
                ");
                $stmtNomeAcesso = $conn->prepare("SELECT nome FROM novo_usuario_acessos WHERE id = ?");

                foreach ($acessos_ids as $aid) {
                    if ($aid <= 0) continue;
                    $stmtNomeAcesso->execute([$aid]);
                    $rowA = $stmtNomeAcesso->fetch(PDO::FETCH_ASSOC);
                    $nomeAcesso = $rowA['nome'] ?? '';
                    $perfil = trim($_POST['perfil_' . $aid] ?? '');
                    $stmtAcesso->execute([
                        ':chamado_id'       => $novo_id,
                        ':acesso_id'        => $aid,
                        ':acesso_nome'      => $nomeAcesso,
                        ':perfil_solicitado'=> $perfil,
                    ]);
                }
            }

            // Notifications
            try {
                $sqlN = "INSERT INTO notifications (user_id, ticket_id, title, message, type, status, is_read, created_at)
                         VALUES (:uid, :tid, :title, :msg, 'ticket', 'nova', 0, NOW())";
                $stmtN = $conn->prepare($sqlN);
                if ($usuario_id) {
                    $stmtN->execute([':uid'=>(int)$usuario_id, ':tid'=>$novo_id,
                        ':title'=>'Chamado criado com sucesso',
                        ':msg'=>"Seu chamado de cadastro para \"$nu_nome\" foi aberto."]);
                }
                $admins = $conn->query("SELECT id FROM usuarios WHERE ativo = 1 AND LOWER(COALESCE(nivel, '')) IN ('admin', 'desenvolvedor', 'developer', 'dev')")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($admins as $a) {
                    $stmtN->execute([':uid'=>(int)$a['id'], ':tid'=>$novo_id,
                        ':title'=>'Novo cadastro de usuário solicitado',
                        ':msg'=>"$solicitante solicitou o cadastro de \"$nu_nome\"."]);
                }
            } catch (Throwable $e) {}

            $conn->commit();
            audit_log($conn, 'ticket_create', 'ticket', $novo_id, 'Chamado Usuário Novo criado: ' . $nu_nome, []);
            TicketHistory::record($conn, $novo_id, TicketHistory::ACTION_CREATION, $solicitante, (int)$usuario_id, null, 'Chamado criado: Usuário Novo — ' . $nu_nome);

            $_SESSION['flash_message'] = "Chamado de usuário novo criado com sucesso!";
            $_SESSION['flash_type'] = "success";
            $redirectAfter = ($_POST['redirect_after'] ?? '') === 'v2' ? 'chamados_v2/index.php' : 'home.php';
            header("Location: " . $redirectAfter);
            exit;

        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log("Erro ao criar chamado Usuário Novo: " . $e->getMessage());
            $_SESSION['flash_message'] = "Erro ao criar chamado: " . $e->getMessage();
            $_SESSION['flash_type'] = "error";
            header("Location: openticket.php");
            exit;
        }
    }
    // ============================================================

    // Verificar CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Token inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $solicitante = trim($_SESSION['user_name'] ?? '');
    $usuario_id  = $_SESSION['user_id'] ?? null;

    $email     = trim($_POST['email'] ?? '');
    $passwordEmailAccess = strtolower(trim($_POST['password_email_access'] ?? 'sim'));
    if (!in_array($passwordEmailAccess, ['sim', 'nao'], true)) {
        $passwordEmailAccess = 'sim';
    }
    $passwordEmailDestino = strtolower(trim($_POST['password_email_destino'] ?? 'corporativo'));
    if (in_array($passwordEmailDestino, ['coorporativo', 'corporativo'], true)) {
        $passwordEmailDestino = 'corporativo';
    }
    if (!in_array($passwordEmailDestino, ['corporativo', 'particular'], true)) {
        $passwordEmailDestino = 'corporativo';
    }
    $assunto   = trim($_POST['assunto'] ?? '');
    $descricao = trim($_POST['descricao'] ?? '');
    $motivo    = trim($_POST['motivo'] ?? '');
    $quem      = trim($_POST['quem'] ?? '');
    $status    = trim($_POST['status'] ?? 'ABERTO');
    $urgencia  = trim($_POST['urgencia'] ?? '');
    $tipo_raw  = (string)($_POST['tipo_solicitacao'] ?? '');
    $isConfidential = ConfidentialTickets::parseFlag($_POST['is_confidential'] ?? '');
    if ($isConfidential && !$canOpenConfidentialTicket) {
        error_log('Tentativa de abertura de chamado sigiloso sem permissão CS pelo usuário #' . (int)$usuario_id);
        $_SESSION['flash_message'] = "Você não tem permissão para abrir chamado sigiloso.";
        $_SESSION['flash_type'] = "error";
        header("Location: openticket.php");
        exit;
    }
    $dynamicFormId = (int)($_POST['dynamic_form_id'] ?? 0);
    $dynamicAnswersRaw = (string)($_POST['dynamic_form_answers'] ?? '[]');
    $dynamicAnswers = json_decode($dynamicAnswersRaw, true);
    if (!is_array($dynamicAnswers)) {
        $dynamicAnswers = array();
    }
    $dynamicDisplaySettings = dynamicFormDisplaySettings($conn, $dynamicFormId);
    $dynamicSubjectAutoDefault = false;
    if (!$dynamicDisplaySettings['show_subject'] && $assunto === '') {
        $assunto = 'Solicitação dinâmica';
        $dynamicSubjectAutoDefault = true;
    }
    if (!$dynamicDisplaySettings['show_description'] && $descricao === '') {
        $descricao = 'Solicitação registrada por formulário dinâmico.';
    }

    $emailCorporativoAtual = filter_var($userEmail, FILTER_VALIDATE_EMAIL) ? trim((string)$userEmail) : '';
    $emailParticularAtual = filter_var($userEmailParticular, FILTER_VALIDATE_EMAIL) ? trim((string)$userEmailParticular) : '';
    $concordaEmailParticularAtual = (string)$userConcordaEmailParticular;

    if ($usuario_id) {
        try {
            $stmtEmailUsuario = $conn->prepare("
                SELECT email, email_particular, concorda_email_particular
                FROM usuarios
                WHERE id = ?
                LIMIT 1
            ");
            $stmtEmailUsuario->execute([(int)$usuario_id]);
            $emailUsuarioAtual = $stmtEmailUsuario->fetch(PDO::FETCH_ASSOC) ?: [];

            $emailCorporativoBanco = trim((string)($emailUsuarioAtual['email'] ?? ''));
            $emailParticularBanco = trim((string)($emailUsuarioAtual['email_particular'] ?? ''));

            if (filter_var($emailCorporativoBanco, FILTER_VALIDATE_EMAIL)) {
                $emailCorporativoAtual = $emailCorporativoBanco;
            }
            if (filter_var($emailParticularBanco, FILTER_VALIDATE_EMAIL)) {
                $emailParticularAtual = $emailParticularBanco;
            }
            $concordaEmailParticularAtual = (string)($emailUsuarioAtual['concorda_email_particular'] ?? $concordaEmailParticularAtual);
        } catch (Throwable $e) {
            error_log('Erro ao recuperar e-mails do usuário para abertura de chamado: ' . $e->getMessage());
        }
    }

    // Validações básicas
    $erros = [];
    if ($solicitante === '') $erros[] = "solicitante";
    if ($assunto === '') $erros[] = "assunto";
    if ($descricao === '') $erros[] = "descricao";
    if ($motivo === '') $erros[] = "motivo";
    if ($quem === '') $erros[] = "quem";
    if ($urgencia === '') $erros[] = "urgencia";

    if (!empty($erros)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Campos obrigatórios faltando.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        // Primeiro, buscar os IDs correspondentes
        $tipo_id = null;
        $motivo_id = null;
        $tipo_solicitacao = '';

        // Buscar ID do tipo baseado no ID recebido
        if (!empty($tipo_raw) && is_numeric($tipo_raw)) {
            $stmtTipo = $conn->prepare("SELECT id, name, visibility_mode, visibility_groups, visibility_users FROM ticket_types WHERE id = ? AND is_active = 1");
            $stmtTipo->execute([$tipo_raw]);
            $tipo_result = $stmtTipo->fetch(PDO::FETCH_ASSOC);

            if ($tipo_result) {
                if (!ticket_type_visible_for_user($tipo_result, $userGrupo, $usuario_id, $userLogin, $userEmail, $userNivel)) {
                    throw new Exception("Tipo de solicitação não autorizado para seu grupo de usuário.");
                }
                $tipo_id = $tipo_result['id'];
                $tipo_solicitacao = $tipo_result['name'];
            } else {
                throw new Exception("Tipo de solicitação inválido (ID $tipo_raw não encontrado)");
            }
        } else {
            throw new Exception("ID do tipo de solicitação inválido");
        }

        // Buscar ID do motivo baseado no nome
        if (!empty($motivo) && $tipo_id) {
            $stmtMotivo = $conn->prepare("SELECT id FROM ticket_motives WHERE name = ? AND ticket_type_id = ? AND is_active = 1");
            $stmtMotivo->execute([$motivo, $tipo_id]);
            $motivo_result = $stmtMotivo->fetch(PDO::FETCH_ASSOC);
            $motivo_id = $motivo_result ? $motivo_result['id'] : null;

            if (!$motivo_id) {
                throw new Exception("Motivo '$motivo' não encontrado para o tipo ID $tipo_id");
            }
        }

        $isFeriasMotive = ticketIsFeriasMotive($motivo);

        ensureDynamicGridRowsTable($conn);

        // Upload opcional
        $anexo = handleUpload($_FILES['anexo'] ?? null, $isFeriasMotive);
        if ($isFeriasMotive && $dynamicFormId > 0 && dynamicFormHasMonthYearField($conn, $dynamicFormId)) {
            if (empty($anexo) || strtolower(pathinfo($anexo, PATHINFO_EXTENSION)) !== 'txt') {
                throw new RuntimeException('Anexe o arquivo TXT de férias do DATASUL para esta solicitação.');
            }
        }

        $feriasTxtRows = array();
        $feriasTxtDirectInsert = false;
        if ($isFeriasMotive && $dynamicFormId > 0 && !empty($anexo) && strtolower(pathinfo($anexo, PATHINFO_EXTENSION)) === 'txt') {
            $txtRows = dynamicParseDatasulFeriasTxt(__DIR__ . '/' . $anexo);
            $txtRows = dynamicEnrichFeriasRowsFromMatricula($conn, $txtRows);
            dynamicValidateFeriasRowsMonth($txtRows, dynamicMonthYearFromAnswers($conn, $dynamicFormId, $dynamicAnswers));
            $gridField = dynamicFindUserPeriodGridField($conn, $dynamicFormId);
            if ($gridField) {
                $dynamicAnswers = dynamicAttachGridRowsToAnswers($conn, $dynamicFormId, $dynamicAnswers, $txtRows);
            } else {
                $feriasTxtRows = $txtRows;
                $feriasTxtDirectInsert = true;
            }
            if ($assunto === '' || $dynamicSubjectAutoDefault) {
                $assunto = 'Bloquear - Ferias';
            }
            $descricao = 'Solicitação de férias registrada por arquivo DATASUL TXT. Linhas importadas: ' . count($txtRows) . '.';
        }

        $conn->beginTransaction();

        // Mapear urgência para prioridade
        $prioridade = 'BAIXA';
        if ($urgencia === 'media') $prioridade = 'MEDIA';
        if ($urgencia === 'alta') $prioridade = 'ALTA';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) && filter_var($emailCorporativoAtual, FILTER_VALIDATE_EMAIL)) {
            $email = $emailCorporativoAtual;
        }

        error_log("[openticket.php] Preparando INSERT chamado " . json_encode([
            'usuario_id' => $usuario_id,
            'ticket_type_id' => $tipo_id,
            'ticket_motive_id' => $motivo_id,
            'status' => $status,
            'urgencia' => $urgencia,
            'prioridade' => $prioridade,
            'has_anexo' => !empty($anexo),
            'is_confidential' => $isConfidential,
        ], JSON_UNESCAPED_UNICODE));

        // E-mails extras para cópia — valida e normaliza CSV
        $emailsCC = isset($_POST['emails_cc']) ? trim((string)$_POST['emails_cc']) : '';
        $emailsCCList = array();
        if ($emailsCC !== '') {
            foreach (explode(',', $emailsCC) as $e) {
                $e = strtolower(trim($e));
                if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    $emailsCCList[] = $e;
                }
            }
            $emailsCCList = array_values(array_unique($emailsCCList));
            if (count($emailsCCList) > 10) {
                $emailsCCList = array_slice($emailsCCList, 0, 10);
            }
        }
        $emailsCCStored = $emailsCCList ? implode(',', $emailsCCList) : null;

        $sql = "INSERT INTO chamados
                (usuario_id, solicitante, email, tipo_solicitacao, ticket_type_id, ticket_motive_id,
                 status, urgencia, motivo, quem, assunto, descricao, anexo,
                 is_confidential, confidential_created_by, confidential_created_at,
                 data_criacao, prioridade, emails_cc)
                VALUES
                (:usuario_id, :solicitante, :email, :tipo_solicitacao, :ticket_type_id, :ticket_motive_id,
                 :status, :urgencia, :motivo, :quem, :assunto, :descricao, :anexo,
                 :is_confidential, :confidential_created_by, :confidential_created_at,
                 NOW(), :prioridade, :emails_cc)";
        $stmt = $conn->prepare($sql);
        $resultado = $stmt->execute([
            ':usuario_id'      => $usuario_id,
            ':solicitante'     => $solicitante,
            ':email'           => $email,
            ':tipo_solicitacao'=> $tipo_solicitacao,
            ':ticket_type_id'  => $tipo_id,
            ':ticket_motive_id'=> $motivo_id,
            ':status'          => $status,
            ':urgencia'        => $urgencia,
            ':motivo'          => $motivo,
            ':quem'            => $quem,
            ':assunto'         => $assunto,
            ':descricao'       => $descricao,
            ':anexo'           => $anexo,
            ':is_confidential' => $isConfidential,
            ':confidential_created_by' => $isConfidential ? $usuario_id : null,
            ':confidential_created_at' => $isConfidential ? date('Y-m-d H:i:s') : null,
            ':prioridade'      => $prioridade,
            ':emails_cc'       => $emailsCCStored
        ]);

        if (!$resultado) {
            throw new Exception("Falha ao inserir chamado");
        }

        $novo_id = (int)$conn->lastInsertId();

        if ($dynamicFormsOpenTicketEnabled && $dynamicFormId > 0) {
            saveDynamicFormAnswers($conn, $novo_id, $dynamicFormId, $dynamicAnswers, (int)$tipo_id, (int)$motivo_id);
            if ($feriasTxtDirectInsert && $feriasTxtRows) {
                dynamicInsertImportedGridRows($conn, $novo_id, $dynamicFormId, $feriasTxtRows, null);
            }
        }

        // =========================
        // CRIAR NOTIFICAÇÕES
        // =========================
        try {
            $sqlNotify = "
                INSERT INTO notifications (
                    user_id,
                    ticket_id,
                    title,
                    message,
                    type,
                    status,
                    is_read,
                    created_at
                ) VALUES (
                    :user_id,
                    :ticket_id,
                    :title,
                    :message,
                    :type,
                    :status,
                    0,
                    NOW()
                )
            ";

            $stmtNotify = $conn->prepare($sqlNotify);

            // 1) Notificação para o usuário que abriu
            if (!empty($usuario_id)) {
                $stmtNotify->execute([
                    ':user_id'   => (int)$usuario_id,
                    ':ticket_id' => $novo_id,
                    ':title'     => 'Chamado criado com sucesso',
                    ':message'   => 'Seu chamado "' . $motivo . '" foi criado com sucesso e está aguardando atendimento.',
                    ':type'      => 'ticket',
                    ':status'    => 'nova'
                ]);
            }

            // 2) Notificações para admins ativos
            $stmtAdmins = $conn->prepare("
                SELECT id
                FROM usuarios
                WHERE ativo = 1
                  AND LOWER(COALESCE(nivel, '')) IN ('admin', 'desenvolvedor', 'developer', 'dev')
            ");
            $stmtAdmins->execute();
            $admins = $stmtAdmins->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($admins)) {
                foreach ($admins as $admin) {
                    $adminId = (int)$admin['id'];

                    $stmtNotify->execute([
                        ':user_id'   => $adminId,
                        ':ticket_id' => $novo_id,
                        ':title'     => 'Novo chamado aberto',
                        ':message'   => 'O usuário ' . $solicitante . ' abriu o chamado "' . $motivo . '".',
                        ':type'      => 'ticket',
                        ':status'    => 'nova'
                    ]);
                }
            }
        } catch (Throwable $e) {
            error_log("Erro ao criar notificações de chamado: " . $e->getMessage());
        }

        $conn->commit();

        TicketHistory::record($conn, $novo_id, TicketHistory::ACTION_CREATION, $solicitante, (int)$usuario_id, null, $tipo_solicitacao . ' — ' . $motivo);

        $ticketFlashMessage = "Chamado criado com sucesso!";
        $ticketFlashType = "success";

        // ─── Variáveis comuns para templates de e-mail de abertura ───
        require_once __DIR__ . '/includes/classes/SystemMailer.php';
        $emailLinkBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://')
                       . ($_SERVER['HTTP_HOST'] ?? 'localhost') . app_base_path() . '/chamados.php?ver=' . $novo_id;
        $primaryColor = '#2f86d3';

        // ─── (C) Abertura: notifica usuário + suporte via helper centralizado ───
        // Respeita toggles email_send_opening_{user,support} e registra em EmailLog.
        try {
            require_once __DIR__ . '/includes/helpers/email_opening.php';
            email_dispatch_opening($conn, (int)$novo_id);
        } catch (Throwable $eOp) {
            error_log('[openticket] email_dispatch_opening falhou para #' . $novo_id . ': ' . $eOp->getMessage());
        }

        // ─── Enviar cópia da abertura para e-mails extras (se informados) ───
        if (!empty($emailsCCList)) {
            try {
                $ccSubject = 'Chamado #' . $novo_id . ' aberto — ' . $assunto;
                $ccLink    = $emailLinkBase;
                $ccHtml = '<div style="font-family:Arial,sans-serif;background:#f4f6f8;padding:20px;">'
                  . '<table width="100%" cellpadding="0" cellspacing="0" style="max-width:680px;margin:auto;background:#fff;border-radius:8px;overflow:hidden;border:1px solid #e0e0e0;">'
                  . '<tr><td style="background:' . $primaryColor . ';color:#fff;padding:20px;text-align:center;">'
                  . '<h2 style="margin:0;">Novo Chamado Aberto</h2>'
                  . '<p style="margin:6px 0 0;">Chamado #' . $novo_id . '</p></td></tr>'
                  . '<tr><td style="padding:20px;font-size:14px;color:#333;">'
                  . '<p>Você está recebendo esta mensagem porque foi indicado como destinatário de cópia para acompanhar este chamado.</p>'
                  . '<table width="100%" style="font-size:14px;margin-top:12px;">'
                  . '<tr><td><strong>Solicitante:</strong> ' . htmlspecialchars($solicitante, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td><strong>E-mail:</strong> ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td><strong>Assunto:</strong> ' . htmlspecialchars($assunto, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td><strong>Motivo:</strong> ' . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td><strong>Urgência:</strong> ' . htmlspecialchars($urgencia, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td><strong>Aberto em:</strong> ' . date('d/m/Y H:i') . '</td></tr>'
                  . '</table>'
                  . '<h3 style="border-bottom:2px solid #eee;padding-bottom:5px;margin-top:18px;">Descrição</h3>'
                  . '<div style="background:#f9f9f9;padding:14px;border-radius:6px;line-height:1.5;">'
                  . nl2br(htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8'))
                  . '</div>'
                  . '<p style="margin-top:20px;text-align:center;">'
                  . '<a href="' . htmlspecialchars($ccLink, ENT_QUOTES, 'UTF-8') . '" '
                  . 'style="background:' . $primaryColor . ';color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;font-weight:600;">Acompanhar chamado</a>'
                  . '</p></td></tr>'
                  . '<tr><td style="background:#f8fafc;padding:14px;text-align:center;font-size:12px;color:#94a3b8;">'
                  . 'Esta mensagem foi enviada automaticamente porque seu e-mail foi adicionado como cópia na abertura do chamado.'
                  . '</td></tr></table></div>';

                foreach ($emailsCCList as $ccEmail) {
                    try {
                        SystemMailer::send([$ccEmail], $ccSubject, $ccHtml, '', [], $conn);
                    } catch (Throwable $eMail) {
                        error_log('[openticket] Falha ao enviar CC para ' . $ccEmail . ': ' . $eMail->getMessage());
                    }
                }
            } catch (Throwable $eOuter) {
                error_log('[openticket] Falha ao enviar emails_cc: ' . $eOuter->getMessage());
            }
        }

        // Fluxo direto: gerar token e redirecionar para senha_chamado.php sem enviar e-mail
        $passwordFlowDirect = (trim($_POST['password_flow'] ?? '') === 'direct');
        if ($passwordFlowDirect && $usuario_id && automationTicketShouldTriggerPasswordReset($tipo_solicitacao, $motivo, $quem)) {
            try {
                $directResult = ticket_password_reset_create_direct($conn, $novo_id, (int)$usuario_id, $motivo);
                if (!empty($directResult['success'])) {
                    audit_log($conn, 'ticket_create', 'ticket', $novo_id, 'Chamado criado pelo usuário: ' . $assunto, ['motivo' => $motivo, 'urgencia' => $urgencia, 'tipo' => $tipo_solicitacao]);
                    header('Location: ' . $directResult['link']);
                    exit;
                }
            } catch (Throwable $e) {
                error_log('[openticket] Falha ao gerar token direto de senha: ' . $e->getMessage());
            }
        }

        if ($usuario_id) {
            try {
                $emailCorporativo = filter_var($emailCorporativoAtual, FILTER_VALIDATE_EMAIL) ? $emailCorporativoAtual : '';
                if (!filter_var($emailCorporativo, FILTER_VALIDATE_EMAIL) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $emailCorporativo = $email;
                }

                $emailParticularPermitido = strtoupper($concordaEmailParticularAtual) === 'SIM'
                    && filter_var($emailParticularAtual, FILTER_VALIDATE_EMAIL);
                $emailSenha = $emailCorporativo;
                $destinoEfetivo = 'corporativo';

                if ($passwordEmailDestino === 'particular' && $emailParticularPermitido) {
                    $emailSenha = $emailParticularAtual;
                    $destinoEfetivo = 'particular';
                }

                if ($usuario_id && filter_var($emailSenha, FILTER_VALIDATE_EMAIL)) {
                    $deliveryMode = $passwordEmailAccess === 'nao' ? 'glpi' : 'email';
                    $automationResult = AutomationEngine::processPasswordResetTicket($conn, array(
                        'ticket_id' => $novo_id,
                        'user_id' => (int)$usuario_id,
                        'user_name' => $solicitante,
                        'user_email' => $emailSenha,
                        'user_login' => $userLogin,
                        'ticket_type' => $tipo_solicitacao,
                        'motive' => $motivo,
                        'subject' => $assunto,
                        'description' => $descricao,
                        'delivery_mode' => $deliveryMode,
                    ));

                    if (!empty($automationResult['success'])) {
                        if ($deliveryMode === 'glpi') {
                            $resetUrl = trim((string)($automationResult['reset_url'] ?? ''));
                            $ticketFlashMessage = "Chamado criado com sucesso! O link seguro de senha foi gerado pelo GLPI.";
                            if ($resetUrl !== '') {
                                $_SESSION['password_reset_link'] = $resetUrl;
                            }
                        } else {
                            $ticketFlashMessage = "Chamado criado com sucesso! A automação de senha foi acionada para o e-mail " . $destinoEfetivo . ".";
                        }
                        if ($passwordEmailDestino === 'particular' && !$emailParticularPermitido) {
                            automationTicketAddHistory($conn, $novo_id, 'O envio para e-mail particular foi solicitado, mas não havia e-mail particular válido/autorizado. A automação usou o e-mail corporativo.');
                        }
                        audit_log($conn, 'password_automation_triggered', 'ticket', $novo_id, 'Automação de senha acionada via FastAPI.', [
                            'ad_target' => $automationResult['ad_target'] ?? '',
                            'email_destino' => $destinoEfetivo,
                            'delivery_mode' => $deliveryMode,
                        ]);
                        $_SESSION['flash_message'] = $ticketFlashMessage;
                        $_SESSION['flash_type'] = $ticketFlashType;
                        $redirectAfter = ($_POST['redirect_after'] ?? '') === 'v2' ? 'chamados_v2/index.php' : 'home.php';
                        audit_log($conn, 'ticket_create', 'ticket', $novo_id, 'Chamado criado pelo usuário: ' . $assunto, ['motivo' => $motivo, 'urgencia' => $urgencia, 'tipo' => $tipo_solicitacao, 'sigiloso' => (bool)$isConfidential]);
                        header("Location: " . $redirectAfter);
                        exit;
                    }

                    if (empty($automationResult['skipped'])) {
                        $automationMessage = trim((string)($automationResult['message'] ?? ''));
                        error_log('Falha ao acionar automação de senha do chamado #' . $novo_id . ': ' . $automationMessage);
                        $ticketFlashMessage = "Chamado criado com sucesso, mas a automação de senha não conseguiu acionar a API Linux.";
                        $ticketFlashType = "warning";
                    } else {
                        // Regra não compatível ou automação desativada: chamado comum segue sem ruído.
                    }

                    if ($passwordEmailDestino === 'particular' && !$emailParticularPermitido) {
                        automationTicketAddHistory($conn, $novo_id, 'O envio para e-mail particular foi solicitado, mas não havia e-mail particular válido/autorizado. O link será enviado ao e-mail corporativo pela automação.');
                    }
                } else {
                    $destinoSolicitado = $passwordEmailDestino === 'particular' ? 'particular' : 'corporativo';
                    if (automationTicketShouldTriggerPasswordReset($tipo_solicitacao, $motivo, $quem)) {
                        automationTicketAddHistory($conn, $novo_id, 'O chamado exige definição de senha, mas não foi possível localizar um e-mail ' . $destinoSolicitado . ' válido/autorizado do solicitante.');
                        $ticketFlashMessage = "Chamado criado com sucesso, mas não foi localizado um e-mail " . $destinoSolicitado . " válido/autorizado para envio do link seguro.";
                        $ticketFlashType = "warning";
                    }
                }
            } catch (Throwable $e) {
                error_log('Erro no fluxo de senha do chamado #' . $novo_id . ': ' . $e->getMessage());
                try {
                    automationTicketAddHistory($conn, $novo_id, 'Não foi possível acionar automaticamente a automação de senha. Acione o suporte.');
                } catch (Throwable $historyError) {
                    error_log('Erro ao registrar falha do fluxo de senha: ' . $historyError->getMessage());
                }
                $ticketFlashMessage = "Chamado criado com sucesso, mas houve falha ao acionar a automação de senha.";
                $ticketFlashType = "warning";
            }
        }

        audit_log($conn, 'ticket_create', 'ticket', $novo_id, 'Chamado criado pelo usuário: ' . $assunto, ['motivo' => $motivo, 'urgencia' => $urgencia, 'tipo' => $tipo_solicitacao, 'sigiloso' => (bool)$isConfidential]);

        $_SESSION['flash_message'] = $ticketFlashMessage;
        $_SESSION['flash_type'] = $ticketFlashType;
        $redirectAfter = ($_POST['redirect_after'] ?? '') === 'v2' ? 'chamados_v2/index.php' : 'home.php';
        header("Location: " . $redirectAfter);
        exit;

    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $incidentId = 'OT-' . date('YmdHis');
        error_log("[$incidentId] Erro PDO ao abrir chamado: " . $e->getMessage());
        $_SESSION['flash_message'] = "Erro ao abrir chamado. Código de diagnóstico: $incidentId";
        $_SESSION['flash_type'] = "error";
        header("Location: openticket.php");
        exit;
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $incidentId = 'OT-' . date('YmdHis');
        error_log("[$incidentId] Erro geral ao abrir chamado: " . $e->getMessage());
        $_SESSION['flash_message'] = $e->getMessage();
        $_SESSION['flash_type'] = "error";
        header("Location: openticket.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Abrir Chamado - GLPI</title>
    
    <link rel="stylesheet" href="includes/css/fonts-local.css">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    
    <style>
        .alert {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            font-weight: 500;
            z-index: 9999;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            animation: slideIn 0.3s ease;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
		
		.kb-overlay {
			position: fixed;
			inset: 0;
			background: rgba(15, 23, 42, 0.45);
			z-index: 9998;
			opacity: 0;
			visibility: hidden;
			transition: all .25s ease;
		}

		.kb-overlay.active {
			opacity: 1;
			visibility: visible;
		}

		.kb-drawer {
			position: fixed;
			top: 0;
			right: min(-95vw, -820px);
			width: min(820px, 95vw);
			max-width: 95vw;
			min-width: min(420px, 92vw);
			height: 100vh;
			background: #fff;
			z-index: 9999;
			box-shadow:
				-8px 0 30px rgba(0,0,0,.12);
			transition: right .28s ease;
			display: flex;
			flex-direction: column;
		}

		.kb-drawer.is-resizing {
			transition: none;
			user-select: none;
		}

		.kb-drawer.active {
			right: 0;
		}

		.kb-drawer-resizer {
			position: absolute;
			top: 0;
			left: -8px;
			width: 14px;
			height: 100%;
			cursor: ew-resize;
			z-index: 2;
			display: flex;
			align-items: center;
			justify-content: center;
		}

		.kb-drawer-resizer::before {
			content: "";
			width: 4px;
			height: 74px;
			border-radius: 999px;
			background: rgba(var(--custom-primary-rgb, 47, 134, 211), .35);
			box-shadow: 0 0 0 4px rgba(var(--custom-primary-rgb, 47, 134, 211), .08);
			opacity: .7;
			transition: opacity .2s ease, background .2s ease;
		}

		.kb-drawer-resizer:hover::before,
		.kb-drawer.is-resizing .kb-drawer-resizer::before {
			opacity: 1;
			background: rgba(var(--custom-primary-rgb, 47, 134, 211), .75);
		}

		.kb-drawer-header {
			height: 72px;
			padding: 0 24px;
			border-bottom: 1px solid #e5e7eb;
			display: flex;
			align-items: center;
			justify-content: space-between;
			background: #fff;
		}

		.kb-drawer-title {
			display: flex;
			align-items: center;
			gap: 10px;
			font-size: 18px;
			color: #111827;
		}

		.kb-drawer-tools {
			display: flex;
			align-items: center;
			gap: 8px;
		}

		.kb-resize-hint {
			color: #64748b;
			font-size: 12px;
			font-weight: 700;
		}

		#kbCloseDrawer {
			width: 42px;
			height: 42px;
			border: 0;
			border-radius: 10px;
			cursor: pointer;
			background: #f3f4f6;
			font-size: 18px;
			transition: .2s;
		}

		#kbCloseDrawer:hover {
			background: #e5e7eb;
		}

		.kb-drawer-content {
			flex: 1;
			overflow-y: auto;
			padding: 28px;
		}

		.kb-loading {
			color: #6b7280;
			font-size: 15px;
		}		

		@media (max-width: 720px) {
			.kb-drawer {
				width: 100vw !important;
				max-width: 100vw;
				min-width: 100vw;
			}

			.kb-drawer-resizer,
			.kb-resize-hint {
				display: none;
			}
		}
		
		
    </style>
    <script src="includes/debug_console.php?page=openticket.php&v=20260509_debug"></script>
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <script>
        (function() {
            var temaSalvo = 'light';
            var acessibilidadeSalva = '';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            try { acessibilidadeSalva = localStorage.getItem('glpi-a11y-mode') || ''; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
            document.documentElement.setAttribute('data-a11y', acessibilidadeSalva);
        })();
    </script>
<script src="includes/js/toast.js" defer></script>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">
    <?php if (isset($_SESSION['flash_message'])):
        $flashMessage = $_SESSION['flash_message'];
        $flashType    = $_SESSION['flash_type'] ?? 'success';
        $flashLink    = !empty($_SESSION['password_reset_link']) ? $_SESSION['password_reset_link'] : null;
        $hasPasswordResetLink = $flashLink !== null;
        unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['password_reset_link']);
    ?>
        <?php if ($hasPasswordResetLink): ?>
        <!-- Flash com link de senha: mantém visível porque o usuário precisa clicar -->
        <div class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES) ?>" id="flash-message">
            <?= htmlspecialchars($flashMessage) ?>
            <a class="password-reset-flash-link" href="<?= htmlspecialchars($flashLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                Abrir alteração de senha
            </a>
        </div>
        <?php else: ?>
        <!-- Toast centralizado padronizado (cor do tema do usuário) -->
        <script>
            (function () {
                var msg  = <?= json_encode($flashMessage, JSON_UNESCAPED_UNICODE) ?>;
                var type = <?= json_encode($flashType,    JSON_UNESCAPED_UNICODE) ?>;
                function fire() {
                    if (typeof window.showToast === 'function') {
                        window.showToast(msg, type);
                    } else {
                        setTimeout(fire, 50);
                    }
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', fire);
                } else {
                    fire();
                }
            })();
        </script>
        <?php endif; ?>
        <?php if (false): ?>
        <script>
            setTimeout(function() {
                const flash = document.getElementById('flash-message');
                if (flash) flash.style.display = 'none';
            }, 5000);
        </script>
        <?php endif; ?>
    <?php endif; ?>

    <?php require_once 'includes/components/sidebar.php'; ?>
    
    <main>
        <div class="page-header">
            <div class="page-header-content">
                <h1>Nova Solicitação</h1>
                <p>Abra um novo chamado de atendimento</p>
            </div>
            <div class="page-header-actions">
                <a href="home.php" class="btn-back">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
                <a href="chamados_v2/abrir.php" class="btn-back" style="background:rgba(255,255,255,0.15);margin-left:8px;" title="Versão experimental">
                    <span class="material-icons">science</span>
                    V2
                </a>
            </div>
        </div>

        <div class="etapas">
            <div class="etapa active" id="etapa1">
                <span class="etapa-numero">1</span>
                <span class="etapa-label">Tipo da Solicitação</span>
            </div>
            <div class="etapa" id="etapa2">
                <span class="etapa-numero">2</span>
                <span class="etapa-label" id="etapa2-label">Informações da Solicitação</span>
            </div>
            <div class="etapa" id="etapa3">
                <span class="etapa-numero">3</span>
                <span class="etapa-label">Detalhes da Solicitação</span>
            </div>
        </div>

        <div id="texto-etapa1" class="etapa-texto">
            <b>Selecione o tipo de produto em que você deseja atendimento</b>
        </div>

        <div id="texto-etapa2" class="etapa-texto" style="display: none;">
            <b>Preencha as informações da solicitação:</b>
        </div>

        <div id="texto-etapa3" class="etapa-texto" style="display: none;">
            <b>Descreva agora, detalhadamente o ocorrido:</b>
        </div>

        <div id="etapa-1">
            <div class="produtos">
                <div class="produtos-grid">
                    <?php if (!empty($tipos)): ?>
                        <?php foreach ($tipos as $t): ?>
                            <div
                                class="produto-card"
                                data-tipo-id="<?= (int)$t['id'] ?>"
                                data-tipo-nome="<?= htmlspecialchars($t['name']) ?>"
                                data-tipo-especial="<?= htmlspecialchars($t['form_type'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            >
                                <div 
                                    class="motivos-info-wrap"
                                    onclick="event.stopPropagation(); return false;"
                                    onmousedown="event.stopPropagation();"
                                    onmouseup="event.stopPropagation();"
                                    onpointerdown="event.stopPropagation();"
                                >
                                    <span class="motivos-info-btn">!</span>

                                    <div class="motivos-tooltip">
                                        <strong>Motivos disponíveis</strong>

                                        <?php if (!empty($t['motivos'])): ?>
                                            <ul>
                                                <?php foreach ($t['motivos'] as $motivoItem): ?>
                                                    <li><?= htmlspecialchars($motivoItem) ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <div>Nenhum motivo cadastrado.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <span 
                                    class="material-symbols-outlined icon-large"
                                    style="color: <?= htmlspecialchars($t['color'] ?? '#6c757d') ?>;"
                                >
                                    <?= htmlspecialchars($t['icon'] ?? 'help') ?>
                                </span>

                                <div class="produto-label">
                                    <?= htmlspecialchars($t['name']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="padding:12px; color:#b00; font-weight:600;">
                            Nenhum tipo cadastrado (ou tabela ticket_types ainda não existe).
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="etapa-2" style="display:none;">
            <div id="ticket-step2-summary" class="ticket-step-summary" hidden>
                <span class="material-symbols-outlined" aria-hidden="true">category</span>
                <strong>Tipo selecionado</strong>
                <span data-summary-type>--</span>
            </div>

            <div class="form-row">
                <label for="motivo">Motivo:</label>
                <select id="motivo" name="motivo" required>
                    <option value="">Selecione um motivo</option>
                </select>
            </div>
            
            <div class="form-row">
                <label for="quem">Quem solicitou:</label>
                <select id="quem" name="quem" required>
                    <option value="">Selecione</option>
                    <option value="eu">Para mim</option>
                    <option value="terceiros">Para terceiros</option>
                </select>
            </div>

            <div class="form-row password-email-row" id="password-email-access-row" style="display:none;">
                <label>Você está com acesso ao e-mail?</label>
                <p class="form-help">
                    Se não estiver, o GLPI exibirá o link seguro na tela após criar o chamado.
                </p>
                <div class="password-email-options">
                    <label class="password-email-option">
                        <input type="radio" name="password_email_access_ui" value="sim" checked>
                        <span>
                            <strong>Sim, tenho acesso</strong>
                            <small>Enviar o link seguro por e-mail.</small>
                        </span>
                    </label>
                    <label class="password-email-option">
                        <input type="radio" name="password_email_access_ui" value="nao">
                        <span>
                            <strong>Não tenho acesso</strong>
                            <small>Mostrar o link seguro pelo próprio GLPI.</small>
                        </span>
                    </label>
                </div>
            </div>

            <div class="form-row password-email-row" id="password-email-row" style="display:none;">
                <label>Onde deseja receber o link seguro para informar a senha?</label>
                <p class="form-help">
                    Esta informação não será gravada no chamado. Ela será usada apenas para enviar o e-mail do link seguro.
                </p>
                <div class="password-email-options">
                    <label class="password-email-option">
                        <input type="radio" name="password_email_destino_ui" value="corporativo" checked>
                        <span>
                            <strong>E-mail corporativo</strong>
                            <small>
                                <?php if (filter_var($userEmail ?? '', FILTER_VALIDATE_EMAIL)): ?>
                                    <?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>
                                <?php else: ?>
                                    Não cadastrado no perfil
                                <?php endif; ?>
                            </small>
                        </span>
                    </label>
                    <label class="password-email-option <?= (empty($userEmailParticular) || strtoupper((string)$userConcordaEmailParticular) !== 'SIM') ? 'is-disabled' : '' ?>">
                        <input
                            type="radio"
                            name="password_email_destino_ui"
                            value="particular"
                            <?= (empty($userEmailParticular) || strtoupper((string)$userConcordaEmailParticular) !== 'SIM') ? 'disabled' : '' ?>
                        >
                        <span>
                            <strong>E-mail particular</strong>
                            <small>
                                <?php if (!empty($userEmailParticular) && strtoupper((string)$userConcordaEmailParticular) === 'SIM'): ?>
                                    <?= htmlspecialchars($userEmailParticular, ENT_QUOTES, 'UTF-8') ?>
                                <?php else: ?>
                                    Não cadastrado ou não autorizado no perfil
                                <?php endif; ?>
                            </small>
                        </span>
                    </label>
                </div>
            </div>
            
            <div class="form-row">
                <label for="urgencia">Urgência:</label>
                <select id="urgencia" name="urgencia" required>
                    <option value="">Selecione</option>
                    <option value="baixa">Baixa</option>
                    <option value="media">Média</option>
                    <option value="alta">Alta</option>
                </select>
            </div>
        </div>

        <div id="etapa-3" style="display:none;">
            <div id="ticket-step3-summary" class="ticket-step-summary ticket-step-summary-inline" hidden>
                <span class="material-symbols-outlined" aria-hidden="true">fact_check</span>
                <strong>Resumo</strong>
                <span data-summary-text>--</span>
            </div>

			<!-- SUGESTÕES KB -->
			<div id="kbSugestoes" class="kb-sugestoes-container">
				<div class="kb-openticket-panel">
					<button type="button" class="kb-openticket-button is-disabled" disabled>
						<span class="material-symbols-outlined">school</span>
						<span>Gestão do Conhecimento</span>
						<strong>0</strong>
					</button>
					<div class="kb-openticket-hint">
						Os artigos relacionados serão verificados ao carregar esta etapa.
					</div>
				</div>
			</div>

            <!-- Slot do formulário dinâmico (fora do form — respostas capturadas via dynamic_form_answers JSON) -->
            <div id="dynamicFormIntegrationSlot" class="dynamic-form-integration-slot" data-enabled="0" hidden>
                <div class="dynamic-form-integration-card">
                    <span class="material-symbols-outlined">dynamic_form</span>
                    <div>
                        <strong>Formulário dinâmico preparado</strong>
                        <p>Integração disponível para ativação futura, sem alterar a abertura atual.</p>
                    </div>
                </div>
            </div>

            <form id="form-etapa3" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="tipo_solicitacao" id="tipo_solicitacao_hidden">
                <input type="hidden" name="status" value="ABERTO">
                <input type="hidden" name="email" value="<?= htmlspecialchars($userEmail ?? '', ENT_QUOTES, 'UTF-8') ?>" id="hidden_email">
                <input type="hidden" name="password_email_access" id="password_email_access" value="sim">
                <input type="hidden" name="password_email_destino" id="password_email_destino" value="corporativo">
                <input type="hidden" name="motivo" id="hidden_motivo">
                <input type="hidden" name="quem" id="hidden_quem">
                <input type="hidden" name="urgencia" id="hidden_urgencia">
                <input type="hidden" name="dynamic_form_id" id="dynamic_form_id" value="">
                <input type="hidden" name="dynamic_form_answers" id="dynamic_form_answers" value="[]">
                <input type="hidden" name="password_flow" id="password_flow" value="">
                <input type="hidden" name="emails_cc" id="emails-cc-hidden" value="">

                <?php if ($canOpenConfidentialTicket): ?>
                    <label class="confidential-ticket-toggle" for="is_confidential" title="Marcar chamado como sigiloso">
                        <input type="checkbox" id="is_confidential" name="is_confidential" value="1">
                        <span class="confidential-ticket-icon material-symbols-outlined" aria-hidden="true">lock</span>
                        <span class="confidential-ticket-copy">Chamado sigiloso</span>
                    </label>
                <?php endif; ?>

                <div class="form-row" id="standard-subject-row">
                    <label for="assunto">Assunto:</label>
                    <input type="text" id="assunto" name="assunto" required maxlength="255">
                </div>

                <div class="form-row" id="standard-description-row">
                    <label for="descricao">Descrição detalhada:</label>
                    <div id="aberturaChips" class="abertura-chips" style="display:none;flex-wrap:wrap;gap:8px;margin-bottom:8px;"></div>
                    <textarea id="descricao" name="descricao" rows="5" required></textarea>
                </div>

                <div class="form-row" id="standard-attachment-row">
                    <label for="anexo">Anexo (opcional, TXT de férias, PDF ou imagem até 10MB):</label>
                    <label class="upload-dropzone" for="anexo" data-dropzone="anexo" tabindex="0">
                        <span class="material-symbols-outlined">upload_file</span>
                        <strong>Arraste e solte o arquivo aqui</strong>
                        <small>ou toque para selecionar TXT de férias, PDF, JPG, PNG, BMP ou WEBP</small>
                        <input type="file" id="anexo" name="anexo" accept=".pdf,.jpg,.jpeg,.png,.bmp,.webp,application/pdf,image/jpeg,image/png,image/bmp,image/webp">
                        <em id="anexo-file-name">Nenhum arquivo selecionado</em>
                    </label>
                </div>
            </form>
        </div>

        <!-- ============================================================ -->
        <!-- ETAPA 2B: Dados do Usuário Novo -->
        <!-- ============================================================ -->
        <div id="etapa-2b" style="display:none;">

            <!-- Dados principais -->
            <div class="form-section">
                <div class="form-section-title">
                    <span class="material-symbols-outlined">person</span>
                    Dados principais
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="nu-nome">Nome completo <span class="nu-req">*</span></label>
                        <div class="input-container" id="nu-nome-wrap">
                            <span class="material-symbols-outlined input-icon">badge</span>
                            <input type="text" id="nu-nome" placeholder="Nome completo" autocomplete="off">
                        </div>
                        <div class="nu-field-error" id="nu-nome-err"></div>
                    </div>
                    <div class="form-field">
                        <label for="nu-cargo">Cargo <span class="nu-req">*</span></label>
                        <div class="input-container" id="nu-cargo-wrap">
                            <span class="material-symbols-outlined input-icon">work</span>
                            <input type="text" id="nu-cargo" placeholder="Cargo ou função">
                        </div>
                        <div class="nu-field-error" id="nu-cargo-err"></div>
                    </div>
                    <div class="form-field">
                        <label for="nu-cpf">CPF <span class="nu-req">*</span></label>
                        <div class="input-container" id="nu-cpf-wrap">
                            <span class="material-symbols-outlined input-icon">fingerprint</span>
                            <input type="text" id="nu-cpf" placeholder="000.000.000-00" maxlength="14" inputmode="numeric">
                        </div>
                        <div class="nu-field-error" id="nu-cpf-err"></div>
                    </div>
                    <div class="form-field">
                        <label for="nu-matricula">Matrícula</label>
                        <div class="input-container">
                            <span class="material-symbols-outlined input-icon">tag</span>
                            <input type="text" id="nu-matricula" placeholder="Número de matrícula">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contato -->
            <div class="form-section">
                <div class="form-section-title">
                    <span class="material-symbols-outlined">alternate_email</span>
                    Contato e consentimentos
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="nu-email">E-mail pessoal</label>
                        <div class="input-container">
                            <span class="material-symbols-outlined input-icon">mail</span>
                            <input type="email" id="nu-email" placeholder="email@exemplo.com">
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="nu-telefone">Telefone pessoal</label>
                        <div class="input-container">
                            <span class="material-symbols-outlined input-icon">phone</span>
                            <input type="tel" id="nu-telefone" placeholder="(31) 99999-9999" maxlength="15" inputmode="numeric">
                        </div>
                    </div>
                </div>
                <div class="consent-grid">
                    <div class="consent-card">
                        <span class="material-symbols-outlined">mark_email_read</span>
                        <span>
                            <strong>Envio para e-mail pessoal</strong>
                            <small>Autoriza contato fora do e-mail institucional.</small>
                        </span>
                        <select id="nu-concorda-email">
                            <option value="nao">Não</option>
                            <option value="sim">Sim</option>
                        </select>
                    </div>
                    <div class="consent-card">
                        <span class="material-symbols-outlined">phone_in_talk</span>
                        <span>
                            <strong>Envio para telefone pessoal</strong>
                            <small>Autoriza contato por telefone informado.</small>
                        </span>
                        <select id="nu-concorda-tel">
                            <option value="nao">Não</option>
                            <option value="sim">Sim</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Perfil interno -->
            <div class="form-section">
                <div class="form-section-title">
                    <span class="material-symbols-outlined">corporate_fare</span>
                    Perfil interno
                </div>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="nu-setor">Setor / Gerência <span class="nu-req">*</span></label>
                        <div class="input-container" id="nu-setor-wrap">
                            <span class="material-symbols-outlined input-icon">apartment</span>
                            <input type="text" id="nu-setor" placeholder="Setor ou gerência">
                        </div>
                        <div class="nu-field-error" id="nu-setor-err"></div>
                    </div>
                    <div class="form-field">
                        <label for="nu-tipo-func">Tipo de funcionário <span class="nu-req">*</span></label>
                        <div class="input-container">
                            <span class="material-symbols-outlined input-icon">badge</span>
                            <select id="nu-tipo-func">
                                <option value="">Selecione...</option>
                                <option value="empregado">Empregado</option>
                                <option value="estagiario">Estagiário</option>
                                <option value="terceirizado">Terceirizado</option>
                                <option value="temporario">Temporário</option>
                            </select>
                        </div>
                        <div class="nu-field-error" id="nu-tipo-func-err"></div>
                    </div>
                    <div class="form-field">
                        <label>Trabalhou na CAMG? <span class="nu-req">*</span></label>
                        <div class="nu-radio-group">
                            <label class="nu-radio"><input type="radio" name="nu_camg_r" value="1"> Sim</label>
                            <label class="nu-radio"><input type="radio" name="nu_camg_r" value="0"> Não</label>
                        </div>
                        <div class="nu-field-error" id="nu-camg-err"></div>
                    </div>
                    <div class="form-field" id="nu-camg-wrap" style="display:none;">
                        <label for="nu-usuario-camg">Usuário CAMG <span class="nu-req">*</span></label>
                        <div class="input-container" id="nu-usuario-camg-wrap">
                            <span class="material-symbols-outlined input-icon">manage_accounts</span>
                            <input type="text" id="nu-usuario-camg" placeholder="Login CAMG">
                        </div>
                        <div class="nu-field-error" id="nu-usuario-camg-err"></div>
                    </div>
                    <div class="form-field">
                        <label>Possui MASP? <span class="nu-req">*</span></label>
                        <div class="nu-radio-group">
                            <label class="nu-radio"><input type="radio" name="nu_masp_r" value="1"> Sim</label>
                            <label class="nu-radio"><input type="radio" name="nu_masp_r" value="0"> Não</label>
                        </div>
                        <div class="nu-field-error" id="nu-masp-err"></div>
                    </div>
                    <div class="form-field" id="nu-masp-wrap" style="display:none;">
                        <label for="nu-numero-masp">Número do MASP <span class="nu-req">*</span></label>
                        <div class="input-container" id="nu-numero-masp-wrap">
                            <span class="material-symbols-outlined input-icon">pin</span>
                            <input type="text" id="nu-numero-masp" placeholder="Número do MASP">
                        </div>
                        <div class="nu-field-error" id="nu-numero-masp-err"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- ETAPA 3B: Acessos + Termo + Envio -->
        <!-- ============================================================ -->
        <div id="etapa-3b" style="display:none;">
            <form id="form-novo-usuario" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="flow_type" value="novo_usuario">
                <input type="hidden" name="tipo_solicitacao" id="nu-tipo-hidden">
                <!-- etapa2b values carried over -->
                <input type="hidden" name="nu_nome" id="nu-nome-h">
                <input type="hidden" name="nu_cargo" id="nu-cargo-h">
                <input type="hidden" name="nu_cpf" id="nu-cpf-h">
                <input type="hidden" name="nu_matricula" id="nu-matricula-h">
                <input type="hidden" name="nu_email" id="nu-email-h">
                <input type="hidden" name="nu_telefone" id="nu-telefone-h">
                <input type="hidden" name="nu_trabalhou_camg" id="nu-trabalhou-camg-h" value="0">
                <input type="hidden" name="nu_usuario_camg" id="nu-usuario-camg-h">
                <input type="hidden" name="nu_setor" id="nu-setor-h">
                <input type="hidden" name="nu_tipo_funcionario" id="nu-tipo-func-h">
                <input type="hidden" name="nu_possui_masp" id="nu-possui-masp-h" value="0">
                <input type="hidden" name="nu_numero_masp" id="nu-numero-masp-h">
                <input type="hidden" name="nu_concorda_email" id="nu-concorda-email-h" value="nao">
                <input type="hidden" name="nu_concorda_tel" id="nu-concorda-tel-h" value="nao">

                <!-- Acessos -->
                <div class="nu-section">
                    <div class="nu-section-header">
                        <span class="material-symbols-outlined">vpn_key</span>
                        <strong>Acessos solicitados</strong>
                    </div>
                    <p class="nu-section-desc">Selecione todos os acessos necessários para este usuário.</p>
                    <div class="nu-acessos-list">
                        <?php if (!empty($acessos)): ?>
                            <?php foreach ($acessos as $ac): ?>
                                <div class="nu-acesso-item" id="nu-acesso-<?= (int)$ac['id'] ?>">
                                    <div class="nu-acesso-main">
                                        <label class="nu-checkbox">
                                            <input type="checkbox" name="acessos[]" value="<?= (int)$ac['id'] ?>" class="nu-acesso-check" data-exige="<?= (int)$ac['exige_perfil'] ?>">
                                            <span class="nu-acesso-nome"><?= htmlspecialchars($ac['nome']) ?></span>
                                        </label>
                                        <?php if (!$ac['exige_perfil']): ?>
                                            <small class="nu-acesso-hint">Acesso sem perfil específico.</small>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($ac['exige_perfil']): ?>
                                        <div class="nu-acesso-perfil" style="display:none;">
                                            <input type="text" name="perfil_<?= (int)$ac['id'] ?>" placeholder="Perfil solicitado" class="nu-perfil-input">
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="nu-empty">Nenhum acesso cadastrado ainda. O administrador deve cadastrar os acessos disponíveis.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Termo de uso -->
                <div class="nu-section nu-section--terms">
                    <div class="nu-section-header">
                        <span class="material-symbols-outlined">gavel</span>
                        <strong>Termo de Uso e Responsabilidade</strong>
                    </div>
                    <div class="nu-terms-wrap">
                        <div class="nu-terms-text" id="nu-terms-scroll">
                            <div class="nu-terms-doc-header">
                                <span class="material-symbols-outlined">description</span>
                                <span>COHAB-MINAS — Política de Uso de Sistemas e Recursos de TI</span>
                            </div>
                            <p class="nu-terms-intro">O usuário, abaixo assinado, se obriga a manter sigilo sobre os softwares ou dados pertencentes à COHAB-MINAS, bem como observar as diretrizes relacionadas nos itens 1 a 12 a seguir:</p>
                            <ol class="nu-terms-list">
                                <li>Respeitar a legislação pertinente à matéria de informática, bem como as regras da COHAB-MINAS quanto a assuntos de sistemas;</li>
                                <li>Utilizar a conta que lhe for atribuída de forma controlada e intransferível e manter secreta a respectiva senha — todas as ações efetuadas através desta conta são de responsabilidade do usuário:
                                    <ol type="a">
                                        <li>Manter a confidencialidade da senha de acesso, não a divulgando ou compartilhando com quaisquer outras partes, incluindo autoridades e lideranças;</li>
                                        <li>Evitar manter a senha anotada (em papel, arquivos ou dispositivos móveis), salvo em sistema de gerenciamento de senhas aprovado;</li>
                                        <li>Alterar a senha sempre que houver qualquer indicação de possível comprometimento do sistema ou da própria senha;</li>
                                        <li>Não utilizar a mesma informação de autenticação para finalidades profissionais e pessoais.</li>
                                    </ol>
                                </li>
                                <li>Não deixar o computador desbloqueado ao ausentar-se do local de trabalho;</li>
                                <li>Não trazer hardware ou software sem autorização e documentação de legalidade. Obrigatoriamente deverá ser feito teste com antivírus; a GTI deverá ser consultada antes da utilização;</li>
                                <li>Em toda manipulação de dados externos, efetuar testes com software antivírus;</li>
                                <li>É proibida a utilização de qualquer software de jogos ou que não apresente documentação exigida pela legislação em vigor nos equipamentos da COHAB-MINAS;</li>
                                <li>Os softwares e arquivos desenvolvidos pela COHAB-MINAS são de sua propriedade — é proibido divulgá-los a terceiros sem prévia autorização formal da diretoria;</li>
                                <li>Requerer autorização de saída junto ao Gerente da área para qualquer retirada de hardware, software, acessórios, mídias ou documentos. A GTI deverá ser informada para emissão do termo de responsabilidade;</li>
                                <li>Não repassar a terceiros, nem receber, softwares ou arquivos de dados sem interesse estrito da COHAB-MINAS;</li>
                                <li>Não usar os privilégios concedidos para acessar arquivos de outros usuários ou dados sem autorização prévia do responsável pela área;</li>
                                <li>Não copiar ou ceder a terceiros softwares adquiridos pela COHAB-MINAS — qualquer duplicação de software licenciado constitui violação de lei, sendo passível de punição criminal;</li>
                                <li>É proibida a utilização do acesso à internet para qualquer prática que constitua violação de lei, sujeitando o responsável às penalidades cabíveis.</li>
                            </ol>
                            <p class="nu-terms-closing">O usuário declara ter conhecimento das regras de utilização dos sistemas da COHAB-MINAS. Caso haja acesso a e-mail e internet, ambos serão monitorados pela GTI. As leis referentes a este termo estão disponíveis na Intranet ou na GTI.</p>
                        </div>
                        <div class="nu-terms-fade" id="nu-terms-fade"></div>
                    </div>

                    <div class="nu-accept-card" id="nu-accept-card">
                        <span class="material-symbols-outlined nu-accept-icon">task_alt</span>
                        <label class="nu-accept-label" for="nu_termo_aceito">
                            <input type="checkbox" name="nu_termo_aceito" id="nu_termo_aceito" value="1">
                            <span>Li e aceito os Termos de Uso e Responsabilidade, declarando ter ciência das regras de utilização dos sistemas e recursos de TI da COHAB-MINAS.</span>
                        </label>
                    </div>
                </div>
            </form>
        </div>

        <div class="etapa-actions direita">
            <button id="btn-voltar" class="btn-proximo btn-voltar" type="button">
                <span class="material-symbols-outlined" style="vertical-align:middle; transform:rotate(180deg);">arrow_forward</span>
                Voltar
            </button>
            <button id="btn-proximo" class="btn-proximo" type="button" disabled>
                Próximo <span class="material-symbols-outlined" style="vertical-align:middle;">arrow_forward</span>
            </button>
        </div>
    </main>

    <div id="kbOverlay" class="kb-overlay"></div>
    <div id="kbDrawer" class="kb-drawer">
        <div id="kbDrawerResizer" class="kb-drawer-resizer" title="Arraste para redimensionar"></div>
        <div class="kb-drawer-header">
            <div class="kb-drawer-title">
                <span class="material-symbols-outlined">article</span>
                <strong>Gestão do Conhecimento</strong>
            </div>
            <div class="kb-drawer-tools">
                <span class="kb-resize-hint">Arraste a borda para redimensionar</span>
                <button type="button" id="kbCloseDrawer">
                    &times;
                </button>
            </div>
        </div>
        <div id="kbDrawerContent" class="kb-drawer-content">
            <div class="kb-loading">
                Carregando artigo...
            </div>
        </div>
    </div>

	<script>
        window.userEmail = <?= json_encode($userEmail) ?>;
        window.userEmailParticular = <?= json_encode($userEmailParticular) ?>;
        window.userConcordaEmailParticular = <?= json_encode($userConcordaEmailParticular) ?>;
        window.DYNAMIC_FORMS_ENABLED = <?= $dynamicFormsOpenTicketEnabled ? 'true' : 'false' ?>;
    </script>
	<script src="includes/js/sugestoes_kb.js?v=<?= ver('includes/js/sugestoes_kb.js') ?>"></script>
    <?php perf_inject_poll_js($conn, 'openticket'); ?>
    <script>var OT_USER_NOME = <?= json_encode($userNome ?? 'Usuário') ?>;</script>
    <script src="includes/js/openticket.js?v=<?= ver('includes/js/openticket.js') ?>"></script>

    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>














