-- Estrutura paralela para Formularios Dinamicos
-- Charset padrao: utf8mb4 / utf8mb4_general_ci
-- Tipos de campo suportados pela aplicacao:
-- text, textarea, cpf, email, phone, number, boolean, select, multiaccess, user_period_grid, date, file

CREATE TABLE IF NOT EXISTS `dynamic_forms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) COLLATE utf8mb4_general_ci NOT NULL,
  `description` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ticket_type_id` int DEFAULT NULL,
  `ticket_motive_id` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dynamic_forms_type` (`ticket_type_id`),
  KEY `idx_dynamic_forms_motive` (`ticket_motive_id`),
  KEY `idx_dynamic_forms_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `dynamic_form_fields` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `label` varchar(160) COLLATE utf8mb4_general_ci NOT NULL,
  `field_key` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `field_type` varchar(40) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'text',
  `placeholder` varchar(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `input_mask` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `help_text` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `show_if_field_id` int unsigned DEFAULT NULL,
  `show_if_value` varchar(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dynamic_field_key` (`form_id`,`field_key`),
  KEY `idx_dynamic_fields_form` (`form_id`,`sort_order`),
  CONSTRAINT `fk_dynamic_fields_form`
    FOREIGN KEY (`form_id`) REFERENCES `dynamic_forms` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `dynamic_form_fields`
  ADD COLUMN IF NOT EXISTS `input_mask` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL
  AFTER `placeholder`;

CREATE TABLE IF NOT EXISTS `dynamic_form_field_options` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `field_id` int unsigned NOT NULL,
  `option_label` varchar(160) COLLATE utf8mb4_general_ci NOT NULL,
  `option_value` varchar(160) COLLATE utf8mb4_general_ci NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `idx_dynamic_options_field` (`field_id`,`sort_order`),
  CONSTRAINT `fk_dynamic_options_field`
    FOREIGN KEY (`field_id`) REFERENCES `dynamic_form_fields` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `ticket_dynamic_answers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `chamado_id` int unsigned NOT NULL,
  `form_id` int unsigned NOT NULL,
  `field_id` int unsigned NOT NULL,
  `field_key` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `value_text` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ticket_dynamic_answers_chamado` (`chamado_id`),
  KEY `idx_ticket_dynamic_answers_form` (`form_id`),
  KEY `idx_ticket_dynamic_answers_field` (`field_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
