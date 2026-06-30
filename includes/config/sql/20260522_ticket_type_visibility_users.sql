-- Evolucao da visibilidade dos tipos de solicitacao:
-- permite liberar um tipo para usuarios especificos alem de grupos.
-- Charset padrao: utf8mb4 / utf8mb4_general_ci

ALTER TABLE `ticket_types`
  ADD COLUMN IF NOT EXISTS `visibility_users` text COLLATE utf8mb4_general_ci DEFAULT NULL AFTER `visibility_groups`;

