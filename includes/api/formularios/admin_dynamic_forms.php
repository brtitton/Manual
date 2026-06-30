<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_start_session();
security_require_manage_dynamic_forms_json();

function dynamic_forms_input()
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    return $_POST ?: $_GET;
}

function dynamic_forms_schema(PDO $conn)
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS dynamic_forms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(160) NOT NULL,
            description TEXT NULL,
            ticket_type_id INT NULL,
            ticket_motive_id INT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            show_standard_subject TINYINT(1) NOT NULL DEFAULT 1,
            show_standard_description TINYINT(1) NOT NULL DEFAULT 1,
            show_standard_attachment TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_dynamic_forms_type (ticket_type_id),
            INDEX idx_dynamic_forms_motive (ticket_motive_id),
            INDEX idx_dynamic_forms_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS dynamic_form_fields (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id INT UNSIGNED NOT NULL,
            label VARCHAR(160) NOT NULL,
            field_key VARCHAR(120) NOT NULL,
            field_type VARCHAR(40) NOT NULL DEFAULT 'text',
            placeholder VARCHAR(190) NULL,
            help_text VARCHAR(255) NULL,
            is_required TINYINT(1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            show_if_field_id INT UNSIGNED NULL,
            show_if_value VARCHAR(190) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_dynamic_field_key (form_id, field_key),
            INDEX idx_dynamic_fields_form (form_id, sort_order),
            CONSTRAINT fk_dynamic_fields_form
                FOREIGN KEY (form_id) REFERENCES dynamic_forms(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $columns = $conn->query("SHOW COLUMNS FROM dynamic_form_fields")->fetchAll(PDO::FETCH_COLUMN);
    $formColumns = $conn->query("SHOW COLUMNS FROM dynamic_forms")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('show_standard_subject', $formColumns, true)) {
        $conn->exec("
            ALTER TABLE dynamic_forms
            ADD COLUMN show_standard_subject TINYINT(1) NOT NULL DEFAULT 1
            AFTER is_active
        ");
    }

    if (!in_array('show_standard_description', $formColumns, true)) {
        $conn->exec("
            ALTER TABLE dynamic_forms
            ADD COLUMN show_standard_description TINYINT(1) NOT NULL DEFAULT 1
            AFTER show_standard_subject
        ");
    }

    if (!in_array('show_standard_attachment', $formColumns, true)) {
        $conn->exec("
            ALTER TABLE dynamic_forms
            ADD COLUMN show_standard_attachment TINYINT(1) NOT NULL DEFAULT 1
            AFTER show_standard_description
        ");
    }

    if (!in_array('input_mask', $columns, true)) {
        $conn->exec("
            ALTER TABLE dynamic_form_fields
            ADD COLUMN input_mask VARCHAR(120) COLLATE utf8mb4_general_ci DEFAULT NULL
            AFTER placeholder
        ");
    }

    if (!in_array('layout_width', $columns, true)) {
        $conn->exec("
            ALTER TABLE dynamic_form_fields
            ADD COLUMN layout_width VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'half'
            AFTER input_mask
        ");
    }

    $conn->exec("
        CREATE TABLE IF NOT EXISTS dynamic_form_field_options (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            field_id INT UNSIGNED NOT NULL,
            option_label VARCHAR(160) NOT NULL,
            option_value VARCHAR(160) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            INDEX idx_dynamic_options_field (field_id, sort_order),
            CONSTRAINT fk_dynamic_options_field
                FOREIGN KEY (field_id) REFERENCES dynamic_form_fields(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS dynamic_form_motives (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id INT UNSIGNED NOT NULL,
            ticket_motive_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_dynamic_form_motive (form_id, ticket_motive_id),
            KEY idx_dynamic_form_motives_form (form_id),
            KEY idx_dynamic_form_motives_motive (ticket_motive_id),
            CONSTRAINT fk_dynamic_form_motives_form
                FOREIGN KEY (form_id) REFERENCES dynamic_forms(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $conn->exec("
        INSERT IGNORE INTO dynamic_form_motives (form_id, ticket_motive_id)
        SELECT id, ticket_motive_id
        FROM dynamic_forms
        WHERE ticket_motive_id IS NOT NULL
          AND ticket_motive_id > 0
    ");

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

    $conn->exec("
        CREATE TABLE IF NOT EXISTS asset_inventory (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            patrimonio VARCHAR(60) COLLATE utf8mb4_general_ci NOT NULL,
            mac_address VARCHAR(40) COLLATE utf8mb4_general_ci NOT NULL,
            descricao VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
            tipo_equipamento VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_asset_inventory_patrimonio (patrimonio),
            KEY idx_asset_inventory_mac (mac_address),
            KEY idx_asset_inventory_ativo (ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS network_points (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            estacao VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
            ponto_rede VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
            descricao VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_network_points_estacao (estacao),
            KEY idx_network_points_ponto (ponto_rede),
            KEY idx_network_points_ativo (ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function dynamic_forms_json($data, $status = 200)
{
    security_json($data, $status);
}

function dynamic_bool($value)
{
    return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
}

function dynamic_slug($value)
{
    $value = strtolower(trim((string)$value));
    $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    if ($value === false) {
        $value = '';
    }
    $value = preg_replace('/[^a-z0-9]+/', '_', $value);
    $value = trim($value, '_');
    return $value !== '' ? substr($value, 0, 120) : 'campo_' . substr(md5((string)microtime(true)), 0, 8);
}

function dynamic_field_types()
{
    return array(
        array('value' => 'text', 'label' => 'Texto'),
        array('value' => 'textarea', 'label' => 'Texto longo'),
        array('value' => 'cpf', 'label' => 'CPF'),
        array('value' => 'email', 'label' => 'E-mail'),
        array('value' => 'phone', 'label' => 'Telefone'),
        array('value' => 'number', 'label' => 'Número'),
        array('value' => 'month_year', 'label' => 'Mês/Ano'),
        array('value' => 'boolean', 'label' => 'Sim/Não'),
        array('value' => 'select', 'label' => 'Select'),
        array('value' => 'multiaccess', 'label' => 'Multiacesso'),
        array('value' => 'user_period_grid', 'label' => 'Grid usuários/período'),
        array('value' => 'asset_network_grid', 'label' => 'Grid usuários/equipamento/rede'),
        array('value' => 'emails_cc', 'label' => 'E-mails para cópia'),
        array('value' => 'date', 'label' => 'Data'),
        array('value' => 'file', 'label' => 'Anexo'),
    );
}

function dynamic_load_bootstrap(PDO $conn)
{
    $types = $conn->query("
        SELECT id, name
        FROM ticket_types
        WHERE is_active = 1
        ORDER BY sort_order ASC, name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $motives = $conn->query("
        SELECT id, ticket_type_id, name
        FROM ticket_motives
        WHERE is_active = 1
        ORDER BY ticket_type_id ASC, sort_order ASC, name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    return array(
        'types' => $types,
        'motives' => $motives,
        'field_types' => dynamic_field_types(),
    );
}

function dynamic_list_forms(PDO $conn)
{
    $stmt = $conn->query("
        SELECT
            f.*,
            tt.name AS ticket_type_name,
            tm.name AS ticket_motive_name,
            GROUP_CONCAT(DISTINCT dfm.ticket_motive_id ORDER BY tm_multi.sort_order ASC, tm_multi.name ASC SEPARATOR ',') AS ticket_motive_ids,
            GROUP_CONCAT(DISTINCT tm_multi.name ORDER BY tm_multi.sort_order ASC, tm_multi.name ASC SEPARATOR ', ') AS ticket_motive_names,
            COUNT(DISTINCT df.id) AS fields_count
        FROM dynamic_forms f
        LEFT JOIN ticket_types tt ON tt.id = f.ticket_type_id
        LEFT JOIN ticket_motives tm ON tm.id = f.ticket_motive_id
        LEFT JOIN dynamic_form_motives dfm ON dfm.form_id = f.id
        LEFT JOIN ticket_motives tm_multi ON tm_multi.id = dfm.ticket_motive_id
        LEFT JOIN dynamic_form_fields df ON df.form_id = f.id AND df.is_active = 1
        GROUP BY f.id
        ORDER BY f.is_active DESC, f.name ASC
    ");

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function dynamic_form_motive_ids(PDO $conn, int $formId): array
{
    if ($formId <= 0) {
        return array();
    }

    $stmt = $conn->prepare("
        SELECT ticket_motive_id
        FROM dynamic_form_motives
        WHERE form_id = ?
        ORDER BY ticket_motive_id ASC
    ");
    $stmt->execute(array($formId));
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: array());
}

function dynamic_normalize_motive_ids($value): array
{
    if (!is_array($value)) {
        $value = $value !== null && $value !== '' ? array($value) : array();
    }

    $ids = array();
    foreach ($value as $item) {
        $id = (int)$item;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function dynamic_save_form_motives(PDO $conn, int $formId, array $motiveIds): void
{
    $conn->prepare("DELETE FROM dynamic_form_motives WHERE form_id = ?")->execute(array($formId));
    if (!$motiveIds) {
        return;
    }

    $stmt = $conn->prepare("
        INSERT IGNORE INTO dynamic_form_motives (form_id, ticket_motive_id)
        VALUES (?, ?)
    ");
    foreach ($motiveIds as $motiveId) {
        $stmt->execute(array($formId, (int)$motiveId));
    }
}

function dynamic_filter_motives_by_type(PDO $conn, ?int $ticketTypeId, array $motiveIds): array
{
    if (!$ticketTypeId || !$motiveIds) {
        return array();
    }

    $placeholders = implode(',', array_fill(0, count($motiveIds), '?'));
    $stmt = $conn->prepare("
        SELECT id
        FROM ticket_motives
        WHERE ticket_type_id = ?
          AND is_active = 1
          AND id IN ($placeholders)
        ORDER BY sort_order ASC, name ASC
    ");
    $stmt->execute(array_merge(array($ticketTypeId), $motiveIds));
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: array());
}

function dynamic_detail(PDO $conn, $id)
{
    $stmt = $conn->prepare("SELECT * FROM dynamic_forms WHERE id = :id LIMIT 1");
    $stmt->execute(array(':id' => $id));
    $form = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$form) {
        dynamic_forms_json(array('success' => false, 'message' => 'Formulário não encontrado.'), 404);
    }

    $stmt = $conn->prepare("
        SELECT *
        FROM dynamic_form_fields
        WHERE form_id = :id
        ORDER BY sort_order ASC, id ASC
    ");
    $stmt->execute(array(':id' => $id));
    $fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $fieldIds = array_map(function ($row) { return (int)$row['id']; }, $fields);
    $optionsByField = array();
    if ($fieldIds) {
        $in = implode(',', array_fill(0, count($fieldIds), '?'));
        $stmt = $conn->prepare("
            SELECT *
            FROM dynamic_form_field_options
            WHERE field_id IN ($in)
              AND is_active = 1
            ORDER BY field_id ASC, sort_order ASC, id ASC
        ");
        $stmt->execute($fieldIds);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $fid = (int)$row['field_id'];
            if (!isset($optionsByField[$fid])) {
                $optionsByField[$fid] = array();
            }
            $optionsByField[$fid][] = $row;
        }
    }

    foreach ($fields as &$field) {
        $fid = (int)$field['id'];
        $field['options'] = isset($optionsByField[$fid]) ? $optionsByField[$fid] : array();
    }
    unset($field);

    $form['ticket_motive_ids'] = dynamic_form_motive_ids($conn, (int)$form['id']);

    return array('form' => $form, 'fields' => $fields);
}

function dynamic_save_options(PDO $conn, $fieldId, $optionsText)
{
    $conn->prepare("DELETE FROM dynamic_form_field_options WHERE field_id = ?")->execute(array($fieldId));

    $lines = preg_split('/\r\n|\r|\n/', (string)$optionsText);
    $insert = $conn->prepare("
        INSERT INTO dynamic_form_field_options (field_id, option_label, option_value, sort_order, is_active)
        VALUES (?, ?, ?, ?, 1)
    ");

    $order = 1;
    foreach ($lines as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }

        $parts = explode('|', $line, 2);
        $label = trim($parts[0]);
        $value = isset($parts[1]) ? trim($parts[1]) : dynamic_slug($label);
        if ($label === '') {
            continue;
        }

        $insert->execute(array($fieldId, $label, $value, $order++));
    }
}

function dynamic_field_widths()
{
    return array('full', 'half', 'third');
}

function dynamic_reorder_fields(PDO $conn, $formId, array $orderedIds)
{
    $stmt = $conn->prepare("UPDATE dynamic_form_fields SET sort_order = :sort_order WHERE id = :id AND form_id = :form_id");
    $order = 1;
    foreach ($orderedIds as $fieldId) {
        $stmt->execute(array(
            ':sort_order' => $order++,
            ':id' => (int)$fieldId,
            ':form_id' => (int)$formId,
        ));
    }
}

function dynamic_insert_standard_field(PDO $conn, int $formId, array $field): int
{
    $stmt = $conn->prepare("
        INSERT INTO dynamic_form_fields
            (form_id, label, field_key, field_type, placeholder, input_mask, layout_width, help_text, is_required, sort_order, show_if_field_id, show_if_value, is_active)
        VALUES
            (:form_id, :label, :field_key, :field_type, :placeholder, :input_mask, :layout_width, :help_text, :is_required, :sort_order, NULL, '', 1)
    ");
    $stmt->execute(array(
        ':form_id' => $formId,
        ':label' => $field['label'],
        ':field_key' => $field['field_key'],
        ':field_type' => $field['field_type'],
        ':placeholder' => isset($field['placeholder']) ? $field['placeholder'] : '',
        ':input_mask' => isset($field['input_mask']) ? $field['input_mask'] : '',
        ':layout_width' => isset($field['layout_width']) ? $field['layout_width'] : 'half',
        ':help_text' => isset($field['help_text']) ? $field['help_text'] : '',
        ':is_required' => !empty($field['is_required']) ? 1 : 0,
        ':sort_order' => (int)$field['sort_order'],
    ));
    $fieldId = (int)$conn->lastInsertId();
    if (!empty($field['options_text'])) {
        dynamic_save_options($conn, $fieldId, $field['options_text']);
    }
    return $fieldId;
}

function dynamic_standard_motive_options(PDO $conn, int $typeId): string
{
    $stmt = $conn->prepare("
        SELECT name
        FROM ticket_motives
        WHERE ticket_type_id = ?
          AND is_active = 1
        ORDER BY sort_order ASC, name ASC
    ");
    $stmt->execute(array($typeId));
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return implode("\n", array_map(static function ($name) {
        return (string)$name;
    }, $rows ?: array()));
}

function dynamic_create_standard_forms(PDO $conn): array
{
    $types = $conn->query("
        SELECT id, name
        FROM ticket_types
        WHERE is_active = 1
        ORDER BY sort_order ASC, name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $exists = $conn->prepare("
        SELECT id
        FROM dynamic_forms
        WHERE ticket_type_id = :ticket_type_id
          AND ticket_motive_id IS NULL
        LIMIT 1
    ");
    $insertForm = $conn->prepare("
        INSERT INTO dynamic_forms (name, description, ticket_type_id, ticket_motive_id, is_active)
        VALUES (:name, :description, :ticket_type_id, NULL, 0)
    ");

    $created = array();
    $skipped = array();
    $conn->beginTransaction();
    foreach ($types as $type) {
        $typeId = (int)$type['id'];
        $typeName = trim((string)$type['name']);
        $exists->execute(array(':ticket_type_id' => $typeId));
        if ($exists->fetchColumn()) {
            $skipped[] = array('ticket_type_id' => $typeId, 'name' => $typeName, 'reason' => 'Já existe formulário vinculado ao tipo.');
            continue;
        }

        $insertForm->execute(array(
            ':name' => 'Modelo padrão - ' . $typeName,
            ':description' => 'Modelo gerado automaticamente a partir do fluxo atual de abertura de chamados. Revise os campos antes de ativar.',
            ':ticket_type_id' => $typeId,
        ));
        $formId = (int)$conn->lastInsertId();

        $motiveOptions = dynamic_standard_motive_options($conn, $typeId);
        $fields = array(
            array('label' => 'Data de abertura', 'field_key' => 'data_abertura', 'field_type' => 'text', 'layout_width' => 'half', 'sort_order' => 1, 'help_text' => 'Usado na migração dos chamados antigos.'),
            array('label' => 'Tipo de solicitação', 'field_key' => 'tipo_solicitacao', 'field_type' => 'text', 'layout_width' => 'half', 'sort_order' => 2, 'help_text' => 'Preenchido pelo tipo selecionado.'),
            array('label' => 'Motivo', 'field_key' => 'motivo', 'field_type' => $motiveOptions !== '' ? 'select' : 'text', 'layout_width' => 'half', 'sort_order' => 3, 'is_required' => 1, 'options_text' => $motiveOptions),
            array('label' => 'Solicitação para quem', 'field_key' => 'quem', 'field_type' => 'text', 'layout_width' => 'half', 'sort_order' => 4, 'is_required' => 1),
            array('label' => 'Urgência', 'field_key' => 'urgencia', 'field_type' => 'select', 'layout_width' => 'half', 'sort_order' => 5, 'is_required' => 1, 'options_text' => "Baixa|baixa\nMédia|media\nAlta|alta"),
            array('label' => 'Assunto', 'field_key' => 'assunto', 'field_type' => 'text', 'layout_width' => 'full', 'sort_order' => 6, 'is_required' => 1),
            array('label' => 'Descrição detalhada', 'field_key' => 'descricao', 'field_type' => 'textarea', 'layout_width' => 'full', 'sort_order' => 7, 'is_required' => 1),
            array('label' => 'Anexo', 'field_key' => 'anexo', 'field_type' => 'file', 'layout_width' => 'full', 'sort_order' => 8, 'help_text' => 'Campo de apoio para novos formulários. Na migração, importa o caminho do anexo antigo quando existir.'),
        );

        foreach ($fields as $field) {
            dynamic_insert_standard_field($conn, $formId, $field);
        }

        $created[] = array('id' => $formId, 'ticket_type_id' => $typeId, 'name' => 'Modelo padrão - ' . $typeName);
    }
    $conn->commit();

    return array('created' => $created, 'skipped' => $skipped);
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco.');
    }
    dynamic_forms_schema($conn);
    AppSettings::ensureSchema($conn);

    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
    $input = dynamic_forms_input();

    if ($method === 'GET') {
        if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
            dynamic_forms_json(array(
                'success' => true,
                'data' => dynamic_detail($conn, (int)$_GET['id']),
                'bootstrap' => dynamic_load_bootstrap($conn),
            ));
        }

        dynamic_forms_json(array(
            'success' => true,
            'forms' => dynamic_list_forms($conn),
            'bootstrap' => dynamic_load_bootstrap($conn),
            'settings' => array(
                'open_ticket_enabled' => AppSettings::getBool($conn, 'dynamic_forms_open_ticket_enabled', false),
                'migration_enabled' => AppSettings::getBool($conn, 'dynamic_forms_migration_enabled', true),
            ),
        ));
    }

    security_require_post_json();
    security_require_csrf_json(isset($input['csrf_token']) ? $input['csrf_token'] : '');

    $action = (string)(isset($input['action']) ? $input['action'] : '');

    if ($action === 'save_form') {
        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        $name = trim((string)(isset($input['name']) ? $input['name'] : ''));
        if ($name === '') {
            dynamic_forms_json(array('success' => false, 'message' => 'Nome do formulário é obrigatório.'), 400);
        }

        $params = array(
            ':name' => $name,
            ':description' => trim((string)(isset($input['description']) ? $input['description'] : '')),
            ':ticket_type_id' => !empty($input['ticket_type_id']) ? (int)$input['ticket_type_id'] : null,
            ':ticket_motive_id' => null,
            ':is_active' => dynamic_bool(isset($input['is_active']) ? $input['is_active'] : true),
            ':show_standard_subject' => dynamic_bool(isset($input['show_standard_subject']) ? $input['show_standard_subject'] : true),
            ':show_standard_description' => dynamic_bool(isset($input['show_standard_description']) ? $input['show_standard_description'] : true),
            ':show_standard_attachment' => dynamic_bool(isset($input['show_standard_attachment']) ? $input['show_standard_attachment'] : true),
        );
        $motiveIds = dynamic_normalize_motive_ids(isset($input['ticket_motive_ids']) ? $input['ticket_motive_ids'] : (isset($input['ticket_motive_id']) ? $input['ticket_motive_id'] : null));
        $motiveIds = dynamic_filter_motives_by_type($conn, $params[':ticket_type_id'], $motiveIds);
        $params[':ticket_motive_id'] = $motiveIds ? (int)$motiveIds[0] : null;

        $conn->beginTransaction();
        if ($id > 0) {
            $params[':id'] = $id;
            $stmt = $conn->prepare("
                UPDATE dynamic_forms
                SET name = :name,
                    description = :description,
                    ticket_type_id = :ticket_type_id,
                    ticket_motive_id = :ticket_motive_id,
                    is_active = :is_active,
                    show_standard_subject = :show_standard_subject,
                    show_standard_description = :show_standard_description,
                    show_standard_attachment = :show_standard_attachment
                WHERE id = :id
            ");
            $stmt->execute($params);
        } else {
            $stmt = $conn->prepare("
                INSERT INTO dynamic_forms
                    (name, description, ticket_type_id, ticket_motive_id, is_active, show_standard_subject, show_standard_description, show_standard_attachment)
                VALUES
                    (:name, :description, :ticket_type_id, :ticket_motive_id, :is_active, :show_standard_subject, :show_standard_description, :show_standard_attachment)
            ");
            $stmt->execute($params);
            $id = (int)$conn->lastInsertId();
        }
        dynamic_save_form_motives($conn, $id, $motiveIds);
        $conn->commit();

        dynamic_forms_json(array('success' => true, 'message' => 'Formulário salvo.', 'id' => $id));
    }

    if ($action === 'save_settings') {
        $enabled = dynamic_bool(isset($input['open_ticket_enabled']) ? $input['open_ticket_enabled'] : false);
        $migrationEnabled = dynamic_bool(isset($input['migration_enabled']) ? $input['migration_enabled'] : true);
        AppSettings::set(
            $conn,
            'dynamic_forms_open_ticket_enabled',
            $enabled ? '1' : '0',
            'dynamic_forms',
            'Ativa a renderização de formulários dinâmicos na abertura de chamado',
            isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null
        );
        AppSettings::set(
            $conn,
            'dynamic_forms_migration_enabled',
            $migrationEnabled ? '1' : '0',
            'dynamic_forms',
            'Exibe e habilita a rotina de migração de chamados antigos para formulários dinâmicos',
            isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null
        );

        dynamic_forms_json(array(
            'success' => true,
            'message' => 'Configurações de formulários dinâmicos salvas.',
            'settings' => array(
                'open_ticket_enabled' => (bool)$enabled,
                'migration_enabled' => (bool)$migrationEnabled,
            ),
        ));
    }

    if ($action === 'generate_standard_forms') {
        $result = dynamic_create_standard_forms($conn);
        $createdCount = count($result['created']);
        $skippedCount = count($result['skipped']);
        dynamic_forms_json(array(
            'success' => true,
            'message' => $createdCount > 0
                ? "Modelos padrão gerados: $createdCount. Tipos ignorados: $skippedCount."
                : "Nenhum modelo novo foi criado. Tipos ignorados: $skippedCount.",
            'created' => $result['created'],
            'skipped' => $result['skipped'],
        ));
    }

    if ($action === 'delete_form') {
        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        if ($id <= 0) {
            dynamic_forms_json(array('success' => false, 'message' => 'ID inválido.'), 400);
        }
        $conn->prepare("DELETE FROM dynamic_forms WHERE id = ?")->execute(array($id));
        dynamic_forms_json(array('success' => true, 'message' => 'Formulário excluído.'));
    }

    if ($action === 'move_field') {
        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        $direction = (string)(isset($input['direction']) ? $input['direction'] : '');
        if ($id <= 0 || !in_array($direction, array('up', 'down'), true)) {
            dynamic_forms_json(array('success' => false, 'message' => 'Movimentação inválida.'), 400);
        }

        $stmt = $conn->prepare("SELECT id, form_id FROM dynamic_form_fields WHERE id = :id LIMIT 1");
        $stmt->execute(array(':id' => $id));
        $field = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$field) {
            dynamic_forms_json(array('success' => false, 'message' => 'Campo não encontrado.'), 404);
        }

        $formId = (int)$field['form_id'];
        $stmt = $conn->prepare("SELECT id FROM dynamic_form_fields WHERE form_id = :form_id ORDER BY sort_order ASC, id ASC");
        $stmt->execute(array(':form_id' => $formId));
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $index = array_search($id, $ids, true);
        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index === false || !isset($ids[$targetIndex])) {
            dynamic_forms_json(array('success' => true, 'message' => 'Campo já está no limite da lista.', 'form_id' => $formId));
        }

        $tmp = $ids[$index];
        $ids[$index] = $ids[$targetIndex];
        $ids[$targetIndex] = $tmp;
        dynamic_reorder_fields($conn, $formId, $ids);

        dynamic_forms_json(array('success' => true, 'message' => 'Ordem do campo atualizada.', 'form_id' => $formId));
    }

    if ($action === 'save_field') {
        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        $formId = (int)(isset($input['form_id']) ? $input['form_id'] : 0);
        $label = trim((string)(isset($input['label']) ? $input['label'] : ''));
        $fieldType = trim((string)(isset($input['field_type']) ? $input['field_type'] : 'text'));
        $allowedTypes = array_column(dynamic_field_types(), 'value');
        if ($formId <= 0 || $label === '' || !in_array($fieldType, $allowedTypes, true)) {
            dynamic_forms_json(array('success' => false, 'message' => 'Dados do campo inválidos.'), 400);
        }

        $fieldKey = trim((string)(isset($input['field_key']) ? $input['field_key'] : ''));
        if ($fieldKey === '') {
            $fieldKey = dynamic_slug($label);
        } else {
            $fieldKey = dynamic_slug($fieldKey);
        }

        $layoutWidth = trim((string)(isset($input['layout_width']) ? $input['layout_width'] : 'half'));
        if (!in_array($layoutWidth, dynamic_field_widths(), true)) {
            $layoutWidth = 'half';
        }

        $params = array(
            ':form_id' => $formId,
            ':label' => $label,
            ':field_key' => $fieldKey,
            ':field_type' => $fieldType,
            ':placeholder' => trim((string)(isset($input['placeholder']) ? $input['placeholder'] : '')),
            ':input_mask' => trim((string)(isset($input['input_mask']) ? $input['input_mask'] : '')),
            ':layout_width' => $layoutWidth,
            ':help_text' => trim((string)(isset($input['help_text']) ? $input['help_text'] : '')),
            ':is_required' => dynamic_bool(isset($input['is_required']) ? $input['is_required'] : false),
            ':sort_order' => (int)(isset($input['sort_order']) ? $input['sort_order'] : 0),
            ':show_if_field_id' => !empty($input['show_if_field_id']) ? (int)$input['show_if_field_id'] : null,
            ':show_if_value' => trim((string)(isset($input['show_if_value']) ? $input['show_if_value'] : '')),
            ':is_active' => dynamic_bool(isset($input['is_active']) ? $input['is_active'] : true),
        );

        $conn->beginTransaction();
        if ($id > 0) {
            $params[':id'] = $id;
            $stmt = $conn->prepare("
                UPDATE dynamic_form_fields
                SET form_id = :form_id,
                    label = :label,
                    field_key = :field_key,
                    field_type = :field_type,
                    placeholder = :placeholder,
                    input_mask = :input_mask,
                    layout_width = :layout_width,
                    help_text = :help_text,
                    is_required = :is_required,
                    sort_order = :sort_order,
                    show_if_field_id = :show_if_field_id,
                    show_if_value = :show_if_value,
                    is_active = :is_active
                WHERE id = :id
            ");
            $stmt->execute($params);
        } else {
            $stmt = $conn->prepare("
                INSERT INTO dynamic_form_fields
                    (form_id, label, field_key, field_type, placeholder, input_mask, layout_width, help_text, is_required, sort_order, show_if_field_id, show_if_value, is_active)
                VALUES
                    (:form_id, :label, :field_key, :field_type, :placeholder, :input_mask, :layout_width, :help_text, :is_required, :sort_order, :show_if_field_id, :show_if_value, :is_active)
            ");
            $stmt->execute($params);
            $id = (int)$conn->lastInsertId();
        }

        dynamic_save_options($conn, $id, isset($input['options_text']) ? $input['options_text'] : '');
        $conn->commit();

        dynamic_forms_json(array('success' => true, 'message' => 'Campo salvo.', 'id' => $id));
    }

    if ($action === 'delete_field') {
        $id = (int)(isset($input['id']) ? $input['id'] : 0);
        if ($id <= 0) {
            dynamic_forms_json(array('success' => false, 'message' => 'ID inválido.'), 400);
        }
        $conn->prepare("DELETE FROM dynamic_form_fields WHERE id = ?")->execute(array($id));
        dynamic_forms_json(array('success' => true, 'message' => 'Campo excluído.'));
    }

    dynamic_forms_json(array('success' => false, 'message' => 'Ação inválida.'), 400);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Erro em formulários dinâmicos: ' . $e->getMessage());
    dynamic_forms_json(array('success' => false, 'message' => 'Erro em formulários dinâmicos: ' . $e->getMessage()), 500);
}
