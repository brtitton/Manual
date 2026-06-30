-- Estrutura de apoio para grid dinamica de usuarios, equipamentos, rede e telefone.
-- Charset padrao do projeto: utf8mb4 / utf8mb4_general_ci.

CREATE TABLE IF NOT EXISTS `asset_inventory` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `patrimonio` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `mac_address` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `descricao` varchar(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tipo_equipamento` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asset_inventory_patrimonio` (`patrimonio`),
  KEY `idx_asset_inventory_mac` (`mac_address`),
  KEY `idx_asset_inventory_ativo` (`ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `network_points` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `estacao` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `ponto_rede` varchar(80) COLLATE utf8mb4_general_ci NOT NULL,
  `descricao` varchar(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_network_points_estacao` (`estacao`),
  KEY `idx_network_points_ponto` (`ponto_rede`),
  KEY `idx_network_points_ativo` (`ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `ticket_dynamic_asset_grid_rows` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `chamado_id` int(10) unsigned NOT NULL,
  `form_id` int(10) unsigned NOT NULL,
  `field_id` int(10) unsigned NOT NULL,
  `field_key` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `row_index` int(10) unsigned NOT NULL DEFAULT '0',
  `usuario_id` int(10) unsigned DEFAULT NULL,
  `usuario_nome` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `usuario_acesso` varchar(80) COLLATE utf8mb4_general_ci NOT NULL,
  `usuario_email` varchar(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `patrimonio` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `mac_address` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `estacao_origem` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `ponto_rede_origem` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `estacao_destino` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `ponto_rede_destino` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `telefone` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ticket_asset_grid_chamado` (`chamado_id`),
  KEY `idx_ticket_asset_grid_form` (`form_id`),
  KEY `idx_ticket_asset_grid_field` (`field_id`),
  KEY `idx_ticket_asset_grid_usuario` (`usuario_id`),
  KEY `idx_ticket_asset_grid_patrimonio` (`patrimonio`),
  KEY `idx_ticket_asset_grid_estacao_origem` (`estacao_origem`),
  KEY `idx_ticket_asset_grid_estacao_destino` (`estacao_destino`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
