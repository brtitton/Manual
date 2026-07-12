-- Migration: colunas de catálogo e visibilidade em ticket_types
-- Anteriormente criadas/verificadas em runtime por includes/api/tipos_chamado/ticket_types_api.php

-- description
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'description'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN description TEXT DEFAULT NULL AFTER name",
    "SELECT 'coluna description ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- responsible_group
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'responsible_group'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN responsible_group VARCHAR(100) DEFAULT NULL AFTER color",
    "SELECT 'coluna responsible_group ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- visibility_mode
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'visibility_mode'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN visibility_mode VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all' AFTER responsible_group",
    "SELECT 'coluna visibility_mode ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- visibility_groups
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'visibility_groups'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN visibility_groups VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_mode",
    "SELECT 'coluna visibility_groups ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- visibility_users
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'visibility_users'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN visibility_users TEXT COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_groups",
    "SELECT 'coluna visibility_users ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- form_type
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'form_type'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN form_type VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER visibility_users",
    "SELECT 'coluna form_type ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- dynamic_form_id
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'dynamic_form_id'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN dynamic_form_id INT DEFAULT NULL AFTER form_type",
    "SELECT 'coluna dynamic_form_id ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- allow_confidential
SET @exists_col := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ticket_types'
      AND COLUMN_NAME = 'allow_confidential'
);
SET @sql_col := IF(@exists_col = 0,
    "ALTER TABLE ticket_types ADD COLUMN allow_confidential TINYINT(1) NOT NULL DEFAULT 1 AFTER dynamic_form_id",
    "SELECT 'coluna allow_confidential ja existe' AS info"
);
PREPARE stmt_col FROM @sql_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;
