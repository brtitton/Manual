<?php

// Cache-bust automático: versão = filemtime do arquivo. Nunca esquecer de atualizar ?v= manual.
if (!function_exists('ver')) {
    function ver($path) {
        static $base;
        if (!isset($base)) {
            $base = realpath(__DIR__ . '/../') . DIRECTORY_SEPARATOR;
        }
        $abs = $base . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        return file_exists($abs) ? (string)filemtime($abs) : '0';
    }
}

// Minificação conservadora de CSS (remove comentários + colapsa espaços; preserva
// espaços em torno de :, >, ~, + para não alterar a semântica de seletores).
if (!function_exists('css_minify_text')) {
    function css_minify_text($css) {
        $css = preg_replace('~/\*[\s\S]*?\*/~', '', (string)$css);  // comentários (non-greedy, multi-linha)
        $css = preg_replace('/\s+/', ' ', $css);                    // espaços -> 1
        $css = preg_replace('/\s*([{};,])\s*/', '$1', $css);        // só símbolos seguros
        $css = str_replace(';}', '}', $css);
        return trim($css);
    }
}

// Lê um CSS resolvendo @import inline (concatena recursivamente). Retorna
// ['css' => string, 'mtime' => int]. O mtime é o MAIOR mtime entre o arquivo
// principal e todos os imports resolvidos — usado para invalidar o cache do
// .min sempre que QUALQUER módulo for tocado.
if (!function_exists('css_read_with_imports')) {
    function css_read_with_imports($absSrc, &$visited = array()) {
        if (!is_file($absSrc)) {
            return array('css' => '', 'mtime' => 0);
        }
        $absSrc = str_replace('\\', '/', $absSrc);
        // Proteção contra import cíclico
        if (isset($visited[$absSrc])) {
            return array('css' => "/* CSS-IMPORT: ciclo evitado em " . basename($absSrc) . " */\n", 'mtime' => 0);
        }
        $visited[$absSrc] = true;

        $css = (string)file_get_contents($absSrc);
        $maxMtime = (int)filemtime($absSrc);
        $dir = dirname($absSrc);

        // @import url('x.css');  @import "x.css";  @import url(x.css);
        // Ignora @import com `url(http...)` ou data:; também ignora se tem media query
        // (não é seguro inlinar nesses casos — devolve literal para o CSS).
        $pattern = '~@import\s+(?:url\(\s*)?["\']?([^"\'\)\s;]+)["\']?\s*\)?\s*;~i';
        $css = preg_replace_callback(
            $pattern,
            function ($m) use ($dir, &$maxMtime, &$visited) {
                $href = $m[1];
                // Pula URLs absolutas (http/https/data:) — mantém o @import literal
                if (preg_match('~^(https?:|//|data:)~i', $href)) {
                    return $m[0];
                }
                $importPath = $dir . '/' . ltrim($href, '/');
                $importPath = realpath($importPath);
                if (!$importPath || !is_file($importPath)) {
                    return "/* CSS-IMPORT FALHOU: {$href} */";
                }
                $rec = css_read_with_imports($importPath, $visited);
                if ($rec['mtime'] > $maxMtime) {
                    $maxMtime = $rec['mtime'];
                }
                return "\n/* === @import: " . basename($importPath) . " === */\n" . $rec['css'] . "\n";
            },
            $css
        );

        return array('css' => $css, 'mtime' => $maxMtime);
    }
}

