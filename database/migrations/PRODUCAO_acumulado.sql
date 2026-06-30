-- =============================================================================
-- MIGRAÇÃO ACUMULADA PARA PRODUÇÃO
-- =============================================================================
-- Arquivo ÚNICO e acumulativo: contém TODAS as alterações de banco a aplicar em
-- produção, na ordem. Rodar de uma vez só, após validar tudo em desenvolvimento.
--
-- >>> FAÇA BACKUP COMPLETO DO BANCO ANTES DE EXECUTAR <<<
--
-- Como executar:
--   mysql -u <user> -p <database> < database/migrations/PRODUCAO_acumulado.sql
--
-- Idempotente onde possível (IF NOT EXISTS / IF EXISTS). Pode ser re-executado
-- com segurança. As cópias *_bkp_* podem ser removidas depois de validado.
--
-- OBS.: além deste SQL, há UM passo em PHP (não-SQL) — a migração de SMTP/n8n
-- para o banco — que só é necessária se você quiser gerenciar SMTP/n8n pela tela
-- do admin. Ver docs/limpeza_dev_para_producao.md §3. NÃO é obrigatória.
--
-- Última atualização: 14/06/2026
-- =============================================================================


-- -----------------------------------------------------------------------------
-- [1] Remove keys-fantasma pw_* em app_settings
--     (a política de senha real usa password_*, grupo 'security')
-- -----------------------------------------------------------------------------
DELETE FROM `app_settings`
WHERE `setting_key` IN (
    'pw_min_length',
    'pw_require_upper',
    'pw_require_number',
    'pw_require_special',
    'pw_expiry_days',
    'pw_max_attempts'
);


-- -----------------------------------------------------------------------------
-- [2] Aposenta a KB legada: remove a tabela base_conhecimento
--     (sugestões/analytics/relatórios já migrados para kb_articles no código)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `base_conhecimento_bkp_20260614`
    AS SELECT * FROM `base_conhecimento`;

DROP TABLE IF EXISTS `base_conhecimento`;


-- =============================================================================
-- VERIFICAÇÕES (rodar manualmente após o script; resultados esperados entre [])
-- =============================================================================
-- SELECT COUNT(*) FROM app_settings WHERE setting_key LIKE 'pw\_%';                          -- [0]
-- SELECT COUNT(*) FROM information_schema.tables
--   WHERE table_schema = DATABASE() AND table_name = 'base_conhecimento';                    -- [0]
--
-- Após validar, remover a cópia de segurança:
-- DROP TABLE IF EXISTS `base_conhecimento_bkp_20260614`;


-- -----------------------------------------------------------------------------
-- [3] Corrige categorias da KB que são pai de si mesmas (parent_id = id).
--     Isso causava loop infinito no breadcrumb (getCategoryBreadcrumb) e
--     travava o Apache ao abrir o artigo. O código também foi blindado.
-- -----------------------------------------------------------------------------
UPDATE `kb_categories` SET `parent_id` = NULL WHERE `parent_id` = `id`;


-- -----------------------------------------------------------------------------
-- [4] Mensagens predefinidas na ABERTURA de chamado (reusa ticket_response_templates).
--     Adiciona a categoria 'abertura' e a associação opcional com tipo de chamado.
--     Rodar UMA vez; se a coluna já existir, ignore o erro do ADD COLUMN.
-- -----------------------------------------------------------------------------
ALTER TABLE `ticket_response_templates`
    MODIFY `tipo` ENUM('geral','fechamento','aguardando','pendente','abertura') NOT NULL DEFAULT 'geral';

ALTER TABLE `ticket_response_templates`
    ADD COLUMN `ticket_type_id` INT UNSIGNED NULL AFTER `tipo`,
    ADD CONSTRAINT `fk_trt_tipo` FOREIGN KEY (`ticket_type_id`) REFERENCES `ticket_types`(`id`) ON DELETE CASCADE;

-- -----------------------------------------------------------------------------
-- [5] IP Blacklist — bloqueio de IPs por excesso de tentativas de login (auto)
--     ou por decisão manual do admin. Defesa adicional contra brute-force
--     que rotaciona logins do mesmo IP.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ip_blacklist` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_address` VARCHAR(45) NOT NULL UNIQUE,
    `reason` VARCHAR(255) NULL,
    `source` ENUM('auto','manual') NOT NULL DEFAULT 'auto',
    `attempts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_login_tried` VARCHAR(190) NULL,
    `blocked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NULL,
    `created_by_user_id` INT UNSIGNED NULL,
    `unblocked_by_user_id` INT UNSIGNED NULL,
    `unblocked_at` DATETIME NULL,
    KEY `idx_expires` (`expires_at`),
    KEY `idx_blocked_at` (`blocked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
