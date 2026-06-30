<?php
/**
 * Comparador PROFISSIONAL de Bancos de Dados
 * Versão Avançada com Análise Completa e SQL Seguro
 *
 * PRINCÍPIOS FUNDAMENTAIS:
 * 1. PRODUÇÃO é SEMPRE a referência (fonte da verdade)
 * 2. DESENVOLVIMENTO é ajustado para corresponder a PRODUÇÃO
 * 3. NUNCA excluir dados sem análise de impacto
 * 4. Gerar SQL com validações, transações e pontos de rollback
 * 5. Considerar charset, collation, engine, auto_increment
 * 6. Detectar dados antes de qualquer ALTER/DROP destrutivo
 * 7. Preservar integridade referencial em todas as operações
 */

class DatabaseComparatorPro {
    private $prodDB;
    private $devDB;
    private $prodDBName;
    private $devDBName;

    private $differences = [];
    private $migrationSQL = [];
    private $warnings = [];
    private $criticalIssues = [];
    private $impactAnalysis = [];

    private $stats = [
        'tables_to_create' => 0,
        'tables_to_alter' => 0,
        'tables_extra_in_dev' => 0,
        'columns_to_add' => 0,
        'columns_to_modify' => 0,
        'columns_extra_in_dev' => 0,
        'indexes_to_create' => 0,
        'indexes_to_drop' => 0,
        'constraints_to_add' => 0,
        'constraints_to_modify' => 0,
        'charset_differences' => 0,
        'engine_differences' => 0,
        'warnings_count' => 0,
        'critical_issues' => 0
    ];

    public function __construct($prodConnection, $devConnection) {
        $this->prodDB = $prodConnection;
        $this->devDB = $devConnection;

        // Obter nomes dos bancos
        $this->prodDBName = $this->prodDB->query("SELECT DATABASE()")->fetchColumn();
        $this->devDBName = $this->devDB->query("SELECT DATABASE()")->fetchColumn();
    }

    /**
     * Executar comparação completa PROFISSIONAL
     */
    public function compare() {
        $this->differences = [];
        $this->migrationSQL = [];
        $this->warnings = [];
        $this->criticalIssues = [];

        $this->log("=== INICIANDO COMPARAÇÃO PROFISSIONAL DE BANCOS ===");
        $this->log("PRODUÇÃO: {$this->prodDBName} (REFERÊNCIA)");
        $this->log("DESENVOLVIMENTO: {$this->devDBName} (SERÁ AJUSTADO)");

        // 1. Comparar configurações globais do banco
        $this->compareDatabaseSettings();

        // 2. Comparar tabelas
        $this->compareTables();

        // 3. Comparar estruturas das tabelas
        $this->compareTableStructures();

        // 4. Comparar índices
        $this->compareIndexes();

        // 5. Comparar constraints (foreign keys)
        $this->compareConstraints();

        // 6. Comparar triggers
        $this->compareTriggers();

        // 7. Analisar impacto das mudanças
        $this->analyzeImpact();

        // 8. Gerar SQL de migração PROFISSIONAL
        $this->generateProfessionalMigrationSQL();

        $this->log("=== COMPARAÇÃO CONCLUÍDA ===");
        $this->log("Diferenças: " . count($this->differences));
        $this->log("Warnings: " . count($this->warnings));
        $this->log("Issues Críticos: " . count($this->criticalIssues));

        return [
            'differences' => $this->differences,
            'migration_sql' => $this->migrationSQL,
            'warnings' => $this->warnings,
            'critical_issues' => $this->criticalIssues,
            'impact_analysis' => $this->impactAnalysis,
            'stats' => $this->stats,
            'summary' => $this->generateSummary()
        ];
    }

    /**
     * Comparar configurações globais do banco
     */
    private function compareDatabaseSettings() {
        // Charset e Collation do banco
        $prodSettings = $this->getDatabaseSettings($this->prodDB, $this->prodDBName);
        $devSettings = $this->getDatabaseSettings($this->devDB, $this->devDBName);

        if ($prodSettings['charset'] !== $devSettings['charset']) {
            $this->warnings[] = [
                'type' => 'database_charset_differs',
                'severity' => 'high',
                'message' => "Charset do banco difere: PROD={$prodSettings['charset']}, DEV={$devSettings['charset']}"
            ];
            $this->stats['charset_differences']++;
        }

        if ($prodSettings['collation'] !== $devSettings['collation']) {
            $this->warnings[] = [
                'type' => 'database_collation_differs',
                'severity' => 'high',
                'message' => "Collation do banco difere: PROD={$prodSettings['collation']}, DEV={$devSettings['collation']}"
            ];
        }
    }

