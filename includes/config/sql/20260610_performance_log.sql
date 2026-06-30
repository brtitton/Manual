-- ============================================================
--  performance_log — registra métricas de cada request lenta
--  Migração: 2026-06-10
-- ============================================================

CREATE TABLE IF NOT EXISTS `performance_log` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `url`            VARCHAR(500) NOT NULL,
    `route`          VARCHAR(200) DEFAULT NULL,
    `method`         VARCHAR(10)  NOT NULL DEFAULT 'GET',
    `user_id`        INT DEFAULT NULL,
    `user_level`     VARCHAR(20) DEFAULT NULL,
    `duration_ms`    INT UNSIGNED NOT NULL DEFAULT 0,
    `memory_kb`      INT UNSIGNED NOT NULL DEFAULT 0,
    `memory_peak_kb` INT UNSIGNED NOT NULL DEFAULT 0,
    `queries_count`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `queries_time_ms` INT UNSIGNED NOT NULL DEFAULT 0,
    `slow_queries`   JSON DEFAULT NULL,
    `status_code`    SMALLINT UNSIGNED DEFAULT 200,
    `ip`             VARCHAR(45) DEFAULT NULL,
    `user_agent`     VARCHAR(255) DEFAULT NULL,
    -- RUM (Real User Monitoring) — opcional, vem do cliente
    `client_fcp_ms`  INT UNSIGNED DEFAULT NULL,
    `client_lcp_ms`  INT UNSIGNED DEFAULT NULL,
    `client_tti_ms`  INT UNSIGNED DEFAULT NULL,
    `client_load_ms` INT UNSIGNED DEFAULT NULL,
    `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_perf_created`  (`created_at`),
    KEY `idx_perf_route`    (`route`),
    KEY `idx_perf_user`     (`user_id`),
    KEY `idx_perf_duration` (`duration_ms`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
