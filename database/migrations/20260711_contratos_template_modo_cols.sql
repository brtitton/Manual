-- Migration: Adiciona colunas anexo_modo e link_modo em contratos_email_template.
--
-- O codigo PHP (salvar_template.php / enviar_email_contrato.php) ja envia e le
-- esses campos, mas eles nao existiam na migration original de
-- 20260704_0002_contratos_email_template.sql, causando erro 500 ao salvar um
-- template.

SET @schema_name = DATABASE();

-- anexo_modo: 'fixo' (arquivo fixo do template) ou 'contrato' (PDF do contrato)
SET @has_anexo_modo = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'anexo_modo'
);
SET @sql = IF(
  @has_anexo_modo = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `anexo_modo` ENUM('fixo','contrato') NOT NULL DEFAULT 'fixo' AFTER `arquivo_anexo`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- link_modo: 'fixo' (URL fixa do template) ou 'contrato' (link do PDF do contrato)
SET @has_link_modo = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'link_modo'
);
SET @sql = IF(
  @has_link_modo = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `link_modo` ENUM('fixo','contrato') NOT NULL DEFAULT 'fixo' AFTER `link_externo`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
