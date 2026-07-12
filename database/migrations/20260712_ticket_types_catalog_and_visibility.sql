-- Migration: colunas de catálogo e visibilidade em ticket_types
-- Anteriormente criadas/verificadas em runtime por includes/api/tipos_chamado/ticket_types_api.php

ALTER TABLE ticket_types
    ADD COLUMN IF NOT EXISTS description TEXT DEFAULT NULL AFTER name,
    ADD COLUMN IF NOT EXISTS responsible_group VARCHAR(100) DEFAULT NULL AFTER color,
    ADD COLUMN IF NOT EXISTS visibility_mode VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all' AFTER responsible_group,
    ADD COLUMN IF NOT EXISTS visibility_groups VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_mode,
    ADD COLUMN IF NOT EXISTS visibility_users TEXT COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_groups,
    ADD COLUMN IF NOT EXISTS form_type VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER visibility_users,
    ADD COLUMN IF NOT EXISTS dynamic_form_id INT DEFAULT NULL AFTER form_type,
    ADD COLUMN IF NOT EXISTS allow_confidential TINYINT(1) NOT NULL DEFAULT 1 AFTER dynamic_form_id;
