-- Migration: tabelas de respostas e histórico de migração de formulários dinâmicos
-- Anteriormente criadas em runtime por includes/api/formularios/admin_dynamic_form_migrations.php

CREATE TABLE IF NOT EXISTS ticket_dynamic_answers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    form_id INT UNSIGNED NOT NULL,
    field_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(120) NOT NULL,
    value_text TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_ticket_dynamic_answers_chamado (chamado_id),
    INDEX idx_ticket_dynamic_answers_form (form_id),
    INDEX idx_ticket_dynamic_answers_field (field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS ticket_dynamic_migrations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    form_id INT UNSIGNED NOT NULL,
    migrated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    migrated_by INT UNSIGNED DEFAULT NULL,
    status VARCHAR(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'migrated',
    notes TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_form_migration (chamado_id, form_id),
    KEY idx_ticket_dynamic_migrations_form (form_id),
    KEY idx_ticket_dynamic_migrations_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
