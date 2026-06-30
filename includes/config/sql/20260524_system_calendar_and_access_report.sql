-- Calendário operacional para feriados, recessos e exceções de dia útil.
-- A rotina PHP também cria a tabela automaticamente, mas este arquivo registra a alteração de estrutura.

CREATE TABLE IF NOT EXISTS `system_calendar_days` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `calendar_date` date NOT NULL,
  `day_type` enum('holiday','recess','working_override') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'holiday',
  `title` varchar(160) COLLATE utf8mb4_general_ci NOT NULL,
  `description` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_system_calendar_date_type_title` (`calendar_date`,`day_type`,`title`),
  KEY `idx_system_calendar_date` (`calendar_date`),
  KEY `idx_system_calendar_active` (`active`,`calendar_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Nova tarefa opcional. O cadastro automático também é feito pela classe ScheduledTasks.
INSERT INTO `scheduled_tasks`
  (`name`, `task_key`, `description`, `frequency`, `day_of_week`, `day_of_month`, `run_time`, `active`, `next_run_at`)
SELECT
  'Relatório de horários de acesso',
  'access_peak_report',
  'Analisa o histórico de logins e gera um CSV com dias e horários de maior acesso ao sistema.',
  'weekly',
  1,
  NULL,
  '06:45:00',
  1,
  DATE_ADD(NOW(), INTERVAL 1 DAY)
WHERE NOT EXISTS (
  SELECT 1 FROM `scheduled_tasks` WHERE `task_key` = 'access_peak_report' LIMIT 1
);
