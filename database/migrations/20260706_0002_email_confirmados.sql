-- Migration: Tabela de e-mails ja confirmados pelo titular (double opt-in).
-- Antes de enviar o e-mail PRINCIPAL, o sistema verifica se o endereco ja
-- confirmou alguma vez (existe aqui). Se nao, envia primeiro um e-mail de
-- VALIDACAO com link; ao clicar, o endereco entra nesta tabela e passa a
-- receber os e-mails principais nas proximas cargas.
-- Chave por e-mail (nao por contrato): a confirmacao vale para o endereco,
-- reaproveitada por qualquer contrato/usuario que use o mesmo e-mail.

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
