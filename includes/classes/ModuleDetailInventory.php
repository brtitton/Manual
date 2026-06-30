<?php
/**
 * ModuleDetailInventory — Versão Completa (PHP 5.6 compatible)
 *
 * Para cada módulo do module_registry.json:
 *  - Arquivos por tipo com tamanho
 *  - Tabelas do banco referenciadas
 *  - Operações SQL por tabela (SELECT / INSERT / UPDATE / DELETE / CREATE / ALTER)
 *  - Colunas detectadas por tabela
 *  - Mapeamento arquivo → tabelas que ele usa
 *  - Tabelas compartilhadas entre módulos (cross-module)
 */
class ModuleDetailInventory
{
    private $conn;
    private $root;
    private $registry;

    private $ignoredDirs = array(
        '.git', '.idea', '.vscode', 'node_modules', 'vendor',
        'includes/exports', 'includes/logs', 'backup', 'uploads', 'temp',
    );

    private $scanExtensions = array('php', 'js', 'sql');

    public function __construct(PDO $conn, $root)
    {
        $this->conn = $conn;
        $this->root = rtrim(str_replace('\\', '/', $root), '/');

        $registryPath = $this->root . '/includes/config/module_registry.json';
        $content      = is_file($registryPath) ? file_get_contents($registryPath) : false;
        $decoded      = ($content !== false) ? json_decode($content, true) : null;
        $this->registry = is_array($decoded) ? $decoded : array();
    }

    // =========================================================================
    public function run()
    // =========================================================================
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $modules    = isset($this->registry['modules'])       ? $this->registry['modules']       : array();
        $order      = isset($this->registry['priority_order']) ? $this->registry['priority_order'] : array_keys($modules);
        $allTables  = $this->loadAllTablesMeta();   // [name => ['columns' => [...]]]
        $tableNames = array_keys($allTables);

        // Primeira passagem: analisar cada módulo
        $moduleData = array();
        foreach ($order as $moduleId) {
            if (!isset($modules[$moduleId])) continue;
            $module = $modules[$moduleId];
            $files  = $this->collectModuleFiles($module);

            $fileAnalysis   = $this->analyseFilesByTable($files, $tableNames, $allTables);
            $tableSummary   = $this->buildTableSummary($fileAnalysis, $allTables);
            $fileSummary    = $this->buildFileSummary($files);
            $fileTableMap   = $this->buildFileTableMap($fileAnalysis);

            $moduleData[$moduleId] = array(
                'id'             => $moduleId,
                'label'          => isset($module['label'])       ? $module['label']       : $moduleId,
                'description'    => isset($module['description']) ? $module['description'] : '',
                'icon'           => isset($module['icon'])        ? $module['icon']        : 'folder',
                'sensitivity'    => isset($module['sensitivity']) ? $module['sensitivity'] : 'low',
                'file_count'     => count($files),
                'files'          => $fileSummary,
                'file_table_map' => $fileTableMap,
                'table_count'    => count($tableSummary),
                'tables'         => $tableSummary,
            );
        }

        // Segunda passagem: tabelas compartilhadas
        $sharedTables = $this->detectSharedTables($moduleData);

        foreach ($moduleData as $moduleId => &$mod) {
            foreach ($mod['tables'] as &$tbl) {
                $shared = isset($sharedTables[$tbl['name']]) ? $sharedTables[$tbl['name']] : array();
                $filtered = array();
                foreach ($shared as $id) {
                    if ($id !== $moduleId) $filtered[] = $id;
                }
                $tbl['shared_with'] = array_values($filtered);
            }
            unset($tbl);
        }
        unset($mod);

        // Estatísticas globais
        $totalFiles  = 0;
        foreach ($moduleData as $mod) { $totalFiles += $mod['file_count']; }

        $coveredTableSet = array();
        foreach ($moduleData as $mod) {
            foreach ($mod['tables'] as $tbl) {
                $coveredTableSet[$tbl['name']] = true;
            }
        }

        $sharedCount = 0;
        foreach ($sharedTables as $mods) {
            if (count($mods) > 1) $sharedCount++;
        }

