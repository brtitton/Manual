-- ============================================================
-- MIGRAÇÃO: Histórico avançado de chamados
-- Rastreia cada evento: status, atribuição, comentário, etc.
-- ============================================================

CREATE TABLE IF NOT EXISTS ticket_history (
    id          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    chamado_id  INT UNSIGNED     NOT NULL,
    user_id     INT UNSIGNED     NULL,
    user_name   VARCHAR(120)     NOT NULL DEFAULT 'Sistema',
    action_type VARCHAR(50)      NOT NULL DEFAULT 'comment',
    -- Valores: creation | status_change | assignment | comment | attachment
    --          dynamic_form | sla_alert | note | reopen | close
    old_value   TEXT             NULL,
    new_value   TEXT             NULL,
    extra_data  TEXT             NULL,   -- JSON com dados extras
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_th_chamado    (chamado_id),
    KEY idx_th_user       (user_id),
    KEY idx_th_action     (action_type),
    KEY idx_th_created    (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
