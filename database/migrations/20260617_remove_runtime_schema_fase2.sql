-- =============================================================================
-- MIGRAÇÃO: Remoção de DDL em runtime — Fase 2
-- =============================================================================
-- Data: 2026-06-17
-- Objetivo: criar/ajustar tabelas e colunas que ainda eram garantidas em
-- requests HTTP (CREATE TABLE IF NOT EXISTS / ALTER TABLE) e que não foram
-- cobertas pela migration 20260616_consolida_schema_runtime.sql.
--
-- >>> FAÇA BACKUP COMPLETO DO BANCO ANTES DE EXECUTAR <<<
--
-- Como executar (sem CLI — via phpMyAdmin/Workbench):
--   1. Abra o banco de dados cohab_chamados.
--   2. Cole este script na aba SQL e execute.
--   3. Verifique se houve erros. Erros de "coluna já existe" podem ser
--      ignorados, pois a procedure abaixo verifica antes de adicionar.
--
-- Após aplicar com sucesso, os trechos de código PHP que fazem DDL em runtime
-- ficam redundantes e podem ser removidos.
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
-- [2] Coluna faltante na tabela chamados
-- =============================================================================
CALL add_col_if_not_exists('chamados', 'data_agendamento', "DATETIME NULL AFTER data_atualizacao");

UPDATE chamados
SET data_agendamento = data_criacao
WHERE UPPER(status) = 'AGENDADO'
  AND data_agendamento IS NULL;

-- =============================================================================
-- [3] Tabelas auxiliares criadas em runtime (não cobertas na fase 1)
-- =============================================================================

