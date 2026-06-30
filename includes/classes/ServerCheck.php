<?php

class ServerCheck
{
    public static function run()
    {
        $root = realpath(__DIR__ . '/../..');
        $items = array();

        $paths = array(
            'includes/exports',
            'includes/exports/database_dumps',
            'includes/exports/database_schema',
            'includes/exports/project_archives',
            'includes/exports/update_packages',
            'includes/exports/version_manifest',
            'includes/logs',
            'backup/scheduled',
            'uploads',
        );

        foreach ($paths as $relative) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $exists = is_dir($path);
            $writable = $exists && is_writable($path);
            $items[] = self::item(
                $writable ? 'ok' : 'error',
                'Permissão',
                $relative,
                $writable ? 'Pasta existente e gravável.' : ($exists ? 'Pasta sem permissão de escrita.' : 'Pasta inexistente.'),
                $path
            );
        }

        $items = array_merge($items, self::checkProjectStructurePermissions($root));

        $extensions = array(
            'pdo_mysql' => 'Necessária para MySQL/MariaDB.',
            'fileinfo' => 'Necessária para validar upload e preview de PDF.',
            'openssl' => 'Necessária para SMTP TLS e criptografia.',
            'mbstring' => 'Recomendada para textos UTF-8.',
            'zip' => 'Recomendada para exportar o diretório completo do projeto em ZIP.',
            'curl' => 'Recomendada para integrações externas e testes de API.',
            'json' => 'Necessária para APIs internas e respostas AJAX.',
        );

        foreach ($extensions as $ext => $description) {
            $loaded = extension_loaded($ext);
            $detail = '';
            if ($ext === 'curl') {
                $curlVersion = $loaded && function_exists('curl_version') ? curl_version() : null;
                $detail = $loaded && is_array($curlVersion)
                    ? 'cURL ' . (isset($curlVersion['version']) ? $curlVersion['version'] : 'carregado') . ' | php.ini=' . (php_ini_loaded_file() ?: '-')
                    : 'php.ini=' . (php_ini_loaded_file() ?: '-');
            }
            $items[] = self::item(
                $loaded ? 'ok' : (in_array($ext, array('zip', 'curl', 'mbstring'), true) ? 'warning' : 'error'),
                'Extensão PHP',
                $ext,
                $loaded ? 'Extensão carregada.' : $description,
                $detail
            );
        }

        $archiveAvailable = class_exists('ZipArchive') || class_exists('PharData');
        $items[] = self::item(
            $archiveAvailable ? 'ok' : 'error',
            'Exportação',
            'Compactação do projeto',
            $archiveAvailable ? 'Disponível via ' . (class_exists('ZipArchive') ? 'ZipArchive (.zip).' : 'PharData (.tar.gz).') : 'Sem ZipArchive ou PharData para compactar o projeto.',
            class_exists('ZipArchive') ? 'zip' : (class_exists('PharData') ? 'tar.gz' : '')
        );

        $phpTz = date_default_timezone_get();
        $items[] = self::item('ok', 'Timezone', 'PHP', $phpTz . ' | ' . date('Y-m-d H:i:s'));

        $uploadsHtaccess = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '.htaccess';
        $items[] = self::item(
            is_file($uploadsHtaccess) ? 'ok' : 'warning',
            'Upload/PDF',
            'Proteção uploads',
            is_file($uploadsHtaccess) ? 'uploads/.htaccess encontrado.' : 'Verifique bloqueio de execução PHP em uploads.',
            $uploadsHtaccess
        );

        $items[] = self::item(
            class_exists('finfo') ? 'ok' : 'error',
            'Upload/PDF',
            'Detecção MIME',
            class_exists('finfo') ? 'finfo disponível.' : 'Extensão fileinfo indisponível.'
        );

        $emailConfig = $root . '/includes/config/email_config.php';
        $items[] = self::item(
            is_file($emailConfig) ? 'ok' : 'warning',
            'SMTP',
            'Configuração de e-mail',
            is_file($emailConfig) ? 'Arquivo email_config.php encontrado.' : 'Arquivo email_config.php não encontrado.',
            $emailConfig
        );

        $database = self::checkDatabase($root);
        $items = array_merge($items, $database);

        $items = array_merge($items, self::checkApiReadiness($root));
        $usageScan = self::scanProjectUsage($root);
        $items = array_merge($items, $usageScan['items']);
        $items = array_merge($items, self::scanExposedTechnicalFiles($root));
        $items = array_merge($items, self::scanExposedDiagnosticPhpFiles($root));
        $items = array_merge($items, self::checkStorage($root));
        $projectRisks = self::scanProjectRisks($root);

        $summary = array('ok' => 0, 'warning' => 0, 'error' => 0);
        foreach ($items as $item) {
            $status = isset($item['status']) ? $item['status'] : 'warning';
            if (!isset($summary[$status])) {
                $summary[$status] = 0;
            }
            $summary[$status]++;
        }

