<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/SystemMailer.php';
require_once __DIR__ . '/SystemManifest.php';
require_once __DIR__ . '/AppSettings.php';
require_once __DIR__ . '/ModuleRegistryAuditor.php';

class ScheduledTasks {
    private PDO $conn;
    private string $basePath;

    public function __construct(?PDO $conn = null) {
        if ($conn) {
            $this->conn = $conn;
        } else {
            $db = new Database();
            $conn = $db->getConnection();
            if (!$conn instanceof PDO) {
                throw new RuntimeException('Não foi possível conectar ao banco de dados. Verifique a extensão pdo_mysql e as credenciais.');
            }
            $this->conn = $conn;
        }

        $this->basePath = realpath(__DIR__ . '/../..') ?: dirname(__DIR__, 2);
        $this->checkTable();
        $this->seedDefaults();
    }

    private function checkTable(): void {
        static $checked = false;
        if ($checked) {
            return;
        }

        $stmt = $this->conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'scheduled_tasks'
        ");
        $stmt->execute();

        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[ScheduledTasks] Tabela scheduled_tasks nao encontrada. Aplique a migration de schema.');
        }

        $checked = true;
    }

    public function seedDefaults(): void {
        $defaults = [
            [
                'name' => 'Relatório semanal de chamados',
                'task_key' => 'weekly_ticket_summary',
                'description' => 'Gera um relatório CSV com os chamados criados na semana, status, solicitante, responsável, urgência e tipo.',
                'frequency' => 'weekly',
                'day_of_week' => 1,
                'day_of_month' => null,
                'run_time' => '08:00:00',
            ],
            [
                'name' => 'Backup semanal dos dados',
                'task_key' => 'weekly_database_backup',
                'description' => 'Gera um arquivo SQL com os principais dados do sistema para retenção administrativa.',
                'frequency' => 'weekly',
                'day_of_week' => 0,
                'day_of_month' => null,
                'run_time' => '02:00:00',
            ],
            [
                'name' => 'Resumo diário de chamados abertos',
                'task_key' => 'daily_open_tickets_summary',
                'description' => 'Gera um CSV diário com chamados abertos, agendados e em atendimento para acompanhamento operacional.',
                'frequency' => 'daily',
                'day_of_week' => null,
                'day_of_month' => null,
                'run_time' => '07:30:00',
            ],
            [
                'name' => 'Relatório mensal da base de conhecimento',
                'task_key' => 'monthly_knowledge_base_summary',
                'description' => 'Gera um CSV mensal com artigos da base de conhecimento, categorias, status e data de criação.',
                'frequency' => 'monthly',
                'day_of_week' => null,
                'day_of_month' => 1,
                'run_time' => '08:00:00',
            ],
            [
                'name' => 'Relatório semanal de auditoria',
                'task_key' => 'weekly_audit_summary',
                'description' => 'Gera um CSV semanal com eventos de auditoria, ações críticas, usuários, origem e descrição.',
                'frequency' => 'weekly',
                'day_of_week' => 1,
                'day_of_month' => null,
                'run_time' => '07:00:00',
            ],
            [
                'name' => 'Oportunidades semanais para KB',
                'task_key' => 'weekly_kb_opportunities_summary',
                'description' => 'Gera um CSV com tipos de chamado recorrentes e quantidade de artigos existentes na base de conhecimento.',
                'frequency' => 'weekly',
                'day_of_week' => 1,
                'day_of_month' => null,
                'run_time' => '07:15:00',
            ],
            [
                'name' => 'Extrato de versão do sistema',
                'task_key' => 'system_version_manifest',
                'description' => 'Gera automaticamente o extrato técnico da versão atual para apoiar atualizações, auditoria e rollback.',
                'frequency' => 'daily',
                'day_of_week' => null,
                'day_of_month' => null,
                'run_time' => '02:30:00',
            ],
            [
                'name' => 'Relatório de horários de acesso',
                'task_key' => 'access_peak_report',
                'description' => 'Analisa o histórico de logins e gera um CSV com dias e horários de maior acesso ao sistema.',
                'frequency' => 'weekly',
                'day_of_week' => 1,
                'day_of_month' => null,
                'run_time' => '06:45:00',
            ],
            [
                'name' => 'Auditoria de integridade do registry',
                'task_key' => 'daily_registry_audit',
                'description' => 'Varre arquivos e tabelas do projeto, compara com o module_registry.json e salva divergências para revisão do admin/dev.',
                'frequency' => 'daily',
                'day_of_week' => null,
                'day_of_month' => null,
                'run_time' => '03:00:00',
            ],
        ];

        $stmt = $this->conn->prepare("
            INSERT INTO scheduled_tasks
                (name, task_key, description, frequency, day_of_week, day_of_month, run_time, active, next_run_at)
            VALUES
                (:name, :task_key, :description, :frequency, :day_of_week, :day_of_month, :run_time, 1, :next_run_at)
        ");

        foreach ($defaults as $task) {
            if ($this->taskKeyExists($task['task_key'])) {
                continue;
            }

            $stmt->execute([
                ':name' => $task['name'],
                ':task_key' => $task['task_key'],
                ':description' => $task['description'],
                ':frequency' => $task['frequency'],
                ':day_of_week' => $task['day_of_week'],
                ':day_of_month' => $task['day_of_month'],
                ':run_time' => $task['run_time'],
                ':next_run_at' => $this->calculateNextRun($task),
            ]);
        }
    }

    public function list(): array {
        $stmt = $this->conn->query("
            SELECT id, name, task_key, description, frequency, day_of_week, day_of_month,
                   run_time, active, email_to, last_run_at, next_run_at,
                   last_status, last_message, created_at
            FROM scheduled_tasks
            ORDER BY active DESC, next_run_at ASC, name ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(array $data, ?int $userId = null): array {
        $id = (int)($data['id'] ?? 0);
        $taskKey = $this->normalizeTaskKey((string)($data['task_key'] ?? ''));

        $task = [
            'name' => trim((string)($data['name'] ?? '')),
            'task_key' => $taskKey,
            'description' => trim((string)($data['description'] ?? '')),
            'frequency' => $this->normalizeFrequency((string)($data['frequency'] ?? 'weekly')),
            'day_of_week' => $this->nullableInt($data['day_of_week'] ?? null),
            'day_of_month' => $this->nullableInt($data['day_of_month'] ?? null),
            'run_time' => $this->normalizeTime((string)($data['run_time'] ?? '08:00')),
            'active' => !empty($data['active']) ? 1 : 0,
            'email_to' => $this->normalizeEmailList((string)($data['email_to'] ?? '')),
        ];

        if ($task['name'] === '' || $task['task_key'] === '') {
            throw new InvalidArgumentException('Informe o nome e o tipo da tarefa.');
        }

        $task['next_run_at'] = $task['active'] ? $this->calculateNextRun($task) : null;

        if ($id > 0) {
            $stmt = $this->conn->prepare("
                UPDATE scheduled_tasks
                SET name = :name,
                    task_key = :task_key,
                    description = :description,
                    frequency = :frequency,
                    day_of_week = :day_of_week,
                    day_of_month = :day_of_month,
                    run_time = :run_time,
                    active = :active,
                    email_to = :email_to,
                    next_run_at = :next_run_at
                WHERE id = :id
            ");
            $task['id'] = $id;
            $stmt->execute($this->bindTask($task));
            return $this->find($id);
        }

        $stmt = $this->conn->prepare("
            INSERT INTO scheduled_tasks
                (name, task_key, description, frequency, day_of_week, day_of_month, run_time, active, email_to, next_run_at, created_by)
            VALUES
                (:name, :task_key, :description, :frequency, :day_of_week, :day_of_month, :run_time, :active, :email_to, :next_run_at, :created_by)
        ");
        $params = $this->bindTask($task);
        $params[':created_by'] = $userId;
        $stmt->execute($params);

        return $this->find((int)$this->conn->lastInsertId());
    }

    public function toggle(int $id): array {
        $task = $this->find($id);
        if (!$task) {
            throw new RuntimeException('Tarefa não encontrada.');
        }

        $active = (int)$task['active'] === 1 ? 0 : 1;
        $next = $active ? $this->calculateNextRun($task) : null;

        $stmt = $this->conn->prepare("UPDATE scheduled_tasks SET active = ?, next_run_at = ? WHERE id = ?");
        $stmt->execute([$active, $next, $id]);

        return $this->find($id);
    }

    public function delete(int $id): void {
        $stmt = $this->conn->prepare("DELETE FROM scheduled_tasks WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function runNow(int $id): array {
        $task = $this->find($id);
        if (!$task) {
            throw new RuntimeException('Tarefa não encontrada.');
        }

        return $this->executeTask($task);
    }

    public function runDue(): array {
        $stmt = $this->conn->prepare("
            SELECT id, name, task_key, description, frequency, day_of_week, day_of_month,
                   run_time, active, email_to, last_run_at, next_run_at, last_status, last_message
            FROM scheduled_tasks
            WHERE active = 1
              AND next_run_at IS NOT NULL
              AND next_run_at <= NOW()
            ORDER BY next_run_at ASC
        ");
        $stmt->execute();

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $task) {
            $results[] = $this->executeTask($task);
        }

        return $results;
    }

    public function find(int $id): ?array {
        $stmt = $this->conn->prepare("
            SELECT id, name, task_key, description, frequency, day_of_week, day_of_month,
                   run_time, active, email_to, last_run_at, next_run_at, last_status, last_message, created_at
            FROM scheduled_tasks WHERE id = ? LIMIT 1
        ");
        $stmt->execute([$id]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        return $task ?: null;
    }

    public function calculateNextRun(array $task, ?DateTimeImmutable $from = null): string {
        $from = $from ?: new DateTimeImmutable('now');
        $runTime = $this->normalizeTime((string)($task['run_time'] ?? '08:00:00'));
        [$hour, $minute, $second] = array_map('intval', explode(':', $runTime));
        $frequency = $this->normalizeFrequency((string)($task['frequency'] ?? 'weekly'));

        if ($frequency === 'daily') {
            $next = $from->setTime($hour, $minute, $second);
            if ($next <= $from) {
                $next = $next->modify('+1 day');
            }
            return $next->format('Y-m-d H:i:s');
        }

        if ($frequency === 'monthly') {
            $day = max(1, min(28, (int)($task['day_of_month'] ?? 1)));
            $next = $from->setDate((int)$from->format('Y'), (int)$from->format('m'), $day)->setTime($hour, $minute, $second);
            if ($next <= $from) {
                $next = $next->modify('first day of next month')->setDate((int)$next->format('Y'), (int)$next->format('m'), $day);
            }
            return $next->format('Y-m-d H:i:s');
        }

        $targetDow = (int)($task['day_of_week'] ?? 1);
        $targetDow = max(0, min(6, $targetDow));
        $currentDow = (int)$from->format('w');
        $days = ($targetDow - $currentDow + 7) % 7;
        $next = $from->modify('+' . $days . ' days')->setTime($hour, $minute, $second);
        if ($next <= $from) {
            $next = $next->modify('+7 days');
        }
        return $next->format('Y-m-d H:i:s');
    }

    private function executeTask(array $task): array {
        try {
            $result = match ($task['task_key']) {
                'weekly_ticket_summary' => $this->generateWeeklyTicketSummary(),
                'weekly_database_backup' => $this->generateDatabaseBackup(),
                'daily_open_tickets_summary' => $this->generateDailyOpenTicketsSummary(),
                'monthly_knowledge_base_summary' => $this->generateKnowledgeBaseSummary(),
                'weekly_audit_summary' => $this->generateWeeklyAuditSummary(),
                'weekly_kb_opportunities_summary' => $this->generateWeeklyKbOpportunitiesSummary(),
                'system_version_manifest' => $this->generateSystemVersionManifest(),
                'access_peak_report' => $this->generateAccessPeakReport(),
                'logs_retention_cleanup' => $this->purgeOldLogs(),
                'daily_registry_audit' => $this->runRegistryAudit(),
                default => throw new RuntimeException('Tipo de tarefa não suportado.'),
            };

            $emailMessage = $this->sendTaskEmail($task, $result);
            if ($emailMessage !== '') {
                $result['message'] .= ' ' . $emailMessage;
            }

            $this->markTask($task, 'success', $result['message'], $result['path'] ?? null);
            return ['id' => (int)$task['id'], 'success' => true, 'message' => $result['message'], 'path' => $result['path'] ?? null];
        } catch (Throwable $e) {
            $this->markTask($task, 'error', $e->getMessage(), null);
            return ['id' => (int)$task['id'], 'success' => false, 'message' => $e->getMessage()];
        }
    }

    private function generateWeeklyTicketSummary(): array {
        $dir = $this->basePath . '/includes/exports/scheduled_reports';
        $this->ensureDir($dir);

        $start = (new DateTimeImmutable('monday this week'))->setTime(0, 0, 0);
        $end = (new DateTimeImmutable('sunday this week'))->setTime(23, 59, 59);
        $file = $dir . '/relatorio_chamados_' . $start->format('Ymd') . '_' . $end->format('Ymd') . '.csv';

        $stmt = $this->conn->prepare("
            SELECT
                c.id,
                c.data_criacao,
                c.status,
                c.urgencia,
                c.tipo_solicitacao,
                c.motivo,
                c.assunto,
                COALESCE(us.nome, c.solicitante) AS criado_por,
                COALESCE(ua.nome, c.responsavel, '') AS responsavel
            FROM chamados c
            LEFT JOIN usuarios us ON us.id = c.usuario_id
            LEFT JOIN usuarios ua ON ua.id = c.atendente_id
            WHERE c.data_criacao BETWEEN :start AND :end
            ORDER BY c.data_criacao ASC
        ");
        $stmt->execute([
            ':start' => $start->format('Y-m-d H:i:s'),
            ':end' => $end->format('Y-m-d H:i:s'),
        ]);

        $fh = fopen($file, 'wb');
        if (!$fh) {
            throw new RuntimeException('Não foi possível criar o relatório.');
        }

        fputcsv($fh, ['ID', 'Data', 'Status', 'Urgência', 'Tipo', 'Motivo', 'Assunto', 'Criado por', 'Responsável'], ';');
        $count = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            fputcsv($fh, $row, ';');
            $count++;
        }
        fclose($fh);

        return [
            'message' => "Relatório semanal gerado com {$count} chamado(s).",
            'path' => $this->relativePath($file),
        ];
    }

    private function generateDatabaseBackup(): array {
        $dir = $this->basePath . '/backup/scheduled';
        $this->ensureDir($dir);
        $file = $dir . '/backup_dados_' . date('Ymd_His') . '.sql';

        $tables = [
            'usuarios',
            'chamados',
            'atualizacoes_chamado',
            'ticket_types',
            'ticket_motives',
            'kb_articles',
            'kb_categories',
            'notifications',
        ];

        $fh = fopen($file, 'wb');
        if (!$fh) {
            throw new RuntimeException('Não foi possível criar o backup.');
        }

        fwrite($fh, "-- Backup gerado em " . date('Y-m-d H:i:s') . PHP_EOL);
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;" . PHP_EOL . PHP_EOL);

        foreach ($tables as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }

            fwrite($fh, "-- Tabela {$table}" . PHP_EOL);
            fwrite($fh, "TRUNCATE TABLE `{$table}`;" . PHP_EOL);

            $rows = $this->conn->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = array_map(fn($c) => "`" . str_replace("`", "``", $c) . "`", array_keys($row));
                $values = array_map(fn($v) => $v === null ? 'NULL' : $this->conn->quote((string)$v), array_values($row));
                fwrite($fh, "INSERT INTO `{$table}` (" . implode(',', $columns) . ") VALUES (" . implode(',', $values) . ");" . PHP_EOL);
            }
            fwrite($fh, PHP_EOL);
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;" . PHP_EOL);
        fclose($fh);

        return [
            'message' => 'Backup dos dados gerado com sucesso.',
            'path' => $this->relativePath($file),
        ];
    }

    private function generateDailyOpenTicketsSummary(): array {
        $dir = $this->basePath . '/includes/exports/scheduled_reports';
        $this->ensureDir($dir);
        $file = $dir . '/relatorio_chamados_abertos_' . date('Ymd_His') . '.csv';

        $stmt = $this->conn->prepare("
            SELECT
                c.id,
                c.data_criacao,
                c.data_agendamento,
                c.status,
                c.urgencia,
                c.tipo_solicitacao,
                c.motivo,
                c.assunto,
                COALESCE(us.nome, c.solicitante) AS solicitante,
                COALESCE(ua.nome, c.responsavel, '') AS responsavel
            FROM chamados c
            LEFT JOIN usuarios us ON us.id = c.usuario_id
            LEFT JOIN usuarios ua ON ua.id = c.atendente_id
            WHERE UPPER(c.status) IN ('ABERTO', 'AGENDADO', 'EM ATENDIMENTO', 'EM_ATENDIMENTO')
            ORDER BY c.urgencia DESC, c.data_criacao ASC
        ");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->writeCsv($file, ['ID', 'Data criação', 'Data agendamento', 'Status', 'Urgência', 'Tipo', 'Motivo', 'Assunto', 'Solicitante', 'Responsável'], $rows);

        return [
            'message' => 'Resumo diário gerado com ' . count($rows) . ' chamado(s) em acompanhamento.',
            'path' => $this->relativePath($file),
        ];
    }

    private function generateKnowledgeBaseSummary(): array {
        $dir = $this->basePath . '/includes/exports/scheduled_reports';
        $this->ensureDir($dir);
        $file = $dir . '/relatorio_base_conhecimento_' . date('Ymd_His') . '.csv';

        $stmt = $this->conn->query("
            SELECT
                a.id,
                COALESCE(c.name, '-') AS categoria,
                a.title AS titulo,
                CASE WHEN a.status = 'published' THEN 'Ativo' ELSE 'Inativo' END AS status,
                a.created_at AS data_criacao
            FROM kb_articles a
            LEFT JOIN kb_categories c ON c.id = a.category_id
            ORDER BY categoria ASC, titulo ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->writeCsv($file, ['ID', 'Categoria', 'Título', 'Status', 'Data criação'], $rows);

        return [
            'message' => 'Relatório da base de conhecimento gerado com ' . count($rows) . ' artigo(s).',
            'path' => $this->relativePath($file),
        ];
    }

    private function generateWeeklyAuditSummary(): array {
        $dir = $this->basePath . '/includes/exports/scheduled_reports';
        $this->ensureDir($dir);

        $start = (new DateTimeImmutable('monday this week'))->setTime(0, 0, 0);
        $end = (new DateTimeImmutable('sunday this week'))->setTime(23, 59, 59);
        $file = $dir . '/relatorio_auditoria_' . $start->format('Ymd') . '_' . $end->format('Ymd') . '.csv';
        $headers = ['Data', 'Usuário', 'Perfil', 'Ação', 'Entidade', 'ID entidade', 'Descrição', 'IP', 'Navegador'];

        if (!$this->tableExists('audit_logs')) {
            $this->writeCsv($file, $headers, []);
            return [
                'message' => 'Relatório semanal de auditoria gerado sem eventos, pois a tabela de auditoria ainda não existe.',
                'path' => $this->relativePath($file),
            ];
        }

        $stmt = $this->conn->prepare("
            SELECT
                created_at,
                COALESCE(user_name, 'Sistema') AS usuario,
                user_level,
                action,
                entity_type,
                entity_id,
                description,
                ip_address,
                user_agent
            FROM audit_logs
            WHERE created_at BETWEEN :start AND :end
            ORDER BY created_at DESC, id DESC
        ");
        $stmt->execute([
            ':start' => $start->format('Y-m-d H:i:s'),
            ':end' => $end->format('Y-m-d H:i:s'),
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->writeCsv($file, $headers, $rows);

        return [
            'message' => 'Relatório semanal de auditoria gerado com ' . count($rows) . ' evento(s).',
            'path' => $this->relativePath($file),
        ];
    }

    private function generateWeeklyKbOpportunitiesSummary(): array {
        $dir = $this->basePath . '/includes/exports/scheduled_reports';
        $this->ensureDir($dir);
        $file = $dir . '/relatorio_oportunidades_kb_' . date('Ymd_His') . '.csv';
        $headers = ['Tipo de solicitação', 'Total chamados', 'Chamados abertos', 'Usuários impactados', 'Último chamado', 'Artigos KB'];

        if (!$this->tableExists('chamados')) {
            $this->writeCsv($file, $headers, []);
            return [
                'message' => 'Relatório de oportunidades para KB gerado sem registros, pois a tabela de chamados ainda não existe.',
                'path' => $this->relativePath($file),
            ];
        }

        $stmt = $this->conn->query("
            SELECT
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS tipo_solicitacao,
                COUNT(*) AS total_chamados,
                SUM(CASE WHEN UPPER(COALESCE(c.status, '')) IN ('ABERTO', 'ATENDIMENTO', 'EM ATENDIMENTO', 'AGUARDANDO', 'AGENDADO') THEN 1 ELSE 0 END) AS chamados_abertos,
                COUNT(DISTINCT c.usuario_id) AS usuarios_impactados,
                MAX(c.data_criacao) AS ultimo_chamado,
                COALESCE(kb.total_artigos, 0) AS artigos_kb
            FROM chamados c
            LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
            LEFT JOIN (
                SELECT LOWER(TRIM(kc.name)) AS categoria_norm, COUNT(*) AS total_artigos
                FROM kb_articles ka
                INNER JOIN kb_categories kc ON kc.id = ka.category_id
                WHERE ka.status = 'published'
                GROUP BY LOWER(TRIM(kc.name))
            ) kb ON kb.categoria_norm = LOWER(TRIM(COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo')))
            WHERE c.data_criacao >= DATE_SUB(NOW(), INTERVAL 90 DAY)
            GROUP BY COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo'), COALESCE(kb.total_artigos, 0)
            ORDER BY total_chamados DESC, chamados_abertos DESC
            LIMIT 100
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->writeCsv($file, $headers, $rows);

        return [
            'message' => 'Relatório de oportunidades para KB gerado com ' . count($rows) . ' tipo(s) de solicitação.',
            'path' => $this->relativePath($file),
        ];
    }

    private function generateSystemVersionManifest(): array {
        $manifest = new SystemManifest($this->conn, $this->basePath);
        $result = $manifest->generateAndSave('scheduled_task');
        $summary = $result['manifest']['summary'] ?? [];

        return [
            'message' => 'Extrato de versão gerado com '
                . (int)($summary['files'] ?? 0) . ' arquivo(s), '
                . (int)($summary['routes'] ?? 0) . ' rota(s) e '
                . (int)($summary['tables'] ?? 0) . ' tabela(s) mapeada(s).',
            'path' => $result['path'],
        ];
    }

    private function generateAccessPeakReport(): array {
        $dir = $this->basePath . '/includes/exports/scheduled_reports';
        $this->ensureDir($dir);
        $file = $dir . '/relatorio_horarios_acesso_' . date('Ymd_His') . '.csv';

        $headers = ['Período', 'Dia da semana', 'Hora', 'Total de acessos', 'Usuários únicos', 'Primeiro acesso', 'Último acesso'];
        if (!$this->tableExists('audit_logs')) {
            $this->writeCsv($file, $headers, []);
            return [
                'message' => 'Relatório de horários de acesso gerado sem registros, pois a tabela de auditoria ainda não existe.',
                'path' => $this->relativePath($file),
            ];
        }

        $stmt = $this->conn->prepare("
            SELECT
                DATE(created_at) AS periodo,
                DAYOFWEEK(created_at) AS dia_numero,
                HOUR(created_at) AS hora,
                COUNT(*) AS total_acessos,
                COUNT(DISTINCT user_id) AS usuarios_unicos,
                MIN(created_at) AS primeiro_acesso,
                MAX(created_at) AS ultimo_acesso
            FROM audit_logs
            WHERE action IN ('login_success', 'login_realizado', 'login', 'user_login')
              AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
            GROUP BY DATE(created_at), DAYOFWEEK(created_at), HOUR(created_at)
            ORDER BY total_acessos DESC, usuarios_unicos DESC, periodo DESC, hora ASC
            LIMIT 500
        ");
        $stmt->execute();

        $days = [1 => 'Domingo', 2 => 'Segunda-feira', 3 => 'Terça-feira', 4 => 'Quarta-feira', 5 => 'Quinta-feira', 6 => 'Sexta-feira', 7 => 'Sábado'];
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = [
                'periodo' => $row['periodo'],
                'dia_semana' => $days[(int)$row['dia_numero']] ?? '-',
                'hora' => str_pad((string)$row['hora'], 2, '0', STR_PAD_LEFT) . ':00',
                'total_acessos' => $row['total_acessos'],
                'usuarios_unicos' => $row['usuarios_unicos'],
                'primeiro_acesso' => $row['primeiro_acesso'],
                'ultimo_acesso' => $row['ultimo_acesso'],
            ];
        }

        $this->writeCsv($file, $headers, $rows);

        return [
            'message' => 'Relatório de horários de acesso gerado com ' . count($rows) . ' faixa(s) de horário.',
            'path' => $this->relativePath($file),
        ];
    }

    /**
     * Expurga registros antigos de tabelas de log para evitar crescimento sem limite.
     * Retenção (dias) padrão; ajustável via app_settings (chaves log_retention_*).
     */
    private function purgeOldLogs(): array {
        $ret = [
            'audit_logs'      => $this->logRetentionDays('audit_logs', 180),
            'login_attempts'  => $this->logRetentionDays('login_attempts', 90),
            'performance_log' => $this->logRetentionDays('performance_log', 30),
            'notifications'   => $this->logRetentionDays('notifications', 90),
        ];

        $removidos = [];

        // audit_logs (por created_at)
        if ($this->tableExists('audit_logs')) {
            $st = $this->conn->prepare("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $st->execute([$ret['audit_logs']]);
            $removidos[] = 'audit_logs: ' . $st->rowCount();
        }
        // login_attempts (por attempted_at)
        if ($this->tableExists('login_attempts')) {
            $st = $this->conn->prepare("DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $st->execute([$ret['login_attempts']]);
            $removidos[] = 'login_attempts: ' . $st->rowCount();
        }
        // performance_log (por created_at)
        if ($this->tableExists('performance_log')) {
            $st = $this->conn->prepare("DELETE FROM performance_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $st->execute([$ret['performance_log']]);
            $removidos[] = 'performance_log: ' . $st->rowCount();
        }
        // notifications: só as já lidas OU excluídas (preserva não-lidas)
        if ($this->tableExists('notifications')) {
            $st = $this->conn->prepare(
                "DELETE FROM notifications
                 WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
                   AND (deleted_at IS NOT NULL OR is_read = 1)"
            );
            $st->execute([$ret['notifications']]);
            $removidos[] = 'notifications(lidas/excluídas): ' . $st->rowCount();
        }

        return [
            'message' => 'Expurgo de logs concluído — ' . implode(' · ', $removidos) . '.',
        ];
    }

    /** Retenção (dias) por tabela, com override opcional em app_settings. */
    private function logRetentionDays(string $table, int $default): int {
        try {
            if (!class_exists('AppSettings') && is_file(__DIR__ . '/AppSettings.php')) {
                require_once __DIR__ . '/AppSettings.php';
            }
            if (class_exists('AppSettings')) {
                $v = (int)AppSettings::get($this->conn, 'log_retention_' . $table, (string)$default);
                if ($v >= 7 && $v <= 3650) {
                    return $v;
                }
            }
        } catch (Throwable $e) {}
        return $default;
    }

    private function writeCsv(string $file, array $headers, array $rows): void {
        $fh = fopen($file, 'wb');
        if (!$fh) {
            throw new RuntimeException('Não foi possível criar o relatório.');
        }

        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $headers, ';');
        foreach ($rows as $row) {
            fputcsv($fh, $row, ';');
        }
        fclose($fh);
    }

    private function sendTaskEmail(array $task, array $result): string {
        $emailTo = trim((string)($task['email_to'] ?? ''));
        if ($emailTo === '') {
            return '';
        }

        $recipients = SystemMailer::splitRecipients($emailTo);
        $path = (string)($result['path'] ?? '');
        $absolutePath = $path !== '' ? $this->basePath . '/' . ltrim($path, '/\\') : '';
        $attachments = [];

        if ($absolutePath !== '' && is_file($absolutePath)) {
            $attachments[] = ['path' => $absolutePath, 'name' => basename($absolutePath)];
        }

        $taskName = (string)($task['name'] ?? 'Tarefa agendada');
        $subject = '[GLPI] ' . $taskName;
        $message = htmlspecialchars((string)($result['message'] ?? ''), ENT_QUOTES, 'UTF-8');
        $generatedFile = $path !== '' ? htmlspecialchars(basename($path), ENT_QUOTES, 'UTF-8') : 'Nenhum arquivo gerado';

        $html = "
            <h2>{$taskName}</h2>
            <p>{$message}</p>
            <p><strong>Arquivo:</strong> {$generatedFile}</p>
            <p><strong>Executado em:</strong> " . date('d/m/Y H:i') . "</p>
        ";
        $text = $taskName . PHP_EOL . strip_tags((string)($result['message'] ?? '')) . PHP_EOL . 'Arquivo: ' . basename($path);

        $sent = SystemMailer::send($recipients, $subject, $html, $text, $attachments);
        if (!($sent['success'] ?? false)) {
            return 'Falha ao enviar e-mail: ' . ($sent['message'] ?? 'erro não informado') . '.';
        }

        return 'E-mail encaminhado para os destinatários configurados.';
    }

    private function markTask(array $task, string $status, string $message, ?string $path): void {
        $nextRun = ((int)($task['active'] ?? 0) === 1)
            ? $this->calculateNextRun($task, new DateTimeImmutable('+1 minute'))
            : null;

        $stmt = $this->conn->prepare("
            UPDATE scheduled_tasks
            SET last_run_at = NOW(),
                next_run_at = :next_run_at,
                last_status = :last_status,
                last_message = :last_message,
                last_output_path = :last_output_path
            WHERE id = :id
        ");
        $stmt->execute([
            ':next_run_at' => $nextRun,
            ':last_status' => $status,
            ':last_message' => $message,
            ':last_output_path' => $path,
            ':id' => (int)$task['id'],
        ]);
    }

    private function bindTask(array $task): array {
        return [
            ':name' => $task['name'],
            ':task_key' => $task['task_key'],
            ':description' => $task['description'],
            ':frequency' => $task['frequency'],
            ':day_of_week' => $task['day_of_week'],
            ':day_of_month' => $task['day_of_month'],
            ':run_time' => $task['run_time'],
            ':active' => (int)$task['active'],
            ':email_to' => $task['email_to'],
            ':next_run_at' => $task['next_run_at'],
            ':id' => $task['id'] ?? null,
        ];
    }

    private function normalizeTaskKey(string $key): string {
        $allowed = [
            'weekly_ticket_summary',
            'weekly_database_backup',
            'daily_open_tickets_summary',
            'monthly_knowledge_base_summary',
            'weekly_audit_summary',
            'weekly_kb_opportunities_summary',
            'system_version_manifest',
            'access_peak_report',
        ];
        return in_array($key, $allowed, true) ? $key : '';
    }

    private function normalizeEmailList(string $emails): string {
        $emails = trim($emails);
        if ($emails === '') {
            return '';
        }

        $valid = [];
        foreach (array_keys(SystemMailer::splitRecipients($emails)) as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('E-mail inválido nos destinatários: ' . $email);
            }
            $valid[] = $email;
        }

        return implode(', ', array_unique($valid));
    }

    private function normalizeFrequency(string $frequency): string {
        return in_array($frequency, ['daily', 'weekly', 'monthly'], true) ? $frequency : 'weekly';
    }

    private function normalizeTime(string $time): string {
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            return $time . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
            return $time;
        }
        return '08:00:00';
    }

    private function nullableInt($value): ?int {
        if ($value === '' || $value === null) {
            return null;
        }
        return (int)$value;
    }

    private function ensureDir(string $dir): void {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório de saída.');
        }
    }

    private function relativePath(string $file): string {
        return str_replace('\\', '/', ltrim(str_replace($this->basePath, '', $file), '/\\'));
    }

    private function tableExists(string $table): bool {
        $stmt = $this->conn->prepare("
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = ?
            LIMIT 1
        ");
        $stmt->execute([$table]);
        return (bool)$stmt->fetchColumn();
    }

    private function taskKeyExists(string $taskKey): bool {
        $stmt = $this->conn->prepare("SELECT 1 FROM scheduled_tasks WHERE task_key = ? LIMIT 1");
        $stmt->execute([$taskKey]);
        return (bool)$stmt->fetchColumn();
    }

    private function runRegistryAudit(): array {
        $root = realpath(__DIR__ . '/../..');
        $auditor = new ModuleRegistryAuditor($this->conn, $root);
        $result  = $auditor->run();

        AppSettings::set($this->conn, 'registry_audit_last',   json_encode($result),             'registry');
        AppSettings::set($this->conn, 'registry_audit_issues', (string)$result['total_issues'],  'registry');
        AppSettings::set($this->conn, 'registry_audit_date',   $result['generated_at'],          'registry');

        $total = $result['total_issues'];
        return [
            'message' => $total > 0
                ? "Auditoria do registry concluída: {$total} divergência(s) detectada(s). Acesse Admin → Check Servidor → Integridade do Registry."
                : 'Auditoria do registry concluída: nenhuma divergência encontrada.',
            'path' => null,
        ];
    }
}