-- Configurações da aplicação
CREATE TABLE IF NOT EXISTS app_settings (
    `setting_key`    VARCHAR(120) NOT NULL,
    `setting_value`  TEXT NULL,
    `setting_group`  VARCHAR(80)  NOT NULL DEFAULT 'general',
    `description`    VARCHAR(255) NULL,
    `updated_by`     INT NULL,
    `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`),
    KEY `idx_app_settings_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Templates de resposta rápida
CREATE TABLE IF NOT EXISTS ticket_response_templates (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo     VARCHAR(120) NOT NULL,
    conteudo   TEXT         NOT NULL,
    tipo       ENUM('geral','fechamento','aguardando','pendente') DEFAULT 'geral',
    ticket_type_id INT UNSIGNED NULL,
    criado_por INT UNSIGNED NULL,
    ativo      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_response_templates_tipo (tipo),
    KEY idx_response_templates_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tentativas de login
CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    login VARCHAR(190) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_login_attempts_login_ip_time (login, ip_address, attempted_at),
    INDEX idx_login_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Regras de SLA
CREATE TABLE IF NOT EXISTS ticket_sla_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_type_id INT(10) UNSIGNED NOT NULL,
    priority ENUM('BAIXA','MEDIA','ALTA') NOT NULL,
    hours INT UNSIGNED NOT NULL DEFAULT 24,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_sla_type_priority (ticket_type_id, priority),
    KEY idx_ticket_sla_type (ticket_type_id),
    CONSTRAINT fk_ticket_sla_type FOREIGN KEY (ticket_type_id) REFERENCES ticket_types (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Logs de auditoria
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NULL,
    user_name VARCHAR(150) NULL,
    user_level VARCHAR(50) NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(80) NULL,
    entity_id VARCHAR(80) NULL,
    description TEXT NULL,
    metadata_json LONGTEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_audit_created_at (created_at),
    INDEX idx_audit_action (action),
    INDEX idx_audit_entity (entity_type, entity_id),
    INDEX idx_audit_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insígnias de usuário
CREATE TABLE IF NOT EXISTS usuario_insignias (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT UNSIGNED NOT NULL,
    insignia VARCHAR(80) NOT NULL,
    criado_por INT UNSIGNED DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuario_insignia (usuario_id, insignia),
    KEY idx_usuario_insignias_usuario (usuario_id),
    KEY idx_usuario_insignias_insignia (insignia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Catálogo técnico: ativos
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Catálogo técnico: pontos de rede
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Redefinição de senha via chamado
CREATE TABLE IF NOT EXISTS ticket_password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    token_hash VARCHAR(128) COLLATE utf8mb4_general_ci NOT NULL,
    motivo VARCHAR(150) COLLATE utf8mb4_general_ci NOT NULL,
    senha_criptografada TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    senha_md5 VARCHAR(32) COLLATE utf8mb4_general_ci DEFAULT NULL,
    status ENUM('pendente','link_enviado','senha_informada','processando','concluido','erro','expirado') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendente',
    expira_em DATETIME NOT NULL,
    usado TINYINT(1) NOT NULL DEFAULT 0,
    usado_em DATETIME DEFAULT NULL,
    entregue_em DATETIME DEFAULT NULL,
    processado_em DATETIME DEFAULT NULL,
    erro_processamento TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    ip_criacao VARCHAR(45) COLLATE utf8mb4_general_ci DEFAULT NULL,
    ip_uso VARCHAR(45) COLLATE utf8mb4_general_ci DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_ticket_password_token_hash (token_hash),
    KEY idx_ticket_password_chamado (chamado_id),
    KEY idx_ticket_password_usuario (usuario_id),
    KEY idx_ticket_password_status (status),
    KEY idx_ticket_password_expira (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Histórico estruturado de chamados
CREATE TABLE IF NOT EXISTS ticket_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(120) NOT NULL DEFAULT 'Sistema',
    action_type VARCHAR(50) NOT NULL DEFAULT 'comment',
    old_value TEXT NULL,
    new_value TEXT NULL,
    extra_data TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_th_chamado (chamado_id),
    KEY idx_th_user (user_id),
    KEY idx_th_action (action_type),
    KEY idx_th_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Workflow: status
CREATE TABLE IF NOT EXISTS ticket_statuses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(50) NOT NULL,
    name VARCHAR(80) NOT NULL,
    color VARCHAR(20) NOT NULL DEFAULT '#6c757d',
    icon VARCHAR(50) NOT NULL DEFAULT 'radio_button_unchecked',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_initial TINYINT(1) NOT NULL DEFAULT 0,
    is_final TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    allowed_roles TEXT NULL,
    can_user_open TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_ts_slug (slug),
    KEY idx_ts_sort (sort_order),
    KEY idx_ts_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Workflow: transições
CREATE TABLE IF NOT EXISTS ticket_status_transitions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    from_slug VARCHAR(50) NOT NULL,
    to_slug VARCHAR(50) NOT NULL,
    allowed_roles TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_tst_from_to (from_slug, to_slug),
    KEY idx_tst_from (from_slug),
    KEY idx_tst_to (to_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Calendário do sistema (feriados/recessos)
CREATE TABLE IF NOT EXISTS system_calendar_days (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    calendar_date DATE NOT NULL,
    day_type ENUM('holiday','recess','working_override') NOT NULL DEFAULT 'holiday',
    title VARCHAR(160) NOT NULL,
    description TEXT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_system_calendar_date_type_title (calendar_date, day_type, title),
    KEY idx_system_calendar_date (calendar_date),
    KEY idx_system_calendar_active (active, calendar_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- [4] Ajuste de tabelas criadas na fase 1 com schema divergente do código
-- =============================================================================

-- ticket_satisfaction (versão usada pelos endpoints públicos/V2)
CALL add_col_if_not_exists('ticket_satisfaction', 'token_hash',    "VARCHAR(128) COLLATE utf8mb4_general_ci NOT NULL AFTER comentario");
CALL add_col_if_not_exists('ticket_satisfaction', 'respondido_em', "DATETIME NULL AFTER token_hash");
CALL add_col_if_not_exists('ticket_satisfaction', 'enviado_em',    "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER respondido_em");

-- email_ticket_imports (versão usada pelo n8n)
CALL add_col_if_not_exists('email_ticket_imports', 'sender_email', "VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER chamado_id");
CALL add_col_if_not_exists('email_ticket_imports', 'sender_name',  "VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER sender_email");
CALL add_col_if_not_exists('email_ticket_imports', 'received_at',  "DATETIME DEFAULT NULL AFTER subject");
CALL add_col_if_not_exists('email_ticket_imports', 'payload_hash', "VARCHAR(64) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER status");

-- dynamic_forms
CALL add_col_if_not_exists('dynamic_forms', 'show_standard_subject',     "TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active");
CALL add_col_if_not_exists('dynamic_forms', 'show_standard_description', "TINYINT(1) NOT NULL DEFAULT 1 AFTER show_standard_subject");
CALL add_col_if_not_exists('dynamic_forms', 'show_standard_attachment',  "TINYINT(1) NOT NULL DEFAULT 1 AFTER show_standard_description");

-- dynamic_form_fields
CALL add_col_if_not_exists('dynamic_form_fields', 'input_mask',   "VARCHAR(120) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER placeholder");
CALL add_col_if_not_exists('dynamic_form_fields', 'layout_width', "VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'half' AFTER input_mask");

-- automation_jobs
CALL add_col_if_not_exists('automation_jobs', 'stage',       "VARCHAR(80) COLLATE utf8mb4_general_ci NULL AFTER status");
CALL add_col_if_not_exists('automation_jobs', 'approved_by', "INT UNSIGNED NULL AFTER created_by");
CALL add_col_if_not_exists('automation_jobs', 'approved_at', "DATETIME NULL AFTER approved_by");

-- system_update_analyses (garante todas as colunas usadas pelos endpoints de update)
CALL add_col_if_not_exists('system_update_analyses', 'schema_path',                 "VARCHAR(500) DEFAULT NULL AFTER staging_path");
CALL add_col_if_not_exists('system_update_analyses', 'controlled_environment_path', "VARCHAR(500) DEFAULT NULL AFTER status");
CALL add_col_if_not_exists('system_update_analyses', 'rollback_plan_path',          "VARCHAR(500) DEFAULT NULL AFTER controlled_environment_path");
CALL add_col_if_not_exists('system_update_analyses', 'applied_at',                  "DATETIME DEFAULT NULL AFTER rollback_plan_path");
CALL add_col_if_not_exists('system_update_analyses', 'rolled_back_at',              "DATETIME DEFAULT NULL AFTER applied_at");

-- scheduled_tasks (schema usado pela classe ScheduledTasks — adiciona colunas que podem estar faltando)
CALL add_col_if_not_exists('scheduled_tasks', 'name',             "VARCHAR(160) NOT NULL AFTER id");
CALL add_col_if_not_exists('scheduled_tasks', 'frequency',        "ENUM('daily','weekly','monthly') NOT NULL DEFAULT 'weekly' AFTER description");
CALL add_col_if_not_exists('scheduled_tasks', 'day_of_week',      "TINYINT UNSIGNED NULL AFTER frequency");
CALL add_col_if_not_exists('scheduled_tasks', 'day_of_month',     "TINYINT UNSIGNED NULL AFTER day_of_week");
CALL add_col_if_not_exists('scheduled_tasks', 'run_time',         "TIME NOT NULL DEFAULT '08:00:00' AFTER day_of_month");
CALL add_col_if_not_exists('scheduled_tasks', 'active',           "TINYINT(1) NOT NULL DEFAULT 1 AFTER run_time");
CALL add_col_if_not_exists('scheduled_tasks', 'email_to',         "VARCHAR(255) NULL AFTER active");
CALL add_col_if_not_exists('scheduled_tasks', 'last_status',      "ENUM('never','success','error') NOT NULL DEFAULT 'never' AFTER next_run_at");
CALL add_col_if_not_exists('scheduled_tasks', 'last_message',     "TEXT NULL AFTER last_status");
CALL add_col_if_not_exists('scheduled_tasks', 'last_output_path', "VARCHAR(255) NULL AFTER last_message");
CALL add_col_if_not_exists('scheduled_tasks', 'created_by',       "INT NULL AFTER last_output_path");

-- Ajusta índice da scheduled_tasks para o schema da classe
DROP PROCEDURE IF EXISTS ensure_scheduled_tasks_index$$
DELIMITER $$
CREATE PROCEDURE ensure_scheduled_tasks_index()
BEGIN
    IF EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'scheduled_tasks'
          AND INDEX_NAME = 'uq_scheduled_tasks_task_key'
    ) THEN
        SET @sql = 'ALTER TABLE scheduled_tasks DROP INDEX uq_scheduled_tasks_task_key';
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'scheduled_tasks'
          AND INDEX_NAME = 'idx_scheduled_tasks_key'
    ) THEN
        SET @sql = 'ALTER TABLE scheduled_tasks ADD KEY idx_scheduled_tasks_key (task_key)';
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;
CALL ensure_scheduled_tasks_index();
DROP PROCEDURE IF EXISTS ensure_scheduled_tasks_index;

-- =============================================================================
-- [5] Seed de dados padrão para workflow
-- =============================================================================
INSERT IGNORE INTO ticket_statuses
    (slug, name, color, icon, sort_order, is_initial, is_final, allowed_roles, can_user_open)
VALUES
    ('aberto',       'Aberto',       '#3b82f6', 'inbox',             1, 1, 0, '[\"admin\",\"tecnico\",\"usuario\"]', 1),
    ('em_andamento', 'Em Andamento', '#f59e0b', 'pending',           2, 0, 0, '[\"admin\",\"tecnico\"]',             0),
    ('aguardando',   'Aguardando',   '#8b5cf6', 'hourglass_empty',   3, 0, 0, '[\"admin\",\"tecnico\"]',             0),
    ('agendado',     'Agendado',     '#06b6d4', 'event',             4, 0, 0, '[\"admin\",\"tecnico\"]',             0),
    ('resolvido',    'Resolvido',    '#10b981', 'check_circle',      5, 0, 1, '[\"admin\",\"tecnico\"]',             0),
    ('cancelado',    'Cancelado',    '#ef4444', 'cancel',            6, 0, 1, '[\"admin\",\"tecnico\",\"usuario\"]', 0);

INSERT IGNORE INTO ticket_status_transitions (from_slug, to_slug, allowed_roles) VALUES
    ('aberto',       'em_andamento', '[\"admin\",\"tecnico\"]'),
    ('aberto',       'aguardando',   '[\"admin\",\"tecnico\"]'),
    ('aberto',       'agendado',     '[\"admin\",\"tecnico\"]'),
    ('aberto',       'resolvido',    '[\"admin\",\"tecnico\"]'),
    ('aberto',       'cancelado',    '[\"admin\",\"tecnico\",\"usuario\"]'),
    ('em_andamento', 'aguardando',   '[\"admin\",\"tecnico\"]'),
    ('em_andamento', 'agendado',     '[\"admin\",\"tecnico\"]'),
    ('em_andamento', 'resolvido',    '[\"admin\",\"tecnico\"]'),
    ('em_andamento', 'cancelado',    '[\"admin\",\"tecnico\"]'),
    ('em_andamento', 'aberto',       '[\"admin\",\"tecnico\"]'),
    ('aguardando',   'em_andamento', '[\"admin\",\"tecnico\"]'),
    ('aguardando',   'agendado',     '[\"admin\",\"tecnico\"]'),
    ('aguardando',   'resolvido',    '[\"admin\",\"tecnico\"]'),
    ('aguardando',   'aberto',       '[\"admin\",\"tecnico\"]'),
    ('agendado',     'em_andamento', '[\"admin\",\"tecnico\"]'),
    ('agendado',     'aguardando',   '[\"admin\",\"tecnico\"]'),
    ('agendado',     'resolvido',    '[\"admin\",\"tecnico\"]'),
    ('agendado',     'aberto',       '[\"admin\",\"tecnico\"]'),
    ('resolvido',    'aberto',       '[\"admin\",\"tecnico\",\"usuario\"]'),
    ('cancelado',    'aberto',       '[\"admin\",\"tecnico\"]');

-- =============================================================================
-- [6] Limpeza
-- =============================================================================
DROP PROCEDURE IF EXISTS add_col_if_not_exists;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- VERIFICAÇÕES (execute após o script para confirmar)
-- =============================================================================
-- SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
--   WHERE TABLE_SCHEMA = DATABASE()
--   AND TABLE_NAME IN ('app_settings','ticket_response_templates','login_attempts','ticket_sla_rules','audit_logs','usuario_insignias','asset_inventory','network_points','ticket_password_resets','ticket_history','ticket_statuses','ticket_status_transitions','system_calendar_days');
--
-- SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
--   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chamados'
--   AND COLUMN_NAME = 'data_agendamento';
