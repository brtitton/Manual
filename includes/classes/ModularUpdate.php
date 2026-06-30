<?php
/**
 * Sistema de Atualização Modular Completo
 * Detecta mudanças, permite seleção de módulos, backup e rollback
 */

class ModularUpdate {
    private $db;
    private $backupDir;
    private $backupDirCandidates;
    private $logFile;
    private $projectRoot;
    private $diagnostics = [];

    // Mapeamento de diretórios/arquivos para módulos
    private $moduleMap = [
        'session' => [
            'includes/api/session/'
        ],
        'auth' => [
            'includes/api/auth/',
            'includes/classes/Auth.php',
            'includes/security.php'
        ],
        'email' => [
            'includes/api/email/',
            'includes/classes/EmailSender.php',
            'includes/config/email_config.php'
        ],
        'notificacoes' => [
            'includes/api/notificacoes/',
            'notify.php'
        ],
        'usuarios' => [
            'includes/api/usuarios/',
            'users.php',
            'profile.php'
        ],
        'tipos_chamado' => [
            'includes/api/tipos_chamado/'
        ],
        'formularios' => [
            'includes/api/formularios/'
        ],
        'chamados' => [
            'includes/api/chamados/',
            'chamados.php',
            'openticket.php'
        ],
        'admin' => [
            'includes/api/admin/',
            'admin.php',
            'includes/classes/ServerCheck.php',
            'includes/classes/SystemManifest.php',
            'includes/classes/SystemUpdateAnalyzer.php'
        ],
        'n8n' => [
            'includes/api/n8n/'
        ],
        'base_conhecimento' => [
            'includes/api/kb/',
            'includes/classes/KnowledgeBase.php',
            'kb.php',
            'kb_v2.php',
            'kb_analytics.php'
        ],
        'analytics' => [
            'analytic.php',
            'includes/classes/Analytics.php'
        ],
        'frontend' => [
            'includes/css/',
            'includes/js/',
            'includes/webfonts/',
            'includes/logos/',
            'home.php',
            'Index.php'
        ],
        'system' => [
            'includes/classes/ModularUpdate.php',
            'includes/classes/Permissions.php',
            'includes/classes/Database.php',
            'includes/config/',
            'system_modular_update.php',
            'export_project.php'
        ]
    ];

    public function __construct($db = null) {
        $this->db = $db;
        $this->projectRoot = realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2);
        $this->backupDirCandidates = [
            $this->projectRoot . '/backups/modular',
            $this->projectRoot . '/includes/exports/modular_backups',
        ];
        $this->backupDir = $this->backupDirCandidates[0] . '/';
        $this->logFile = $this->projectRoot . '/includes/logs/modular_update.log';

