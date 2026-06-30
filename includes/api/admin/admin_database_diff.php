<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/ExpectedDatabaseSchema.php';

security_start_session();

function dbdiff_base_dir(): string
{
    $root = realpath(__DIR__ . '/../../..');
    $dir = $root . '/includes/exports/database_compare';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function dbdiff_file_allowed($file): bool
{
    $root = realpath(dbdiff_base_dir());
    $real = realpath($file);
    return $root && $real && is_file($real) && strpos($real, $root) === 0;
}

if (isset($_GET['download'])) {
    security_require_technical_export_json();
    security_require_technical_export_unlock_json();

    $filename = basename((string)$_GET['download']);
    if (!preg_match('/^database_diff_[0-9]{8}_[0-9]{6}\.sql$/', $filename)) {
        http_response_code(400);
        exit('Arquivo inválido');
    }

    $file = dbdiff_base_dir() . '/' . $filename;
    if (!dbdiff_file_allowed($file)) {
        http_response_code(404);
        exit('Arquivo não encontrado');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($file)) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

security_require_technical_export_json();
security_require_technical_export_unlock_json();
security_require_post_json();
security_require_csrf_json(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');

function dbdiff_read_upload(string $field): array
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
        throw new RuntimeException('Arquivo obrigatório não informado: ' . $field);
    }

    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Falha no upload do arquivo: ' . ($file['name'] ?? $field));
    }

    $name = (string)($file['name'] ?? '');
    $tmp = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, array('sql', 'zip'), true)) {
        throw new RuntimeException('Use arquivos .sql ou .zip.');
    }

    if (!is_uploaded_file($tmp) || !is_readable($tmp)) {
        throw new RuntimeException('Arquivo enviado sem permissão de leitura.');
    }

    if ($size <= 0) {
        throw new RuntimeException('Arquivo enviado vazio ou inválido.');
    }

    $maxSize = $ext === 'zip' ? 100 * 1024 * 1024 : 50 * 1024 * 1024;
    if ($size > $maxSize) {
        throw new RuntimeException($ext === 'zip'
            ? 'Arquivo ZIP acima do limite de 100 MB.'
            : 'Arquivo SQL acima do limite de 50 MB.'
        );
    }

    if ($ext === 'sql') {
        $content = file_get_contents($tmp);
        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException('Arquivo SQL vazio ou inválido.');
        }
        return array('name' => $name, 'content' => $content);
    }

    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Extensão ZipArchive não está habilitada no PHP.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        throw new RuntimeException('Não foi possível abrir o arquivo ZIP.');
    }

    $sqlContent = '';
    $sqlName = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $entry = (string)($stat['name'] ?? '');
        if ($entry === '' || strpos($entry, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', str_replace('\\', '/', $entry))) {
            continue;
        }
        if (strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== 'sql') {
            continue;
        }
        $data = $zip->getFromIndex($i);
        if (is_string($data) && trim($data) !== '') {
            $sqlContent = $data;
            $sqlName = $entry;
            break;
        }
    }
    $zip->close();

    if ($sqlContent === '') {
        throw new RuntimeException('Nenhum arquivo .sql válido foi encontrado no ZIP.');
    }

    return array('name' => $name . ' :: ' . $sqlName, 'content' => $sqlContent);
}

function dbdiff_normalize_definition(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value);
    $value = preg_replace('/\b(tinyint|smallint|mediumint|int|integer|bigint)\s*\(\s*\d+\s*\)/i', '$1', (string)$value);
    $value = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', '', (string)$value);
    $value = preg_replace('/\bCOLLATE\s*=?\s*[A-Za-z0-9_]+/i', '', (string)$value);
    $value = preg_replace('/\s+/', ' ', (string)$value);
    return strtolower(rtrim(trim((string)$value), ','));
}

