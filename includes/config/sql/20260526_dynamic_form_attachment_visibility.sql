-- Evolucao dos formularios dinamicos: controle de exibicao do anexo padrao do chamado.
-- Charset padrao: utf8mb4 / utf8mb4_general_ci

ALTER TABLE `dynamic_forms`
  ADD COLUMN `show_standard_attachment` tinyint(1) NOT NULL DEFAULT '1' AFTER `show_standard_description`;
