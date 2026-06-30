-- Migration: cadastro de multiplas conexoes de agente
-- Cria tabela automation_agents e adiciona colunas auxiliares em automation_jobs e automation_agent_heartbeats.
-- Compativel com MySQL 5.7+ e MySQL 8.0+.

CREATE TABLE IF NOT EXISTS automation_agents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    agent_type ENUM('python','n8n','custom') NOT NULL DEFAULT 'python',
    base_url VARCHAR(500) NULL,
    api_key_hash VARCHAR(255) NOT NULL,
    api_key_mask VARCHAR(80) NULL,
    capabilities_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_at DATETIME NULL,
    hostname VARCHAR(190) NULL,
    version VARCHAR(60) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_automation_agents_name (name),
    KEY idx_automation_agents_type (agent_type),
    KEY idx_automation_agents_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Adiciona coluna agent_id em automation_jobs se nao existir (MySQL 5.7/8.0 compativel)
SET @col_exists = (
    SELECT COUNT(*)
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_jobs'
       AND column_name = 'agent_id'
);
SET @add_col = IF(@col_exists = 0, 'ALTER TABLE automation_jobs ADD COLUMN agent_id INT UNSIGNED NULL AFTER id', 'SELECT 1');
PREPARE add_agent_id FROM @add_col;
EXECUTE add_agent_id;
DEALLOCATE PREPARE add_agent_id;

SET @idx_exists = (
    SELECT COUNT(*)
      FROM information_schema.statistics
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_jobs'
       AND index_name = 'idx_automation_jobs_agent_id'
);
SET @add_idx = IF(@idx_exists = 0, 'ALTER TABLE automation_jobs ADD KEY idx_automation_jobs_agent_id (agent_id)', 'SELECT 1');
PREPARE add_agent_idx FROM @add_idx;
EXECUTE add_agent_idx;
DEALLOCATE PREPARE add_agent_idx;

-- Adiciona coluna agent_record_id em automation_agent_heartbeats se nao existir
SET @col_exists2 = (
    SELECT COUNT(*)
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_agent_heartbeats'
       AND column_name = 'agent_record_id'
);
SET @add_col2 = IF(@col_exists2 = 0, 'ALTER TABLE automation_agent_heartbeats ADD COLUMN agent_record_id INT UNSIGNED NULL AFTER agent_id', 'SELECT 1');
PREPARE add_record_id FROM @add_col2;
EXECUTE add_record_id;
DEALLOCATE PREPARE add_record_id;

SET @idx_exists2 = (
    SELECT COUNT(*)
      FROM information_schema.statistics
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_agent_heartbeats'
       AND index_name = 'idx_automation_agent_heartbeats_record_id'
);
SET @add_idx2 = IF(@idx_exists2 = 0, 'ALTER TABLE automation_agent_heartbeats ADD KEY idx_automation_agent_heartbeats_record_id (agent_record_id)', 'SELECT 1');
PREPARE add_record_idx FROM @add_idx2;
EXECUTE add_record_idx;
DEALLOCATE PREPARE add_record_idx;
