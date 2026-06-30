-- Permite vincular um formulario dinamico a varios motivos do mesmo tipo.
-- Mantem dynamic_forms.ticket_motive_id por compatibilidade com versoes anteriores.

CREATE TABLE IF NOT EXISTS `dynamic_form_motives` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `ticket_motive_id` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dynamic_form_motive` (`form_id`, `ticket_motive_id`),
  KEY `idx_dynamic_form_motives_form` (`form_id`),
  KEY `idx_dynamic_form_motives_motive` (`ticket_motive_id`),
  CONSTRAINT `fk_dynamic_form_motives_form`
    FOREIGN KEY (`form_id`) REFERENCES `dynamic_forms` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `dynamic_form_motives` (`form_id`, `ticket_motive_id`)
SELECT `id`, `ticket_motive_id`
FROM `dynamic_forms`
WHERE `ticket_motive_id` IS NOT NULL
  AND `ticket_motive_id` > 0;
