<?php
/**
 * Comparador Profissional de Bancos de Dados
 * Compara estrutura entre banco de PRODUÇÃO (referência) e DESENVOLVIMENTO
 *
 * PRINCÍPIOS:
 * 1. Banco de PRODUÇÃO é sempre a referência (nunca excluir dados)
 * 2. Gerar SQL seguro que preserva integridade referencial
 * 3. Detectar diferenças de estrutura (tabelas, colunas, índices, constraints)
 * 4. NUNCA gerar DROP de tabelas ou colunas com dados
 * 5. Priorizar ALTER TABLE sobre CREATE/DROP
 */

class DatabaseComparator {
    private $prodDB;
    private $devDB;
    private $differences = [];
    private $migrationSQL = [];
    private $warnings = [];
    private $stats = [
        'tables_to_create' => 0,
        'tables_to_alter' => 0,
        'columns_to_add' => 0,
        'columns_to_modify' => 0,
        'indexes_to_create' => 0,
        'constraints_to_add' => 0,
        'warnings_count' => 0
    ];

    public function __construct($prodConnection, $devConnection) {
        $this->prodDB = $prodConnection;
        $this->devDB = $devConnection;
    }

    /**
     * Executar comparação completa
     */
    public function compare() {
        $this->differences = [];
        $this->migrationSQL = [];
        $this->warnings = [];

        $this->log("Iniciando comparação de bancos de dados...");

        // 1. Comparar tabelas
        $this->compareTables();

        // 2. Para cada tabela, comparar estrutura
        $this->compareTableStructures();

        // 3. Comparar índices
        $this->compareIndexes();

        // 4. Comparar constraints (foreign keys)
        $this->compareConstraints();

        // 5. Gerar SQL de migração
        $this->generateMigrationSQL();

        $this->log("Comparação concluída. " . count($this->differences) . " diferenças encontradas.");

        return [
            'differences' => $this->differences,
            'migration_sql' => $this->migrationSQL,
            'warnings' => $this->warnings,
            'stats' => $this->stats
        ];
    }

    /**
     * Comparar lista de tabelas
     */
    private function compareTables() {
        $prodTables = $this->getTablesList($this->prodDB);
        $devTables = $this->getTablesList($this->devDB);

        // Tabelas que existem em PROD mas não em DEV (precisam ser criadas em DEV)
        $missingInDev = array_diff($prodTables, $devTables);
        foreach ($missingInDev as $table) {
            $this->differences[] = [
                'type' => 'table_missing_in_dev',
                'table' => $table,
                'severity' => 'high',
                'message' => "Tabela '$table' existe em PRODUÇÃO mas não em DESENVOLVIMENTO"
            ];
            $this->stats['tables_to_create']++;
        }

        // Tabelas que existem em DEV mas não em PROD (CUIDADO - não excluir)
        $extraInDev = array_diff($devTables, $prodTables);
        foreach ($extraInDev as $table) {
            $this->warnings[] = [
                'type' => 'table_extra_in_dev',
                'table' => $table,
                'severity' => 'warning',
                'message' => "Tabela '$table' existe em DESENVOLVIMENTO mas não em PRODUÇÃO (será mantida)"
            ];
        }
    }