        return array(
            'success'       => true,
            'module_count'  => count($moduleData),
            'table_total'   => count($tableNames),
            'table_covered' => count($coveredTableSet),
            'file_total'    => $totalFiles,
            'shared_count'  => $sharedCount,
            'modules'       => array_values($moduleData),
        );
    }

    // =========================================================================
    // BANCO DE DADOS
    // =========================================================================

    private function loadAllTablesMeta()
    {
        $database = (string)$this->conn->query('SELECT DATABASE()')->fetchColumn();

        $stmt = $this->conn->prepare(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = :db AND TABLE_TYPE = 'BASE TABLE'
             ORDER BY TABLE_NAME"
        );
        $stmt->execute(array(':db' => $database));
        $tableNames = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!$tableNames) $tableNames = array();

        $stmtCols = $this->conn->prepare(
            "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_KEY
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = :db
             ORDER BY TABLE_NAME, ORDINAL_POSITION"
        );
        $stmtCols->execute(array(':db' => $database));
        $colRows = $stmtCols->fetchAll(PDO::FETCH_ASSOC);
        if (!$colRows) $colRows = array();

        $meta = array();
        foreach ($tableNames as $t) {
            $meta[$t] = array('columns' => array());
        }
        foreach ($colRows as $row) {
            $t = $row['TABLE_NAME'];
            if (isset($meta[$t])) {
                $meta[$t]['columns'][] = array(
                    'name' => $row['COLUMN_NAME'],
                    'type' => $row['DATA_TYPE'],
                    'key'  => $row['COLUMN_KEY'],
                );
            }
        }

        return $meta;
    }

    // =========================================================================
    // ANÁLISE POR ARQUIVO
    // =========================================================================

    private function analyseFilesByTable(array $files, array $tableNames, array $allTables)
    {
        $result = array();

        foreach ($files as $rel) {
            $abs = $this->root . '/' . $rel;
            if (!is_file($abs)) continue;

            $size = filesize($abs);
            if ($size === 0 || $size > 3 * 1024 * 1024) continue;

            $content = file_get_contents($abs);
            if ($content === '') continue;

            $fileResult = array();

            foreach ($tableNames as $table) {
                $tableQ = preg_quote($table, '/');
                if (!preg_match('/[`"\s\'(]' . $tableQ . '[`"\s\',);]/i', $content)) {
                    continue;
                }

                $ops     = $this->detectOperations($content, $table);
                $columns = $this->detectColumns($content, $table, $allTables[$table]['columns']);

                if ($ops || $columns) {
                    $fileResult[$table] = array(
                        'ops'     => $ops,
                        'columns' => $columns,
                    );
                }
            }

            if ($fileResult) {
                $result[$rel] = $fileResult;
            }
        }

        return $result;
    }

    private function detectOperations($content, $table)
    {
        $ops    = array();
        $tableQ = preg_quote($table, '/');

        $patterns = array(
            'SELECT' => '/\bSELECT\b[^;]{0,500}\bFROM\b\s+`?' . $tableQ . '`?/is',
            'INSERT' => '/\bINSERT\b\s+(?:INTO\s+)?`?' . $tableQ . '`?/is',
            'UPDATE' => '/\bUPDATE\b\s+`?' . $tableQ . '`?/is',
            'DELETE' => '/\bDELETE\b[^;]{0,200}\bFROM\b\s+`?' . $tableQ . '`?/is',
            'CREATE' => '/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?' . $tableQ . '`?/is',
            'ALTER'  => '/\bALTER\s+TABLE\s+`?' . $tableQ . '`?/is',
            'DROP'   => '/\bDROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`?' . $tableQ . '`?/is',
            'JOIN'   => '/\bJOIN\s+`?' . $tableQ . '`?/is',
        );

        foreach ($patterns as $op => $pattern) {
            if (preg_match($pattern, $content)) {
                $ops[] = $op;
            }
        }

        return $ops;
    }

    private function detectColumns($content, $table, array $columns)
    {
        if (empty($columns)) return array();

        $found = array();
        foreach ($columns as $col) {
            $colName = $col['name'];
            $colQ    = preg_quote($colName, '/');
            if (preg_match('/[`:\'"\s,(]' . $colQ . '[`\'\"\s,)=]|:' . $colQ . '\b/i', $content)) {
                $found[] = array(
                    'name' => $colName,
                    'type' => $col['type'],
                    'key'  => $col['key'],
                );
            }
        }

        return $found;
    }

    // =========================================================================
    // CONSTRUÇÃO DOS RESUMOS
    // =========================================================================

    private function buildTableSummary(array $fileAnalysis, array $allTables)
    {
        $byTable = array();

        foreach ($fileAnalysis as $rel => $tables) {
            foreach ($tables as $table => $data) {
                if (!isset($byTable[$table])) {
                    $byTable[$table] = array(
                        'name'        => $table,
                        'ops'         => array(),
                        'columns'     => array(),
                        'ref_files'   => array(),
                        'shared_with' => array(),
                    );
                }
                // Merge ops
                $byTable[$table]['ops'] = array_values(array_unique(
                    array_merge($byTable[$table]['ops'], $data['ops'])
                ));
                // Merge columns por nome
                foreach ($data['columns'] as $col) {
                    $byTable[$table]['columns'][$col['name']] = $col;
                }
                $byTable[$table]['ref_files'][] = $rel;
            }
        }

        $opOrder = array('SELECT','INSERT','UPDATE','DELETE','JOIN','CREATE','ALTER','DROP');

        $result = array();
        foreach ($byTable as $table => &$data) {
            $detectedColNames = array_keys($data['columns']);
            $allCols          = isset($allTables[$table]['columns']) ? $allTables[$table]['columns'] : array();

            $colsFinal = array();
            foreach ($allCols as $col) {
                $detected = in_array($col['name'], $detectedColNames, true);
                $colsFinal[] = array(
                    'name'     => $col['name'],
                    'type'     => $col['type'],
                    'key'      => $col['key'],
                    'detected' => $detected,
                );
            }

            $data['columns']   = $colsFinal;
            $data['col_total'] = count($allCols);

            $colUsed = 0;
            foreach ($colsFinal as $c) { if ($c['detected']) $colUsed++; }
            $data['col_used']  = $colUsed;
            $data['ref_files'] = array_values(array_unique($data['ref_files']));

            // Ordenar ops
            $opsFiltered = array();
            foreach ($opOrder as $op) {
                if (in_array($op, $data['ops'], true)) $opsFiltered[] = $op;
            }
            $data['ops'] = $opsFiltered;

            $result[] = $data;
        }
        unset($data);

        usort($result, array($this, 'sortByName'));
        return $result;
    }

    public function sortByName($a, $b) { return strcmp($a['name'], $b['name']); }
    public function sortByCountDesc($a, $b) { return $b['count'] - $a['count']; }
    public function sortByTableCountDesc($a, $b) { return $b['table_count'] - $a['table_count']; }
    public function sortByPathAsc($a, $b) { return strcmp($a['path'], $b['path']); }

    private function buildFileSummary(array $files)
    {
        $byType = array();
        foreach ($files as $f) {
            $abs  = $this->root . '/' . $f;
            $ext  = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            $size = is_file($abs) ? filesize($abs) : 0;
            $byType[$ext][] = array(
                'path'     => $f,
                'name'     => basename($f),
                'size'     => $size,
                'size_fmt' => $this->fmtBytes($size),
            );
        }

        $summary = array();
        foreach ($byType as $ext => $list) {
            usort($list, array($this, 'sortByPathAsc'));
            $totalSize = 0;
            foreach ($list as $item) { $totalSize += $item['size']; }
            $summary[] = array(
                'type'       => $ext,
                'count'      => count($list),
                'total_size' => $this->fmtBytes($totalSize),
                'files'      => $list,
            );
        }

        usort($summary, array($this, 'sortByCountDesc'));
        return $summary;
    }

    private function buildFileTableMap(array $fileAnalysis)
    {
        $map = array();
        foreach ($fileAnalysis as $rel => $tables) {
            $tableNames = array_keys($tables);
            if ($tableNames) {
                $map[] = array(
                    'file'        => $rel,
                    'name'        => basename($rel),
                    'table_count' => count($tableNames),
                    'tables'      => $tableNames,
                );
            }
        }
        usort($map, array($this, 'sortByTableCountDesc'));
        return $map;
    }

    private function detectSharedTables(array $moduleData)
    {
        $tableModules = array();
        foreach ($moduleData as $moduleId => $mod) {
            foreach ($mod['tables'] as $tbl) {
                $tableModules[$tbl['name']][] = $moduleId;
            }
        }
        return $tableModules;
    }

    // =========================================================================
    // ARQUIVOS DO MÓDULO
    // =========================================================================

    private function collectModuleFiles(array $module)
    {
        $files = array();

        $exactPaths = isset($module['exact_paths']) ? $module['exact_paths'] : array();
        foreach ($exactPaths as $path) {
            $rel = ltrim(str_replace('\\', '/', $path), '/');
            $abs = $this->root . '/' . $rel;
            if (is_file($abs) && $this->shouldScan($rel)) {
                $files[$rel] = true;
            }
        }

        $prefixes = array();
        if (!empty($module['prefix'])) {
            $prefixes[] = ltrim($module['prefix'], '/');
        }
        $modulePrefixes = isset($module['prefixes']) ? $module['prefixes'] : array();
        foreach ($modulePrefixes as $pfx) {
            $prefixes[] = ltrim($pfx, '/');
        }

        foreach ($prefixes as $prefix) {
            $dir = $this->root . '/' . $prefix;
            if (!is_dir($dir)) continue;
            foreach ($this->scanDir($dir) as $abs) {
                $rel = ltrim(str_replace('\\', '/', substr($abs, strlen($this->root))), '/');
                if ($this->shouldScan($rel)) {
                    $files[$rel] = true;
                }
            }
        }

        return array_keys($files);
    }

    private function scanDir($dir)
    {
        $result = array();
        $dir    = rtrim(str_replace('\\', '/', $dir), '/');

        foreach ($this->ignoredDirs as $ignored) {
            if (strpos($dir, $this->root . '/' . $ignored) === 0) return array();
        }

        $items = @scandir($dir);
        if (!$items) return array();

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $full = $dir . '/' . $item;
            if (is_dir($full)) {
                $result = array_merge($result, $this->scanDir($full));
            } elseif (is_file($full)) {
                $result[] = $full;
            }
        }

        return $result;
    }

    private function shouldScan($rel)
    {
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        return in_array($ext, $this->scanExtensions, true);
    }

    private function fmtBytes($bytes)
    {
        if ($bytes >= 1024 * 1024) return round($bytes / 1024 / 1024, 1) . ' MB';
        if ($bytes >= 1024)        return round($bytes / 1024, 1) . ' KB';
        return $bytes . ' B';
    }
}
