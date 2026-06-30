<?php
/**
 * check_ip.php — verifica em tempo real se o IP cliente está bloqueado.
 *
 * Chamado pelo JS do formulário de login enquanto o usuário digita o login —
 * mostra um aviso ANTES do submit caso o IP esteja na blacklist.
 *
 * Resposta intencionalmente minimalista (não revela detalhes técnicos a
 * atacantes anônimos): { blocked: bool, message: string, blocked_at: '...' }
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/IpBlacklist.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    $ip = function_exists('security_client_ip') ? security_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip === '') {
        echo json_encode(['blocked' => false]); exit;
    }

    $conn = (new Database())->getConnection();
    $detail = null;
    if (!IpBlacklist::isBlocked($conn, $ip, $detail)) {
        echo json_encode(['blocked' => false]); exit;
    }

    // Bloqueado — devolve apenas o essencial para a UI
    echo json_encode([
        'blocked'    => true,
        'message'    => 'Seu acesso está temporariamente bloqueado por motivos de segurança. Procure o suporte para liberação.',
        'blocked_at' => $detail['blocked_at'] ?? null,
        'expires_at' => $detail['expires_at'] ?? null, // null = sem expiração automática
        'source'     => $detail['source'] ?? 'auto',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[check_ip] ' . $e->getMessage());
    echo json_encode(['blocked' => false]);
}
