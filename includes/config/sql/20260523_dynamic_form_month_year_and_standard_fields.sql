-- Evolucao dos formularios dinamicos: campo Mes/Ano e controle dos campos padrao do chamado.
-- Charset padrao: utf8mb4 / utf8mb4_general_ci

ALTER TABLE `dynamic_forms`
  ADD COLUMN `show_standard_subject` tinyint(1) NOT NULL DEFAULT '1' AFTER `is_active`,
  ADD COLUMN `show_standard_description` tinyint(1) NOT NULL DEFAULT '1' AFTER `show_standard_subject`;