// Retorna o href de um CSS já minificado (gera/atualiza o .min.css sob demanda).
// Resolve @import inline para que um único request HTTP entregue tudo.
// Fallback seguro: se a minificação falhar/encolher demais, usa o original.
if (!function_exists('css_min')) {
    function css_min($relPath) {
        static $base;
        if (!isset($base)) {
            $base = realpath(__DIR__ . '/../') . DIRECTORY_SEPARATOR;
        }
        $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
        $src = $base . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        if (!is_file($src)) {
            return $relPath . '?v=0';
        }
        $minRel = preg_replace('/\.css$/', '.min.css', $relPath);
        $min    = $base . str_replace('/', DIRECTORY_SEPARATOR, $minRel);

        // Resolve @import inline + descobre o mtime mais novo entre todos os módulos
        $rec = css_read_with_imports($src);
        $effectiveMtime = $rec['mtime'] ?: filemtime($src);

        // (Re)gera o .min quando ausente ou desatualizado E houver permissão de escrita.
        if (!is_file($min) || filemtime($min) < $effectiveMtime) {
            $out = css_minify_text($rec['css']);
            $orig = strlen($rec['css']);
            // só grava se o resultado for plausível (>= 20% do original)
            if ($out !== '' && strlen($out) >= $orig * 0.2) {
                @file_put_contents($min, $out);
                clearstatcache(true, $min);
            }
        }
        // Em produção (deploy copia o .min pronto) servimos o .min mesmo se a escrita
        // não foi possível. Só caímos no original se o .min não existir de fato.
        if (is_file($min)) {
            return $minRel . '?v=' . filemtime($min);
        }
        return $relPath . '?v=' . $effectiveMtime;
    }
}

/**
 * Escape HTML curto para uso em templates: <?= e($variavel) ?>.
 * Usa ENT_QUOTES e UTF-8 por padrão.
 */
if (!function_exists('e')) {
    function e($text, $flags = ENT_QUOTES, $encoding = 'UTF-8', $double_encode = true) {
        return htmlspecialchars((string)(isset($text) ? $text : ''), $flags, $encoding, $double_encode);
    }
}

/**
 * Sanitiza HTML rico (ex.: conteúdo de artigos KB) usando HTMLPurifier.
 * Remove scripts, event handlers e atributos/perigosos.
 */
if (!function_exists('app_purify_html')) {
    function app_purify_html($html) {
        $html = (string)(isset($html) ? $html : '');
        if ($html === '') {
            return '';
        }

        static $purifier = null;
        if ($purifier === null) {
            $autoload = __DIR__ . '/../vendor/autoload.php';
            if (is_file($autoload)) {
                require_once $autoload;
            }

            if (!class_exists('HTMLPurifier')) {
                $legacy = __DIR__ . '/../vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php';
                if (is_file($legacy)) {
                    require_once $legacy;
                }
            }

            if (class_exists('HTMLPurifier')) {
                $config = HTMLPurifier_Config::createDefault();
                $config->set('HTML.Allowed', 'p,br,strong,b,em,i,u,ol,ul,li,h2,h3,h4,blockquote,code,pre,table,thead,tbody,tr,th,td,a[href|title],img[src|alt|title|width|height]');
                $config->set('AutoFormat.RemoveEmpty', false);
                $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
                $purifier = new HTMLPurifier($config);
            } else {
                $purifier = false;
            }
        }

        if ($purifier instanceof HTMLPurifier) {
            return $purifier->purify($html);
        }

        // Fallback básico caso HTMLPurifier não esteja disponível
        $allowed = '<p><br><strong><b><em><i><u><ol><ul><li><h2><h3><h4><blockquote><code><pre><table><thead><tbody><tr><th><td><a><img>';
        $clean = strip_tags($html, $allowed);
        $clean = preg_replace('/\son\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/i', '', $clean);
        $clean = preg_replace('/javascript\s*:/i', '', $clean);
        return $clean;
    }
}

require_once __DIR__ . '/config/security_config.php';
require_once __DIR__ . '/environment.php';
require_once __DIR__ . '/classes/Permissions.php';
require_once __DIR__ . '/helpers/theme_helper.php';

// Profiler de performance — auto-inicia, grava apenas requests lentas (>200ms)
if (!class_exists('PerformanceProfiler')) {
    @require_once __DIR__ . '/classes/PerformanceProfiler.php';
    if (class_exists('PerformanceProfiler')) {
        PerformanceProfiler::init();
    }
}

