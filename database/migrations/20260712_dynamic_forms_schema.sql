-- Migration: tabelas de formulários dinâmicos
-- Anteriormente criadas/alteradas em runtime por includes/api/formularios/admin_dynamic_forms.php

CREATE TABLE IF NOT EXISTS dynamic_forms (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    ticket_type_id INT NULL,
    ticket_motive_id INT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    show_standard_subject TINYINT(1) NOT NULL DEFAULT 1,
    show_standard_description TINYINT(1) NOT NULL DEFAULT 1,
    show_standard_attachment TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_dynamic_forms_type (ticket_type_id),
    INDEX idx_dynamic_forms_motive (ticket_motive_id),
    INDEX idx_dynamic_forms_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE dynamic_forms
    ADD COLUMN IF NOT EXISTS show_standard_subject TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active,
    ADD COLUMN IF NOT EXISTS show_standard_description TINYINT(1) NOT NULL DEFAULT 1 AFTER show_standard_subject,
    ADD COLUMN IF NOT EXISTS show_standard_attachment TINYINT(1) NOT NULL DEFAULT 1 AFTER show_standard_description;

CREATE TABLE IF NOT EXISTS dynamic_form_fields (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_id INT UNSIGNED NOT NULL,
    label VARCHAR(160) NOT NULL,
    field_key VARCHAR(120) NOT NULL,
    field_type VARCHAR(40) NOT NULL DEFAULT 'text',
    placeholder VARCHAR(190) NULL,
    help_text VARCHAR(255) NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    show_if_field_id INT UNSIGNED NULL,
    show_if_value VARCHAR(190) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dynamic_field_key (form_id, field_key),
    INDEX idx_dynamic_fields_form (form_id, sort_order),
    CONSTRAINT fk_dynamic_fields_form
        FOREIGN KEY (form_id) REFERENCES dynamic_forms(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE dynamic_form_fields
    ADD COLUMN IF NOT EXISTS input_mask VARCHAR(120) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER placeholder,
    ADD COLUMN IF NOT EXISTS layout_width VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'half' AFTER input_mask;

CREATE TABLE IF NOT EXISTS dynamic_form_field_options (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    field_id INT UNSIGNED NOT NULL,
    option_label VARCHAR(160) NOT NULL,
    option_value VARCHAR(160) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    INDEX idx_dynamic_options_field (field_id, sort_order),
    CONSTRAINT fk_dynamic_options_field
        FOREIGN KEY (field_id) REFERENCES dynamic_form_fields(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS dynamic_form_motives (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_id INT UNSIGNED NOT NULL,
    ticket_motive_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dynamic_form_motive (form_id, ticket_motive_id),
    KEY idx_dynamic_form_motives_form (form_id),
    KEY idx_dynamic_form_motives_motive (ticket_motive_id),
    CONSTRAINT fk_dynamic_form_motives_form
        FOREIGN KEY (form_id) REFERENCES dynamic_forms(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Migração de dados: ticket_motive_id único (legado) para relacionamento N:N
INSERT IGNORE INTO dynamic_form_motives (form_id, ticket_motive_id)
SELECT id, ticket_motive_id
FROM dynamic_forms
WHERE ticket_motive_id IS NOT NULL
  AND ticket_motive_id > 0;
