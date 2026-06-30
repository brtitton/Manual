-- Evolucao dos formularios dinamicos: grid de usuarios por periodo.
-- Charset padrao: utf8mb4 / utf8mb4_general_ci

CREATE TABLE IF NOT EXISTS `ticket_dynamic_grid_rows` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chamado_id` int unsigned NOT NULL,
  `form_id` int unsigned NOT NULL,
  `field_id` int unsigned NOT NULL,
  `field_key` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `row_index` int unsigned NOT NULL DEFAULT '0',
  `usuario_id` int unsigned DEFAULT NULL,
  `usuario_acesso` varchar(80) COLLATE utf8mb4_general_ci NOT NULL,
  `usuario_nome` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `usuario_email` varchar(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `usuario_matricula` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `usuario_setor` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tipo_registro` varchar(50) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'OUTRO',
  `data_inicio` date NOT NULL,
  `quantidade_dias` int unsigned NOT NULL,
  `data_final` date NOT NULL,
  `observacao` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ticket_dynamic_grid_chamado` (`chamado_id`),
  KEY `idx_ticket_dynamic_grid_form` (`form_id`),
  KEY `idx_ticket_dynamic_grid_field` (`field_id`),
  KEY `idx_ticket_dynamic_grid_usuario_id` (`usuario_id`),
  KEY `idx_ticket_dynamic_grid_usuario_acesso` (`usuario_acesso`),
  KEY `idx_ticket_dynamic_grid_periodo` (`data_inicio`,`data_final`),
  KEY `idx_ticket_dynamic_grid_tipo_periodo` (`tipo_registro`,`data_inicio`,`data_final`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