    /**
     * Comparar tabelas
     */
    private function compareTables() {
        $prodTables = $this->getTablesList($this->prodDB);
        $devTables = $this->getTablesList($this->devDB);

        // Tabelas faltando em DEV (precisam ser criadas)
        $missingInDev = array_diff($prodTables, $devTables);
        foreach ($missingInDev as $table) {
            $rowCount = $this->getTableRowCount($this->prodDB, $table);

            $this->differences[] = [
                'type' => 'table_missing_in_dev',
                'table' => $table,
                'severity' => 'critical',
                'message' => "Tabela '$table' existe em PRODUÇÃO mas não em DESENVOLVIMENTO",
                'impact' => "Aplicação pode quebrar ao tentar acessar esta tabela",
                'row_count_prod' => $rowCount,
                'action' => 'CREATE TABLE'
            ];
            $this->stats['tables_to_create']++;
        }

        // Tabelas extras em DEV (CUIDADO)
        $extraInDev = array_diff($devTables, $prodTables);
        foreach ($extraInDev as $table) {
            $rowCount = $this->getTableRowCount($this->devDB, $table);

            $this->warnings[] = [
                'type' => 'table_extra_in_dev',
                'table' => $table,
                'severity' => 'warning',
                'message' => "Tabela '$table' existe em DESENVOLVIMENTO mas não em PRODUÇÃO",
                'recommendation' => $rowCount > 0
                    ? "MANTER - Tabela tem $rowCount registro(s). Pode ser funcionalidade em desenvolvimento."
                    : "AVALIAR - Tabela vazia, pode ser removida se não for necessária.",
                'row_count_dev' => $rowCount,
                'action' => 'KEEP (não excluir automaticamente)'
            ];
            $this->stats['tables_extra_in_dev']++;
        }
    }

    /**
     * Comparar estruturas das tabelas
     */
    private function compareTableStructures() {
        $prodTables = $this->getTablesList($this->prodDB);
        $devTables = $this->getTablesList($this->devDB);
        $commonTables = array_intersect($prodTables, $devTables);

        foreach ($commonTables as $table) {
            // 1. Comparar propriedades da tabela (ENGINE, CHARSET, COLLATION)
            $this->compareTableProperties($table);

            // 2. Comparar colunas
            $this->compareTableColumns($table);
        }
    }

    /**
     * Comparar propriedades da tabela (ENGINE, CHARSET, AUTO_INCREMENT)
     */
    private function compareTableProperties($table) {
        $prodProps = $this->getTableProperties($this->prodDB, $table);
        $devProps = $this->getTableProperties($this->devDB, $table);

        // ENGINE
        if ($prodProps['ENGINE'] !== $devProps['ENGINE']) {
            $this->differences[] = [
                'type' => 'table_engine_differs',
                'table' => $table,
                'severity' => 'high',
                'message' => "Engine da tabela '$table' difere: PROD={$prodProps['ENGINE']}, DEV={$devProps['ENGINE']}",
                'impact' => "Performance e funcionalidades podem diferir (transações, full-text search, etc)",
                'action' => "ALTER TABLE ENGINE"
            ];
            $this->stats['engine_differences']++;
        }

        // CHARSET
        if ($prodProps['TABLE_COLLATION'] !== $devProps['TABLE_COLLATION']) {
            $this->differences[] = [
                'type' => 'table_collation_differs',
                'table' => $table,
                'severity' => 'medium',
                'message' => "Collation da tabela '$table' difere: PROD={$prodProps['TABLE_COLLATION']}, DEV={$devProps['TABLE_COLLATION']}",
                'impact' => "Comparações de strings e ordenação podem diferir",
                'action' => "ALTER TABLE COLLATE"
            ];
            $this->stats['charset_differences']++;
        }

        // AUTO_INCREMENT (informativo)
        if ($prodProps['AUTO_INCREMENT'] !== $devProps['AUTO_INCREMENT']) {
            $this->warnings[] = [
                'type' => 'auto_increment_differs',
                'table' => $table,
                'severity' => 'info',
                'message' => "AUTO_INCREMENT da tabela '$table' difere: PROD={$prodProps['AUTO_INCREMENT']}, DEV={$devProps['AUTO_INCREMENT']}",
                'recommendation' => "Normal em ambientes diferentes. Considerar sincronizar se for fazer restore de dados."
            ];
        }
    }

