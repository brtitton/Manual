<?php
require_once __DIR__ . '/ProjectArchiveExporter.php';
require_once __DIR__ . '/DatabaseSqlExporter.php';
require_once __DIR__ . '/SystemManifest.php';
require_once __DIR__ . '/AppSettings.php';
require_once __DIR__ . '/ModuleMapper.php';

class SystemUpdatePreparation
{
    private string $root;
    private PDO $conn;

    public function __construct(PDO $conn, ?string $root = null)
    {
        $real = $root ? realpath($root) : realpath(__DIR__ . '/../..');
        if (!$real || !is_dir($real)) {
            throw new RuntimeException('Diretório do projeto inválido.');
        }
        $this->conn = $conn;
        $this->root = rtrim(str_replace('\\', '/', $real), '/');
        $this->ensureSchema();
    }

    public function prepareByAnalysisId(int $analysisId, int $userId = 0): array
    {
        if ($analysisId <= 0) {
            throw new RuntimeException('Análise inválida para preparação.');
        }

        $analysis = $this->loadAnalysis($analysisId);
        $reportPath = $this->resolveProjectPath((string)($analysis['report_path'] ?? ''));
        if (!$reportPath || !is_file($reportPath)) {
            throw new RuntimeException('Relatório da análise não encontrado.');
        }

        $report = json_decode((string)file_get_contents($reportPath), true);
        if (!is_array($report) || empty($report['success'])) {
            throw new RuntimeException('Relatório da análise está inválido.');
        }

        $preinstall = $report['preinstall_plan'] ?? [];
        if (($preinstall['status'] ?? '') === 'blocked' || !empty($preinstall['blockers'])) {
            throw new RuntimeException('A preparação foi bloqueada pelo plano de pré-instalação.');
        }

        $baseDir = dirname($reportPath);
        $backupDir = $baseDir . '/backups';
        $projectBackupDir = $backupDir . '/project';
        $databaseBackupDir = $backupDir . '/database';
        $this->ensureDir($projectBackupDir);
        $this->ensureDir($databaseBackupDir);

        $projectBackup = (new ProjectArchiveExporter($this->root))->export($projectBackupDir);
        $databaseBackup = (new DatabaseSqlExporter($this->conn, $this->root))->export($databaseBackupDir);
        $currentManifest = (new SystemManifest($this->conn, $this->root))->generateAndSave('system_update_prepare');

        $simulationPlan = $this->buildSimulationPlan($analysisId, $report, $projectBackup, $databaseBackup, $currentManifest);
        $simulationFile = $baseDir . '/application_simulation_plan.json';
        $json = json_encode($simulationPlan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($simulationFile, $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível gravar o plano de simulação.');
        }

        $stmt = $this->conn->prepare("
            UPDATE system_update_analyses
            SET status = 'approved'
            WHERE id = :id
        ");
        $stmt->execute([':id' => $analysisId]);

        return [
            'success' => true,
            'analysis_id' => $analysisId,
            'status' => 'prepared_simulation',
            'message' => 'Primeiro ciclo preparado com backups e simulação. Nenhum arquivo de produção foi alterado.',
            'generated_at' => date('Y-m-d H:i:s'),
            'backup' => [
                'project' => [
                    'path' => $projectBackup['relative_path'] ?? '',
                    'filename' => $projectBackup['filename'] ?? '',
                    'size' => (int)($projectBackup['size'] ?? 0),
                    'size_label' => $this->formatBytes((int)($projectBackup['size'] ?? 0)),
                ],
                'database' => [
                    'path' => $databaseBackup['relative_path'] ?? '',
                    'filename' => $databaseBackup['filename'] ?? '',
                    'size' => (int)($databaseBackup['size'] ?? 0),
                    'size_label' => $this->formatBytes((int)($databaseBackup['size'] ?? 0)),
                ],
            ],
            'simulation' => [
                'path' => $this->relativePath($simulationFile),
                'copy_files_count' => count($simulationPlan['file_plan']['copy_files'] ?? []),
                'review_removals_count' => count($simulationPlan['file_plan']['review_removals'] ?? []),
                'sql_review_count' => count($simulationPlan['database_plan']['sql_scripts_for_review'] ?? []),
            ],
            'current_manifest' => [
                'path' => $currentManifest['path'] ?? '',
                'download_url' => $currentManifest['download_url'] ?? '',
            ],
        ];
    }

    public function createControlledEnvironmentByAnalysisId(int $analysisId, int $userId = 0): array
    {
        $context = $this->loadReportContext($analysisId);
        $report = $context['report'];
        $baseDir = $context['base_dir'];
        $stagingBase = $this->resolveStagingBase($report);

        $controlledBase = $baseDir . '/controlled_environment';
        $projectDir = $controlledBase . '/project';
        $this->removeDirectoryInside($projectDir, $baseDir);
        $this->ensureDir($projectDir);

        $copiedCurrent = $this->copyDirectoryFiltered($this->root, $projectDir, true);
        $overlaidPackage = $this->copyDirectoryFiltered($stagingBase, $projectDir, false);

        $manifest = [
            'generated_at' => date('Y-m-d H:i:s'),
            'analysis_id' => $analysisId,
            'mode' => 'controlled_environment',
            'production_changes_executed' => false,
            'project_path' => $this->relativePath($projectDir),
            'staging_source' => $this->relativePath($stagingBase),
            'current_files_copied' => $copiedCurrent,
            'package_files_overlaid' => $overlaidPackage,
            'instructions' => [
                'Este diretório é uma montagem técnica para inspeção e testes manuais.',
                'Nenhum arquivo do projeto ativo foi alterado nesta etapa.',
                'Use este ambiente para conferir estrutura, arquivos novos e pontos críticos antes da aplicação real.',
            ],
        ];

        $manifestFile = $controlledBase . '/controlled_environment_manifest.json';
        $this->writeJson($manifestFile, $manifest, 'Não foi possível gravar o manifesto do ambiente controlado.');

        $readmeFile = $controlledBase . '/README_AMBIENTE_CONTROLADO.md';
        $readme = "# Ambiente controlado de atualização\n\n"
            . "- Análise: #{$analysisId}\n"
            . "- Gerado em: " . date('Y-m-d H:i:s') . "\n"
            . "- Projeto montado: `" . $this->relativePath($projectDir) . "`\n"
            . "- Origem staging: `" . $this->relativePath($stagingBase) . "`\n\n"
            . "Este ambiente não altera a produção. Ele combina a versão atual com os arquivos do pacote para revisão técnica antes da aplicação controlada.\n";
        if (file_put_contents($readmeFile, $readme, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível gravar o README do ambiente controlado.');
        }

        $stmt = $this->conn->prepare("
            UPDATE system_update_analyses
            SET status = 'controlled_environment',
                controlled_environment_path = :path
            WHERE id = :id
        ");
        $stmt->execute([
            ':path' => $this->relativePath($projectDir),
            ':id' => $analysisId,
        ]);

        return [
            'success' => true,
            'analysis_id' => $analysisId,
            'status' => 'controlled_environment',
            'message' => 'Ambiente controlado criado. Nenhum arquivo de produção foi alterado.',
            'generated_at' => date('Y-m-d H:i:s'),
            'controlled_environment' => [
                'path' => $this->relativePath($projectDir),
                'manifest_path' => $this->relativePath($manifestFile),
                'readme_path' => $this->relativePath($readmeFile),
                'current_files_copied' => $copiedCurrent,
                'package_files_overlaid' => $overlaidPackage,
            ],
        ];
    }

    public function applyControlledByAnalysisId(int $analysisId, int $userId = 0, string $confirmation = ''): array
    {
        if (strtoupper(trim($confirmation)) !== 'APLICAR') {
            throw new RuntimeException('Confirmação inválida. Digite APLICAR para executar a aplicação controlada.');
        }

        $maintenance = AppSettings::getBool($this->conn, 'system_maintenance_enabled', false);
        if (!$maintenance) {
            throw new RuntimeException('Ative o modo manutenção antes de aplicar a atualização.');
        }

        $context = $this->loadReportContext($analysisId);
        $analysis = $context['analysis'];
        if (!in_array((string)($analysis['status'] ?? ''), ['controlled_environment', 'approved'], true)) {
            throw new RuntimeException('Crie o ambiente controlado antes de aplicar a atualização.');
        }

        $report = $context['report'];
        $preinstall = $report['preinstall_plan'] ?? [];
        if (($preinstall['status'] ?? '') === 'blocked' || !empty($preinstall['blockers'])) {
            throw new RuntimeException('A aplicação foi bloqueada pelo plano de pré-instalação.');
        }

        $baseDir = $context['base_dir'];
        $stagingBase = $this->resolveStagingBase($report);
        $rollbackDir = $baseDir . '/rollback_' . date('Ymd_His');
        $originalFilesDir = $rollbackDir . '/original_files';
        $this->ensureDir($originalFilesDir);

        $projectBackupDir = $rollbackDir . '/project_backup';
        $databaseBackupDir = $rollbackDir . '/database_backup';
        $this->ensureDir($projectBackupDir);
        $this->ensureDir($databaseBackupDir);
        $projectBackup = (new ProjectArchiveExporter($this->root))->export($projectBackupDir);
        $databaseBackup = (new DatabaseSqlExporter($this->conn, $this->root))->export($databaseBackupDir);

        $appliedFiles = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($stagingBase, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $source = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($source, strlen(str_replace('\\', '/', $stagingBase))), '/');
            if ($relative === '' || $this->shouldSkipOperationalPath($relative)) {
                continue;
            }

            $target = $this->root . '/' . $relative;
            if ($item->isDir()) {
                $this->ensureDir($target);
                continue;
            }
            if (!$item->isFile() || !is_readable($source)) {
                continue;
            }

            $rollbackOriginal = $originalFilesDir . '/' . $relative;
            $existedBefore = is_file($target);
            if ($existedBefore) {
                $this->ensureDir(dirname($rollbackOriginal));
                if (!copy($target, $rollbackOriginal)) {
                    throw new RuntimeException('Não foi possível preservar arquivo original para retorno: ' . $relative);
                }
            }

            $this->ensureDir(dirname($target));
            if (!copy($source, $target)) {
                throw new RuntimeException('Não foi possível aplicar arquivo: ' . $relative);
            }

            $appliedFiles[] = [
                'path' => $relative,
                'existed_before' => $existedBefore,
                'original_backup' => $existedBefore ? $this->relativePath($rollbackOriginal) : null,
                'package_sha256' => hash_file('sha256', $source) ?: '',
                'applied_sha256' => hash_file('sha256', $target) ?: '',
            ];
        }

        $rollbackPlan = [
            'generated_at' => date('Y-m-d H:i:s'),
            'analysis_id' => $analysisId,
            'mode' => 'controlled_apply',
            'project_backup' => $projectBackup['relative_path'] ?? '',
            'database_backup' => $databaseBackup['relative_path'] ?? '',
            'original_files_dir' => $this->relativePath($originalFilesDir),
            'applied_files' => $appliedFiles,
            'database_restore_note' => 'O SQL completo foi preservado para retorno manual/assistido. Nenhum SQL da atualização foi executado automaticamente.',
        ];
        $rollbackPlanFile = $rollbackDir . '/rollback_plan.json';
        $this->writeJson($rollbackPlanFile, $rollbackPlan, 'Não foi possível gravar o plano de retorno.');

        $stmt = $this->conn->prepare("
            UPDATE system_update_analyses
            SET status = 'applied',
                rollback_plan_path = :rollback_plan_path,
                applied_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            ':rollback_plan_path' => $this->relativePath($rollbackPlanFile),
            ':id' => $analysisId,
        ]);

        return [
            'success' => true,
            'analysis_id' => $analysisId,
            'status' => 'applied',
            'message' => 'Aplicação controlada concluída. Arquivos foram atualizados; SQL não foi executado automaticamente.',
            'generated_at' => date('Y-m-d H:i:s'),
            'applied' => [
                'files_count' => count($appliedFiles),
                'rollback_plan_path' => $this->relativePath($rollbackPlanFile),
                'project_backup' => $projectBackup['relative_path'] ?? '',
                'database_backup' => $databaseBackup['relative_path'] ?? '',
            ],
        ];
    }

    public function rollbackByAnalysisId(int $analysisId, int $userId = 0, string $confirmation = ''): array
    {
        if (strtoupper(trim($confirmation)) !== 'VOLTAR') {
            throw new RuntimeException('Confirmação inválida. Digite VOLTAR para executar o retorno dos arquivos.');
        }

        $analysis = $this->loadAnalysis($analysisId);
        $rollbackPlanPath = $this->resolveProjectPath((string)($analysis['rollback_plan_path'] ?? ''));
        if (!$rollbackPlanPath || !is_file($rollbackPlanPath)) {
            throw new RuntimeException('Plano de retorno não encontrado para esta análise.');
        }

        $plan = json_decode((string)file_get_contents($rollbackPlanPath), true);
        if (!is_array($plan) || empty($plan['applied_files'])) {
            throw new RuntimeException('Plano de retorno inválido.');
        }

        $restored = 0;
        $removed = 0;
        foreach (array_reverse($plan['applied_files']) as $file) {
            $relative = (string)($file['path'] ?? '');
            if ($relative === '' || $this->shouldSkipOperationalPath($relative)) {
                continue;
            }
            $target = $this->root . '/' . $relative;
            if (!empty($file['existed_before'])) {
                $original = $this->resolveProjectPath((string)($file['original_backup'] ?? ''));
                if (!$original || !is_file($original)) {
                    throw new RuntimeException('Arquivo original ausente para retorno: ' . $relative);
                }
                $this->ensureDir(dirname($target));
                if (!copy($original, $target)) {
                    throw new RuntimeException('Não foi possível restaurar arquivo: ' . $relative);
                }
                $restored++;
            } elseif (is_file($target)) {
                if (!unlink($target)) {
                    throw new RuntimeException('Não foi possível remover arquivo criado na atualização: ' . $relative);
                }
                $removed++;
            }
        }

        $stmt = $this->conn->prepare("
            UPDATE system_update_analyses
            SET status = 'rolled_back',
                rolled_back_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([':id' => $analysisId]);

        return [
            'success' => true,
            'analysis_id' => $analysisId,
            'status' => 'rolled_back',
            'message' => 'Retorno de arquivos concluído. Confira o backup SQL caso tenha executado scripts de banco manualmente.',
            'generated_at' => date('Y-m-d H:i:s'),
            'rollback' => [
                'restored_files' => $restored,
                'removed_files' => $removed,
                'rollback_plan_path' => $this->relativePath($rollbackPlanPath),
                'database_backup' => $plan['database_backup'] ?? '',
            ],
        ];
    }

    private function loadAnalysis(int $analysisId): array
    {
        $stmt = $this->conn->prepare("SELECT * FROM system_update_analyses WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $analysisId]);
        $analysis = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$analysis) {
            throw new RuntimeException('Análise não encontrada.');
        }
        return $analysis;
    }

    private function loadReportContext(int $analysisId): array
    {
        if ($analysisId <= 0) {
            throw new RuntimeException('Análise inválida.');
        }

        $analysis = $this->loadAnalysis($analysisId);
        $reportPath = $this->resolveProjectPath((string)($analysis['report_path'] ?? ''));
        if (!$reportPath || !is_file($reportPath)) {
            throw new RuntimeException('Relatório da análise não encontrado.');
        }

        $report = json_decode((string)file_get_contents($reportPath), true);
        if (!is_array($report) || empty($report['success'])) {
            throw new RuntimeException('Relatório da análise está inválido.');
        }

        return [
            'analysis' => $analysis,
            'report' => $report,
            'report_path' => $reportPath,
            'base_dir' => dirname($reportPath),
        ];
    }

    private function resolveStagingBase(array $report): string
    {
        $stagingPath = $this->resolveProjectPath((string)($report['staging']['path'] ?? ''));
        if (!$stagingPath || !is_dir($stagingPath)) {
            throw new RuntimeException('Staging da análise não encontrado.');
        }

        $rootPrefix = trim((string)($report['package']['root_prefix'] ?? ''), '/');
        $candidate = $rootPrefix !== '' ? $stagingPath . '/' . $rootPrefix : $stagingPath;
        return is_dir($candidate) ? str_replace('\\', '/', $candidate) : $stagingPath;
    }

    private function ensureSchema(): void
    {
        $this->conn->exec("
            CREATE TABLE IF NOT EXISTS system_update_analyses (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                package_name VARCHAR(255) NOT NULL,
                package_path VARCHAR(500) NOT NULL,
                staging_path VARCHAR(500) NOT NULL,
                schema_path VARCHAR(500) DEFAULT NULL,
                report_path VARCHAR(500) DEFAULT NULL,
                confidence_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                confidence_label VARCHAR(80) DEFAULT NULL,
                status ENUM('analyzed','approved','controlled_environment','applied','rejected','rolled_back') NOT NULL DEFAULT 'analyzed',
                controlled_environment_path VARCHAR(500) DEFAULT NULL,
                rollback_plan_path VARCHAR(500) DEFAULT NULL,
                applied_at DATETIME DEFAULT NULL,
                rolled_back_at DATETIME DEFAULT NULL,
                created_by INT DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_system_update_analyses_status (status),
                KEY idx_system_update_analyses_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        $this->conn->exec("
            ALTER TABLE system_update_analyses
            MODIFY status ENUM('analyzed','approved','controlled_environment','applied','rejected','rolled_back') NOT NULL DEFAULT 'analyzed'
        ");

        $columns = $this->conn->query("SHOW COLUMNS FROM system_update_analyses")->fetchAll(PDO::FETCH_COLUMN, 0);
        $addColumns = [
            'controlled_environment_path' => "ALTER TABLE system_update_analyses ADD COLUMN controlled_environment_path VARCHAR(500) DEFAULT NULL AFTER status",
            'rollback_plan_path' => "ALTER TABLE system_update_analyses ADD COLUMN rollback_plan_path VARCHAR(500) DEFAULT NULL AFTER controlled_environment_path",
            'applied_at' => "ALTER TABLE system_update_analyses ADD COLUMN applied_at DATETIME DEFAULT NULL AFTER rollback_plan_path",
            'rolled_back_at' => "ALTER TABLE system_update_analyses ADD COLUMN rolled_back_at DATETIME DEFAULT NULL AFTER applied_at",
        ];
        foreach ($addColumns as $column => $sql) {
            if (!in_array($column, $columns, true)) {
                $this->conn->exec($sql);
            }
        }
    }

    public function applyModuleByAnalysisId(int $analysisId, int $userId = 0, string $moduleId = '', string $confirmation = ''): array
    {
        if (strtoupper(trim($confirmation)) !== 'APLICAR') {
            throw new RuntimeException('Confirmação inválida. Digite APLICAR para executar.');
        }
        if ($moduleId === '') {
            throw new RuntimeException('Módulo não especificado.');
        }

        $maintenance = AppSettings::getBool($this->conn, 'system_maintenance_enabled', false);
        if (!$maintenance) {
            throw new RuntimeException('Ative o modo manutenção antes de aplicar módulos.');
        }

        $context = $this->loadReportContext($analysisId);
        $report = $context['report'];
        $baseDir = $context['base_dir'];
        $stagingBase = $this->resolveStagingBase($report);

        $moduleBreakdown = $report['module_breakdown'] ?? null;
        if (!$moduleBreakdown) {
            throw new RuntimeException('Relatório não possui breakdown por módulo. Gere um novo pacote com a versão atualizada do sistema.');
        }

        // Encontra os arquivos do módulo solicitado
        $moduleFiles = [];
        foreach (($moduleBreakdown['modules'] ?? []) as $mod) {
            if ((string)($mod['module_id'] ?? '') === $moduleId) {
                $moduleFiles = $mod['files'] ?? [];
                break;
            }
        }

        if (empty($moduleFiles)) {
            throw new RuntimeException("Módulo '{$moduleId}' não encontrado ou sem arquivos no pacote.");
        }

        // Prepara diretório de rollback para este módulo
        $rollbackDir = $baseDir . '/rollback_module_' . $moduleId . '_' . date('Ymd_His');
        $originalFilesDir = $rollbackDir . '/original_files';
        $this->ensureDir($originalFilesDir);

        // Backup rápido do banco antes de alterar arquivos críticos
        $databaseBackupDir = $rollbackDir . '/database_backup';
        $this->ensureDir($databaseBackupDir);
        $databaseBackup = (new DatabaseSqlExporter($this->conn, $this->root))->export($databaseBackupDir);

        $appliedFiles = [];
        $skippedFiles = [];
        $errorFiles   = [];

        foreach ($moduleFiles as $fileEntry) {
            $relativePath = (string)($fileEntry['path'] ?? '');
            $fileStatus   = (string)($fileEntry['status'] ?? 'changed');

            if ($relativePath === '' || $this->shouldSkipOperationalPath($relativePath)) {
                $skippedFiles[] = ['path' => $relativePath, 'reason' => 'path operacional ou vazio'];
                continue;
            }

            $sourcePath = $stagingBase . '/' . $relativePath;
            $targetPath = $this->root . '/' . $relativePath;

            if ($fileStatus === 'removed') {
                // Arquivo removido: apenas registra para revisão manual (não remove automaticamente)
                $skippedFiles[] = ['path' => $relativePath, 'reason' => 'arquivo removido — requer remoção manual'];
                continue;
            }

            if (!is_file($sourcePath) || !is_readable($sourcePath)) {
                $errorFiles[] = ['path' => $relativePath, 'reason' => 'arquivo não encontrado no staging'];
                continue;
            }

            // Preserva arquivo atual para rollback
            $rollbackOriginal = $originalFilesDir . '/' . $relativePath;
            $existedBefore = is_file($targetPath);
            if ($existedBefore) {
                $this->ensureDir(dirname($rollbackOriginal));
                if (!copy($targetPath, $rollbackOriginal)) {
                    throw new RuntimeException('Não foi possível preservar arquivo para rollback: ' . $relativePath);
                }
            }

            $this->ensureDir(dirname($targetPath));
            if (!copy($sourcePath, $targetPath)) {
                throw new RuntimeException('Não foi possível aplicar arquivo: ' . $relativePath);
            }

            $appliedFiles[] = [
                'path'            => $relativePath,
                'status'          => $fileStatus,
                'existed_before'  => $existedBefore,
                'original_backup' => $existedBefore ? $this->relativePath($rollbackOriginal) : null,
                'applied_sha256'  => hash_file('sha256', $targetPath) ?: '',
            ];
        }

        $rollbackPlan = [
            'generated_at'      => date('Y-m-d H:i:s'),
            'analysis_id'       => $analysisId,
            'module_id'         => $moduleId,
            'mode'              => 'module_apply',
            'database_backup'   => $databaseBackup['relative_path'] ?? '',
            'original_files_dir'=> $this->relativePath($originalFilesDir),
            'applied_files'     => $appliedFiles,
            'skipped_files'     => $skippedFiles,
            'error_files'       => $errorFiles,
        ];
        $rollbackPlanFile = $rollbackDir . '/rollback_plan_module_' . $moduleId . '.json';
        $this->writeJson($rollbackPlanFile, $rollbackPlan, 'Não foi possível gravar plano de rollback do módulo.');

        return [
            'success'       => empty($errorFiles),
            'analysis_id'   => $analysisId,
            'module_id'     => $moduleId,
            'status'        => 'module_applied',
            'message'       => empty($errorFiles)
                ? "Módulo '{$moduleId}' aplicado com sucesso (" . count($appliedFiles) . " arquivo(s))."
                : count($errorFiles) . " erro(s) durante a aplicação do módulo '{$moduleId}'.",
            'generated_at'  => date('Y-m-d H:i:s'),
            'applied_count' => count($appliedFiles),
            'skipped_count' => count($skippedFiles),
            'error_count'   => count($errorFiles),
            'applied_files' => $appliedFiles,
            'skipped_files' => $skippedFiles,
            'error_files'   => $errorFiles,
            'rollback_plan' => $this->relativePath($rollbackPlanFile),
            'database_backup' => $databaseBackup['relative_path'] ?? '',
        ];
    }

    private function buildSimulationPlan(int $analysisId, array $report, array $projectBackup, array $databaseBackup, array $currentManifest): array
    {
        $comparison = $report['comparison'] ?? [];
        $sql = $report['sql_analysis'] ?? [];
        $schema = $report['schema_analysis'] ?? [];
        $preinstall = $report['preinstall_plan'] ?? [];

        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'phase' => 'Fase 5 - Primeiro ciclo controlado',
            'mode' => 'simulation_only',
            'analysis_id' => $analysisId,
            'source_package' => $report['package']['original_name'] ?? '',
            'staging_path' => $report['staging']['path'] ?? '',
            'preinstall_status' => $preinstall['status'] ?? '',
            'production_changes_executed' => false,
            'backups' => [
                'project' => $projectBackup['relative_path'] ?? '',
                'database' => $databaseBackup['relative_path'] ?? '',
                'current_manifest' => $currentManifest['path'] ?? '',
            ],
            'file_plan' => [
                'copy_files' => array_values(array_unique(array_merge($comparison['added'] ?? [], $comparison['changed'] ?? []))),
                'changed_details' => $comparison['changed_details'] ?? [],
                'review_removals' => $comparison['removed'] ?? [],
                'critical_changed' => $comparison['critical_changed'] ?? [],
                'notes' => [
                    'Arquivos novos/alterados seriam copiados do staging para o projeto ativo em fase futura.',
                    'Arquivos removidos não serão apagados automaticamente; precisam de aprovação explícita.',
                ],
            ],
            'database_plan' => [
                'schema_status' => $schema['status'] ?? 'limited',
                'risky_changes' => $schema['risky_changes'] ?? [],
                'collation_warnings' => $schema['collation_warnings'] ?? [],
                'sql_scripts_for_review' => array_values(array_filter($sql['scripts'] ?? [], fn($script) => ($script['category'] ?? '') === 'migration')),
                'notes' => [
                    'Nenhum SQL foi executado neste ciclo.',
                    'Scripts de migração são separados apenas para revisão técnica.',
                ],
            ],
            'next_steps' => [
                'Conferir backups gerados.',
                'Conferir arquivos que seriam copiados.',
                'Conferir scripts SQL de migração.',
                'Somente depois liberar fase de aplicação real com rollback.',
            ],
        ];
    }

    private function resolveProjectPath(string $relative): ?string
    {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        if ($relative === '' || strpos($relative, '../') !== false) {
            return null;
        }
        $path = realpath($this->root . '/' . $relative);
        if (!$path) {
            return null;
        }
        $path = str_replace('\\', '/', $path);
        return strpos($path, $this->root . '/') === 0 ? $path : null;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório: ' . $dir);
        }
    }

    private function copyDirectoryFiltered(string $sourceDir, string $targetDir, bool $skipOperational): int
    {
        $sourceDir = rtrim(str_replace('\\', '/', $sourceDir), '/');
        $targetDir = rtrim(str_replace('\\', '/', $targetDir), '/');
        $count = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $source = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($source, strlen($sourceDir)), '/');
            if ($relative === '' || ($skipOperational && $this->shouldSkipOperationalPath($relative))) {
                continue;
            }
            $target = $targetDir . '/' . $relative;
            if ($item->isDir()) {
                $this->ensureDir($target);
                continue;
            }
            if (!$item->isFile() || !is_readable($source)) {
                continue;
            }
            $this->ensureDir(dirname($target));
            if (!copy($source, $target)) {
                throw new RuntimeException('Não foi possível copiar arquivo para ambiente controlado: ' . $relative);
            }
            $count++;
        }

        return $count;
    }

    private function shouldSkipOperationalPath(string $relative): bool
    {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        if ($relative === '' || strpos($relative, '../') !== false || preg_match('#(^|/)\.\.($|/)#', $relative)) {
            return true;
        }

        $prefixes = [
            '.git/',
            '.codex/',
            'codex/',
            'includes/exports/',
            'includes/logs/',
            'includes/backups/',
            'backup/scheduled/',
            'uploads/',
            'node_modules/',
        ];
        foreach ($prefixes as $prefix) {
            if (strpos($relative . '/', $prefix) === 0) {
                return true;
            }
        }

        if (preg_match('#(^|/)(Thumbs\.db|desktop\.ini)$#i', $relative)) {
            return true;
        }

        return false;
    }

    private function removeDirectoryInside(string $dir, string $allowedBase): void
    {
        $dir = str_replace('\\', '/', $dir);
        $allowedBase = rtrim(str_replace('\\', '/', $allowedBase), '/');
        if (!is_dir($dir)) {
            return;
        }
        if (strpos($dir, $allowedBase . '/') !== 0) {
            throw new RuntimeException('Diretório de remoção fora da área permitida.');
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if ($item->isDir()) {
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function writeJson(string $path, array $data, string $errorMessage): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($path, $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException($errorMessage);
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
