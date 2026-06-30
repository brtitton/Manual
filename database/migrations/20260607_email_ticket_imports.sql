-- Controle de chamados criados automaticamente por e-mail via n8n.
-- Padrao do projeto: utf8mb4 COLLATE utf8mb4_general_ci.

CREATE TABLE IF NOT EXISTS `email_ticket_imports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `message_id` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `chamado_id` int(10) unsigned DEFAULT NULL,
  `sender_email` varchar(190) COLLATE utf8mb4_general_ci NOT NULL,
  `sender_name` varchar(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `subject` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `processed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` varchar(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'created',
  `payload_hash` varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_ticket_imports_message` (`message_id`),
  KEY `idx_email_ticket_imports_chamado` (`chamado_id`),
  KEY `idx_email_ticket_imports_sender` (`sender_email`),
  KEY `idx_email_ticket_imports_status` (`status`),
  KEY `idx_email_ticket_imports_processed` (`processed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