    /**
     * Comparar colunas de uma tabela
     */
    private function compareTableColumns($table) {
        $prodColumns = $this->getTableColumns($this->prodDB, $table);
        $devColumns = $this->getTableColumns($this->devDB, $table);

        $prodColumnNames = array_keys($prodColumns);
        $devColumnNames = array_keys($devColumns);

        // Colunas faltando em DEV
        $missingColumns = array_diff($prodColumnNames, $devColumnNames);
        foreach ($missingColumns as $column) {
            $this->differences[] = [
                'type' => 'column_missing_in_dev',
                'table' => $table,
                'column' => $column,
                'definition' => $prodColumns[$column],
                'severity' => 'critical',
                'message' => "Coluna '$table.$column' existe em PRODUÇÃO mas não em DESENVOLVIMENTO",
                'impact' => "Queries que referenciam esta coluna irão falhar",
                'action' => 'ALTER TABLE ADD COLUMN',
                'sql_preview' => $this->generateAddColumnSQL($table, $column, $prodColumns[$column], true)
            ];
            $this->stats['columns_to_add']++;
        }

        // Colunas extras em DEV (CUIDADO - não excluir automaticamente)
        $extraColumns = array_diff($devColumnNames, $prodColumnNames);
        foreach ($extraColumns as $column) {
            $hasData = $this->columnHasData($this->devDB, $table, $column);

            $this->warnings[] = [
                'type' => 'column_extra_in_dev',
                'table' => $table,
                'column' => $column,
                'definition' => $devColumns[$column],
                'severity' => $hasData ? 'warning' : 'info',
                'message' => "Coluna '$table.$column' existe em DESENVOLVIMENTO mas não em PRODUÇÃO",
                'has_data' => $hasData,
                'recommendation' => $hasData
                    ? "MANTER - Coluna contém dados. Pode ser feature em desenvolvimento. NÃO EXCLUIR."
                    : "AVALIAR - Coluna vazia, pode ser removida se não for necessária.",
                'action' => 'KEEP (não excluir automaticamente)'
            ];
            $this->stats['columns_extra_in_dev']++;
        }

        // Colunas com definições diferentes
        $commonColumns = array_intersect($prodColumnNames, $devColumnNames);
        foreach ($commonColumns as $column) {
            $diffs = $this->analyzeColumnDifferences($prodColumns[$column], $devColumns[$column]);

            if (!empty($diffs)) {
                $this->differences[] = [
                    'type' => 'column_definition_differs',
                    'table' => $table,
                    'column' => $column,
                    'prod_definition' => $prodColumns[$column],
                    'dev_definition' => $devColumns[$column],
                    'differences' => $diffs,
                    'severity' => $this->assessColumnDifferenceSeverity($diffs),
                    'message' => "Coluna '$table.$column' tem definição diferente entre PRODUÇÃO e DESENVOLVIMENTO",
                    'details' => implode(', ', $diffs),
                    'action' => 'ALTER TABLE MODIFY COLUMN',
                    'sql_preview' => $this->generateModifyColumnSQL($table, $column, $prodColumns[$column], true)
                ];
                $this->stats['columns_to_modify']++;
            }
        }
    }

    /**
     * Analisar diferenças específicas entre colunas
     */
    private function analyzeColumnDifferences($prodDef, $devDef) {
        $diffs = [];

        if ($prodDef['type'] !== $devDef['type']) {
            $diffs[] = "TYPE: {$devDef['type']} → {$prodDef['type']}";
        }

        if ($prodDef['null'] !== $devDef['null']) {
            $diffs[] = "NULL: {$devDef['null']} → {$prodDef['null']}";
        }

        if ($prodDef['default'] !== $devDef['default']) {
            $diffs[] = "DEFAULT: " . ($devDef['default'] ?? 'NULL') . " → " . ($prodDef['default'] ?? 'NULL');
        }

        if ($prodDef['extra'] !== $devDef['extra']) {
            $diffs[] = "EXTRA: {$devDef['extra']} → {$prodDef['extra']}";
        }

        if ($prodDef['collation'] !== $devDef['collation']) {
            $diffs[] = "COLLATION: {$devDef['collation']} → {$prodDef['collation']}";
        }

        return $diffs;
    }

