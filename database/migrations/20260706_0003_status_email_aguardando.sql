-- Migration: Adiciona o status 'aguardando' ao enum status_email de
-- whatsapp_contratos — usado quando o e-mail PRINCIPAL ainda nao foi enviado
-- porque o endereco precisa validar o e-mail antes (double opt-in). Ao clicar
-- no link de validacao, a proxima carga envia o principal e vira 'enviado'.

ALTER TABLE `whatsapp_contratos`
  MODIFY COLUMN `status_email` ENUM('pendente','enviado','erro','aguardando')
  NOT NULL DEFAULT 'pendente';