    /**
     * Comparar estrutura das tabelas
     */
    private function compareTableStructures() {
        $prodTables = $this->getTablesList($this->prodDB);
        $devTables = $this->getTablesList($this->devDB);

        $commonTables = array_intersect($prodTables, $devTables);

        foreach ($commonTables as $table) {
            $prodColumns = $this->getTableColumns($this->prodDB, $table);
            $devColumns = $this->getTableColumns($this->devDB, $table);

            // Colunas que existem em PROD mas não em DEV
            $prodColumnNames = array_keys($prodColumns);
            $devColumnNames = array_keys($devColumns);

            $missingColumns = array_diff($prodColumnNames, $devColumnNames);
            foreach ($missingColumns as $column) {
                $this->differences[] = [
                    'type' => 'column_missing_in_dev',
                    'table' => $table,
                    'column' => $column,
                    'definition' => $prodColumns[$column],
                    'severity' => 'high',
                    'message' => "Coluna '$table.$column' existe em PRODUÇÃO mas não em DESENVOLVIMENTO"
                ];
                $this->stats['columns_to_add']++;
            }

            // Colunas extras em DEV (não excluir)
            $extraColumns = array_diff($devColumnNames, $prodColumnNames);
            foreach ($extraColumns as $column) {
                $this->warnings[] = [
                    'type' => 'column_extra_in_dev',
                    'table' => $table,
                    'column' => $column,
                    'severity' => 'info',
                    'message' => "Coluna '$table.$column' existe em DESENVOLVIMENTO mas não em PRODUÇÃO (será mantida)"
                ];
            }

            // Colunas com definições diferentes
            $commonColumns = array_intersect($prodColumnNames, $devColumnNames);
            foreach ($commonColumns as $column) {
                if ($this->columnDefinitionsDiffer($prodColumns[$column], $devColumns[$column])) {
                    $this->differences[] = [
                        'type' => 'column_definition_differs',
                        'table' => $table,
                        'column' => $column,
                        'prod_definition' => $prodColumns[$column],
                        'dev_definition' => $devColumns[$column],
                        'severity' => 'medium',
                        'message' => "Coluna '$table.$column' tem definições diferentes entre PRODUÇÃO e DESENVOLVIMENTO"
                    ];
                    $this->stats['columns_to_modify']++;
                }
            }
        }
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
                    'severity' => 'medium',
                    'message' => "Índice '$indexName' em '$table' existe em PRODUÇÃO mas não em DESENVOLVIMENTO"
                ];
                $this->stats['indexes_to_create']++;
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

