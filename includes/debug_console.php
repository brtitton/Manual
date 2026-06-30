<?php
header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/classes/Permissions.php';

$host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isLocal = in_array($remote, ['127.0.0.1', '::1'], true)
    || strpos($host, 'localhost') !== false
    || strpos($host, '127.0.0.1') !== false;

$userLevel = Permissions::currentLevel();
$isDeveloper = Permissions::isDeveloper();
$isAdmin = Permissions::isAdmin();
$debugMode = 'auto';
try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/classes/AppSettings.php';
    $db = new Database();
    $conn = $db->getConnection();
    if ($conn instanceof PDO) {
        $debugMode = (string)AppSettings::get($conn, 'debug_console_mode', 'auto');
    }
} catch (Throwable $e) {
    error_log('[DEBUG_CONSOLE] Falha ao carregar configuracao: ' . $e->getMessage());
}

if ($debugMode === 'disabled') {
    $enabledByServer = false;
} elseif ($debugMode === 'enabled') {
    $enabledByServer = $isLocal || $isAdmin || $isDeveloper;
} else {
    $enabledByServer = $isLocal || $isAdmin;
}

$page = preg_replace('/[^a-zA-Z0-9_\.\-\/]/', '', (string)($_GET['page'] ?? ''));
$config = [
    'enabled' => $enabledByServer,
    'mode' => $debugMode,
    'local' => $isLocal,
    'admin' => $isAdmin,
    'developer' => $isDeveloper,
    'page' => $page,
    'userId' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
    'userLevel' => $userLevel ?: null,
    'serverTime' => date('c'),
    'php' => PHP_VERSION,
];
?>
(function () {
    'use strict';

    const serverConfig = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const storageKey = 'GLPI_DEBUG_CONSOLE';

    function readStorage() {
        try { return window.localStorage.getItem(storageKey); } catch (_) { return null; }
    }

    function writeStorage(value) {
        try { window.localStorage.setItem(storageKey, value); } catch (_) {}
    }

    function isEnabled() {
        const stored = readStorage();
        if (stored === '0') return false;
        if (stored === '1') return true;
        return Boolean(serverConfig.enabled);
    }

    function now() {
        return new Date().toLocaleTimeString('pt-BR', { hour12: false });
    }

    function safeData(data) {
        if (data instanceof Error) {
            return { name: data.name, message: data.message, stack: data.stack };
        }
        return data;
    }

    function print(level, area, message, data) {
        if (!isEnabled()) return;
        const method = console[level] ? level : 'log';
        const prefix = `[GLPI DEBUG ${now()}]${area ? ' [' + area + ']' : ''}`;
        if (typeof data === 'undefined') {
            console[method](prefix, message);
        } else {
            console[method](prefix, message, safeData(data));
        }
    }

    window.AppDebug = {
        config: serverConfig,
        enabled: isEnabled,
        on() { writeStorage('1'); print('info', 'core', 'Debug ativado. Recarregue a página para capturar desde o início.'); },
        off() { writeStorage('0'); console.info('[GLPI DEBUG]', 'Debug desativado. Recarregue a página para silenciar.'); },
        log(area, message, data) { print('log', area, message, data); },
        info(area, message, data) { print('info', area, message, data); },
        warn(area, message, data) { print('warn', area, message, data); },
        error(area, message, data) { print('error', area, message, data); },
        table(area, data) { if (isEnabled()) { console.groupCollapsed(`[GLPI DEBUG ${now()}] [${area}] tabela`); console.table(data); console.groupEnd(); } }
    };

    print('info', 'core', 'Console de diagnóstico carregado', serverConfig);

    window.addEventListener('error', function (event) {
        print('error', 'javascript', event.message, {
            file: event.filename,
            line: event.lineno,
            column: event.colno,
            error: safeData(event.error)
        });
    });

    window.addEventListener('unhandledrejection', function (event) {
        print('error', 'promise', 'Promise rejeitada sem tratamento', safeData(event.reason));
    });

    if (window.fetch && !window.fetch.__glpiDebugWrapped) {
        const originalFetch = window.fetch.bind(window);
        const wrappedFetch = async function (input, init) {
            const started = performance.now();
            const url = typeof input === 'string' ? input : (input && input.url) || String(input);
            const method = (init && init.method) || (input && input.method) || 'GET';

            print('info', 'fetch', `${method} ${url}`);

            try {
                const response = await originalFetch(input, init);
                const elapsed = Math.round(performance.now() - started);
                const payload = {
                    status: response.status,
                    ok: response.ok,
                    type: response.type,
                    redirected: response.redirected,
                    elapsedMs: elapsed,
                    contentType: response.headers.get('content-type') || ''
                };

                try {
                    const clone = response.clone();
                    const contentType = payload.contentType.toLowerCase();
                    if (contentType.includes('application/json')) {
                        const json = await clone.json();
                        payload.response = json;
                        if (json && json.success === false) {
                            print('warn', 'fetch', `${method} ${url} retornou success:false (${elapsed}ms)`, payload);
                        }
                    } else if (!response.ok) {
                        const text = await clone.text();
                        payload.responseText = text.slice(0, 1500);
                    }
                } catch (debugReadError) {
                    payload.debugReadError = safeData(debugReadError);
                }

                if (response.ok) {
                    print('info', 'fetch', `${method} ${url} -> ${response.status} (${elapsed}ms)`, payload);
                } else {
                    print('warn', 'fetch', `${method} ${url} -> ${response.status} (${elapsed}ms)`, payload);
                }

                return response;
            } catch (error) {
                const elapsed = Math.round(performance.now() - started);
                print('error', 'fetch', `${method} ${url} falhou (${elapsed}ms)`, error);
                throw error;
            }
        };
        wrappedFetch.__glpiDebugWrapped = true;
        window.fetch = wrappedFetch;
    }

    document.addEventListener('DOMContentLoaded', function () {
        print('info', 'dom', 'DOM pronto', {
            title: document.title,
            url: window.location.href,
            scripts: document.scripts.length,
            stylesheets: document.styleSheets.length
        });
    });
})();
