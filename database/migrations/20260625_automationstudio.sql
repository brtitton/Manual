CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_connections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  code VARCHAR(120) NOT NULL,
  type ENUM('ad','linux_executor','http_api','ssh','ldap','custom') NOT NULL DEFAULT 'custom',
  environment ENUM('prod','hml','dev') NOT NULL DEFAULT 'hml',
  host VARCHAR(255) NULL,
  port INT NULL,
  base_dn VARCHAR(255) NULL,
  domain_name VARCHAR(160) NULL,
  username VARCHAR(190) NULL,
  password_encrypted TEXT NULL,
  auth_mode VARCHAR(80) NULL,
  extra_config_json JSON NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_test_status VARCHAR(40) NULL,
  last_test_at DATETIME NULL,
  users_id INT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_mod DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_automationstudio_connection_code (code),
  KEY idx_automationstudio_connections_type (type, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_blocks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(140) NOT NULL,
  name VARCHAR(160) NOT NULL,
  category ENUM('trigger','action','condition','control','integration') NOT NULL DEFAULT 'action',
  provider VARCHAR(80) NOT NULL DEFAULT 'custom',
  icon VARCHAR(80) NULL,
  description TEXT NULL,
  schema_json JSON NULL,
  ui_schema_json JSON NULL,
  output_schema_json JSON NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_mod DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_automationstudio_block_code (code),
  KEY idx_automationstudio_blocks_catalog (category, provider, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_flows (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  code VARCHAR(140) NOT NULL,
  description TEXT NULL,
  entity_id INT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  trigger_type VARCHAR(120) NULL,
  current_version_id INT NULL,
  published_version_id INT NULL,
  created_by INT NULL,
  updated_by INT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_mod DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_automationstudio_flow_code (code),
  KEY idx_automationstudio_flows_active (is_active, trigger_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_flowversions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plugin_automationstudio_flows_id INT NOT NULL,
  version_number INT NOT NULL DEFAULT 1,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  flow_json JSON NOT NULL,
  validation_json JSON NULL,
  notes TEXT NULL,
  created_by INT NULL,
  published_by INT NULL,
  published_at DATETIME NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_automationstudio_flow_version (plugin_automationstudio_flows_id, version_number),
  KEY idx_automationstudio_flowversions_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_executions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plugin_automationstudio_flows_id INT NOT NULL,
  plugin_automationstudio_flowversions_id INT NOT NULL,
  trigger_source VARCHAR(120) NOT NULL DEFAULT 'manual',
  trigger_reference VARCHAR(190) NULL,
  context_json JSON NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  status ENUM('queued','running','success','warning','error','cancelled') NOT NULL DEFAULT 'queued',
  result_summary TEXT NULL,
  error_message TEXT NULL,
  requested_by INT NULL,
  correlation_id VARCHAR(80) NOT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_automationstudio_correlation (correlation_id),
  KEY idx_automationstudio_executions_flow (plugin_automationstudio_flows_id, status, date_creation)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_executionlogs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plugin_automationstudio_executions_id INT NOT NULL,
  node_id VARCHAR(120) NULL,
  node_code VARCHAR(140) NULL,
  step_order INT NOT NULL DEFAULT 0,
  direction ENUM('in','out','internal') NOT NULL DEFAULT 'internal',
  message TEXT NOT NULL,
  payload_masked_json JSON NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'info',
  duration_ms INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_automationstudio_executionlogs_exec (plugin_automationstudio_executions_id, step_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS glpi_plugin_automationstudio_permissions_audit (
  id INT AUTO_INCREMENT PRIMARY KEY,
  users_id INT NULL,
  action VARCHAR(120) NOT NULL,
  object_type VARCHAR(80) NOT NULL,
  object_id INT NULL,
  metadata_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_automationstudio_permissions_audit_user (users_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO glpi_plugin_automationstudio_blocks (code, name, category, provider, icon, description, schema_json, ui_schema_json, output_schema_json, is_system, is_active) VALUES
('trigger.manual','Execucao manual','trigger','core','play_circle','Dispara fluxo manualmente.','{}','{}','{}',1,1),
('trigger.ticket_created','Chamado criado','trigger','glpi','confirmation_number','Dispara quando chamado elegivel e criado.','{}','{}','{}',1,1),
('ad.select_connection','Selecionar AD','action','ad','hub','Seleciona conexao AD permitida.','{}','{}','{}',1,1),
('ad.validate_user','Validar usuario AD','action','ad','person_search','Valida login no diretorio.','{}','{}','{}',1,1),
('ad.reset_password','Trocar senha AD','action','ad','password','Troca senha sem persistir segredo transitorio.','{"sensitive":["new_password","password"]}','{}','{}',1,1),
('ad.unlock_account','Desbloquear conta AD','action','ad','lock_open','Desbloqueia conta somente quando politica permitir.','{}','{}','{}',1,1),
('linux.run_script','Executar script Linux','action','linux','terminal','Executa script previamente permitido no executor.','{}','{}','{}',1,1),
('glpi.ticket_update','Atualizar chamado','action','glpi','edit_note','Atualiza status, acompanhamento ou atribuicao.','{}','{}','{}',1,1),
('http.post','POST HTTP interno','integration','http','http','Chama API interna com payload JSON.','{}','{}','{}',1,1),
('control.if','If / Else','condition','core','alt_route','Ramifica por expressao simples.','{}','{}','{}',1,1),
('control.retry','Retry','control','core','replay','Repete etapa conforme politica.','{}','{}','{}',1,1),
('control.success','Encerrar com sucesso','control','core','check_circle','Finaliza fluxo com sucesso.','{}','{}','{}',1,1),
('control.error','Encerrar com erro','control','core','error','Finaliza fluxo com erro controlado.','{}','{}','{}',1,1);