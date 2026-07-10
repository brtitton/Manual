-- Migration: Adiciona retencao temporaria de contratos apos envio (2a carga)
-- Tabela alterada: whatsapp_contratos
-- Campo adicionado: retido_ate (DATE NULL) — enquanto >= CURDATE(), o contrato
-- fica fora da fila de reencaminhamento e bloqueado para reenvio/edicao de
-- vinculo de PDF. Volta sozinho para a fila quando a data passa (comparacao
-- por data, sem job/cron necessario). Reaproveita a semantica de
-- link_exp_date: um contrato so fica retido enquanto o link do boleto
-- (ja existente) ainda for valido.

SET @schema_name = DATABASE();

SET @has_retido_ate = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'whatsapp_contratos'
    AND COLUMN_NAME = 'retido_ate'
);

SET @sql = IF(
  @has_retido_ate = 0,
  'ALTER TABLE `whatsapp_contratos` ADD COLUMN `retido_ate` DATE NULL DEFAULT NULL AFTER `link_exp_date`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_idx_retido = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'whatsapp_contratos'
    AND INDEX_NAME = 'idx_retido_ate'
);

SET @sql = IF(
  @has_idx_retido = 0,
  'CREATE INDEX `idx_retido_ate` ON `whatsapp_contratos` (`retido_ate`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
