<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';

security_start_session();
security_require_admin_or_developer_json();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método inválido.']);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';
security_require_csrf_json($csrf);

$db      = new Database();
$conn    = $db->getConnection();
$root    = realpath(__DIR__ . '/../../../');
$regPath = $root . '/includes/config/module_registry.json';
$ignPath = $root . '/includes/config/registry_ignore.json';

$action = $_POST['action'] ?? '';

// ── Adicionar path a um módulo existente ─────────────────────────────
if ($action === 'add_path') {
    $module = trim($_POST['module'] ?? '');
    $path   = trim($_POST['path']   ?? '');

    if (!$module || !$path) {
        echo json_encode(['ok' => false, 'error' => 'Módulo e path obrigatórios.']);
        exit;
    }

    // Validar path: sem traversal
    $path = ltrim(str_replace(['..', "\0", '\\'], ['', '', '/'], $path), '/');
    if (empty($path)) {
        echo json_encode(['ok' => false, 'error' => 'Path inválido.']);
        exit;
    }

    $registry = json_decode(file_get_contents($regPath), true);
    if (!isset($registry['modules'][$module])) {
        echo json_encode(['ok' => false, 'error' => 'Módulo não encontrado.']);
        exit;
    }

    $existing = $registry['modules'][$module]['exact_paths'] ?? [];
    if (in_array($path, $existing, true)) {
        echo json_encode(['ok' => false, 'error' => 'Path já existe neste módulo.']);
        exit;
    }

    $registry['modules'][$module]['exact_paths'][] = $path;

    file_put_contents($regPath, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    // Atualizar contagem de issues
    $issues = max(0, (int)AppSettings::get($conn, 'registry_audit_issues', '0') - 1);
    AppSettings::set($conn, 'registry_audit_issues', (string)$issues, 'registry');

    echo json_encode(['ok' => true, 'message' => "Path adicionado ao módulo '$module'."]);
    exit;
}

// ── Adicionar tabela a um módulo ─────────────────────────────────────
if ($action === 'add_table') {
    $module = trim($_POST['module'] ?? '');
    $table  = trim($_POST['table']  ?? '');

    if (!$module || !$table) {
        echo json_encode(['ok' => false, 'error' => 'Módulo e tabela obrigatórios.']);
        exit;
    }

    // Só aceita nome de tabela válido
    if (!preg_match('/^\w+$/', $table)) {
        echo json_encode(['ok' => false, 'error' => 'Nome de tabela inválido.']);
        exit;
    }

    $registry = json_decode(file_get_contents($regPath), true);
    if (!isset($registry['modules'][$module])) {
        echo json_encode(['ok' => false, 'error' => 'Módulo não encontrado.']);
        exit;
    }

    $existing = $registry['modules'][$module]['tables'] ?? [];
    if (in_array($table, $existing, true)) {
        echo json_encode(['ok' => false, 'error' => 'Tabela já mapeada neste módulo.']);
        exit;
    }

    $registry['modules'][$module]['tables'][] = $table;

    file_put_contents($regPath, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    $issues = max(0, (int)AppSettings::get($conn, 'registry_audit_issues', '0') - 1);
    AppSettings::set($conn, 'registry_audit_issues', (string)$issues, 'registry');

    echo json_encode(['ok' => true, 'message' => "Tabela '$table' adicionada ao módulo '$module'."]);
    exit;
}

// ── Ignorar permanentemente (adiciona ao registry_ignore.json) ────────
if ($action === 'ignore_path') {
    $path = trim($_POST['path'] ?? '');
    $path = ltrim(str_replace(['..', "\0", '\\'], ['', '', '/'], $path), '/');
    if (empty($path)) {
        echo json_encode(['ok' => false, 'error' => 'Path inválido.']);
        exit;
    }

    $ignore = json_decode(file_get_contents($ignPath), true);
    if (!in_array($path, $ignore['exact_paths'] ?? [], true)) {
        $ignore['exact_paths'][] = $path;
        file_put_contents($ignPath, json_encode($ignore, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    $issues = max(0, (int)AppSettings::get($conn, 'registry_audit_issues', '0') - 1);
    AppSettings::set($conn, 'registry_audit_issues', (string)$issues, 'registry');

    echo json_encode(['ok' => true, 'message' => 'Path adicionado à lista de ignorados.']);
    exit;
}

// ── Ignorar tabela permanentemente ───────────────────────────────────
if ($action === 'ignore_table') {
    $table = trim($_POST['table'] ?? '');
    if (!preg_match('/^\w+$/', $table)) {
        echo json_encode(['ok' => false, 'error' => 'Nome de tabela inválido.']);
        exit;
    }

    $ignore = json_decode(file_get_contents($ignPath), true);
    if (!in_array($table, $ignore['ignored_tables'] ?? [], true)) {
        $ignore['ignored_tables'][] = $table;
        file_put_contents($ignPath, json_encode($ignore, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    $issues = max(0, (int)AppSettings::get($conn, 'registry_audit_issues', '0') - 1);
    AppSettings::set($conn, 'registry_audit_issues', (string)$issues, 'registry');

    echo json_encode(['ok' => true, 'message' => "Tabela '$table' adicionada à lista de ignoradas."]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Ação inválida.']);