function dbdiff_column_type_end(string $definition): ?int
{
    $length = strlen($definition);
    $index = 0;

    while ($index < $length && ctype_space($definition[$index])) {
        $index++;
    }

    if ($index < $length && $definition[$index] === '`') {
        $index++;
        while ($index < $length && $definition[$index] !== '`') {
            $index++;
        }
        if ($index >= $length) {
            return null;
        }
        $index++;
    }

    while ($index < $length && ctype_space($definition[$index])) {
        $index++;
    }

    $typeStart = $index;
    while ($index < $length && preg_match('/[A-Za-z0-9_]/', $definition[$index])) {
        $index++;
    }

    if ($index === $typeStart) {
        return null;
    }

    while ($index < $length && ctype_space($definition[$index])) {
        $index++;
    }

    if ($index < $length && $definition[$index] === '(') {
        $depth = 0;
        $inQuote = false;
        $quote = '';
        for (; $index < $length; $index++) {
            $char = $definition[$index];
            $prev = $index > 0 ? $definition[$index - 1] : '';

            if (($char === '\'' || $char === '"') && $prev !== '\\') {
                if (!$inQuote) {
                    $inQuote = true;
                    $quote = $char;
                } elseif ($quote === $char) {
                    $inQuote = false;
                }
            }

            if ($inQuote) {
                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return $index + 1;
                }
            }
        }
    }

    return $index;
}

function dbdiff_is_textual_column_definition(string $definition): bool
{
    return (bool)preg_match('/^\s*(?:`[^`]+`\s+)?(?:varchar|char|tinytext|text|mediumtext|longtext|enum|set)\b/i', $definition);
}

function dbdiff_official_column_definition(string $definition): string
{
    $definition = trim($definition);
    $definition = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', '', $definition) ?: $definition;
    $definition = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE utf8mb4_general_ci', $definition) ?: $definition;
    $definition = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE utf8mb4_general_ci', $definition) ?: $definition;
    $definition = preg_replace('/\s+/', ' ', $definition) ?: $definition;

    if (!dbdiff_is_textual_column_definition($definition)) {
        return $definition;
    }

    if (stripos($definition, 'COLLATE utf8mb4_general_ci') !== false) {
        return $definition;
    }

    $typeEnd = dbdiff_column_type_end($definition);
    if ($typeEnd === null) {
        return $definition;
    }

    return trim(substr($definition, 0, $typeEnd)) . ' COLLATE utf8mb4_general_ci' . substr($definition, $typeEnd);
}

function dbdiff_official_create_sql(string $create): string
{
    $create = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', 'CHARACTER SET utf8mb4', $create) ?: $create;
    $create = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE=utf8mb4_general_ci', $create) ?: $create;
    $create = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE utf8mb4_general_ci', $create) ?: $create;

    if (stripos($create, 'DEFAULT CHARSET=') !== false) {
        return preg_replace(
            '/DEFAULT\s+CHARSET\s*=\s*[A-Za-z0-9_]+(?:\s+COLLATE\s*=?\s*[A-Za-z0-9_]+)?/i',
            'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci',
            $create
        ) ?: $create;
    }

    return preg_replace('/ENGINE=([A-Za-z0-9_]+)/i', 'ENGINE=$1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci', $create) ?: $create;
}

function dbdiff_split_create_lines(string $body): array
{
    $lines = array();
    $current = '';
    $depth = 0;
    $inQuote = false;
    $quote = '';
    $len = strlen($body);

    for ($i = 0; $i < $len; $i++) {
        $char = $body[$i];
        $prev = $i > 0 ? $body[$i - 1] : '';
        if (($char === '\'' || $char === '"') && $prev !== '\\') {
            if (!$inQuote) {
                $inQuote = true;
                $quote = $char;
            } elseif ($quote === $char) {
                $inQuote = false;
            }
        }
        if (!$inQuote) {
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($char === ',' && $depth === 0) {
                $lines[] = trim($current);
                $current = '';
                continue;
            }
        }
        $current .= $char;
    }

    if (trim($current) !== '') {
        $lines[] = trim($current);
    }
    return $lines;
}

