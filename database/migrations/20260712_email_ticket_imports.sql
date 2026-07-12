-- Migration: tabela de importação de chamados por e-mail (n8n)
-- Anteriormente criada em runtime por includes/api/n8n/n8n_email_tickets.php

CREATE TABLE IF NOT EXISTS email_ticket_imports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    message_id VARCHAR(255) COLLATE utf8mb4_general_ci NOT NULL,
    chamado_id INT UNSIGNED DEFAULT NULL,
    sender_email VARCHAR(190) COLLATE utf8mb4_general_ci NOT NULL,
    sender_name VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
    subject VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
    received_at DATETIME DEFAULT NULL,
    processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'created',
    payload_hash VARCHAR(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
    error_message TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_ticket_imports_message (message_id),
    KEY idx_email_ticket_imports_chamado (chamado_id),
    KEY idx_email_ticket_imports_sender (sender_email),
    KEY idx_email_ticket_imports_status (status),
    KEY idx_email_ticket_imports_processed (processed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
