<?php

class BIEngine {
    private static array $sensitiveColumns = [
        'senha',
        'password',
        'token',
        'cpf',
        'email_particular',
        'telefone_particular',
    ];

    public static function datasets(PDO $conn): array {
        $tables = $conn->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        return array_map(function ($table) use ($conn) {
            $meta = self::tableMeta($conn, $table);
            return [
                'value' => $table,
                'label' => $meta['label'],
                'meta' => $meta,
            ];
        }, $tables);
    }

    public static function extrair(PDO $conn, string $tabela, array $filtros = []): array {
        self::assertTableExists($conn, $tabela);

        if ($tabela === 'chamados') {
            return self::extrairChamados($conn, $filtros);
        }

        return self::extrairGenerico($conn, $tabela, $filtros);
    }

    public static function tableMeta(PDO $conn, string $tabela): array {
        self::assertTableExists($conn, $tabela);

        $columns = self::columns($conn, $tabela);
        $dateColumns = array_values(array_filter($columns, fn($col) => self::isDateColumn($col)));

        return [
            'table' => $tabela,
            'label' => self::labelize($tabela),
            'columns' => array_values(array_filter($columns, fn($col) => !self::isSensitive($col))),
            'date_columns' => $dateColumns,
            'supports_status' => in_array('status', $columns, true),
            'supports_tecnico' => $tabela === 'chamados',
            'default_date_column' => $dateColumns[0] ?? null,
        ];
    }

