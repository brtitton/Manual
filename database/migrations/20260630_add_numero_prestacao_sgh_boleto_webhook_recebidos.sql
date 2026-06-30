-- Migration: adiciona coluna numero_prestacao em sgh_boleto_webhook_recebidos
-- Compativel com MySQL 5.7 (nao usa ADD COLUMN IF NOT EXISTS)
-- Banco: cohab_auto

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

SELECT COUNT(*) INTO @col_exists
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name = 'sgh_boleto_webhook_recebidos'
  AND column_name = 'numero_prestacao';

SET @sql = IF(@col_exists = 0,
    "ALTER TABLE `sgh_boleto_webhook_recebidos` ADD COLUMN `numero_prestacao` VARCHAR(30) NOT NULL DEFAULT ''",
    "SELECT 'Coluna numero_prestacao ja existe' AS mensagem"
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET FOREIGN_KEY_CHECKS = 1;
