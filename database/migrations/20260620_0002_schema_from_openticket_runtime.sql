-- Migração: Move schemas de runtime (openticket.php) para migration permanente
-- Antes: CREATE TABLE IF NOT EXISTS executava em toda requisição de abertura de chamado
-- Depois: ensure* functions usam static guard e nunca mais executam CREATE/ALTER em runtime

-- ticket_dynamic_grid_rows (campo grid de afastamento/férias nos formulários dinâmicos)
CREATE TABLE IF NOT EXISTS ticket_dynamic_grid_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    form_id INT UNSIGNED NOT NULL,
    field_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    row_index INT UNSIGNED NOT NULL DEFAULT 0,
    usuario_id INT UNSIGNED NULL,
    usuario_acesso VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
    usuario_nome VARCHAR(150) COLLATE utf8mb4_general_ci NOT NULL,
    usuario_email VARCHAR(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
    usuario_matricula VARCHAR(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
    usuario_setor VARCHAR(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
    tipo_registro VARCHAR(50) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'OUTRO',
    data_inicio DATE NOT NULL,
    quantidade_dias INT UNSIGNED NOT NULL,
    data_final DATE NOT NULL,
    observacao TEXT COLLATE utf8mb4_general_ci DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_dynamic_grid_chamado (chamado_id),
    KEY idx_ticket_dynamic_grid_form (form_id),
    KEY idx_ticket_dynamic_grid_field (field_id),
    KEY idx_ticket_dynamic_grid_usuario_id (usuario_id),
    KEY idx_ticket_dynamic_grid_usuario_acesso (usuario_acesso),
    KEY idx_ticket_dynamic_grid_periodo (data_inicio, data_final),
    KEY idx_ticket_dynamic_grid_tipo_periodo (tipo_registro, data_inicio, data_final)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ticket_dynamic_asset_grid_rows (campo grid de patrimônio/remanejamento de ativo)
CREATE TABLE IF NOT EXISTS ticket_dynamic_asset_grid_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    chamado_id INT UNSIGNED NOT NULL,
    form_id INT UNSIGNED NOT NULL,
    field_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(120) COLLATE utf8mb4_general_ci NOT NULL,
    row_index INT UNSIGNED NOT NULL DEFAULT 0,
    usuario_id INT UNSIGNED NULL,
    usuario_nome VARCHAR(150) COLLATE utf8mb4_general_ci NOT NULL,
    usuario_acesso VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
    usuario_email VARCHAR(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
    patrimonio VARCHAR(60) COLLATE utf8mb4_general_ci NOT NULL,
    mac_address VARCHAR(40) COLLATE utf8mb4_general_ci NOT NULL,
    estacao_origem VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
    ponto_rede_origem VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
    estacao_destino VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
    ponto_rede_destino VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
    telefone VARCHAR(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ticket_asset_grid_chamado (chamado_id),
    KEY idx_ticket_asset_grid_form (form_id),
    KEY idx_ticket_asset_grid_field (field_id),
    KEY idx_ticket_asset_grid_usuario_id (usuario_id),
    KEY idx_ticket_asset_grid_usuario_acesso (usuario_acesso),
    KEY idx_ticket_asset_grid_patrimonio (patrimonio),
    KEY idx_ticket_asset_grid_origem_destino (estacao_origem, estacao_destino)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tipo Usuário Novo: acessos configuráveis
CREATE TABLE IF NOT EXISTS novo_usuario_acessos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    exige_perfil TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    ordem INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tipo Usuário Novo: dados do formulário de solicitação
CREATE TABLE IF NOT EXISTS chamado_novo_usuario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    nome VARCHAR(200) NOT NULL,
    cargo VARCHAR(200),
    cpf VARCHAR(20),
    matricula VARCHAR(50),
    email_pessoal VARCHAR(200),
    telefone VARCHAR(30),
    concorda_email VARCHAR(3) DEFAULT 'nao',
    concorda_tel VARCHAR(3) DEFAULT 'nao',
    trabalhou_camg TINYINT(1) NOT NULL DEFAULT 0,
    usuario_camg VARCHAR(100),
    setor VARCHAR(200),
    tipo_funcionario VARCHAR(50) DEFAULT 'empregado',
    possui_masp TINYINT(1) NOT NULL DEFAULT 0,
    numero_masp VARCHAR(50),
    termo_aceito TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tipo Usuário Novo: acessos solicitados por chamado
CREATE TABLE IF NOT EXISTS chamado_acessos_solicitados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    acesso_id INT NOT NULL,
    acesso_nome VARCHAR(100),
    perfil_solicitado VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ticket_types: colunas de visibilidade por grupo/usuário
SET @col = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ticket_types' AND COLUMN_NAME='visibility_mode');
SET @sql = IF(@col=0, "ALTER TABLE ticket_types ADD COLUMN visibility_mode VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all' AFTER color", 'SELECT 1');
PREPARE _s FROM @sql; EXECUTE _s; DEALLOCATE PREPARE _s;

SET @col = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ticket_types' AND COLUMN_NAME='visibility_groups');
SET @sql = IF(@col=0, 'ALTER TABLE ticket_types ADD COLUMN visibility_groups VARCHAR(255) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_mode', 'SELECT 1');
PREPARE _s FROM @sql; EXECUTE _s; DEALLOCATE PREPARE _s;

SET @col = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ticket_types' AND COLUMN_NAME='visibility_users');
SET @sql = IF(@col=0, 'ALTER TABLE ticket_types ADD COLUMN visibility_users TEXT COLLATE utf8mb4_general_ci DEFAULT NULL AFTER visibility_groups', 'SELECT 1');
PREPARE _s FROM @sql; EXECUTE _s; DEALLOCATE PREPARE _s;

-- Tipo padrão "Usuário Novo" (não sobrescreve se já existir)
INSERT INTO ticket_types (name, icon, color, is_active, sort_order)
SELECT 'Usuário Novo', 'person_add', '#2563eb', 1, 99
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ticket_types WHERE name = 'Usuário Novo');
