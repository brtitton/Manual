<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ModularUpdate.php';
require_once __DIR__ . '/../../classes/Permissions.php';

security_start_session();
header('Content-Type: application/json; charset=utf-8');

try {
    // Validar permissão (apenas dev)
    if (!Permissions::canUseDeveloperTools()) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Acesso negado. Apenas desenvolvedores podem acessar este recurso.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $database = new Database();
    $db = $database->getConnection();
    $updater = new ModularUpdate($db);

    $action = $_POST['action'] ?? $_GET['action'] ?? null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    }

    switch ($action) {
        case 'detect_changes':
            // Validar upload do arquivo ZIP
            if (!isset($_FILES['update_package']) || !is_array($_FILES['update_package']) || ($_FILES['update_package']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new Exception('Nenhum pacote de atualização foi enviado');
            }

            $uploadedFile = $_FILES['update_package'];
            $tmpName = (string)($uploadedFile['tmp_name'] ?? '');
            if ($tmpName === '' || !is_uploaded_file($tmpName) || !is_readable($tmpName)) {
                throw new Exception('Pacote enviado inválido ou sem permissão de leitura.');
            }

            // Validar extensão
            $fileName = (string)($uploadedFile['name'] ?? '');
            if (!preg_match('/\.zip$/i', $fileName)) {
                throw new Exception('Apenas arquivos .zip são permitidos');
            }

            // Validar tamanho (máximo 500MB)
            $fileSize = (int)($uploadedFile['size'] ?? 0);
            if ($fileSize <= 0) {
                throw new Exception('Pacote vazio ou inválido.');
            }
            if ($fileSize > 500 * 1024 * 1024) {
                throw new Exception('Arquivo muito grande. Máximo permitido: 500MB');
            }

            $currentPath = dirname(__DIR__, 3); // Diretório raiz do projeto

            try {
                // Extrair pacote
                $packageInfo = $updater->extractUpdatePackage($uploadedFile['tmp_name']);

                // Detectar mudanças comparando com o projeto atual
                $changes = $updater->detectChanges($currentPath, $packageInfo['project_dir']);
                $modules = $updater->groupChangesByModule($changes);

                // Salvar informações do pacote na sessão para uso posterior
                $_SESSION['modular_update_package'] = [
                    'temp_dir' => $packageInfo['temp_dir'],
                    'project_dir' => $packageInfo['project_dir'],
                    'manifest' => $packageInfo['manifest'],
                    'uploaded_at' => time()
                ];

                echo json_encode([
                    'success' => true,
                    'data' => [
                        'modules' => $modules,
                        'total_changes' => count($changes),
                        'package_info' => [
                            'version' => $packageInfo['manifest']['app']['version_label'] ?? 'N/A',
                            'generated_at' => $packageInfo['manifest']['generated_at'] ?? 'N/A',
                            'project_files' => $packageInfo['manifest']['summary']['project_files'] ?? 0
                        ]
                    ]
                ], JSON_UNESCAPED_UNICODE);
            } catch (Exception $e) {
                // Limpar em caso de erro
                if (isset($packageInfo['temp_dir'])) {
                    $updater->cleanupTempDir($packageInfo['temp_dir']);
                }
                throw $e;
            }
            break;

        case 'preview_module':
            $moduleName = $_GET['module'] ?? '';
            $updatePath = $_GET['update_path'] ?? '';

            if (!$moduleName || !$updatePath) {
                throw new Exception('Parâmetros inválidos');
            }

            $currentPath = dirname(__DIR__, 3);
            $changes = $updater->detectChanges($currentPath, $updatePath);
            $modules = $updater->groupChangesByModule($changes);

            if (!isset($modules[$moduleName])) {
                throw new Exception('Módulo não encontrado');
            }

            echo json_encode([
                'success' => true,
                'data' => $modules[$moduleName]
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'apply_update':
            $selectedModules = json_decode($_POST['modules'] ?? '[]', true);
            $createBackup = ($_POST['create_backup'] ?? '1') === '1';

            if (empty($selectedModules)) {
                throw new Exception('Nenhum módulo selecionado');
            }

            // Recuperar informações do pacote da sessão
            $packageInfo = $_SESSION['modular_update_package'] ?? null;
            if (!$packageInfo || !isset($packageInfo['project_dir']) || !is_dir($packageInfo['project_dir'])) {
                throw new Exception('Pacote não encontrado. Faça o upload novamente.');
            }

            $currentPath = dirname(__DIR__, 3);
            $updatePath = $packageInfo['project_dir'];

            // Re-detectar mudanças
            $changes = $updater->detectChanges($currentPath, $updatePath);
            $modules = $updater->groupChangesByModule($changes);

            // Filtrar apenas módulos selecionados
            $selectedModulesData = array_filter($modules, function($key) use ($selectedModules) {
                return in_array($key, $selectedModules);
            }, ARRAY_FILTER_USE_KEY);

            $preflight = $updater->preflightModuleUpdate($updatePath, $currentPath, $selectedModules, $changes);
            if (empty($preflight['ok'])) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'message' => 'Aplicação bloqueada: o servidor não possui permissão suficiente para copiar, remover ou criar arquivos da atualização.',
                    'preflight' => $preflight,
                    'diagnostics' => $updater->getDiagnostics(),
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $backupId = null;

            // Criar backup se solicitado
            if ($createBackup) {
                $backupId = $updater->createBackup($selectedModulesData, $currentPath);
            }

            // Aplicar atualização
            $results = $updater->applyModuleUpdate($updatePath, $currentPath, $selectedModules, $changes);

            // Limpar diretório temporário após aplicação bem-sucedida
            if (isset($packageInfo['temp_dir'])) {
                $updater->cleanupTempDir($packageInfo['temp_dir']);
                unset($_SESSION['modular_update_package']);
            }

            echo json_encode([
                'success' => true,
                'data' => [
                    'backup_id' => $backupId,
                    'results' => $results
                ],
                'message' => 'Atualização aplicada com sucesso!'
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'preflight_permissions':
            $selectedModules = json_decode($_POST['modules'] ?? '[]', true);

            if (empty($selectedModules)) {
                throw new Exception('Nenhum módulo selecionado para validação de permissões.');
            }

            $packageInfo = $_SESSION['modular_update_package'] ?? null;
            if (!$packageInfo || !isset($packageInfo['project_dir']) || !is_dir($packageInfo['project_dir'])) {
                throw new Exception('Pacote não encontrado. Faça o upload novamente.');
            }

            $currentPath = dirname(__DIR__, 3);
            $updatePath = $packageInfo['project_dir'];
            $changes = $updater->detectChanges($currentPath, $updatePath);
            $preflight = $updater->preflightModuleUpdate($updatePath, $currentPath, $selectedModules, $changes);

            echo json_encode([
                'success' => true,
                'data' => $preflight,
                'message' => empty($preflight['ok'])
                    ? 'Permissões insuficientes para aplicar a atualização.'
                    : 'Permissões validadas para os módulos selecionados.'
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'list_backups':
            $backups = $updater->listBackups();

            echo json_encode([
                'success' => true,
                'data' => $backups
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'rollback':
            $backupId = $_POST['backup_id'] ?? '';

            if (!$backupId) {
                throw new Exception('ID do backup não informado');
            }

            $currentPath = dirname(__DIR__, 3);
            $results = $updater->rollback($backupId, $currentPath);

            echo json_encode([
                'success' => true,
                'data' => $results,
                'message' => "Rollback executado! {$results['restored']} arquivos restaurados e " . ($results['removed_new'] ?? 0) . " arquivos novos removidos."
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            throw new Exception('Ação inválida');
    }

} catch (Throwable $e) {
    $diagnosticId = 'MODAPI-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    $diagnostics = [];

    if (isset($updater) && $updater instanceof ModularUpdate) {
        $diagnostics = $updater->getDiagnostics();
    }

    error_log("[modular_update_api.php][$diagnosticId] Erro: " . $e->getMessage());
    if (!empty($diagnostics)) {
        error_log("[modular_update_api.php][$diagnosticId] Diagnóstico: " . json_encode($diagnostics, JSON_UNESCAPED_UNICODE));
    }

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'diagnostic_code' => $diagnosticId,
        'diagnostics' => $diagnostics
    ], JSON_UNESCAPED_UNICODE);
}
