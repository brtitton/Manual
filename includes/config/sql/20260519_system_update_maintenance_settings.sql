INSERT INTO `app_settings` (`setting_key`, `setting_value`, `setting_group`, `description`)
VALUES
    ('system_maintenance_enabled', '0', 'system_update', 'Modo manutenção controlado pela atualização do sistema.'),
    ('system_maintenance_message', 'Sistema em atualização. Tente novamente em alguns minutos.', 'system_update', 'Mensagem exibida durante manutenção.')
ON DUPLICATE KEY UPDATE
    `setting_group` = VALUES(`setting_group`),
    `description` = VALUES(`description`);