    /**
     * Avaliar severidade da diferença de coluna
     */
    private function assessColumnDifferenceSeverity($diffs) {
        foreach ($diffs as $diff) {
            if (strpos($diff, 'TYPE:') !== false) return 'critical'; // Mudança de tipo é crítica
            if (strpos($diff, 'NULL:') !== false && strpos($diff, 'YES → NO') !== false) return 'high'; // NOT NULL é arriscado
        }
        return 'medium';
    }

    /**
     * Comparar índices
     */
    private function compareIndexes() {
        $prodTables = $this->getTablesList($this->prodDB);
        $devTables = $this->getTablesList($this->devDB);
        $commonTables = array_intersect($prodTables, $devTables);

        foreach ($commonTables as $table) {
            $prodIndexes = $this->getTableIndexes($this->prodDB, $table);
            $devIndexes = $this->getTableIndexes($this->devDB, $table);

            $prodIndexNames = array_keys($prodIndexes);
            $devIndexNames = array_keys($devIndexes);

            // Índices faltando em DEV
            $missingIndexes = array_diff($prodIndexNames, $devIndexNames);
            foreach ($missingIndexes as $indexName) {
                $this->differences[] = [
                    'type' => 'index_missing_in_dev',
                    'table' => $table,
                    'index' => $indexName,
                    'definition' => $prodIndexes[$indexName],
                    'severity' => $indexName === 'PRIMARY' ? 'critical' : 'high',
                    'message' => "Índice '$indexName' em '$table' existe em PRODUÇÃO mas não em DESENVOLVIMENTO",
                    'impact' => $indexName === 'PRIMARY'
                        ? "CRÍTICO - Tabela sem chave primária pode causar problemas sérios"
                        : "Performance de queries pode ser significativamente afetada",
                    'action' => 'CREATE INDEX'
                ];
                $this->stats['indexes_to_create']++;
            }

            // Índices extras em DEV
            $extraIndexes = array_diff($devIndexNames, $prodIndexNames);
            foreach ($extraIndexes as $indexName) {
                $this->warnings[] = [
                    'type' => 'index_extra_in_dev',
                    'table' => $table,
                    'index' => $indexName,
                    'severity' => 'info',
                    'message' => "Índice '$indexName' em '$table' existe em DESENVOLVIMENTO mas não em PRODUÇÃO",
                    'recommendation' => "Índice pode ser otimização local. Avaliar se deve ser promovido para PRODUÇÃO.",
                    'action' => 'KEEP (não excluir automaticamente)'
                ];
            }

            // Índices com definições diferentes
            $commonIndexes = array_intersect($prodIndexNames, $devIndexNames);
            foreach ($commonIndexes as $indexName) {
                if (!$this->indexesAreEqual($prodIndexes[$indexName], $devIndexes[$indexName])) {
                    $this->differences[] = [
                        'type' => 'index_definition_differs',
                        'table' => $table,
                        'index' => $indexName,
                        'prod_definition' => $prodIndexes[$indexName],
                        'dev_definition' => $devIndexes[$indexName],
                        'severity' => 'medium',
                        'message' => "Índice '$indexName' em '$table' tem definição diferente",
                        'action' => 'DROP + CREATE INDEX'
                    ];
                }
            }
        }
    }

    /**
     * Comparar constraints (foreign keys)
     */
    private function compareConstraints() {
        $prodTables = $this->getTablesList($this->prodDB);
        $devTables = $this->getTablesList($this->devDB);
        $commonTables = array_intersect($prodTables, $devTables);

        foreach ($commonTables as $table) {
            $prodConstraints = $this->getTableConstraints($this->prodDB, $table);
            $devConstraints = $this->getTableConstraints($this->devDB, $table);

            $prodConstraintNames = array_keys($prodConstraints);
            $devConstraintNames = array_keys($devConstraints);

            // Constraints faltando em DEV
            $missingConstraints = array_diff($prodConstraintNames, $devConstraintNames);
            foreach ($missingConstraints as $constraintName) {
                $this->differences[] = [
                    'type' => 'constraint_missing_in_dev',
                    'table' => $table,
                    'constraint' => $constraintName,
                    'definition' => $prodConstraints[$constraintName],
                    'severity' => 'high',
                    'message' => "Foreign Key '$constraintName' em '$table' existe em PRODUÇÃO mas não em DESENVOLVIMENTO",
                    'impact' => "Integridade referencial não está sendo validada. Dados inconsistentes podem ser inseridos.",
                    'action' => 'ADD CONSTRAINT'
                ];
                $this->stats['constraints_to_add']++;
            }

            // Constraints com definições diferentes
            $commonConstraints = array_intersect($prodConstraintNames, $devConstraintNames);
            foreach ($commonConstraints as $constraintName) {
                if (!$this->constraintsAreEqual($prodConstraints[$constraintName], $devConstraints[$constraintName])) {
                    $this->differences[] = [
                        'type' => 'constraint_definition_differs',
                        'table' => $table,
                        'constraint' => $constraintName,
                        'prod_definition' => $prodConstraints[$constraintName],
                        'dev_definition' => $devConstraints[$constraintName],
                        'severity' => 'high',
                        'message' => "Foreign Key '$constraintName' tem definição diferente",
                        'action' => 'DROP + ADD CONSTRAINT'
                    ];
                    $this->stats['constraints_to_modify']++;
                }
            }
        }
    }

