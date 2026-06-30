<?php

class SystemCalendar
{
    private PDO $conn;

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        $stmt = $this->conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'system_calendar_days'
        ");
        $stmt->execute();

        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[SystemCalendar] Tabela system_calendar_days nao encontrada. Aplique a migration de schema.');
        }

        $checked = true;
    }

    public function list(?int $year = null): array
    {
        $year = $year ?: (int)date('Y');
        $stmt = $this->conn->prepare("
            SELECT id, calendar_date, day_type, title, description, active, created_at, updated_at
            FROM system_calendar_days
            WHERE YEAR(calendar_date) = :year
            ORDER BY calendar_date ASC, FIELD(day_type, 'holiday', 'recess', 'working_override'), title ASC
        ");
        $stmt->execute([':year' => $year]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(array $data, ?int $userId = null): array
    {
        $id = (int)($data['id'] ?? 0);
        $date = trim((string)($data['calendar_date'] ?? ''));
        $type = trim((string)($data['day_type'] ?? 'holiday'));
        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $active = !empty($data['active']) ? 1 : 0;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new InvalidArgumentException('Informe uma data válida.');
        }
        if (!in_array($type, ['holiday', 'recess', 'working_override'], true)) {
            throw new InvalidArgumentException('Tipo de dia inválido.');
        }
        if ($title === '') {
            throw new InvalidArgumentException('Informe o título do calendário.');
        }

        if ($id > 0) {
            $stmt = $this->conn->prepare("
                UPDATE system_calendar_days
                SET calendar_date = :calendar_date,
                    day_type = :day_type,
                    title = :title,
                    description = :description,
                    active = :active
                WHERE id = :id
            ");
            $stmt->execute([
                ':calendar_date' => $date,
                ':day_type' => $type,
                ':title' => $title,
                ':description' => $description,
                ':active' => $active,
                ':id' => $id,
            ]);
            return $this->find($id);
        }

        $stmt = $this->conn->prepare("
            INSERT INTO system_calendar_days
                (calendar_date, day_type, title, description, active, created_by)
            VALUES
                (:calendar_date, :day_type, :title, :description, :active, :created_by)
        ");
        $stmt->execute([
            ':calendar_date' => $date,
            ':day_type' => $type,
            ':title' => $title,
            ':description' => $description,
            ':active' => $active,
            ':created_by' => $userId,
        ]);

        return $this->find((int)$this->conn->lastInsertId());
    }

    public function delete(int $id): void
    {
        $stmt = $this->conn->prepare("DELETE FROM system_calendar_days WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function seedBrazilFixedHolidays(int $year, ?int $userId = null): int
    {
        $items = [
            [$year . '-01-01', 'holiday', 'Confraternização Universal'],
            [$year . '-04-21', 'holiday', 'Tiradentes'],
            [$year . '-05-01', 'holiday', 'Dia do Trabalhador'],
            [$year . '-09-07', 'holiday', 'Independência do Brasil'],
            [$year . '-10-12', 'holiday', 'Nossa Senhora Aparecida'],
            [$year . '-11-02', 'holiday', 'Finados'],
            [$year . '-11-15', 'holiday', 'Proclamação da República'],
            [$year . '-12-25', 'holiday', 'Natal'],
        ];

        $stmt = $this->conn->prepare("
            INSERT IGNORE INTO system_calendar_days
                (calendar_date, day_type, title, description, active, created_by)
            VALUES
                (:calendar_date, :day_type, :title, 'Feriado nacional fixo.', 1, :created_by)
        ");

        $count = 0;
        foreach ($items as [$date, $type, $title]) {
            $stmt->execute([
                ':calendar_date' => $date,
                ':day_type' => $type,
                ':title' => $title,
                ':created_by' => $userId,
            ]);
            $count += $stmt->rowCount();
        }

        return $count;
    }

    private function find(int $id): array
    {
        $stmt = $this->conn->prepare("
            SELECT id, calendar_date, day_type, title, description, active, created_at, updated_at
            FROM system_calendar_days
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Registro de calendário não encontrado.');
        }
        return $row;
    }
}