function dbdiff_parse_schema(string $sql): array
{
    $schema = array('tables' => array());
    $creates = dbdiff_extract_create_tables($sql);
    if (!$creates) {
        return $schema;
    }

    foreach ($creates as $createInfo) {
        $table = $createInfo['table'];
        $body = $createInfo['body'];
        $create = $createInfo['create'];
        $columns = array();
        $indexes = array();
        foreach (dbdiff_split_create_lines($body) as $line) {
            $trim = trim($line);
            if (preg_match('/^`([^`]+)`\s+(.+)$/s', $trim, $colMatch)) {
                $definition = dbdiff_official_column_definition('`' . $colMatch[1] . '` ' . trim($colMatch[2]));
                $columns[$colMatch[1]] = array(
                    'definition' => $definition,
                    'normalized' => dbdiff_normalize_definition(trim($colMatch[2])),
                );
                continue;
            }

            if (preg_match('/^(PRIMARY\s+KEY|UNIQUE\s+KEY|KEY|INDEX|FULLTEXT\s+KEY)\s+/i', $trim)) {
                $indexKey = dbdiff_normalize_definition($trim);
                $indexes[$indexKey] = $trim;
            }
        }

        $schema['tables'][$table] = array(
            'create' => rtrim(dbdiff_official_create_sql($create), ';') . ';',
            'columns' => $columns,
            'indexes' => $indexes,
            'source_status' => $createInfo['source_status'] ?? 'database',
            'expected_source' => $createInfo['expected_source'] ?? '',
        );
    }

    return $schema;
}

function dbdiff_extract_create_tables(string $sql): array
{
    $creates = array();
    if (!preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\(/i', $sql, $matches, PREG_OFFSET_CAPTURE)) {
        return $creates;
    }

    foreach ($matches[0] as $index => $match) {
        $start = (int)$match[1];
        $table = (string)$matches[1][$index][0];
        $bodyStart = $start + strlen((string)$match[0]);
        $depth = 1;
        $inQuote = false;
        $quote = '';
        $len = strlen($sql);
        $bodyEnd = null;

        for ($i = $bodyStart; $i < $len; $i++) {
            $char = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';

            if (($char === '\'' || $char === '"' || $char === '`') && $prev !== '\\') {
                if (!$inQuote) {
                    $inQuote = true;
                    $quote = $char;
                } elseif ($quote === $char) {
                    $inQuote = false;
                }
            }

            if ($inQuote) {
                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    $bodyEnd = $i;
                    break;
                }
            }
        }

        if ($bodyEnd === null) {
            continue;
        }

        $semicolon = strpos($sql, ';', $bodyEnd);
        if ($semicolon === false) {
            $semicolon = $bodyEnd;
        }

        $before = substr($sql, max(0, $start - 600), min(600, $start));
        $sourceStatus = 'database';
        $expectedSource = '';
        if (preg_match('/GLPI_EXPECTED_TABLE_ABSENT_IN_SOURCE:\s*' . preg_quote($table, '/') . '\b/i', $before)) {
            $sourceStatus = 'expected_absent';
            if (preg_match('/Origem:\s*([^\r\n]+)/i', $before, $sourceMatch)) {
                $expectedSource = trim((string)$sourceMatch[1]);
            }
        }

        $creates[] = array(
            'table' => $table,
            'body' => substr($sql, $bodyStart, $bodyEnd - $bodyStart),
            'create' => rtrim(substr($sql, $start, $semicolon - $start + 1), ';') . ';',
            'source_status' => $sourceStatus,
            'expected_source' => $expectedSource,
        );
    }

    return $creates;
}

function dbdiff_previous_column(array $columns, string $column): ?string
{
    $previous = null;
    foreach (array_keys($columns) as $name) {
        if ($name === $column) {
            return $previous;
        }
        $previous = $name;
    }
    return null;
}

