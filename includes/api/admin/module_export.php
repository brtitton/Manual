<?php
require_once __DIR__ . '/../../security.php';
security_require_developer_json();
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../../classes/ModuleExporter.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';

try {
    $exporter = new ModuleExporter(realpath(__DIR__ . '/../../../'));

    // ── GET: status de todos os módulos ──────────────────
    if ($action === 'status') {
        $modules = $exporter->getModulesStatus();

        $summary = array(
            'total_modules'   => count($modules),
            'modules_changed' => 0,
            'files_new'       => 0,
            'files_modified'  => 0,
            'files_unchanged' => 0,
        );
        foreach ($modules as $m) {
            if ($m['has_changes']) $summary['modules_changed']++;
            $summary['files_new']       += $m['new'];
            $summary['files_modified']  += $m['modified'];
            $summary['files_unchanged'] += $m['unchanged'];
        }

        echo json_encode(array('success' => true, 'modules' => array_values($modules), 'summary' => $summary));
        exit;
    }

    // ── POST: exportar módulos ────────────────────────────
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'export') {
        security_validate_csrf($_POST['csrf_token'] ?? '');

        $body = json_decode(file_get_contents('php://input'), true);
        if (!$body) {
            $body = $_POST;
        }

        $moduleKeys = isset($body['modules']) ? (array)$body['modules'] : array();
        $filter     = isset($body['filter']) && $body['filter'] === 'changed' ? 'changed' : 'all';

        if (empty($moduleKeys)) {
            http_response_code(400);
            echo json_encode(array('success' => false, 'error' => 'Nenhum módulo selecionado'));
            exit;
        }

        $zipPath = $exporter->exportModules($moduleKeys, $filter);
        $zipName = basename($zipPath);

        // Move para pasta temporária acessível via web
        $exportDir = realpath(__DIR__ . '/../../../') . '/includes/temp_exports/';
        if (!is_dir($exportDir)) {
            mkdir($exportDir, 0755, true);
            // Protege listagem
            file_put_contents($exportDir . '.htaccess', "Options -Indexes\n");
        }

        $destPath = $exportDir . $zipName;
        rename($zipPath, $destPath);

        echo json_encode(array(
            'success'   => true,
            'filename'  => $zipName,
            'download'  => 'includes/api/admin/module_download.php?file=' . urlencode($zipName),
            'size'      => filesize($destPath),
        ));
        exit;
    }

    http_response_code(400);
    echo json_encode(array('success' => false, 'error' => 'Ação inválida'));

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => $e->getMessage()));
}
