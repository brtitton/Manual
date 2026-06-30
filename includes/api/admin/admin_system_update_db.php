<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';
require_once __DIR__ . '/../../classes/DatabaseSchemaDiff.php';
require_once __DIR__ . '/../../classes/DatabaseSchemaExporter.php';
require_once __DIR__ . '/../../classes/DatabaseSqlExporter.php';

security_start_session();
security_require_system_update_json();

header('Content-Type: application/json; charset=utf-8');

// ── Download de arquivo gerado ───────────────────────────────────────────────

if (isset($_GET['download_diff'])) {
    $filename = basename((string)$_GET['download_diff']);
    if (!preg_match('/^database_diff_\d{8}_\d{6}\.sql$/', $filename)) {
        http_response_code(400); exit('Arquivo inválido');
    }
    $root = realpath(__DIR__ . '/../../..');
    $dir  = $root ? realpath($root . '/includes/exports/database_compare') : false;
    $file = $dir  ? realpath($dir . '/' . $filename) : false;
    if (!$dir || !$file || !is_file($file) || strpos(str_replace('\\', '/', $file), str_replace('\\', '/', $dir) . '/') !== 0) {
        http_response_code(404); exit('Arquivo não encontrado');
    }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

// ── Router ───────────────────────────────────────────────────────────────────

$action = trim((string)($_POST['action'] ?? ''));

try {
    $db   = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Sem conexão com o banco de dados.');
    }

    switch ($action) {

        // ── Diff: compara schema do pacote com banco atual ─────────────────
        case 'diff':
            $analysisId = (int)($_POST['analysis_id'] ?? 0);
            if ($analysisId <= 0) {
                security_json(['success' => false, 'message' => 'analysis_id inválido.'], 400);
            }

            $row = fetchAnalysis($conn, $analysisId);
            $root = realpath(__DIR__ . '/../../..');

            // Localiza o schema do pacote na pasta de staging
            $stagingPath  = $root . '/' . ltrim((string)($row['staging_path'] ?? ''), '/');
            $schemaPath   = $row['schema_path'] ?? '';
            $packageSchema = findPackageSchema($root, $stagingPath, $schemaPath);

            if (!$packageSchema) {
                security_json([
                    'success' => false,
                    'message' => 'Schema do pacote não encontrado. '
                               . 'Verifique se o pacote é oficial e contém database/schema_*.sql.',
                ], 422);
            }

            // Exporta schema do banco atual (sem dados)
            $exportDir    = $root . '/includes/exports/database_compare';
            $exporter     = new DatabaseSchemaExporter($conn, $root);
            $currentExport = $exporter->export($exportDir);
            $currentFile  = $currentExport['file'] ?? '';

            if (!is_file($currentFile)) {
                throw new RuntimeException('Falha ao exportar schema do banco atual.');
            }

            // Roda comparação
            $diff     = DatabaseSchemaDiff::compareFromFiles($currentFile, $packageSchema);
            $expectedMissing = $currentExport['expected_missing_tables'] ?? [];
            if ($expectedMissing) {
                $diff['summary']['critical'] = (int)($diff['summary']['critical'] ?? 0) + count($expectedMissing);
                $diff['summary']['review'] = (int)($diff['summary']['review'] ?? 0) + count($expectedMissing);
                $diff['sql'] = rtrim((string)($diff['sql'] ?? ''), "\r\n")
                    . "\n\n-- ============================================================================\n"
                    . "-- BLOQUEIOS DE CONSISTÊNCIA DO PROJETO\n"
                    . "-- ============================================================================\n";
                foreach ($expectedMissing as $item) {
                    $table = (string)($item['table'] ?? '-');
                    $source = (string)($item['source'] ?? 'includes/sql');
                    $diff['notes'][] = 'Tabela esperada pelo projeto ausente no banco atual: ' . $table . ' | origem: ' . $source;
                    $diff['details'][] = [
                        'type' => 'table_expected_missing_current',
                        'table' => $table,
                        'column' => '',
                        'object' => $table,
                        'production' => 'Tabela ausente no banco atual.',
                        'development' => 'Estrutura esperada pelo projeto em ' . $source,
                        'suggested_sql' => 'Aplicar estrutura de ' . $source . ' antes da atualização.',
                        'impact' => 'Bloqueia a atualização até a tabela existir no banco atual, evitando perda de preferências ou erro de runtime.',
                        'risk' => 'critical',
                        'source' => $source,
                    ];
                    $diff['sql'] .= '-- BLOQUEIO: tabela esperada ausente no banco atual: ' . $table . "\n";
                    $diff['sql'] .= '-- Origem: ' . $source . "\n";
                    $diff['sql'] .= '-- Regularize antes de aplicar qualquer ajuste de atualização modular.' . "\n";
                }
            }
            $diffFile = DatabaseSchemaDiff::saveDiffToFile($diff['sql'], $exportDir);

            audit_log($conn, 'system_update_db_diff', 'system_update', null,
                'Comparação de banco executada para análise #' . $analysisId, [
                    'analysis_id'   => $analysisId,
                    'package_schema'=> basename($packageSchema),
                    'current_schema'=> basename($currentFile),
                    'diff_file'     => basename($diffFile),
                    'summary'       => $diff['summary'],
                ]);

            security_json([
                'success'         => true,
                'message'         => 'Comparação de banco concluída.',
                'analysis_id'     => $analysisId,
                'current_schema'  => [
                    'file'  => basename($currentFile),
                    'label' => 'Banco atual exportado em ' . date('d/m/Y H:i'),
                ],
                'package_schema'  => [
                    'file'  => basename($packageSchema),
                    'label' => 'Schema incluído no pacote de atualização',
                ],
                'diff_file'       => basename($diffFile),
                'download_url'    => 'includes/api/admin/admin_system_update_db.php?download_diff=' . rawurlencode(basename($diffFile)),
                'summary'         => $diff['summary'],
                'notes'           => $diff['notes'],
                'details'         => $diff['details'],
                'expected_missing_tables' => $expectedMissing,
                'expected_missing_tables_count' => count($expectedMissing),
            ]);
            break;

        // ── Backup: dump completo do banco antes de qualquer alteração ─────
        case 'backup':
            $analysisId = (int)($_POST['analysis_id'] ?? 0);
            if ($analysisId <= 0) {
                security_json(['success' => false, 'message' => 'analysis_id inválido.'], 400);
            }

            fetchAnalysis($conn, $analysisId); // valida que a análise existe

            $root      = realpath(__DIR__ . '/../../..');
            $exportDir = $root . '/includes/exports/database_compare';

            $sqlExporter = new DatabaseSqlExporter($conn, $root);
            $backup      = $sqlExporter->export($exportDir);

            audit_log($conn, 'system_update_db_backup', 'system_update', null,
                'Backup de banco executado antes de ajuste de schema, análise #' . $analysisId, [
                    'analysis_id' => $analysisId,
                    'backup_file' => basename($backup['file'] ?? ''),
                    'size'        => $backup['size'] ?? 0,
                ]);

            $backupSize  = (int)($backup['size'] ?? 0);
            $sizeLabel   = $backupSize >= 1048576
                ? number_format($backupSize / 1048576, 2, ',', '.') . ' MB'
                : ($backupSize >= 1024 ? number_format($backupSize / 1024, 2, ',', '.') . ' KB' : $backupSize . ' B');

            security_json([
                'success'      => true,
                'message'      => 'Backup do banco concluído com sucesso.',
                'analysis_id'  => $analysisId,
                'backup_file'  => basename($backup['file'] ?? ''),
                'size_label'   => $sizeLabel,
                'generated_at' => date('d/m/Y H:i:s'),
                'relative_path'=> $backup['relative_path'] ?? '',
                'expected_missing_tables' => $backup['expected_missing_tables'] ?? [],
                'expected_missing_tables_count' => $backup['expected_missing_tables_count'] ?? 0,
                'warnings' => $backup['warnings'] ?? [],
            ]);
            break;

        // ── Apply: executa statements SQL individuais validados pelo admin ─
        case 'apply':
            $analysisId  = (int)($_POST['analysis_id'] ?? 0);
            $statements  = $_POST['statements'] ?? [];
            $confirmation = trim((string)($_POST['confirmation'] ?? ''));

            if ($analysisId <= 0) {
                security_json(['success' => false, 'message' => 'analysis_id inválido.'], 400);
            }
            if ($confirmation !== 'APLICAR') {
                security_json(['success' => false, 'message' => 'Confirmação inválida. Digite APLICAR para prosseguir.'], 403);
            }
            if (!is_array($statements) || empty($statements)) {
                security_json(['success' => false, 'message' => 'Nenhum comando SQL selecionado.'], 400);
            }

            fetchAnalysis($conn, $analysisId);

            // Valida: aceita apenas DDL seguro (sem DROP, TRUNCATE, INSERT, UPDATE, DELETE)
            $applied  = [];
            $errors   = [];
            $skipped  = [];

            foreach ($statements as $rawSql) {
                $sql = trim((string)$rawSql);
                if ($sql === '' || substr($sql, 0, 2) === '--') {
                    $skipped[] = ['sql' => $sql, 'reason' => 'Comentário ou linha vazia ignorada.'];
                    continue;
                }

                if (isDestructiveStatement($sql)) {
                    $skipped[] = ['sql' => $sql, 'reason' => 'Operação destrutiva não permitida via aplicação automática.'];
                    continue;
                }

                if (!isSafeAlterOrCreate($sql)) {
                    $skipped[] = ['sql' => $sql, 'reason' => 'Apenas ALTER TABLE e CREATE TABLE são permitidos nesta etapa.'];
                    continue;
                }

                try {
                    $conn->exec($sql);
                    $applied[] = ['sql' => $sql, 'status' => 'ok'];
                } catch (PDOException $e) {
                    $errors[] = ['sql' => $sql, 'error' => $e->getMessage()];
                }
            }

            audit_log($conn, 'system_update_db_apply', 'system_update', null,
                'Ajuste de banco aplicado, análise #' . $analysisId, [
                    'analysis_id'  => $analysisId,
                    'applied_count'=> count($applied),
                    'error_count'  => count($errors),
                    'skipped_count'=> count($skipped),
                    'applied'      => array_column($applied, 'sql'),
                    'errors'       => $errors,
                ]);

            security_json([
                'success'       => count($errors) === 0,
                'message'       => count($errors) === 0
                    ? count($applied) . ' comando(s) aplicado(s) com sucesso.'
                    : count($errors) . ' erro(s) durante a aplicação. Verifique os detalhes.',
                'analysis_id'   => $analysisId,
                'applied'       => $applied,
                'errors'        => $errors,
                'skipped'       => $skipped,
                'applied_count' => count($applied),
                'error_count'   => count($errors),
                'skipped_count' => count($skipped),
            ]);
            break;

        default:
            security_json(['success' => false, 'message' => 'Ação inválida: ' . htmlspecialchars($action)], 400);
    }

} catch (Throwable $e) {
    error_log('[admin_system_update_db.php] ' . $e->getMessage());
    security_json(['success' => false, 'message' => $e->getMessage()], 500);
}

