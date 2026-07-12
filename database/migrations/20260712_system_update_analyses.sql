-- Migration: tabela de análises de pacotes de atualização
-- Anteriormente criada/alterada em runtime por includes/api/admin/admin_system_update.php

CREATE TABLE IF NOT EXISTS system_update_analyses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    package_name VARCHAR(255) NOT NULL,
    package_path VARCHAR(500) NOT NULL,
    staging_path VARCHAR(500) NOT NULL,
    schema_path VARCHAR(500) DEFAULT NULL,
    report_path VARCHAR(500) DEFAULT NULL,
    confidence_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    confidence_label VARCHAR(80) DEFAULT NULL,
    status ENUM('analyzed','approved','applied','rejected','rolled_back') NOT NULL DEFAULT 'analyzed',
    created_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_system_update_analyses_status (status),
    KEY idx_system_update_analyses_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
