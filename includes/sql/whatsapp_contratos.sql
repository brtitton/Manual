-- Tabela de contratos importados do xlsx (WhatsApp/E-mail em lote)
-- Shape em paridade com o projeto GLPI (cohab_chamados) — ver
-- database/migrations/20260710_whatsapp_contratos_paridade_glpi.sql.
CREATE TABLE IF NOT EXISTS `whatsapp_contratos` (
  `id`              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `protocolo`       VARCHAR(30)     NOT NULL DEFAULT '',
  `numero_contrato` VARCHAR(60)     NOT NULL DEFAULT '',
  `cpf`             VARCHAR(20)     NULL DEFAULT NULL,
  `status_contrato` VARCHAR(60)     NOT NULL DEFAULT '',
  `autorizacao`     VARCHAR(10)     NOT NULL DEFAULT '',
  `meio_envio`      VARCHAR(120)    NOT NULL DEFAULT '',
  `via_whatsapp`    TINYINT(1)      NOT NULL DEFAULT 0,
  `via_email`       TINYINT(1)      NOT NULL DEFAULT 0,
  `arquivo_pdf`     VARCHAR(300)    NOT NULL DEFAULT '',
  `link_exp_date`   DATE            NULL DEFAULT NULL,
  `retido_ate`       DATE           NULL DEFAULT NULL,
  `retido_wpp_ate`   DATE           NULL DEFAULT NULL,
  `retido_email_ate` DATE           NULL DEFAULT NULL,
  `confirmado_em`     DATETIME      NULL DEFAULT NULL,
  `confirmado_canal`  VARCHAR(10)   NULL DEFAULT NULL,
  `nome_titular`    VARCHAR(200)    NOT NULL DEFAULT '',
  `whatsapp`        VARCHAR(25)     NOT NULL DEFAULT '',
  `telefone`        VARCHAR(25)     NOT NULL DEFAULT '',
  `telefone_1`      VARCHAR(25)     NOT NULL DEFAULT '',
  `telefone_2`      VARCHAR(25)     NOT NULL DEFAULT '',
  `telefone_3`      VARCHAR(25)     NOT NULL DEFAULT '',
  `email`           VARCHAR(150)    NOT NULL DEFAULT '',
  `email_2`         VARCHAR(150)    NOT NULL DEFAULT '',
  `status_email`    ENUM('pendente','enviado','erro','aguardando') NOT NULL DEFAULT 'pendente',
  `data_envio_email` DATETIME       NULL DEFAULT NULL,
  `observacao`      TEXT            NULL DEFAULT NULL,
  `created_at`      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_protocolo_contrato` (`protocolo`, `numero_contrato`),
  KEY `idx_status_email` (`status_email`),
  KEY `idx_protocolo`    (`protocolo`),
  KEY `idx_nome`         (`nome_titular`(50)),
  KEY `idx_retido_ate`       (`retido_ate`),
  KEY `idx_retido_wpp_ate`   (`retido_wpp_ate`),
  KEY `idx_retido_email_ate` (`retido_email_ate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabela de e-mails já confirmados pelo titular (double opt-in)
CREATE TABLE IF NOT EXISTS `email_confirmados` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`         VARCHAR(150) NOT NULL,
  `confirmado_em` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `canal`         VARCHAR(10)  NULL DEFAULT NULL,
  `ip`            VARCHAR(45)  NULL DEFAULT NULL,
  `origem`        VARCHAR(20)  NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabela de templates de e-mail com vínculo de arquivo
-- canal/protocolo_tipo: permitem mais de 1 modelo (ex.: Fiducial x 0015, e-mail x WhatsApp)
CREATE TABLE IF NOT EXISTS `contratos_email_template` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome`           VARCHAR(100) NOT NULL DEFAULT '',
  `canal`          ENUM('email','whatsapp') NOT NULL DEFAULT 'email',
  `protocolo_tipo` VARCHAR(20)  NOT NULL DEFAULT '',
  `assunto`        VARCHAR(200) NOT NULL DEFAULT '',
  `corpo_html`     LONGTEXT     NOT NULL,
  `arquivo_anexo`  VARCHAR(300) NOT NULL DEFAULT '',
  `link_externo`   VARCHAR(500) NOT NULL DEFAULT '',
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
