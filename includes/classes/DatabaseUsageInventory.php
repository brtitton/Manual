<?php

class DatabaseUsageInventory
{
    private PDO $conn;
    private string $root;
    private array $ignoredDirs = array(
        '.git',
        '.idea',
        '.vscode',
        'node_modules',
        'vendor',
        'includes/exports',
        'includes/logs',
        'backup/scheduled',
        'uploads',
    );

    private array $extensions = array('php', 'js', 'html', 'css', 'sql');

    public function __construct(PDO $conn, string $root)
    {
        $this->conn = $conn;
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
    }

    public function run(): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $database = (string)$this->conn->query('SELECT DATABASE()')->fetchColumn();
        $tables = $this->loadTables($database);
        $files = $this->scanFiles();
        $results = array();

        foreach ($tables as $table) {
            $tableName = (string)$table['name'];
            $tableRefs = $this->findTokenReferences($files, $tableName);
            $columnResults = array();
            $columnsReferenced = 0;
            $columnsNoReference = 0;
            $columnsPossible = 0;

            foreach ($table['columns'] as $column) {
                $columnName = (string)$column['name'];
                $columnRefs = $this->findColumnReferences($files, $tableName, $columnName, $tableRefs);
                if ($columnRefs['status'] === 'used') {
                    $columnsReferenced++;
                } elseif ($columnRefs['status'] === 'possible') {
                    $columnsPossible++;
                } else {
                    $columnsNoReference++;
                }

                $columnResults[] = array(
                    'name' => $columnName,
                    'type' => $column['type'],
                    'key' => $column['key'],
                    'nullable' => $column['nullable'],
                    'extra' => $column['extra'],
                    'status' => $columnRefs['status'],
                    'status_label' => $this->statusLabel($columnRefs['status']),
                    'files' => $columnRefs['files'],
                    'reason' => $columnRefs['reason'],
                );
            }

            $status = 'unused';
            if (!empty($tableRefs)) {
                $status = 'used';
            } elseif ($columnsReferenced > 0 || $columnsPossible > 0) {
                $status = 'possible';
            }

            $results[] = array(
                'name' => $tableName,
                'engine' => $table['engine'],
                'collation' => $table['collation'],
                'rows_estimated' => $table['rows_estimated'],
                'columns_total' => count($table['columns']),
                'columns_referenced' => $columnsReferenced,
                'columns_possible' => $columnsPossible,
                'columns_no_reference' => $columnsNoReference,
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'files' => array_slice(array_values($tableRefs), 0, 25),
                'files_total' => count($tableRefs),
                'columns' => $columnResults,
                'observation' => $this->observation($status),
            );
        }

        usort($results, function ($a, $b) {
            $order = array('unused' => 0, 'possible' => 1, 'used' => 2);
            $cmp = ($order[$a['status']] ?? 9) <=> ($order[$b['status']] ?? 9);
            return $cmp !== 0 ? $cmp : strcmp($a['name'], $b['name']);
        });

        $summary = array(
            'database' => $database,
            'tables_total' => count($results),
            'tables_used' => count(array_filter($results, fn($item) => $item['status'] === 'used')),
            'tables_possible' => count(array_filter($results, fn($item) => $item['status'] === 'possible')),
            'tables_no_reference' => count(array_filter($results, fn($item) => $item['status'] === 'unused')),
            'files_scanned' => count($files),
            'generated_at' => date('Y-m-d H:i:s'),
        );

