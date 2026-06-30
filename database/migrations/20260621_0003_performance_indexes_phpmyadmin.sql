-- Versão phpMyAdmin-safe (sem DELIMITER / sem stored procedure)
-- Equivalente à 0002, usando SET @sql / PREPARE / EXECUTE
-- Executar tudo de uma vez no painel SQL do phpMyAdmin

SET @db = DATABASE();

-- ─── BLOCO A: remover índices redundantes criados pela migration anterior ───

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='chamados' AND INDEX_NAME='idx_chamados_status');
SET @s = IF(@e>0, 'ALTER TABLE `chamados` DROP INDEX `idx_chamados_status`', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='chamados' AND INDEX_NAME='idx_chamados_usuario_id');
SET @s = IF(@e>0, 'ALTER TABLE `chamados` DROP INDEX `idx_chamados_usuario_id`', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='atualizacoes_chamado' AND INDEX_NAME='idx_atualizacoes_chamado_id');
SET @s = IF(@e>0, 'ALTER TABLE `atualizacoes_chamado` DROP INDEX `idx_atualizacoes_chamado_id`', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='kb_articles' AND INDEX_NAME='idx_kb_articles_status');
SET @s = IF(@e>0, 'ALTER TABLE `kb_articles` DROP INDEX `idx_kb_articles_status`', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

-- ─── BLOCO B: adicionar os 2 índices genuinamente ausentes ───

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='kb_applications' AND INDEX_NAME='idx_kb_applications_is_active');
SET @s = IF(@e=0, 'ALTER TABLE `kb_applications` ADD INDEX `idx_kb_applications_is_active` (`is_active`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;

SET @e = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='novo_usuario_acessos' AND INDEX_NAME='idx_novo_usuario_acessos_ativo');
SET @s = IF(@e=0, 'ALTER TABLE `novo_usuario_acessos` ADD INDEX `idx_novo_usuario_acessos_ativo` (`ativo`)', 'SELECT 1');
PREPARE _p FROM @s; EXECUTE _p; DEALLOCATE PREPARE _p;