// Injeção de scripts globais via output buffer:
//   - page-loader.js  → SEMPRE (indicador "Aguarde..." em navegação/fetch/forms)
//   - performance-beacon.js → apenas quando flag .perf_deep_profiling existir
if (!defined('GLPI_SCRIPTS_INJECTED')) {
    define('GLPI_SCRIPTS_INJECTED', true);
    if (is_file(__DIR__ . '/config/.perf_deep_profiling')) {
        define('PERF_DEEP_ENABLED', true);
    }
    // Base web do app (ex.: "/auto" localmente, "" se instalado na raiz).
    // Deriva de DOCUMENT_ROOT para funcionar em qualquer subpasta (local/produção).
    $__appRoot = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
    $__docRoot = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $__base = ($__docRoot !== '' && strpos($__appRoot, $__docRoot) === 0)
        ? rtrim(substr($__appRoot, strlen($__docRoot)), '/')
        : '';
    $__loaderSrc = $__base . '/includes/js/page-loader.js?v='
                 . (@filemtime(__DIR__ . '/js/page-loader.js') ?: time());
    $__beaconSrc = $__base . '/includes/js/performance-beacon.js?v='
                 . (@filemtime(__DIR__ . '/js/performance-beacon.js') ?: time());
    $__perfFlag  = __DIR__ . '/config/.perf_deep_profiling';
    ob_start(function ($buf) use ($__base, $__loaderSrc, $__beaconSrc, $__perfFlag) {
        if (stripos($buf, '</body>') === false) return $buf;

        // Injeta favicon no <head> se ainda não existir (evita 404 em /favicon.ico)
        if (stripos($buf, '</head>') !== false
            && stripos($buf, 'rel="icon"') === false
            && stripos($buf, "rel='icon'") === false
            && stripos($buf, 'rel="shortcut icon"') === false
        ) {
            $faviconHref = (function_exists('app_base_url') ? app_base_url() : $__base) . 'favicon.ico';
            $buf = str_ireplace(
                '</head>',
                '<link rel="icon" type="image/x-icon" href="' . htmlspecialchars($faviconHref, ENT_QUOTES, 'UTF-8') . '">' . "\n" . '</head>',
                $buf
            );
        }

        // Base web do app exposta ao JS (evita caminhos hardcoded /auto).
        $inject = '<script>window.APP_BASE=' . json_encode($__base) . ';</script>';
        $inject .= '<script src="' . htmlspecialchars($__loaderSrc, ENT_QUOTES, 'UTF-8') . '" defer></script>';
        if (is_file($__perfFlag)) {
            $inject .= '<script src="' . htmlspecialchars($__beaconSrc, ENT_QUOTES, 'UTF-8') . '" defer></script>';
        }
        return str_ireplace('</body>', $inject . '</body>', $buf);
    });
    unset($__base, $__appRoot, $__docRoot, $__loaderSrc, $__beaconSrc, $__perfFlag);
}

function security_apply_headers(): void {
    if (headers_sent()) {
        return;
    }

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Resource-Policy: same-origin');

    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function security_start_session() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        security_apply_headers();
        security_apply_configured_timezone();
        security_enforce_session_timeout(true);
        return;
    }

    security_apply_headers();

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    if (defined('PHP_VERSION_ID') && PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/', '', $secure, true);
    }

    session_start();
    security_apply_configured_timezone();
    security_enforce_session_timeout(true);
}

function security_session_idle_timeout_seconds(): int {
    static $timeout = null;
    if ($timeout !== null) {
        return $timeout;
    }

    $timeout = defined('APP_SESSION_IDLE_TIMEOUT_SECONDS') ? (int)APP_SESSION_IDLE_TIMEOUT_SECONDS : 900;
    try {
        require_once __DIR__ . '/config/database.php';
        require_once __DIR__ . '/classes/AppSettings.php';
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            $configured = (int)AppSettings::get($conn, 'session_idle_timeout_seconds', (string)$timeout);
            if ($configured > 0) {
                $timeout = $configured;
            }
        }
    } catch (Throwable $e) {
        error_log('[SECURITY] Falha ao carregar timeout de sessao: ' . $e->getMessage());
    }

    return max(60, $timeout);
}

/**
 * Verifica se o enforcement de timeout de inatividade está habilitado.
 * Lê app_settings.session_idle_timeout_enabled (default: '1' = ativado).
 * Resultado cacheado para evitar I/O por request.
 */
function security_session_idle_timeout_enabled(): bool {
    static $enabled = null;
    if ($enabled !== null) {
        return $enabled;
    }
    $enabled = true; // default: ativado
    try {
        require_once __DIR__ . '/config/database.php';
        require_once __DIR__ . '/classes/AppSettings.php';
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            $val = (string)AppSettings::get($conn, 'session_idle_timeout_enabled', '1');
            $enabled = ($val === '1');
        }
    } catch (Throwable $e) {
        error_log('[SECURITY] Falha ao carregar flag de timeout: ' . $e->getMessage());
    }
    return $enabled;
}

