-- Migration: Remove duplicatas e adiciona unicidade em whatsapp_contratos (protocolo, numero_contrato)
-- Mantém o registro com o maior id quando houver duplicatas.

DELETE t1 FROM whatsapp_contratos t1
INNER JOIN whatsapp_contratos t2
WHERE t1.id < t2.id
  AND t1.protocolo = t2.protocolo
  AND t1.numero_contrato = t2.numero_contrato;

ALTER TABLE whatsapp_contratos
ADD UNIQUE KEY uk_protocolo_contrato (protocolo, numero_contrato);
