-- Migration: Gerenciador de Webhooks de Entrada
-- Cria tabelas: webhook_endpoints, webhook_logs, sgh_boleto_webhook_recebidos

CREATE TABLE IF NOT EXISTS `webhook_endpoints` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_hint` VARCHAR(12) NOT NULL,
  `handler_class` VARCHAR(120) NOT NULL,
  `config_json` JSON NULL,
  `allowed_ips` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_received_at` DATETIME NULL,
  `total_received` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_errors` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_webhook_slug` (`slug`),
  KEY `idx_webhook_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `endpoint_id` INT UNSIGNED NOT NULL,
  `endpoint_slug` VARCHAR(80) NOT NULL,
  `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip` VARCHAR(45) NULL,
  `status` ENUM('received','processed','error','duplicate','unauthorized') NOT NULL DEFAULT 'received',
  `response_code` SMALLINT UNSIGNED NULL,
  `processing_ms` SMALLINT UNSIGNED NULL,
  `payload_hash` CHAR(64) NULL,
  `error_msg` VARCHAR(500) NULL,
  `handler_result_json` JSON NULL,
  PRIMARY KEY (`id`),
  KEY `idx_wl_endpoint` (`endpoint_id`),
  KEY `idx_wl_received` (`received_at`),
  KEY `idx_wl_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sgh_boleto_webhook_recebidos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `json_id` VARCHAR(40) NOT NULL,
  `rec1` VARCHAR(80) NOT NULL,
  `rec2` VARCHAR(80) NOT NULL,
  `contrato` VARCHAR(80) NOT NULL,
  `nome` VARCHAR(180) NOT NULL,
  `cpf` VARCHAR(20) NOT NULL,
  `cpf_digits` VARCHAR(11) NOT NULL,
  `telefone` VARCHAR(30) NOT NULL,
  `telefone_digits` VARCHAR(20) NOT NULL,
  `numero_prestacao` VARCHAR(30) NOT NULL,
  `cidade` VARCHAR(120) NOT NULL,
  `data_contato` DATE NOT NULL,
  `hora_contato` TIME NOT NULL,
  `payload_hash` CHAR(64) NOT NULL,
  `payload_raw` JSON NULL,
  `registro_json` JSON NULL,
  `origem_ip` VARCHAR(45) NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sgh_boleto_json_id` (`json_id`),
  UNIQUE KEY `uk_sgh_boleto_payload_hash` (`payload_hash`),
  KEY `idx_sgh_boleto_contrato` (`contrato`),
  KEY `idx_sgh_boleto_cpf_digits` (`cpf_digits`),
  KEY `idx_sgh_boleto_cidade` (`cidade`),
  KEY `idx_sgh_boleto_prestacao` (`numero_prestacao`),
  KEY `idx_sgh_boleto_data_hora` (`data_contato`, `hora_contato`),
  KEY `idx_sgh_boleto_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
