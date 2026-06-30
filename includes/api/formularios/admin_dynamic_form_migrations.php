<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_start_session();
security_require_manage_dynamic_forms_json();
security_require_post_json();

function migration_input(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    return $_POST ?: array();
}

function migration_ensure_schema(PDO $conn): void
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS ticket_dynamic_answers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            chamado_id INT UNSIGNED NOT NULL,
            form_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NOT NULL,
            field_key VARCHAR(120) NOT NULL,
            value_text TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_ticket_dynamic_answers_chamado (chamado_id),
            INDEX idx_ticket_dynamic_answers_form (form_id),
            INDEX idx_ticket_dynamic_answers_field (field_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS ticket_dynamic_migrations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            chamado_id INT UNSIGNED NOT NULL,
            form_id INT UNSIGNED NOT NULL,
            migrated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            migrated_by INT UNSIGNED DEFAULT NULL,
            status VARCHAR(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'migrated',
            notes TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_ticket_form_migration (chamado_id, form_id),
            KEY idx_ticket_dynamic_migrations_form (form_id),
            KEY idx_ticket_dynamic_migrations_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function migration_chamados_columns(PDO $conn): array
{
    return $conn->query("SHOW COLUMNS FROM chamados")->fetchAll(PDO::FETCH_COLUMN);
}

function migration_field_source(string $key, string $type, array $columns): ?string
{
    $key = strtolower(trim($key));

    if ($type === 'user_period_grid') {
        return null;
    }

    $map = array(
        'assunto' => 'assunto',
        'descricao' => 'descricao',
        'motivo' => 'motivo',
        'quem' => 'quem',
        'urgencia' => 'urgencia',
        'status' => 'status',
        'prioridade' => 'prioridade',
        'solicitante' => 'solicitante',
        'email' => 'email',
        'tipo_solicitacao' => 'tipo_solicitacao',
        'data_criacao' => 'data_criacao',
        'data_abertura' => 'data_criacao',
        'anexo' => 'anexo',
    );

    $source = $map[$key] ?? null;
    return $source && in_array($source, $columns, true) ? $source : null;
}

function migration_load_form(PDO $conn, int $formId): array
{
    $hasMultiMotive = false;
    $stmtTable = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'dynamic_form_motives'
    ");
    $stmtTable->execute();
    $hasMultiMotive = ((int)$stmtTable->fetchColumn()) > 0;

    $stmt = $conn->prepare("
        SELECT
            f.*,
            tt.name AS ticket_type_name,
            tm.name AS ticket_motive_name
        FROM dynamic_forms f
        LEFT JOIN ticket_types tt ON tt.id = f.ticket_type_id
        LEFT JOIN ticket_motives tm ON tm.id = f.ticket_motive_id
        WHERE f.id = ?
        LIMIT 1
    ");
    $stmt->execute(array($formId));
    $form = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$form) {
        security_json(array('success' => false, 'message' => 'Formulário não encontrado.'), 404);
    }

    $form['ticket_motive_ids'] = array();
    $form['ticket_motive_names'] = array();
    if ($hasMultiMotive) {
        $stmt = $conn->prepare("
            SELECT tm.id, tm.name
            FROM dynamic_form_motives dfm
            INNER JOIN ticket_motives tm ON tm.id = dfm.ticket_motive_id
            WHERE dfm.form_id = ?
            ORDER BY tm.sort_order ASC, tm.name ASC
        ");
        $stmt->execute(array($formId));
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $form['ticket_motive_ids'][] = (int)$row['id'];
            $form['ticket_motive_names'][] = (string)$row['name'];
        }
    }

    $stmt = $conn->prepare("
        SELECT id, form_id, label, field_key, field_type, is_required
        FROM dynamic_form_fields
        WHERE form_id = ?
          AND is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");
    $stmt->execute(array($formId));
    $fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return array($form, $fields);
}

function migration_ticket_where(array $form, array $columns, array &$params): string
{
    $where = "1=1";
    if (!empty($form['ticket_type_id'])) {
        $typeConditions = array();
        if (in_array('ticket_type_id', $columns, true)) {
            $typeConditions[] = "c.ticket_type_id = :ticket_type_id";
            $params[':ticket_type_id'] = (int)$form['ticket_type_id'];
        }
        if (in_array('tipo_solicitacao', $columns, true) && !empty($form['ticket_type_name'])) {
            $typeConditions[] = "LOWER(TRIM(c.tipo_solicitacao)) = LOWER(TRIM(:ticket_type_name))";
            $params[':ticket_type_name'] = (string)$form['ticket_type_name'];
        }
        if ($typeConditions) {
            $where .= " AND (" . implode(" OR ", $typeConditions) . ")";
        }
    }
    $motiveIds = array_filter(array_map('intval', $form['ticket_motive_ids'] ?? array()));
    if ($motiveIds) {
        $motiveConditions = array();
        if (in_array('ticket_motive_id', $columns, true)) {
            $placeholders = array();
            foreach ($motiveIds as $index => $motiveId) {
                $key = ':ticket_motive_id_' . $index;
                $placeholders[] = $key;
                $params[$key] = $motiveId;
            }
            $motiveConditions[] = "c.ticket_motive_id IN (" . implode(',', $placeholders) . ")";
        }
        if (in_array('motivo', $columns, true) && !empty($form['ticket_motive_names'])) {
            $namePlaceholders = array();
            foreach ($form['ticket_motive_names'] as $index => $motiveName) {
                $key = ':ticket_motive_name_' . $index;
                $namePlaceholders[] = $key;
                $params[$key] = (string)$motiveName;
            }
            $motiveConditions[] = "LOWER(TRIM(c.motivo)) IN (" . implode(',', array_map(static function ($key) {
                return "LOWER(TRIM($key))";
            }, $namePlaceholders)) . ")";
        }
        if ($motiveConditions) {
            $where .= " AND (" . implode(" OR ", $motiveConditions) . ")";
        }
    } elseif (!empty($form['ticket_motive_id'])) {
        $motiveConditions = array();
        if (in_array('ticket_motive_id', $columns, true)) {
            $motiveConditions[] = "c.ticket_motive_id = :ticket_motive_id";
            $params[':ticket_motive_id'] = (int)$form['ticket_motive_id'];
        }
        if (in_array('motivo', $columns, true) && !empty($form['ticket_motive_name'])) {
            $motiveConditions[] = "LOWER(TRIM(c.motivo)) = LOWER(TRIM(:ticket_motive_name))";
            $params[':ticket_motive_name'] = (string)$form['ticket_motive_name'];
        }
        if ($motiveConditions) {
            $where .= " AND (" . implode(" OR ", $motiveConditions) . ")";
        }
    }
    return $where;
}

try {
    $input = migration_input();
    security_require_csrf_json($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    $action = (string)($input['action'] ?? 'simulate');
    $formId = (int)($input['form_id'] ?? 0);
    if ($formId <= 0 || !in_array($action, array('simulate', 'execute'), true)) {
        security_json(array('success' => false, 'message' => 'Parâmetros inválidos.'), 400);
    }

    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco.');
    }
    AppSettings::ensureSchema($conn);
    if (!AppSettings::getBool($conn, 'dynamic_forms_migration_enabled', true)) {
        security_json(array(
            'success' => false,
            'message' => 'A migração de chamados anteriores está desativada nas configurações de formulários dinâmicos.'
        ), 403);
    }

    migration_ensure_schema($conn);
    [$form, $fields] = migration_load_form($conn, $formId);
    $columns = migration_chamados_columns($conn);

    $mapped = array();
    $ignored = array();
    foreach ($fields as $field) {
        $source = migration_field_source((string)$field['field_key'], (string)$field['field_type'], $columns);
        if ($source) {
            $mapped[] = array(
                'field_id' => (int)$field['id'],
                'field_key' => (string)$field['field_key'],
                'label' => (string)$field['label'],
                'source' => $source,
            );
        } else {
            $ignored[] = array(
                'field_id' => (int)$field['id'],
                'field_key' => (string)$field['field_key'],
                'label' => (string)$field['label'],
                'reason' => 'Sem mapeamento automático para coluna antiga.',
            );
        }
    }

    $params = array();
    $where = migration_ticket_where($form, $columns, $params);

    $stmt = $conn->prepare("SELECT COUNT(*) FROM chamados c WHERE $where");
    $stmt->execute($params);
    $totalMatches = (int)$stmt->fetchColumn();

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM chamados c
        INNER JOIN ticket_dynamic_migrations m ON m.chamado_id = c.id AND m.form_id = :form_id
        WHERE $where
    ");
    $stmt->execute(array_merge(array(':form_id' => $formId), $params));
    $alreadyMigrated = (int)$stmt->fetchColumn();

    $toMigrate = max(0, $totalMatches - $alreadyMigrated);

    $sampleStmt = $conn->prepare("
        SELECT c.id, c.assunto, c.data_criacao
        FROM chamados c
        WHERE $where
        ORDER BY c.id ASC
        LIMIT 5
    ");
    $sampleStmt->execute($params);
    $sampleTickets = $sampleStmt->fetchAll(PDO::FETCH_ASSOC);

    $result = array(
        'success' => true,
        'mode' => $action,
        'form' => array(
            'id' => (int)$form['id'],
            'name' => (string)$form['name'],
            'ticket_type_id' => (int)($form['ticket_type_id'] ?? 0),
            'ticket_motive_id' => (int)($form['ticket_motive_id'] ?? 0),
        ),
        'summary' => array(
            'matching_tickets' => $totalMatches,
            'already_migrated' => $alreadyMigrated,
            'to_migrate' => $toMigrate,
            'mapped_fields' => count($mapped),
            'ignored_fields' => count($ignored),
        ),
        'mapped_fields' => $mapped,
        'ignored_fields' => $ignored,
        'sample_tickets' => array_map(static function (array $ticket): array {
            return array(
                'id' => (int)($ticket['id'] ?? 0),
                'assunto' => (string)($ticket['assunto'] ?? ''),
                'data_criacao' => (string)($ticket['data_criacao'] ?? ''),
            );
        }, $sampleTickets),
        'message' => $action === 'simulate' ? 'Simulação concluída.' : 'Migração concluída.',
    );

    if ($action === 'simulate') {
        security_json($result);
    }

    if (!$mapped) {
        security_json(array_merge($result, array(
            'success' => false,
            'message' => 'Nenhum campo do formulário possui mapeamento automático para chamados antigos.',
        )), 400);
    }

    $selectColumns = array_unique(array_merge(array('id'), array_column($mapped, 'source')));
    $selectSql = implode(', ', array_map(function ($col) {
        return '`' . str_replace('`', '', $col) . '`';
    }, $selectColumns));

    $stmt = $conn->prepare("
        SELECT $selectSql
        FROM chamados c
        WHERE $where
          AND NOT EXISTS (
              SELECT 1
              FROM ticket_dynamic_migrations m
              WHERE m.chamado_id = c.id
                AND m.form_id = :form_id_exists
          )
        ORDER BY c.id ASC
    ");
    $stmt->execute(array_merge($params, array(':form_id_exists' => $formId)));
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $insertAnswer = $conn->prepare("
        INSERT INTO ticket_dynamic_answers
            (chamado_id, form_id, field_id, field_key, value_text)
        SELECT :chamado_id, :form_id, :field_id, :field_key, :value_text
        WHERE NOT EXISTS (
            SELECT 1
            FROM ticket_dynamic_answers
            WHERE chamado_id = :exists_chamado_id
              AND form_id = :exists_form_id
              AND field_id = :exists_field_id
        )
    ");
    $insertMigration = $conn->prepare("
        INSERT IGNORE INTO ticket_dynamic_migrations
            (chamado_id, form_id, migrated_by, status, notes)
        VALUES
            (:chamado_id, :form_id, :migrated_by, 'migrated', :notes)
    ");

    $conn->beginTransaction();
    $migrated = 0;
    $answersInserted = 0;
    foreach ($tickets as $ticket) {
        $ticketAnswers = 0;
        foreach ($mapped as $field) {
            $source = $field['source'];
            $value = trim((string)($ticket[$source] ?? ''));
            if ($value === '') {
                continue;
            }
            $insertAnswer->execute(array(
                ':chamado_id' => (int)$ticket['id'],
                ':form_id' => $formId,
                ':field_id' => (int)$field['field_id'],
                ':field_key' => (string)$field['field_key'],
                ':value_text' => $value,
                ':exists_chamado_id' => (int)$ticket['id'],
                ':exists_form_id' => $formId,
                ':exists_field_id' => (int)$field['field_id'],
            ));
            $answersInserted += (int)$insertAnswer->rowCount();
            $ticketAnswers++;
        }

        $insertMigration->execute(array(
            ':chamado_id' => (int)$ticket['id'],
            ':form_id' => $formId,
            ':migrated_by' => (int)($_SESSION['user_id'] ?? 0) ?: null,
            ':notes' => 'Campos migrados automaticamente: ' . $ticketAnswers,
        ));
        $migrated += (int)$insertMigration->rowCount();
    }
    $conn->commit();

    audit_log($conn, 'dynamic_form_migration_execute', 'dynamic_form', $formId, 'Migração de chamados antigos para formulário dinâmico executada.', array(
        'form_id' => $formId,
        'tickets_migrated' => $migrated,
        'answers_inserted' => $answersInserted,
    ));

    $result['summary']['migrated_now'] = $migrated;
    $result['summary']['answers_inserted'] = $answersInserted;
    security_json($result);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Erro na migração de formulário dinâmico: ' . $e->getMessage());
    security_json(array('success' => false, 'message' => 'Erro na migração: ' . $e->getMessage()), 500);
}