// ── Funções auxiliares ───────────────────────────────────────────────────────

function fetchAnalysis(PDO $conn, int $id): array
{
    // Garante que a tabela existe
    $conn->exec("
        CREATE TABLE IF NOT EXISTS system_update_analyses (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            package_name VARCHAR(255) NOT NULL,
            package_path VARCHAR(500) NOT NULL,
            staging_path VARCHAR(500) NOT NULL,
            schema_path VARCHAR(500) DEFAULT NULL,
            report_path VARCHAR(500) DEFAULT NULL,
            confidence_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
            confidence_label VARCHAR(80) DEFAULT NULL,
            status ENUM('analyzed','approved','applied','rejected','rolled_back') NOT NULL DEFAULT 'analyzed',
            created_by INT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $stmt = $conn->prepare("SELECT * FROM system_update_analyses WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new RuntimeException('Análise #' . $id . ' não encontrada. Execute o upload e análise do pacote primeiro.');
    }

    return $row;
}

function findPackageSchema(string $root, string $stagingPath, string $schemaPath): ?string
{
    // 1. Tenta pelo schema_path salvo na análise
    if ($schemaPath !== '') {
        $absolute = $root . '/' . ltrim($schemaPath, '/');
        if (is_file($absolute)) return str_replace('\\', '/', $absolute);
    }

    // 2. Tenta na pasta official/database/ (pacote oficial)
    $officialDir = $stagingPath . '/../package/official/database';
    $found = glob(str_replace('\\', '/', realpath($officialDir) ?: $officialDir) . '/schema_*.sql');
    if ($found) return str_replace('\\', '/', $found[0]);

    // 3. Tenta na pasta de staging diretamente
    $found = glob(str_replace('\\', '/', $stagingPath) . '/database/schema_*.sql');
    if ($found) return str_replace('\\', '/', $found[0]);

    // 4. Tenta um nível acima do staging (base do update)
    $base  = dirname($stagingPath);
    $found = glob($base . '/package/official/database/schema_*.sql');
    if ($found) return str_replace('\\', '/', $found[0]);

    return null;
}

function isDestructiveStatement(string $sql): bool
{
    return (bool)preg_match('/^\s*(DROP\s+TABLE|DROP\s+DATABASE|TRUNCATE\s+TABLE|DELETE\s+FROM|UPDATE\s+\w)/i', $sql);
}

function isSafeAlterOrCreate(string $sql): bool
{
    return (bool)preg_match('/^\s*(ALTER\s+TABLE|CREATE\s+TABLE)/i', $sql);
}