        try {
            $this->ensureWritableDirectory(dirname($this->logFile), 'MODULAR_LOG_DIR');
        } catch (Throwable $e) {
            error_log('[ModularUpdate] Falha ao preparar log local: ' . $e->getMessage());
        }
    }

    /**
     * Extrai pacote oficial de atualização (.zip)
     * Retorna o caminho do diretório extraído contendo os arquivos do projeto
     */
    public function extractUpdatePackage($zipFile) {
        if (!class_exists('ZipArchive')) {
            throw new Exception('Extensão ZIP do PHP não está disponível');
        }

        if (!file_exists($zipFile)) {
            throw new Exception('Arquivo do pacote não encontrado');
        }

        // Criar diretório temporário para extração
        $tempDir = __DIR__ . '/../../temp/modular_update_' . date('YmdHis') . '_' . substr(md5($zipFile), 0, 8);
        if (!mkdir($tempDir, 0755, true)) {
            throw new Exception('Não foi possível criar diretório temporário');
        }

        // Extrair ZIP
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new Exception('Não foi possível abrir o pacote ZIP');
        }

        if (!$zip->extractTo($tempDir)) {
            $zip->close();
            throw new Exception('Erro ao extrair o pacote');
        }
        $zip->close();

        $this->log("Pacote extraído em: $tempDir");

        // Validar estrutura do pacote
        $packageManifest = $tempDir . '/manifest/package_manifest.json';
        if (!file_exists($packageManifest)) {
            throw new Exception('Pacote inválido: manifest/package_manifest.json não encontrado');
        }

        $manifest = json_decode(file_get_contents($packageManifest), true);
        if (!$manifest || $manifest['package_type'] !== 'glpi_official_update_package') {
            throw new Exception('Pacote inválido: tipo de pacote não reconhecido');
        }

        // Extrair o arquivo do projeto (project/*.zip)
        $projectArchivePath = $tempDir . '/' . $manifest['contents']['project_archive'];
        if (!file_exists($projectArchivePath)) {
            throw new Exception('Arquivo do projeto não encontrado no pacote');
        }

        $projectDir = $tempDir . '/extracted_project';
        if (!mkdir($projectDir, 0755, true)) {
            throw new Exception('Não foi possível criar diretório para o projeto');
        }

        $projectZip = new ZipArchive();
        if ($projectZip->open($projectArchivePath) !== true) {
            throw new Exception('Não foi possível abrir o arquivo do projeto');
        }

        if (!$projectZip->extractTo($projectDir)) {
            $projectZip->close();
            throw new Exception('Erro ao extrair arquivos do projeto');
        }
        $projectZip->close();

        $this->log("Projeto extraído em: $projectDir");

        // Retornar informações do pacote
        return [
            'temp_dir' => $tempDir,
            'project_dir' => $projectDir,
            'manifest' => $manifest,
            'package_manifest_path' => $packageManifest
        ];
    }

    /**
     * Limpar diretórios temporários após uso
     */
    public function cleanupTempDir($tempDir) {
        if (!is_dir($tempDir)) {
            return;
        }

        $this->removeDirectory($tempDir);
        $this->log("Diretório temporário removido: $tempDir");
    }

    /**
     * Remover diretório recursivamente
     */
    private function removeDirectory($dir) {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($dir);
    }

    /**
     * Detectar arquivos modificados entre versões
     */
    public function detectChanges($oldPath, $newPath) {
        $changes = [];

        // Listar todos os arquivos recursivamente
        $oldFiles = $this->scanDirectory($oldPath);
        $newFiles = $this->scanDirectory($newPath);

        // Arquivos novos ou modificados
        foreach ($newFiles as $file => $hash) {
            if (!isset($oldFiles[$file])) {
                $module = $this->getFileModule($file);
                $changes[$file] = [
                    'status' => 'new',
                    'module' => $module,
                    'hash_new' => $hash
                ];
            } elseif ($oldFiles[$file] !== $hash) {
                $module = $this->getFileModule($file);
                $changes[$file] = [
                    'status' => 'modified',
                    'module' => $module,
                    'hash_old' => $oldFiles[$file],
                    'hash_new' => $hash
                ];
            }
        }

        // Arquivos deletados
        foreach ($oldFiles as $file => $hash) {
            if (!isset($newFiles[$file])) {
                $module = $this->getFileModule($file);
                $changes[$file] = [
                    'status' => 'deleted',
                    'module' => $module,
                    'hash_old' => $hash
                ];
            }
        }

        $this->log("Detectadas " . count($changes) . " mudanças entre versões");

        // Debug: logar distribuição de módulos
        $moduleCount = [];
        foreach ($changes as $change) {
            $mod = $change['module'];
            $moduleCount[$mod] = ($moduleCount[$mod] ?? 0) + 1;
        }
        $this->log("Distribuição por módulos: " . json_encode($moduleCount));

        return $changes;
    }

    /**
     * Agrupar mudanças por módulo
     */
    public function groupChangesByModule($changes) {
        $modules = [];

        foreach ($changes as $file => $data) {
            $module = $data['module'];

            if (!isset($modules[$module])) {
                $modules[$module] = [
                    'name' => $module,
                    'description' => $this->getModuleDescription($module),
                    'icon' => $this->getModuleIcon($module),
                    'files' => [],
                    'stats' => ['new' => 0, 'modified' => 0, 'deleted' => 0],
                    'total' => 0
                ];
            }

            $modules[$module]['files'][] = [
                'path' => $file,
                'status' => $data['status'],
                'hash_old' => $data['hash_old'] ?? null,
                'hash_new' => $data['hash_new'] ?? null
            ];

            $modules[$module]['stats'][$data['status']]++;
            $modules[$module]['total']++;
        }

        // Ordenar por total de mudanças (desc)
        uasort($modules, function($a, $b) {
            return $b['total'] - $a['total'];
        });

        return $modules;
    }

    /**
     * Criar backup antes de aplicar atualização
     */
    public function createBackup($modules, $baseDir) {
        $this->backupDir = rtrim($this->selectBackupDirectory(), '/\\') . '/';
        $backupId = date('YmdHis') . '_' . substr(md5(json_encode($modules)), 0, 8);
        $backupPath = $this->backupDir . $backupId;

        $this->ensureWritableDirectory($backupPath, 'MODULAR_BACKUP_CREATE');

        $backedFiles = 0;
        $trackedFiles = [];

        foreach ($modules as $module) {
            foreach ($module['files'] as $fileData) {
                $trackedFiles[] = [
                    'path' => $fileData['path'],
                    'status' => $fileData['status'] ?? 'modified',
                    'module' => $module['name'] ?? null
                ];

                $sourceFile = $baseDir . '/' . $fileData['path'];

                if (!file_exists($sourceFile)) {
                    continue;
                }

                $backupFile = $backupPath . '/' . $fileData['path'];
                $backupFileDir = dirname($backupFile);

                if (!is_dir($backupFileDir)) {
                    $this->ensureWritableDirectory($backupFileDir, 'MODULAR_BACKUP_SUBDIR');
                }

                if (copy($sourceFile, $backupFile)) {
                    $backedFiles++;
                } else {
                    $this->log('Falha ao copiar arquivo para backup: ' . $fileData['path']);
                }
            }
        }

        // Salvar metadados do backup
        $metadata = [
            'backup_id' => $backupId,
            'timestamp' => date('Y-m-d H:i:s'),
            'modules' => array_column($modules, 'name'),
            'files_count' => $backedFiles,
            'tracked_files_count' => count($trackedFiles),
            'files' => $trackedFiles
        ];

        $metadataSaved = file_put_contents(
            $backupPath . '/metadata.json',
            json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        if ($metadataSaved === false) {
            throw new RuntimeException('Backup criado, mas não foi possível gravar metadata.json. Código ' . $this->newDiagnosticCode('MODULAR_BACKUP_METADATA'));
        }

        $this->log("Backup criado: $backupId ($backedFiles arquivos)");
        $this->saveBackupHistory($backupId, $metadata);

        return $backupId;
    }

    /**
     * Aplicar atualização de módulos selecionados
     */
    public function preflightModuleUpdate($sourcePath, $targetPath, $selectedModules, $changes) {
        $sourcePath = rtrim(str_replace('\\', '/', (string)$sourcePath), '/');
        $targetPath = rtrim(str_replace('\\', '/', (string)$targetPath), '/');
        $selectedModules = is_array($selectedModules) ? $selectedModules : [];

        $report = [
            'ok' => true,
            'generated_at' => date('Y-m-d H:i:s'),
            'environment' => $this->runtimeDiagnostic(),
            'summary' => [
                'checked' => 0,
                'blocking' => 0,
                'warnings' => 0,
                'modules' => array_values($selectedModules),
            ],
            'checks' => [],
            'blocking' => [],
            'warnings' => [],
            'suggested_commands' => [],
        ];

        $this->addPreflightCheck($report, $this->checkDirectoryWrite($targetPath, 'Projeto ativo', true));
        $this->addPreflightCheck($report, $this->checkDirectoryWrite($this->projectRoot . '/includes/logs', 'Logs da atualização', true));
        $this->addPreflightCheck($report, $this->checkDirectoryWrite($this->projectRoot . '/temp', 'Diretório temporário', true));

        $backupCandidates = [];
        foreach ($this->backupDirCandidates as $candidate) {
            $backupCandidates[] = $this->checkDirectoryWrite($candidate, 'Destino de backup', true);
        }
        $backupOk = count(array_filter($backupCandidates, fn($check) => ($check['status'] ?? '') === 'ok')) > 0;
        foreach ($backupCandidates as $check) {
            $check['severity'] = $backupOk ? 'warning' : 'blocking';
            $this->addPreflightCheck($report, $check);
        }

        foreach ($changes as $file => $data) {
            if (!in_array($data['module'] ?? '', $selectedModules, true)) {
                continue;
            }

            $relative = str_replace('\\', '/', ltrim((string)$file, '/'));
            if ($relative === '' || strpos($relative, '..') !== false) {
                $this->addPreflightCheck($report, [
                    'status' => 'fail',
                    'severity' => 'blocking',
                    'operation' => 'validar caminho',
                    'path' => $relative,
                    'message' => 'Caminho inválido no pacote de atualização.',
                ]);
                continue;
            }

            $sourceFile = $sourcePath . '/' . $relative;
            $targetFile = $targetPath . '/' . $relative;
            if (($data['status'] ?? '') === 'deleted') {
                $this->addPreflightCheck($report, $this->checkFileDelete($targetFile, $relative));
                continue;
            }

            if (!is_file($sourceFile) || !is_readable($sourceFile)) {
                $this->addPreflightCheck($report, [
                    'status' => 'fail',
                    'severity' => 'blocking',
                    'operation' => 'ler arquivo do pacote',
                    'path' => $relative,
                    'message' => 'Arquivo do pacote não foi encontrado ou não pode ser lido.',
                ]);
                continue;
            }

            $this->addPreflightCheck($report, $this->checkFileWrite($targetFile, $relative));
        }

        $report['summary']['blocking'] = count($report['blocking']);
        $report['summary']['warnings'] = count($report['warnings']);
        $report['ok'] = $report['summary']['blocking'] === 0;
        $report['suggested_commands'] = $this->buildPermissionCommands($targetPath, $report);

        return $report;
    }

    public function applyModuleUpdate($sourcePath, $targetPath, $selectedModules, $changes) {
        $results = [
            'success' => [],
            'errors' => [],
            'stats' => ['copied' => 0, 'deleted' => 0, 'errors' => 0]
        ];

        foreach ($changes as $file => $data) {
            if (!in_array($data['module'], $selectedModules)) {
                continue;
            }

            $sourceFile = $sourcePath . '/' . $file;
            $targetFile = $targetPath . '/' . $file;

            try {
                if ($data['status'] === 'deleted') {
                    if (file_exists($targetFile)) {
                        unlink($targetFile);
                        $results['success'][] = "Deletado: $file";
                        $results['stats']['deleted']++;
                    }
                } else {
                    // new ou modified
                    $targetDir = dirname($targetFile);
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }

                    if (copy($sourceFile, $targetFile)) {
                        $results['success'][] = "Copiado: $file";
                        $results['stats']['copied']++;
                    } else {
                        throw new Exception("Falha ao copiar arquivo");
                    }
                }
            } catch (Exception $e) {
                $results['errors'][] = "Erro em $file: " . $e->getMessage();
                $results['stats']['errors']++;
                $this->log("ERRO ao processar $file: " . $e->getMessage());
            }
        }

        $this->log("Atualização aplicada: {$results['stats']['copied']} copiados, {$results['stats']['deleted']} deletados, {$results['stats']['errors']} erros");

        return $results;
    }

    /**
     * Fazer rollback de um backup específico
     */
    public function rollback($backupId, $targetPath) {
        $backupPath = $this->findBackupPath($backupId);

        if ($backupPath === null || !is_dir($backupPath)) {
            throw new Exception("Backup não encontrado: $backupId");
        }

        $metadataFile = $backupPath . '/metadata.json';
        if (!file_exists($metadataFile)) {
            throw new Exception("Metadata do backup não encontrado");
        }

        $metadata = json_decode(file_get_contents($metadataFile), true);

        $results = [
            'restored' => 0,
            'removed_new' => 0,
            'errors' => 0
        ];

        if (!empty($metadata['files']) && is_array($metadata['files'])) {
            foreach ($metadata['files'] as $fileData) {
                $relativePath = str_replace('\\', '/', $fileData['path'] ?? '');
                if ($relativePath === '' || strpos($relativePath, '..') !== false) {
                    $results['errors']++;
                    continue;
                }

                $targetFile = $targetPath . '/' . $relativePath;
                $backupFile = $backupPath . '/' . $relativePath;
                $status = $fileData['status'] ?? 'modified';

                if ($status === 'new') {
                    if (is_file($targetFile) && unlink($targetFile)) {
                        $results['removed_new']++;
                    }
                    continue;
                }

                if (!is_file($backupFile)) {
                    $results['errors']++;
                    continue;
                }

                $targetDir = dirname($targetFile);

                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }

                if (copy($backupFile, $targetFile)) {
                    $results['restored']++;
                } else {
                    $results['errors']++;
                }
            }
        } else {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($backupPath, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isFile() && $item->getFilename() !== 'metadata.json') {
                    $relativePath = str_replace($backupPath . DIRECTORY_SEPARATOR, '', $item->getPathname());
                    $relativePath = str_replace('\\', '/', $relativePath);

                    $targetFile = $targetPath . '/' . $relativePath;
                    $targetDir = dirname($targetFile);

                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }

                    if (copy($item->getPathname(), $targetFile)) {
                        $results['restored']++;
                    } else {
                        $results['errors']++;
                    }
                }
            }
        }

        $this->log("Rollback executado: backup $backupId, {$results['restored']} arquivos restaurados, {$results['removed_new']} novos removidos");

        return $results;
    }

    /**
     * Listar backups disponíveis
     */
    public function listBackups() {
        $backups = [];

        foreach ($this->backupDirCandidates as $candidateDir) {
            $candidateDir = rtrim($candidateDir, '/\\') . '/';
            if (!is_dir($candidateDir)) {
                continue;
            }

            $dirs = scandir($candidateDir);

            foreach ($dirs as $dir) {
                if ($dir === '.' || $dir === '..') {
                    continue;
                }

                $metadataFile = $candidateDir . $dir . '/metadata.json';

                if (file_exists($metadataFile)) {
                    $metadata = json_decode(file_get_contents($metadataFile), true);
                    if (!is_array($metadata)) {
                        continue;
                    }
                    $metadata['size'] = $this->getDirectorySize($candidateDir . $dir);
                    $metadata['storage'] = $this->relativeProjectPath($candidateDir . $dir);
                    $backups[] = $metadata;
                }
            }
        }

        // Ordenar por timestamp desc
        usort($backups, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });

        return $backups;
    }

    /**
     * Determinar módulo de um arquivo
     */
    private function getFileModule($filePath) {
        // Normalizar separadores de caminho
        $filePath = str_replace('\\', '/', $filePath);
        $filePath = ltrim($filePath, './');

        foreach ($this->moduleMap as $module => $patterns) {
            foreach ($patterns as $pattern) {
                // Normalizar pattern
                $pattern = str_replace('\\', '/', $pattern);
                $pattern = ltrim($pattern, './');

                // Se o pattern termina com /, é um diretório
                if (substr($pattern, -1) === '/') {
                    // Verificar se o arquivo está dentro deste diretório
                    if (strpos($filePath, $pattern) === 0) {
                        return $module;
                    }
                } else {
                    // É um arquivo específico
                    // Verificar se o caminho contém exatamente este arquivo
                    if ($filePath === $pattern || substr($filePath, -strlen($pattern)) === $pattern) {
                        return $module;
                    }
                }
            }
        }

        return 'outros';
    }

    /**
     * Escanear diretório recursivamente e gerar hashes
     */
    private function scanDirectory($path) {
        $files = [];

        if (!is_dir($path)) {
            return $files;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relativePath = str_replace($path . DIRECTORY_SEPARATOR, '', $file->getPathname());
                $relativePath = str_replace('\\', '/', $relativePath);

                if ($this->shouldIgnoreFile($relativePath)) {
                    continue;
                }

                $files[$relativePath] = md5_file($file->getPathname());
            }
        }

        return $files;
    }

    /**
     * Verificar se arquivo deve ser ignorado
     */
    private function shouldIgnoreFile($filePath) {
        $ignorePatterns = [
            'includes/exports/',
            'includes/logos/',
            'includes/backups/',
            'includes/logs/',
            'uploads/',
            '.git/',
            'node_modules/',
            '.env',
            'email_config.php',
            '.log',
            'metadata.json'
        ];

        foreach ($ignorePatterns as $pattern) {
            if (strpos($filePath, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calcular tamanho de diretório
     */
    private function getDirectorySize($path) {
        $size = 0;

        if (!is_dir($path)) {
            return 0;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }

    /**
     * Formatar tamanho de arquivo
     */
    public function formatFileSize($bytes) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }

    /**
     * Salvar histórico de backup no banco
     */
    private function saveBackupHistory($backupId, $metadata) {
        if (!$this->db) {
            return;
        }

        try {
            $query = "INSERT INTO system_backup_history (backup_id, created_at, modules, files_count)
                      VALUES (:backup_id, :created_at, :modules, :files_count)";

            $stmt = $this->db->prepare($query);
            $stmt->execute([
                'backup_id' => $backupId,
                'created_at' => $metadata['timestamp'],
                'modules' => json_encode($metadata['modules']),
                'files_count' => $metadata['files_count']
            ]);
        } catch (Exception $e) {
            $this->log("Erro ao salvar histórico no banco: " . $e->getMessage());
        }
    }

    public function getDiagnostics(): array {
        return $this->diagnostics;
    }

    private function addPreflightCheck(array &$report, array $check): void {
        $check['status'] = $check['status'] ?? 'fail';
        $check['severity'] = $check['severity'] ?? ($check['status'] === 'ok' ? 'info' : 'blocking');
        $report['checks'][] = $check;
        $report['summary']['checked']++;

        if ($check['status'] !== 'ok') {
            if ($check['severity'] === 'blocking') {
                $report['blocking'][] = $check;
            } else {
                $report['warnings'][] = $check;
            }
        }
    }

    private function runtimeDiagnostic(): array {
        $posixUser = null;
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $info = @posix_getpwuid(@posix_geteuid());
            if (is_array($info) && !empty($info['name'])) {
                $posixUser = $info['name'];
            }
        }

        return [
            'os_family' => PHP_OS_FAMILY,
            'php_sapi' => PHP_SAPI,
            'php_user' => function_exists('get_current_user') ? get_current_user() : '',
            'posix_user' => $posixUser,
            'project_root' => $this->relativeProjectPath($this->projectRoot),
        ];
    }

    private function checkDirectoryWrite(string $path, string $label, bool $allowCreate): array {
        $path = str_replace('\\', '/', rtrim($path, '/'));
        $exists = is_dir($path);
        $parent = $exists ? $path : $this->nearestExistingParent($path);
        $relative = $this->relativeProjectPath($path);

        if (!$exists && !$allowCreate) {
            return [
                'status' => 'fail',
                'severity' => 'blocking',
                'operation' => 'validar diretório',
                'label' => $label,
                'path' => $relative,
                'message' => 'Diretório não existe.',
                'details' => $this->directoryDiagnostic($path),
            ];
        }

        if (!$exists && (!$parent || !is_writable($parent))) {
            return [
                'status' => 'fail',
                'severity' => 'blocking',
                'operation' => 'criar diretório',
                'label' => $label,
                'path' => $relative,
                'message' => 'Diretório não existe e o diretório pai não permite criação.',
                'details' => $this->directoryDiagnostic($path),
            ];
        }

        if ($exists && !is_writable($path)) {
            return [
                'status' => 'fail',
                'severity' => 'blocking',
                'operation' => 'gravar diretório',
                'label' => $label,
                'path' => $relative,
                'message' => 'Diretório existe, mas não permite escrita pelo PHP.',
                'details' => $this->directoryDiagnostic($path),
            ];
        }

        $testDir = $exists ? $path : $parent;
        $probe = $testDir . '/.glpi_preflight_' . date('YmdHis') . '_' . substr(md5((string)microtime(true)), 0, 8) . '.tmp';
        $writeOk = @file_put_contents($probe, 'glpi-preflight') !== false;
        $deleteOk = false;
        if ($writeOk) {
            $deleteOk = @unlink($probe);
        }

        if (!$writeOk || !$deleteOk) {
            return [
                'status' => 'fail',
                'severity' => 'blocking',
                'operation' => 'testar escrita temporária',
                'label' => $label,
                'path' => $relative,
                'message' => !$writeOk ? 'PHP não conseguiu gravar arquivo temporário.' : 'PHP gravou, mas não conseguiu remover o arquivo temporário.',
                'details' => $this->directoryDiagnostic($path),
            ];
        }

        return [
            'status' => 'ok',
            'severity' => 'info',
            'operation' => $exists ? 'gravar diretório' : 'criar diretório',
            'label' => $label,
            'path' => $relative,
            'message' => $exists ? 'Diretório permite escrita.' : 'Diretório pai permite criar novos diretórios.',
            'details' => $this->directoryDiagnostic($path),
        ];
    }

    private function checkFileWrite(string $targetFile, string $relative): array {
        $targetFile = str_replace('\\', '/', $targetFile);
        $targetDir = dirname($targetFile);

        if (is_file($targetFile) && !is_writable($targetFile)) {
            return [
                'status' => 'fail',
                'severity' => 'blocking',
                'operation' => 'substituir arquivo',
                'path' => $relative,
                'message' => 'Arquivo existente não permite escrita/substituição.',
                'details' => $this->fileDiagnostic($targetFile),
            ];
        }

        $dirCheck = $this->checkDirectoryWrite($targetDir, 'Diretório destino do arquivo', true);
        if (($dirCheck['status'] ?? '') !== 'ok') {
            $dirCheck['operation'] = is_file($targetFile) ? 'substituir arquivo' : 'criar arquivo';
            $dirCheck['path'] = $relative;
            return $dirCheck;
        }

        return [
            'status' => 'ok',
            'severity' => 'info',
            'operation' => is_file($targetFile) ? 'substituir arquivo' : 'criar arquivo',
            'path' => $relative,
            'message' => is_file($targetFile) ? 'Arquivo pode ser substituído.' : 'Arquivo novo pode ser criado.',
            'details' => $this->fileDiagnostic($targetFile),
        ];
    }

    private function checkFileDelete(string $targetFile, string $relative): array {
        $targetFile = str_replace('\\', '/', $targetFile);
        if (!file_exists($targetFile)) {
            return [
                'status' => 'ok',
                'severity' => 'info',
                'operation' => 'remover arquivo',
                'path' => $relative,
                'message' => 'Arquivo já não existe no projeto ativo.',
                'details' => $this->fileDiagnostic($targetFile),
            ];
        }

        if (!is_writable($targetFile) || !is_writable(dirname($targetFile))) {
            return [
                'status' => 'fail',
                'severity' => 'blocking',
                'operation' => 'remover arquivo',
                'path' => $relative,
                'message' => 'Arquivo marcado para remoção não pode ser removido pelo PHP.',
                'details' => $this->fileDiagnostic($targetFile),
            ];
        }

        return [
            'status' => 'ok',
            'severity' => 'info',
            'operation' => 'remover arquivo',
            'path' => $relative,
            'message' => 'Arquivo pode ser removido.',
            'details' => $this->fileDiagnostic($targetFile),
        ];
    }

    private function fileDiagnostic(string $path): array {
        $parent = dirname($path);
        return [
            'path' => $this->relativeProjectPath($path),
            'exists' => file_exists($path),
            'is_file' => is_file($path),
            'is_writable' => file_exists($path) ? is_writable($path) : null,
            'parent_path' => $this->relativeProjectPath($parent),
            'parent_exists' => is_dir($parent),
            'parent_writable' => is_dir($parent) ? is_writable($parent) : false,
            'permissions' => file_exists($path) ? substr(sprintf('%o', @fileperms($path)), -4) : null,
        ];
    }

    private function nearestExistingParent(string $path): ?string {
        $path = str_replace('\\', '/', rtrim($path, '/'));
        while ($path !== '' && $path !== '.' && !is_dir($path)) {
            $parent = dirname($path);
            if ($parent === $path) {
                return null;
            }
            $path = $parent;
        }
        return is_dir($path) ? $path : null;
    }

    private function buildPermissionCommands(string $targetPath, array $report): array {
        $targetPath = rtrim(str_replace('\\', '/', $targetPath), '/');
        $webUser = $report['environment']['posix_user'] ?: 'www-data';

        $paths = [];
        foreach (array_merge($report['blocking'], $report['warnings']) as $item) {
            $detail = $item['details'] ?? [];
            foreach (['path', 'parent_path'] as $key) {
                if (!empty($detail[$key]) && is_string($detail[$key])) {
                    $paths[] = $detail[$key];
                }
            }
            if (!empty($item['path']) && is_string($item['path'])) {
                $paths[] = $item['path'];
            }
        }

        $paths = array_values(array_unique(array_filter($paths, function ($path) {
            return $path !== '' && strpos($path, '..') === false;
        })));

        $commands = [
            'cd ' . $targetPath,
            'sudo chown -R ' . $webUser . ':' . $webUser . ' includes/exports includes/logs temp backups 2>/dev/null || true',
            'sudo chmod -R u+rwX,g+rwX includes/exports includes/logs temp backups 2>/dev/null || true',
        ];

        foreach (array_slice($paths, 0, 8) as $path) {
            $commands[] = 'sudo chown -R ' . $webUser . ':' . $webUser . ' ' . escapeshellarg($path);
            $commands[] = 'sudo chmod -R u+rwX,g+rwX ' . escapeshellarg($path);
        }

        return array_values(array_unique($commands));
    }

    public function getBackupStorageSummary(): array {
        return array_map(function ($path) {
            return $this->directoryDiagnostic($path);
        }, $this->backupDirCandidates);
    }

    private function selectBackupDirectory(): string {
        $lastError = null;

        foreach ($this->backupDirCandidates as $candidate) {
            try {
                $this->ensureWritableDirectory($candidate, 'MODULAR_BACKUP_ROOT');
                $this->log('Diretório de backup selecionado: ' . $this->relativeProjectPath($candidate));
                return $candidate;
            } catch (Throwable $e) {
                $lastError = $e;
                $this->log('Diretório de backup indisponível: ' . $this->relativeProjectPath($candidate) . ' - ' . $e->getMessage());
            }
        }

        $code = $this->newDiagnosticCode('MODULAR_BACKUP_ROOT');
        $this->diagnostics[] = [
            'code' => $code,
            'type' => 'backup_directory_unavailable',
            'candidates' => $this->getBackupStorageSummary(),
        ];

        throw new RuntimeException('Não foi possível preparar diretório de backup. Verifique permissões em backups/modular ou includes/exports/modular_backups. Código ' . $code, 0, $lastError);
    }

    private function findBackupPath(string $backupId): ?string {
        $backupId = preg_replace('/[^A-Za-z0-9_\-]/', '', $backupId);
        if ($backupId === '') {
            return null;
        }

        foreach ($this->backupDirCandidates as $candidateDir) {
            $path = rtrim($candidateDir, '/\\') . '/' . $backupId;
            if (is_dir($path)) {
                return $path;
            }
        }

        return null;
    }

    private function ensureWritableDirectory(string $path, string $context): void {
        clearstatcache(true, $path);

        if (is_dir($path)) {
            if (!is_writable($path)) {
                $code = $this->newDiagnosticCode($context);
                $this->diagnostics[] = [
                    'code' => $code,
                    'type' => 'directory_not_writable',
                    'directory' => $this->directoryDiagnostic($path),
                ];
                throw new RuntimeException('Diretório sem permissão de escrita: ' . $this->relativeProjectPath($path) . '. Código ' . $code);
            }
            return;
        }

        $parent = dirname($path);
        if (!is_dir($parent)) {
            $this->ensureWritableDirectory($parent, $context . '_PARENT');
        } elseif (!is_writable($parent)) {
            $code = $this->newDiagnosticCode($context);
            $this->diagnostics[] = [
                'code' => $code,
                'type' => 'parent_directory_not_writable',
                'directory' => $this->directoryDiagnostic($path),
                'parent' => $this->directoryDiagnostic($parent),
            ];
            throw new RuntimeException('Diretório pai sem permissão de escrita: ' . $this->relativeProjectPath($parent) . '. Código ' . $code);
        }

        $previousError = error_get_last();
        if (!@mkdir($path, 0755, true) && !is_dir($path)) {
            $lastError = error_get_last();
            $errorMessage = is_array($lastError) && $lastError !== $previousError
                ? (string)($lastError['message'] ?? '')
                : '';
            $code = $this->newDiagnosticCode($context);
            $this->diagnostics[] = [
                'code' => $code,
                'type' => 'directory_create_failed',
                'directory' => $this->directoryDiagnostic($path),
                'parent' => $this->directoryDiagnostic($parent),
                'php_error' => $errorMessage,
            ];
            $this->log('Falha ao criar diretório: ' . $path . ' - ' . $errorMessage . ' - Código ' . $code);
            throw new RuntimeException('Não foi possível criar diretório: ' . $this->relativeProjectPath($path) . '. Código ' . $code);
        }

        if (!is_writable($path)) {
            $code = $this->newDiagnosticCode($context);
            $this->diagnostics[] = [
                'code' => $code,
                'type' => 'created_directory_not_writable',
                'directory' => $this->directoryDiagnostic($path),
            ];
            throw new RuntimeException('Diretório criado sem permissão de escrita: ' . $this->relativeProjectPath($path) . '. Código ' . $code);
        }
    }

    private function directoryDiagnostic(string $path): array {
        $parent = dirname($path);

        return [
            'path' => $this->relativeProjectPath($path),
            'exists' => file_exists($path),
            'is_dir' => is_dir($path),
            'is_writable' => is_writable($path),
            'parent_path' => $this->relativeProjectPath($parent),
            'parent_exists' => is_dir($parent),
            'parent_writable' => is_dir($parent) ? is_writable($parent) : false,
            'php_user' => function_exists('get_current_user') ? get_current_user() : '',
            'disk_free_mb' => is_dir($parent) ? round((@disk_free_space($parent) ?: 0) / 1048576, 2) : null,
        ];
    }

    private function relativeProjectPath(string $path): string {
        $normalizedRoot = str_replace('\\', '/', rtrim($this->projectRoot, '/\\'));
        $normalizedPath = str_replace('\\', '/', $path);

        if (strpos($normalizedPath, $normalizedRoot . '/') === 0) {
            return substr($normalizedPath, strlen($normalizedRoot) + 1);
        }

        return basename($normalizedPath);
    }

    private function newDiagnosticCode(string $prefix): string {
        try {
            $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        } catch (Throwable $e) {
            $suffix = substr(md5((string)microtime(true)), 0, 8);
        }

        return $prefix . '-' . date('YmdHis') . '-' . $suffix;
    }

    /**
     * Log de operações
     */
    private function log($message) {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] $message" . PHP_EOL;

        @file_put_contents($this->logFile, $logMessage, FILE_APPEND);
        error_log("[ModularUpdate] $message");
    }

    /**
     * Obter lista de módulos disponíveis
     */
    public function getAvailableModules() {
        return array_keys($this->moduleMap);
    }

    /**
     * Obter descrição do módulo
     */
    public function getModuleDescription($module) {
        $descriptions = [
            'session' => 'Gerenciamento de sessões',
            'auth' => 'Autenticação e login',
            'email' => 'Envio de emails',
            'notificacoes' => 'Sistema de notificações',
            'usuarios' => 'Gerenciamento de usuários',
            'tipos_chamado' => 'Tipos de chamado',
            'formularios' => 'Formulários dinâmicos',
            'chamados' => 'Sistema de chamados',
            'admin' => 'Painel administrativo',
            'n8n' => 'Integração N8N',
            'base_conhecimento' => 'Gestão do Conhecimento',
            'analytics' => 'Analytics e relatórios',
            'frontend' => 'Interface e assets (CSS/JS)',
            'system' => 'Sistema e configurações',
            'outros' => 'Outros arquivos'
        ];

        return $descriptions[$module] ?? 'Módulo desconhecido';
    }

    /**
     * Obter ícone do módulo
     */
    public function getModuleIcon($module) {
        $icons = [
            'session' => 'schedule',
            'auth' => 'lock',
            'email' => 'email',
            'notificacoes' => 'notifications',
            'usuarios' => 'people',
            'tipos_chamado' => 'category',
            'formularios' => 'description',
            'chamados' => 'inbox',
            'admin' => 'admin_panel_settings',
            'n8n' => 'integration_instructions',
            'base_conhecimento' => 'school',
            'analytics' => 'bar_chart',
            'frontend' => 'palette',
            'system' => 'settings',
            'outros' => 'folder'
        ];

        return $icons[$module] ?? 'help_outline';
    }

    /**
     * Obter cor do módulo
     */
    public function getModuleColor($module) {
        $colors = [
            'session' => '#3b82f6',
            'auth' => '#ef4444',
            'email' => '#f59e0b',
            'notificacoes' => '#8b5cf6',
            'usuarios' => '#10b981',
            'tipos_chamado' => '#06b6d4',
            'formularios' => '#ec4899',
            'chamados' => '#6366f1',
            'admin' => '#84cc16',
            'n8n' => '#14b8a6',
            'base_conhecimento' => '#2563eb',
            'analytics' => '#9333ea',
            'frontend' => '#f97316',
            'outros' => '#64748b'
        ];

        return $colors[$module] ?? '#9ca3af';
    }
}
