-- Ajuste de performance — apenas índices genuinamente ausentes em produção (21/06/2026)
-- Comparação do dump de produção (20260620_172108) revelou que chamados, atualizacoes_chamado
-- e kb_articles já têm índices nas colunas-alvo (com nomes diferentes).
-- Apenas 2 índices realmente ausentes precisam ser adicionados.
--
-- ATENÇÃO: se a migration anterior (20260621_0001) adicionou índices redundantes em chamados,
-- execute o bloco de limpeza abaixo primeiro (BLOCO A), depois o bloco de adição (BLOCO B).

-- ─── BLOCO A: limpeza de índices redundantes (só executar se foram adicionados pela migration anterior) ───

DROP PROCEDURE IF EXISTS glpi_remove_idx;
DELIMITER //
CREATE PROCEDURE glpi_remove_idx(IN tbl VARCHAR(64), IN idx VARCHAR(64))
BEGIN
    IF EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND INDEX_NAME = idx
    ) THEN
        SET @_sql = CONCAT('ALTER TABLE `', tbl, '` DROP INDEX `', idx, '`');
        PREPARE _s FROM @_sql; EXECUTE _s; DEALLOCATE PREPARE _s;
    END IF;
END //
DELIMITER ;

CALL glpi_remove_idx('chamados',             'idx_chamados_status');
CALL glpi_remove_idx('chamados',             'idx_chamados_usuario_id');
CALL glpi_remove_idx('atualizacoes_chamado', 'idx_atualizacoes_chamado_id');
CALL glpi_remove_idx('kb_articles',          'idx_kb_articles_status');

DROP PROCEDURE IF EXISTS glpi_remove_idx;

-- ─── BLOCO B: adicionar os 2 índices genuinamente ausentes ───

DROP PROCEDURE IF EXISTS glpi_add_idx;
DELIMITER //
CREATE PROCEDURE glpi_add_idx(IN tbl VARCHAR(64), IN idx VARCHAR(64), IN col VARCHAR(128))
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND INDEX_NAME = idx
    ) THEN
        SET @_sql = CONCAT('ALTER TABLE `', tbl, '` ADD INDEX `', idx, '` (', col, ')');
        PREPARE _s FROM @_sql; EXECUTE _s; DEALLOCATE PREPARE _s;
    END IF;
END //
DELIMITER ;

-- kb_applications.is_active (sem nenhum índice além da PK)
CALL glpi_add_idx('kb_applications', 'idx_kb_applications_is_active', '`is_active`');

-- novo_usuario_acessos.ativo (sem nenhum índice além da PK)
CALL glpi_add_idx('novo_usuario_acessos', 'idx_novo_usuario_acessos_ativo', '`ativo`');

DROP PROCEDURE IF EXISTS glpi_add_idx;
