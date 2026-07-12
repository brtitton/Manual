-- Migration: Remove duplicatas e adiciona unicidade em whatsapp_contratos (protocolo, numero_contrato)
-- Mantém o registro com o maior id quando houver duplicatas.

DELETE t1 FROM whatsapp_contratos t1
INNER JOIN whatsapp_contratos t2
WHERE t1.id < t2.id
  AND t1.protocolo = t2.protocolo
  AND t1.numero_contrato = t2.numero_contrato;

-- Adiciona a unique key apenas se ainda não existir
SET @exists_key := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'whatsapp_contratos'
      AND INDEX_NAME = 'uk_protocolo_contrato'
);

SET @sql_key := IF(@exists_key = 0,
    "ALTER TABLE whatsapp_contratos ADD UNIQUE KEY uk_protocolo_contrato (protocolo, numero_contrato)",
    "SELECT 'uk_protocolo_contrato ja existe' AS info"
);

PREPARE stmt_key FROM @sql_key;
EXECUTE stmt_key;
DEALLOCATE PREPARE stmt_key;
