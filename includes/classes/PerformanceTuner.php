<?php
/**
 * PerformanceTuner — lógica central de ajuste automático de desempenho.
 * Usada pela API admin_performance_settings.php e pelo injetor perf_poll_inject.php.
 *
 * Filosofia da faixa CONSERVADORA (poucos usuários simultâneos — realidade COHAB):
 *   - Poucos usuários  = pouca urgência → intervalo MAIOR (economiza servidor)
 *   - Muitos usuários  = mais carga      → intervalo MAIOR (protege servidor)
 *   - Carga moderada no horário de pico  → intervalo base (ponto mais ágil)
 *   - Clamp: mínimo 15s, máximo 120s
 */
class PerformanceTuner
{
    /** Intervalo (minutos) mínimo entre reajustes automáticos recorrentes */
    const AUTO_REINTERVAL_MINUTES = 10;

    /** Limites de clamp (ms) */
    const MIN_MS = 15000;
    const MAX_MS = 120000;

    /** Páginas com polling e seus intervalos base (ms) */
    public static function pages(): array
    {
        return [
            'home'         => 30000,
            'admin'        => 40000,
            'chamados'     => 25000,
            'openticket'   => 45000,
            'users'        => 40000,
            'notificacoes' => 20000,
        ];
    }

    /** Conta usuários ativos (último acesso nos últimos 5 minutos) */
    public static function countActiveUsers(PDO $conn): int
    {
        try {
            $st = $conn->prepare(
                "SELECT COUNT(*) FROM usuarios
                 WHERE ultimo_acesso >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) AND ativo = 1"
            );
            $st->execute();
            return (int)$st->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Calcula o intervalo recomendado (ms) para uma página */
    public static function calcInterval(int $activeUsers, int $hour, string $page): int
    {
        $base = self::pages();
        $interval = $base[$page] ?? 30000;

        // Horário de pico: 08h–12h e 13h–18h
        $peak = ($hour >= 8 && $hour < 12) || ($hour >= 13 && $hour < 18);

        // Ajuste por usuários ativos
        if ($activeUsers <= 2) {
            $interval = (int)($interval * 2.0);   // quase ninguém → bem mais lento
        } elseif ($activeUsers <= 10) {
            $interval = (int)($interval * 1.4);   // poucos → mais lento
        } elseif ($activeUsers > 50) {
            $interval = (int)($interval * 1.5);   // muita carga → protege servidor
        }
        // 10 < usuários <= 50: mantém o intervalo base (faixa ideal)

        // Fora do horário de pico: espaça ainda mais
        if (!$peak) {
            $interval = (int)($interval * 1.3);
        }

        return max(self::MIN_MS, min(self::MAX_MS, $interval));
    }

    /** Gera o motivo legível por página (para exibir na UI) */
    public static function reason(int $activeUsers, int $hour): string
    {
        $peak = ($hour >= 8 && $hour < 12) || ($hour >= 13 && $hour < 18);
        if ($activeUsers <= 2)        $r = 'Quase nenhum usuário ativo (' . $activeUsers . ')';
        elseif ($activeUsers <= 10)   $r = 'Poucos usuários (' . $activeUsers . ' ativos)';
        elseif ($activeUsers > 50)    $r = 'Muita carga (' . $activeUsers . ' ativos)';
        else                          $r = 'Carga ideal (' . $activeUsers . ' ativos)';
        return $r . '. ' . ($peak ? 'Horário de pico' : 'Fora do horário de pico');
    }

    /**
     * Recalcula e grava TODOS os intervalos. Atualiza o timestamp de ajuste.
     * Retorna o mapa aplicado.
     */
    public static function applyAutoTune(PDO $conn): array
    {
        $activeUsers = self::countActiveUsers($conn);
        $hour        = (int)date('H');
        $map         = ['perf_auto_last_adjusted' => date('Y-m-d H:i:s')];
        foreach (array_keys(self::pages()) as $p) {
            $map['perf_poll_' . $p] = (string)self::calcInterval($activeUsers, $hour, $p);
        }
        AppSettings::setMany($conn, $map);
        return $map;
    }

    /**
     * Reajuste recorrente: só recalcula se o modo automático estiver ligado
     * E já tiver passado AUTO_REINTERVAL_MINUTES desde o último ajuste.
     * Chamado a cada acesso de página (via perf_poll_inject).
     * Retorna true se reajustou.
     */
    public static function maybeAutoTune(PDO $conn): bool
    {
        if (!AppSettings::getBool($conn, 'perf_auto_mode', false)) {
            return false;
        }
        $last = (string)AppSettings::get($conn, 'perf_auto_last_adjusted', '');
        if ($last !== '') {
            $lastTs = strtotime($last);
            if ($lastTs && (time() - $lastTs) < self::AUTO_REINTERVAL_MINUTES * 60) {
                return false; // ainda dentro da janela, não reajusta
            }
        }
        self::applyAutoTune($conn);
        return true;
    }
}
