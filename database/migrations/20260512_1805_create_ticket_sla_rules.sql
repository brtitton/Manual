-- ======================================================
-- GLPI 2026 - Migracao de banco
-- Data: 2026-05-12
-- Descricao: cria tabela de SLA configuravel por tipo de chamado e prioridade.
-- ======================================================

CREATE TABLE IF NOT EXISTS `ticket_sla_rules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `ticket_type_id` int(10) unsigned NOT NULL,
  `priority` enum('BAIXA','MEDIA','ALTA') NOT NULL,
  `hours` int(10) unsigned NOT NULL DEFAULT 24,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_sla_type_priority` (`ticket_type_id`,`priority`),
  KEY `idx_ticket_sla_type` (`ticket_type_id`),
  CONSTRAINT `fk_ticket_sla_type` FOREIGN KEY (`ticket_type_id`) REFERENCES `ticket_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `ticket_sla_rules` (`ticket_type_id`, `priority`, `hours`, `active`)
SELECT `id`, 'ALTA', 24, 1
FROM `ticket_types`
WHERE `is_active` = 1;

INSERT IGNORE INTO `ticket_sla_rules` (`ticket_type_id`, `priority`, `hours`, `active`)
SELECT `id`, 'MEDIA', 48, 1
FROM `ticket_types`
WHERE `is_active` = 1;

INSERT IGNORE INTO `ticket_sla_rules` (`ticket_type_id`, `priority`, `hours`, `active`)
SELECT `id`, 'BAIXA', 72, 1
FROM `ticket_types`
WHERE `is_active` = 1;
