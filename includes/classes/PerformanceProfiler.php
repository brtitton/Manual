<?php
/**
 * PerformanceProfiler — mede tempo, memória e queries de cada request.
 *
 * Auto-inicializa via include em security.php.
 * Grava em performance_log via register_shutdown_function (assíncrono no fluxo do usuário).
 *
 * Threshold: só grava se request > MIN_DURATION_MS (evita ruído).
 * Slow queries: só registra queries > MIN_QUERY_MS individuais.
 */
class PerformanceProfiler
{
    const TABLE             = 'performance_log';
    const MIN_DURATION_MS   = 200;   // Não loga requests < 200ms (ruído)
    const MIN_QUERY_MS      = 50;    // Slow query individual
    const MAX_SLOW_QUERIES  = 10;    // Top-N por request
    const MAX_URL_LEN       = 500;

    // (D) Alerta para suporte por e-mail quando uma request passa do limite crítico
    const ALERT_DURATION_MS = 1500;  // Acima de 1,5s vira alerta (2s já é má experiência)
    const ALERT_DEBOUNCE_S  = 1800;  // 30 min entre alertas da mesma rota

    private static $startTime    = null;
    private static $startMemory  = 0;
    private static $queries      = array();   // [['sql' => '...', 'ms' => 12.4], ...]
    private static $queryCount   = 0;
    private static $queryTotalMs = 0;
    private static $enabled      = true;
    private static $registered   = false;

    /** Inicializa o profiler (chamado por security.php ou bootstrap) */
    public static function init()
    {
        if (self::$registered) return;
        self::$registered = true;

        self::$startTime   = microtime(true);
        self::$startMemory = memory_get_usage(true);

        register_shutdown_function(array(__CLASS__, 'finalize'));
    }

    /** Pausar temporariamente (ex: endpoint que não deve ser medido) */
    public static function disable() { self::$enabled = false; }
    public static function enable()  { self::$enabled = true; }

    /** Registra uma query individual (chamada pelo wrapper do PDO) */
    public static function trackQuery($sql, $durationMs)
    {
        self::$queryCount++;
        self::$queryTotalMs += $durationMs;

        if ($durationMs >= self::MIN_QUERY_MS) {
            self::$queries[] = array(
                'sql' => substr(preg_replace('/\s+/', ' ', trim((string)$sql)), 0, 400),
                'ms'  => round((float)$durationMs, 2),
            );
        }
    }

    /** Retorna métricas em tempo real (para a página "profile esta tela") */
    public static function snapshot()
    {
        if (self::$startTime === null) return null;
        $now      = microtime(true);
        $duration = ($now - self::$startTime) * 1000;

        usort(self::$queries, function($a, $b) { return $b['ms'] <=> $a['ms']; });

        return array(
            'duration_ms'     => round($duration, 1),
            'memory_kb'       => intval(memory_get_usage(true) / 1024),
            'memory_peak_kb'  => intval(memory_get_peak_usage(true) / 1024),
            'queries_count'   => self::$queryCount,
            'queries_time_ms' => round(self::$queryTotalMs, 1),
            'slow_queries'    => array_slice(self::$queries, 0, self::MAX_SLOW_QUERIES),
        );
    }