function dbdiff_detail(string $type, string $table, string $column, string $production, string $development, string $suggestedSql, string $impact, string $risk = 'medium', array $extra = array()): array
{
    return array_merge(array(
        'type' => $type,
        'table' => $table,
        'column' => $column,
        'object' => $column !== '' ? $table . '.' . $column : $table,
        'production' => $production !== '' ? $production : 'Não existe na produção',
        'development' => $development !== '' ? $development : 'Não existe no desenvolvimento',
        'suggested_sql' => $suggestedSql,
        'impact' => $impact,
        'risk' => $risk,
    ), $extra);
}

function dbdiff_compare(array $production, array $development): array
{
    $sql = array();
    $notes = array();
    $details = array();
    $summary = array(
        'tables_missing' => 0,
        'columns_added' => 0,
        'columns_changed' => 0,
        'indexes_added' => 0,
        'review' => 0,
        'critical' => 0,
    );

    $sql[] = '-- ============================================================================';
    $sql[] = '-- MIGRATION SQL - PRODUÇÃO → DESENVOLVIMENTO (PROFISSIONAL)';
    $sql[] = '-- Gerado em: ' . date('Y-m-d H:i:s');
    $sql[] = '-- ';
    $sql[] = '-- IMPORTANTE:';
    $sql[] = '-- 1. FAZER BACKUP COMPLETO antes de executar';
    $sql[] = '-- 2. Testar em ambiente de STAGING/HOMOLOGAÇÃO primeiro';
    $sql[] = '-- 3. Executar em horário de baixo tráfego';
    $sql[] = '-- 4. Monitorar logs durante execução';
    $sql[] = '-- 5. Operações destrutivas são geradas como comentários (REVISAR)';
    $sql[] = '-- 6. Padrão oficial: utf8mb4 COLLATE utf8mb4_general_ci';
    $sql[] = '-- ============================================================================';
    $sql[] = '';
    $sql[] = '-- Desabilitar verificações temporariamente';
    $sql[] = 'SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;';
    $sql[] = 'SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;';
    $sql[] = 'SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE="NO_AUTO_VALUE_ON_ZERO";';
    $sql[] = 'SET time_zone = "+00:00";';
    $sql[] = '';
    $sql[] = '-- Iniciar transação';
    $sql[] = 'START TRANSACTION;';
    $sql[] = '';

    $sql[] = '-- ============================================================================';
    $sql[] = '-- PASSO 1: CRIAR TABELAS FALTANTES NA PRODUÇÃO';
    $sql[] = '-- ============================================================================';
    $sql[] = '';

    foreach ($development['tables'] as $table => $devTable) {
        if (!isset($production['tables'][$table])) {
            $summary['tables_missing']++;
            $notes[] = "Tabela ausente na produção: $table";
            $details[] = dbdiff_detail(
                'table_missing',
                $table,
                '',
                'Não existe na produção',
                'Tabela existe no desenvolvimento',
                $devTable['create'],
                'A produção passa a ter uma nova tabela. Em geral é necessário quando a nova versão criou uma funcionalidade nova.',
                'medium',
                array(
                    'column_count' => count($devTable['columns']),
                    'columns' => array_values(array_map(function ($name, $column) {
                        return array('name' => $name, 'definition' => $column['definition']);
                    }, array_keys($devTable['columns']), $devTable['columns'])),
                    'create_sql' => $devTable['create'],
                )
            );
            $sql[] = '-- Tabela: ' . $table . ' (' . count($devTable['columns']) . ' colunas)';
            $sql[] = '-- Motivo: Nova funcionalidade em desenvolvimento';
            $sql[] = $devTable['create'];
            $sql[] = '';
            continue;
        }

        $prodTable = $production['tables'][$table];
        if (($prodTable['source_status'] ?? '') === 'expected_absent') {
            $summary['review']++;
            $summary['critical']++;
            $notes[] = "Tabela esperada pelo projeto, mas ausente no banco de origem: $table";
            $details[] = dbdiff_detail(
                'table_expected_absent_in_source',
                $table,
                '',
                'Não existia fisicamente no banco exportado; foi incluída apenas pela estrutura esperada do projeto.',
                'Tabela existe no desenvolvimento',
                $devTable['create'],
                'Bloqueie a atualização até criar ou validar esta tabela na produção. Ela é usada pelo projeto e não pode ficar apenas como estrutura suplementar de exportação.',
                'critical',
                array(
                    'source' => $prodTable['expected_source'] ?? '',
                    'column_count' => count($devTable['columns']),
                    'columns' => array_values(array_map(function ($name, $column) {
                        return array('name' => $name, 'definition' => $column['definition']);
                    }, array_keys($devTable['columns']), $devTable['columns'])),
                )
            );
            $sql[] = '-- BLOQUEIO: tabela esperada pelo projeto ausente no banco de origem: ' . $table;
            $sql[] = '-- Origem: ' . ($prodTable['expected_source'] ?? 'includes/sql');
            $sql[] = '-- Crie/valide esta tabela na produção antes de aplicar a atualização.';
            $sql[] = '';
        }

        // Adicionar seção de colunas apenas se houver mudanças
        $hasColumnChanges = false;
        foreach ($devTable['columns'] as $column => $devColumn) {
            if (!isset($prodTable['columns'][$column]) ||
                $devColumn['normalized'] !== $prodTable['columns'][$column]['normalized']) {
                $hasColumnChanges = true;
                break;
            }
        }

        if ($hasColumnChanges && $summary['columns_added'] == 0 && $summary['columns_changed'] == 0) {
            $sql[] = '-- ============================================================================';
            $sql[] = '-- PASSO 2: ADICIONAR/MODIFICAR COLUNAS';
            $sql[] = '-- ============================================================================';
            $sql[] = '';
        }

        foreach ($devTable['columns'] as $column => $devColumn) {
            if (!isset($prodTable['columns'][$column])) {
                $summary['columns_added']++;
                $after = dbdiff_previous_column($devTable['columns'], $column);
                $statement = "ALTER TABLE `$table` ADD COLUMN " . $devColumn['definition'] . ($after ? " AFTER `$after`" : " FIRST") . ';';
                $details[] = dbdiff_detail(
                    'column_missing',
                    $table,
                    $column,
                    'Não existe na produção',
                    $devColumn['definition'],
                    $statement,
                    'A produção passa a aceitar o novo dado usado pelo desenvolvimento. Normalmente não altera os registros existentes.',
                    'low'
                );
                $sql[] = '-- Adicionar coluna: ' . $table . '.' . $column;
                $sql[] = $statement;
                $sql[] = '';
                continue;
            }

            if ($devColumn['normalized'] !== $prodTable['columns'][$column]['normalized']) {
                $summary['columns_changed']++;
                $notes[] = "Coluna com definição diferente: $table.$column";
                $statement = "ALTER TABLE `$table` MODIFY COLUMN " . $devColumn['definition'] . ';';
                $details[] = dbdiff_detail(
                    'column_changed',
                    $table,
                    $column,
                    $prodTable['columns'][$column]['definition'],
                    $devColumn['definition'],
                    $statement,
                    'Altera o formato da coluna na produção para igualar ao desenvolvimento. Revise antes de aplicar quando envolver tamanho menor, NOT NULL, AUTO_INCREMENT ou mudança de tipo.',
                    'high'
                );
                $sql[] = '-- Modificar coluna: ' . $table . '.' . $column;
                $sql[] = '-- PROD: ' . $prodTable['columns'][$column]['definition'];
                $sql[] = '-- DEV:  ' . $devColumn['definition'];
                $sql[] = $statement;
                $sql[] = '';
            }
        }

        foreach ($prodTable['columns'] as $column => $prodColumn) {
            if (!isset($devTable['columns'][$column])) {
                $summary['review']++;
                $summary['critical']++;
                $notes[] = "Coluna existe em produção e não existe no desenvolvimento: $table.$column";
                $statement = "ALTER TABLE `$table` DROP COLUMN `$column`;";
                $details[] = dbdiff_detail(
                    'column_extra_production',
                    $table,
                    $column,
                    $prodColumn['definition'],
                    'Não existe no desenvolvimento',
                    '-- REVISAR: ' . $statement,
                    'Pode representar coluna antiga, customização local ou dado que seria perdido. O SQL fica comentado para evitar exclusão automática.',
                    'critical'
                );
                $sql[] = "-- REVISAR: " . $statement;
            }
        }

        foreach ($devTable['indexes'] as $key => $indexSql) {
            if (!isset($prodTable['indexes'][$key]) && stripos($indexSql, 'PRIMARY KEY') !== 0) {
                $summary['indexes_added']++;
                $statement = "ALTER TABLE `$table` ADD " . $indexSql . ';';
                $details[] = dbdiff_detail(
                    'index_missing',
                    $table,
                    '',
                    'Índice não existe na produção',
                    $indexSql,
                    $statement,
                    'Adiciona índice usado no desenvolvimento. Pode melhorar consultas, mas em tabelas grandes pode demorar para executar.',
                    'medium'
                );
                $sql[] = $statement;
            }
        }
    }

    foreach ($production['tables'] as $table => $prodTable) {
        if (!isset($development['tables'][$table])) {
            $summary['review']++;
            $summary['critical']++;
            $notes[] = "Tabela existe em produção e não existe no desenvolvimento: $table";
            $statement = "DROP TABLE `$table`;";
            $details[] = dbdiff_detail(
                'table_extra_production',
                $table,
                '',
                'Tabela existe na produção',
                'Não existe no desenvolvimento',
                '-- REVISAR: ' . $statement,
                'Pode conter dados históricos ou uma customização local. O SQL fica comentado porque remover tabela pode causar perda de dados.',
                'critical'
            );
            $sql[] = "-- REVISAR: " . $statement;
        }
    }

    $sql[] = '';
    $sql[] = '-- ============================================================================';
    $sql[] = '-- FINALIZAR MIGRAÇÃO';
    $sql[] = '-- ============================================================================';
    $sql[] = '';
    $sql[] = '-- Commit da transação';
    $sql[] = 'COMMIT;';
    $sql[] = '';
    $sql[] = '-- Restaurar configurações';
    $sql[] = 'SET SQL_MODE=@OLD_SQL_MODE;';
    $sql[] = 'SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;';
    $sql[] = 'SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;';
    $sql[] = '';
    $sql[] = '-- ============================================================================';
    $sql[] = '-- FIM DA MIGRAÇÃO';
    $sql[] = '-- Tabelas faltando: ' . $summary['tables_missing'];
    $sql[] = '-- Colunas adicionadas: ' . $summary['columns_added'];
    $sql[] = '-- Colunas modificadas: ' . $summary['columns_changed'];
    $sql[] = '-- Índices adicionados: ' . $summary['indexes_added'];
    $sql[] = '-- Items para revisão: ' . $summary['review'];
    $sql[] = '-- Issues críticos: ' . $summary['critical'];
    $sql[] = '-- ============================================================================';

    return array('sql' => implode("\n", $sql) . "\n", 'summary' => $summary, 'notes' => $notes, 'details' => $details);
}

