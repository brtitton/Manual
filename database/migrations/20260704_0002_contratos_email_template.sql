-- Migration: Cria contratos_email_template (tabela referenciada pelo codigo
-- em enviar_email_contrato.php e salvar_template.php, mas nunca existiu no
-- banco) e evolui para suportar multiplos modelos por canal/tipo de protocolo
-- + link de confirmacao de recebimento.
--
-- includes/sql/whatsapp_contratos.sql tinha a definicao original SEM a
-- coluna link_externo (que o codigo ja usa) — corrigido aqui e no arquivo
-- de referencia.

CREATE TABLE IF NOT EXISTS `contratos_email_template` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome`          VARCHAR(100) NOT NULL DEFAULT '',
  `assunto`       VARCHAR(200) NOT NULL DEFAULT '',
  `corpo_html`    LONGTEXT     NOT NULL,
  `arquivo_anexo` VARCHAR(300) NOT NULL DEFAULT '',
  `link_externo`  VARCHAR(500) NOT NULL DEFAULT '',
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @schema_name = DATABASE();

-- canal: escopo do template (email ou whatsapp) — permite mais de 1 modelo
SET @has_canal = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'canal'
);
SET @sql = IF(
  @has_canal = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `canal` ENUM('email','whatsapp') NOT NULL DEFAULT 'email' AFTER `nome`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- protocolo_tipo: escopo por tipo de protocolo (0015/fiducial/vazio=qualquer)
SET @has_protocolo_tipo = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'contratos_email_template' AND COLUMN_NAME = 'protocolo_tipo'
);
SET @sql = IF(
  @has_protocolo_tipo = 0,
  "ALTER TABLE `contratos_email_template` ADD COLUMN `protocolo_tipo` VARCHAR(20) NOT NULL DEFAULT '' AFTER `canal`",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- whatsapp_contratos.confirmado_em: registra quando o titular clicou no link
-- de confirmacao de recebimento (novo placeholder {link_confirmacao})
SET @has_confirmado_em = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'whatsapp_contratos' AND COLUMN_NAME = 'confirmado_em'
);
SET @sql = IF(
  @has_confirmado_em = 0,
  'ALTER TABLE `whatsapp_contratos` ADD COLUMN `confirmado_em` DATETIME NULL DEFAULT NULL AFTER `retido_ate`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
