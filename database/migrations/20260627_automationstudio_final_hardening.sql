-- Final hardening - Automation Studio indexes and operational checks
-- This migration is additive. It improves lookup speed for versioning, executions and diagnostics.

SET @idx := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE glpi_plugin_automationstudio_flowversions ADD INDEX idx_automationstudio_flowversions_flow_status (plugin_automationstudio_flows_id, status, version_number)',
    'SELECT 1')
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'glpi_plugin_automationstudio_flowversions'
    AND INDEX_NAME = 'idx_automationstudio_flowversions_flow_status'
);
PREPARE stmt FROM @idx; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE glpi_plugin_automationstudio_executions ADD INDEX idx_automationstudio_executions_status_date (status, date_creation)',
    'SELECT 1')
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'glpi_plugin_automationstudio_executions'
    AND INDEX_NAME = 'idx_automationstudio_executions_status_date'
);
PREPARE stmt FROM @idx; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE glpi_plugin_automationstudio_executionlogs ADD INDEX idx_automationstudio_executionlogs_node_status (node_code, status, created_at)',
    'SELECT 1')
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'glpi_plugin_automationstudio_executionlogs'
    AND INDEX_NAME = 'idx_automationstudio_executionlogs_node_status'
);
PREPARE stmt FROM @idx; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE glpi_plugin_automationstudio_connections ADD INDEX idx_automationstudio_connections_test (last_test_status, last_test_at)',
    'SELECT 1')
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'glpi_plugin_automationstudio_connections'
    AND INDEX_NAME = 'idx_automationstudio_connections_test'
);
PREPARE stmt FROM @idx; EXECUTE stmt; DEALLOCATE PREPARE stmt;
