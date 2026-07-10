-- Migration: aumenta o tamanho de api_key_mask para suportar chaves longas
-- Compativel com MySQL 5.7+ e MySQL 8.0+.

SET @col_type = (
    SELECT DATA_TYPE
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name = 'automation_agents'
       AND column_name = 'api_key_mask'
);

SET @alter_sql = IF(@col_type IS NOT NULL,
    'ALTER TABLE automation_agents MODIFY COLUMN api_key_mask VARCHAR(80) NULL',
    'SELECT 1'
);

PREPARE alter_mask FROM @alter_sql;
EXECUTE alter_mask;
DEALLOCATE PREPARE alter_mask;
