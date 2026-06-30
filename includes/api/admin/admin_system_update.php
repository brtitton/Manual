<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/SystemUpdateAnalyzer.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_system_update_json();

if (isset($_GET['download_report'])) {
    $analysisDir = basename((string)$_GET['download_report']);
    if (!preg_match('/^update_\d{8}_\d{6}$/', $analysisDir)) {
        http_response_code(400);
        exit('Relatório inválido');
    }

    $root = realpath(__DIR__ . '/../../..');
    $base = $root ? realpath($root . '/includes/exports/system_updates') : false;
    $file = $base ? realpath($base . '/' . $analysisDir . '/analysis_report.json') : false;

    if (!$base || !$file || !is_file($file) || strpos(str_replace('\\', '/', $file), str_replace('\\', '/', $base) . '/') !== 0) {
        http_response_code(404);
        exit('Relatório não encontrado');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . $analysisDir . '_analysis_report.json"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

if (isset($_GET['download_plan'])) {
    $analysisDir = basename((string)$_GET['download_plan']);
    if (!preg_match('/^update_\d{8}_\d{6}$/', $analysisDir)) {
        http_response_code(400);
        exit('Plano inválido');
    }

    $root = realpath(__DIR__ . '/../../..');
    $base = $root ? realpath($root . '/includes/exports/system_updates') : false;
    $file = $base ? realpath($base . '/' . $analysisDir . '/preinstall_plan.json') : false;

    if (!$base || !$file || !is_file($file) || strpos(str_replace('\\', '/', $file), str_replace('\\', '/', $base) . '/') !== 0) {
        http_response_code(404);
        exit('Plano não encontrado');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . $analysisDir . '_preinstall_plan.json"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

function ensureSystemUpdateAnalyses(PDO $conn): void
{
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
            PRIMARY KEY (id),
            KEY idx_system_update_analyses_status (status),
            KEY idx_system_update_analyses_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $columns = $conn->query("SHOW COLUMNS FROM system_update_analyses")->fetchAll(PDO::FETCH_COLUMN, 0);
    if (!in_array('schema_path', $columns, true)) {
        $conn->exec("ALTER TABLE system_update_analyses ADD COLUMN schema_path VARCHAR(500) DEFAULT NULL AFTER staging_path");
    }
}

try {
    if (empty($_FILES['update_package']) || !is_array($_FILES['update_package'])) {
        security_json(['success' => false, 'message' => 'Selecione um pacote .zip para análise.'], 400);
    }

    $analyzer = new SystemUpdateAnalyzer();
    $schemaFile = (!empty($_FILES['update_schema']) && is_array($_FILES['update_schema'])) ? $_FILES['update_schema'] : null;
    $report = $analyzer->analyzeUploadedPackage($_FILES['update_package'], (int)($_SESSION['user_id'] ?? 0), $schemaFile);

    try {
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            ensureSystemUpdateAnalyses($conn);
            $stmt = $conn->prepare("
                INSERT INTO system_update_analyses
                    (package_name, package_path, staging_path, schema_path, report_path, confidence_score, confidence_label, status, created_by)
                VALUES
                    (:package_name, :package_path, :staging_path, :schema_path, :report_path, :confidence_score, :confidence_label, 'analyzed', :created_by)
            ");
            $stmt->execute([
                ':package_name' => $report['package']['original_name'] ?? '',
                ':package_path' => $report['package']['stored_path'] ?? '',
                ':staging_path' => $report['staging']['path'] ?? '',
                ':schema_path' => $report['schema_analysis']['file']['stored_path'] ?? null,
                ':report_path' => $report['report_path'] ?? '',
                ':confidence_score' => (int)($report['confidence']['score'] ?? 0),
                ':confidence_label' => $report['confidence']['label'] ?? '',
                ':created_by' => (int)($_SESSION['user_id'] ?? 0) ?: null,
            ]);
            $report['analysis_id'] = (int)$conn->lastInsertId();

            audit_log($conn, 'system_update_analyze', 'system_update', null, 'Pacote de atualização analisado.', [
                'package' => $report['package']['original_name'] ?? '',
                'score' => $report['confidence']['score'] ?? null,
                'label' => $report['confidence']['label'] ?? '',
                'report_path' => $report['report_path'] ?? '',
                'schema_provided' => $report['schema_analysis']['provided'] ?? false,
                'analysis_id' => $report['analysis_id'] ?? null,
            ]);
        }
    } catch (Throwable $auditError) {
        error_log('[AUDIT] Falha ao auditar análise de atualização: ' . $auditError->getMessage());
    }

    security_json($report);
} catch (Throwable $e) {
    error_log('Erro na análise de atualização do sistema: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
