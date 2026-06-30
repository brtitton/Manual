-- ============================================================
-- Migração: email_ticket_imports + ticket_logs
-- Data: 2026-06-09
-- Propósito: Suporte ao fluxo n8n → E-mail → Chamado
-- ============================================================

-- Tabela de controle de e-mails importados (deduplicação)
CREATE TABLE IF NOT EXISTS email_ticket_imports (
    id           BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    message_id   VARCHAR(255)     NOT NULL,
    chamado_id   INT UNSIGNED     DEFAULT NULL,
    sender_email VARCHAR(190)     NOT NULL,
    sender_name  VARCHAR(190)     DEFAULT NULL,
    subject      VARCHAR(255)     DEFAULT NULL,
    received_at  DATETIME         DEFAULT NULL,
    processed_at DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status       VARCHAR(30)      NOT NULL DEFAULT 'created',
    payload_hash VARCHAR(64)      DEFAULT NULL,
    error_message TEXT            DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_ticket_imports_message (message_id),
    KEY idx_email_ticket_imports_chamado   (chamado_id),
    KEY idx_email_ticket_imports_sender    (sender_email),
    KEY idx_email_ticket_imports_status    (status),
    KEY idx_email_ticket_imports_processed (processed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabela genérica de logs de ticket (usada por n8n_email_tickets.php)
CREATE TABLE IF NOT EXISTS ticket_logs (
    id          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    ticket_id   INT UNSIGNED     NOT NULL,
    user_id     INT UNSIGNED     DEFAULT NULL,
    action      VARCHAR(80)      NOT NULL,
    description TEXT             DEFAULT NULL,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_logs_ticket (ticket_id),
    KEY idx_ticket_logs_user   (user_id),
    KEY idx_ticket_logs_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
