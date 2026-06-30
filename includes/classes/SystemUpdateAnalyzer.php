<?php
require_once __DIR__ . '/SystemManifest.php';
require_once __DIR__ . '/ModuleMapper.php';
require_once __DIR__ . '/ExpectedDatabaseSchema.php';

class SystemUpdateAnalyzer
{
    private string $root;
    private array $criticalPaths = [
        'Index.php',
        '.htaccess',
        'admin.php',
        'home.php',
        'openticket.php',
        'includes/security.php',
        'includes/config/security_config.php',
        'includes/classes/Auth.php',
        'includes/config/database.php',
        'includes/config/email_config.php',
    ];

    public function __construct(?string $root = null)
    {
        $real = $root ? realpath($root) : realpath(__DIR__ . '/../..');
        if (!$real || !is_dir($real)) {
            throw new RuntimeException('Diretório do projeto inválido.');
        }
        $this->root = rtrim(str_replace('\\', '/', $real), '/');
    }

    public function analyzeUploadedPackage(array $file, int $userId = 0, ?array $schemaFile = null): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('A extensão zip do PHP é obrigatória para analisar atualizações.');
        }

        $this->validateUpload($file);

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $stamp = date('Ymd_His');
        $baseDir = $this->root . '/includes/exports/system_updates/update_' . $stamp;
        $packageDir = $baseDir . '/package';
        $stagingDir = $baseDir . '/staging';
        $this->ensureDir($packageDir);
        $this->ensureDir($stagingDir);

        $packageFile = $packageDir . '/' . $this->safePackageName((string)$file['name']);
        if (!move_uploaded_file((string)$file['tmp_name'], $packageFile)) {
            throw new RuntimeException('Não foi possível salvar o pacote enviado.');
        }

        $officialPackage = $this->prepareOfficialPackage($packageFile, $packageDir);
        $analysisPackageFile = $officialPackage['project_zip'] ?? $packageFile;
        $schemaUpload = $officialPackage['schema']
            ?? $this->storeSchemaFile($schemaFile, $packageDir);

        $currentManifestService = new SystemManifest(null, $this->root);
        $currentResult = $currentManifestService->generateAndSave('system_update_pre_analysis');
        $currentManifest = $currentResult['manifest'];

        $zipSummary = $this->extractZipSafely($analysisPackageFile, $stagingDir);
        $stagingFiles = $this->scanStagingFiles($stagingDir, $zipSummary['root_prefix']);
        $comparison = $this->compareFiles($currentManifest['files'] ?? [], $stagingFiles);
        $moduleBreakdown = $this->buildModuleBreakdown($comparison);
        $sqlAnalysis = $this->analyzeSqlScripts($stagingFiles, $stagingDir);
        $schemaAnalysis = $this->analyzeUploadedSchema($currentManifest['database'] ?? [], $schemaUpload);
        $manifestAnalysis = $this->analyzePackageManifest($currentManifest, $officialPackage['system_manifest'] ?? null, !empty($officialPackage));
        $checks = $this->runStaticChecks($stagingFiles, $stagingDir, $comparison, $sqlAnalysis, $manifestAnalysis);
        $score = $this->calculateConfidence($comparison, $sqlAnalysis, $checks, $schemaAnalysis, $manifestAnalysis);
        $preinstallPlan = $this->buildPreInstallPlan(
            $baseDir,
            $stagingDir,
            $comparison,
            $sqlAnalysis,
            $schemaAnalysis,
            $manifestAnalysis,
            $checks,
            $score,
            !empty($officialPackage)
        );

        $report = [
            'success' => true,
            'generated_at' => date('Y-m-d H:i:s'),
            'user_id' => $userId,
            'package' => [
                'original_name' => (string)$file['name'],
                'stored_path' => $this->relativePath($packageFile),
                'official_package' => !empty($officialPackage),
                'package_manifest' => $officialPackage['package_manifest'] ?? null,
                'size' => filesize($packageFile) ?: 0,
                'size_label' => $this->formatBytes(filesize($packageFile) ?: 0),
                'entries' => $zipSummary['entries'],
                'root_prefix' => $zipSummary['root_prefix'],
            ],
            'staging' => [
                'path' => $this->relativePath($stagingDir),
                'files' => count($stagingFiles),
            ],
            'current_manifest' => [
                'path' => $currentResult['path'],
                'files' => $currentManifest['summary']['files'] ?? 0,
                'routes' => $currentManifest['summary']['routes'] ?? 0,
                'tables' => $currentManifest['summary']['tables'] ?? 0,
            ],
            'comparison' => $comparison,
            'module_breakdown' => $moduleBreakdown,
            'sql_analysis' => $sqlAnalysis,
            'schema_analysis' => $schemaAnalysis,
            'manifest_analysis' => $manifestAnalysis,
            'checks' => $checks,
            'confidence' => $score,
            'preinstall_plan' => $preinstallPlan,
        ];

        $reportFile = $baseDir . '/analysis_report.json';
        $report['report_path'] = $this->relativePath($reportFile);
        $report['report_download_url'] = 'includes/api/admin/admin_system_update.php?download_report=' . rawurlencode(basename($baseDir));
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($reportFile, $json . PHP_EOL, LOCK_EX);
        }

        return $report;
    }

    private function buildPreInstallPlan(
        string $baseDir,
        string $stagingDir,
        array $comparison,
        array $sqlAnalysis,
        array $schemaAnalysis,
        array $manifestAnalysis,
        array $checks,
        array $score,
        bool $officialPackage
    ): array {
        $errorChecks = array_values(array_filter($checks, fn($check) => ($check['status'] ?? '') === 'error'));
        $warningChecks = array_values(array_filter($checks, fn($check) => ($check['status'] ?? '') === 'warning'));
        $blockers = [];
        $warnings = [];

        foreach ($errorChecks as $check) {
            $blockers[] = (string)($check['label'] ?? 'Validação') . ': ' . (string)($check['message'] ?? '');
        }

        if (($schemaAnalysis['status'] ?? '') === 'error') {
            $blockers[] = 'Banco de dados: estrutura SQL contém risco bloqueante.';
        }
        if ((int)($schemaAnalysis['expected_missing_current_count'] ?? 0) > 0) {
            $blockers[] = 'Banco de dados: há tabela esperada pelo projeto ausente no banco atual.';
        }
        if (!empty($sqlAnalysis['has_destructive_sql'])) {
            $blockers[] = 'Scripts SQL: há DROP/TRUNCATE em script classificado como migração.';
        }
        if ((int)($score['score'] ?? 0) < 50) {
            $blockers[] = 'Confiança geral abaixo de 50%.';
        }

        foreach ($warningChecks as $check) {
            $warnings[] = (string)($check['label'] ?? 'Validação') . ': ' . (string)($check['message'] ?? '');
        }
        if (!$officialPackage) {
            $warnings[] = 'Pacote não oficial: checksums e manifesto do pacote não foram validados.';
        }
        if (($comparison['critical_changed_count'] ?? 0) > 0) {
            $warnings[] = 'Arquivos críticos alterados ou removidos precisam de revisão técnica.';
        }
        if (($comparison['removed_count'] ?? 0) > 0) {
            $warnings[] = 'Há arquivos existentes que não aparecem no pacote novo.';
        }
        $schemaHasRisk = (int)($schemaAnalysis['risky_changes_count'] ?? 0) > 0
            || (int)($schemaAnalysis['tables_removed_count'] ?? 0) > 0
            || (int)($schemaAnalysis['columns_removed_count'] ?? 0) > 0;
        if (($schemaAnalysis['status'] ?? '') === 'warning') {
            $detail = '';
            if ((int)($schemaAnalysis['collation_warnings_count'] ?? 0) > 0) {
                $detail = ' (' . (int)$schemaAnalysis['collation_warnings_count'] . ' aviso(s) de collation)';
            }
            $warnings[] = 'Banco de dados: estrutura SQL possui avisos de compatibilidade' . $detail . '.';
        }
        if ((int)($schemaAnalysis['expected_missing_new_count'] ?? 0) > 0) {
            $warnings[] = 'Banco de dados: a estrutura da nova versão não contém todas as tabelas esperadas pelos scripts do projeto atual.';
        }
        if (($manifestAnalysis['status'] ?? '') === 'warning') {
            $warnings[] = 'Extrato técnico: pacote indica mudanças de rotas, funções ou usos sensíveis.';
        }
        if ((int)($manifestAnalysis['internal_symbols']['removed_total'] ?? 0) > 0) {
            $warnings[] = 'Código interno: funções, métodos, classes ou variáveis foram removidos no pacote.';
        }
        if ((int)($manifestAnalysis['database_objects']['removed_total'] ?? 0) > 0) {
            $warnings[] = 'Banco de dados: views, procedures, functions, triggers ou events foram removidos no pacote.';
        }
        if ((int)($manifestAnalysis['database_objects']['changed_total'] ?? 0) > 0) {
            $warnings[] = 'Banco de dados: views, procedures, functions, triggers ou events foram alterados no pacote.';
        }
        if ((int)($score['score'] ?? 0) >= 50 && (int)($score['score'] ?? 0) < 85) {
            $warnings[] = 'Confiança geral abaixo de 85%.';
        }

        $status = 'ready';
        $label = 'Pronto para teste controlado';
        $message = 'O pacote pode seguir para um teste de pré-instalação em ambiente separado. Nenhum arquivo de produção será substituído nesta fase.';
        $cautionWarnings = array_values(array_filter($warnings, function ($warning) use ($schemaHasRisk) {
            if (strpos($warning, 'Banco de dados:') === 0 && !$schemaHasRisk) {
                return false;
            }
            return true;
        }));

        if ($blockers) {
            $status = 'blocked';
            $label = 'Bloqueado para aplicação';
            $message = 'Corrija os pontos bloqueantes antes de preparar a troca de versão.';
        } elseif ($cautionWarnings) {
            $status = 'caution';
            $label = 'Aplicar somente com revisão';
            $message = 'O pacote pode ser testado em staging, mas os avisos devem ser revisados antes da troca real.';
        }

        $migrationScripts = [];
        $referenceScripts = [];
        foreach (($sqlAnalysis['scripts'] ?? []) as $script) {
            $scriptSummary = [
                'path' => $script['path'] ?? '',
                'creates' => (int)($script['creates'] ?? 0),
                'alters' => (int)($script['alters'] ?? 0),
                'drops' => (int)($script['drops'] ?? 0),
                'truncates' => (int)($script['truncates'] ?? 0),
                'destructive_runtime' => !empty($script['destructive_runtime']),
            ];
            if (($script['category'] ?? '') === 'migration') {
                $migrationScripts[] = $scriptSummary;
            } else {
                $referenceScripts[] = $scriptSummary;
            }
        }

        $plan = [
            'generated_at' => date('Y-m-d H:i:s'),
            'phase' => 'Fase 4 - Pré-instalação controlada',
            'status' => $status,
            'label' => $label,
            'message' => $message,
            'staging_path' => $this->relativePath($stagingDir),
            'official_package' => $officialPackage,
            'confidence_score' => (int)($score['score'] ?? 0),
            'process_steps' => [
                ['status' => 'done', 'title' => 'Pacote recebido', 'description' => 'Upload salvo em diretório interno de análise.'],
                ['status' => $officialPackage ? 'done' : 'warning', 'title' => 'Pacote oficial', 'description' => $officialPackage ? 'Manifesto e checksums validados.' : 'Pacote sem manifesto oficial validado.'],
                ['status' => 'done', 'title' => 'Staging isolado', 'description' => 'Projeto extraído fora do diretório ativo da aplicação.'],
                ['status' => 'done', 'title' => 'Extrato atual', 'description' => 'Manifesto da versão atual gerado antes da comparação.'],
                ['status' => 'done', 'title' => 'Comparação de arquivos', 'description' => 'Arquivos novos, alterados, removidos e críticos mapeados.'],
                ['status' => ($schemaAnalysis['provided'] ?? false) ? 'done' : 'warning', 'title' => 'Estrutura de banco', 'description' => ($schemaAnalysis['provided'] ?? false) ? 'Estrutura SQL comparada sem executar dados.' : 'Sem SQL estrutural separado; análise limitada aos scripts do pacote.'],
                ['status' => $status === 'blocked' ? 'error' : ($status === 'caution' ? 'warning' : 'done'), 'title' => 'Plano de aplicação', 'description' => $message],
            ],
            'file_operations' => [
                'added_count' => (int)($comparison['added_count'] ?? 0),
                'changed_count' => (int)($comparison['changed_count'] ?? 0),
                'removed_count' => (int)($comparison['removed_count'] ?? 0),
                'critical_changed_count' => (int)($comparison['critical_changed_count'] ?? 0),
                'added_sample' => $comparison['added'] ?? [],
                'changed_sample' => $comparison['changed'] ?? [],
                'changed_details' => $comparison['changed_details'] ?? [],
                'removed_sample' => $comparison['removed'] ?? [],
                'critical_sample' => $comparison['critical_changed'] ?? [],
            ],
            'database_operations' => [
                'schema_provided' => (bool)($schemaAnalysis['provided'] ?? false),
                'schema_status' => $schemaAnalysis['status'] ?? 'limited',
                'migration_scripts_count' => count($migrationScripts),
                'reference_scripts_count' => count($referenceScripts),
                'has_destructive_sql' => !empty($sqlAnalysis['has_destructive_sql']),
                'tables_added_count' => (int)($schemaAnalysis['tables_added_count'] ?? 0),
                'tables_removed_count' => (int)($schemaAnalysis['tables_removed_count'] ?? 0),
                'columns_added_count' => (int)($schemaAnalysis['columns_added_count'] ?? 0),
                'columns_removed_count' => (int)($schemaAnalysis['columns_removed_count'] ?? 0),
                'risky_changes_count' => (int)($schemaAnalysis['risky_changes_count'] ?? 0),
                'expected_missing_current_count' => (int)($schemaAnalysis['expected_missing_current_count'] ?? 0),
                'expected_missing_new_count' => (int)($schemaAnalysis['expected_missing_new_count'] ?? 0),
                'expected_missing_current' => $schemaAnalysis['expected_missing_current'] ?? [],
                'expected_missing_new' => $schemaAnalysis['expected_missing_new'] ?? [],
                'migration_scripts' => array_slice($migrationScripts, 0, 80),
                'reference_scripts' => array_slice($referenceScripts, 0, 80),
            ],
            'permission_targets' => [
                ['path' => 'includes/exports/system_updates', 'expected' => 'gravável pelo usuário do servidor web'],
                ['path' => 'includes/exports/version_manifest', 'expected' => 'gravável pelo usuário do servidor web'],
                ['path' => 'includes/config/system_manifest.json', 'expected' => 'arquivo gravável para atualizar o extrato atual'],
                ['path' => 'backup/scheduled', 'expected' => 'gravável para rotinas de backup agendado'],
                ['path' => 'uploads', 'expected' => 'gravável para anexos e previews'],
            ],
            'blockers' => array_values(array_unique(array_filter($blockers))),
            'warnings' => array_values(array_unique(array_filter($warnings))),
            'caution_warnings' => array_values(array_unique(array_filter($cautionWarnings))),
            'next_action' => $status === 'blocked'
                ? 'Corrigir o pacote e executar nova análise.'
                : 'Executar primeiro com pacote idêntico, depois com uma alteração simples, sempre conferindo o relatório antes de avançar para troca real.',
        ];

        $planFile = $baseDir . '/preinstall_plan.json';
        $this->ensureDir(dirname($planFile));
        $plan['plan_path'] = $this->relativePath($planFile);
        $plan['plan_download_url'] = 'includes/api/admin/admin_system_update.php?download_plan=' . rawurlencode(basename($baseDir));
        $json = json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($planFile, $json . PHP_EOL, LOCK_EX);
        }

        return $plan;
    }

    private function buildModuleBreakdown(array $comparison): array
    {
        $mapper = new ModuleMapper($this->root);
        $allFiles = [];

        foreach ($comparison['added'] ?? [] as $path) {
            $allFiles[] = ['path' => $path, 'status' => 'added'];
        }
        foreach ($comparison['changed_details'] ?? [] as $detail) {
            $allFiles[] = array_merge($detail, ['status' => 'changed']);
        }
        // Pega changed que não estão em changed_details (por causa do slice)
        $detailedPaths = array_column($comparison['changed_details'] ?? [], 'path');
        foreach ($comparison['changed'] ?? [] as $path) {
            if (!in_array($path, $detailedPaths, true)) {
                $allFiles[] = ['path' => $path, 'status' => 'changed'];
            }
        }
        foreach ($comparison['removed'] ?? [] as $path) {
            $allFiles[] = ['path' => $path, 'status' => 'removed'];
        }

        $groups = $mapper->groupByModule($allFiles);

        // Calcula totais globais
        $totalChanged = (int)($comparison['changed_count'] ?? 0);
        $totalAdded   = (int)($comparison['added_count'] ?? 0);
        $totalRemoved = (int)($comparison['removed_count'] ?? 0);

        return [
            'modules' => array_values($groups),
            'modules_count' => count($groups),
            'summary' => [
                'total_changed' => $totalChanged,
                'total_added'   => $totalAdded,
                'total_removed' => $totalRemoved,
                'total_files'   => $totalChanged + $totalAdded + $totalRemoved,
            ],
        ];
    }

    private function validateUpload(array $file): void
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Falha no upload do pacote.');
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp) || !is_readable($tmp)) {
            throw new RuntimeException('Pacote enviado inválido ou sem permissão de leitura.');
        }

        $name = (string)($file['name'] ?? '');
        if (!preg_match('/\.zip$/i', $name)) {
            throw new RuntimeException('Envie um pacote no formato .zip.');
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            throw new RuntimeException('Pacote vazio ou inválido.');
        }

        $max = 500 * 1024 * 1024;
        if ($size > $max) {
            throw new RuntimeException('Pacote acima do limite de 500 MB para análise.');
        }
    }

    private function storeSchemaFile(?array $file, string $packageDir): ?array
    {
        if (!$file || (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
            return null;
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Falha no upload da estrutura SQL da nova versão.');
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp) || !is_readable($tmp)) {
            throw new RuntimeException('Arquivo .sql de estrutura inválido ou sem permissão de leitura.');
        }

        $name = (string)($file['name'] ?? '');
        if (!preg_match('/\.sql$/i', $name)) {
            throw new RuntimeException('A estrutura do banco da nova versão deve estar em arquivo .sql.');
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            throw new RuntimeException('Arquivo .sql de estrutura vazio ou inválido.');
        }

        $max = 50 * 1024 * 1024;
        if ($size > $max) {
            throw new RuntimeException('Arquivo .sql de estrutura acima do limite de 50 MB.');
        }

        $target = $packageDir . '/' . preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($name));
        if (!move_uploaded_file((string)$file['tmp_name'], $target)) {
            throw new RuntimeException('Não foi possível salvar a estrutura SQL enviada.');
        }

        return [
            'original_name' => $name,
            'stored_path' => $this->relativePath($target),
            'absolute_path' => $target,
            'size' => filesize($target) ?: 0,
            'size_label' => $this->formatBytes(filesize($target) ?: 0),
        ];
    }

    private function prepareOfficialPackage(string $packageFile, string $packageDir): array
    {
        $zip = new ZipArchive();
        if ($zip->open($packageFile) !== true) {
            throw new RuntimeException('Não foi possível abrir o pacote enviado.');
        }

        $names = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string)($stat['name'] ?? ''));
                if ($name !== '') {
                    $names[$name] = true;
                }
            }

            if (!isset($names['manifest/package_manifest.json'])) {
                return [];
            }

            $manifestContent = $zip->getFromName('manifest/package_manifest.json');
            $manifest = $manifestContent !== false ? json_decode($manifestContent, true) : null;
            if (!is_array($manifest) || ($manifest['package_type'] ?? '') !== 'glpi_official_update_package') {
                throw new RuntimeException('Pacote oficial inválido ou manifesto incompatível.');
            }

            $this->validateOfficialChecksums($zip, $names);

            $officialDir = $packageDir . '/official';
            $this->ensureDir($officialDir);
            if (!$zip->extractTo($officialDir)) {
                throw new RuntimeException('Não foi possível extrair o pacote oficial.');
            }
        } finally {
            $zip->close();
        }

        $projectArchives = array_merge(
            glob($officialDir . '/project/auto_project_*.zip') ?: [],
            glob($officialDir . '/project/glpi_project_*.zip') ?: []
        );
        if (!$projectArchives) {
            throw new RuntimeException('Pacote oficial não contém project/{auto,glpi}_project_*.zip.');
        }

        $systemManifestFile = $officialDir . '/manifest/system_manifest.json';
        $systemManifestContent = is_file($systemManifestFile) ? file_get_contents($systemManifestFile) : false;
        $systemManifest = $systemManifestContent !== false ? json_decode($systemManifestContent, true) : null;
        if (!is_array($systemManifest)) {
            throw new RuntimeException('Pacote oficial não contém manifest/system_manifest.json válido.');
        }

        $schemaFiles = glob($officialDir . '/database/schema_*.sql') ?: [];
        if (!$schemaFiles) {
            throw new RuntimeException('Pacote oficial não contém database/schema_*.sql.');
        }

        return [
            'project_zip' => str_replace('\\', '/', $projectArchives[0]),
            'schema' => [
                'original_name' => basename($schemaFiles[0]),
                'stored_path' => $this->relativePath($schemaFiles[0]),
                'absolute_path' => str_replace('\\', '/', $schemaFiles[0]),
                'size' => filesize($schemaFiles[0]) ?: 0,
                'size_label' => $this->formatBytes(filesize($schemaFiles[0]) ?: 0),
            ],
            'package_manifest' => $manifest,
            'system_manifest' => $systemManifest,
        ];
    }

    private function validateOfficialChecksums(ZipArchive $zip, array $names): void
    {
        if (!isset($names['docs/checksums.sha256'])) {
            throw new RuntimeException('Pacote oficial sem docs/checksums.sha256.');
        }

        $content = $zip->getFromName('docs/checksums.sha256');
        if ($content === false || trim($content) === '') {
            throw new RuntimeException('Arquivo de checksums do pacote está vazio.');
        }

        foreach (preg_split('/\R/', trim($content)) ?: [] as $line) {
            if (!preg_match('/^([a-f0-9]{64})\s+(.+)$/i', trim($line), $match)) {
                throw new RuntimeException('Linha inválida em checksums.sha256.');
            }
            $expected = strtolower((string)$match[1]);
            $path = str_replace('\\', '/', trim((string)$match[2]));
            if ($path === '' || strpos($path, '../') !== false || !isset($names[$path])) {
                throw new RuntimeException('Checksum referencia arquivo ausente ou inseguro: ' . $path);
            }
            $bytes = $zip->getFromName($path);
            if ($bytes === false || hash('sha256', $bytes) !== $expected) {
                throw new RuntimeException('Checksum inválido para: ' . $path);
            }
        }
    }

    private function extractZipSafely(string $zipFile, string $targetDir): array
    {
        $zip = new ZipArchive();
        $opened = $zip->open($zipFile);
        if ($opened !== true) {
            throw new RuntimeException('Não foi possível abrir o arquivo ZIP.');
        }

        $entries = [];
        $topLevels = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string)($stat['name'] ?? ''));
                $name = ltrim($name, '/');
                if ($name === '' || strpos($name, '../') !== false || preg_match('#(^|/)\.\.($|/)#', $name)) {
                    throw new RuntimeException('Pacote contém caminho inseguro: ' . $name);
                }
                if (preg_match('/\.(exe|bat|cmd|ps1|msi|scr|com)$/i', $name)) {
                    throw new RuntimeException('Pacote contém arquivo executável não permitido: ' . $name);
                }

                $entries[] = $name;
                $top = strtok($name, '/');
                if ($top !== false && $top !== '') {
                    $topLevels[$top] = true;
                }
            }

            if (!$zip->extractTo($targetDir)) {
                throw new RuntimeException('Não foi possível descompactar o pacote.');
            }
        } finally {
            $zip->close();
        }

        $rootPrefix = count($topLevels) === 1 ? array_key_first($topLevels) : '';
        if ($rootPrefix !== '' && is_file($targetDir . '/' . $rootPrefix)) {
            $rootPrefix = '';
        }

        return [
            'entries' => count($entries),
            'root_prefix' => $rootPrefix,
        ];
    }

    private function scanStagingFiles(string $stagingDir, string $rootPrefix): array
    {
        $base = rtrim($stagingDir . ($rootPrefix !== '' ? '/' . trim($rootPrefix, '/') : ''), '/');
        if (!is_dir($base)) {
            $base = $stagingDir;
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($path, strlen(str_replace('\\', '/', $base))), '/');
            if ($relative === '') {
                continue;
            }
            if ($this->shouldIgnoreComparisonPath($relative)) {
                continue;
            }
            $files[] = [
                'path' => $relative,
                'extension' => strtolower(pathinfo($relative, PATHINFO_EXTENSION)),
                'size' => $file->getSize(),
                'sha256' => hash_file('sha256', $path) ?: '',
                'modified_at' => date('Y-m-d H:i:s', $file->getMTime()),
                'absolute_path' => $path,
            ];
        }

        usort($files, fn($a, $b) => strcmp($a['path'], $b['path']));
        return $files;
    }

    private function compareFiles(array $currentFiles, array $stagingFiles): array
    {
        $current = [];
        foreach ($currentFiles as $file) {
            if ($this->shouldIgnoreComparisonPath((string)($file['path'] ?? ''))) {
                continue;
            }
            $current[(string)$file['path']] = $file;
        }

        $staging = [];
        foreach ($stagingFiles as $file) {
            $staging[(string)$file['path']] = $file;
        }

        $added = [];
        $changed = [];
        $changedDetails = [];
        $removed = [];
        foreach ($staging as $path => $file) {
            if (!isset($current[$path])) {
                $added[] = $path;
                continue;
            }
            if (($current[$path]['sha256'] ?? '') !== ($file['sha256'] ?? '')) {
                $changed[] = $path;
                $changedDetails[] = $this->buildChangedFileDetail($path, $current[$path], $file);
            }
        }

        foreach ($current as $path => $_) {
            if (!isset($staging[$path])) {
                $removed[] = $path;
            }
        }

        $criticalChanged = array_values(array_filter(array_merge($changed, $removed), function ($path) {
            return in_array($path, $this->criticalPaths, true) || strpos($path, 'includes/config/') === 0;
        }));

        return [
            'added_count' => count($added),
            'changed_count' => count($changed),
            'removed_count' => count($removed),
            'critical_changed_count' => count($criticalChanged),
            'added' => array_slice($added, 0, 80),
            'changed' => array_slice($changed, 0, 80),
            'changed_details' => array_slice($changedDetails, 0, 80),
            'removed' => array_slice($removed, 0, 80),
            'critical_changed' => array_slice($criticalChanged, 0, 50),
        ];
    }

    private function buildChangedFileDetail(string $path, array $currentFile, array $stagingFile): array
    {
        $currentSize = (int)($currentFile['size'] ?? 0);
        $stagingSize = (int)($stagingFile['size'] ?? 0);
        $extension = strtolower((string)($stagingFile['extension'] ?? pathinfo($path, PATHINFO_EXTENSION)));
        $detail = [
            'path' => $path,
            'extension' => $extension,
            'current_size' => $currentSize,
            'package_size' => $stagingSize,
            'size_delta' => $stagingSize - $currentSize,
            'current_sha256' => $currentFile['sha256'] ?? '',
            'package_sha256' => $stagingFile['sha256'] ?? '',
            'risk_level' => in_array($path, $this->criticalPaths, true) || strpos($path, 'includes/config/') === 0 ? 'warning' : 'info',
            'signals' => [],
        ];

        $absolute = (string)($stagingFile['absolute_path'] ?? '');
        $content = $absolute !== '' && is_readable($absolute) ? (string)file_get_contents($absolute) : '';
        if ($content !== '' && in_array($extension, ['php', 'js', 'css', 'html', 'htm', 'sql'], true)) {
            if (preg_match('/\b(security_require_login|security_require_admin|security_require_developer|security_require_csrf|csrf_token)\b/', $content)) {
                $detail['signals'][] = 'segurança/sessão/CSRF';
            }
            if (preg_match('/\b(\$_FILES|move_uploaded_file|multipart\/form-data)\b/i', $content)) {
                $detail['signals'][] = 'upload/anexo';
            }
            if (preg_match('/\b(SystemMailer|PHPMailer|mail)\b/', $content)) {
                $detail['signals'][] = 'envio de e-mail';
            }
            if (preg_match('/\b(prepare|query|execute|SELECT|INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $content)) {
                $detail['signals'][] = 'banco de dados';
            }
            if (preg_match('/\b(fetch|XMLHttpRequest)\b/i', $content)) {
                $detail['signals'][] = 'API/frontend';
            }
        }

        $detail['signals'] = array_values(array_unique($detail['signals']));
        return $detail;
    }

    private function analyzeSqlScripts(array $files, string $stagingDir): array
    {
        $scripts = [];
        foreach ($files as $file) {
            if (($file['extension'] ?? '') !== 'sql') {
                continue;
            }
            $content = is_readable($file['absolute_path']) ? (string)file_get_contents($file['absolute_path']) : '';
            $category = $this->classifySqlScript((string)$file['path']);
            $drops = preg_match_all('/\bDROP\s+(TABLE|DATABASE|COLUMN)\b/i', $content);
            $truncates = preg_match_all('/\bTRUNCATE\s+TABLE\b/i', $content);
            $scripts[] = [
                'path' => $file['path'],
                'category' => $category,
                'size' => $file['size'],
                'creates' => preg_match_all('/\bCREATE\s+TABLE\b/i', $content),
                'alters' => preg_match_all('/\bALTER\s+TABLE\b/i', $content),
                'drops' => $drops,
                'truncates' => $truncates,
                'destructive_runtime' => ($drops > 0 || $truncates > 0) && $category === 'migration',
                'utf8mb4_general_ci' => stripos($content, 'utf8mb4_general_ci') !== false,
            ];
        }

        $runtimeDestructive = array_values(array_filter($scripts, fn($script) => !empty($script['destructive_runtime'])));
        $referenceDestructive = array_values(array_filter($scripts, fn($script) => ($script['drops'] > 0 || $script['truncates'] > 0) && empty($script['destructive_runtime'])));

        return [
            'scripts_count' => count($scripts),
            'scripts' => $scripts,
            'has_destructive_sql' => count($runtimeDestructive) > 0,
            'destructive_runtime_count' => count($runtimeDestructive),
            'destructive_reference_count' => count($referenceDestructive),
        ];
    }

    private function classifySqlScript(string $path): string
    {
        $path = str_replace('\\', '/', strtolower($path));
        if (strpos($path, 'database/migrations/') === 0 || strpos($path, 'includes/config/sql/') === 0) {
            return 'migration';
        }
        if (preg_match('/(^|\/)(db_install|install|schema|dump|cohab_chamados|db2_).*\.sql$/i', $path)) {
            return 'reference';
        }
        return 'reference';
    }

    private function analyzeUploadedSchema(array $currentDatabase, ?array $schemaUpload): array
    {
        $currentSchema = $this->normalizeCurrentSchema($currentDatabase);
        $expected = new ExpectedDatabaseSchema($this->root);
        $expectedMissingCurrent = $expected->missingFromSchema($currentSchema);

        if (!$schemaUpload) {
            if ($expectedMissingCurrent) {
                return [
                    'provided' => false,
                    'status' => 'error',
                    'message' => 'Banco atual está sem tabela esperada pelo projeto. A atualização modular foi bloqueada até regularização.',
                    'expected_missing_current_count' => count($expectedMissingCurrent),
                    'expected_missing_new_count' => 0,
                    'expected_missing_current' => $expectedMissingCurrent,
                    'expected_missing_new' => [],
                    'risky_changes_count' => count($expectedMissingCurrent),
                    'risky_changes' => array_map(function ($item) {
                        return 'Tabela esperada ausente no banco atual: '
                            . (string)($item['table'] ?? '-')
                            . ' | origem: '
                            . (string)($item['source'] ?? 'includes/sql');
                    }, $expectedMissingCurrent),
                ];
            }

            return [
                'provided' => false,
                'status' => 'limited',
                'message' => 'Estrutura SQL da nova versão não enviada. A análise de banco ficou limitada aos scripts encontrados no ZIP.',
                'expected_missing_current_count' => 0,
                'expected_missing_new_count' => 0,
                'expected_missing_current' => [],
                'expected_missing_new' => [],
            ];
        }

        $content = is_readable($schemaUpload['absolute_path']) ? (string)file_get_contents($schemaUpload['absolute_path']) : '';
        if ($content === '') {
            throw new RuntimeException('Não foi possível ler a estrutura SQL enviada.');
        }

        $newSchema = $this->parseSchemaSql($content);
        $diff = $this->compareSchemas($currentSchema, $newSchema);
        $expectedMissingNew = $expected->missingFromSchema($newSchema);
        $dataStatements = preg_match_all('/\b(INSERT\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\b/i', $content);

        if ($expectedMissingCurrent) {
            $diff['status'] = 'error';
            $diff['message'] = 'Banco atual está sem tabela esperada pelo projeto. A atualização modular foi bloqueada até regularização.';
            foreach ($expectedMissingCurrent as $item) {
                $diff['risky_changes'][] = 'Tabela esperada ausente no banco atual: '
                    . (string)($item['table'] ?? '-')
                    . ' | origem: '
                    . (string)($item['source'] ?? 'includes/sql');
            }
            $diff['risky_changes_count'] = count($diff['risky_changes']);
        }
        if ($expectedMissingNew && ($diff['status'] ?? '') === 'ok') {
            $diff['status'] = 'warning';
            $diff['message'] = 'Estrutura SQL exige atenção antes da atualização.';
        }

        return array_merge([
            'provided' => true,
            'file' => [
                'original_name' => $schemaUpload['original_name'],
                'stored_path' => $schemaUpload['stored_path'],
                'size_label' => $schemaUpload['size_label'],
            ],
            'new_tables_count' => count($newSchema['tables']),
            'ignored_data_statements_count' => (int)$dataStatements,
            'ignored_data_message' => $dataStatements > 0
                ? 'Foram encontrados comandos de dados no .sql enviado, mas eles foram ignorados. A análise usou somente a estrutura.'
                : '',
            'expected_missing_current_count' => count($expectedMissingCurrent),
            'expected_missing_new_count' => count($expectedMissingNew),
            'expected_missing_current' => $expectedMissingCurrent,
            'expected_missing_new' => $expectedMissingNew,
        ], $diff);
    }

    private function normalizeCurrentSchema(array $database): array
    {
        $tables = [];
        foreach (($database['tables'] ?? []) as $table) {
            $columns = [];
            foreach (($table['columns'] ?? []) as $column) {
                $columns[(string)$column['name']] = [
                    'name' => (string)$column['name'],
                    'type' => strtolower((string)$column['type']),
                    'nullable' => (bool)($column['nullable'] ?? false),
                    'default' => $column['default'] ?? null,
                    'extra' => strtolower((string)($column['extra'] ?? '')),
                    'key' => (string)($column['key'] ?? ''),
                ];
            }
            $indexes = [];
            foreach (($table['indexes'] ?? []) as $index) {
                $indexes[] = [
                    'name' => (string)($index['name'] ?? ''),
                    'column' => (string)($index['column'] ?? ''),
                    'non_unique' => $index['non_unique'] ?? null,
                ];
            }
            $tables[(string)$table['name']] = [
                'name' => (string)$table['name'],
                'collation' => (string)($table['collation'] ?? ''),
                'columns' => $columns,
                'indexes' => $indexes,
            ];
        }

        return ['tables' => $tables];
    }

    private function parseSchemaSql(string $sql): array
    {
        $tables = [];
        if (!preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/is', $sql, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return ['tables' => []];
        }

        foreach ($matches as $match) {
            $tableName = (string)$match[1][0];
            $start = (int)$match[0][1] + strlen((string)$match[0][0]);
            $open = strpos($sql, '(', $start);
            if ($open === false) {
                continue;
            }
            $close = $this->findMatchingParen($sql, $open);
            if ($close === null) {
                continue;
            }

            $body = substr($sql, $open + 1, $close - $open - 1);
            $semicolon = strpos($sql, ';', $close);
            $tail = $semicolon === false ? substr($sql, $close + 1, 300) : substr($sql, $close + 1, $semicolon - $close - 1);
            $columns = [];
            $indexes = [];

            foreach ($this->splitSqlDefinitions($body) as $definition) {
                $definition = trim($definition);
                if ($definition === '') {
                    continue;
                }

                if (preg_match('/^`([^`]+)`\s+(.+)$/s', $definition, $columnMatch)) {
                    $name = (string)$columnMatch[1];
                    $rest = trim((string)$columnMatch[2]);
                    $columns[$name] = [
                        'name' => $name,
                        'type' => $this->extractColumnType($rest),
                        'nullable' => stripos($rest, 'NOT NULL') === false,
                        'default' => $this->extractDefault($rest),
                        'extra' => stripos($rest, 'auto_increment') !== false ? 'auto_increment' : '',
                        'key' => '',
                    ];
                    continue;
                }

                if (preg_match('/^(PRIMARY\s+KEY|UNIQUE\s+KEY|KEY|INDEX)\s+`?([^`\s(]+)?`?.*?\((.*?)\)/is', $definition, $indexMatch)) {
                    $indexes[] = [
                        'name' => trim((string)($indexMatch[2] ?? 'PRIMARY')) ?: 'PRIMARY',
                        'column' => trim(str_replace('`', '', explode(',', (string)$indexMatch[3])[0])),
                        'non_unique' => stripos((string)$indexMatch[1], 'UNIQUE') !== false || stripos((string)$indexMatch[1], 'PRIMARY') !== false ? 0 : 1,
                    ];
                }
            }

            $collation = '';
            if (preg_match('/COLLATE\s*=\s*([A-Za-z0-9_]+)/i', $tail, $collationMatch) || preg_match('/COLLATE\s+([A-Za-z0-9_]+)/i', $tail, $collationMatch)) {
                $collation = (string)$collationMatch[1];
            }

            $tables[$tableName] = [
                'name' => $tableName,
                'collation' => $collation,
                'columns' => $columns,
                'indexes' => $indexes,
            ];
        }

        return ['tables' => $tables];
    }

    private function findMatchingParen(string $sql, int $open): ?int
    {
        $depth = 0;
        $quote = '';
        $length = strlen($sql);
        for ($i = $open; $i < $length; $i++) {
            $char = $sql[$i];
            if ($quote !== '') {
                if ($char === $quote && ($i === 0 || $sql[$i - 1] !== '\\')) {
                    $quote = '';
                }
                continue;
            }
            if ($char === "'" || $char === '"') {
                $quote = $char;
                continue;
            }
            if ($char === '(') {
                $depth++;
                continue;
            }
            if ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    private function splitSqlDefinitions(string $body): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $quote = '';
        $length = strlen($body);
        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];
            if ($quote !== '') {
                $current .= $char;
                if ($char === $quote && ($i === 0 || $body[$i - 1] !== '\\')) {
                    $quote = '';
                }
                continue;
            }
            if ($char === "'" || $char === '"') {
                $quote = $char;
                $current .= $char;
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            }
            if ($char === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if (trim($current) !== '') {
            $parts[] = $current;
        }
        return $parts;
    }

    private function extractColumnType(string $definition): string
    {
        $definition = preg_replace('/\s+/', ' ', trim($definition));
        if (preg_match('/^(.+?)(?:\s+CHARACTER\s+SET|\s+COLLATE|\s+NOT\s+NULL|\s+NULL|\s+DEFAULT|\s+AUTO_INCREMENT|\s+COMMENT|\s+PRIMARY\s+KEY|\s+UNIQUE\s+KEY|$)/i', $definition, $match)) {
            return strtolower(trim((string)$match[1]));
        }
        return strtolower($definition);
    }

    private function extractDefault(string $definition): ?string
    {
        if (preg_match('/\bDEFAULT\s+((?:\'[^\']*\'|"[^"]*"|[^\s,]+))/i', $definition, $match)) {
            $default = trim((string)$match[1], "'\"");
            return strcasecmp($default, 'NULL') === 0 ? null : $default;
        }
        return null;
    }

    private function compareSchemas(array $currentSchema, array $newSchema): array
    {
        $currentTables = $currentSchema['tables'] ?? [];
        $newTables = $newSchema['tables'] ?? [];
        $tablesAdded = array_values(array_diff(array_keys($newTables), array_keys($currentTables)));
        $tablesRemoved = array_values(array_diff(array_keys($currentTables), array_keys($newTables)));
        $columnsAdded = [];
        $columnsRemoved = [];
        $columnsChanged = [];
        $risky = [];
        $collationWarnings = [];

        foreach ($newTables as $tableName => $table) {
            if (($table['collation'] ?? '') !== '' && strcasecmp((string)$table['collation'], 'utf8mb4_general_ci') !== 0) {
                $collationWarnings[] = $tableName . ' usa ' . $table['collation'];
            }
            if (!isset($currentTables[$tableName])) {
                continue;
            }

            $currentColumns = $currentTables[$tableName]['columns'] ?? [];
            $newColumns = $table['columns'] ?? [];
            foreach ($newColumns as $columnName => $column) {
                if (!isset($currentColumns[$columnName])) {
                    $columnsAdded[] = $tableName . '.' . $columnName;
                    if (!($column['nullable'] ?? true) && ($column['default'] ?? null) === null && stripos((string)($column['extra'] ?? ''), 'auto_increment') === false) {
                        $risky[] = 'Nova coluna obrigatória sem default: ' . $tableName . '.' . $columnName;
                    }
                    continue;
                }

                $current = $currentColumns[$columnName];
                $changes = [];
                if (($current['type'] ?? '') !== ($column['type'] ?? '')) {
                    $changes[] = 'tipo ' . ($current['type'] ?? '-') . ' -> ' . ($column['type'] ?? '-');
                    if ($this->isVarcharShrink((string)($current['type'] ?? ''), (string)($column['type'] ?? ''))) {
                        $risky[] = 'Redução de varchar: ' . $tableName . '.' . $columnName;
                    }
                }
                if ((bool)($current['nullable'] ?? false) !== (bool)($column['nullable'] ?? false)) {
                    $changes[] = 'nullable alterado';
                    if (!($column['nullable'] ?? true) && ($column['default'] ?? null) === null) {
                        $risky[] = 'Coluna passou a obrigatória sem default: ' . $tableName . '.' . $columnName;
                    }
                }
                if (($current['default'] ?? null) !== ($column['default'] ?? null)) {
                    $changes[] = 'default alterado';
                }
                if ($changes) {
                    $columnsChanged[] = $tableName . '.' . $columnName . ' (' . implode(', ', $changes) . ')';
                }
            }

            foreach ($currentColumns as $columnName => $_) {
                if (!isset($newColumns[$columnName])) {
                    $columnsRemoved[] = $tableName . '.' . $columnName;
                    $risky[] = 'Coluna removida: ' . $tableName . '.' . $columnName;
                }
            }
        }

        foreach ($tablesRemoved as $table) {
            $risky[] = 'Tabela removida: ' . $table;
        }

        $status = empty($risky) && empty($collationWarnings) ? 'ok' : (empty($risky) ? 'warning' : 'error');
        return [
            'status' => $status,
            'message' => $status === 'ok' ? 'Estrutura SQL compatível sem riscos relevantes detectados.' : 'Estrutura SQL exige atenção antes da atualização.',
            'tables_added_count' => count($tablesAdded),
            'tables_removed_count' => count($tablesRemoved),
            'columns_added_count' => count($columnsAdded),
            'columns_removed_count' => count($columnsRemoved),
            'columns_changed_count' => count($columnsChanged),
            'risky_changes_count' => count($risky),
            'collation_warnings_count' => count($collationWarnings),
            'tables_added' => array_slice($tablesAdded, 0, 80),
            'tables_removed' => array_slice($tablesRemoved, 0, 80),
            'columns_added' => array_slice($columnsAdded, 0, 100),
            'columns_removed' => array_slice($columnsRemoved, 0, 100),
            'columns_changed' => array_slice($columnsChanged, 0, 100),
            'risky_changes' => array_slice($risky, 0, 100),
            'collation_warnings' => array_slice($collationWarnings, 0, 100),
        ];
    }

    private function isVarcharShrink(string $currentType, string $newType): bool
    {
        if (preg_match('/varchar\((\d+)\)/i', $currentType, $currentMatch) && preg_match('/varchar\((\d+)\)/i', $newType, $newMatch)) {
            return (int)$newMatch[1] < (int)$currentMatch[1];
        }
        return false;
    }

    private function shouldIgnoreComparisonPath(string $path): bool
    {
        $path = str_replace('\\', '/', ltrim($path, '/'));
        if ($path === '' || $path === 'includes/config/system_manifest.json' || $path === 'docs/project_structure_permissions.json') {
            return true;
        }

        $ignoredPrefixes = [
            '.git/',
            '.idea/',
            '.vscode/',
            'backup/',
            'includes/backups/',
            'includes/exports/',
            'includes/logs/',
            'node_modules/',
            'uploads/',
            'vendor/',
        ];

        foreach ($ignoredPrefixes as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return true;
            }
        }

        $allowed = [
            'php' => true, 'js' => true, 'css' => true, 'html' => true, 'htm' => true,
            'json' => true, 'md' => true, 'sql' => true, 'png' => true, 'jpg' => true,
            'jpeg' => true, 'gif' => true, 'svg' => true, 'webp' => true, 'ico' => true,
            'woff' => true, 'woff2' => true, 'ttf' => true, 'eot' => true,
        ];

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return !isset($allowed[$ext]);
    }

    private function isThirdPartyReferencePath(string $path): bool
    {
        $path = str_replace('\\', '/', strtolower($path));
        $prefixes = [
            'vendor/',
            'includes/js/tinymce/',
            'includes/js/chart.js',
            'includes/js/cropper/',
            'includes/css/cropper.min.css',
            'includes/classes/databasesqlexporter.php',
            'includes/phpmailer/',
        ];

        foreach ($prefixes as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    private function analyzePackageManifest(array $currentManifest, ?array $packageManifest, bool $officialPackage): array
    {
        if (!$packageManifest) {
            return [
                'provided' => false,
                'status' => $officialPackage ? 'warning' : 'limited',
                'message' => $officialPackage
                    ? 'Pacote oficial sem extrato técnico legível.'
                    : 'Pacote sem extrato técnico oficial. A análise ficou baseada em arquivos e SQL.',
            ];
        }

        $currentRoutes = $this->indexByPath($currentManifest['routes'] ?? []);
        $packageRoutes = $this->indexByPath($packageManifest['routes'] ?? []);
        $currentFeatures = $this->indexByKey($currentManifest['admin_features'] ?? []);
        $packageFeatures = $this->indexByKey($packageManifest['admin_features'] ?? []);
        $currentInventory = $currentManifest['code_inventory']['summary'] ?? [];
        $packageInventory = $packageManifest['code_inventory']['summary'] ?? [];
        $currentSymbols = $this->extractInventorySymbols($currentManifest['code_inventory']['files'] ?? []);
        $packageSymbols = $this->extractInventorySymbols($packageManifest['code_inventory']['files'] ?? []);
        $symbolDiff = $this->compareSymbolGroups($currentSymbols, $packageSymbols);
        $databaseDiff = $this->compareDatabaseObjects($currentManifest['database'] ?? [], $packageManifest['database'] ?? []);

        $routeAdded = array_values(array_diff(array_keys($packageRoutes), array_keys($currentRoutes)));
        $routeRemoved = array_values(array_diff(array_keys($currentRoutes), array_keys($packageRoutes)));
        $featureAdded = array_values(array_diff(array_keys($packageFeatures), array_keys($currentFeatures)));
        $featureRemoved = array_values(array_diff(array_keys($currentFeatures), array_keys($packageFeatures)));
        $sensitiveDelta = (int)($packageInventory['sensitive_usages'] ?? 0) - (int)($currentInventory['sensitive_usages'] ?? 0);

        $status = 'ok';
        if ($routeRemoved || $featureRemoved || $sensitiveDelta > 0 || ($symbolDiff['removed_total'] ?? 0) > 0 || ($databaseDiff['removed_total'] ?? 0) > 0) {
            $status = 'warning';
        }

        return [
            'provided' => true,
            'status' => $status,
            'message' => $status === 'ok'
                ? 'Extrato técnico do pacote oficial compatível com a versão atual.'
                : 'Extrato técnico do pacote oficial indica mudanças que merecem revisão.',
            'current_version' => $currentManifest['app']['version_label'] ?? ($currentManifest['app']['version'] ?? ''),
            'package_version' => $packageManifest['app']['version_label'] ?? ($packageManifest['app']['version'] ?? ''),
            'current_summary' => $currentInventory,
            'package_summary' => $packageInventory,
            'routes_added_count' => count($routeAdded),
            'routes_removed_count' => count($routeRemoved),
            'features_added_count' => count($featureAdded),
            'features_removed_count' => count($featureRemoved),
            'sensitive_usages_delta' => $sensitiveDelta,
            'internal_symbols' => $symbolDiff,
            'database_objects' => $databaseDiff,
            'routes_added' => array_slice($routeAdded, 0, 80),
            'routes_removed' => array_slice($routeRemoved, 0, 80),
            'features_added' => array_slice($featureAdded, 0, 80),
            'features_removed' => array_slice($featureRemoved, 0, 80),
        ];
    }

    private function extractInventorySymbols(array $files): array
    {
        $groups = [
            'php_functions' => [],
            'php_methods' => [],
            'php_classes' => [],
            'php_variables' => [],
            'js_functions' => [],
            'js_variables' => [],
        ];

        foreach ($files as $file) {
            $path = (string)($file['path'] ?? '');
            $ext = strtolower((string)($file['extension'] ?? ''));
            if ($path === '') {
                continue;
            }

            if ($ext === 'php') {
                foreach (($file['functions'] ?? []) as $name) {
                    $groups['php_functions'][$path . '::' . $name] = true;
                }
                foreach (($file['methods'] ?? []) as $name) {
                    $groups['php_methods'][$path . '::' . $name] = true;
                }
                foreach (($file['classes'] ?? []) as $name) {
                    $groups['php_classes'][$path . '::' . $name] = true;
                }
                foreach (($file['variables'] ?? []) as $name) {
                    $groups['php_variables'][$path . '::$' . $name] = true;
                }
            } elseif ($ext === 'js') {
                foreach (($file['functions'] ?? []) as $name) {
                    $groups['js_functions'][$path . '::' . $name] = true;
                }
                foreach (($file['variables'] ?? []) as $name) {
                    $groups['js_variables'][$path . '::' . $name] = true;
                }
            }
        }

        foreach ($groups as $key => $items) {
            $groups[$key] = array_keys($items);
            sort($groups[$key], SORT_NATURAL | SORT_FLAG_CASE);
        }
        return $groups;
    }

    private function compareSymbolGroups(array $currentSymbols, array $packageSymbols): array
    {
        $result = [
            'added_total' => 0,
            'removed_total' => 0,
            'changed_groups' => [],
        ];

        foreach (array_keys($currentSymbols + $packageSymbols) as $group) {
            $current = $currentSymbols[$group] ?? [];
            $package = $packageSymbols[$group] ?? [];
            $added = array_values(array_diff($package, $current));
            $removed = array_values(array_diff($current, $package));
            $result['added_total'] += count($added);
            $result['removed_total'] += count($removed);
            $result[$group] = [
                'current_count' => count($current),
                'package_count' => count($package),
                'added_count' => count($added),
                'removed_count' => count($removed),
                'added' => array_slice($added, 0, 80),
                'removed' => array_slice($removed, 0, 80),
            ];
            if ($added || $removed) {
                $result['changed_groups'][] = $group;
            }
        }

        return $result;
    }

    private function compareDatabaseObjects(array $currentDatabase, array $packageDatabase): array
    {
        $groups = [
            'views' => 'name',
            'routines' => 'type_name',
            'triggers' => 'name',
            'events' => 'name',
        ];
        $result = [
            'added_total' => 0,
            'removed_total' => 0,
            'changed_total' => 0,
            'changed_groups' => [],
        ];

        foreach ($groups as $group => $keyMode) {
            $current = $this->indexDatabaseObjectGroup($currentDatabase[$group] ?? [], $keyMode);
            $package = $this->indexDatabaseObjectGroup($packageDatabase[$group] ?? [], $keyMode);
            $added = array_values(array_diff(array_keys($package), array_keys($current)));
            $removed = array_values(array_diff(array_keys($current), array_keys($package)));
            $changed = [];
            foreach ($package as $name => $item) {
                if (isset($current[$name]) && ($current[$name]['definition_sha256'] ?? '') !== ($item['definition_sha256'] ?? '')) {
                    $changed[] = $name;
                }
            }
            $result['added_total'] += count($added);
            $result['removed_total'] += count($removed);
            $result['changed_total'] += count($changed);
            $result[$group] = [
                'current_count' => count($current),
                'package_count' => count($package),
                'added_count' => count($added),
                'removed_count' => count($removed),
                'changed_count' => count($changed),
                'added' => array_slice($added, 0, 80),
                'removed' => array_slice($removed, 0, 80),
                'changed' => array_slice($changed, 0, 80),
            ];
            if ($added || $removed || $changed) {
                $result['changed_groups'][] = $group;
            }
        }

        return $result;
    }

    private function indexDatabaseObjectGroup(array $items, string $keyMode): array
    {
        $indexed = [];
        foreach ($items as $item) {
            if (!empty($item['error'])) {
                continue;
            }
            $name = (string)($item['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $key = $keyMode === 'type_name' ? strtoupper((string)($item['type'] ?? 'ROUTINE')) . ':' . $name : $name;
            $indexed[$key] = $item;
        }
        ksort($indexed, SORT_NATURAL | SORT_FLAG_CASE);
        return $indexed;
    }

    private function indexByPath(array $items): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $path = (string)($item['path'] ?? '');
            if ($path !== '') {
                $indexed[$path] = $item;
            }
        }
        return $indexed;
    }

    private function indexByKey(array $items): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $key = (string)($item['key'] ?? '');
            if ($key !== '') {
                $indexed[$key] = $item;
            }
        }
        return $indexed;
    }

    private function runStaticChecks(array $files, string $stagingDir, array $comparison, array $sqlAnalysis, array $manifestAnalysis): array
    {
        $paths = array_column($files, 'path');
        $required = ['Index.php', 'home.php', 'admin.php', 'openticket.php', 'includes/security.php'];
        $missingRequired = array_values(array_filter($required, fn($path) => !in_array($path, $paths, true)));
        $externalRefs = [];
        $externalReferenceRefs = [];
        $windowsRefs = [];

        foreach ($files as $file) {
            if (!in_array($file['extension'], ['php', 'js', 'css', 'html', 'htm'], true)) {
                continue;
            }
            $path = (string)$file['path'];
            $content = is_readable($file['absolute_path']) ? (string)file_get_contents($file['absolute_path']) : '';
            if (preg_match_all('/https?:\/\/[^"\'\s<>)]+/i', $content, $matches)) {
                foreach ($matches[0] as $url) {
                    $ref = ['path' => $path, 'url' => $url];
                    if ($this->isThirdPartyReferencePath($path)) {
                        $externalReferenceRefs[] = $ref;
                    } else {
                        $externalRefs[] = $ref;
                    }
                }
            }
            if (preg_match('/\b[A-Za-z]:\\\\[^\\\\\r\n"\']+\\\\|\b(powershell|cmd\.exe|schtasks)\b/i', $content)) {
                if (!$this->isThirdPartyReferencePath($path) && strpos($path, 'includes/classes/SystemUpdateAnalyzer.php') !== 0 && strpos($path, 'includes/classes/SystemManifest.php') !== 0) {
                    $windowsRefs[] = $path;
                }
            }
        }

        $items = [];
        $items[] = [
            'status' => empty($missingRequired) ? 'ok' : 'error',
            'label' => 'Arquivos essenciais',
            'message' => empty($missingRequired) ? 'Arquivos essenciais presentes no pacote.' : 'Arquivos essenciais ausentes: ' . implode(', ', $missingRequired),
        ];
        $items[] = [
            'status' => ($comparison['removed_count'] ?? 0) > 0 ? 'warning' : 'ok',
            'label' => 'Remoções',
            'message' => ($comparison['removed_count'] ?? 0) . ' arquivo(s) atuais não aparecem no pacote.',
        ];
        $items[] = [
            'status' => ($comparison['critical_changed_count'] ?? 0) > 0 ? 'warning' : 'ok',
            'label' => 'Arquivos críticos',
            'message' => ($comparison['critical_changed_count'] ?? 0) . ' arquivo(s) crítico(s) alterado(s) ou removido(s).',
        ];
        $items[] = [
            'status' => ($sqlAnalysis['has_destructive_sql'] ?? false) ? 'error' : 'ok',
            'label' => 'Scripts SQL',
            'message' => ($sqlAnalysis['has_destructive_sql'] ?? false)
                ? 'Há DROP/TRUNCATE em script de migração que pode ser executado.'
                : (($sqlAnalysis['destructive_reference_count'] ?? 0) > 0
                    ? 'DROP/TRUNCATE encontrado apenas em scripts de instalação/referência. Mantido como informativo.'
                    : 'Nenhum DROP/TRUNCATE encontrado em scripts SQL.'),
        ];
        $items[] = [
            'status' => empty($externalRefs) ? 'ok' : 'warning',
            'label' => 'Acessos externos',
            'message' => empty($externalRefs)
                ? 'Nenhuma URL externa acionável encontrada nos arquivos da aplicação.'
                : count($externalRefs) . ' referência(s) externa(s) acionável(is) encontrada(s).',
            'details' => array_slice($externalRefs, 0, 20),
            'reference_count' => count($externalReferenceRefs),
        ];
        $items[] = [
            'status' => empty($windowsRefs) ? 'ok' : 'warning',
            'label' => 'Compatibilidade Linux',
            'message' => empty($windowsRefs) ? 'Nenhuma referência óbvia a Windows encontrada.' : count(array_unique($windowsRefs)) . ' arquivo(s) com referência a Windows.',
            'details' => array_slice(array_values(array_unique($windowsRefs)), 0, 20),
        ];
        $items[] = [
            'status' => $manifestAnalysis['status'] ?? 'limited',
            'label' => 'Extrato técnico',
            'message' => $manifestAnalysis['message'] ?? 'Extrato técnico não avaliado.',
        ];

        return $items;
    }

    private function calculateConfidence(array $comparison, array $sqlAnalysis, array $checks, array $schemaAnalysis, array $manifestAnalysis): array
    {
        $score = 100;
        $score -= min(25, (int)($comparison['removed_count'] ?? 0) * 2);
        $score -= min(20, (int)($comparison['critical_changed_count'] ?? 0) * 5);
        if (($sqlAnalysis['has_destructive_sql'] ?? false)) {
            $score -= 25;
        }
        if (!($schemaAnalysis['provided'] ?? false)) {
            $score -= 8;
        } else {
            $score -= min(30, (int)($schemaAnalysis['risky_changes_count'] ?? 0) * 8);
            $score -= min(10, (int)($schemaAnalysis['collation_warnings_count'] ?? 0) * 2);
            $score -= min(10, (int)($schemaAnalysis['columns_removed_count'] ?? 0) * 3);
        }
        if (($manifestAnalysis['status'] ?? 'ok') === 'warning') {
            $score -= 5;
        }
        foreach ($checks as $check) {
            if (($check['status'] ?? '') === 'error') {
                $score -= 15;
            } elseif (($check['status'] ?? '') === 'warning') {
                $score -= 5;
            }
        }
        $score = max(0, min(100, $score));

        return [
            'score' => $score,
            'label' => $score >= 85 ? 'Alta confiança' : ($score >= 70 ? 'Boa confiança com atenção' : ($score >= 50 ? 'Risco moderado' : 'Alto risco')),
        ];
    }

    private function safePackageName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($name));
        return $name ?: 'pacote_atualizacao.zip';
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório: ' . $dir);
        }
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        return strpos($path, $this->root . '/') === 0 ? substr($path, strlen($this->root) + 1) : $path;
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
