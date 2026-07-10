-- Migration: Retencao SEPARADA por canal (WhatsApp e E-mail) em whatsapp_contratos.
-- Contexto: hoje existe so `retido_ate` (generico). Um link enviado por WhatsApp
-- nao tem como reter o contrato, e nao ha como reter so o canal de e-mail.
-- Campos adicionados:
--   retido_wpp_ate   (DATE NULL) — retido para reenvio por WhatsApp ate esta data
--   retido_email_ate (DATE NULL) — retido para reenvio por E-mail ate esta data
--   confirmado_canal (VARCHAR)   — canal em que o titular confirmou (wpp|email)
-- `retido_ate` antigo permanece por compatibilidade (nao removido nesta migracao).

SET @schema_name = DATABASE();

-- retido_wpp_ate
SET @has_col = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='whatsapp_contratos' AND COLUMN_NAME='retido_wpp_ate');
SET @sql = IF(@has_col=0,
  'ALTER TABLE `whatsapp_contratos` ADD COLUMN `retido_wpp_ate` DATE NULL DEFAULT NULL AFTER `retido_ate`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- retido_email_ate
SET @has_col = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='whatsapp_contratos' AND COLUMN_NAME='retido_email_ate');
SET @sql = IF(@has_col=0,
  'ALTER TABLE `whatsapp_contratos` ADD COLUMN `retido_email_ate` DATE NULL DEFAULT NULL AFTER `retido_wpp_ate`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- confirmado_canal
SET @has_col = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='whatsapp_contratos' AND COLUMN_NAME='confirmado_canal');
SET @sql = IF(@has_col=0,
  'ALTER TABLE `whatsapp_contratos` ADD COLUMN `confirmado_canal` VARCHAR(10) NULL DEFAULT NULL AFTER `confirmado_em`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Indices para os filtros de retencao por canal
SET @has_idx = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='whatsapp_contratos' AND INDEX_NAME='idx_retido_wpp_ate');
SET @sql = IF(@has_idx=0,
  'CREATE INDEX `idx_retido_wpp_ate` ON `whatsapp_contratos` (`retido_wpp_ate`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_idx = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA=@schema_name AND TABLE_NAME='whatsapp_contratos' AND INDEX_NAME='idx_retido_email_ate');
SET @sql = IF(@has_idx=0,
  'CREATE INDEX `idx_retido_email_ate` ON `whatsapp_contratos` (`retido_email_ate`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
