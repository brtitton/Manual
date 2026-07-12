-- Migration: tabela de pesquisa de satisfação de chamados
-- Anteriormente criada em runtime por includes/api/chamados/v2_satisfaction.php

CREATE TABLE IF NOT EXISTS ticket_satisfaction (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT UNSIGNED NOT NULL,
    nota TINYINT UNSIGNED NOT NULL,
    comentario TEXT NULL,
    token_hash VARCHAR(128) NOT NULL,
    respondido_em DATETIME NULL,
    enviado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ts_token (token_hash),
    INDEX idx_ts_chamado (chamado_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