function dbdiff_apply_expected_schema_guard(array $diff, array $production, array $development): array
{
    $root = realpath(__DIR__ . '/../../..');
    $expected = new ExpectedDatabaseSchema($root ?: null);
    $missingProduction = $expected->missingFromSchema($production);
    $missingDevelopment = $expected->missingFromSchema($development);

    if (!$missingProduction && !$missingDevelopment) {
        return $diff;
    }

    $sql = rtrim((string)($diff['sql'] ?? ''), "\r\n") . "\n\n";
    $sql .= "-- ============================================================================\n";
    $sql .= "-- BLOQUEIOS DE CONSISTÊNCIA DO PROJETO\n";
    $sql .= "-- ============================================================================\n";

    foreach ($missingProduction as $item) {
        $table = (string)($item['table'] ?? '-');
        $source = (string)($item['source'] ?? 'includes/sql');
        $diff['summary']['review'] = (int)($diff['summary']['review'] ?? 0) + 1;
        $diff['summary']['critical'] = (int)($diff['summary']['critical'] ?? 0) + 1;
        $diff['notes'][] = 'Tabela esperada pelo projeto ausente na produção: ' . $table . ' | origem: ' . $source;
        $diff['details'][] = dbdiff_detail(
            'table_expected_missing_current',
            $table,
            '',
            'Tabela ausente no arquivo de produção.',
            'Estrutura esperada pelo projeto em ' . $source,
            'Aplicar estrutura de ' . $source . ' antes da atualização.',
            'Bloqueia a atualização/diff até a tabela existir na produção. Sem isso, o sistema pode perder preferências ou falhar em runtime.',
            'critical',
            array('source' => $source)
        );
        $sql .= '-- BLOQUEIO: tabela esperada ausente na produção: ' . $table . "\n";
        $sql .= '-- Origem: ' . $source . "\n";
    }

    foreach ($missingDevelopment as $item) {
        $table = (string)($item['table'] ?? '-');
        $source = (string)($item['source'] ?? 'includes/sql');
        $diff['summary']['review'] = (int)($diff['summary']['review'] ?? 0) + 1;
        $diff['notes'][] = 'Tabela esperada pelo projeto ausente no desenvolvimento: ' . $table . ' | origem: ' . $source;
        $diff['details'][] = dbdiff_detail(
            'table_expected_missing_development',
            $table,
            '',
            'Pode existir ou não na produção.',
            'Tabela ausente no arquivo de desenvolvimento.',
            'Regerar exportação de desenvolvimento ou incluir a estrutura esperada antes de comparar.',
            'O arquivo de desenvolvimento não representa tudo que o projeto espera, então o SQL de ajuste pode sair incompleto.',
            'high',
            array('source' => $source)
        );
        $sql .= '-- ATENÇÃO: tabela esperada ausente no desenvolvimento: ' . $table . "\n";
        $sql .= '-- Origem: ' . $source . "\n";
    }

    $diff['sql'] = $sql . "\n";
    $diff['expected_missing_production'] = $missingProduction;
    $diff['expected_missing_development'] = $missingDevelopment;
    return $diff;
}