function security_apply_configured_timezone(): void {
    static $applied = false;
    if ($applied) {
        return;
    }
    $applied = true;

    $timezone = defined('APP_TIMEZONE') ? APP_TIMEZONE : 'America/Sao_Paulo';
    try {
        require_once __DIR__ . '/config/database.php';
        require_once __DIR__ . '/classes/AppSettings.php';
        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            $configured = trim((string)AppSettings::get($conn, 'app_timezone', $timezone));
            if ($configured !== '') {
                $timezone = $configured;
            }
        }
    } catch (Throwable $e) {
        error_log('[SECURITY] Falha ao carregar timezone configurado: ' . $e->getMessage());
    }

    try {
        new DateTimeZone($timezone);
        date_default_timezone_set($timezone);
    } catch (Throwable $e) {
        date_default_timezone_set('America/Sao_Paulo');
    }
}

function security_session_destroy_current(): void {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
        session_write_close();
    }
}

function security_session_was_expired(): bool {
    return !empty($GLOBALS['GLPI_SESSION_EXPIRED']);
}

function security_timeout_notice_cookie_name(): string {
    return 'glpi_timeout_notice';
}

function security_set_timeout_notice_cookie(): void {
    if (headers_sent()) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $options = [
        'expires' => time() + 60,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    setcookie(security_timeout_notice_cookie_name(), '1', $options);
}

function security_clear_timeout_notice_cookie(): void {
    if (headers_sent()) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $options = [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    setcookie(security_timeout_notice_cookie_name(), '', $options);
}

function security_timeout_redirect_url(string $redirect): string {
    if (!security_session_was_expired()) {
        return $redirect;
    }

    // Usa cookie de curta duração em vez de parâmetro na URL.
    // Assim o aviso só aparece uma vez e não fica preso em bookmark/favoritos.
    security_set_timeout_notice_cookie();

    // Adiciona cache-bust para forcar o navegador a buscar a pagina de login atualizada
    // apos a sessao ser derrubada por inatividade, evitando erro de CSRF token antigo.
    $separator = strpos($redirect, '?') === false ? '?' : '&';
    return $redirect . $separator . '_t=' . time();
}

function security_enforce_session_timeout(bool $touch = true): bool {
    if (!isset($_SESSION['logged_in'], $_SESSION['user_id'])
        || $_SESSION['logged_in'] !== true
        || (int)$_SESSION['user_id'] <= 0
    ) {
        return true;
    }

    // Flag mestre: se desativado no painel, só atualiza last_activity e segue
    if (!security_session_idle_timeout_enabled()) {
        if ($touch) {
            $_SESSION['last_activity_at'] = time();
        }
        return true;
    }

    $now = time();
    $lastActivity = (int)($_SESSION['last_activity_at'] ?? $now);
    $timeout = security_session_idle_timeout_seconds();

    if (($now - $lastActivity) > $timeout) {
        $GLOBALS['GLPI_SESSION_EXPIRED'] = true;
        security_log_denied('Sessão encerrada por inatividade.', [
            'user_id' => (int)($_SESSION['user_id'] ?? 0),
            'last_activity_at' => $lastActivity,
            'idle_seconds' => $now - $lastActivity,
        ]);
        security_session_destroy_current();
        return false;
    }

    if ($touch) {
        $_SESSION['last_activity_at'] = $now;
    }

    return true;
}

function security_touch_session_activity(): void {
    if (security_is_logged_in()) {
        $_SESSION['last_activity_at'] = time();
    }
}

function security_client_ip(): string {
    $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';

    // Lista de proxies confiáveis: constante TRUSTED_PROXIES ou env GLPI_TRUSTED_PROXIES
    $trustedRaw = defined('TRUSTED_PROXIES') ? TRUSTED_PROXIES : app_env('GLPI_TRUSTED_PROXIES', '');
    $trustedProxies = [];
    if (is_string($trustedRaw) && $trustedRaw !== '') {
        $trustedProxies = array_filter(array_map('trim', explode(',', $trustedRaw)));
    }

    // Sem proxy confiável configurado: usa REMOTE_ADDR diretamente
    if ($trustedProxies === [] || !in_array($remoteAddr, $trustedProxies, true)) {
        $ip = filter_var($remoteAddr, FILTER_VALIDATE_IP);
        return $ip !== false ? $ip : '';
    }

    // Proxy confiável: tenta headers na ordem de preferência
    $headers = [
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        $_SERVER['HTTP_CLIENT_IP'] ?? '',
    ];

    foreach ($headers as $value) {
        $value = trim((string)$value);
        if ($value === '') {
            continue;
        }

        $ips = array_map('trim', explode(',', $value));
        foreach ($ips as $ip) {
            $ip = filter_var($ip, FILTER_VALIDATE_IP);
            if ($ip !== false) {
                return $ip;
            }
        }
    }

    $ip = filter_var($remoteAddr, FILTER_VALIDATE_IP);
    return $ip !== false ? $ip : '';
}

function security_log_denied(string $reason, array $metadata = []): void {
    try {
        require_once __DIR__ . '/config/database.php';
        require_once __DIR__ . '/audit.php';

        $db = new Database();
        $conn = $db->getConnection();
        if ($conn instanceof PDO) {
            audit_log($conn, 'access_denied', 'security', null, $reason, array_merge([
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
                'method' => $_SERVER['REQUEST_METHOD'] ?? '',
                'ip' => security_client_ip(),
            ], $metadata));
        }
    } catch (Throwable $e) {
        error_log('[SECURITY] Falha ao registrar acesso negado: ' . $e->getMessage());
    }
}

function security_is_logged_in() {
    return Permissions::isLoggedIn();
}

function security_is_admin() {
    return Permissions::isAdmin();
}

function security_is_developer() {
    return Permissions::isDeveloper();
}

function security_is_admin_or_developer() {
    return security_is_admin() || security_is_developer();
}

function security_json(array $data, $status = 200) {
    security_apply_headers();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function security_require_login_json() {
    security_start_session();
    if (!security_is_logged_in()) {
        security_log_denied('Acesso negado: usuário não autenticado.', ['required' => 'login']);
        $message = security_session_was_expired() ? 'Sessão expirada por inatividade.' : 'Não autorizado';
        security_json([
            'success' => false,
            'message' => $message,
            'code' => security_session_was_expired() ? 'session_timeout' : 'unauthorized',
        ], 401);
    }
}

function security_require_admin_json() {
    security_require_login_json();
    if (!security_is_admin()) {
        security_log_denied('Acesso negado: perfil administrativo obrigatório.', ['required' => 'admin']);
        security_json(['success' => false, 'message' => 'Acesso restrito a administradores'], 403);
    }
}

function security_require_developer_json() {
    security_require_login_json();
    if (!security_is_developer()) {
        security_log_denied('Acesso negado: perfil desenvolvedor obrigatório.', ['required' => 'developer']);
        security_json(['success' => false, 'message' => 'Acesso restrito a desenvolvedores'], 403);
    }
}

function security_require_admin_or_developer_json() {
    security_require_login_json();
    if (!security_is_admin_or_developer()) {
        security_log_denied('Acesso negado: perfil administrativo ou desenvolvedor obrigatório.', ['required' => 'admin_or_developer']);
        security_json(['success' => false, 'message' => 'Acesso restrito a administradores ou desenvolvedores'], 403);
    }
}

function security_require_permission_json(string $permission, string $message = 'Acesso negado') {
    security_require_login_json();

    if (!method_exists(Permissions::class, $permission) || !call_user_func([Permissions::class, $permission])) {
        security_log_denied('Acesso negado: permissão funcional obrigatória.', ['required_permission' => $permission]);
        security_json(['success' => false, 'message' => $message], 403);
    }
}

function security_require_manage_users_json() {
    security_require_permission_json('canManageUsers', 'Acesso restrito à gestão de usuários');
}

function security_require_manage_tickets_json() {
    security_require_permission_json('canManageTickets', 'Acesso restrito à gestão de chamados');
}

function security_require_manage_dynamic_forms_json() {
    security_require_permission_json('canManageDynamicForms', 'Acesso restrito à gestão de formulários dinâmicos');
}

function security_require_developer_tools_json() {
    security_require_permission_json('canUseDeveloperTools', 'Acesso restrito a desenvolvedores');
}

function security_require_server_check_json() {
    security_require_permission_json('canRunServerCheck', 'Acesso restrito ao Check Servidor');
}

function security_require_technical_export_json() {
    security_require_permission_json('canExportTechnicalData', 'Acesso restrito às exportações técnicas');
}

function security_technical_exports_unlocked(): bool {
    return !empty($_SESSION['technical_exports_unlocked_until'])
        && (int)$_SESSION['technical_exports_unlocked_until'] >= time();
}

function security_unlock_technical_exports(int $ttlSeconds = 900): void {
    $_SESSION['technical_exports_unlocked_until'] = time() + max(60, $ttlSeconds);
}

function security_lock_technical_exports(): void {
    unset($_SESSION['technical_exports_unlocked_until']);
}

function security_require_technical_export_unlock_json(): void {
    if (!security_technical_exports_unlocked()) {
        security_log_denied('Exportações técnicas bloqueadas por confirmação de senha pendente.', [
            'required' => 'technical_exports_password',
        ]);
        security_json([
            'success' => false,
            'message' => 'Confirme sua senha para acessar as exportações técnicas.',
            'locked' => true,
        ], 403);
    }
}

function security_require_asset_grid_lookup_json() {
    security_require_permission_json('canUseAssetGridLookups', 'Acesso restrito a usuários autenticados');
}

function security_require_manage_ticket_types_json() {
    security_require_permission_json('canManageTicketTypes', 'Acesso restrito à configuração de tipos de chamados');
}

function security_require_manage_sla_json() {
    security_require_permission_json('canManageSla', 'Acesso restrito à configuração de SLA');
}

function security_require_manage_scheduled_tasks_json() {
    security_require_permission_json('canManageScheduledTasks', 'Acesso restrito ao agendamento de tarefas');
}

function security_require_view_audit_json() {
    security_require_permission_json('canViewAudit', 'Acesso restrito à auditoria do sistema');
}

function security_require_manage_announcements_json() {
    security_require_permission_json('canManageAnnouncements', 'Acesso restrito à central de avisos');
}

function security_require_manage_knowledge_base_json() {
    security_require_permission_json('canManageKnowledgeBase', 'Acesso restrito à gestão da Base Conhecimento');
}

function security_require_manage_system_settings_json() {
    security_require_permission_json('canManageSystemSettings', 'Acesso restrito às configurações do sistema');
}

function security_require_system_update_json() {
    security_require_permission_json('canManageSystemUpdates', 'Acesso restrito à atualização de sistema');
}

function security_require_login_redirect($redirect = 'Index.php') {
    security_start_session();
    if (!defined('CACHE_V')) {
        define('CACHE_V', isset($_SESSION['cache_v']) ? (string)$_SESSION['cache_v'] : '0');
    }
    if (!security_is_logged_in()) {
        security_log_denied('Redirecionado por falta de autenticação.', ['redirect' => $redirect]);
        header('Location: ' . security_timeout_redirect_url($redirect));
        exit;
    }
}

function security_require_admin_redirect($redirect = 'home.php') {
    security_require_login_redirect($redirect);
    if (!security_is_admin()) {
        security_log_denied('Redirecionado por falta de perfil administrativo.', ['redirect' => $redirect]);
        header('Location: ' . $redirect);
        exit;
    }
}

function security_require_admin_or_developer_redirect($redirect = 'home.php') {
    security_require_login_redirect($redirect);
    if (!security_is_admin_or_developer()) {
        security_log_denied('Redirecionado por falta de perfil administrativo ou desenvolvedor.', ['redirect' => $redirect]);
        header('Location: ' . $redirect);
        exit;
    }
}

function security_require_permission_redirect(string $permission, string $redirect = 'home.php') {
    security_require_login_redirect($redirect);

    if (!method_exists(Permissions::class, $permission) || !call_user_func([Permissions::class, $permission])) {
        security_log_denied('Redirecionado por falta de permissão funcional.', [
            'required_permission' => $permission,
            'redirect' => $redirect,
        ]);
        header('Location: ' . $redirect);
        exit;
    }
}

function security_require_developer_tools_redirect($redirect = 'home.php') {
    security_require_permission_redirect('canUseDeveloperTools', $redirect);
}

function security_csrf_token() {
    security_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function security_validate_csrf($token) {
    security_start_session();
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function security_require_csrf_json($token) {
    if (!security_validate_csrf($token)) {
        security_log_denied('Token CSRF inválido.', ['required' => 'csrf']);
        security_json(['success' => false, 'message' => 'Token CSRF inválido'], 403);
    }
}

function security_require_post_json() {
    if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') !== 'POST') {
        security_log_denied('Método HTTP inválido.', ['required_method' => 'POST']);
        security_json(['success' => false, 'message' => 'Método inválido'], 405);
    }
}

function security_password_policy(?string $password, array $context = []): array {
    $password = (string)$password;
    $login = strtolower((string)($context['login'] ?? ''));
    $email = strtolower((string)($context['email'] ?? ''));
    $name = strtolower((string)($context['name'] ?? ''));

    $errors = [];
    if (strlen($password) < 10) {
        $errors[] = 'A senha deve ter pelo menos 10 caracteres.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'A senha deve conter pelo menos uma letra maiúscula.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'A senha deve conter pelo menos uma letra minúscula.';
    }
    if (!preg_match('/\d/', $password)) {
        $errors[] = 'A senha deve conter pelo menos um número.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'A senha deve conter pelo menos um caractere especial.';
    }
    if (preg_match('/(.)\1{3,}/', $password)) {
        $errors[] = 'A senha não deve conter o mesmo caractere repetido muitas vezes.';
    }
    if ($login !== '' && str_contains(strtolower($password), $login)) {
        $errors[] = 'A senha não deve conter o login do usuário.';
    }
    if ($email !== '') {
        $emailUser = strtolower((string)strstr($email, '@', true));
        if ($emailUser !== '' && str_contains(strtolower($password), $emailUser)) {
            $errors[] = 'A senha não deve conter parte do e-mail.';
        }
    }
    if ($name !== '') {
        $parts = preg_split('/\s+/', $name) ?: [];
        foreach ($parts as $part) {
            $part = strtolower(trim($part));
            if (strlen($part) >= 4 && str_contains(strtolower($password), $part)) {
                $errors[] = 'A senha não deve conter partes do nome.';
                break;
            }
        }
    }

    return [
        'valid' => empty($errors),
        'errors' => $errors,
        'message' => empty($errors) ? 'Senha válida.' : implode(' ', $errors),
    ];
}

function security_login_attempts_ensure_table(PDO $conn): void {
    static $checked = false;
    if ($checked) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'login_attempts'
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() === 0) {
        error_log('[security] Tabela login_attempts nao encontrada. Aplique a migration de schema.');
    }

    $checked = true;
}

function security_login_lock_status(PDO $conn, string $login): array {
    security_login_attempts_ensure_table($conn);

    $login = strtolower(trim($login));
    $ip = security_client_ip();
    $maxAttempts = defined('LOGIN_MAX_FAILED_ATTEMPTS') ? (int)LOGIN_MAX_FAILED_ATTEMPTS : 3;
    $windowMinutes = defined('LOGIN_ATTEMPT_WINDOW_MINUTES') ? (int)LOGIN_ATTEMPT_WINDOW_MINUTES : 15;
    $lockMinutes = defined('LOGIN_LOCK_MINUTES') ? (int)LOGIN_LOCK_MINUTES : 15;

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM login_attempts
        WHERE login = :login
          AND ip_address = :ip
          AND success = 0
          AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$windowMinutes} MINUTE)
    ");
    $stmt->execute([
        ':login' => $login,
        ':ip' => $ip,
    ]);

    $attempts = (int)$stmt->fetchColumn();

    if ($attempts < $maxAttempts) {
        return ['locked' => false, 'attempts' => $attempts, 'remaining_minutes' => 0];
    }

    $stmtLast = $conn->prepare("
        SELECT TIMESTAMPDIFF(MINUTE, MAX(attempted_at), NOW())
        FROM login_attempts
        WHERE login = :login
          AND ip_address = :ip
          AND success = 0
          AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$windowMinutes} MINUTE)
    ");
    $stmtLast->execute([
        ':login' => $login,
        ':ip' => $ip,
    ]);

    $minutesSinceLast = max(0, (int)$stmtLast->fetchColumn());
    $remaining = max(1, $lockMinutes - $minutesSinceLast);

    return ['locked' => $remaining > 0, 'attempts' => $attempts, 'remaining_minutes' => $remaining];
}

