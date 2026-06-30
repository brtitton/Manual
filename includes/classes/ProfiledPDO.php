<?php
/**
 * ProfiledPDO — instrumentação automática de queries via PDO::ATTR_STATEMENT_CLASS.
 *
 * Quando o monitoramento detalhado está ativo (flag .perf_deep_profiling),
 * Database::getConnection() configura ATTR_STATEMENT_CLASS para PerfPDOStatement.
 * Toda query passa por PerfPDOStatement::execute(), que registra tempo e SQL
 * em PerformanceProfiler::trackQuery() sem alterar nenhum outro código do projeto.
 *
 * ProfiledPDO::time() permanece disponível para uso manual pontual.
 */
class ProfiledPDO
{
    /** Mede o tempo de uma callable de query e registra no profiler (uso manual) */
    public static function time($sqlForLog, callable $fn)
    {
        $t0 = microtime(true);
        try {
            return $fn();
        } finally {
            $ms = (microtime(true) - $t0) * 1000;
            if (class_exists('PerformanceProfiler')) {
                PerformanceProfiler::trackQuery($sqlForLog, $ms);
            }
        }
    }
}

/**
 * PerfPDOStatement — subclasse de PDOStatement usada via ATTR_STATEMENT_CLASS.
 * Intercepta execute() de TODAS as queries automaticamente quando profiling ativo.
 */
class PerfPDOStatement extends PDOStatement
{
    protected function __construct() {}

    public function execute($params = null): bool
    {
        $t0 = microtime(true);
        try {
            return parent::execute($params);
        } finally {
            $ms = (microtime(true) - $t0) * 1000;
            if (class_exists('PerformanceProfiler')) {
                PerformanceProfiler::trackQuery($this->queryString, $ms);
            }
        }
    }
}
