<?php
/**
 * IpBlacklist — bloqueio de IPs (auto + manual).
 *
 * Auto: quando um mesmo IP acumula N falhas de login em qualquer usuário dentro
 *       de uma janela de X minutos, o IP é bloqueado SEM EXPIRAÇÃO automática —
 *       só admin pode desbloquear (pelo painel).
 *
 * Manual: admin adiciona/remove IPs pelo painel, opcionalmente com data de
 *         expiração.
 *
 * Settings em app_settings (grupo 'security'):
 *   ip_blacklist_max_failures   (default 5)
 *   ip_blacklist_window_minutes (default 15)
 */
class IpBlacklist
{
    const TABLE = 'ip_blacklist';

    /** Retorna true se o IP está bloqueado (e não expirado) ou false. Carrega contexto se passar $detail por ref. */
    public static function isBlocked(PDO $conn, string $ip, ?array &$detail = null): bool
    {
        if ($ip === '') { return false; }
        try {
            $stmt = $conn->prepare("
                SELECT id, ip_address, reason, source, attempts_count, last_login_tried,
                       blocked_at, expires_at
                FROM " . self::TABLE . "
                WHERE ip_address = ?
                  AND unblocked_at IS NULL
                  AND (expires_at IS NULL OR expires_at > NOW())
                LIMIT 1
            ");
            $stmt->execute([$ip]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) { return false; }
            $detail = $row;
            return true;
        } catch (Throwable $e) {
            error_log('[IpBlacklist::isBlocked] ' . $e->getMessage());
            return false;
        }
    }

    /** Bloqueia um IP. $expiresAt = null → bloqueio indefinido (só admin desbloqueia). */
    public static function block(PDO $conn, string $ip, string $reason, string $source = 'auto', ?string $expiresAt = null, ?int $createdBy = null, ?string $lastLoginTried = null, int $attempts = 0): bool
    {
        if ($ip === '') { return false; }
        try {
            // UPSERT — se já existe, atualiza (reativa se estava desbloqueado)
            $sql = "INSERT INTO " . self::TABLE . "
                    (ip_address, reason, source, attempts_count, last_login_tried, expires_at, created_by_user_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        reason = VALUES(reason),
                        source = VALUES(source),
                        attempts_count = VALUES(attempts_count),
                        last_login_tried = VALUES(last_login_tried),
                        expires_at = VALUES(expires_at),
                        created_by_user_id = COALESCE(VALUES(created_by_user_id), created_by_user_id),
                        blocked_at = CURRENT_TIMESTAMP,
                        unblocked_at = NULL,
                        unblocked_by_user_id = NULL";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $ip, $reason, $source, max(0, $attempts), $lastLoginTried, $expiresAt, $createdBy,
            ]);
            return true;
        } catch (Throwable $e) {
            error_log('[IpBlacklist::block] ' . $e->getMessage());
            return false;
        }
    }

    /** Desbloqueia um IP (apenas admin). */
    public static function unblock(PDO $conn, string $ip, ?int $unblockedBy = null): bool
    {
        if ($ip === '') { return false; }
        try {
            $stmt = $conn->prepare("UPDATE " . self::TABLE . "
                SET unblocked_at = NOW(), unblocked_by_user_id = ?
                WHERE ip_address = ? AND unblocked_at IS NULL");
            $stmt->execute([$unblockedBy, $ip]);
            return true;
        } catch (Throwable $e) {
            error_log('[IpBlacklist::unblock] ' . $e->getMessage());
            return false;
        }
    }

    /** Remove (hard-delete) um registro — útil para limpeza/recadastramento. */
    public static function remove(PDO $conn, string $ip): bool
    {
        try {
            $stmt = $conn->prepare("DELETE FROM " . self::TABLE . " WHERE ip_address = ?");
            $stmt->execute([$ip]);
            return $stmt->rowCount() > 0;
        } catch (Throwable $e) { return false; }
    }

    /** Lista todos os IPs (com filtro opcional por status). */
    public static function listAll(PDO $conn, string $status = 'active', int $limit = 200): array
    {
        $sql = "SELECT * FROM " . self::TABLE;
        if ($status === 'active') {
            $sql .= " WHERE unblocked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())";
        } elseif ($status === 'expired') {
            $sql .= " WHERE unblocked_at IS NULL AND expires_at IS NOT NULL AND expires_at <= NOW()";
        } elseif ($status === 'unblocked') {
            $sql .= " WHERE unblocked_at IS NOT NULL";
        }
        $sql .= " ORDER BY blocked_at DESC LIMIT " . (int)$limit;
        try {
            return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { return []; }
    }

    /**
     * Registra a tentativa falha do IP em login_attempts e, se passou do limiar,
     * coloca em blacklist automaticamente.
     *
     * Premissa atual (decidida com o user): N falhas em X min → bloqueio
     * SEM expiração (só admin desbloqueia). N e X vêm de app_settings.
     */
    public static function recordFailureAndAutoBlock(PDO $conn, string $ip, string $loginTried): array
    {
        $out = ['blocked' => false, 'attempts' => 0];
        if ($ip === '') { return $out; }

        // Settings configuráveis pelo admin/dev
        $maxFailures = 5;
        $windowMin   = 15;
        try {
            if (!class_exists('AppSettings')) {
                require_once __DIR__ . '/AppSettings.php';
            }
            $maxFailures = max(2, (int)AppSettings::get($conn, 'ip_blacklist_max_failures', '5'));
            $windowMin   = max(1, (int)AppSettings::get($conn, 'ip_blacklist_window_minutes', '15'));
        } catch (Throwable $e) { /* defaults */ }

        try {
            // Conta falhas recentes do mesmo IP na janela
            $stmt = $conn->prepare("SELECT COUNT(*) FROM login_attempts
                WHERE ip_address = ? AND success = 0 AND attempted_at >= (NOW() - INTERVAL ? MINUTE)");
            $stmt->execute([$ip, $windowMin]);
            $failures = (int)$stmt->fetchColumn();
            $out['attempts'] = $failures;

            if ($failures >= $maxFailures) {
                // Bloqueia indefinidamente (expires_at = NULL)
                $reason = sprintf('Auto: %d falhas em %d min (limiar atual: %d).',
                    $failures, $windowMin, $maxFailures);
                self::block($conn, $ip, $reason, 'auto', null, null, $loginTried, $failures);
                $out['blocked'] = true;

                // Audit + EmailLog
                if (class_exists('EmailLog')) {
                    EmailLog::record('authblock', 'ini', [
                        'extra' => ['ip' => $ip, 'login' => $loginTried, 'attempts' => $failures, 'auto_ip_block' => true],
                    ]);
                }
            }
        } catch (Throwable $e) {
            error_log('[IpBlacklist::recordFailureAndAutoBlock] ' . $e->getMessage());
        }
        return $out;
    }
}
