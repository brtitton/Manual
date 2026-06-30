-- Registra a tarefa agendada de extrato de versão do sistema.
-- Charset esperado: utf8mb4 / utf8mb4_general_ci.

INSERT INTO scheduled_tasks
    (name, task_key, description, frequency, day_of_week, day_of_month, run_time, active, next_run_at)
SELECT
    'Extrato de versão do sistema',
    'system_version_manifest',
    'Gera automaticamente o extrato técnico da versão atual para apoiar atualizações, auditoria e rollback.',
    'daily',
    NULL,
    NULL,
    '02:30:00',
    1,
    TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '02:30:00')
WHERE NOT EXISTS (
    SELECT 1
    FROM scheduled_tasks
    WHERE task_key = 'system_version_manifest'
);