        return array(
            'success' => true,
            'generated_at' => date('Y-m-d H:i:s'),
            'project_root' => $root,
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'php_binary' => defined('PHP_BINARY') ? PHP_BINARY : '',
            'php_ini' => php_ini_loaded_file() ?: '',
            'os' => PHP_OS,
            'summary' => $summary,
            'items' => $items,
            'usage_scan' => $usageScan['summary'],
            'project_risks' => $projectRisks,
            'cron' => '* * * * * cd ' . $root . ' && /usr/bin/php includes/tasks/run_scheduled_tasks.php >> ' . $root . '/includes/logs/scheduled_tasks_cron.log 2>&1',
        );
    }

    private static function item($status, $group, $label, $message, $detail = '')
    {
        return array(
            'status' => $status,
            'group' => $group,
            'label' => $label,
            'message' => $message,
            'detail' => $detail,
        );
    }

    private static function checkProjectStructurePermissions($root)
    {
        $items = array();

        $directories = array(
            'includes/config' => true,
            'includes/exports' => true,
            'includes/exports/database_dumps' => true,
            'includes/exports/database_schema' => true,
            'includes/exports/project_archives' => true,
            'includes/exports/update_packages' => true,
            'includes/exports/version_manifest' => true,
            'includes/exports/system_updates' => true,
            'includes/exports/scheduled_reports' => true,
            'includes/logs' => true,
            'backup' => true,
            'backup/scheduled' => true,
            'uploads' => true,
            'uploads/chamados' => true,
            'uploads/usuarios' => true,
            'includes/api' => false,
            'includes/classes' => false,
            'includes/css' => false,
            'includes/js' => false,
        );

        foreach ($directories as $relative => $mustWrite) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $exists = is_dir($path);
            $readable = $exists && is_readable($path);
            $writable = $exists && is_writable($path);
            $ok = $exists && $readable && (!$mustWrite || $writable);
            $items[] = self::item(
                $ok ? 'ok' : ($exists ? 'warning' : 'error'),
                'Estrutura/permissões',
                $relative,
                !$exists
                    ? 'Diretório obrigatório não encontrado.'
                    : ($ok ? ($mustWrite ? 'Diretório existe, legível e gravável.' : 'Diretório existe e está legível.') : ($mustWrite ? 'Diretório existe, mas precisa estar legível e gravável.' : 'Diretório existe, mas não está legível.')),
                self::permissionDetail($path)
            );
        }

        $files = array(
            'includes/config/database.php' => array('read' => true, 'write' => false, 'required' => true),
            'includes/config/app_version.php' => array('read' => true, 'write' => false, 'required' => true),
            'includes/config/system_manifest.json' => array('read' => true, 'write' => true, 'required' => false),
            'uploads/.htaccess' => array('read' => true, 'write' => false, 'required' => false),
        );

        foreach ($files as $relative => $rule) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $exists = is_file($path);
            $required = !empty($rule['required']);
            $readOk = empty($rule['read']) || ($exists && is_readable($path));
            $writeOk = empty($rule['write']) || ($exists ? is_writable($path) : is_writable(dirname($path)));
            $ok = (!$required || $exists) && $readOk && $writeOk;

            $items[] = self::item(
                $ok ? 'ok' : ($required || !empty($rule['write']) ? 'error' : 'warning'),
                'Estrutura/permissões',
                $relative,
                self::filePermissionMessage($exists, $required, !empty($rule['read']), !empty($rule['write']), $readOk, $writeOk),
                self::permissionDetail($exists ? $path : dirname($path))
            );
        }

        return $items;
    }

    private static function filePermissionMessage($exists, $required, $needsRead, $needsWrite, $readOk, $writeOk)
    {
        if (!$exists && $required) {
            return 'Arquivo obrigatório não encontrado.';
        }
        if (!$exists && $needsWrite) {
            return $writeOk ? 'Arquivo ainda não existe, mas o diretório permite criação.' : 'Arquivo ainda não existe e o diretório não permite criação.';
        }
        if (!$exists) {
            return 'Arquivo opcional não encontrado.';
        }
        if (!$readOk && $needsRead) {
            return 'Arquivo existe, mas não está legível pelo PHP.';
        }
        if (!$writeOk && $needsWrite) {
            return 'Arquivo existe, mas não está gravável pelo PHP.';
        }
        return $needsWrite ? 'Arquivo existe, legível e gravável.' : 'Arquivo existe e está legível.';
    }

    private static function scanExposedTechnicalFiles($root)
    {
        $items = array();
        $sensitiveExtensions = array('sql', 'bak', 'backup', 'old', 'tmp', 'log', 'zip', 'tar', 'gz', 'rar', '7z');
        $allowedPrefixes = array(
            'includes/exports/',
            'includes/logs/',
            'includes/config/sql/',
            'backup/scheduled/',
            'database/',
            'docs/',
        );
        $ignoredPrefixes = array(
            '.git/',
            'node_modules/',
            'vendor/',
            'uploads/chamados/',
            'uploads/usuarios/',
        );

        $found = array();
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile()) {
                    continue;
                }
                $relative = self::relativePath($root, $file->getPathname());
                $normalized = str_replace('\\', '/', $relative);
                $lower = strtolower($normalized);

                $ignored = false;
                foreach ($ignoredPrefixes as $prefix) {
                    if (strpos($lower, strtolower($prefix)) === 0) {
                        $ignored = true;
                        break;
                    }
                }
                if ($ignored) {
                    continue;
                }

                $extension = strtolower($file->getExtension());
                if (!in_array($extension, $sensitiveExtensions, true)) {
                    continue;
                }

                $allowed = false;
                foreach ($allowedPrefixes as $prefix) {
                    if (strpos($lower, strtolower($prefix)) === 0) {
                        $allowed = true;
                        break;
                    }
                }

                if (!$allowed) {
                    $found[] = $normalized;
                }
            }
        } catch (Throwable $e) {
            return array(self::item('warning', 'Segurança', 'Arquivos técnicos expostos', 'Não foi possível varrer arquivos sensíveis.', $e->getMessage()));
        }

        sort($found);
        $limit = 12;
        $detail = $found ? implode(' | ', array_slice($found, 0, $limit)) : '';
        if (count($found) > $limit) {
            $detail .= ' | +' . (count($found) - $limit) . ' arquivo(s)';
        }

        $items[] = self::item(
            count($found) === 0 ? 'ok' : 'warning',
            'Segurança',
            'Arquivos técnicos expostos',
            count($found) === 0
                ? 'Nenhum arquivo técnico sensível fora das pastas esperadas.'
                : count($found) . ' arquivo(s) técnico(s) fora das pastas esperadas. Avalie mover, bloquear ou remover.',
            $detail
        );

        return $items;
    }

    private static function scanExposedDiagnosticPhpFiles($root)
    {
        $items = array();
        $ignoredPrefixes = array(
            '.git/',
            'backup/',
            'includes/exports/',
            'vendor/',
            'node_modules/',
        );

        $patterns = array(
            '/(^|\/)(test|teste|testar|debug|diagnostico|diagnostic)[^\/]*\.php$/i',
            '/(^|\/)verifica_senha\.php$/i',
            '/(^|\/)phpinfo\.php$/i',
        );
        $controlledDiagnostics = array(
            'includes/debug_console.php',
        );

        $found = array();
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile()) {
                    continue;
                }

                $relative = self::relativePath($root, $file->getPathname());
                $normalized = str_replace('\\', '/', $relative);
                $lower = strtolower($normalized);

                if (in_array($lower, $controlledDiagnostics, true)) {
                    continue;
                }

                $ignored = false;
                foreach ($ignoredPrefixes as $prefix) {
                    if (strpos($lower, strtolower($prefix)) === 0) {
                        $ignored = true;
                        break;
                    }
                }
                if ($ignored || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }

                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $normalized)) {
                        $found[] = $normalized;
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            return array(self::item('warning', 'Segurança', 'PHP de teste/diagnóstico', 'Não foi possível varrer arquivos PHP de teste.', $e->getMessage()));
        }

        sort($found);
        $limit = 16;
        $detail = $found ? implode(' | ', array_slice($found, 0, $limit)) : '';
        if (count($found) > $limit) {
            $detail .= ' | +' . (count($found) - $limit) . ' arquivo(s)';
        }

        $items[] = self::item(
            count($found) === 0 ? 'ok' : 'warning',
            'Segurança',
            'PHP de teste/diagnóstico',
            count($found) === 0
                ? 'Nenhum arquivo PHP de teste ou diagnóstico encontrado fora das pastas ignoradas.'
                : count($found) . ' arquivo(s) PHP de teste/diagnóstico encontrados. Restrinja a dev, mova ou remova antes de produção.',
            $detail
        );

        return $items;
    }

    private static function permissionDetail($path)
    {
        $parts = array('path=' . $path);
        if (file_exists($path)) {
            $perms = @fileperms($path);
            if ($perms !== false) {
                $parts[] = 'mode=' . substr(sprintf('%o', $perms), -4);
            }
            if (function_exists('posix_getpwuid')) {
                $owner = @posix_getpwuid(@fileowner($path));
                if (is_array($owner) && isset($owner['name'])) {
                    $parts[] = 'owner=' . $owner['name'];
                }
            }
            if (function_exists('posix_getgrgid')) {
                $group = @posix_getgrgid(@filegroup($path));
                if (is_array($group) && isset($group['name'])) {
                    $parts[] = 'group=' . $group['name'];
                }
            }
            $parts[] = 'readable=' . (is_readable($path) ? 'sim' : 'nao');
            $parts[] = 'writable=' . (is_writable($path) ? 'sim' : 'nao');
        } else {
            $parts[] = 'nao_encontrado';
        }
        return implode(' | ', $parts);
    }

    private static function checkDatabase($root)
    {
        if (!extension_loaded('pdo_mysql') || !defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
            return array(self::item('error', 'Banco', 'MySQL/MariaDB', 'pdo_mysql indisponível no PHP em execução.'));
        }

        try {
            require_once $root . '/includes/config/database.php';
            $db = new Database();
            $conn = $db->getConnection();

            if (!$conn) {
                return array(self::item('error', 'Banco', 'MySQL/MariaDB', 'Falha ao conectar.'));
            }

            $stmt = $conn->query("SELECT NOW() AS agora, @@session.time_zone AS session_tz, @@global.time_zone AS global_tz");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return array(
                self::item('ok', 'Banco', 'Conexão MySQL/MariaDB', 'Conectado com sucesso.'),
                self::item('ok', 'Timezone', 'MySQL/MariaDB', $row['agora'] . ' | session=' . $row['session_tz'] . ' | global=' . $row['global_tz'])
            );
        } catch (Exception $e) {
            return array(self::item('error', 'Banco', 'MySQL/MariaDB', $e->getMessage()));
        }
    }

    private static function checkApiReadiness($root)
    {
        $items = array();

        $apiFiles = array(
            'includes/api/admin/admin_server_check.php' => 'Check servidor',
            'includes/api/admin/admin_database_export.php' => 'Exportação SQL',
            'includes/api/admin/admin_database_diff.php' => 'Comparação de bancos',
            'includes/api/admin/admin_database_usage_inventory.php' => 'Inventário de uso do banco',
            'includes/api/admin/admin_database_schema_export.php' => 'Exportação de estrutura SQL',
            'includes/api/admin/admin_project_export.php' => 'Exportação do projeto',
            'includes/api/admin/admin_update_package_export.php' => 'Pacote oficial de atualização',
            'includes/api/admin/admin_system_manifest.php' => 'Extrato de versão',
            'includes/api/admin/admin_system_update.php' => 'Atualização de Sistema',
            'includes/api/chamados/visualizar_anexo.php' => 'Visualização de anexos',
            'chamados.php' => 'Listagem de chamados',
        );

        foreach ($apiFiles as $relative => $label) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $isEndpoint = strpos($relative, 'includes/api/') === 0;
            $items[] = self::item(
                is_file($path) && is_readable($path) ? 'ok' : 'error',
                $isEndpoint ? 'API' : 'Aplicação',
                $label,
                is_file($path) && is_readable($path)
                    ? ($isEndpoint ? 'Endpoint interno encontrado e legível.' : 'Tela interna encontrada e legível.')
                    : ($isEndpoint ? 'Endpoint interno ausente ou sem leitura.' : 'Tela interna ausente ou sem leitura.'),
                $relative
            );
        }

        $hasClient = extension_loaded('curl') || (bool)ini_get('allow_url_fopen');
        $items[] = self::item(
            $hasClient ? 'ok' : 'warning',
            'API',
            'Cliente HTTP',
            $hasClient ? 'Servidor possui curl ou allow_url_fopen para chamadas HTTP.' : 'Habilite curl ou allow_url_fopen para integrações externas.',
            extension_loaded('curl') ? 'curl' : ('allow_url_fopen=' . (ini_get('allow_url_fopen') ? 'On' : 'Off'))
        );

        $host = isset($_SERVER['HTTP_HOST']) ? trim((string)$_SERVER['HTTP_HOST']) : '';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $items[] = self::item(
            $host !== '' ? 'ok' : 'warning',
            'API',
            'URL base detectada',
            $host !== '' ? $scheme . '://' . $host . self::basePathFromRequest() : 'Não foi possível detectar HTTP_HOST nesta execução.',
            $host
        );

        return $items;
    }

    private static function scanProjectUsage($root)
    {
        $sourceFiles = self::findSourceFiles($root);
        $references = array();
        $missing = array();
        $unreadable = array();
        $checked = array();

        foreach ($sourceFiles as $source) {
            if (!is_readable($source)) {
                $unreadable[self::relativePath($root, $source)] = true;
                continue;
            }

            $content = @file_get_contents($source);
            if ($content === false) {
                $unreadable[self::relativePath($root, $source)] = true;
                continue;
            }

            $found = self::extractInternalReferences($content);
            foreach ($found as $reference) {
                $target = self::resolveReference($root, $source, $reference);
                if ($target === '') {
                    continue;
                }

                $relative = self::relativePath($root, $target);
                if ($relative === '' || isset($checked[$relative])) {
                    continue;
                }

                $checked[$relative] = true;
                $references[$relative] = true;

                if (!file_exists($target)) {
                    $missing[$relative] = $reference;
                } elseif (!is_readable($target)) {
                    $unreadable[$relative] = true;
                }
            }
        }

        ksort($references);
        ksort($missing);
        ksort($unreadable);

        $items = array();
        $problemCount = count($missing) + count($unreadable);
        $items[] = self::item(
            $problemCount === 0 ? 'ok' : 'warning',
            'Inventário dinâmico',
            'Arquivos usados pelo projeto',
            count($sourceFiles) . ' arquivos de código analisados, ' . count($references) . ' referências internas detectadas.',
            $problemCount === 0 ? 'Nenhuma referência interna ausente ou sem leitura.' : $problemCount . ' referência(s) exigem atenção.'
        );

        $limit = 80;
        $added = 0;
        foreach ($missing as $relative => $originalReference) {
            if ($added >= $limit) {
                break;
            }
            $items[] = self::item(
                'warning',
                'Inventário dinâmico',
                'Referência ausente',
                'Arquivo citado pelo código não foi encontrado.',
                $relative . ' | origem: ' . $originalReference
            );
            $added++;
        }

        foreach ($unreadable as $relative => $_) {
            if ($added >= $limit) {
                break;
            }
            $items[] = self::item(
                'error',
                'Inventário dinâmico',
                'Arquivo sem leitura',
                'Arquivo ou código usado pelo projeto existe, mas não está legível pelo PHP.',
                $relative
            );
            $added++;
        }

        if ($problemCount > $limit) {
            $items[] = self::item(
                'warning',
                'Inventário dinâmico',
                'Resultado parcial',
                'A lista foi limitada para preservar a leitura da tela.',
                'Exibindo ' . $limit . ' de ' . $problemCount . ' ocorrência(s).'
            );
        }

        return array(
            'items' => $items,
            'summary' => array(
                'source_files' => count($sourceFiles),
                'internal_references' => count($references),
                'missing_references' => count($missing),
                'unreadable_files' => count($unreadable),
                'generated_at' => date('Y-m-d H:i:s'),
            ),
        );
    }

    private static function findSourceFiles($root)
    {
        $files = array();
        $allowed = array('php' => true, 'js' => true, 'css' => true, 'html' => true, 'htm' => true);
        $ignoreDirs = array(
            'vendor' => true,
            'node_modules' => true,
            'uploads' => true,
            'backup' => true,
            'includes/backups' => true,
            'includes/exports' => true,
            'includes/logs' => true,
            'includes/phpmailer' => true,
            'includes/js/tinymce' => true,
        );

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $path = $file->getPathname();
            $relative = self::relativePath($root, $path);
            $normalized = str_replace('\\', '/', $relative);

            if (stripos(basename($normalized), 'copia') !== false || stripos(basename($normalized), 'copy') !== false) {
                continue;
            }

            foreach ($ignoreDirs as $dir => $_) {
                if ($normalized === $dir || strpos($normalized, $dir . '/') === 0) {
                    continue 2;
                }
            }

            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (isset($allowed[$ext])) {
                $files[] = $path;
            }
        }

        sort($files);
        return $files;
    }

    private static function extractInternalReferences($content)
    {
        $references = array();
        $patterns = array(
            '/\b(?:href|src|action)\s*=\s*["\']([^"\']+)["\']/i',
            '/\bfetch\s*\(\s*["\']([^"\']+)["\']/i',
            '/\burl\s*\(\s*["\']?([^"\')]+)["\']?\s*\)/i',
            '/\b(?:require|require_once|include|include_once)\s*(?:\(?\s*)["\']([^"\']+)["\']/i',
            '/["\']((?:\.\.\/|\.\/|\/)?(?:includes|base_conhecimento|uploads|assets|novo|backup)\/[^"\']+\.(?:php|json|js|css|png|jpg|jpeg|gif|svg|webp|pdf|ico|woff2?|ttf|eot))[^"\']*["\']/i',
        );

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $content, $matches)) {
                foreach ($matches[1] as $match) {
                    $match = self::normalizeReferenceCandidate($match);
                    if ($match !== '') {
                        $references[$match] = true;
                    }
                }
            }
        }

        return array_keys($references);
    }

    private static function normalizeReferenceCandidate($reference)
    {
        $reference = trim((string)$reference);
        if ($reference === '') {
            return '';
        }

        if (
            strpos($reference, '${') !== false ||
            strpos($reference, '`') !== false ||
            strpos($reference, '<') !== false ||
            strpos($reference, '>') !== false
        ) {
            return '';
        }

        $withoutQuery = preg_replace('/[?#].*$/', '', $reference);
        $withoutQuery = trim((string)$withoutQuery);
        if ($withoutQuery === '') {
            return '';
        }

        $hasPathSeparator = strpos($withoutQuery, '/') !== false || strpos($withoutQuery, '\\') !== false;
        $hasKnownExtension = (bool)preg_match('/\.(php|js|css|png|jpe?g|gif|svg|webp|pdf|ico|woff2?|ttf|eot|json|html?)$/i', $withoutQuery);

        if (!$hasPathSeparator && !$hasKnownExtension) {
            return '';
        }

        return $reference;
    }

    private static function resolveReference($root, $sourceFile, $reference)
    {
        $reference = trim((string)$reference);
        if ($reference === '' || self::isExternalReference($reference)) {
            return '';
        }

        $reference = preg_replace('/[?#].*$/', '', $reference);
        $reference = trim($reference);

        if (
            $reference === '' ||
            strpos($reference, '$') !== false ||
            strpos($reference, '<?') !== false ||
            strpos($reference, '{') !== false ||
            strpos($reference, '}') !== false ||
            strpos($reference, '*') !== false
        ) {
            return '';
        }

        $reference = str_replace('\\', '/', $reference);
        $projectFolder = basename(str_replace('\\', '/', $root));
        if (strpos($reference, '/' . $projectFolder . '/') === 0) {
            $reference = substr($reference, strlen('/' . $projectFolder . '/'));
        } elseif (strpos($reference, $projectFolder . '/') === 0) {
            $reference = substr($reference, strlen($projectFolder . '/'));
        }

        if (strpos($reference, '/') === 0) {
            return $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($reference, '/'));
        }

        $rootPrefixes = array('includes/', 'base_conhecimento/', 'uploads/', 'novo/', 'backup/');
        foreach ($rootPrefixes as $prefix) {
            if (strpos($reference, $prefix) === 0) {
                return $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
            }
        }

        $sourceExt = strtolower(pathinfo($sourceFile, PATHINFO_EXTENSION));
        if ($sourceExt === 'js' && preg_match('/\.(php|html?)$/i', $reference)) {
            return $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
        }

        $base = dirname($sourceFile);
        return self::normalizePath($base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference));
    }

    private static function isExternalReference($reference)
    {
        $lower = strtolower($reference);
        return $reference[0] === '#'
            || strpos($lower, 'http://') === 0
            || strpos($lower, 'https://') === 0
            || strpos($lower, '//') === 0
            || strpos($lower, 'mailto:') === 0
            || strpos($lower, 'tel:') === 0
            || strpos($lower, 'cid:') === 0
            || strpos($lower, 'data:') === 0
            || strpos($lower, 'javascript:') === 0;
    }

    private static function relativePath($root, $path)
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $path = str_replace('\\', '/', $path);
        if (strpos($path, $root . '/') === 0) {
            return substr($path, strlen($root) + 1);
        }
        return $path;
    }

    private static function scanProjectRisks($root)
    {
        $groups = array(
            self::buildRiskFileGroup(
                $root,
                'technical_files',
                'Arquivos técnicos expostos',
                'Dumps, backups e arquivos temporários fora das pastas controladas.',
                array('sql', 'bak', 'backup', 'old', 'tmp', 'log'),
                array('includes/exports/', 'includes/logs/', 'includes/sql/', 'includes/config/sql/', 'includes/quarantine/', 'logs/', 'backup/', 'backups/', 'database/', 'docs/')
            ),
            self::buildRiskFileGroup(
                $root,
                'archives',
                'Backups e compactados no webroot',
                'Pacotes e arquivos compactados que podem crescer demais ou expor versões antigas.',
                array('zip', 'tar', 'gz', 'rar', '7z'),
                array('includes/exports/', 'backup/', 'backups/', 'docs/')
            ),
            self::buildRiskDiagnosticGroup($root),
            self::buildRiskHtaccessGroup($root),
            self::buildRiskQuarantineGroup($root),
            self::buildRiskNginxRulesGroup($root),
            self::buildRiskProjectStructureInventoryGroup($root),
            self::buildRiskPermissionGroup($root),
        );

        $summary = array('ok' => 0, 'warning' => 0, 'error' => 0, 'total' => 0);
        foreach ($groups as $group) {
            $status = isset($group['status']) ? $group['status'] : 'warning';
            if (!isset($summary[$status])) {
                $summary[$status] = 0;
            }
            $summary[$status]++;
            $summary['total'] += (int)(isset($group['count']) ? $group['count'] : 0);
        }

        return array(
            'summary' => $summary,
            'groups' => $groups,
        );
    }

    private static function buildRiskFileGroup($root, $key, $title, $description, array $extensions, array $allowedPrefixes)
    {
        $ignoredPrefixes = array(
            '.git/',
            'node_modules/',
            'vendor/',
            'uploads/chamados/',
            'uploads/usuarios/',
        );

        $found = array();
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile()) {
                    continue;
                }

                $relative = self::relativePath($root, $file->getPathname());
                $normalized = str_replace('\\', '/', $relative);
                $lower = strtolower($normalized);

                if (self::pathStartsWithAny($lower, $ignoredPrefixes)) {
                    continue;
                }

                if (!in_array(strtolower($file->getExtension()), $extensions, true)) {
                    continue;
                }

                if (!self::pathStartsWithAny($lower, $allowedPrefixes)) {
                    $found[] = array(
                        'path' => $normalized,
                        'detail' => self::formatBytes((int)$file->getSize()),
                    );
                }
            }
        } catch (Throwable $e) {
            return self::riskGroup($key, 'warning', $title, 'Não foi possível varrer este grupo de risco.', array(array(
                'path' => 'varredura',
                'detail' => $e->getMessage(),
            )));
        }

        usort($found, function ($a, $b) {
            return strcmp($a['path'], $b['path']);
        });

        return self::riskGroup(
            $key,
            count($found) === 0 ? 'ok' : 'warning',
            $title,
            count($found) === 0 ? 'Nenhuma ocorrência fora das pastas esperadas.' : $description,
            $found
        );
    }

    private static function buildRiskDiagnosticGroup($root)
    {
        $ignoredPrefixes = array('.git/', 'backup/', 'backups/', 'includes/exports/', 'includes/quarantine/', 'vendor/', 'node_modules/');
        $patterns = array(
            '/(^|\/)(test|teste|testar|debug|diagnostico|diagnostic)[^\/]*\.php$/i',
            '/(^|\/)verifica_senha\.php$/i',
            '/(^|\/)phpinfo\.php$/i',
        );
        $controlledDiagnostics = array(
            'includes/debug_console.php',
        );
        $found = array();

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }

                $relative = str_replace('\\', '/', self::relativePath($root, $file->getPathname()));
                if (in_array(strtolower($relative), $controlledDiagnostics, true)) {
                    continue;
                }
                if (self::pathStartsWithAny(strtolower($relative), $ignoredPrefixes)) {
                    continue;
                }

                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $relative)) {
                        $found[] = array(
                            'path' => $relative,
                            'detail' => 'Arquivo PHP com nome de teste/diagnóstico.',
                        );
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            return self::riskGroup('diagnostic_php', 'warning', 'PHP de teste/diagnóstico', 'Não foi possível varrer arquivos PHP de teste.', array(array(
                'path' => 'varredura',
                'detail' => $e->getMessage(),
            )));
        }

        return self::riskGroup(
            'diagnostic_php',
            count($found) === 0 ? 'ok' : 'warning',
            'PHP de teste/diagnóstico',
            count($found) === 0 ? 'Nenhum arquivo PHP de teste encontrado fora das pastas ignoradas.' : 'Arquivos de teste devem ficar restritos a dev, removidos ou protegidos antes da produção.',
            $found
        );
    }

    private static function buildRiskHtaccessGroup($root)
    {
        $directories = array(
            'uploads' => 'Bloquear execução de PHP e listagem direta.',
            'includes/config' => 'Bloquear acesso web a configurações sensíveis.',
            'includes/logs' => 'Bloquear acesso web a logs.',
            'logs' => 'Bloquear acesso web a logs legados.',
            'includes/exports' => 'Bloquear listagem direta de exportações.',
            'includes/quarantine' => 'Bloquear acesso web aos arquivos técnicos isolados.',
            'backup' => 'Bloquear acesso web a backups.',
            'backups' => 'Bloquear acesso web a backups modulares.',
        );

        $missing = array();
        foreach ($directories as $relative => $description) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (is_dir($path) && !is_file($path . DIRECTORY_SEPARATOR . '.htaccess')) {
                $missing[] = array(
                    'path' => $relative . '/.htaccess',
                    'detail' => $description,
                );
            }
        }

        return self::riskGroup(
            'htaccess',
            count($missing) === 0 ? 'ok' : 'warning',
            'Diretórios sem .htaccess',
            count($missing) === 0 ? 'Diretórios sensíveis possuem proteção local.' : 'Inclua bloqueio direto nos diretórios indicados.',
            $missing
        );
    }

    private static function buildRiskQuarantineGroup($root)
    {
        $relative = 'includes/quarantine';
        $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $items = array();

        if (!is_dir($path)) {
            return self::riskGroup(
                'quarantine',
                'ok',
                'Quarentena existente',
                'Nenhuma quarentena técnica encontrada no projeto atual.',
                array()
            );
        }

        $protected = is_file($path . DIRECTORY_SEPARATOR . '.htaccess');
        $documented = false;
        $count = 0;
        $latestDir = '';

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile()) {
                    continue;
                }

                $normalized = str_replace('\\', '/', self::relativePath($root, $file->getPathname()));
                if (substr($normalized, -10) === '/.htaccess') {
                    continue;
                }

                if (strcasecmp($file->getFilename(), 'README.md') === 0) {
                    $documented = true;
                }

                $count++;
                $parent = str_replace('\\', '/', dirname($normalized));
                if ($parent !== $relative && strcmp($parent, $latestDir) > 0) {
                    $latestDir = $parent;
                }
            }
        } catch (Throwable $e) {
            $items[] = array(
                'path' => $relative,
                'detail' => 'Não foi possível contar a quarentena: ' . $e->getMessage(),
            );
        }

        $items[] = array(
            'path' => $relative,
            'detail' => $count . ' arquivo(s) técnico(s) isolado(s).' . ($latestDir !== '' ? ' Última pasta: ' . $latestDir . '.' : ''),
        );
        $items[] = array(
            'path' => $relative . '/.htaccess',
            'detail' => $protected ? 'Acesso direto bloqueado por .htaccess.' : 'Inclua bloqueio direto para a quarentena.',
        );
        $items[] = array(
            'path' => $relative . '/README.md',
            'detail' => $documented ? 'Quarentena documentada para revisão antes da produção.' : 'Documente o motivo e destino dos arquivos isolados.',
        );

        $status = 'ok';
        $description = 'Quarentena técnica controlada, protegida e documentada.';
        if (!$protected) {
            $status = 'error';
            $description = 'A quarentena existe, mas ainda precisa de proteção direta.';
        } elseif (!$documented) {
            $status = 'warning';
            $description = 'Há arquivos técnicos isolados em quarentena. Documente o destino antes de publicar em produção.';
        }

        return self::riskGroup(
            'quarantine',
            $status,
            'Quarentena existente',
            $description,
            $items
        );
    }

    private static function buildRiskNginxRulesGroup($root)
    {
        $relative = 'includes/config/nginx_security_rules_glpi.conf';
        $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $server = (string)($_SERVER['SERVER_SOFTWARE'] ?? '');
        $looksNginx = stripos($server, 'nginx') !== false;
        $exists = is_file($path);
        $items = array(
            array(
                'path' => $relative,
                'detail' => $exists ? 'Arquivo de referência encontrado.' : 'Arquivo de referência não encontrado.',
            ),
        );

        if ($looksNginx) {
            $items[] = array(
                'path' => 'servidor web',
                'detail' => 'Servidor aparenta ser Nginx. Inclua estas regras no vhost; .htaccess não é processado pelo Nginx.',
            );
        }

        return self::riskGroup(
            'nginx_rules',
            $exists ? ($looksNginx ? 'warning' : 'ok') : 'warning',
            'Regras Nginx disponíveis',
            $exists
                ? ($looksNginx
                    ? 'Arquivo de referência existe, mas o servidor aparenta Nginx; confirme se as regras foram incluídas no vhost.'
                    : 'Arquivo de referência para Linux/Nginx disponível; o servidor atual não aparenta exigir aplicação dessas regras.')
                : 'Crie o arquivo de referência para produção Nginx antes de publicar.',
            $items
        );
    }

    private static function buildRiskProjectStructureInventoryGroup($root)
    {
        $relative = 'docs/project_structure_permissions.json';
        $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

        if (!is_file($path)) {
            return self::riskGroup(
                'project_structure_inventory',
                'ok',
                'Inventário de estrutura local',
                'Nenhum inventário local histórico foi encontrado; os pacotes oficiais geram um novo inventário automaticamente.',
                array()
            );
        }

        $size = filesize($path) ?: 0;
        $updatedAt = filemtime($path) ? date('Y-m-d H:i:s', filemtime($path)) : '-';
        $mentionsHistoricalBackups = false;
        $sample = @file_get_contents($path, false, null, 0, 512 * 1024);
        if (is_string($sample) && preg_match('/backups\/|includes\/exports\/|temp\/modular_update_/i', $sample)) {
            $mentionsHistoricalBackups = true;
        }

        return self::riskGroup(
            'project_structure_inventory',
            $mentionsHistoricalBackups ? 'warning' : 'ok',
            'Inventário de estrutura local',
            $mentionsHistoricalBackups
                ? 'O inventário local cita caminhos históricos. Regenere pelo exportador oficial ou remova antes da produção.'
                : 'Inventário local encontrado sem indício rápido de caminho histórico.',
            array(
                array(
                    'path' => $relative,
                    'detail' => self::formatBytes((int)$size) . ' | atualizado em ' . $updatedAt,
                ),
                array(
                    'path' => 'pacote oficial',
                    'detail' => 'O ProjectArchiveExporter gera docs/project_structure_permissions.json novo dentro de cada pacote exportado.',
                ),
            )
        );
    }

    private static function buildRiskPermissionGroup($root)
    {
        $rules = array(
            'includes/exports' => true,
            'includes/logs' => true,
            'backup/scheduled' => true,
            'uploads' => true,
            'includes/api' => false,
            'includes/classes' => false,
            'includes/js' => false,
            'includes/css' => false,
        );

        $problems = array();
        foreach ($rules as $relative => $mustWrite) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (!is_dir($path)) {
                $problems[] = array('path' => $relative, 'detail' => 'Diretório não encontrado.');
                continue;
            }

            if ($mustWrite && !is_writable($path)) {
                $problems[] = array('path' => $relative, 'detail' => 'Precisa estar gravável pelo PHP.');
            }

            if (!$mustWrite && PHP_OS_FAMILY !== 'Windows' && is_writable($path)) {
                $problems[] = array('path' => $relative, 'detail' => 'Em produção Linux, evite permissão de escrita para o PHP.');
            }
        }

        return self::riskGroup(
            'permissions',
            count($problems) === 0 ? 'ok' : 'warning',
            'Permissões essenciais',
            count($problems) === 0 ? 'Permissões principais coerentes com o uso esperado.' : 'Revise escrita obrigatória e escrita desnecessária em código.',
            $problems
        );
    }

    private static function riskGroup($key, $status, $title, $description, array $items)
    {
        $limit = 30;
        return array(
            'key' => $key,
            'status' => $status,
            'title' => $title,
            'description' => $description,
            'count' => count($items),
            'items' => array_slice($items, 0, $limit),
            'truncated' => count($items) > $limit,
        );
    }

    private static function pathStartsWithAny($path, array $prefixes)
    {
        $path = strtolower(str_replace('\\', '/', $path));
        foreach ($prefixes as $prefix) {
            if (strpos($path, strtolower($prefix)) === 0) {
                return true;
            }
        }
        return false;
    }

    private static function formatBytes($bytes)
    {
        $bytes = max(0, (int)$bytes);
        $units = array('B', 'KB', 'MB', 'GB');
        $index = 0;
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }
        return number_format($bytes, $index === 0 ? 0 : 1, ',', '.') . ' ' . $units[$index];
    }

    private static function normalizePath($path)
    {
        $path = str_replace('\\', '/', $path);
        $prefix = '';
        if (preg_match('/^[A-Za-z]:\//', $path, $match)) {
            $prefix = $match[0];
            $path = substr($path, strlen($prefix));
        } elseif (strpos($path, '/') === 0) {
            $prefix = '/';
            $path = ltrim($path, '/');
        }

        $parts = array();
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return $prefix . implode(DIRECTORY_SEPARATOR, $parts);
    }

    private static function checkStorage($root)
    {
        $free = @disk_free_space($root);
        if ($free === false) {
            return array(self::item('warning', 'Armazenamento', 'Espaço livre', 'Não foi possível consultar o espaço livre em disco.'));
        }

        $gb = $free / 1024 / 1024 / 1024;
        $status = $gb >= 2 ? 'ok' : ($gb >= 0.5 ? 'warning' : 'error');

        return array(self::item(
            $status,
            'Armazenamento',
            'Espaço livre',
            number_format($gb, 2, ',', '.') . ' GB disponíveis para exportações, uploads e backups.',
            $root
        ));
    }

    private static function basePathFromRequest()
    {
        $script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '';
        $pos = strpos($script, '/includes/api/');
        if ($pos === false) {
            return '';
        }
        return substr($script, 0, $pos);
    }
}
