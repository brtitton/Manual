CREATE TABLE IF NOT EXISTS automation_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id INT UNSIGNED NULL,
    automation_code VARCHAR(60) NOT NULL,
    domain_target ENUM('auto','cohab','camg') NOT NULL DEFAULT 'auto',
    target_login VARCHAR(160) NULL,
    target_email VARCHAR(190) NULL,
    status ENUM('pending','claimed','running','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
    stage VARCHAR(80) NULL,
    priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
    not_before DATETIME NULL,
    locked_by VARCHAR(120) NULL,
    locked_until DATETIME NULL,
    payload_json JSON NULL,
    result_json JSON NULL,
    error_message TEXT NULL,
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_automation_jobs_status (status),
    KEY ix_automation_jobs_ticket_id (ticket_id),
    KEY ix_automation_jobs_due (status, not_before, priority, id),
    KEY ix_automation_jobs_locked_until (locked_until),
    KEY ix_automation_jobs_code (automation_code),
    KEY ix_automation_jobs_domain (domain_target)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE IF NOT EXISTS automation_job_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id BIGINT UNSIGNED NULL,
    ticket_id INT UNSIGNED NULL,
    level ENUM('debug','info','warning','error') NOT NULL DEFAULT 'info',
    origin VARCHAR(60) NOT NULL DEFAULT 'glpi',
    message TEXT NOT NULL,
    context_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_automation_job_logs_job_id (job_id),
    KEY ix_automation_job_logs_ticket_id (ticket_id),
    KEY ix_automation_job_logs_level (level),
    KEY ix_automation_job_logs_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS automation_agent_heartbeats (
    agent_id VARCHAR(120) NOT NULL,
    hostname VARCHAR(190) NULL,
    version VARCHAR(60) NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'online',
    capabilities_json JSON NULL,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (agent_id),
    KEY ix_automation_agent_heartbeats_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
