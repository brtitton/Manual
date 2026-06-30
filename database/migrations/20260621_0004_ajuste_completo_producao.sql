-- =============================================================================
-- AJUSTE COMPLETO DE PRODUÇÃO — 21/06/2026
-- Gerado após análise do dump cohab_chamados.sql (21/06/2026)
-- Comparado com migrations e código PHP do projeto
-- phpMyAdmin-safe: sem DELIMITER, sem stored procedure
-- Executar tudo de uma vez (Ctrl+A → Executar)
-- =============================================================================

SET @db = DATABASE();

-- =============================================================================
-- BLOCO 1 — TABELA AUSENTE: system_backup_history
-- ModularUpdate.php faz INSERT nesta tabela (vai quebrar se ausente)
-- =============================================================================

CREATE TABLE IF NOT EXISTS `system_backup_history` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `backup_id`    VARCHAR(64)  NOT NULL,
  `modules`      TEXT         NULL,
  `files_count`  INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_backup_history_backup_id` (`backup_id`),
  KEY `idx_backup_history_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- BLOCO 2 — COLUNA AUSENTE: ticket_satisfaction.usuario_id
-- Migration criou, mas não chegou ao banco de produção
-- =============================================================================

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ticket_satisfaction' AND COLUMN_NAME='usuario_id');
SET @s = IF(@e=0,
    'ALTER TABLE `ticket_satisfaction` ADD COLUMN `usuario_id` INT UNSIGNED NULL AFTER `chamado_id`',
    'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- =============================================================================
-- BLOCO 3 — REMOVER ÍNDICE DUPLICADO: kb_articles.idx_kb_articles_status
-- Já existe idx_kb_art_status na mesma coluna — migration 0003 adicionou redundância
-- =============================================================================

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='kb_articles' AND INDEX_NAME='idx_kb_articles_status');
SET @s = IF(@e>0, 'ALTER TABLE `kb_articles` DROP INDEX `idx_kb_articles_status`', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- =============================================================================
-- BLOCO 4 — ÍNDICES AUSENTES (performance)
-- FKs sem índice + filtros frequentes identificados no código PHP
-- =============================================================================

-- chamado_acessos_solicitados.chamado_id — JOIN sem índice
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='chamado_acessos_solicitados' AND INDEX_NAME='idx_cas_chamado');
SET @s = IF(@e=0, 'ALTER TABLE `chamado_acessos_solicitados` ADD INDEX `idx_cas_chamado` (`chamado_id`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- chamado_novo_usuario.chamado_id — JOIN sem índice
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='chamado_novo_usuario' AND INDEX_NAME='idx_cnu_chamado');
SET @s = IF(@e=0, 'ALTER TABLE `chamado_novo_usuario` ADD INDEX `idx_cnu_chamado` (`chamado_id`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- notifications.created_at — paginação temporal frequente
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='notifications' AND INDEX_NAME='idx_notif_created');
SET @s = IF(@e=0, 'ALTER TABLE `notifications` ADD INDEX `idx_notif_created` (`created_at`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- notifications.deleted_at — filtro soft-delete
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='notifications' AND INDEX_NAME='idx_notif_deleted');
SET @s = IF(@e=0, 'ALTER TABLE `notifications` ADD INDEX `idx_notif_deleted` (`deleted_at`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- ticket_response_templates.tipo + ativo — filtro de templates por tipo
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ticket_response_templates' AND INDEX_NAME='idx_trt_tipo_ativo');
SET @s = IF(@e=0, 'ALTER TABLE `ticket_response_templates` ADD INDEX `idx_trt_tipo_ativo` (`tipo`, `ativo`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- admin_announcements.is_active + deleted_at — filtro da central de avisos
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='admin_announcements' AND INDEX_NAME='idx_ann_active');
SET @s = IF(@e=0, 'ALTER TABLE `admin_announcements` ADD INDEX `idx_ann_active` (`is_active`, `deleted_at`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- admin_announcements.target_user_id — filtro por usuário específico
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='admin_announcements' AND INDEX_NAME='idx_ann_target_user');
SET @s = IF(@e=0, 'ALTER TABLE `admin_announcements` ADD INDEX `idx_ann_target_user` (`target_user_id`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- kb_categories.is_active — filtro de categorias ativas
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='kb_categories' AND INDEX_NAME='idx_kb_cat_active');
SET @s = IF(@e=0, 'ALTER TABLE `kb_categories` ADD INDEX `idx_kb_cat_active` (`is_active`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- audit_logs.user_id + created_at — relatórios por usuário+data
SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='audit_logs' AND INDEX_NAME='idx_audit_user_date');
SET @s = IF(@e=0, 'ALTER TABLE `audit_logs` ADD INDEX `idx_audit_user_date` (`user_id`, `created_at`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- =============================================================================
-- BLOCO 5 — NORMALIZAR COLLATION (opcional — comentado por segurança)
-- 9 tabelas com utf8mb4_0900_ai_ci (MySQL 8.0-only), divergem do padrão general_ci
-- Descomentar e executar em janela de manutenção — ALTER TABLE rebuilda índices
-- =============================================================================

-- ALTER TABLE `app_settings`               CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `dynamic_forms`              CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `dynamic_form_fields`        CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `dynamic_form_field_options` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `system_update_analyses`     CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `ticket_confidential_acl`    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `ticket_dynamic_answers`     CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `ticket_dynamic_grid_rows`   CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
-- ALTER TABLE `ticket_dynamic_migrations`  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
