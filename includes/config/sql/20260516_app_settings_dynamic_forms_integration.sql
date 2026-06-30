CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  `setting_group` varchar(80) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'general',
  `description` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  KEY `idx_app_settings_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`, `description`)
VALUES
  ('dynamic_forms_open_ticket_enabled', '0', 'dynamic_forms', 'Ativa a renderização de formulários dinâmicos na abertura de chamado')
ON DUPLICATE KEY UPDATE
  `setting_group` = VALUES(`setting_group`),
  `description` = VALUES(`description`);
