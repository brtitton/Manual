-- 2026-05-30: Catálogo de Solicitações — novos campos em ticket_types
-- NOTA: executar individualmente; se a coluna já existir, ignorar o erro.
-- A API ticket_types_api.php aplica auto-migration via SHOW COLUMNS (idempotente).

ALTER TABLE ticket_types ADD COLUMN description TEXT DEFAULT NULL AFTER name;
ALTER TABLE ticket_types ADD COLUMN responsible_group VARCHAR(100) DEFAULT NULL AFTER color;
ALTER TABLE ticket_types ADD COLUMN form_type VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER responsible_group;
ALTER TABLE ticket_types ADD COLUMN dynamic_form_id INT DEFAULT NULL AFTER form_type;
ALTER TABLE ticket_types ADD COLUMN allow_confidential TINYINT(1) NOT NULL DEFAULT 1 AFTER dynamic_form_id;

-- form_type: 'standard' | 'dynamic' | 'novo_usuario'