    /** Hook de shutdown — grava no banco se passou do threshold */
    public static function finalize()
    {
        if (!self::$enabled || self::$startTime === null) return;

        $duration = (microtime(true) - self::$startTime) * 1000;
        if ($duration < self::MIN_DURATION_MS) return;

        try {
            // Conexão dedicada — não usar conexão de request que pode estar em transação
            if (!class_exists('Database')) {
                @require_once __DIR__ . '/../config/database.php';
            }
            if (!class_exists('Database')) return;

            $db   = new Database();
            $conn = $db->getConnection();
            if (!$conn) return;

            $url     = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'cli';
            $method  = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
            $route   = self::extractRoute($url);
            $ip      = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
            $ua      = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
            $userId  = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $level   = isset($_SESSION['user_nivel']) ? (string)$_SESSION['user_nivel']
                       : (isset($_SESSION['user_level']) ? (string)$_SESSION['user_level'] : null);
            $status  = function_exists('http_response_code') ? (http_response_code() ?: 200) : 200;

            usort(self::$queries, function($a, $b) { return $b['ms'] <=> $a['ms']; });
            $slowQueries = array_slice(self::$queries, 0, self::MAX_SLOW_QUERIES);

            $sql = "INSERT INTO " . self::TABLE . "
                    (url, route, method, user_id, user_level,
                     duration_ms, memory_kb, memory_peak_kb,
                     queries_count, queries_time_ms, slow_queries,
                     status_code, ip, user_agent)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $st = $conn->prepare($sql);
            $st->execute(array(
                substr($url, 0, self::MAX_URL_LEN),
                $route,
                $method,
                $userId,
                $level,
                intval($duration),
                intval(memory_get_usage(true) / 1024),
                intval(memory_get_peak_usage(true) / 1024),
                self::$queryCount,
                intval(self::$queryTotalMs),
                $slowQueries ? json_encode($slowQueries, JSON_UNESCAPED_UNICODE) : null,
                $status,
                $ip,
                $ua,
            ));

            // (D) Alerta crítico para suporte
            if ($duration >= self::ALERT_DURATION_MS) {
                self::maybeSendCriticalAlert($conn, $route, $url, $method, $duration, $slowQueries, $userId);
            }
        } catch (Exception $e) {
            // Nunca quebrar a request por erro de profiler
            error_log('[PerformanceProfiler] ' . $e->getMessage());
        }
    }

