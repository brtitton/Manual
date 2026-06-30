<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/ModuleRegistryAuditor.php';

security_start_session();
security_require_admin_or_developer_json();

header('Content-Type: application/json; charset=utf-8');

$action  = $_GET['action'] ?? $_POST['action'] ?? '';
$root    = realpath(__DIR__ . '/../../..');
$regPath = $root . '/includes/config/module_registry.json';

// ── PREVIEW ──────────────────────────────────────────────────────────────────
if ($action === 'preview') {
    try {
        $db       = new Database();
        $pdo      = $db->getConnection();
        $auditor  = new ModuleRegistryAuditor($pdo, $root);
        $result   = $auditor->run();

        $registry = json_decode(file_get_contents($regPath), true) ?? [];
        $modules  = $registry['modules'] ?? [];

        $preview = ['ghost_paths' => [], 'orphan_files' => [], 'orphan_tables' => [], 'sql_tables' => []];
        $skipped = ['orphan_files' => [], 'orphan_tables' => [], 'sql_tables' => []];

        foreach ($result['ghost_paths'] as $item) {
            $preview['ghost_paths'][] = $item;
        }

        foreach ($result['orphan_files'] as $item) {
            if ($item['suggested']) {
                $preview['orphan_files'][] = [
                    'path'   => $item['path'],
                    'module' => $item['suggested'],
                    'label'  => $modules[$item['suggested']]['label'] ?? $item['suggested'],
                    'ext'    => $item['ext'],
                    'size'   => $item['size'],
                ];
            } else {
                $skipped['orphan_files'][] = $item['path'];
            }
        }

        foreach ($result['orphan_tables'] as $item) {
            if ($item['suggested']) {
                $preview['orphan_tables'][] = [
                    'table'  => $item['table'],
                    'module' => $item['suggested'],
                    'label'  => $modules[$item['suggested']]['label'] ?? $item['suggested'],
                ];
            } else {
                $skipped['orphan_tables'][] = $item['table'];
            }
        }

        foreach ($result['new_sql_tables'] as $item) {
            if ($item['suggested']) {
                $preview['sql_tables'][] = [
                    'table'    => $item['table'],
                    'found_in' => $item['found_in'],
                    'module'   => $item['suggested'],
                    'label'    => $modules[$item['suggested']]['label'] ?? $item['suggested'],
                ];
            } else {
                $skipped['sql_tables'][] = $item['table'];
            }
        }

        $autoFixable = count($preview['ghost_paths'])
                     + count($preview['orphan_files'])
                     + count($preview['orphan_tables'])
                     + count($preview['sql_tables']);

        echo json_encode([
            'ok'          => true,
            'preview'     => $preview,
            'skipped'     => $skipped,
            'auto_fixable' => $autoFixable,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── APPLY ─────────────────────────────────────────────────────────────────────
if ($action === 'apply') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['ok' => false, 'error' => 'Método inválido.']);
        exit;
    }

    $csrf = $_POST['csrf_token'] ?? '';
    security_require_csrf_json($csrf);

    $items = json_decode($_POST['items'] ?? '[]', true);
    if (!is_array($items) || empty($items)) {
        echo json_encode(['ok' => false, 'error' => 'Nenhum item selecionado.']);
        exit;
    }

    $regContent = file_get_contents($regPath);
    $registry   = json_decode($regContent, true);
    if (!is_array($registry) || !isset($registry['modules'])) {
        echo json_encode(['ok' => false, 'error' => 'Registry inválido.']);
        exit;
    }

    // Backup antes de alterar
    file_put_contents($regPath . '.bak', $regContent);

    $applied = ['ghost_removed' => 0, 'files_added' => 0, 'tables_added' => 0];
    $errors  = [];

    foreach ($items as $item) {
        $type   = $item['type']   ?? '';
        $module = $item['module'] ?? '';

        if ($type === 'ghost') {
            $path = $item['path'] ?? '';
            if ($module && $path && isset($registry['modules'][$module]['exact_paths'])) {
                $registry['modules'][$module]['exact_paths'] = array_values(
                    array_filter($registry['modules'][$module]['exact_paths'], fn($p) => $p !== $path)
                );
                $applied['ghost_removed']++;
            }
        } elseif ($type === 'file') {
            $path = $item['path'] ?? '';
            if ($path && $module && isset($registry['modules'][$module])) {
                $existing = $registry['modules'][$module]['exact_paths'] ?? [];
                if (!in_array($path, $existing, true)) {
                    $registry['modules'][$module]['exact_paths'][] = $path;
                    $applied['files_added']++;
                }
            } else {
                $errors[] = "Módulo não encontrado: $module";
            }
        } elseif ($type === 'table') {
            $table = $item['table'] ?? '';
            if ($table && $module && isset($registry['modules'][$module])) {
                $existing = $registry['modules'][$module]['tables'] ?? [];
                if (!in_array($table, $existing, true)) {
                    $registry['modules'][$module]['tables'][] = $table;
                    $applied['tables_added']++;
                }
            } else {
                $errors[] = "Módulo não encontrado: $module";
            }
        }
    }

    $saved = file_put_contents(
        $regPath,
        json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    );

    if ($saved === false) {
        echo json_encode(['ok' => false, 'error' => 'Erro ao salvar module_registry.json.']);
        exit;
    }

    echo json_encode([
        'ok'      => true,
        'applied' => $applied,
        'errors'  => $errors,
        'message' => sprintf(
            '%d path(s) fantasma removido(s), %d arquivo(s) vinculado(s), %d tabela(s) vinculada(s).',
            $applied['ghost_removed'],
            $applied['files_added'],
            $applied['tables_added']
        ),
    ]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Ação inválida.']);
