<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_start_session();
security_require_login_json();
security_rate_limit('dynform_' . (int)($_SESSION['user_id'] ?? 0), 30, 60);

function dynamic_public_table_exists(PDO $conn, $table)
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

function dynamic_public_empty_response($ready = false)
{
    security_json(array(
        'success' => true,
        'enabled' => false,
        'integration_ready' => $ready,
        'form' => null,
        'fields' => array(),
    ));
}

function dynamic_public_column_exists(PDO $conn, string $table, string $column): bool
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

function dynamic_public_user_group(PDO $conn): string
{
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return '';
    }

    $stmt = $conn->prepare("SELECT grupo FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute(array($userId));
    return (string)$stmt->fetchColumn();
}

function dynamic_public_user_level(PDO $conn): string
{
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return '';
    }

    $stmt = $conn->prepare("SELECT nivel FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute(array($userId));
    return (string)$stmt->fetchColumn();
}

function dynamic_public_user_identifiers(PDO $conn): array
{
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return array();
    }

    $stmt = $conn->prepare("SELECT id, usuario, email FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute(array($userId));
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: array();

    return array_filter(array_unique(array(
        strtolower(trim((string)($row['id'] ?? $userId))),
        strtolower(trim((string)($row['usuario'] ?? ''))),
        strtolower(trim((string)($row['email'] ?? ''))),
    )));
}

