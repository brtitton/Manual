-- =============================================================================
-- MIGRAÇÃO: paridade de `whatsapp_contratos` com o projeto GLPI (cohab_chamados)
-- =============================================================================
-- Data: 2026-07-10
-- Contexto: o accordion "Contratos Importados" (código já sincronizado do
-- GLPI) referencia colunas que nunca foram criadas neste banco (cohab_auto),
-- causando "Column not found: cpf" ao importar planilha. Esta migração traz
-- whatsapp_contratos para o mesmo shape do GLPI: cpf, status_contrato,
-- retenção por canal, confirmação de recebimento e o enum de status_email
-- atualizado. Idempotente (verifica antes de alterar) — compatível com
-- MySQL 5.7 / 8 / MariaDB. Nenhum DROP/DELETE.
--
-- Como executar (via phpMyAdmin): abra o banco cohab_auto, cole na aba SQL
-- e execute. Faça backup antes.
-- =============================================================================

-- cpf
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'cpf');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `cpf` VARCHAR(20) NULL DEFAULT NULL AFTER `numero_contrato`",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- status_contrato
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'status_contrato');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `status_contrato` VARCHAR(60) NOT NULL DEFAULT '' AFTER `cpf`",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- retido_ate
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'retido_ate');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `retido_ate` DATE NULL DEFAULT NULL",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- retido_wpp_ate
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'retido_wpp_ate');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `retido_wpp_ate` DATE NULL DEFAULT NULL AFTER `retido_ate`",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- retido_email_ate
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'retido_email_ate');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `retido_email_ate` DATE NULL DEFAULT NULL AFTER `retido_wpp_ate`",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- confirmado_em
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'confirmado_em');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `confirmado_em` DATETIME NULL DEFAULT NULL AFTER `retido_email_ate`",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- confirmado_canal
SET @has_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'confirmado_canal');
SET @sql := IF(@has_col = 0,
  "ALTER TABLE `whatsapp_contratos` ADD COLUMN `confirmado_canal` VARCHAR(10) NULL DEFAULT NULL AFTER `confirmado_em`",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- status_email: acrescenta 'aguardando' ao enum
ALTER TABLE `whatsapp_contratos`
  MODIFY COLUMN `status_email` ENUM('pendente','enviado','erro','aguardando')
  NOT NULL DEFAULT 'pendente';

-- Índices de retenção (idempotentes)
SET @has_idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND INDEX_NAME = 'idx_retido_ate');
SET @sql := IF(@has_idx = 0, "ALTER TABLE `whatsapp_contratos` ADD KEY `idx_retido_ate` (`retido_ate`)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND INDEX_NAME = 'idx_retido_wpp_ate');
SET @sql := IF(@has_idx = 0, "ALTER TABLE `whatsapp_contratos` ADD KEY `idx_retido_wpp_ate` (`retido_wpp_ate`)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND INDEX_NAME = 'idx_retido_email_ate');
SET @sql := IF(@has_idx = 0, "ALTER TABLE `whatsapp_contratos` ADD KEY `idx_retido_email_ate` (`retido_email_ate`)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Unicidade (protocolo, numero_contrato) — idempotente. Rode
-- 20260707_0002-equivalente antes se houver duplicata (não há em cohab_auto
-- na data desta migração).
SET @has_idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contratos' AND INDEX_NAME = 'uk_protocolo_contrato');
SET @sql := IF(@has_idx = 0,
  "ALTER TABLE `whatsapp_contratos` ADD UNIQUE KEY `uk_protocolo_contrato` (`protocolo`, `numero_contrato`)",
  "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Tabela email_confirmados (double opt-in) — usada por EmailConfirmados.php,
-- confirmar_recebimento*.php, enviar_email_contrato.php.
CREATE TABLE IF NOT EXISTS `email_confirmados` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`         VARCHAR(150) NOT NULL,
  `confirmado_em` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `canal`         VARCHAR(10)  NULL DEFAULT NULL,
  `ip`            VARCHAR(45)  NULL DEFAULT NULL,
  `origem`        VARCHAR(20)  NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
