-- Migration: Atualiza webhook COHAB/SGH boletos para a especificacao oficial
-- Tabela alterada: sgh_boleto_webhook_recebidos
-- Campos adicionados: numero_prestacao, cidade

SET @schema_name = DATABASE();

SET @has_numero_prestacao = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'sgh_boleto_webhook_recebidos'
    AND COLUMN_NAME = 'numero_prestacao'
);

SET @sql = IF(
  @has_numero_prestacao = 0,
  'ALTER TABLE `sgh_boleto_webhook_recebidos` ADD COLUMN `numero_prestacao` VARCHAR(30) NOT NULL DEFAULT '''' AFTER `telefone_digits`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_cidade = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'sgh_boleto_webhook_recebidos'
    AND COLUMN_NAME = 'cidade'
);

SET @sql = IF(
  @has_cidade = 0,
  'ALTER TABLE `sgh_boleto_webhook_recebidos` ADD COLUMN `cidade` VARCHAR(120) NOT NULL DEFAULT '''' AFTER `numero_prestacao`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_idx_prestacao = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'sgh_boleto_webhook_recebidos'
    AND INDEX_NAME = 'idx_sgh_boleto_prestacao'
);

SET @sql = IF(
  @has_idx_prestacao = 0,
  'CREATE INDEX `idx_sgh_boleto_prestacao` ON `sgh_boleto_webhook_recebidos` (`numero_prestacao`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_idx_cidade = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'sgh_boleto_webhook_recebidos'
    AND INDEX_NAME = 'idx_sgh_boleto_cidade'
);

SET @sql = IF(
  @has_idx_cidade = 0,
  'CREATE INDEX `idx_sgh_boleto_cidade` ON `sgh_boleto_webhook_recebidos` (`cidade`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
