-- Migration: Insere template interno de confirmacao de e-mail.
--
-- O sistema usa este template automaticamente no double opt-in de Contratos
-- Importados. Ele e identificado pelo nome '_confirmacao_email'.
-- Variaveis suportadas: {nome}, {link_validacao}

SET @schema_name = DATABASE();

SET @tem_template = (
  SELECT COUNT(*) FROM contratos_email_template WHERE nome = '_confirmacao_email'
);

SET @sql = IF(
  @tem_template = 0,
  "INSERT INTO contratos_email_template
     (nome, canal, protocolo_tipo, assunto, corpo_html, arquivo_anexo, anexo_modo, link_externo, link_modo)
   VALUES (
     '_confirmacao_email',
     'email',
     '',
     'Confirme seu e-mail — COHAB',
     '<!DOCTYPE html><html lang=\"pt-BR\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\"><title>Confirme seu e-mail</title></head><body style=\"margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;\"><table role=\"presentation\" width=\"100%\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" style=\"background:#f4f6f8;padding:24px 0;\"><tr><td align=\"center\"><table role=\"presentation\" width=\"480\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" style=\"background:#ffffff;border-radius:10px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);\"><tr><td style=\"background:#2563eb;padding:24px;text-align:center;\"><h1 style=\"margin:0;color:#ffffff;font-size:20px;font-weight:700;\">COHAB</h1></td></tr><tr><td style=\"padding:32px 28px;color:#334155;font-size:15px;line-height:1.6;\"><p style=\"margin-top:0;\">Ola, <strong>{nome}</strong>.</p><p>Para comecar a receber as comunicacoes da COHAB neste endereco de e-mail, confirme que ele pertence a voce.</p><p style=\"text-align:center;margin:32px 0;\"><a href=\"{link_validacao}\" style=\"display:inline-block;background:#2563eb;color:#ffffff;padding:14px 28px;border-radius:8px;text-decoration:none;font-weight:600;font-size:15px;\">Confirmar meu e-mail</a></p><p style=\"font-size:13px;color:#64748b;margin-bottom:0;\">Se voce nao reconhece este contato, ignore esta mensagem. O link expira em 60 dias.</p></td></tr><tr><td style=\"background:#f8fafc;padding:16px 28px;text-align:center;font-size:12px;color:#94a3b8;\">COHAB — Companhia de Habitacao de Minas Gerais</td></tr></table></td></tr></table></body></html>',
     '',
     'fixo',
     '',
     'fixo'
   )",
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
