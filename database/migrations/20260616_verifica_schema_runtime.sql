-- =============================================================================
-- VERIFICAÇÃO: Schema que seria criado pela migration 20260616_consolida_schema_runtime.sql
-- =============================================================================
-- Este script é SOMENTE LEITURA. Ele não cria, altera ou remove nada.
--
-- Objetivo: mostrar quais colunas e tabelas ainda estão faltando no banco
-- antes de aplicar a migration de consolidação.
--
-- Como executar:
--   mysql -u root -p cohab_chamados < database/migrations/20260616_verifica_schema_runtime.sql
--
-- Ou cole o conteúdo no phpMyAdmin / MySQL Workbench.
-- =============================================================================

SET @db = DATABASE();

SELECT '============================================================' AS 'VERIFICACAO DE SCHEMA';
SELECT CONCAT('Banco de dados: ', @db) AS 'INFO';
SELECT NOW() AS 'Data/Hora da verificacao';

-- =============================================================================
-- [1] Colunas esperadas em ticket_types
-- =============================================================================
SELECT '------------------------------------------------------------' AS '---';
SELECT '1. COLUNAS ESPERADAS EM ticket_types' AS 'Secao';

SELECT
    expected.column_name AS coluna_esperada,
    IFNULL(existing.column_name, 'NAO EXISTE') AS status
FROM (
    SELECT 'description' AS column_name
    UNION ALL SELECT 'responsible_group'
    UNION ALL SELECT 'form_type'
    UNION ALL SELECT 'dynamic_form_id'
    UNION ALL SELECT 'allow_confidential'
    UNION ALL SELECT 'visibility_mode'
    UNION ALL SELECT 'visibility_groups'
    UNION ALL SELECT 'visibility_users'
) expected
LEFT JOIN information_schema.columns existing
    ON existing.table_schema = @db
   AND existing.table_name = 'ticket_types'
   AND existing.column_name = expected.column_name
ORDER BY expected.column_name;

-- =============================================================================
-- [2] Colunas esperadas em chamados
-- =============================================================================
SELECT '------------------------------------------------------------' AS '---';
SELECT '2. COLUNAS ESPERADAS EM chamados' AS 'Secao';

SELECT
    expected.column_name AS coluna_esperada,
    IFNULL(existing.column_name, 'NAO EXISTE') AS status
FROM (
    SELECT 'is_confidential' AS column_name
    UNION ALL SELECT 'confidential_created_by'
    UNION ALL SELECT 'confidential_created_at'
    UNION ALL SELECT 'tags'
    UNION ALL SELECT 'satisfaction_sent'
    UNION ALL SELECT 'closed_reason'
    UNION ALL SELECT 'v2_viewed_at'
) expected
LEFT JOIN information_schema.columns existing
    ON existing.table_schema = @db
   AND existing.table_name = 'chamados'
   AND existing.column_name = expected.column_name
ORDER BY expected.column_name;

-- =============================================================================
-- [3] Tabelas auxiliares esperadas
-- =============================================================================
SELECT '------------------------------------------------------------' AS '---';
SELECT '3. TABELAS AUXILIARES ESPERADAS' AS 'Secao';

SELECT
    expected.table_name AS tabela_esperada,
    IFNULL(existing.table_name, 'NAO EXISTE') AS status
FROM (
    SELECT 'ticket_confidential_acl' AS table_name
    UNION ALL SELECT 'ticket_satisfaction'
    UNION ALL SELECT 'email_ticket_imports'
    UNION ALL SELECT 'dynamic_forms'
    UNION ALL SELECT 'dynamic_form_fields'
    UNION ALL SELECT 'dynamic_form_field_options'
    UNION ALL SELECT 'dynamic_form_motives'
    UNION ALL SELECT 'ticket_dynamic_answers'
    UNION ALL SELECT 'ticket_dynamic_migrations'
    UNION ALL SELECT 'ticket_dynamic_grid_rows'
    UNION ALL SELECT 'ticket_dynamic_asset_grid_rows'
    UNION ALL SELECT 'novo_usuario_acessos'
    UNION ALL SELECT 'chamado_novo_usuario'
    UNION ALL SELECT 'chamado_acessos_solicitados'
    UNION ALL SELECT 'automation_jobs'
    UNION ALL SELECT 'automation_job_logs'
    UNION ALL SELECT 'automation_agent_heartbeats'
    UNION ALL SELECT 'scheduled_tasks'
    UNION ALL SELECT 'system_update_analyses'
) expected
LEFT JOIN information_schema.tables existing
    ON existing.table_schema = @db
   AND existing.table_name = expected.table_name
