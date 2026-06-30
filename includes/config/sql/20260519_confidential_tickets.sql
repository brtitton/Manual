-- Chamados sigilosos
-- Execute uma vez em ambientes onde a aplicacao nao tenha permissao para ajustar o schema automaticamente.
-- Padrao: utf8mb4_general_ci

ALTER TABLE `chamados`
  ADD COLUMN `is_confidential` TINYINT(1) NOT NULL DEFAULT 0 AFTER `anexo`,
  ADD COLUMN `confidential_created_by` INT NULL AFTER `is_confidential`,
  ADD COLUMN `confidential_created_at` DATETIME NULL AFTER `confidential_created_by`;

CREATE TABLE IF NOT EXISTS `ticket_confidential_acl` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id` INT UNSIGNED NOT NULL,
  `user_id` INT NOT NULL,
  `can_view` TINYINT(1) NOT NULL DEFAULT 1,
  `can_handle` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_confidential_acl` (`ticket_id`, `user_id`),
  KEY `idx_ticket_confidential_acl_ticket` (`ticket_id`),
  KEY `idx_ticket_confidential_acl_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
