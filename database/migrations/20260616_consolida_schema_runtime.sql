-- =============================================================================
-- MIGRAÇÃO: Consolidação de alterações de schema executadas em runtime
-- =============================================================================
-- Data: 2026-06-16
-- Objetivo: mover para SQL as alterações de schema que hoje são executadas
-- durante requests HTTP (SHOW COLUMNS + ALTER TABLE / CREATE TABLE IF NOT EXISTS).
--
-- >>> FAÇA BACKUP COMPLETO DO BANCO ANTES DE EXECUTAR <<<
--
-- Como executar (sem CLI — via phpMyAdmin/Workbench):
--   1. Abra o banco de dados cohab_chamados.
--   2. Cole este script na aba SQL e execute.
--   3. Verifique se houve erros. Erros de "coluna já existe" podem ser
--      ignorados, pois a procedure abaixo verifica antes de adicionar.
--
-- Após aplicar com sucesso, os trechos de código PHP que fazem ALTER em runtime
-- podem ser removidos em uma próxima atualização (eles ficarão redundantes,
-- pois as colunas/tabelas já existirão).
-- =============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- =============================================================================
-- [1] Procedure auxiliar para adicionar coluna apenas se não existir
-- =============================================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS add_col_if_not_exists$$

CREATE PROCEDURE add_col_if_not_exists(
    IN p_table VARCHAR(64),
    IN p_column VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND COLUMN_NAME = p_column
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

-- =============================================================================
-- [2] Tabela ticket_types — colunas adicionadas em runtime
-- =============================================================================
CALL add_col_if_not_exists('ticket_types', 'description',        "TEXT DEFAULT NULL AFTER name");
CALL add_col_if_not_exists('ticket_types', 'responsible_group',  "VARCHAR(100) DEFAULT NULL AFTER color");
CALL add_col_if_not_exists('ticket_types', 'form_type',          "VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER responsible_group");
CALL add_col_if_not_exists('ticket_types', 'dynamic_form_id',    "INT DEFAULT NULL AFTER form_type");
CALL add_col_if_not_exists('ticket_types', 'allow_confidential', "TINYINT(1) NOT NULL DEFAULT 1 AFTER dynamic_form_id");
CALL add_col_if_not_exists('ticket_types', 'visibility_mode',    "VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all' AFTER color");
CALL add_col_if_not_exists('ticket_types', 'visibility_groups',  "VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_mode");
CALL add_col_if_not_exists('ticket_types', 'visibility_users',   "TEXT COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_groups");

-- =============================================================================
-- [3] Tabela chamados — colunas adicionadas em runtime
-- =============================================================================
CALL add_col_if_not_exists('chamados', 'is_confidential',         "TINYINT(1) NOT NULL DEFAULT 0 AFTER anexo");
CALL add_col_if_not_exists('chamados', 'confidential_created_by', "INT NULL AFTER is_confidential");
CALL add_col_if_not_exists('chamados', 'confidential_created_at', "DATETIME NULL AFTER confidential_created_by");
CALL add_col_if_not_exists('chamados', 'tags',                    "VARCHAR(255) DEFAULT NULL");
CALL add_col_if_not_exists('chamados', 'satisfaction_sent',       "TINYINT(1) NOT NULL DEFAULT 0");
CALL add_col_if_not_exists('chamados', 'closed_reason',           "TEXT DEFAULT NULL");
CALL add_col_if_not_exists('chamados', 'v2_viewed_at',            "DATETIME DEFAULT NULL");

-- Ajuste de dados para chamados já agendados (caso a coluna data_agendamento exista)
UPDATE chamados
SET data_agendamento = data_criacao
WHERE UPPER(status) = 'AGENDADO'
  AND data_agendamento IS NULL;

-- =============================================================================
-- [4] Tabelas auxiliares criadas em runtime
-- =============================================================================

-- ACL de chamados confidenciais
CREATE TABLE IF NOT EXISTS ticket_confidential_acl (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    can_view TINYINT(1) NOT NULL DEFAULT 1,
    can_handle TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_confidential_acl (ticket_id, user_id),
    KEY idx_ticket_confidential_acl_ticket (ticket_id),
    KEY idx_ticket_confidential_acl_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Satisfação do chamado
CREATE TABLE IF NOT EXISTS ticket_satisfaction (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    nota TINYINT UNSIGNED NOT NULL,
    comentario TEXT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_satisfaction_chamado_usuario (chamado_id, usuario_id),
    KEY idx_ticket_satisfaction_chamado (chamado_id),
    KEY idx_ticket_satisfaction_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Importação de tickets por e-mail
CREATE TABLE IF NOT EXISTS email_ticket_imports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    message_id VARCHAR(255) NOT NULL,
    subject VARCHAR(500) DEFAULT NULL,
    from_email VARCHAR(255) DEFAULT NULL,
    to_email VARCHAR(255) DEFAULT NULL,
    chamado_id INT UNSIGNED DEFAULT NULL,
    raw_body MEDIUMTEXT DEFAULT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'pending',
    error_message TEXT DEFAULT NULL,
    processed_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_ticket_imports_message_id (message_id),
    KEY idx_email_ticket_imports_chamado (chamado_id),
    KEY idx_email_ticket_imports_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Formulários dinâmicos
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
    input_mask VARCHAR(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
    layout_width VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'half',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dynamic_field_key (form_id, field_key),
    INDEX idx_dynamic_fields_form (form_id, sort_order),
    CONSTRAINT fk_dynamic_fields_form
        FOREIGN KEY (form_id) REFERENCES dynamic_forms(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Grids dinâmicos (formulários dinâmicos)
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
    observacao TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_dynamic_asset_grid_chamado (chamado_id),
    KEY idx_ticket_dynamic_asset_grid_form (form_id),
    KEY idx_ticket_dynamic_asset_grid_field (field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Fluxo "Novo Usuário"
CREATE TABLE IF NOT EXISTS novo_usuario_acessos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    exige_perfil TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    ordem INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chamado_acessos_solicitados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    acesso_id INT NOT NULL,
    acesso_nome VARCHAR(100),
    perfil_solicitado VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Automação
CREATE TABLE IF NOT EXISTS automation_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_key VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    title VARCHAR(255) COLLATE utf8mb4_general_ci NOT NULL,
    description TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    status VARCHAR(50) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
    stage VARCHAR(80) COLLATE utf8mb4_general_ci NULL,
    payload TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_automation_jobs_status (status),
    KEY idx_automation_jobs_task_key (task_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS automation_job_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id BIGINT UNSIGNED NOT NULL,
    level VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'info',
    message TEXT COLLATE utf8mb4_general_ci NOT NULL,
    context TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_automation_job_logs_job (job_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS automation_agent_heartbeats (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    agent_id VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    ip_address VARCHAR(45) COLLATE utf8mb4_general_ci DEFAULT NULL,
    last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metadata TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_automation_agent_heartbeats_agent (agent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tarefas agendadas
CREATE TABLE IF NOT EXISTS scheduled_tasks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_key VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    title VARCHAR(255) COLLATE utf8mb4_general_ci NOT NULL,
    description TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    cron_expression VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    handler_class VARCHAR(255) COLLATE utf8mb4_general_ci NOT NULL,
    handler_method VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_run_at DATETIME DEFAULT NULL,
    next_run_at DATETIME DEFAULT NULL,
    last_error TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_scheduled_tasks_key (task_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Análise de atualização de sistema
CREATE TABLE IF NOT EXISTS system_update_analyses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id VARCHAR(64) COLLATE utf8mb4_general_ci NOT NULL,
    status VARCHAR(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
    analysis_result TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    controlled_environment_path VARCHAR(500) DEFAULT NULL,
    rollback_plan_path VARCHAR(500) DEFAULT NULL,
    applied_at DATETIME DEFAULT NULL,
    rolled_back_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_system_update_analyses_request (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- [5] FULLTEXT para busca em chamados (se ainda não existir)
-- =============================================================================
SET @ft_name = (SELECT INDEX_NAME
                FROM INFORMATION_SCHEMA.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'chamados'
                  AND INDEX_TYPE = 'FULLTEXT'
                LIMIT 1);

SET @sql = IF(@ft_name IS NULL,
              'ALTER TABLE chamados ADD FULLTEXT INDEX ft_chamados_busca (assunto, descricao)',
              'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =============================================================================
-- [6] Limpeza
-- =============================================================================
DROP PROCEDURE IF EXISTS add_col_if_not_exists;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- VERIFICAÇÕES (execute após o script para confirmar)
-- =============================================================================
-- SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
--   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ticket_types'
--   AND COLUMN_NAME IN ('description','form_type','visibility_mode');
--
-- SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
--   WHERE TABLE_SCHEMA = DATABASE()
--   AND TABLE_NAME IN ('ticket_confidential_acl','dynamic_forms','ticket_satisfaction');
