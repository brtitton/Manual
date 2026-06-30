-- Evolucao do fluxo de atualizacao controlada do sistema.
-- Banco padrao: utf8mb4 / utf8mb4_general_ci

CREATE TABLE IF NOT EXISTS `system_update_analyses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `package_name` VARCHAR(255) NOT NULL,
  `package_path` VARCHAR(500) NOT NULL,
  `staging_path` VARCHAR(500) NOT NULL,
  `schema_path` VARCHAR(500) DEFAULT NULL,
  `report_path` VARCHAR(500) DEFAULT NULL,
  `confidence_score` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `confidence_label` VARCHAR(80) DEFAULT NULL,
  `status` ENUM('analyzed','approved','controlled_environment','applied','rejected','rolled_back') NOT NULL DEFAULT 'analyzed',
  `controlled_environment_path` VARCHAR(500) DEFAULT NULL,
  `rollback_plan_path` VARCHAR(500) DEFAULT NULL,
  `applied_at` DATETIME DEFAULT NULL,
  `rolled_back_at` DATETIME DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_system_update_analyses_status` (`status`),
  KEY `idx_system_update_analyses_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `system_update_analyses`
  MODIFY `status` ENUM('analyzed','approved','controlled_environment','applied','rejected','rolled_back') NOT NULL DEFAULT 'analyzed';

SET @db_name := DATABASE();

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'system_update_analyses' AND COLUMN_NAME = 'controlled_environment_path'),
  'SELECT 1',
  'ALTER TABLE `system_update_analyses` ADD COLUMN `controlled_environment_path` VARCHAR(500) DEFAULT NULL AFTER `status`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'system_update_analyses' AND COLUMN_NAME = 'rollback_plan_path'),
  'SELECT 1',
  'ALTER TABLE `system_update_analyses` ADD COLUMN `rollback_plan_path` VARCHAR(500) DEFAULT NULL AFTER `controlled_environment_path`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'system_update_analyses' AND COLUMN_NAME = 'applied_at'),
  'SELECT 1',
  'ALTER TABLE `system_update_analyses` ADD COLUMN `applied_at` DATETIME DEFAULT NULL AFTER `rollback_plan_path`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'system_update_analyses' AND COLUMN_NAME = 'rolled_back_at'),
  'SELECT 1',
  'ALTER TABLE `system_update_analyses` ADD COLUMN `rolled_back_at` DATETIME DEFAULT NULL AFTER `applied_at`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
