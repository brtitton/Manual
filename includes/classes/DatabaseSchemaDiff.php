<?php

/**
 * Motor de comparação de schema de banco de dados.
 * Reutilizável por admin_database_diff.php e admin_system_update_db.php.
 * Nunca acessa dados — apenas DDL (CREATE TABLE, ALTER, índices).
 */
class DatabaseSchemaDiff
{
    // ── Ponto de entrada público ────────────────────────────────────────────

    public static function compareFromSqlStrings(string $productionSql, string $developmentSql): array
    {
        $prodSchema = self::parseSchema($productionSql);
        $devSchema  = self::parseSchema($developmentSql);

        if (empty($prodSchema['tables']) || empty($devSchema['tables'])) {
            throw new RuntimeException('Não foi possível identificar CREATE TABLE nos arquivos informados.');
        }

        return self::compare($prodSchema, $devSchema);
    }

    public static function compareFromFiles(string $productionFile, string $developmentFile): array
    {
        $prodSql = @file_get_contents($productionFile);
        $devSql  = @file_get_contents($developmentFile);

        if ($prodSql === false) {
            throw new RuntimeException('Não foi possível ler o schema de produção: ' . basename($productionFile));
        }
        if ($devSql === false) {
            throw new RuntimeException('Não foi possível ler o schema de desenvolvimento: ' . basename($developmentFile));
        }

        return self::compareFromSqlStrings($prodSql, $devSql);
    }