            $missingConstraints = array_diff($prodConstraintNames, $devConstraintNames);
            foreach ($missingConstraints as $constraintName) {
                $this->differences[] = [
                    'type' => 'constraint_missing_in_dev',
                    'table' => $table,
                    'constraint' => $constraintName,
                    'definition' => $prodConstraints[$constraintName],
                    'severity' => 'medium',
                    'message' => "Constraint '$constraintName' em '$table' existe em PRODUÇÃO mas não em DESENVOLVIMENTO"
                ];
                $this->stats['constraints_to_add']++;
            }
        }
    }

    /**
     * Gerar SQL de migração
     */
    private function generateMigrationSQL() {
        $this->migrationSQL = [];

        $this->migrationSQL[] = "-- ========================================";
        $this->migrationSQL[] = "-- MIGRATION SQL - PRODUÇÃO → DESENVOLVIMENTO";
        $this->migrationSQL[] = "-- Gerado em: " . date('Y-m-d H:i:s');
        $this->migrationSQL[] = "-- ========================================";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "SET FOREIGN_KEY_CHECKS = 0;";
        $this->migrationSQL[] = "";

        // 1. Criar tabelas faltantes
        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'table_missing_in_dev') {
                $createSQL = $this->getCreateTableStatement($this->prodDB, $diff['table']);
                $this->migrationSQL[] = "-- Criar tabela: " . $diff['table'];
                $this->migrationSQL[] = $createSQL;
                $this->migrationSQL[] = "";
            }
        }

        // 2. Adicionar colunas faltantes
        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'column_missing_in_dev') {
                $alterSQL = $this->generateAddColumnSQL($diff['table'], $diff['column'], $diff['definition']);
                $this->migrationSQL[] = "-- Adicionar coluna: " . $diff['table'] . "." . $diff['column'];
                $this->migrationSQL[] = $alterSQL;
                $this->migrationSQL[] = "";
            }
        }

        // 3. Modificar colunas com definições diferentes
        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'column_definition_differs') {
                $modifySQL = $this->generateModifyColumnSQL($diff['table'], $diff['column'], $diff['prod_definition']);
                $this->migrationSQL[] = "-- Modificar coluna: " . $diff['table'] . "." . $diff['column'];
                $this->migrationSQL[] = $modifySQL;
                $this->migrationSQL[] = "";
            }
        }

        // 4. Criar índices faltantes
        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'index_missing_in_dev') {
                $indexSQL = $this->generateCreateIndexSQL($diff['table'], $diff['index'], $diff['definition']);
                $this->migrationSQL[] = "-- Criar índice: " . $diff['index'];
                $this->migrationSQL[] = $indexSQL;
                $this->migrationSQL[] = "";
            }
        }

        // 5. Criar constraints faltantes
        foreach ($this->differences as $diff) {
            if ($diff['type'] === 'constraint_missing_in_dev') {
                $constraintSQL = $this->generateAddConstraintSQL($diff['table'], $diff['constraint'], $diff['definition']);
                $this->migrationSQL[] = "-- Criar constraint: " . $diff['constraint'];
                $this->migrationSQL[] = $constraintSQL;
                $this->migrationSQL[] = "";
            }
        }

        $this->migrationSQL[] = "SET FOREIGN_KEY_CHECKS = 1;";
        $this->migrationSQL[] = "";
        $this->migrationSQL[] = "-- FIM DA MIGRAÇÃO";
    }

    /**
     * Obter lista de tabelas
     */
    private function getTablesList($db) {
        $stmt = $db->query("SHOW TABLES");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Obter colunas de uma tabela
     */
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

    /**
     * Obter índices de uma tabela
     */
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

    /**
     * Obter constraints de uma tabela
     */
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

    /**
     * Obter CREATE TABLE de uma tabela
     */
    private function getCreateTableStatement($db, $table) {
        $stmt = $db->query("SHOW CREATE TABLE `$table`");
        $row = $stmt->fetch(PDO::FETCH_NUM);
        return $row[1] . ";";
    }

    /**
     * Gerar SQL para adicionar coluna
     */
    private function generateAddColumnSQL($table, $column, $definition) {
        $null = $definition['null'] === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $definition['default'] !== null ? "DEFAULT " . $this->quoteValue($definition['default']) : '';
        $extra = $definition['extra'] ? $definition['extra'] : '';
        $comment = $definition['comment'] ? "COMMENT " . $this->quoteValue($definition['comment']) : '';

        return "ALTER TABLE `$table` ADD COLUMN `$column` {$definition['type']} $null $default $extra $comment;";
    }

    /**
     * Gerar SQL para modificar coluna
     */
    private function generateModifyColumnSQL($table, $column, $definition) {
        $null = $definition['null'] === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $definition['default'] !== null ? "DEFAULT " . $this->quoteValue($definition['default']) : '';
        $extra = $definition['extra'] ? $definition['extra'] : '';
        $comment = $definition['comment'] ? "COMMENT " . $this->quoteValue($definition['comment']) : '';

        return "ALTER TABLE `$table` MODIFY COLUMN `$column` {$definition['type']} $null $default $extra $comment;";
    }

    /**
     * Gerar SQL para criar índice
     */
    private function generateCreateIndexSQL($table, $indexName, $definition) {
        $unique = $definition['unique'] ? 'UNIQUE' : '';
        $columns = '`' . implode('`, `', $definition['columns']) . '`';

        if ($indexName === 'PRIMARY') {
            return "ALTER TABLE `$table` ADD PRIMARY KEY ($columns);";
        }

        return "CREATE $unique INDEX `$indexName` ON `$table` ($columns);";
    }

    /**
     * Gerar SQL para adicionar constraint
     */
    private function generateAddConstraintSQL($table, $constraintName, $definition) {
        return "ALTER TABLE `$table` ADD CONSTRAINT `$constraintName`
                FOREIGN KEY (`{$definition['COLUMN_NAME']}`)
                REFERENCES `{$definition['REFERENCED_TABLE_NAME']}`(`{$definition['REFERENCED_COLUMN_NAME']}`)
                ON UPDATE {$definition['UPDATE_RULE']} ON DELETE {$definition['DELETE_RULE']};";
    }

    /**
     * Verificar se definições de coluna diferem
     */
    private function columnDefinitionsDiffer($prodDef, $devDef) {
        return $prodDef['type'] !== $devDef['type'] ||
               $prodDef['null'] !== $devDef['null'] ||
               $prodDef['default'] !== $devDef['default'] ||
               $prodDef['extra'] !== $devDef['extra'];
    }

    /**
     * Quote valor para SQL
     */
    private function quoteValue($value) {
        if ($value === null) {
            return 'NULL';
        }
        if (is_numeric($value)) {
            return $value;
        }
        return "'" . str_replace("'", "''", $value) . "'";
    }

    /**
     * Log de operações
     */
    private function log($message) {
        error_log("[DatabaseComparator] $message");
    }

    /**
     * Exportar resultado como JSON
     */
    public function exportJSON() {
        return json_encode([
            'generated_at' => date('Y-m-d H:i:s'),
            'differences' => $this->differences,
            'warnings' => $this->warnings,
            'stats' => $this->stats,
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