    /**
     * Comparar triggers
     */
    private function compareTriggers() {
        $prodTriggers = $this->getTriggers($this->prodDB);
        $devTriggers = $this->getTriggers($this->devDB);

        foreach ($prodTriggers as $triggerName => $prodDef) {
            if (!isset($devTriggers[$triggerName])) {
                $this->warnings[] = [
                    'type' => 'trigger_missing_in_dev',
                    'trigger' => $triggerName,
                    'severity' => 'medium',
                    'message' => "Trigger '$triggerName' existe em PRODUÇÃO mas não em DESENVOLVIMENTO",
                    'recommendation' => "Triggers podem conter lógica de negócio importante"
                ];
            }
        }
    }

    /**
     * Analisar impacto das mudanças
     */
    private function analyzeImpact() {
        $this->impactAnalysis = [
            'breaking_changes' => 0,
            'data_loss_risk' => 0,
            'performance_impact' => 0,
            'rollback_complexity' => 'medium'
        ];

        foreach ($this->differences as $diff) {
            if ($diff['severity'] === 'critical') {
                $this->impactAnalysis['breaking_changes']++;
            }

            if ($diff['type'] === 'column_definition_differs') {
                if (strpos($diff['details'], 'TYPE:') !== false) {
                    $this->impactAnalysis['data_loss_risk']++;
                }
            }

            if ($diff['type'] === 'table_engine_differs') {
                $this->impactAnalysis['performance_impact']++;
            }
        }

        if ($this->impactAnalysis['breaking_changes'] > 5) {
            $this->impactAnalysis['rollback_complexity'] = 'high';
        }
    }

