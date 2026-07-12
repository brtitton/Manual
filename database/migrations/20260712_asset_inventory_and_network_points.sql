-- Migration: tabelas de catálogo técnico (ativos e pontos de rede)
-- Anteriormente criadas em runtime por includes/api/admin/admin_technical_catalogs.php

CREATE TABLE IF NOT EXISTS asset_inventory (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patrimonio VARCHAR(60) COLLATE utf8mb4_general_ci NOT NULL,
    mac_address VARCHAR(40) COLLATE utf8mb4_general_ci NOT NULL,
    descricao VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
    tipo_equipamento VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_asset_inventory_patrimonio (patrimonio),
    KEY idx_asset_inventory_mac (mac_address),
    KEY idx_asset_inventory_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS network_points (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    estacao VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
    ponto_rede VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
    descricao VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_network_points_estacao (estacao),
    KEY idx_network_points_ponto (ponto_rede),
    KEY idx_network_points_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
