<?php
require_once __DIR__ . '/../../../includes/security.php';
security_require_login_json();

require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/classes/AppSettings.php';
require_once __DIR__ . '/../../../includes/classes/Permissions.php';
require_once __DIR__ . '/../../../includes/classes/PerformanceTuner.php';

header('Content-Type: application/json; charset=UTF-8');

$db   = new Database();
$conn = $db->getConnection();

$userNivel = $_SESSION['user_level'] ?? 'usuario';
if (!Permissions::isDeveloperLevel($userNivel)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acesso restrito a desenvolvedores']);
    exit;
}

$body   = [];
$action = $_GET['action'] ?? 'get';

// Para POST, lê body JSON e valida CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    $csrf = $body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    security_require_csrf_json($csrf);
    $action = $_GET['action'] ?? $body['action'] ?? 'get';
}

$pages = array_keys(PerformanceTuner::pages());

// ── GET: retorna configurações + recomendações ──────────────────────────────
if ($action === 'get') {
    $keys = array_merge(
        ['perf_auto_mode', 'perf_auto_last_adjusted', 'session_idle_timeout_seconds'],
        array_map(function ($p) { return 'perf_poll_' . $p; }, $pages)
    );
    $defaults = [
        'perf_auto_mode'               => '0',
        'perf_auto_last_adjusted'      => '',
        'session_idle_timeout_seconds' => '900',
    ];
    foreach (PerformanceTuner::pages() as $p => $baseMs) {
        $defaults['perf_poll_' . $p] = (string)$baseMs;
    }
    $cfg = AppSettings::getMany($conn, $keys, $defaults);

    $activeUsers = PerformanceTuner::countActiveUsers($conn);
    $hour        = (int)date('H');

    $recommendations = [];
    foreach ($pages as $p) {
        $rec     = PerformanceTuner::calcInterval($activeUsers, $hour, $p);
        $current = (int)($cfg['perf_poll_' . $p] ?? 0);
        $recommendations[$p] = [
            'recommended_ms' => $rec,
            'current_ms'     => $current,
            'change'         => $rec !== $current,
            'reason'         => PerformanceTuner::reason($activeUsers, $hour),
        ];
    }

    echo json_encode([
        'success'             => true,
        'settings'            => $cfg,
        'active_users'        => $activeUsers,
        'current_hour'        => $hour,
        'recommendations'     => $recommendations,
        'reinterval_minutes'  => PerformanceTuner::AUTO_REINTERVAL_MINUTES,
        'min_ms'              => PerformanceTuner::MIN_MS,
        'max_ms'              => PerformanceTuner::MAX_MS,
    ]);
    exit;
}

// ── POST: salvar ou aplicar auto-tune ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método inválido']);
    exit;
}

if ($action === 'save') {
    $allowed = array_merge(
        ['perf_auto_mode', 'session_idle_timeout_seconds', 'session_idle_timeout_enabled'],
        array_map(function ($p) { return 'perf_poll_' . $p; }, $pages)
    );
    $base = PerformanceTuner::pages();
    $map  = [];
    $ajustados = []; // páginas cujo valor foi elevado ao mínimo (padrão)
    foreach ($allowed as $key) {
        if (isset($body[$key])) {
            $val = (string)$body[$key];
            // Intervalos de polling: piso = PADRÃO da página; teto = MAX_MS
            if (strpos($key, 'perf_poll_') === 0) {
                $page    = substr($key, strlen('perf_poll_'));
                $floor   = isset($base[$page]) ? (int)$base[$page] : (int)PerformanceTuner::MIN_MS;
                $req     = (int)$val;
                $clamped = max($floor, min((int)PerformanceTuner::MAX_MS, $req));
                if ($req < $floor) {
                    $ajustados[] = $page;
                }
                $val = (string)$clamped;
            }
            // Timeout de sessão: clamp 60–7200s
            if ($key === 'session_idle_timeout_seconds') {
                $val = (string)max(60, min(7200, (int)$val));
            }
            // Flag de ativação: só '0' ou '1'
            if ($key === 'session_idle_timeout_enabled') {
                $val = ($val === '1') ? '1' : '0';
            }
            $map[$key] = $val;
        }
    }
    AppSettings::setMany($conn, $map);
    echo json_encode(['success' => true, 'saved' => $map, 'ajustados' => $ajustados]);
    exit;
}

