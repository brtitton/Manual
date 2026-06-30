-- Evolucao de formularios dinamicos:
-- 1) visibilidade de tipos de chamado por grupo de usuario
-- 2) controle de migracao de chamados antigos para respostas dinamicas
-- Charset padrao: utf8mb4 / utf8mb4_general_ci

ALTER TABLE `ticket_types`
  ADD COLUMN IF NOT EXISTS `visibility_mode` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'all' AFTER `color`,
  ADD COLUMN IF NOT EXISTS `visibility_groups` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER `visibility_mode`;

CREATE TABLE IF NOT EXISTS `ticket_dynamic_migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `chamado_id` int unsigned NOT NULL,
  `form_id` int unsigned NOT NULL,
  `migrated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `migrated_by` int unsigned DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'migrated',
  `notes` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_form_migration` (`chamado_id`,`form_id`),
  KEY `idx_ticket_dynamic_migrations_form` (`form_id`),
  KEY `idx_ticket_dynamic_migrations_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
