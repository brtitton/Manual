-- Migration: Índices de performance ausentes
-- Colunas de filtro frequente sem índice identificadas em auditoria 20/06/2026
-- Compatível com MySQL 5.7+

SET @db = DATABASE();

-- chamados.status
SET @exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='chamados' AND INDEX_NAME='idx_chamados_status');
SET @sql = IF(@exists=0, 'ALTER TABLE chamados ADD INDEX idx_chamados_status (status)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- chamados.usuario_id
SET @exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='chamados' AND INDEX_NAME='idx_chamados_usuario_id');
SET @sql = IF(@exists=0, 'ALTER TABLE chamados ADD INDEX idx_chamados_usuario_id (usuario_id)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- atualizacoes_chamado.chamado_id
SET @exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='atualizacoes_chamado' AND INDEX_NAME='idx_atualizacoes_chamado_id');
SET @sql = IF(@exists=0, 'ALTER TABLE atualizacoes_chamado ADD INDEX idx_atualizacoes_chamado_id (chamado_id)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- kb_articles.status (filtra por status='published' com frequência)
SET @exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='kb_articles' AND INDEX_NAME='idx_kb_articles_status');
SET @sql = IF(@exists=0, 'ALTER TABLE kb_articles ADD INDEX idx_kb_articles_status (status)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- kb_applications.is_active
SET @exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='kb_applications' AND INDEX_NAME='idx_kb_applications_is_active');
SET @sql = IF(@exists=0, 'ALTER TABLE kb_applications ADD INDEX idx_kb_applications_is_active (is_active)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- novo_usuario_acessos.ativo
SET @exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA=@db AND TABLE_NAME='novo_usuario_acessos' AND INDEX_NAME='idx_novo_usuario_acessos_ativo');
SET @sql = IF(@exists=0, 'ALTER TABLE novo_usuario_acessos ADD INDEX idx_novo_usuario_acessos_ativo (ativo)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
