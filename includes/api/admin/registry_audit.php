<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../environment.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/AppSettings.php';
require_once __DIR__ . '/../../classes/ModuleRegistryAuditor.php';

security_start_session();
security_require_admin_or_developer_json();
header('Content-Type: application/json; charset=utf-8');

$db   = new Database();
$conn = $db->getConnection();
$root = realpath(__DIR__ . '/../../../');

$action = $_GET['action'] ?? 'run';

// ── Executar auditoria ────────────────────────────────────────────────
if ($action === 'run') {
    $auditor = new ModuleRegistryAuditor($conn, $root);
    $result  = $auditor->run();

    // Persiste resultado em app_settings para badge rápido
    AppSettings::set($conn, 'registry_audit_last',   json_encode($result), 'registry');
    AppSettings::set($conn, 'registry_audit_issues',  (string)$result['total_issues'], 'registry');
    AppSettings::set($conn, 'registry_audit_date',    $result['generated_at'], 'registry');

    echo json_encode(['ok' => true, 'result' => $result]);
    exit;
}

// ── Retornar último resultado cacheado (para badge) ───────────────────
if ($action === 'status') {
    $issues = (int)AppSettings::get($conn, 'registry_audit_issues', '0');
    $date   = AppSettings::get($conn, 'registry_audit_date', null);
    echo json_encode(['ok' => true, 'issues' => $issues, 'last_run' => $date]);
    exit;
}

// ── Retornar lista de módulos disponíveis ─────────────────────────────
if ($action === 'modules') {
    $auditor = new ModuleRegistryAuditor($conn, $root);
    echo json_encode(['ok' => true, 'modules' => $auditor->getModuleList()]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Ação inválida.']);