if ($action === 'auto_tune') {
    $map         = PerformanceTuner::applyAutoTune($conn);
    $activeUsers = PerformanceTuner::countActiveUsers($conn);
    echo json_encode(['success' => true, 'applied' => $map, 'active_users' => $activeUsers]);
    exit;
}

// ── GET: status do monitoramento detalhado ─────────────────────────────────
$_perfFlag = realpath(__DIR__ . '/../../../includes/config') . DIRECTORY_SEPARATOR . '.perf_deep_profiling';

if ($action === 'get_profiling') {
    echo json_encode(['success' => true, 'enabled' => is_file($_perfFlag)]);
    exit;
}

// ── POST: ativar / desativar monitoramento detalhado ───────────────────────
if ($action === 'save_profiling') {
    $enable = !empty($body['enabled']);
    if ($enable) {
        if (!is_file($_perfFlag)) {
            file_put_contents($_perfFlag, date('Y-m-d H:i:s'));
        }
    } else {
        if (is_file($_perfFlag)) {
            @unlink($_perfFlag);
        }
    }
    echo json_encode(['success' => true, 'enabled' => is_file($_perfFlag)]);
    exit;
}

// ── GET: métricas de uso do sistema ───────────────────────────────────────
if ($action === 'get_usage_stats') {
    $days = max(1, min(90, (int)($_GET['days'] ?? 30)));

    // 1. Profundidade de paginação — chamados.php (via performance_log)
    $paginacao = [];
    try {
        $stmt = $conn->prepare("
            SELECT
                CASE WHEN url NOT LIKE '%page=%' THEN 1
                     ELSE CAST(SUBSTRING_INDEX(SUBSTRING(url, LOCATE('page=', url) + 5), '&', 1) AS UNSIGNED)
                END AS pagina,
                COUNT(*) AS total
            FROM performance_log
            WHERE url LIKE '%chamados.php%'
              AND created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
            GROUP BY pagina
            ORDER BY pagina
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $paginacao = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    // 2. Automação (automation_logs)
    $automacao = ['total' => 0, 'sucesso' => 0, 'erro' => 0];
    try {
        $stmt = $conn->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS sucesso,
                SUM(CASE WHEN status = 'error'   THEN 1 ELSE 0 END) AS erro
            FROM automation_logs
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $automacao = $row;
    } catch (Throwable $e) {}

    // 3. Webhooks de entrada (webhook_logs)
    $webhooks = ['total' => 0, 'processados' => 0, 'erros' => 0, 'duplicados' => 0];
    try {
        $stmt = $conn->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'processed'  THEN 1 ELSE 0 END) AS processados,
                SUM(CASE WHEN status = 'error'       THEN 1 ELSE 0 END) AS erros,
                SUM(CASE WHEN status = 'duplicate'   THEN 1 ELSE 0 END) AS duplicados
            FROM webhook_logs
            WHERE received_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $webhooks = $row;
    } catch (Throwable $e) {}

    // 4. Jobs agendados (automation_job_logs)
    $jobs = ['total' => 0, 'info' => 0, 'erros' => 0, 'avisos' => 0];
    try {
        $stmt = $conn->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN level = 'info'    THEN 1 ELSE 0 END) AS info,
                SUM(CASE WHEN level = 'error'   THEN 1 ELSE 0 END) AS erros,
                SUM(CASE WHEN level = 'warning' THEN 1 ELSE 0 END) AS avisos
            FROM automation_job_logs
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $jobs = $row;
    } catch (Throwable $e) {}

    // 5. E-mails recebidos → chamados (email_ticket_imports)
    $emails = ['total' => 0, 'criados' => 0, 'duplicados' => 0, 'erros' => 0];
    try {
        $stmt = $conn->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'created'   THEN 1 ELSE 0 END) AS criados,
                SUM(CASE WHEN status = 'duplicate' THEN 1 ELSE 0 END) AS duplicados,
                SUM(CASE WHEN status = 'error'     THEN 1 ELSE 0 END) AS erros
            FROM email_ticket_imports
            WHERE processed_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $emails = $row;
    } catch (Throwable $e) {}

    echo json_encode([
        'success'   => true,
        'days'      => $days,
        'paginacao' => $paginacao,
        'automacao' => $automacao,
        'webhooks'  => $webhooks,
        'jobs'      => $jobs,
        'emails'    => $emails,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Ação inválida']);
