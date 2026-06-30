-- ============================================================
--  20260612 — chamados.emails_cc
--  Armazena CSV de endereços que receberão cópia das notificações
--  do chamado (configurado pelo solicitante na abertura).
--  Máximo 10 endereços (validado no backend), total <= 500 chars.
--
--  Compatível MySQL 5.7+ (sem IF NOT EXISTS em ALTER):
--    SELECT COUNT(*) INTO @c
--    FROM information_schema.COLUMNS
--    WHERE TABLE_SCHEMA = DATABASE()
--      AND TABLE_NAME = 'chamados'
--      AND COLUMN_NAME = 'emails_cc';
--    SET @sql := IF(@c = 0,
--      'ALTER TABLE chamados ADD COLUMN emails_cc VARCHAR(500) DEFAULT NULL AFTER tags',
--      'SELECT ''Coluna emails_cc já existe''');
--    PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
-- ============================================================

SELECT COUNT(*) INTO @c
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'chamados'
  AND COLUMN_NAME = 'emails_cc';

SET @sql := IF(@c = 0,
    'ALTER TABLE chamados ADD COLUMN emails_cc VARCHAR(500) DEFAULT NULL AFTER tags',
    'SELECT ''Coluna emails_cc já existe''');

PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
