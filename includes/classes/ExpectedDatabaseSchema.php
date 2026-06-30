<?php

class ExpectedDatabaseSchema
{
    private string $root;

    public function __construct(?string $root = null)
    {
        $resolved = $root ? realpath($root) : realpath(__DIR__ . '/../..');
        $this->root = rtrim(str_replace('\\', '/', $resolved ?: (__DIR__ . '/../..')), '/');
    }

    public function definitions(): array
    {
        $dir = $this->root . '/includes/sql';
        if (!is_dir($dir)) {
            return [];
        }

        $definitions = [];
        foreach (glob($dir . '/*.sql') ?: [] as $file) {
            $content = @file_get_contents($file);
            if (!is_string($content) || trim($content) === '') {
                continue;
            }

            $tables = $this->extractTables($content);
            foreach ($tables as $table) {
                $definitions[$table] = [
                    'table' => $table,
                    'source' => $this->relativePath($file),
                    'sql' => $this->withOfficialCollation($content),
                ];
            }
        }

        ksort($definitions);
        return $definitions;
    }

    public function missingFromTables(array $tables): array
    {
        $existing = [];
        foreach ($tables as $table) {
            $existing[strtolower((string)$table)] = true;
        }

        $missing = [];
        foreach ($this->definitions() as $table => $definition) {
            if (!isset($existing[strtolower($table)])) {
                $missing[] = $definition;
            }
        }

        return $missing;
    }

    public function missingFromSchema(array $schema): array
    {
        return $this->missingFromTables(array_keys($schema['tables'] ?? []));
    }

    public function appendMissingTablesSection($fh, array $missing): void
    {
        if (!$missing) {
            return;
        }

        $this->writeln($fh, '-- --------------------------------------------------------');
        $this->writeln($fh, '');
        $this->writeln($fh, '--');
        $this->writeln($fh, '-- Estruturas esperadas pelo projeto ausentes no banco atual');
        $this->writeln($fh, '-- Estas tabelas foram encontradas em includes/sql/*.sql, mas não existem no banco exportado.');
        $this->writeln($fh, '-- A atualização modular e a comparação de banco tratam este bloco como alerta crítico.');
        $this->writeln($fh, '--');
        $this->writeln($fh, '');

        foreach ($missing as $item) {
            $table = (string)($item['table'] ?? '');
            $this->writeln($fh, '-- GLPI_EXPECTED_TABLE_ABSENT_IN_SOURCE: ' . $table);
            $this->writeln($fh, '-- Origem: ' . (string)($item['source'] ?? 'includes/sql'));
            $this->writeln($fh, rtrim((string)($item['sql'] ?? ''), " \t\r\n;") . ';');
            $this->writeln($fh, '');
        }
    }

    private function extractTables(string $sql): array
    {
        if (!preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\(/i', $sql, $matches)) {
            return [];
        }
        $tables = array_values(array_unique(array_map('strval', $matches[1])));
        sort($tables);
        return $tables;
    }

    private function withOfficialCollation(string $sql): string
    {
        $sql = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', 'CHARACTER SET utf8mb4', $sql) ?: $sql;
        $sql = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE=utf8mb4_general_ci', $sql) ?: $sql;
        $sql = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE utf8mb4_general_ci', $sql) ?: $sql;
        $sql = preg_replace(
            '/DEFAULT\s+CHARSET\s*=\s*[A-Za-z0-9_]+(?:\s+COLLATE\s*=?\s*[A-Za-z0-9_]+)?/i',
            'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci',
            $sql
        ) ?: $sql;

        return $sql;
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        return strpos($path, $this->root . '/') === 0 ? substr($path, strlen($this->root) + 1) : basename($path);
    }

    private function writeln($fh, string $line): void
    {
        fwrite($fh, $line . PHP_EOL);
    }
}
