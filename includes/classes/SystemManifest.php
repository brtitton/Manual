<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app_version.php';

class SystemManifest
{
    private PDO $conn;
    private string $root;
    private array $ignoredDirs = [
        '.git' => true,
        '.idea' => true,
        '.vscode' => true,
        'backup' => true,
        'includes/exports' => true,
        'includes/logs' => true,
        'node_modules' => true,
        'uploads' => true,
        'vendor' => true,
    ];

    public function __construct(?PDO $conn = null, ?string $root = null)
    {
        if ($conn instanceof PDO) {
            $this->conn = $conn;
        } else {
            $db = new Database();
            $connection = $db->getConnection();
            if (!$connection instanceof PDO) {
                throw new RuntimeException('Não foi possível conectar ao banco de dados.');
            }
            $this->conn = $connection;
        }

        $this->root = $root ? rtrim(str_replace('\\', '/', $root), '/') : str_replace('\\', '/', realpath(__DIR__ . '/../..'));
    }

    public function generateAndSave(string $source = 'manual', int $keepLast = 30): array
    {
        $manifest = $this->generate($source);
        $historyDir = $this->root . '/includes/exports/version_manifest';
        $currentFile = $this->root . '/includes/config/system_manifest.json';
        $this->ensureDir($historyDir);
        $this->ensureDir(dirname($currentFile));
        $this->ensureWritableTarget($historyDir, 'histórico do extrato de versão');
        $this->ensureWritableTarget($currentFile, 'extrato de versão atual');

        $stamp = date('Ymd_His');
        $historyFile = $historyDir . '/system_manifest_' . $stamp . '.json';
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Não foi possível serializar o extrato de versão.');
        }

        if (file_put_contents($historyFile, $json . PHP_EOL, LOCK_EX) === false) {
            $error = error_get_last();
            throw new RuntimeException('Não foi possível salvar o histórico do extrato de versão em ' . $historyFile . '. ' . ($error['message'] ?? 'Verifique permissão de escrita.'));
        }
        if (file_put_contents($currentFile, $json . PHP_EOL, LOCK_EX) === false) {
            $error = error_get_last();
            throw new RuntimeException('Não foi possível atualizar o extrato de versão atual em ' . $currentFile . '. ' . ($error['message'] ?? 'Verifique permissão de escrita.'));
        }

        $this->pruneHistory($historyDir, $keepLast);