    private static function extrairChamados(PDO $conn, array $filtros): array {
        $sql = "
            SELECT
                c.id AS ID,
                DATE_FORMAT(c.data_criacao, '%d/%m/%Y %H:%i') AS Abertura,
                COALESCE(c.status, '') AS Status,
                COALESCE(c.prioridade, c.urgencia, '') AS Urgencia,
                COALESCE(tt.name, c.tipo_solicitacao, 'Sem tipo') AS Tipo,
                COALESCE(tm.name, c.motivo, '') AS Motivo,
                c.assunto AS Assunto,
                COALESCE(us.nome, c.solicitante, '') AS Solicitante,
                c.email AS Email,
                COALESCE(ua.nome, c.responsavel, '') AS Tecnico,
                CASE
                    WHEN c.completed_at IS NULL THEN ''
                    ELSE DATE_FORMAT(c.completed_at, '%d/%m/%Y %H:%i')
                END AS Conclusao
            FROM chamados c
            LEFT JOIN usuarios us ON us.id = c.usuario_id
            LEFT JOIN usuarios ua ON ua.id = c.atendente_id
            LEFT JOIN ticket_types tt ON tt.id = c.ticket_type_id
            LEFT JOIN ticket_motives tm ON tm.id = c.ticket_motive_id
            WHERE 1 = 1
        ";

        $params = [];

        $busca = trim((string)($filtros['busca'] ?? $filtros['titulo'] ?? ''));
        if ($busca !== '') {
            $sql .= "
                AND (
                    c.id = :busca_id
                    OR c.assunto LIKE :busca_like
                    OR c.solicitante LIKE :busca_like
                    OR c.email LIKE :busca_like
                    OR c.motivo LIKE :busca_like
                    OR c.descricao LIKE :busca_like
                    OR tt.name LIKE :busca_like
                    OR tm.name LIKE :busca_like
                    OR us.nome LIKE :busca_like
                    OR ua.nome LIKE :busca_like
                )
            ";
            $params[':busca_id'] = ctype_digit($busca) ? (int)$busca : 0;
            $params[':busca_like'] = '%' . $busca . '%';
        }

        $dataInicio = trim((string)($filtros['data_inicio'] ?? ''));
        if ($dataInicio !== '') {
            $sql .= " AND DATE(c.data_criacao) >= :data_inicio";
            $params[':data_inicio'] = $dataInicio;
        }

        $dataFim = trim((string)($filtros['data_fim'] ?? ''));
        if ($dataFim !== '') {
            $sql .= " AND DATE(c.data_criacao) <= :data_fim";
            $params[':data_fim'] = $dataFim;
        }

        $status = trim((string)($filtros['status'] ?? ''));
        if ($status !== '') {
            $sql .= " AND c.status = :status";
            $params[':status'] = $status;
        }

        $tecnico = filter_var($filtros['tecnico'] ?? null, FILTER_VALIDATE_INT);
        if ($tecnico) {
            $sql .= " AND c.atendente_id = :tecnico";
            $params[':tecnico'] = $tecnico;
        }

        $sql .= " ORDER BY c.data_criacao DESC, c.id DESC LIMIT 1000";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function extrairGenerico(PDO $conn, string $tabela, array $filtros): array {
        $columns = self::columns($conn, $tabela);
        $visibleColumns = array_values(array_filter($columns, fn($col) => !self::isSensitive($col)));

        if (!$visibleColumns) {
            throw new RuntimeException('A tabela selecionada não possui colunas disponíveis para extração.');
        }

        $select = [];
        foreach ($visibleColumns as $col) {
            $select[] = sprintf('`%s`.`%s` AS `%s`', $tabela, $col, self::labelize($col));
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM `' . str_replace('`', '``', $tabela) . '` WHERE 1 = 1';
        $params = [];

        $busca = trim((string)($filtros['busca'] ?? $filtros['titulo'] ?? ''));
        if ($busca !== '') {
            $searchable = self::searchableColumns($conn, $tabela, $visibleColumns);
            if ($searchable) {
                $parts = [];
                foreach ($searchable as $index => $col) {
                    $param = ':busca_' . $index;
                    $parts[] = '`' . $tabela . '`.`' . $col . '` LIKE ' . $param;
                    $params[$param] = '%' . $busca . '%';
                }
                $sql .= ' AND (' . implode(' OR ', $parts) . ')';
            }
        }

        $dateColumn = self::resolveDateColumn($columns, (string)($filtros['date_column'] ?? ''));
        $dataInicio = trim((string)($filtros['data_inicio'] ?? ''));
        $dataFim = trim((string)($filtros['data_fim'] ?? ''));

        if ($dateColumn && $dataInicio !== '') {
            $sql .= ' AND DATE(`' . $tabela . '`.`' . $dateColumn . '`) >= :data_inicio';
            $params[':data_inicio'] = $dataInicio;
        }

        if ($dateColumn && $dataFim !== '') {
            $sql .= ' AND DATE(`' . $tabela . '`.`' . $dateColumn . '`) <= :data_fim';
            $params[':data_fim'] = $dataFim;
        }

        $status = trim((string)($filtros['status'] ?? ''));
        if ($status !== '' && in_array('status', $columns, true)) {
            $sql .= ' AND `' . $tabela . '`.`status` = :status';
            $params[':status'] = $status;
        }

        $orderColumn = $dateColumn ?: (in_array('id', $columns, true) ? 'id' : $visibleColumns[0]);
        $sql .= ' ORDER BY `' . $tabela . '`.`' . $orderColumn . '` DESC LIMIT 1000';

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function columns(PDO $conn, string $table): array {
        $stmt = $conn->query('DESCRIBE `' . str_replace('`', '``', $table) . '`');
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function searchableColumns(PDO $conn, string $table, array $columns): array {
        $stmt = $conn->query('DESCRIBE `' . str_replace('`', '``', $table) . '`');
        $meta = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $allowed = [];

        foreach ($meta as $col) {
            $name = $col['Field'];
            $type = strtolower((string)$col['Type']);
            if (!in_array($name, $columns, true)) {
                continue;
            }
            if (preg_match('/char|text|enum|set|int|decimal|float|double/', $type)) {
                $allowed[] = $name;
            }
        }

        return $allowed;
    }

    private static function assertTableExists(PDO $conn, string $table): void {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new InvalidArgumentException('Tabela inválida.');
        }

        $stmt = $conn->prepare('
            SELECT COUNT(*)
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
        ');
        $stmt->execute([$table]);
        if ((int)$stmt->fetchColumn() < 1) {
            throw new InvalidArgumentException('Tabela não encontrada.');
        }
    }

    private static function resolveDateColumn(array $columns, string $requested): ?string {
        if ($requested !== '' && in_array($requested, $columns, true) && self::isDateColumn($requested)) {
            return $requested;
        }

        foreach (['data_criacao', 'created_at', 'updated_at', 'data', 'criado_em', 'ultimo_acesso'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        foreach ($columns as $col) {
            if (self::isDateColumn($col)) {
                return $col;
            }
        }

        return null;
    }

    private static function isDateColumn(string $column): bool {
        return (bool)preg_match('/(^data$|data_|_data$|created_at|updated_at|criado|acesso|run_at|read_at|completed_at|expira)/i', $column);
    }

    private static function isSensitive(string $column): bool {
        return in_array(strtolower($column), self::$sensitiveColumns, true);
    }

    private static function labelize(string $value): string {
        $labels = [
            'chamados' => 'Chamados',
            'usuarios' => 'Usuários',
            'base_conhecimento' => 'Gestão do Conhecimento',
            'atualizacoes_chamado' => 'Atualizações de Chamado',
            'ticket_types' => 'Tipos de Chamado',
            'ticket_motives' => 'Motivos de Chamado',
            'notifications' => 'Notificações',
            'scheduled_tasks' => 'Tarefas Agendadas',
            'ticket_logs' => 'Logs de Chamado',
        ];

        if (isset($labels[$value])) {
            return $labels[$value];
        }

        return ucwords(str_replace('_', ' ', $value));
    }
}