    public static function saveDiffToFile(string $sql, string $dir): string
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório de saída: ' . $dir);
        }

        $filename = 'database_diff_' . date('Ymd_His') . '.sql';
        $path     = $dir . '/' . $filename;

        if (file_put_contents($path, $sql, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível salvar o SQL de ajuste.');
        }

        return $path;
    }

    // ── Comparação ──────────────────────────────────────────────────────────

    public static function compare(array $production, array $development): array
    {
        $sql     = [];
        $notes   = [];
        $details = [];
        $summary = [
            'tables_missing'  => 0,
            'columns_added'   => 0,
            'columns_changed' => 0,
            'indexes_added'   => 0,
            'review'          => 0,
            'critical'        => 0,
        ];

        $sql[] = '-- Ajuste gerado pelo sistema de atualizacao GLPI';
        $sql[] = '-- Aplicar sempre primeiro em ambiente de homologacao.';
        $sql[] = '-- Operacoes destrutivas sao geradas apenas como comentarios para revisao.';
        $sql[] = '-- Padrao oficial de banco: utf8mb4 COLLATE utf8mb4_general_ci.';
        $sql[] = '-- Diferencas apenas de CHARACTER SET/COLLATE sao bloqueadas e nao geram ALTER.';
        $sql[] = 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";';
        $sql[] = 'START TRANSACTION;';
        $sql[] = 'SET time_zone = "+00:00";';
        $sql[] = '';

        foreach ($development['tables'] as $table => $devTable) {
            if (!isset($production['tables'][$table])) {
                $summary['tables_missing']++;
                $notes[] = "Tabela ausente na produção: $table";
                $details[] = self::detail(
                    'table_missing', $table, '',
                    'Não existe na produção',
                    'Tabela existe no desenvolvimento',
                    $devTable['create'],
                    'A produção passa a ter uma nova tabela. Em geral é necessário quando a nova versão criou uma funcionalidade nova.',
                    'medium',
                    [
                        'column_count' => count($devTable['columns']),
                        'columns'      => array_values(array_map(
                            fn($name, $col) => ['name' => $name, 'definition' => $col['definition']],
                            array_keys($devTable['columns']),
                            $devTable['columns']
                        )),
                        'create_sql' => $devTable['create'],
                    ]
                );
                $sql[] = '-- Tabela nova em desenvolvimento';
                $sql[] = $devTable['create'];
                $sql[] = '';
                continue;
            }

            $prodTable = $production['tables'][$table];
            if (($prodTable['source_status'] ?? '') === 'expected_absent') {
                $summary['review']++;
                $summary['critical']++;
                $notes[] = "Tabela esperada pelo projeto, mas ausente no banco de origem: $table";
                $details[] = self::detail(
                    'table_expected_absent_in_source',
                    $table,
                    '',
                    'Não existia fisicamente no banco exportado; foi incluída apenas pela estrutura esperada do projeto.',
                    'Tabela existe no desenvolvimento',
                    $devTable['create'],
                    'Bloqueie a atualização até criar ou validar esta tabela na produção. Ela é usada pelo projeto e não pode ficar apenas como estrutura suplementar de exportação.',
                    'critical',
                    [
                        'source' => $prodTable['expected_source'] ?? '',
                        'column_count' => count($devTable['columns']),
                        'columns' => array_values(array_map(
                            fn($name, $col) => ['name' => $name, 'definition' => $col['definition']],
                            array_keys($devTable['columns']),
                            $devTable['columns']
                        )),
                    ]
                );
                $sql[] = '-- BLOQUEIO: tabela esperada pelo projeto ausente no banco de origem: ' . $table;
                $sql[] = '-- Origem: ' . ($prodTable['expected_source'] ?? 'includes/sql');
                $sql[] = '-- Crie/valide esta tabela na produção antes de aplicar a atualização.';
                $sql[] = '';
            }

            foreach ($devTable['columns'] as $column => $devColumn) {
                if (!isset($prodTable['columns'][$column])) {
                    $summary['columns_added']++;
                    $after     = self::previousColumn($devTable['columns'], $column);
                    $statement = "ALTER TABLE `$table` ADD COLUMN " . $devColumn['definition']
                               . ($after ? " AFTER `$after`" : ' FIRST') . ';';
                    $details[] = self::detail(
                        'column_missing', $table, $column,
                        'Não existe na produção',
                        $devColumn['definition'],
                        $statement,
                        'A produção passa a aceitar o novo dado usado pelo desenvolvimento.',
                        'low'
                    );
                    $sql[] = $statement;
                    continue;
                }

                if ($devColumn['normalized'] !== $prodTable['columns'][$column]['normalized']) {
                    $summary['columns_changed']++;
                    $notes[]   = "Coluna com definição diferente: $table.$column";
                    $statement = "ALTER TABLE `$table` MODIFY COLUMN " . $devColumn['definition'] . ';';
                    $details[] = self::detail(
                        'column_changed', $table, $column,
                        $prodTable['columns'][$column]['definition'],
                        $devColumn['definition'],
                        $statement,
                        'Altera o formato da coluna na produção. Revise antes de aplicar quando envolver tamanho menor, NOT NULL ou mudança de tipo.',
                        'high'
                    );
                    $sql[] = $statement;
                }
            }

            foreach ($prodTable['columns'] as $column => $prodColumn) {
                if (!isset($devTable['columns'][$column])) {
                    $summary['review']++;
                    $statement = "ALTER TABLE `$table` DROP COLUMN `$column`;";
                    $details[] = self::detail(
                        'column_extra_production', $table, $column,
                        $prodColumn['definition'],
                        'Não existe no desenvolvimento',
                        '-- REVISAR: ' . $statement,
                        'Pode representar coluna antiga ou customização local. SQL comentado para evitar exclusão automática.',
                        'critical'
                    );
                    $sql[] = '-- REVISAR: ' . $statement;
                }
            }

            foreach ($devTable['indexes'] as $key => $indexSql) {
                if (!isset($prodTable['indexes'][$key]) && stripos($indexSql, 'PRIMARY KEY') !== 0) {
                    $summary['indexes_added']++;
                    $statement = "ALTER TABLE `$table` ADD " . $indexSql . ';';
                    $details[] = self::detail(
                        'index_missing', $table, '',
                        'Índice não existe na produção',
                        $indexSql,
                        $statement,
                        'Adiciona índice usado no desenvolvimento. Em tabelas grandes pode demorar para executar.',
                        'medium'
                    );
                    $sql[] = $statement;
                }
            }
        }

        foreach ($production['tables'] as $table => $_) {
            if (!isset($development['tables'][$table])) {
                $summary['review']++;
                $summary['critical']++;
                $notes[]   = "Tabela existe em produção e não existe no desenvolvimento: $table";
                $statement = "DROP TABLE `$table`;";
                $details[] = self::detail(
                    'table_extra_production', $table, '',
                    'Tabela existe na produção',
                    'Não existe no desenvolvimento',
                    '-- REVISAR: ' . $statement,
                    'Pode conter dados históricos ou customização local. SQL comentado porque remover tabela pode causar perda de dados.',
                    'critical'
                );
                $sql[] = '-- REVISAR: ' . $statement;
            }
        }

        $sql[] = '';
        $sql[] = 'COMMIT;';

        return [
            'sql'     => implode("\n", $sql) . "\n",
            'summary' => $summary,
            'notes'   => $notes,
            'details' => $details,
        ];
    }

    // ── Parsing ─────────────────────────────────────────────────────────────

    public static function parseSchema(string $sql): array
    {
        $schema  = ['tables' => []];
        $creates = self::extractCreateTables($sql);

        foreach ($creates as $info) {
            $columns = [];
            $indexes = [];

            foreach (self::splitCreateLines($info['body']) as $line) {
                $trim = trim($line);

                if (preg_match('/^`([^`]+)`\s+(.+)$/s', $trim, $m)) {
                    $definition           = self::officialColumnDefinition('`' . $m[1] . '` ' . trim($m[2]));
                    $columns[$m[1]]       = [
                        'definition' => $definition,
                        'normalized' => self::normalizeDefinition(trim($m[2])),
                    ];
                    continue;
                }

                if (preg_match('/^(PRIMARY\s+KEY|UNIQUE\s+KEY|KEY|INDEX|FULLTEXT\s+KEY)\s+/i', $trim)) {
                    $indexKey          = self::normalizeDefinition($trim);
                    $indexes[$indexKey] = $trim;
                }
            }

            $schema['tables'][$info['table']] = [
                'create'  => rtrim(self::officialCreateSql($info['create']), ';') . ';',
                'columns' => $columns,
                'indexes' => $indexes,
                'source_status' => $info['source_status'] ?? 'database',
                'expected_source' => $info['expected_source'] ?? '',
            ];
        }

        return $schema;
    }

    // ── Privados ────────────────────────────────────────────────────────────

    private static function extractCreateTables(string $sql): array
    {
        $creates = [];

        if (!preg_match_all(
            '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\(/i',
            $sql, $matches, PREG_OFFSET_CAPTURE
        )) {
            return $creates;
        }

        foreach ($matches[0] as $idx => $match) {
            $start      = (int)$match[1];
            $table      = (string)$matches[1][$idx][0];
            $bodyStart  = $start + strlen((string)$match[0]);
            $depth      = 1;
            $inQuote    = false;
            $quote      = '';
            $len        = strlen($sql);
            $bodyEnd    = null;

            for ($i = $bodyStart; $i < $len; $i++) {
                $char = $sql[$i];
                $prev = $i > 0 ? $sql[$i - 1] : '';

                if (($char === "'" || $char === '"' || $char === '`') && $prev !== '\\') {
                    if (!$inQuote) { $inQuote = true;  $quote = $char; }
                    elseif ($quote === $char) { $inQuote = false; }
                }
                if ($inQuote) continue;

                if ($char === '(') { $depth++; }
                elseif ($char === ')') {
                    $depth--;
                    if ($depth === 0) { $bodyEnd = $i; break; }
                }
            }

            if ($bodyEnd === null) continue;

            $semicolon = strpos($sql, ';', $bodyEnd);
            if ($semicolon === false) $semicolon = $bodyEnd;

            $before = substr($sql, max(0, $start - 600), min(600, $start));
            $sourceStatus = 'database';
            $expectedSource = '';
            if (preg_match('/GLPI_EXPECTED_TABLE_ABSENT_IN_SOURCE:\s*' . preg_quote($table, '/') . '\b/i', $before)) {
                $sourceStatus = 'expected_absent';
                if (preg_match('/Origem:\s*([^\r\n]+)/i', $before, $sourceMatch)) {
                    $expectedSource = trim((string)$sourceMatch[1]);
                }
            }

            $creates[] = [
                'table'  => $table,
                'body'   => substr($sql, $bodyStart, $bodyEnd - $bodyStart),
                'create' => rtrim(substr($sql, $start, $semicolon - $start + 1), ';') . ';',
                'source_status' => $sourceStatus,
                'expected_source' => $expectedSource,
            ];
        }

        return $creates;
    }

    private static function splitCreateLines(string $body): array
    {
        $lines   = [];
        $current = '';
        $depth   = 0;
        $inQuote = false;
        $quote   = '';
        $len     = strlen($body);

        for ($i = 0; $i < $len; $i++) {
            $char = $body[$i];
            $prev = $i > 0 ? $body[$i - 1] : '';

            if (($char === "'" || $char === '"') && $prev !== '\\') {
                if (!$inQuote) { $inQuote = true; $quote = $char; }
                elseif ($quote === $char) { $inQuote = false; }
            }

            if (!$inQuote) {
                if ($char === '(') { $depth++; }
                elseif ($char === ')') { $depth = max(0, $depth - 1); }
                elseif ($char === ',' && $depth === 0) {
                    $lines[] = trim($current);
                    $current = '';
                    continue;
                }
            }
            $current .= $char;
        }

        if (trim($current) !== '') $lines[] = trim($current);
        return $lines;
    }

    private static function normalizeDefinition(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        $value = preg_replace('/\b(tinyint|smallint|mediumint|int|integer|bigint)\s*\(\s*\d+\s*\)/i', '$1', $value) ?? $value;
        $value = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', '', $value) ?? $value;
        $value = preg_replace('/\bCOLLATE\s*=?\s*[A-Za-z0-9_]+/i', '', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        return strtolower(rtrim(trim($value), ','));
    }

    private static function officialColumnDefinition(string $definition): string
    {
        $definition = trim($definition);
        $definition = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', '', $definition) ?? $definition;
        $definition = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE utf8mb4_general_ci', $definition) ?? $definition;
        $definition = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE utf8mb4_general_ci', $definition) ?? $definition;
        $definition = preg_replace('/\s+/', ' ', $definition) ?? $definition;

        if (!preg_match('/^\s*(?:`[^`]+`\s+)?(?:varchar|char|tinytext|text|mediumtext|longtext|enum|set)\b/i', $definition)) {
            return $definition;
        }
        if (stripos($definition, 'COLLATE utf8mb4_general_ci') !== false) {
            return $definition;
        }

        $typeEnd = self::columnTypeEnd($definition);
        if ($typeEnd === null) return $definition;

        return trim(substr($definition, 0, $typeEnd)) . ' COLLATE utf8mb4_general_ci' . substr($definition, $typeEnd);
    }

    private static function officialCreateSql(string $create): string
    {
        $create = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', 'CHARACTER SET utf8mb4', $create) ?? $create;
        $create = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE=utf8mb4_general_ci', $create) ?? $create;
        $create = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE utf8mb4_general_ci', $create) ?? $create;

        if (stripos($create, 'DEFAULT CHARSET=') !== false) {
            return preg_replace(
                '/DEFAULT\s+CHARSET\s*=\s*[A-Za-z0-9_]+(?:\s+COLLATE\s*=?\s*[A-Za-z0-9_]+)?/i',
                'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci',
                $create
            ) ?? $create;
        }

        return preg_replace(
            '/ENGINE=([A-Za-z0-9_]+)/i',
            'ENGINE=$1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci',
            $create
        ) ?? $create;
    }

    private static function columnTypeEnd(string $definition): ?int
    {
        $len   = strlen($definition);
        $index = 0;

        while ($index < $len && ctype_space($definition[$index])) $index++;

        if ($index < $len && $definition[$index] === '`') {
            $index++;
            while ($index < $len && $definition[$index] !== '`') $index++;
            if ($index >= $len) return null;
            $index++;
        }

        while ($index < $len && ctype_space($definition[$index])) $index++;

        $typeStart = $index;
        while ($index < $len && preg_match('/[A-Za-z0-9_]/', $definition[$index])) $index++;
        if ($index === $typeStart) return null;

        while ($index < $len && ctype_space($definition[$index])) $index++;

        if ($index < $len && $definition[$index] === '(') {
            $depth   = 0;
            $inQuote = false;
            $quote   = '';
            for (; $index < $len; $index++) {
                $char = $definition[$index];
                $prev = $index > 0 ? $definition[$index - 1] : '';
                if (($char === "'" || $char === '"') && $prev !== '\\') {
                    if (!$inQuote) { $inQuote = true; $quote = $char; }
                    elseif ($quote === $char) { $inQuote = false; }
                }
                if ($inQuote) continue;
                if ($char === '(') $depth++;
                elseif ($char === ')') { $depth--; if ($depth === 0) return $index + 1; }
            }
        }

        return $index;
    }

    private static function previousColumn(array $columns, string $column): ?string
    {
        $previous = null;
        foreach (array_keys($columns) as $name) {
            if ($name === $column) return $previous;
            $previous = $name;
        }
        return null;
    }

    private static function detail(
        string $type, string $table, string $column,
        string $production, string $development,
        string $suggestedSql, string $impact,
        string $risk = 'medium', array $extra = []
    ): array {
        return array_merge([
            'type'         => $type,
            'table'        => $table,
            'column'       => $column,
            'object'       => $column !== '' ? "$table.$column" : $table,
            'production'   => $production  !== '' ? $production  : 'Não existe na produção',
            'development'  => $development !== '' ? $development : 'Não existe no desenvolvimento',
            'suggested_sql'=> $suggestedSql,
            'impact'       => $impact,
            'risk'         => $risk,
        ], $extra);
    }
}
