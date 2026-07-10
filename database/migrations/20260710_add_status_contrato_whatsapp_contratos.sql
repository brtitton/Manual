-- =============================================================================
-- MIGRAÇÃO: adiciona a coluna `status_contrato` em `whatsapp_contratos`
-- =============================================================================
-- Data: 2026-07-10
-- Objetivo: novo campo independente de status do contrato (texto livre),
--           importado pela planilha de CPF (6ª coluna STATUS) ou editado
--           manualmente na grid. Não tem relação com `status_email`.
--
-- Compatível com MySQL 5.7 / MySQL 8 / MariaDB. Idempotente: verifica a
-- existência da coluna antes de adicionar (pode ser reexecutado sem erro).
--
-- Como executar (via phpMyAdmin): abra o banco cohab_chamados, cole na aba SQL
-- e execute. Faça backup antes.
-- =============================================================================

SET @exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'whatsapp_contratos'
      AND COLUMN_NAME  = 'status_contrato'
);

SET @sql := IF(@exists = 0,
    "ALTER TABLE `whatsapp_contratos` ADD COLUMN `status_contrato` VARCHAR(60) NOT NULL DEFAULT '' AFTER `cpf`",
    "SELECT 'coluna status_contrato ja existe' AS info"
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
