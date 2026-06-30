-- ============================================================
-- MIGRAÇÃO: Chamados V2
-- Execução segura: apenas ADD, nunca DROP ou ALTER destrutivo
-- ============================================================

-- 1. Templates de resposta rápida para atendentes
CREATE TABLE IF NOT EXISTS ticket_response_templates (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo      VARCHAR(120)  NOT NULL,
    conteudo    TEXT          NOT NULL,
    tipo        ENUM('geral','fechamento','aguardando','pendente') DEFAULT 'geral',
    criado_por  INT UNSIGNED  NULL,
    ativo       TINYINT(1)    NOT NULL DEFAULT 1,
    created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_trt_tipo  (tipo),
    INDEX idx_trt_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Feedback de satisfação pós-fechamento
CREATE TABLE IF NOT EXISTS ticket_satisfaction (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chamado_id    INT UNSIGNED NOT NULL,
    nota          TINYINT UNSIGNED NOT NULL CHECK (nota BETWEEN 1 AND 5),
    comentario    TEXT         NULL,
    token_hash    VARCHAR(128) NOT NULL UNIQUE,
    respondido_em DATETIME     NULL,
    enviado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ts_chamado (chamado_id),
    CONSTRAINT fk_ts_chamado FOREIGN KEY (chamado_id)
        REFERENCES chamados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Colunas adicionais em chamados (todas com IF NOT EXISTS via procedure)
-- PHP irá executar via SHOW COLUMNS — veja migration_chamados_v2.php

-- 4. Índice fulltext para busca rápida (ignorado se já existir)
-- Também executado via PHP para não quebrar em MySQL < 5.7
