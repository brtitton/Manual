-- Migration: tabela de templates de resposta de chamados
-- Anteriormente criada em runtime por includes/api/chamados/v2_templates.php

CREATE TABLE IF NOT EXISTS ticket_response_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(120) NOT NULL,
    conteudo TEXT NOT NULL,
    tipo ENUM('geral','fechamento','aguardando','pendente') DEFAULT 'geral',
    ticket_type_id INT UNSIGNED NULL,
    criado_por INT UNSIGNED NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