function security_register_login_attempt(PDO $conn, string $login, bool $success): void {
    security_login_attempts_ensure_table($conn);

    $stmt = $conn->prepare("
        INSERT INTO login_attempts (login, ip_address, success, attempted_at)
        VALUES (:login, :ip, :success, NOW())
    ");
    $stmt->execute([
        ':login' => strtolower(trim($login)),
        ':ip' => security_client_ip(),
        ':success' => $success ? 1 : 0,
    ]);

    if ($success) {
        $cleanup = $conn->prepare("
            DELETE FROM login_attempts
            WHERE login = :login
              AND ip_address = :ip
              AND success = 0
        ");
        $cleanup->execute([
            ':login' => strtolower(trim($login)),
            ':ip' => security_client_ip(),
        ]);
    }
}

function security_user_can_access_ticket($conn, $ticketId) {
    if (security_is_admin()) {
        return true;
    }

    $stmt = $conn->prepare("
        SELECT usuario_id, email, atendente_id
        FROM chamados
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$ticketId]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        return false;
    }

    $userId = (int)(isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0);
    $userEmail = strtolower(trim((string)(isset($_SESSION['user_email']) ? $_SESSION['user_email'] : '')));

    if ($userId > 0 && (int)(isset($ticket['usuario_id']) ? $ticket['usuario_id'] : 0) === $userId) {
        return true;
    }

    if ($userId > 0 && (int)(isset($ticket['atendente_id']) ? $ticket['atendente_id'] : 0) === $userId) {
        return true;
    }

    return $userEmail !== ''
        && strtolower(trim((string)(isset($ticket['email']) ? $ticket['email'] : ''))) === $userEmail;
}

/**
 * Rate limiting por chave. Encerra com HTTP 429 se o limite for excedido.
 * Usa APCu (preferencial) com fallback para arquivo temporário.
 *
 * @param string $key           Chave única (ex: 'webhook_' . $ip)
 * @param int    $max           Máximo de requisições na janela
 * @param int    $windowSeconds Duração da janela em segundos
 */
function security_rate_limit(string $key, int $max = 60, int $windowSeconds = 60): void {
    $sanitized = 'rl_' . hash('sha256', $key);

    if (function_exists('apcu_fetch')) {
        $data = apcu_fetch($sanitized);
        $now  = time();
        if ($data === false) {
            apcu_store($sanitized, ['c' => 1, 'r' => $now + $windowSeconds], $windowSeconds);
            return;
        }
        if ((int)$data['c'] >= $max) {
            http_response_code(429);
            header('Retry-After: ' . max(0, (int)$data['r'] - $now));
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'message' => 'Muitas requisições. Tente novamente em instantes.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        apcu_cas($sanitized, $data, ['c' => (int)$data['c'] + 1, 'r' => $data['r']]);
        return;
    }

    // Fallback: arquivo temporário
    $dir  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'glpi_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . DIRECTORY_SEPARATOR . $sanitized . '.json';
    $now  = time();
    $data = null;

    if (is_file($file)) {
        $raw = @file_get_contents($file);
        if ($raw !== false) $data = @json_decode($raw, true);
    }

    if (!is_array($data) || (int)($data['r'] ?? 0) <= $now) {
        @file_put_contents($file, json_encode(['c' => 1, 'r' => $now + $windowSeconds]), LOCK_EX);
        return;
    }

    if ((int)$data['c'] >= $max) {
        http_response_code(429);
        header('Retry-After: ' . max(0, (int)$data['r'] - $now));
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => 'Muitas requisições. Tente novamente em instantes.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data['c']++;
    @file_put_contents($file, json_encode($data), LOCK_EX);
}
