<?php
declare(strict_types=1);

/**
 * Teste do fluxo de timeout de sessao.
 * Verifica se o redirect apos timeout inclui cache-bust.
 *
 * Execute com PHP 8.1+:
 *   php database/migrations/tests/test_session_timeout.php
 */

require_once __DIR__ . '/../../../includes/security.php';

// Simula sessao expirada
$_SESSION = [
    'logged_in' => true,
    'user_id' => 1,
    'last_activity_at' => time() - 99999,
    'csrf_token' => 'token_antigo',
];

$GLOBALS['GLPI_SESSION_EXPIRED'] = true;

$url = security_timeout_redirect_url('Index.php');
echo "URL de redirect apos timeout: $url\n";

if (strpos($url, '_t=') !== false) {
    echo "OK: cache-bust presente na URL\n";
} else {
    echo "FALHA: cache-bust ausente na URL\n";
}

// Testa parse da URL
$parsed = parse_url($url);
parse_str($parsed['query'] ?? '', $query);
if (isset($query['_t']) && is_numeric($query['_t'])) {
    echo "OK: parametro _t e numerico\n";
} else {
    echo "FALHA: parametro _t invalido\n";
}
