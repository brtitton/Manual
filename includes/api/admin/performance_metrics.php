<?php
require_once __DIR__ . '/../../security.php';

// Ação 'rum' = gravação de métricas do browser — aceita qualquer sessão autenticada.
// Demais ações (leitura/overview) exigem nível Desenvolvedor.
$action = isset($_GET['action']) ? $_GET['action'] : 'overview';
if ($action === 'rum') {
    security_require_login_json();
} else {
    security_require_developer_json();
}

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../../config/database.php';

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn) throw new RuntimeException('Falha de conexão com o banco');

    // Filtros comuns
    $period = $_GET['period'] ?? '24h';
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
    $route  = isset($_GET['route']) ? trim((string)$_GET['route']) : '';

    $periodMap = array(
        '1h'  => 'INTERVAL 1 HOUR',
        '24h' => 'INTERVAL 24 HOUR',
        '7d'  => 'INTERVAL 7 DAY',
        '30d' => 'INTERVAL 30 DAY',
    );
    $intervalSql = isset($periodMap[$period]) ? $periodMap[$period] : 'INTERVAL 24 HOUR';

    // Escopo do app atual: base web (ex.: "/auto") derivada de DOCUMENT_ROOT.
    // Evita que rotas de outra instalação (ex.: "/glpi", URL antiga) apareçam.
    $__appRoot = str_replace('\\', '/', (string)realpath(__DIR__ . '/../../..'));
    $__docRoot = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $appBase = ($__docRoot !== '' && strpos($__appRoot, $__docRoot) === 0)
        ? rtrim(substr($__appRoot, strlen($__docRoot)), '/')
        : '';

    $where = "WHERE created_at >= (NOW() - $intervalSql)";
    $params = array();
    if ($appBase !== '') { $where .= " AND route LIKE ?";  $params[] = $appBase . '/%'; }
    if ($userId)         { $where .= " AND user_id = ?";   $params[] = $userId; }
    if ($route !== '')   { $where .= " AND route LIKE ?";  $params[] = '%' . $route . '%'; }

    // ── STATUS (badge no accordion — rápido, sem filtros) ───────────────────
    if ($action === 'status') {
        try {
            $baseCond = $appBase !== '' ? ' WHERE route LIKE ?' : '';
            $baseArgs = $appBase !== '' ? array($appBase . '/%') : array();

            $stCount = $conn->prepare("SELECT COUNT(*) FROM performance_log" . $baseCond);
            $stCount->execute($baseArgs);
            $total = (int)$stCount->fetchColumn();

            $recentCond = $appBase !== ''
                ? ' WHERE route LIKE ? AND created_at >= NOW() - INTERVAL 1 HOUR'
                : ' WHERE created_at >= NOW() - INTERVAL 1 HOUR';
            $stRecent = $conn->prepare("SELECT COUNT(*) FROM performance_log" . $recentCond);
            $stRecent->execute($baseArgs);
            $recent = (int)$stRecent->fetchColumn();

            echo json_encode(array('success' => true, 'total_rows' => $total, 'recent_rows' => $recent));
        } catch (Exception $e) {
            echo json_encode(array('success' => false, 'error' => 'Tabela não inicializada'));
        }
        exit;
    }

    // ── INIT (cria tabela se não existe) ────────────────────────────────────
    if ($action === 'init') {
        $migration = file_get_contents(__DIR__ . '/../../config/sql/20260610_performance_log.sql');
        $conn->exec($migration);
        echo json_encode(array('success' => true, 'message' => 'Tabela performance_log pronta.'));
        exit;
    }

    // ── KPIs gerais ─────────────────────────────────────────────────────────
    if ($action === 'overview') {
        $st = $conn->prepare("
            SELECT
                COUNT(*)                                       AS total_requests,
                AVG(duration_ms)                               AS avg_duration,
                MAX(duration_ms)                               AS max_duration,
                MIN(duration_ms)                               AS min_duration,
                SUM(IF(duration_ms > 1000, 1, 0))              AS slow_count,
                SUM(IF(duration_ms > 3000, 1, 0))              AS very_slow_count,
                AVG(memory_kb)                                 AS avg_memory_kb,
                MAX(memory_peak_kb)                            AS max_memory_kb,
                AVG(queries_count)                             AS avg_queries,
                MAX(queries_count)                             AS max_queries,
                COUNT(DISTINCT user_id)                        AS unique_users
            FROM performance_log
            $where
        ");
        $st->execute($params);
        $kpis = $st->fetch(PDO::FETCH_ASSOC) ?: array();

        // Percentis (p50/p95/p99) — feito em PHP pra suportar MySQL 5.7
        $stD = $conn->prepare("SELECT duration_ms FROM performance_log $where ORDER BY duration_ms");
        $stD->execute($params);
        $durations = array_map('intval', $stD->fetchAll(PDO::FETCH_COLUMN));
        $kpis['p50_duration'] = self_percentile($durations, 0.50);
        $kpis['p95_duration'] = self_percentile($durations, 0.95);
        $kpis['p99_duration'] = self_percentile($durations, 0.99);

        // Distribuição por hora (últimas 24h)
        // Usa a MESMA expressão em SELECT e GROUP BY para compatibilidade com ONLY_FULL_GROUP_BY (MySQL 5.7+)
        $stH = $conn->prepare("
            SELECT
                DATE_FORMAT(created_at, '%Y-%m-%d %H:00') AS hour_key,
                DATE_FORMAT(created_at, '%H:00')         AS hour,
                COUNT(*)         AS reqs,
                AVG(duration_ms) AS avg_ms,
                MAX(duration_ms) AS max_ms
            FROM performance_log
            $where
            GROUP BY hour_key, hour
            ORDER BY hour_key DESC
            LIMIT 24
        ");
        $stH->execute($params);
        $timeline = array_reverse($stH->fetchAll(PDO::FETCH_ASSOC));

        echo json_encode(array(
            'success'  => true,
            'period'   => $period,
            'kpis'     => $kpis,
            'timeline' => $timeline,
        ));
        exit;
    }

    // ── Top URLs mais lentas ───────────────────────────────────────────────
    if ($action === 'slow_pages') {
        $st = $conn->prepare("
            SELECT route,
                   COUNT(*) AS reqs,
                   AVG(duration_ms) AS avg_ms,
                   MAX(duration_ms) AS max_ms,
                   AVG(queries_count) AS avg_queries,
                   MAX(memory_peak_kb) AS max_memory_kb
            FROM performance_log
            $where
            GROUP BY route
            ORDER BY avg_ms DESC
            LIMIT 30
        ");
        $st->execute($params);
        echo json_encode(array('success' => true, 'pages' => $st->fetchAll(PDO::FETCH_ASSOC)));
        exit;
    }

    // ── Top queries lentas (agregadas) ─────────────────────────────────────
    if ($action === 'slow_queries') {
        $stRaw = $conn->prepare("
            SELECT slow_queries
            FROM performance_log
            $where AND slow_queries IS NOT NULL
            ORDER BY created_at DESC
            LIMIT 500
        ");
        $stRaw->execute($params);

        $agg = array(); // hash => ['sql' => ..., 'count' => N, 'avg_ms' => ..., 'max_ms' => ...]
        foreach ($stRaw->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $arr = json_decode($json, true);
            if (!is_array($arr)) continue;
            foreach ($arr as $q) {
                if (!isset($q['sql'], $q['ms'])) continue;
                // Normaliza valores em literais pra agregar variações da mesma query
                $key = preg_replace("/'[^']*'/", "'?'", $q['sql']);
                $key = preg_replace('/\b\d+\b/', '?', $key);
                $h   = md5($key);
                if (!isset($agg[$h])) {
                    $agg[$h] = array('sql' => $key, 'count' => 0, 'total_ms' => 0, 'max_ms' => 0);
                }
                $agg[$h]['count']++;
                $agg[$h]['total_ms'] += $q['ms'];
                if ($q['ms'] > $agg[$h]['max_ms']) $agg[$h]['max_ms'] = $q['ms'];
            }
        }
        foreach ($agg as &$row) {
            $row['avg_ms'] = $row['count'] > 0 ? round($row['total_ms'] / $row['count'], 1) : 0;
            unset($row['total_ms']);
        }
        usort($agg, function ($a, $b) { return $b['avg_ms'] <=> $a['avg_ms']; });
        echo json_encode(array('success' => true, 'queries' => array_slice(array_values($agg), 0, 30)));
        exit;
    }

    // ── Requests recentes (lista crua) ─────────────────────────────────────
    if ($action === 'recent') {
        $limit = max(10, min(200, (int)($_GET['limit'] ?? 50)));
        $st = $conn->prepare("
            SELECT id, url, route, method, user_id, duration_ms,
                   queries_count, memory_peak_kb, status_code, created_at,
                   client_lcp_ms
            FROM performance_log
            $where
            ORDER BY created_at DESC
            LIMIT $limit
        ");
        $st->execute($params);
        echo json_encode(array('success' => true, 'requests' => $st->fetchAll(PDO::FETCH_ASSOC)));
        exit;
    }

    // ── Detalhe de uma request ─────────────────────────────────────────────
    if ($action === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        $st = $conn->prepare("SELECT * FROM performance_log WHERE id = ?");
        $st->execute(array($id));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['slow_queries'])) {
            $row['slow_queries'] = json_decode($row['slow_queries'], true);
        }
        echo json_encode(array('success' => true, 'request' => $row));
        exit;
    }

    // ── CSV export ─────────────────────────────────────────────────────────
    if ($action === 'export_csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="performance_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('Data', 'Rota', 'Metodo', 'Duracao (ms)', 'Queries', 'Memoria pico (KB)', 'Status', 'User ID'));
        $st = $conn->prepare("
            SELECT created_at, route, method, duration_ms, queries_count, memory_peak_kb, status_code, user_id
            FROM performance_log
            $where
            ORDER BY created_at DESC
        ");
        $st->execute($params);
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) fputcsv($out, $r);
        fclose($out);
        exit;
    }

    // ── RUM: cliente reporta métricas do browser ────────────────────────────
    if ($action === 'rum' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) { echo json_encode(array('success' => true)); exit; }
        $url  = isset($body['url']) ? substr((string)$body['url'], 0, 500) : '';
        $st = $conn->prepare("
            UPDATE performance_log
            SET client_fcp_ms = ?, client_lcp_ms = ?, client_tti_ms = ?, client_load_ms = ?
            WHERE url = ?
              AND user_id <=> ?
              AND created_at >= (NOW() - INTERVAL 30 SECOND)
            ORDER BY id DESC
            LIMIT 1
        ");
        $st->execute(array(
            isset($body['fcp']) ? (int)$body['fcp'] : null,
            isset($body['lcp']) ? (int)$body['lcp'] : null,
            isset($body['tti']) ? (int)$body['tti'] : null,
            isset($body['load']) ? (int)$body['load'] : null,
            $url,
            isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        ));
        echo json_encode(array('success' => true));
        exit;
    }

    // ── Purge (limpa logs antigos) ─────────────────────────────────────────
    if ($action === 'purge' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $days = max(1, min(365, (int)($_POST['days'] ?? 30)));
        $st = $conn->prepare("DELETE FROM performance_log WHERE created_at < (NOW() - INTERVAL ? DAY)");
        $st->execute(array($days));
        echo json_encode(array('success' => true, 'deleted' => $st->rowCount()));
        exit;
    }

    http_response_code(400);
    echo json_encode(array('success' => false, 'error' => 'Ação inválida'));

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => $e->getMessage()));
}

// ── Helpers ────────────────────────────────────────────────────────────────
function self_percentile(array $sorted, $p)
{
    if (empty($sorted)) return 0;
    $n   = count($sorted);
    $idx = (int)floor($p * ($n - 1));
    return $sorted[$idx];
}
