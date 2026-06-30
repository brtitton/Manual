-- Fase 6 - Integracoes e Seguranca da Automacao Studio
-- Idempotente para MySQL/MariaDB sem ADD COLUMN IF NOT EXISTS.

ALTER TABLE glpi_plugin_automationstudio_connections
  MODIFY COLUMN type ENUM('ad','glpi','linux_executor','http_api','ssh','ldap','sgh','whatsapp','n8n','custom') NOT NULL DEFAULT 'custom';

SET @ddl := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE glpi_plugin_automationstudio_connections ADD COLUMN last_test_message VARCHAR(255) NULL AFTER last_test_at',
    'SELECT 1')
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'glpi_plugin_automationstudio_connections'
    AND COLUMN_NAME = 'last_test_message'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE glpi_plugin_automationstudio_permissions_audit ADD COLUMN profile VARCHAR(80) NULL AFTER users_id',
    'SELECT 1')
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'glpi_plugin_automationstudio_permissions_audit'
    AND COLUMN_NAME = 'profile'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