try {
    $production = dbdiff_read_upload('production_sql');
    $development = dbdiff_read_upload('development_sql');

    $prodSchema = dbdiff_parse_schema($production['content']);
    $devSchema = dbdiff_parse_schema($development['content']);
    if (!$prodSchema['tables'] || !$devSchema['tables']) {
        throw new RuntimeException('Não foi possível identificar CREATE TABLE nos arquivos informados.');
    }

    $diff = dbdiff_compare($prodSchema, $devSchema);
    $diff = dbdiff_apply_expected_schema_guard($diff, $prodSchema, $devSchema);
    $filename = 'database_diff_' . date('Ymd_His') . '.sql';
    $path = dbdiff_base_dir() . '/' . $filename;
    if (file_put_contents($path, $diff['sql']) === false) {
        throw new RuntimeException('Não foi possível salvar o SQL de ajuste.');
    }

    security_json(array(
        'success' => true,
        'message' => 'Comparação de bancos concluída.',
        'production_file' => $production['name'],
        'development_file' => $development['name'],
        'filename' => $filename,
        'relative_path' => 'includes/exports/database_compare/' . $filename,
        'download_url' => 'includes/api/admin/admin_database_diff.php?download=' . rawurlencode($filename),
        'summary' => $diff['summary'],
        'notes' => $diff['notes'],
        'details' => $diff['details'],
    ));
} catch (Throwable $e) {
    error_log('Erro ao comparar bancos: ' . $e->getMessage());
    security_json(array(
        'success' => false,
        'message' => 'Erro ao comparar bancos: ' . $e->getMessage(),
    ), 500);
}
