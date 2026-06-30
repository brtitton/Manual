<?php

/**
 * ModuleRegistryAuditor
 * Varre o projeto e o banco, cruza com o module_registry.json e detecta divergências.
 * NUNCA edita o registry automaticamente — apenas reporta.
 */
class ModuleRegistryAuditor
{
    private PDO    $conn;
    private string $root;
    private array  $registry;
    private array  $ignore;

    /** Extensões auditadas */
    private const AUDIT_EXTS = ['php', 'js', 'css', 'sql', 'json'];

    public function __construct(PDO $conn, ?string $root = null)
    {
        $this->conn = $conn;
        $this->root = rtrim(str_replace('\\', '/', realpath($root ?? __DIR__ . '/../..') ?: ''), '/');

        $regPath    = $this->root . '/includes/config/module_registry.json';
        $ignPath    = $this->root . '/includes/config/registry_ignore.json';
        $regContent = is_file($regPath) ? file_get_contents($regPath) : '{}';
        $ignContent = is_file($ignPath) ? file_get_contents($ignPath) : '{}';

        $this->registry = json_decode($regContent, true) ?? [];
        $this->ignore   = json_decode($ignContent, true) ?? [];
    }

    // ─────────────────────────────────────────────────────────────────────
    // Ponto de entrada principal
    // ─────────────────────────────────────────────────────────────────────

