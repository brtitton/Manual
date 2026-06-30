<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/SystemUpdatePreparation.php';
require_once __DIR__ . '/../../audit.php';

security_require_system_update_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco de dados.');
    }

    $action = (string)($_POST['action'] ?? 'prepare');
    $userId = (int)($_SESSION['user_id'] ?? 0);

    if ($action === 'maintenance_on' || $action === 'maintenance_off') {
        $enabled = $action === 'maintenance_on';
        AppSettings::set(
            $conn,
            'system_maintenance_enabled',
            $enabled ? '1' : '0',
            'system_update',
            'Modo manutenção controlado pela atualização do sistema.',
            $userId ?: null
        );
        AppSettings::set(
            $conn,
            'system_maintenance_message',
            'Estamos aplicando uma atualização programada. O acesso será liberado assim que a manutenção for concluída.',
            'system_update',
            'Mensagem exibida durante manutenção.',
            $userId ?: null
        );

        audit_log($conn, $enabled ? 'system_maintenance_on' : 'system_maintenance_off', 'system_update', null, $enabled ? 'Modo manutenção ativado.' : 'Modo manutenção desativado.', [
            'user_id' => $userId,
        ]);

        security_json([
            'success' => true,
            'maintenance_enabled' => $enabled,
            'message' => $enabled ? 'Modo manutenção ativado.' : 'Modo manutenção desativado.',
        ]);
    }

    $analysisId = (int)($_POST['analysis_id'] ?? 0);
    $preparer = new SystemUpdatePreparation($conn);

    if ($action === 'prepare') {
        $result = $preparer->prepareByAnalysisId($analysisId, $userId);

        audit_log($conn, 'system_update_prepare', 'system_update', $analysisId, 'Primeiro ciclo de atualização preparado em modo simulação.', [
            'analysis_id' => $analysisId,
            'project_backup' => $result['backup']['project']['path'] ?? '',
            'database_backup' => $result['backup']['database']['path'] ?? '',
            'simulation_path' => $result['simulation']['path'] ?? '',
        ]);

        security_json($result);
    }

    if ($action === 'controlled_environment') {
        $result = $preparer->createControlledEnvironmentByAnalysisId($analysisId, $userId);
        audit_log($conn, 'system_update_controlled_environment', 'system_update', $analysisId, 'Ambiente controlado de atualização criado.', [
            'analysis_id' => $analysisId,
            'path' => $result['controlled_environment']['path'] ?? '',
        ]);

        security_json($result);
    }

    if ($action === 'apply_controlled') {
        $result = $preparer->applyControlledByAnalysisId($analysisId, $userId, (string)($_POST['confirmation'] ?? ''));
        audit_log($conn, 'system_update_apply_controlled', 'system_update', $analysisId, 'Atualização aplicada de forma controlada.', [
            'analysis_id' => $analysisId,
            'files_count' => $result['applied']['files_count'] ?? 0,
            'rollback_plan_path' => $result['applied']['rollback_plan_path'] ?? '',
        ]);

        security_json($result);
    }

    if ($action === 'rollback_controlled') {
        $result = $preparer->rollbackByAnalysisId($analysisId, $userId, (string)($_POST['confirmation'] ?? ''));
        audit_log($conn, 'system_update_rollback_controlled', 'system_update', $analysisId, 'Retorno de arquivos da atualização executado.', [
            'analysis_id' => $analysisId,
            'restored_files' => $result['rollback']['restored_files'] ?? 0,
            'removed_files' => $result['rollback']['removed_files'] ?? 0,
            'rollback_plan_path' => $result['rollback']['rollback_plan_path'] ?? '',
        ]);

        security_json($result);
    }

    if ($action === 'apply_module') {
        $moduleId = trim((string)($_POST['module_id'] ?? ''));
        $result = $preparer->applyModuleByAnalysisId($analysisId, $userId, $moduleId, (string)($_POST['confirmation'] ?? ''));
        audit_log($conn, 'system_update_apply_module', 'system_update', $analysisId,
            "Módulo '{$moduleId}' aplicado via atualização seletiva.", [
                'analysis_id'    => $analysisId,
                'module_id'      => $moduleId,
                'applied_count'  => $result['applied_count'] ?? 0,
                'error_count'    => $result['error_count'] ?? 0,
            ]);
        security_json($result);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('Erro ao preparar atualização do sistema: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
