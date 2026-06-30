<?php
/**
 * EmailLog — registro centralizado de envios de e-mail.
 *
 * Cada envio (recovery, resolved, opening, performance, satisfaction, forward, …)
 * grava uma linha em includes/logs/email_dispatch.log com timestamp + status + erro.
 * Painel admin lê via API para diagnóstico (substitui a necessidade de abrir o
 * php_error_log a mão).
 *
 * Formato (NDJSON — uma linha por evento):
 *   {"ts":"2026-06-16T14:32:11-03:00","event":"recovery","stage":"ini|ok|fail",
 *    "to":"user@x","user_id":42,"ip":"1.2.3.4","error":"…","extra":{…}}
 */
class EmailLog
{
    private static ?string $logPath = null;

    private static function path(): string
    {
        if (self::$logPath === null) {
            $dir = realpath(__DIR__ . '/../logs');
            if ($dir === false) {
                $dir = __DIR__ . '/../logs';
                @mkdir($dir, 0775, true);
            }
            self::$logPath = $dir . DIRECTORY_SEPARATOR . 'email_dispatch.log';
        }
        return self::$logPath;
    }

    /**
     * Grava um evento no log.
     *
     * @param string $event Um de: recovery, resolved, opening, performance, satisfaction, forward, audit
     * @param string $stage Um de: ini (início), ok (sucesso), fail (falha), skip (toggle desativado)
     * @param array  $ctx   Campos opcionais: to, user_id, error, extra (array livre)
     */
    public static function record(string $event, string $stage, array $ctx = []): void
    {
        $line = [
            'ts'      => date('c'),
            'event'   => $event,
            'stage'   => $stage,
            'to'      => $ctx['to']      ?? null,
            'user_id' => $ctx['user_id'] ?? null,
            'ip'      => $_SERVER['REMOTE_ADDR'] ?? null,
            'error'   => $ctx['error']   ?? null,
            'extra'   => $ctx['extra']   ?? null,
        ];
        $json = json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) { return; }
        @file_put_contents(self::path(), $json . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * Lê as últimas N entradas, opcionalmente filtradas.
     * @return array<int,array> entradas mais recentes primeiro
     */
    public static function tail(int $n = 100, array $filters = []): array
    {
        $file = self::path();
        if (!is_file($file)) { return []; }

        $size = filesize($file);
        if ($size <= 0) { return []; }

        // Leitura simples — arquivo é pequeno por design (rotaciona ao chegar em 5MB)
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) { return []; }

        $out = [];
        for ($i = count($lines) - 1; $i >= 0 && count($out) < $n; $i--) {
            $row = json_decode($lines[$i], true);
            if (!is_array($row)) { continue; }
            if (!empty($filters['event']) && ($row['event'] ?? '') !== $filters['event'])  continue;
            if (!empty($filters['stage']) && ($row['stage'] ?? '') !== $filters['stage'])  continue;
            if (!empty($filters['q'])) {
                $hay = strtolower(($row['to'] ?? '') . ' ' . ($row['error'] ?? ''));
                if (strpos($hay, strtolower($filters['q'])) === false) continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    public static function clear(): bool
    {
        $file = self::path();
        if (!is_file($file)) { return true; }
        return @file_put_contents($file, '') !== false;
    }

    /** Total de eventos por estágio nas últimas 24h — para um KPI no painel. */
    public static function stats24h(): array
    {
        $cut = time() - 86400;
        $stats = ['ok' => 0, 'fail' => 0, 'ini' => 0, 'skip' => 0];
        $file = self::path();
        if (!is_file($file)) { return $stats; }
        $fp = @fopen($file, 'r');
        if (!$fp) { return $stats; }
        while (($l = fgets($fp)) !== false) {
            $row = json_decode($l, true);
            if (!is_array($row)) continue;
            $ts = isset($row['ts']) ? strtotime($row['ts']) : 0;
            if ($ts < $cut) continue;
            $stage = $row['stage'] ?? '';
            if (isset($stats[$stage])) { $stats[$stage]++; }
        }
        fclose($fp);
        return $stats;
    }

    /** Rotaciona o log se passar do limite (chamado oportunisticamente). */
    public static function rotateIfNeeded(int $maxBytes = 5000000): void
    {
        $file = self::path();
        if (!is_file($file)) { return; }
        if (filesize($file) <= $maxBytes) { return; }
        $bak = $file . '.' . date('Ymd_His') . '.bak';
        @rename($file, $bak);
    }
}
