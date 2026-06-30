-- =============================================================================
-- Aposentadoria da KB legada: remove a tabela base_conhecimento
-- =============================================================================
-- Pré-requisitos (já feitos no código):
--   - openticket: sugestões e botão "Base de Conhecimento" agora usam a KB v2
--   - analytic.php e ScheduledTasks: métricas/relatórios migrados para kb_articles
--   - pasta base_conhecimento/ e tool de migração removidos
-- Nada no código lê mais a tabela base_conhecimento.
--
-- Ambiente: rodar no DEV e, após validação, em PRODUÇÃO.
-- Em produção: faça BACKUP completo antes. Este script já cria uma cópia de
-- segurança da tabela antes de remover.
-- =============================================================================

-- 1) Cópia de segurança (mantém os dados caso precise consultar depois)
CREATE TABLE IF NOT EXISTS `base_conhecimento_bkp_20260614`
    AS SELECT * FROM `base_conhecimento`;

-- 2) Remove a tabela legada
DROP TABLE IF EXISTS `base_conhecimento`;

-- 3) Verificação (deve retornar 0):
--    SELECT COUNT(*) FROM information_schema.tables
--    WHERE table_schema = DATABASE() AND table_name = 'base_conhecimento';
--
-- A cópia base_conhecimento_bkp_20260614 pode ser removida depois de validado:
--    DROP TABLE IF EXISTS `base_conhecimento_bkp_20260614`;