        return array(
            'success' => true,
            'message' => 'Inventário de uso do banco concluído.',
            'summary' => $summary,
            'tables' => $results,
        );
    }

    private function loadTables(string $database): array
    {
        $stmt = $this->conn->prepare("
            SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = :schema
              AND TABLE_TYPE = 'BASE TABLE'
            ORDER BY TABLE_NAME
        ");
        $stmt->execute(array(':schema' => $database));
        $tables = array();

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $table) {
            $name = (string)$table['TABLE_NAME'];
            $columnsStmt = $this->conn->prepare("
                SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, EXTRA
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = :schema
                  AND TABLE_NAME = :table
                ORDER BY ORDINAL_POSITION
            ");
            $columnsStmt->execute(array(':schema' => $database, ':table' => $name));
            $columns = array_map(function ($column) {
                return array(
                    'name' => (string)$column['COLUMN_NAME'],
                    'type' => (string)$column['COLUMN_TYPE'],
                    'nullable' => (string)$column['IS_NULLABLE'] === 'YES',
                    'key' => (string)$column['COLUMN_KEY'],
                    'extra' => (string)$column['EXTRA'],
                );
            }, $columnsStmt->fetchAll(PDO::FETCH_ASSOC));

            $tables[] = array(
                'name' => $name,
                'engine' => (string)($table['ENGINE'] ?? ''),
                'collation' => (string)($table['TABLE_COLLATION'] ?? ''),
                'rows_estimated' => isset($table['TABLE_ROWS']) ? (int)$table['TABLE_ROWS'] : null,
                'columns' => $columns,
            );
        }

        return $tables;
    }

    private function scanFiles(): array
    {
        $files = array();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }

            $absolute = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($absolute, strlen($this->root)), '/');
            if ($this->isIgnored($relative)) {
                continue;
            }

            $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
            if (!in_array($ext, $this->extensions, true)) {
                continue;
            }

            if ($file->getSize() > 1024 * 1024 * 2) {
                continue;
            }

            $content = @file_get_contents($absolute);
            if (!is_string($content)) {
                continue;
            }

            $files[] = array(
                'path' => $relative,
                'content' => $content,
            );
        }

        return $files;
    }

    private function isIgnored(string $relative): bool
    {
        $relative = trim(str_replace('\\', '/', $relative), '/');
        foreach ($this->ignoredDirs as $dir) {
            if ($relative === $dir || strpos($relative, $dir . '/') === 0) {
                return true;
            }
        }
        return false;
    }

    private function findTokenReferences(array $files, string $token): array
    {
        $refs = array();
        $pattern = '/(?<![A-Za-z0-9_])' . preg_quote($token, '/') . '(?![A-Za-z0-9_])/i';
        foreach ($files as $file) {
            if (preg_match($pattern, $file['content'])) {
                $refs[$file['path']] = $file['path'];
            }
        }
        return $refs;
    }

    private function findColumnReferences(array $files, string $table, string $column, array $tableRefs): array
    {
        $directFiles = array();
        $possibleFiles = array();
        $qualified = '/(?:`?' . preg_quote($table, '/') . '`?\s*\.\s*)?`?' . preg_quote($column, '/') . '`?/i';
        $columnPattern = '/(?<![A-Za-z0-9_])' . preg_quote($column, '/') . '(?![A-Za-z0-9_])/i';

        foreach ($files as $file) {
            $path = $file['path'];
            $content = $file['content'];
            if (isset($tableRefs[$path]) && preg_match($columnPattern, $content)) {
                $directFiles[$path] = $path;
                continue;
            }
            if (preg_match('/`?' . preg_quote($table, '/') . '`?\s*\.\s*`?' . preg_quote($column, '/') . '`?/i', $content)) {
                $directFiles[$path] = $path;
                continue;
            }
            if (preg_match($qualified, $content) && preg_match($columnPattern, $content)) {
                $possibleFiles[$path] = $path;
            }
        }

        if (!empty($directFiles)) {
            return array(
                'status' => 'used',
                'files' => array_slice(array_values($directFiles), 0, 20),
                'reason' => 'Campo encontrado em arquivos que também referenciam a tabela.',
            );
        }

        if (!empty($possibleFiles)) {
            return array(
                'status' => 'possible',
                'files' => array_slice(array_values($possibleFiles), 0, 20),
                'reason' => 'Campo encontrado no projeto, mas sem contexto claro da tabela.',
            );
        }

        return array(
            'status' => 'unused',
            'files' => array(),
            'reason' => 'Nenhuma referência textual encontrada no código analisado.',
        );
    }

    private function statusLabel(string $status): string
    {
        if ($status === 'used') {
            return 'Usado';
        }
        if ($status === 'possible') {
            return 'Possível uso';
        }
        return 'Sem referência aparente';
    }

    private function observation(string $status): string
    {
        if ($status === 'used') {
            return 'Referências textuais encontradas no projeto.';
        }
        if ($status === 'possible') {
            return 'Há indícios de uso, mas a referência pode ser indireta ou genérica.';
        }
        return 'Não apague automaticamente. Pode haver uso por SQL dinâmico, n8n, triggers, procedures, integrações ou relatórios externos.';
    }
}
