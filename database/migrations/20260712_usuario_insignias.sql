-- Migration: tabela de insignias de usuários
-- Anteriormente criada em runtime por includes/api/admin/api_admin_terminal.php

CREATE TABLE IF NOT EXISTS usuario_insignias (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT UNSIGNED NOT NULL,
    insignia VARCHAR(80) NOT NULL,
    criado_por INT UNSIGNED DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuario_insignia (usuario_id, insignia),
    KEY idx_usuario_insignias_usuario (usuario_id),
    KEY idx_usuario_insignias_insignia (insignia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
