-- GLPI 2026 - Correção crítica de preferências do usuário
-- Cria a tabela usada por includes/api/preferences/* e pelo tema personalizado.
-- Padrão oficial: utf8mb4 COLLATE utf8mb4_general_ci.

CREATE TABLE IF NOT EXISTS `user_preferences` (
    `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT(11) UNSIGNED NOT NULL,
    `preference_key` VARCHAR(50) NOT NULL,
    `preference_value` VARCHAR(255) NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_user_preference` (`user_id`, `preference_key`),
    KEY `idx_user_id` (`user_id`),
    KEY `idx_preference_key` (`preference_key`),
    CONSTRAINT `fk_user_preferences_user`
        FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