        return [
            'manifest' => $manifest,
            'path' => $this->relativePath($historyFile),
            'current_path' => $this->relativePath($currentFile),
            'filename' => basename($historyFile),
            'size' => filesize($historyFile) ?: 0,
            'size_label' => $this->formatBytes(filesize($historyFile) ?: 0),
            'download_url' => 'includes/api/admin/admin_system_manifest.php?action=download&file=' . rawurlencode(basename($historyFile)),
        ];
    }

    public function latest(): ?array
    {
        $currentFile = $this->root . '/includes/config/system_manifest.json';
        if (!is_file($currentFile)) {
            return null;
        }

        $content = file_get_contents($currentFile);
        $manifest = $content !== false ? json_decode($content, true) : null;
        if (!is_array($manifest)) {
            return null;
        }

        return [
            'manifest' => $manifest,
            'path' => 'includes/config/system_manifest.json',
            'filename' => 'system_manifest.json',
            'size' => filesize($currentFile) ?: 0,
            'size_label' => $this->formatBytes(filesize($currentFile) ?: 0),
            'download_url' => 'includes/api/admin/admin_system_manifest.php?action=download_current',
        ];
    }

    public function resolveDownloadFile(string $file, bool $current = false): string
    {
        if ($current) {
            $path = realpath($this->root . '/includes/config/system_manifest.json');
            if ($path && is_file($path)) {
                return $path;
            }
            throw new RuntimeException('Extrato atual não encontrado.');
        }

        $file = basename($file);
        if (!preg_match('/^system_manifest_\d{8}_\d{6}\.json$/', $file)) {
            throw new RuntimeException('Arquivo de extrato inválido.');
        }

        $path = realpath($this->root . '/includes/exports/version_manifest/' . $file);
        $allowedRoot = realpath($this->root . '/includes/exports/version_manifest');
        if (!$path || !$allowedRoot || strpos($path, $allowedRoot) !== 0 || !is_file($path)) {
            throw new RuntimeException('Extrato não encontrado.');
        }

        return $path;
    }

    public function generate(string $source = 'manual'): array
    {
        $files = $this->scanFiles();
        $database = $this->scanDatabase();
        $routes = $this->scanRoutes($files);
        $adminFeatures = $this->adminFeatures();
        $requiredDirs = $this->requiredDirectories();
        $codeInventory = $this->scanCodeInventory($files);
        $version = app_version_info();

        return [
            'app' => [
                'brand' => $version['brand'],
                'name' => $version['name'],
                'version' => $version['version'],
                'release_channel' => $version['release_channel'],
                'version_label' => $version['version_label'],
                'generated_at' => date('Y-m-d H:i:s'),
                'source' => $source,
                'root' => $this->root,
                'php_version' => PHP_VERSION,
                'php_sapi' => PHP_SAPI,
                'os' => PHP_OS,
            ],
            'summary' => [
                'files' => count($files),
                'routes' => count($routes),
                'admin_features' => count($adminFeatures),
                'tables' => count($database['tables']),
                'views' => $this->countValidDatabaseObjects($database['views'] ?? []),
                'routines' => $this->countValidDatabaseObjects($database['routines'] ?? []),
                'triggers' => $this->countValidDatabaseObjects($database['triggers'] ?? []),
                'events' => $this->countValidDatabaseObjects($database['events'] ?? []),
                'database_scan_warnings' => $this->countDatabaseObjectErrors($database),
                'required_directories' => count($requiredDirs),
                'php_functions' => $codeInventory['summary']['php_functions'],
                'php_classes' => $codeInventory['summary']['php_classes'],
                'php_variables' => $codeInventory['summary']['php_variables'],
                'js_functions' => $codeInventory['summary']['js_functions'],
                'js_variables' => $codeInventory['summary']['js_variables'],
                'fetch_calls' => $codeInventory['summary']['fetch_calls'],
                'forms' => $codeInventory['summary']['forms'],
                'sensitive_usages' => $codeInventory['summary']['sensitive_usages'],
            ],
            'files' => $files,
            'routes' => $routes,
            'admin_features' => $adminFeatures,
            'required_directories' => $requiredDirs,
            'database' => $database,
            'code_inventory' => $codeInventory,
            'php_extensions' => $this->phpExtensions(),
            'linux_compatibility' => $this->linuxCompatibility($files),
        ];
    }

    private function scanFiles(): array
    {
        $items = [];
        $allowed = [
            'php' => true, 'js' => true, 'css' => true, 'html' => true, 'htm' => true,
            'json' => true, 'md' => true, 'sql' => true, 'png' => true, 'jpg' => true,
            'jpeg' => true, 'gif' => true, 'svg' => true, 'webp' => true, 'ico' => true,
            'woff' => true, 'woff2' => true, 'ttf' => true, 'eot' => true,
        ];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $path = str_replace('\\', '/', $file->getPathname());
            $relative = $this->relativePath($path);
            if ($this->isIgnoredPath($relative)) {
                continue;
            }

            $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
            if (!isset($allowed[$ext])) {
                continue;
            }

            $items[] = [
                'path' => $relative,
                'extension' => $ext,
                'size' => $file->getSize(),
                'sha256' => hash_file('sha256', $path) ?: '',
                'modified_at' => date('Y-m-d H:i:s', $file->getMTime()),
            ];
        }

        usort($items, fn($a, $b) => strcmp($a['path'], $b['path']));
        return $items;
    }

    private function scanRoutes(array $files): array
    {
        $routes = [];
        foreach ($files as $file) {
            $path = (string)$file['path'];
            if (!preg_match('/\.php$/i', $path)) {
                continue;
            }
            if (!(strpos($path, 'includes/api/') === 0 || strpos($path, 'base_conhecimento/') === 0 || substr_count($path, '/') === 0)) {
                continue;
            }

            $absolute = $this->root . '/' . $path;
            $content = is_readable($absolute) ? (string)file_get_contents($absolute) : '';
            $routes[] = [
                'path' => $path,
                'type' => strpos($path, 'includes/api/') === 0 ? 'api' : 'page',
                'requires_login' => strpos($content, 'security_require_login') !== false || strpos($content, 'security_is_logged_in') !== false,
                'requires_admin' => strpos($content, 'security_require_admin') !== false || strpos($content, 'security_is_admin') !== false,
                'uses_csrf' => strpos($content, 'security_validate_csrf') !== false || strpos($content, 'security_require_csrf') !== false,
            ];
        }

        usort($routes, fn($a, $b) => strcmp($a['path'], $b['path']));
        return $routes;
    }

    private function scanDatabase(): array
    {
        $databaseName = (string)$this->conn->query('SELECT DATABASE()')->fetchColumn();
        $tables = [];
        $stmt = $this->conn->query('SHOW FULL TABLES');
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
            $table = (string)$row[0];
            $tableType = (string)($row[1] ?? 'BASE TABLE');
            $columns = $this->conn->query("SHOW FULL COLUMNS FROM `" . str_replace('`', '``', $table) . "`")->fetchAll(PDO::FETCH_ASSOC);
            $indexes = $this->conn->query("SHOW INDEX FROM `" . str_replace('`', '``', $table) . "`")->fetchAll(PDO::FETCH_ASSOC);
            $statusStmt = $this->conn->prepare('SHOW TABLE STATUS WHERE Name = ?');
            $statusStmt->execute([$table]);
            $status = $statusStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $tables[] = [
                'name' => $table,
                'type' => $tableType,
                'engine' => $status['Engine'] ?? '',
                'collation' => $status['Collation'] ?? '',
                'rows_estimated' => isset($status['Rows']) ? (int)$status['Rows'] : null,
                'columns' => array_map(function ($column) {
                    return [
                        'name' => $column['Field'] ?? '',
                        'type' => $column['Type'] ?? '',
                        'nullable' => ($column['Null'] ?? '') === 'YES',
                        'key' => $column['Key'] ?? '',
                        'default' => $column['Default'] ?? null,
                        'extra' => $column['Extra'] ?? '',
                        'collation' => $column['Collation'] ?? null,
                    ];
                }, $columns),
                'indexes' => array_map(function ($index) {
                    return [
                        'name' => $index['Key_name'] ?? '',
                        'column' => $index['Column_name'] ?? '',
                        'non_unique' => isset($index['Non_unique']) ? (int)$index['Non_unique'] : null,
                        'seq' => isset($index['Seq_in_index']) ? (int)$index['Seq_in_index'] : null,
                        'type' => $index['Index_type'] ?? '',
                    ];
                }, $indexes),
            ];
        }

        usort($tables, fn($a, $b) => strcmp($a['name'], $b['name']));

        return [
            'name' => $databaseName,
            'charset_target' => 'utf8mb4',
            'collation_target' => 'utf8mb4_general_ci',
            'tables' => $tables,
            'views' => $this->scanDatabaseViews($databaseName),
            'routines' => $this->scanDatabaseRoutines($databaseName),
            'triggers' => $this->scanDatabaseTriggers($databaseName),
            'events' => $this->scanDatabaseEvents($databaseName),
        ];
    }

    private function countValidDatabaseObjects(array $items): int
    {
        return count(array_filter($items, fn($item) => empty($item['error']) && !empty($item['name'])));
    }

    private function countDatabaseObjectErrors(array $database): int
    {
        $count = 0;
        foreach (['views', 'routines', 'triggers', 'events'] as $group) {
            foreach (($database[$group] ?? []) as $item) {
                if (!empty($item['error'])) {
                    $count++;
                }
            }
        }
        return $count;
    }

    private function scanDatabaseViews(string $databaseName): array
    {
        try {
            $stmt = $this->conn->prepare("
                SELECT TABLE_NAME, VIEW_DEFINITION, CHECK_OPTION, IS_UPDATABLE, DEFINER, SECURITY_TYPE
                FROM information_schema.VIEWS
                WHERE TABLE_SCHEMA = ?
                ORDER BY TABLE_NAME
            ");
            $stmt->execute([$databaseName]);
            return array_map(function ($row) {
                return [
                    'name' => $row['TABLE_NAME'] ?? '',
                    'check_option' => $row['CHECK_OPTION'] ?? '',
                    'is_updatable' => $row['IS_UPDATABLE'] ?? '',
                    'definer' => $row['DEFINER'] ?? '',
                    'security_type' => $row['SECURITY_TYPE'] ?? '',
                    'definition_sha256' => hash('sha256', (string)($row['VIEW_DEFINITION'] ?? '')),
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return [['error' => $e->getMessage()]];
        }
    }

    private function scanDatabaseRoutines(string $databaseName): array
    {
        try {
            $stmt = $this->conn->prepare("
                SELECT ROUTINE_NAME, ROUTINE_TYPE, DATA_TYPE, IS_DETERMINISTIC, SQL_DATA_ACCESS, SECURITY_TYPE, DEFINER, ROUTINE_DEFINITION
                FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA = ?
                ORDER BY ROUTINE_TYPE, ROUTINE_NAME
            ");
            $stmt->execute([$databaseName]);
            return array_map(function ($row) {
                return [
                    'name' => $row['ROUTINE_NAME'] ?? '',
                    'type' => $row['ROUTINE_TYPE'] ?? '',
                    'data_type' => $row['DATA_TYPE'] ?? '',
                    'deterministic' => $row['IS_DETERMINISTIC'] ?? '',
                    'sql_data_access' => $row['SQL_DATA_ACCESS'] ?? '',
                    'security_type' => $row['SECURITY_TYPE'] ?? '',
                    'definer' => $row['DEFINER'] ?? '',
                    'definition_sha256' => hash('sha256', (string)($row['ROUTINE_DEFINITION'] ?? '')),
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return [['error' => $e->getMessage()]];
        }
    }

    private function scanDatabaseTriggers(string $databaseName): array
    {
        try {
            $stmt = $this->conn->prepare("
                SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING, ACTION_STATEMENT, DEFINER
                FROM information_schema.TRIGGERS
                WHERE TRIGGER_SCHEMA = ?
                ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME
            ");
            $stmt->execute([$databaseName]);
            return array_map(function ($row) {
                return [
                    'name' => $row['TRIGGER_NAME'] ?? '',
                    'event' => $row['EVENT_MANIPULATION'] ?? '',
                    'table' => $row['EVENT_OBJECT_TABLE'] ?? '',
                    'timing' => $row['ACTION_TIMING'] ?? '',
                    'definer' => $row['DEFINER'] ?? '',
                    'definition_sha256' => hash('sha256', (string)($row['ACTION_STATEMENT'] ?? '')),
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return [['error' => $e->getMessage()]];
        }
    }

    private function scanDatabaseEvents(string $databaseName): array
    {
        try {
            $stmt = $this->conn->prepare("
                SELECT EVENT_NAME, STATUS, EVENT_TYPE, EXECUTE_AT, INTERVAL_VALUE, INTERVAL_FIELD, DEFINER, EVENT_DEFINITION
                FROM information_schema.EVENTS
                WHERE EVENT_SCHEMA = ?
                ORDER BY EVENT_NAME
            ");
            $stmt->execute([$databaseName]);
            return array_map(function ($row) {
                return [
                    'name' => $row['EVENT_NAME'] ?? '',
                    'status' => $row['STATUS'] ?? '',
                    'type' => $row['EVENT_TYPE'] ?? '',
                    'execute_at' => $row['EXECUTE_AT'] ?? null,
                    'interval_value' => $row['INTERVAL_VALUE'] ?? null,
                    'interval_field' => $row['INTERVAL_FIELD'] ?? null,
                    'definer' => $row['DEFINER'] ?? '',
                    'definition_sha256' => hash('sha256', (string)($row['EVENT_DEFINITION'] ?? '')),
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return [['error' => $e->getMessage()]];
        }
    }

    private function adminFeatures(): array
    {
        return [
            ['key' => 'users', 'label' => 'Usuários', 'files' => ['users.php', 'includes/js/users.js']],
            ['key' => 'tickets', 'label' => 'Chamados', 'files' => ['chamados.php', 'includes/js/chamados.js']],
            ['key' => 'ticket_types', 'label' => 'Tipos e motivos', 'files' => ['admin.php', 'includes/api/chamados/admin_create_ticket.php']],
            ['key' => 'sla', 'label' => 'SLA configurável', 'files' => ['includes/api/admin/admin_sla_rules.php']],
            ['key' => 'dynamic_forms', 'label' => 'Formulários Dinâmicos', 'files' => ['includes/api/formularios/admin_dynamic_forms.php']],
            ['key' => 'audit', 'label' => 'Auditoria do Sistema', 'files' => ['includes/api/admin/admin_audit_logs.php']],
            ['key' => 'analytics', 'label' => 'Analytics', 'files' => ['analytics.php', 'includes/bi/bi.js']],
            ['key' => 'data_extract', 'label' => 'Extração de Dados', 'files' => ['includes/bi/BIEngine.php']],
            ['key' => 'scheduled_tasks', 'label' => 'Agendamento de Tarefas', 'files' => ['includes/classes/ScheduledTasks.php']],
            ['key' => 'server_check', 'label' => 'Check servidor', 'files' => ['includes/classes/ServerCheck.php']],
            ['key' => 'knowledge_base', 'label' => 'Base Conhecimento', 'files' => ['kb_v2.php']],
            ['key' => 'mail', 'label' => 'Envio de e-mail', 'files' => ['includes/classes/SystemMailer.php']],
        ];
    }

    private function requiredDirectories(): array
    {
        $dirs = ['uploads', 'includes/exports', 'includes/exports/version_manifest', 'includes/logs', 'backup/scheduled'];
        return array_map(function ($dir) {
            $path = $this->root . '/' . $dir;
            return [
                'path' => $dir,
                'exists' => is_dir($path),
                'writable' => is_dir($path) && is_writable($path),
            ];
        }, $dirs);
    }

    private function phpExtensions(): array
    {
        $extensions = ['pdo_mysql', 'fileinfo', 'openssl', 'mbstring', 'zip', 'curl', 'json'];
        $result = [];
        foreach ($extensions as $extension) {
            $result[] = [
                'name' => $extension,
                'loaded' => extension_loaded($extension),
            ];
        }
        return $result;
    }

    private function scanCodeInventory(array $files): array
    {
        $summary = [
            'files_analyzed' => 0,
            'php_files' => 0,
            'js_files' => 0,
            'html_files' => 0,
            'php_functions' => 0,
            'php_classes' => 0,
            'php_methods' => 0,
            'php_variables' => 0,
            'js_functions' => 0,
            'js_variables' => 0,
            'fetch_calls' => 0,
            'forms' => 0,
            'form_fields' => 0,
            'sql_prepare_calls' => 0,
            'sql_query_calls' => 0,
            'upload_handlers' => 0,
            'sensitive_usages' => 0,
            'csrf_usages' => 0,
            'session_usages' => 0,
            'mail_usages' => 0,
        ];
        $inventory = [];

        foreach ($files as $file) {
            $path = (string)($file['path'] ?? '');
            $ext = strtolower((string)($file['extension'] ?? pathinfo($path, PATHINFO_EXTENSION)));
            if (!in_array($ext, ['php', 'js', 'html', 'htm'], true)) {
                continue;
            }

            $absolute = $this->root . '/' . $path;
            if (!is_readable($absolute)) {
                continue;
            }

            $content = (string)file_get_contents($absolute);
            $summary['files_analyzed']++;
            if ($ext === 'php') {
                $summary['php_files']++;
            } elseif ($ext === 'js') {
                $summary['js_files']++;
            } else {
                $summary['html_files']++;
            }

            $item = [
                'path' => $path,
                'extension' => $ext,
                'security' => [
                    'uses_session' => preg_match('/\b(session_start|security_start_session|security_is_logged_in|security_require_login)\s*\(/', $content) === 1,
                    'requires_login' => strpos($content, 'security_require_login') !== false,
                    'requires_admin' => strpos($content, 'security_require_admin') !== false || strpos($content, 'security_is_admin') !== false,
                    'requires_developer' => strpos($content, 'security_require_developer') !== false || strpos($content, 'security_is_developer') !== false,
                    'uses_csrf' => strpos($content, 'security_validate_csrf') !== false || strpos($content, 'security_require_csrf') !== false || strpos($content, 'csrf_token') !== false,
                    'uses_output_escape' => preg_match('/\b(htmlspecialchars|htmlentities|escapeHtml)\s*\(/', $content) === 1,
                ],
                'integrations' => [
                    'uses_mailer' => preg_match('/\b(SystemMailer|PHPMailer|mail)\b/', $content) === 1,
                    'uses_audit' => preg_match('/\b(audit_|AuditLogger|registrarAuditoria)\b/i', $content) === 1,
                    'uses_upload' => preg_match('/\b(\$_FILES|move_uploaded_file|dropzone|multipart\/form-data)\b/i', $content) === 1,
                ],
            ];

            if ($item['security']['uses_session']) {
                $summary['session_usages']++;
            }
            if ($item['security']['uses_csrf']) {
                $summary['csrf_usages']++;
            }
            if ($item['integrations']['uses_mailer']) {
                $summary['mail_usages']++;
            }
            if ($item['integrations']['uses_upload']) {
                $summary['upload_handlers']++;
            }

            if ($ext === 'php') {
                $item = array_merge($item, $this->scanPhpContent($content));
                $summary['php_functions'] += count($item['functions']);
                $summary['php_classes'] += count($item['classes']);
                $summary['php_methods'] += count($item['methods']);
                $summary['php_variables'] += count($item['variables']);
                $summary['sql_prepare_calls'] += $item['sql']['prepare_calls'];
                $summary['sql_query_calls'] += $item['sql']['query_calls'];
                $summary['sensitive_usages'] += count($item['sensitive_calls']);
            } elseif ($ext === 'js') {
                $item = array_merge($item, $this->scanJsContent($content));
                $summary['js_functions'] += count($item['functions']);
                $summary['js_variables'] += count($item['variables']);
                $summary['fetch_calls'] += count($item['fetch_calls']);
            }

            $forms = $this->scanForms($content);
            if (!empty($forms)) {
                $item['forms'] = $forms;
                $summary['forms'] += count($forms);
                foreach ($forms as $form) {
                    $summary['form_fields'] += count($form['fields']);
                }
            }

            $inventory[] = $this->trimInventoryItem($item);
        }

        return [
            'summary' => $summary,
            'files' => $inventory,
        ];
    }

    private function scanPhpContent(string $content): array
    {
        preg_match_all('/\bfunction\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $content, $functionMatches);
        preg_match_all('/\bclass\s+([A-Za-z_][A-Za-z0-9_]*)\b/', $content, $classMatches);
        preg_match_all('/\b(?:public|protected|private)\s+function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $content, $methodMatches);
        preg_match_all('/\b(?:require|require_once|include|include_once)\s*(?:\(?\s*)[\'"]([^\'"]+)[\'"]/', $content, $includeMatches);
        preg_match_all('/\b(exec|shell_exec|system|passthru|proc_open|popen|unlink|rename|copy|chmod|chown|move_uploaded_file)\s*\(/i', $content, $sensitiveMatches);
        preg_match_all('/\$([A-Za-z_][A-Za-z0-9_]*)\b/', $content, $variableMatches);

        $superglobals = [];
        foreach (['_SESSION', '_POST', '_GET', '_FILES', '_SERVER', '_COOKIE'] as $global) {
            if (strpos($content, '$' . $global) !== false) {
                $superglobals[] = '$' . $global;
            }
        }

        return [
            'functions' => $this->uniqueSorted($functionMatches[1] ?? []),
            'classes' => $this->uniqueSorted($classMatches[1] ?? []),
            'methods' => $this->uniqueSorted($methodMatches[1] ?? []),
            'variables' => $this->uniqueSorted($variableMatches[1] ?? []),
            'includes' => $this->uniqueSorted($includeMatches[1] ?? []),
            'superglobals' => $superglobals,
            'sql' => [
                'prepare_calls' => preg_match_all('/->\s*prepare\s*\(/', $content),
                'query_calls' => preg_match_all('/->\s*query\s*\(/', $content),
                'execute_calls' => preg_match_all('/->\s*execute\s*\(/', $content),
                'keywords' => $this->detectSqlKeywords($content),
            ],
            'sensitive_calls' => $this->uniqueSorted($sensitiveMatches[1] ?? []),
        ];
    }

    private function scanJsContent(string $content): array
    {
        preg_match_all('/\bfunction\s+([A-Za-z_$][A-Za-z0-9_$]*)\s*\(/', $content, $functionMatches);
        preg_match_all('/\b(?:const|let|var)\s+([A-Za-z_$][A-Za-z0-9_$]*)\s*=\s*(?:async\s*)?(?:\([^)]*\)|[A-Za-z_$][A-Za-z0-9_$]*)\s*=>/', $content, $arrowMatches);
        preg_match_all('/\b(?:const|let|var)\s+([A-Za-z_$][A-Za-z0-9_$]*)\b/', $content, $variableMatches);
        preg_match_all('/\bfetch\s*\(\s*[\'"`]([^\'"`]+)[\'"`]/', $content, $fetchMatches);
        preg_match_all('/\baddEventListener\s*\(\s*[\'"`]([^\'"`]+)[\'"`]/', $content, $eventMatches);

        return [
            'functions' => $this->uniqueSorted(array_merge($functionMatches[1] ?? [], $arrowMatches[1] ?? [])),
            'variables' => $this->uniqueSorted($variableMatches[1] ?? []),
            'fetch_calls' => $this->uniqueSorted($fetchMatches[1] ?? []),
            'events' => $this->uniqueSorted($eventMatches[1] ?? []),
        ];
    }

    private function scanForms(string $content): array
    {
        if (preg_match_all('/<form\b([^>]*)>(.*?)<\/form>/is', $content, $formMatches, PREG_SET_ORDER) !== false && !empty($formMatches)) {
            $forms = [];
            foreach ($formMatches as $match) {
                $attributes = $match[1] ?? '';
                $body = $match[2] ?? '';
                preg_match('/\baction\s*=\s*[\'"]([^\'"]*)[\'"]/i', $attributes, $actionMatch);
                preg_match('/\bmethod\s*=\s*[\'"]([^\'"]*)[\'"]/i', $attributes, $methodMatch);
                preg_match('/\benctype\s*=\s*[\'"]([^\'"]*)[\'"]/i', $attributes, $enctypeMatch);
                preg_match_all('/\bname\s*=\s*[\'"]([^\'"]+)[\'"]/i', $body, $fieldMatches);
                $forms[] = [
                    'action' => $actionMatch[1] ?? '',
                    'method' => strtoupper($methodMatch[1] ?? 'GET'),
                    'enctype' => $enctypeMatch[1] ?? '',
                    'fields' => $this->uniqueSorted($fieldMatches[1] ?? []),
                ];
            }
            return $forms;
        }

        return [];
    }

    private function detectSqlKeywords(string $content): array
    {
        $keywords = [];
        foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'ALTER', 'DROP', 'TRUNCATE'] as $keyword) {
            if (preg_match('/\b' . $keyword . '\b/i', $content)) {
                $keywords[] = $keyword;
            }
        }
        return $keywords;
    }

    private function trimInventoryItem(array $item): array
    {
        foreach (['functions', 'methods', 'variables', 'includes', 'fetch_calls', 'events'] as $key) {
            if (isset($item[$key]) && is_array($item[$key]) && count($item[$key]) > 120) {
                $item[$key] = array_slice($item[$key], 0, 120);
                $item[$key . '_truncated'] = true;
            }
        }
        return $item;
    }

    private function uniqueSorted(array $items): array
    {
        $items = array_values(array_unique(array_filter(array_map('strval', $items), fn($item) => $item !== '')));
        sort($items, SORT_NATURAL | SORT_FLAG_CASE);
        return $items;
    }

    private function linuxCompatibility(array $files): array
    {
        $warnings = [];
        foreach ($files as $file) {
            $path = (string)$file['path'];
            if (!preg_match('/\.(php|js|css|html?)$/i', $path)) {
                continue;
            }
            $absolute = $this->root . '/' . $path;
            $content = is_readable($absolute) ? (string)file_get_contents($absolute) : '';
            if (preg_match('/[A-Za-z]:\\\\/', $content)) {
                $warnings[] = ['path' => $path, 'message' => 'Referência a caminho Windows detectada.'];
            }
            if (preg_match('/\b(powershell|cmd\.exe|schtasks)\b/i', $content)) {
                $warnings[] = ['path' => $path, 'message' => 'Comando específico de Windows detectado.'];
            }
        }

        return [
            'status' => empty($warnings) ? 'ok' : 'warning',
            'warnings' => array_slice($warnings, 0, 100),
        ];
    }

    private function isIgnoredPath(string $relative): bool
    {
        $relative = str_replace('\\', '/', trim($relative, '/'));
        if ($relative === 'includes/config/system_manifest.json') {
            return true;
        }
        foreach ($this->ignoredDirs as $dir => $_) {
            if ($relative === $dir || strpos($relative, $dir . '/') === 0) {
                return true;
            }
        }
        return false;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório: ' . $dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('Diretório sem permissão de escrita: ' . $dir);
        }
    }

    private function ensureWritableTarget(string $target, string $label): void
    {
        if (is_file($target)) {
            if (!is_writable($target)) {
                throw new RuntimeException('Arquivo sem permissão de escrita para ' . $label . ': ' . $target);
            }
            return;
        }

        $dir = dirname($target);
        if (!is_dir($dir)) {
            $this->ensureDir($dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('Diretório sem permissão de escrita para ' . $label . ': ' . $dir);
        }
    }

    private function pruneHistory(string $dir, int $keepLast): void
    {
        $files = glob($dir . '/system_manifest_*.json') ?: [];
        rsort($files);
        foreach (array_slice($files, max(1, $keepLast)) as $file) {
            @unlink($file);
        }
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if (strpos($path, $this->root . '/') === 0) {
            return substr($path, strlen($this->root) + 1);
        }
        return $path;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2, ',', '.') . ' KB';
        }
        return $bytes . ' B';
    }
}