    public function run(): array
    {
        $result = [
            'generated_at'    => date('Y-m-d H:i:s'),
            'orphan_files'    => $this->findOrphanFiles(),
            'ghost_paths'     => $this->findGhostPaths(),
            'orphan_tables'   => $this->findOrphanTables(),
            'new_sql_tables'  => $this->findNewSqlTables(),
            'empty_modules'   => $this->findEmptyModules(),
        ];

        $result['total_issues'] =
            count($result['orphan_files']) +
            count($result['ghost_paths']) +
            count($result['orphan_tables']) +
            count($result['new_sql_tables']) +
            count($result['empty_modules']);

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────
    // 1. Arquivos que existem no disco mas não estão em nenhum módulo
    // ─────────────────────────────────────────────────────────────────────

    private function findOrphanFiles(): array
    {
        $orphans   = [];
        $allMapped = $this->buildMappedSet();

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $file) {
            if (!$file->isFile()) continue;

            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1)), '/');
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));

            if (!in_array($ext, self::AUDIT_EXTS, true)) continue;
            if ($this->isIgnored($rel)) continue;
            if (isset($allMapped[$rel])) continue;

            $orphans[] = [
                'path'      => $rel,
                'ext'       => $ext,
                'size'      => $file->getSize(),
                'suggested' => $this->suggestModule($rel),
            ];
        }

        return $orphans;
    }

    // ─────────────────────────────────────────────────────────────────────
    // 2. exact_paths no registry que não existem no disco
    // ─────────────────────────────────────────────────────────────────────

    private function findGhostPaths(): array
    {
        $ghosts  = [];
        $modules = $this->registry['modules'] ?? [];

        foreach ($modules as $moduleId => $module) {
            foreach ($module['exact_paths'] ?? [] as $ep) {
                $abs = $this->root . '/' . ltrim($ep, '/');
                if (!file_exists($abs)) {
                    $ghosts[] = [
                        'path'   => $ep,
                        'module' => $moduleId,
                        'label'  => $module['label'] ?? $moduleId,
                    ];
                }
            }
        }

        return $ghosts;
    }

    // ─────────────────────────────────────────────────────────────────────
    // 3. Tabelas no banco que não estão mapeadas em nenhum módulo
    // ─────────────────────────────────────────────────────────────────────

    private function findOrphanTables(): array
    {
        $mappedTables = $this->buildMappedTables();
        $orphans      = [];

        try {
            $stmt = $this->conn->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                 ORDER BY TABLE_NAME"
            );
            $dbTables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            return [];
        }

        foreach ($dbTables as $table) {
            if ($this->isTableIgnored($table)) continue;
            if (isset($mappedTables[$table])) continue;

            $orphans[] = [
                'table'     => $table,
                'suggested' => $this->suggestModuleForTable($table),
            ];
        }

        return $orphans;
    }

    // ─────────────────────────────────────────────────────────────────────
    // 4. Tabelas em CREATE TABLE dentro de SQLs/migrations não no registry
    // ─────────────────────────────────────────────────────────────────────

    private function findNewSqlTables(): array
    {
        $mappedTables = $this->buildMappedTables();
        $found        = [];

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            if (strtolower($file->getExtension()) !== 'sql') continue;

            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1)), '/');
            if ($this->isIgnored($rel)) continue;

            $content = file_get_contents($file->getPathname());
            if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?/i', $content, $m)) {
                foreach ($m[1] as $tableName) {
                    if ($this->isTableIgnored($tableName)) continue;
                    if (isset($mappedTables[$tableName])) continue;
                    $key = $tableName . '|' . $rel;
                    if (isset($found[$key])) continue;
                    $found[$key] = [
                        'table'     => $tableName,
                        'found_in'  => $rel,
                        'suggested' => $this->suggestModuleForTable($tableName),
                    ];
                }
            }
        }

        return array_values($found);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 5. Módulos cujo prefix não cobre nenhum arquivo real
    // ─────────────────────────────────────────────────────────────────────

    private function findEmptyModules(): array
    {
        $empty   = [];
        $modules = $this->registry['modules'] ?? [];

        foreach ($modules as $moduleId => $module) {
            $prefixes = [];
            if (!empty($module['prefix']))   $prefixes[] = $module['prefix'];
            if (!empty($module['prefixes'])) $prefixes   = array_merge($prefixes, $module['prefixes']);
            if (empty($prefixes)) continue;

            $hasFile = false;
            foreach ($prefixes as $prefix) {
                $dir = $this->root . '/' . ltrim($prefix, '/');
                if (is_dir($dir)) {
                    $it = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
                    );
                    foreach ($it as $f) {
                        if ($f->isFile()) { $hasFile = true; break 2; }
                    }
                }
            }

            if (!$hasFile) {
                $empty[] = [
                    'module'   => $moduleId,
                    'label'    => $module['label'] ?? $moduleId,
                    'prefixes' => $prefixes,
                ];
            }
        }

        return $empty;
    }

    // ─────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────

    private function buildMappedSet(): array
    {
        $mapped  = [];
        $modules = $this->registry['modules'] ?? [];

        foreach ($modules as $module) {
            foreach ($module['exact_paths'] ?? [] as $ep) {
                $mapped[ltrim($ep, '/')] = true;
            }

            $prefixes = [];
            if (!empty($module['prefix']))   $prefixes[] = $module['prefix'];
            if (!empty($module['prefixes'])) $prefixes   = array_merge($prefixes, $module['prefixes']);

            foreach ($prefixes as $prefix) {
                $dir = $this->root . '/' . ltrim($prefix, '/');
                if (!is_dir($dir)) continue;
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($it as $f) {
                    if (!$f->isFile()) continue;
                    $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($this->root) + 1)), '/');
                    $mapped[$rel] = true;
                }
            }
        }

        return $mapped;
    }

    private function buildMappedTables(): array
    {
        $mapped  = [];
        $modules = $this->registry['modules'] ?? [];
        foreach ($modules as $module) {
            foreach ($module['tables'] ?? [] as $t) {
                $mapped[$t] = true;
            }
        }
        return $mapped;
    }

    private function isIgnored(string $rel): bool
    {
        foreach ($this->ignore['prefixes'] ?? [] as $prefix) {
            if (str_starts_with($rel, $prefix)) return true;
        }
        foreach ($this->ignore['suffixes'] ?? [] as $suffix) {
            if (str_ends_with($rel, $suffix)) return true;
        }
        $exact = $this->ignore['exact_paths'] ?? [];
        if (in_array($rel, $exact, true)) return true;

        return false;
    }

    private function isTableIgnored(string $table): bool
    {
        foreach ($this->ignore['table_prefixes'] ?? [] as $prefix) {
            if (str_starts_with($table, $prefix)) return true;
        }
        return in_array($table, $this->ignore['ignored_tables'] ?? [], true);
    }

    public function suggestModule(string $rel): ?string
    {
        $modules = $this->registry['modules'] ?? [];
        // Tenta match por prefixo mais longo
        $bestLen = 0;
        $best    = null;
        foreach ($modules as $id => $module) {
            $prefixes = [];
            if (!empty($module['prefix']))   $prefixes[] = $module['prefix'];
            if (!empty($module['prefixes'])) $prefixes   = array_merge($prefixes, $module['prefixes']);
            foreach ($prefixes as $prefix) {
                $p = ltrim($prefix, '/');
                if (str_starts_with($rel, $p) && strlen($p) > $bestLen) {
                    $bestLen = strlen($p);
                    $best    = $id;
                }
            }
        }
        return $best;
    }

    public function suggestModuleForTable(string $table): ?string
    {
        $modules = $this->registry['modules'] ?? [];
        foreach ($modules as $id => $module) {
            $label = strtolower($module['label'] ?? '');
            $slug  = strtolower($id);
            $tLow  = strtolower($table);
            if (str_starts_with($tLow, $slug) || str_starts_with($tLow, $label)) {
                return $id;
            }
        }
        return null;
    }

    public function getModuleList(): array
    {
        $out = [];
        foreach ($this->registry['modules'] ?? [] as $id => $m) {
            $out[$id] = $m['label'] ?? $id;
        }
        return $out;
    }
}