ORDER BY expected.table_name;

-- =============================================================================
-- [4] Índice FULLTEXT em chamados
-- =============================================================================
SELECT '------------------------------------------------------------' AS '---';
SELECT '4. INDICE FULLTEXT EM chamados' AS 'Secao';

SELECT
    index_name AS indice,
    GROUP_CONCAT(column_name ORDER BY seq_in_index) AS colunas
FROM information_schema.statistics
WHERE table_schema = @db
  AND table_name = 'chamados'
  AND index_type = 'FULLTEXT'
GROUP BY index_name;

-- =============================================================================
-- [5] Resumo do que seria criado pela migration
-- =============================================================================
SELECT '------------------------------------------------------------' AS '---';
SELECT '5. RESUMO DO QUE FALTARIA SER CRIADO' AS 'Secao';

SELECT
    'Colunas faltando em ticket_types' AS item,
    COUNT(*) AS quantidade
FROM (
    SELECT 'description' AS column_name
    UNION ALL SELECT 'responsible_group'
    UNION ALL SELECT 'form_type'
    UNION ALL SELECT 'dynamic_form_id'
    UNION ALL SELECT 'allow_confidential'
    UNION ALL SELECT 'visibility_mode'
    UNION ALL SELECT 'visibility_groups'
    UNION ALL SELECT 'visibility_users'
) expected
LEFT JOIN information_schema.columns existing
    ON existing.table_schema = @db
   AND existing.table_name = 'ticket_types'
   AND existing.column_name = expected.column_name
WHERE existing.column_name IS NULL

UNION ALL

SELECT
    'Colunas faltando em chamados' AS item,
    COUNT(*) AS quantidade
FROM (
    SELECT 'is_confidential' AS column_name
    UNION ALL SELECT 'confidential_created_by'
    UNION ALL SELECT 'confidential_created_at'
    UNION ALL SELECT 'tags'
    UNION ALL SELECT 'satisfaction_sent'
    UNION ALL SELECT 'closed_reason'
    UNION ALL SELECT 'v2_viewed_at'
) expected
LEFT JOIN information_schema.columns existing
    ON existing.table_schema = @db
   AND existing.table_name = 'chamados'
   AND existing.column_name = expected.column_name
WHERE existing.column_name IS NULL

UNION ALL

SELECT
    'Tabelas auxiliares faltando' AS item,
    COUNT(*) AS quantidade
FROM (
    SELECT 'ticket_confidential_acl' AS table_name
    UNION ALL SELECT 'ticket_satisfaction'
    UNION ALL SELECT 'email_ticket_imports'
    UNION ALL SELECT 'dynamic_forms'
    UNION ALL SELECT 'dynamic_form_fields'
    UNION ALL SELECT 'dynamic_form_field_options'
    UNION ALL SELECT 'dynamic_form_motives'
    UNION ALL SELECT 'ticket_dynamic_answers'
    UNION ALL SELECT 'ticket_dynamic_migrations'
    UNION ALL SELECT 'ticket_dynamic_grid_rows'
    UNION ALL SELECT 'ticket_dynamic_asset_grid_rows'
    UNION ALL SELECT 'novo_usuario_acessos'
    UNION ALL SELECT 'chamado_novo_usuario'
    UNION ALL SELECT 'chamado_acessos_solicitados'
    UNION ALL SELECT 'automation_jobs'
    UNION ALL SELECT 'automation_job_logs'
    UNION ALL SELECT 'automation_agent_heartbeats'
    UNION ALL SELECT 'scheduled_tasks'
    UNION ALL SELECT 'system_update_analyses'
) expected
LEFT JOIN information_schema.tables existing
    ON existing.table_schema = @db
   AND existing.table_name = expected.table_name
WHERE existing.table_name IS NULL;

SELECT '============================================================' AS 'FIM DA VERIFICACAO';
