<?php
/**
 * Injeta window.NOTIFY_POLL_INTERVAL para a página atual.
 * Deve ser incluído após $conn estar disponível.
 * Uso: require_once 'includes/components/perf_poll_inject.php';
 *      perf_inject_poll_js($conn, 'home');
 *
 * Se o modo automático estiver ligado, aproveita o acesso para reajustar os
 * intervalos quando já tiver passado a janela de reajuste (recorrência sem cron).
 */
function perf_inject_poll_js(PDO $conn, string $page): void {
    if (!class_exists('AppSettings')) {
        require_once __DIR__ . '/../classes/AppSettings.php';
    }
    if (!class_exists('PerformanceTuner')) {
        require_once __DIR__ . '/../classes/PerformanceTuner.php';
    }

    // Reajuste recorrente: só age se auto ligado E passou a janela mínima.
    try {
        PerformanceTuner::maybeAutoTune($conn);
    } catch (Throwable $e) {
        // Falha no auto-tune nunca deve quebrar a página.
    }

    $base = PerformanceTuner::pages();
    $ms   = (int)AppSettings::get($conn, 'perf_poll_' . $page, (string)($base[$page] ?? 30000));
    if ($ms < PerformanceTuner::MIN_MS) $ms = PerformanceTuner::MIN_MS;
    if ($ms > PerformanceTuner::MAX_MS) $ms = PerformanceTuner::MAX_MS;

    echo '<script>window.NOTIFY_POLL_INTERVAL=' . $ms . ';</script>' . "\n";
}