function dynamic_public_ticket_type_allowed(PDO $conn, int $ticketTypeId): bool
{
    if (!dynamic_public_column_exists($conn, 'ticket_types', 'visibility_mode')
        || !dynamic_public_column_exists($conn, 'ticket_types', 'visibility_groups')) {
        return true;
    }

    $hasVisibilityUsers = dynamic_public_column_exists($conn, 'ticket_types', 'visibility_users');
    $userSelect = $hasVisibilityUsers ? ', visibility_users' : '';
    $stmt = $conn->prepare("SELECT visibility_mode, visibility_groups $userSelect FROM ticket_types WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute(array($ticketTypeId));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return false;
    }

    $mode = (string)($row['visibility_mode'] ?? 'all');
    if ($mode === 'all' || $mode === '') {
        return true;
    }

    $userLevel = Permissions::normalizeLevel(dynamic_public_user_level($conn));
    if (Permissions::isDeveloperLevel($userLevel)) {
        return true;
    }

    if ($mode === 'groups' || $mode === 'groups_users') {
        $userGroup = strtoupper(dynamic_public_user_group($conn) . ' ' . $userLevel);
        if (Permissions::isAdminLevel($userLevel)) {
            $userGroup .= ' ADMIN';
        }
        if (Permissions::isDeveloperLevel($userLevel)) {
            $userGroup .= ' DEV DESENVOLVEDOR';
        }
        $groups = preg_split('/[,\s;]+/', strtoupper((string)($row['visibility_groups'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($groups ?: array() as $group) {
            if ($group !== '' && strpos($userGroup, $group) !== false) {
                return true;
            }
        }
    }

    if ($hasVisibilityUsers && ($mode === 'users' || $mode === 'groups_users')) {
        $allowedUsers = preg_split('/[,\s;]+/', strtolower((string)($row['visibility_users'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $identifiers = dynamic_public_user_identifiers($conn);
        foreach ($allowedUsers ?: array() as $allowedUser) {
            if (in_array(strtolower(trim((string)$allowedUser)), $identifiers, true)) {
                return true;
            }
        }
    }

    return false;
}

$ticketTypeId = filter_input(INPUT_GET, 'ticket_type_id', FILTER_VALIDATE_INT);
$ticketMotiveId = filter_input(INPUT_GET, 'ticket_motive_id', FILTER_VALIDATE_INT);

if (!$ticketTypeId || $ticketTypeId <= 0) {
    dynamic_public_empty_response(false);
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn instanceof PDO) {
        security_json(array('success' => false, 'message' => 'Erro de conexão com o banco de dados.'), 500);
    }

    $enabled = AppSettings::getBool($conn, 'dynamic_forms_open_ticket_enabled', false);
    if (!$enabled) {
        dynamic_public_empty_response(true);
    }

    $requiredTables = array('dynamic_forms', 'dynamic_form_fields', 'dynamic_form_field_options');
    foreach ($requiredTables as $table) {
        if (!dynamic_public_table_exists($conn, $table)) {
            dynamic_public_empty_response(false);
        }
    }

    if (!dynamic_public_ticket_type_allowed($conn, (int)$ticketTypeId)) {
        dynamic_public_empty_response(true);
    }

    $hasMultiMotiveTable = dynamic_public_table_exists($conn, 'dynamic_form_motives');

    if ($ticketMotiveId && $ticketMotiveId > 0) {
        if ($hasMultiMotiveTable) {
            $stmt = $conn->prepare("
                SELECT f.*
                FROM dynamic_forms f
                WHERE f.is_active = 1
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
                ORDER BY
                  CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM dynamic_form_motives dfm_exact
                        WHERE dfm_exact.form_id = f.id
                          AND dfm_exact.ticket_motive_id = :ticket_motive_order
                    ) THEN 0
                    WHEN f.ticket_motive_id = :ticket_motive_legacy_order THEN 1
                    ELSE 2
                  END,
                  f.id DESC
                LIMIT 1
            ");
            $stmt->execute(array(
                ':ticket_type_id' => $ticketTypeId,
                ':ticket_motive_id' => $ticketMotiveId,
                ':ticket_motive_legacy' => $ticketMotiveId,
                ':ticket_motive_order' => $ticketMotiveId,
                ':ticket_motive_legacy_order' => $ticketMotiveId,
            ));
        } else {
            $stmt = $conn->prepare("
                SELECT *
                FROM dynamic_forms
                WHERE is_active = 1
                  AND ticket_type_id = :ticket_type_id
                  AND (ticket_motive_id = :ticket_motive_id OR ticket_motive_id IS NULL)
                ORDER BY
                  CASE WHEN ticket_motive_id = :ticket_motive_order THEN 0 ELSE 1 END,
                  id DESC
                LIMIT 1
            ");
            $stmt->execute(array(
                ':ticket_type_id' => $ticketTypeId,
                ':ticket_motive_id' => $ticketMotiveId,
                ':ticket_motive_order' => $ticketMotiveId,
            ));
        }
    } else {
        if ($hasMultiMotiveTable) {
            $stmt = $conn->prepare("
                SELECT f.*
                FROM dynamic_forms f
                WHERE f.is_active = 1
                  AND f.ticket_type_id = :ticket_type_id
                  AND f.ticket_motive_id IS NULL
                  AND NOT EXISTS (
                      SELECT 1
                      FROM dynamic_form_motives dfm
                      WHERE dfm.form_id = f.id
                  )
                ORDER BY f.id DESC
                LIMIT 1
            ");
            $stmt->execute(array(':ticket_type_id' => $ticketTypeId));
        } else {
            $stmt = $conn->prepare("
                SELECT *
                FROM dynamic_forms
                WHERE is_active = 1
                  AND ticket_type_id = :ticket_type_id
                  AND ticket_motive_id IS NULL
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute(array(':ticket_type_id' => $ticketTypeId));
        }
    }

    $form = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$form) {
        dynamic_public_empty_response(true);
    }

    $stmt = $conn->prepare("
        SELECT *
        FROM dynamic_form_fields
        WHERE form_id = :form_id
          AND is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");
    $stmt->execute(array(':form_id' => (int)$form['id']));
    $fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $fieldIds = array_map(function ($field) {
        return (int)$field['id'];
    }, $fields);

    $optionsByField = array();
    if ($fieldIds) {
        $placeholders = implode(',', array_fill(0, count($fieldIds), '?'));
        $stmt = $conn->prepare("
            SELECT id, field_id, option_label, option_value, sort_order
            FROM dynamic_form_field_options
            WHERE field_id IN ($placeholders)
              AND is_active = 1
            ORDER BY field_id ASC, sort_order ASC, id ASC
        ");
        $stmt->execute($fieldIds);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $fieldId = (int)$row['field_id'];
            if (!isset($optionsByField[$fieldId])) {
                $optionsByField[$fieldId] = array();
            }
            $optionsByField[$fieldId][] = $row;
        }
    }

    foreach ($fields as &$field) {
        $fieldId = (int)$field['id'];
        $field['options'] = isset($optionsByField[$fieldId]) ? $optionsByField[$fieldId] : array();
    }
    unset($field);

    security_json(array(
        'success' => true,
        'enabled' => true,
        'integration_ready' => true,
        'form' => $form,
        'fields' => $fields,
    ));
} catch (Throwable $e) {
    error_log('Erro ao carregar formulário dinâmico público: ' . $e->getMessage());
    security_json(array('success' => false, 'message' => 'Erro ao carregar formulário dinâmico.'), 500);
}
