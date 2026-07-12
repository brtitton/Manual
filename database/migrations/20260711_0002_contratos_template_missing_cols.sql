-- Migration: Adiciona colunas faltantes em contratos_email_template.
--
-- Em algumas instalacoes a migration 20260704_0002_contratos_email_template.sql
-- nao foi aplicada completamente, deixando a tabela sem canal, protocolo_tipo,
-- link_externo e/ou link_modo. Este script adiciona todas de forma idempotente.

SET @schema_name = DATABASE();

-- canal: escopo do template (email ou whatsapp)
SET @has_col = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'canal'
);
SET @sql = IF(
  @has_col = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `canal` ENUM('email','whatsapp') NOT NULL DEFAULT 'email' AFTER `nome`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- protocolo_tipo: escopo por tipo de protocolo (0015/fiducial/vazio=qualquer)
SET @has_col = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'protocolo_tipo'
);
SET @sql = IF(
  @has_col = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `protocolo_tipo` VARCHAR(20) NOT NULL DEFAULT '' AFTER `canal`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- link_externo: URL fixa quando link_modo = 'fixo'
SET @has_col = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'link_externo'
);
SET @sql = IF(
  @has_col = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `link_externo` VARCHAR(500) NOT NULL DEFAULT '' AFTER `anexo_modo`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- link_modo: 'fixo' (URL fixa do template) ou 'contrato' (link do PDF do contrato)
SET @has_col = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'link_modo'
);
SET @sql = IF(
  @has_col = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `link_modo` ENUM('fixo','contrato') NOT NULL DEFAULT 'fixo' AFTER `link_externo`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