    /**
     * (D) Envia e-mail para o suporte quando uma route passa do limite crítico.
     * Debounce por route (30 min) via arquivo lock para evitar inundação.
     */
    private static function maybeSendCriticalAlert(PDO $conn, $route, $url, $method, $duration, $slowQueries, $userId): void
    {
        try {
            @require_once __DIR__ . '/../helpers/email_dispatch.php';
            @require_once __DIR__ . '/../helpers/email_template.php';
            @require_once __DIR__ . '/EmailLog.php';
            @require_once __DIR__ . '/AppSettings.php';
            @require_once __DIR__ . '/../api/email/enviar_email_simples.php';

            if (!function_exists('email_dispatch_allowed') || !email_dispatch_allowed($conn, 'performance', 'support')) {
                if (class_exists('EmailLog')) {
                    EmailLog::record('performance', 'skip', ['extra' => ['route' => $route, 'reason' => 'toggle off']]);
                }
                return;
            }

            // Debounce — 1 lock por route
            $lockDir = realpath(__DIR__ . '/../logs') ?: (__DIR__ . '/../logs');
            if (!is_dir($lockDir)) { @mkdir($lockDir, 0775, true); }
            $lockFile = $lockDir . DIRECTORY_SEPARATOR . 'perf_alert_' . md5((string)$route) . '.lock';
            if (is_file($lockFile) && (time() - filemtime($lockFile)) < self::ALERT_DEBOUNCE_S) {
                return; // Já alertou recentemente
            }
            @touch($lockFile);

            $supportEmail = (string)AppSettings::get($conn, 'tihelpdesk_archive_email', 'tihelpdesk@cohab.mg.gov.br');
            if (!filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) { return; }

            $color = function_exists('email_color_for_user') ? email_color_for_user($conn, (int)$userId) : ['primary' => '#dc2626', 'dark' => '#991b1b', 'soft' => '#fee2e2'];
            $slowList = '';
            if (is_array($slowQueries) && !empty($slowQueries)) {
                $slowList = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:10px 0;font-size:12px;border-collapse:collapse;">';
                $slowList .= '<thead><tr><th align="left" style="padding:6px;border-bottom:1px solid #e2e8f0;color:#64748b;">Query (ms)</th><th align="left" style="padding:6px;border-bottom:1px solid #e2e8f0;color:#64748b;">SQL (resumo)</th></tr></thead><tbody>';
                foreach (array_slice($slowQueries, 0, 5) as $q) {
                    $sqlShort = htmlspecialchars(substr((string)($q['sql'] ?? ''), 0, 180), ENT_QUOTES, 'UTF-8');
                    $ms = (int)($q['ms'] ?? 0);
                    $slowList .= '<tr><td style="padding:6px;border-bottom:1px solid #f1f5f9;color:#dc2626;font-weight:600;">' . $ms . ' ms</td><td style="padding:6px;border-bottom:1px solid #f1f5f9;font-family:monospace;color:#1e293b;">' . $sqlShort . '</td></tr>';
                }
                $slowList .= '</tbody></table>';
            }

            $body = '<p style="margin:0 0 12px;"><strong>Alerta de performance:</strong> uma request passou de ' . self::ALERT_DURATION_MS . ' ms.</p>'
                  . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:6px 0;font-size:14px;">'
                  . '<tr><td style="padding:6px 0;color:#64748b;width:120px;">Rota</td><td style="padding:6px 0;color:#1e293b;font-weight:600;font-family:monospace;">' . htmlspecialchars((string)$route, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td style="padding:6px 0;color:#64748b;">URL</td><td style="padding:6px 0;color:#1e293b;font-family:monospace;font-size:12px;word-break:break-all;">' . htmlspecialchars((string)$url, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td style="padding:6px 0;color:#64748b;">Método</td><td style="padding:6px 0;color:#1e293b;font-weight:600;">' . htmlspecialchars((string)$method, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                  . '<tr><td style="padding:6px 0;color:#64748b;">Duração</td><td style="padding:6px 0;color:#dc2626;font-weight:700;">' . (int)$duration . ' ms</td></tr>'
                  . '<tr><td style="padding:6px 0;color:#64748b;">Usuário</td><td style="padding:6px 0;color:#1e293b;">#' . (int)$userId . '</td></tr>'
                  . '</table>'
                  . ($slowList ? '<div style="margin-top:14px;"><strong style="font-size:13px;color:#64748b;">Top queries lentas:</strong>' . $slowList . '</div>' : '')
                  . '<p style="margin:12px 0 0;color:#64748b;font-size:12px;">Próximo alerta da mesma rota só será enviado após ' . (int)(self::ALERT_DEBOUNCE_S / 60) . ' minutos (debounce).</p>';

            if (function_exists('email_render_html')) {
                $html = email_render_html('Alerta de performance — ' . (int)$duration . ' ms', 'Performance crítica', $body, $color, ['status_badge' => ['label' => 'Crítico', 'kind' => 'danger']]);
            } else {
                $html = '<div style="font-family:Arial;padding:20px;background:#f4f6f8;">' . $body . '</div>';
            }

            EmailLog::record('performance', 'ini', ['to' => $supportEmail, 'extra' => ['route' => $route, 'duration_ms' => (int)$duration]]);
            $r = enviarEmailSMTP($supportEmail, '[ALERTA] Performance crítica — ' . (int)$duration . ' ms em ' . $route, $html, 'TI Helpdesk');
            EmailLog::record('performance', !empty($r['success']) ? 'ok' : 'fail', [
                'to'    => $supportEmail,
                'error' => !empty($r['success']) ? null : ($r['message'] ?? '(sem detalhe)'),
                'extra' => ['route' => $route, 'duration_ms' => (int)$duration],
            ]);
        } catch (Throwable $e) {
            error_log('[PerformanceProfiler::maybeSendCriticalAlert] ' . $e->getMessage());
        }
    }

    /** Extrai rota canônica da URL (sem querystring, sem IDs) */
    private static function extractRoute($url)
    {
        $url = strtok($url, '?');
        $url = preg_replace('#/\d+(?=/|$)#', '/:id', $url);
        return substr($url, 0, 200);
    }
}