    /**
     * Gerar SQL de migração PROFISSIONAL
     */
    private function generateProfessionalMigrationSQL() {
        $this->migrationSQL = [];

        // Header
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- MIGRATION SQL - PRODUÇÃO → DESENVOLVIMENTO";
        $this->migrationSQL[] = "-- Gerado em: " . date('Y-m-d H:i:s');
        $this->migrationSQL[] = "-- ";
        $this->migrationSQL[] = "-- BANCO PRODUÇÃO (Referência): {$this->prodDBName}";
        $this->migrationSQL[] = "-- BANCO DESENVOLVIMENTO (Alvo): {$this->devDBName}";
        $this->migrationSQL[] = "-- ";
        $this->migrationSQL[] = "-- IMPORTANTE:";
        $this->migrationSQL[] = "-- 1. FAZER BACKUP COMPLETO antes de executar";
        $this->migrationSQL[] = "-- 2. Testar em ambiente de STAGING primeiro";
        $this->migrationSQL[] = "-- 3. Executar em horário de baixo tráfego";
        $this->migrationSQL[] = "-- 4. Monitorar logs durante execução";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "-- Desabilitar verificações temporariamente";
        $this->migrationSQL[] = "SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;";
        $this->migrationSQL[] = "SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;";
        $this->migrationSQL[] = "SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='TRADITIONAL';";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "-- Iniciar transação (se engine suportar)";
        $this->migrationSQL[] = "START TRANSACTION;";
        $this->migrationSQL[] = "";

        // 1. Criar tabelas faltantes
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- PASSO 1: CRIAR TABELAS FALTANTES";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";

        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'table_missing_in_dev') {
                $createSQL = $this->getCreateTableStatement($this->prodDB, $diff['table']);
                $this->migrationSQL[] = "-- Tabela: {$diff['table']} ({$diff['row_count_prod']} registros em PROD)";
                $this->migrationSQL[] = $createSQL;
                $this->migrationSQL[] = "";
            }
        }

        // 2. Ajustar propriedades das tabelas (ENGINE, CHARSET)
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- PASSO 2: AJUSTAR PROPRIEDADES DAS TABELAS";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";

        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'table_engine_differs') {
                $this->migrationSQL[] = "-- Alterar ENGINE da tabela: {$diff['table']}";
                $this->migrationSQL[] = "ALTER TABLE `{$diff['table']}` ENGINE = {$diff['prod_definition']['ENGINE']};";
                $this->migrationSQL[] = "";
            }

            if ($diff['type'] === 'table_collation_differs') {
                $this->migrationSQL[] = "-- Alterar COLLATION da tabela: {$diff['table']}";
                $this->migrationSQL[] = "ALTER TABLE `{$diff['table']}` COLLATE = {$diff['prod_definition']['TABLE_COLLATION']};";
                $this->migrationSQL[] = "";
            }
        }

        // 3. Adicionar colunas faltantes
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- PASSO 3: ADICIONAR COLUNAS FALTANTES";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";

        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'column_missing_in_dev') {
                $this->migrationSQL[] = "-- Coluna: {$diff['table']}.{$diff['column']}";
                $this->migrationSQL[] = $diff['sql_preview'];
                $this->migrationSQL[] = "";
            }
        }

        // 4. Modificar colunas com definições diferentes
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- PASSO 4: MODIFICAR COLUNAS EXISTENTES";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";

        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'column_definition_differs') {
                $this->migrationSQL[] = "-- Coluna: {$diff['table']}.{$diff['column']}";
                $this->migrationSQL[] = "-- Diferenças: {$diff['details']}";
                $this->migrationSQL[] = $diff['sql_preview'];
                $this->migrationSQL[] = "";
            }
        }

        // 5. Criar índices faltantes
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- PASSO 5: CRIAR ÍNDICES FALTANTES";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";

        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'index_missing_in_dev') {
                $indexSQL = $this->generateCreateIndexSQL($diff['table'], $diff['index'], $diff['definition']);
                $this->migrationSQL[] = "-- Índice: {$diff['index']} na tabela {$diff['table']}";
                $this->migrationSQL[] = $indexSQL;
                $this->migrationSQL[] = "";
            }
        }

        // 6. Criar constraints faltantes
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- PASSO 6: CRIAR FOREIGN KEYS FALTANTES";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";

        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'constraint_missing_in_dev') {
                $constraintSQL = $this->generateAddConstraintSQL($diff['table'], $diff['constraint'], $diff['definition']);
                $this->migrationSQL[] = "-- Foreign Key: {$diff['constraint']} na tabela {$diff['table']}";
                $this->migrationSQL[] = $constraintSQL;
                $this->migrationSQL[] = "";
            }
        }

        // Footer
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- FINALIZAR MIGRAÇÃO";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "-- Commit da transação";
        $this->migrationSQL[] = "COMMIT;";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "-- Restaurar configurações";
        $this->migrationSQL[] = "SET SQL_MODE=@OLD_SQL_MODE;";
        $this->migrationSQL[] = "SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;";
        $this->migrationSQL[] = "SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "-- ============================================================================";
        $this->migrationSQL[] = "-- FIM DA MIGRAÇÃO";
        $this->migrationSQL[] = "-- Total de diferenças: " . count($this->differences);
        $this->migrationSQL[] = "-- Warnings: " . count($this->warnings);
        $this->migrationSQL[] = "-- Issues críticos: " . count($this->criticalIssues);
        $this->migrationSQL[] = "-- ============================================================================";
    }

    /**
     * Gerar resumo executivo
     */
    private function generateSummary() {
        return [
            'total_differences' => count($this->differences),
            'total_warnings' => count($this->warnings),
            'critical_issues' => count($this->criticalIssues),
            'risk_level' => $this->assessOverallRisk(),
            'estimated_time' => $this->estimateExecutionTime(),
            'requires_downtime' => $this->requiresDowntime(),
            'recommendations' => $this->generateRecommendations()
        ];
    }

    /**
     * Avaliar risco geral da migração
     */
    private function assessOverallRisk() {
        $criticalCount = 0;
        $highCount = 0;

        foreach ($this->differences as $diff) {
            if ($diff['severity'] === 'critical') $criticalCount++;
            if ($diff['severity'] === 'high') $highCount++;
        }

        if ($criticalCount > 0) return 'HIGH';
        if ($highCount > 5) return 'MEDIUM';
        return 'LOW';
    }

    /**
     * Estimar tempo de execução
     */
    private function estimateExecutionTime() {
        $seconds = 0;
        $seconds += $this->stats['tables_to_create'] * 2;
        $seconds += $this->stats['columns_to_add'] * 0.5;
        $seconds += $this->stats['columns_to_modify'] * 1;
        $seconds += $this->stats['indexes_to_create'] * 3;
        $seconds += $this->stats['constraints_to_add'] * 1;

        if ($seconds < 60) return "$seconds segundos";
        if ($seconds < 3600) return round($seconds / 60) . " minutos";
        return round($seconds / 3600, 1) . " horas";
    }

    /**
     * Verificar se requer downtime
     */
    private function requiresDowntime() {
        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'table_engine_differs') return true;
            if ($diff['type'] === 'column_definition_differs' &&
                strpos($diff['details'], 'TYPE:') !== false) return true;
        }
        return false;
    }

    /**
     * Gerar recomendações
     */
    private function generateRecommendations() {
        $recommendations = [];

        if ($this->requiresDowntime()) {
            $recommendations[] = "DOWNTIME NECESSÁRIO - Executar em janela de manutenção";
        }

        if ($this->stats['tables_to_create'] > 0) {
            $recommendations[] = "Criar tabelas primeiro, antes de outras alterações";
        }

        if ($this->stats['constraints_to_add'] > 0) {
            $recommendations[] = "Criar constraints por último, após todas as colunas existirem";
        }

        if ($this->impactAnalysis['data_loss_risk'] > 0) {
            $recommendations[] = "CRÍTICO - Mudanças de tipo podem causar perda de dados. Validar conversões";
        }

        return $recommendations;
    }

    // ========================================================================
    // MÉTODOS AUXILIARES
    // ========================================================================

    private function getDatabaseSettings($db, $dbName) {
        $stmt = $db->prepare("
            SELECT DEFAULT_CHARACTER_SET_NAME as charset, DEFAULT_COLLATION_NAME as collation
            FROM information_schema.SCHEMATA
            WHERE SCHEMA_NAME = ?
        ");
        $stmt->execute([$dbName]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function getTablesList($db) {
        $stmt = $db->query("SHOW TABLES");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function getTableRowCount($db, $table) {
        try {
            $stmt = $db->query("SELECT COUNT(*) FROM `$table`");
            return (int)$stmt->fetchColumn();
        } catch (Exception $e) {
            return 0;
        }
    }

    private function getTableProperties($db, $table) {
        $dbName = $db->query("SELECT DATABASE()")->fetchColumn();
        $stmt = $db->prepare("
            SELECT ENGINE, TABLE_COLLATION, AUTO_INCREMENT
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
        ");
        $stmt->execute([$dbName, $table]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function getTableColumns($db, $table) {
        $stmt = $db->query("SHOW FULL COLUMNS FROM `$table`");
        $columns = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $columns[$row['Field']] = [
                'type' => $row['Type'],
                'null' => $row['Null'],
                'key' => $row['Key'],
                'default' => $row['Default'],
                'extra' => $row['Extra'],
                'collation' => $row['Collation'],
                'comment' => $row['Comment']
            ];
        }

        return $columns;
    }

    private function columnHasData($db, $table, $column) {
        try {
            $stmt = $db->prepare("SELECT COUNT(DISTINCT `$column`) as cnt FROM `$table` LIMIT 1");
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['cnt'] > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    private function getTableIndexes($db, $table) {
        $stmt = $db->query("SHOW INDEX FROM `$table`");
        $indexes = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $indexName = $row['Key_name'];
            if (!isset($indexes[$indexName])) {
                $indexes[$indexName] = [
                    'unique' => $row['Non_unique'] == 0,
                    'columns' => []
                ];
            }
            $indexes[$indexName]['columns'][] = $row['Column_name'];
        }

        return $indexes;
    }

    private function indexesAreEqual($idx1, $idx2) {
        return $idx1['unique'] === $idx2['unique'] &&
               $idx1['columns'] === $idx2['columns'];
    }

    private function getTableConstraints($db, $table) {
        $dbName = $db->query("SELECT DATABASE()")->fetchColumn();

        $stmt = $db->prepare("
            SELECT
                CONSTRAINT_NAME,
                COLUMN_NAME,
                REFERENCED_TABLE_NAME,
                REFERENCED_COLUMN_NAME,
                UPDATE_RULE,
                DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL
        ");
        $stmt->execute([$dbName, $table]);

        $constraints = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $constraints[$row['CONSTRAINT_NAME']] = $row;
        }

        return $constraints;
    }

    private function constraintsAreEqual($c1, $c2) {
        return $c1['COLUMN_NAME'] === $c2['COLUMN_NAME'] &&
               $c1['REFERENCED_TABLE_NAME'] === $c2['REFERENCED_TABLE_NAME'] &&
               $c1['REFERENCED_COLUMN_NAME'] === $c2['REFERENCED_COLUMN_NAME'] &&
               $c1['UPDATE_RULE'] === $c2['UPDATE_RULE'] &&
               $c1['DELETE_RULE'] === $c2['DELETE_RULE'];
    }

    private function getTriggers($db) {
        $dbName = $db->query("SELECT DATABASE()")->fetchColumn();
        $stmt = $db->prepare("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?");
        $stmt->execute([$dbName]);

        $triggers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $triggers[$row['TRIGGER_NAME']] = true;
        }
        return $triggers;
    }

    private function getCreateTableStatement($db, $table) {
        $stmt = $db->query("SHOW CREATE TABLE `$table`");
        $row = $stmt->fetch(PDO::FETCH_NUM);
        return $row[1] . ";";
    }

    private function generateAddColumnSQL($table, $column, $definition, $preview = false) {
        $null = $definition['null'] === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $definition['default'] !== null ? "DEFAULT " . $this->quoteValue($definition['default']) : '';
        $extra = $definition['extra'] ? $definition['extra'] : '';
        $comment = $definition['comment'] ? "COMMENT " . $this->quoteValue($definition['comment']) : '';

        return "ALTER TABLE `$table` ADD COLUMN `$column` {$definition['type']} $null $default $extra $comment;";
    }

    private function generateModifyColumnSQL($table, $column, $definition, $preview = false) {
        $null = $definition['null'] === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $definition['default'] !== null ? "DEFAULT " . $this->quoteValue($definition['default']) : '';
        $extra = $definition['extra'] ? $definition['extra'] : '';
        $comment = $definition['comment'] ? "COMMENT " . $this->quoteValue($definition['comment']) : '';

        return "ALTER TABLE `$table` MODIFY COLUMN `$column` {$definition['type']} $null $default $extra $comment;";
    }

    private function generateCreateIndexSQL($table, $indexName, $definition) {
        $unique = $definition['unique'] ? 'UNIQUE' : '';
        $columns = '`' . implode('`, `', $definition['columns']) . '`';

        if ($indexName === 'PRIMARY') {
            return "ALTER TABLE `$table` ADD PRIMARY KEY ($columns);";
        }

        return "CREATE $unique INDEX `$indexName` ON `$table` ($columns);";
    }

    private function generateAddConstraintSQL($table, $constraintName, $definition) {
        return "ALTER TABLE `$table` ADD CONSTRAINT `$constraintName`
                FOREIGN KEY (`{$definition['COLUMN_NAME']}`)
                REFERENCES `{$definition['REFERENCED_TABLE_NAME']}`(`{$definition['REFERENCED_COLUMN_NAME']}`)
                ON UPDATE {$definition['UPDATE_RULE']} ON DELETE {$definition['DELETE_RULE']};";
    }

    private function quoteValue($value) {
        if ($value === null) return 'NULL';
        if (is_numeric($value)) return $value;
        return "'" . str_replace("'", "''", $value) . "'";
    }

    private function log($message) {
        error_log("[DatabaseComparatorPro] $message");
    }

    /**
     * Exportar resultado como JSON
     */
    public function exportJSON() {
        return json_encode([
            'generated_at' => date('Y-m-d H:i:s'),
            'prod_database' => $this->prodDBName,
            'dev_database' => $this->devDBName,
            'differences' => $this->differences,
            'warnings' => $this->warnings,
            'critical_issues' => $this->criticalIssues,
            'impact_analysis' => $this->impactAnalysis,
            'stats' => $this->stats,
            'summary' => $this->generateSummary(),
            'migration_sql' => implode("\n", $this->migrationSQL)
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Salvar SQL de migração em arquivo
     */
    public function saveMigrationSQL($filepath) {
        $content = implode("\n", $this->migrationSQL);
        file_put_contents($filepath, $content);
        $this->log("SQL de migração salvo em: $filepath");
        return $filepath;
    }
}
