-- Evolucao dos formularios dinamicos: largura visual do campo.
-- Padrao: utf8mb4_general_ci.

ALTER TABLE `dynamic_form_fields`
  ADD COLUMN `layout_width` VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'half'
  AFTER `input_mask`;

UPDATE `dynamic_form_fields`
SET `layout_width` = 'half'
WHERE `layout_width` IS NULL OR `layout_width` = '';
