-- Migration: tabela de acessos do formulário "novo usuário"
-- Anteriormente criada em runtime por includes/api/usuarios/novo_usuario_acessos.php

CREATE TABLE IF NOT EXISTS novo_usuario_acessos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    exige_perfil TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    ordem INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
