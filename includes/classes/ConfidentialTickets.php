<?php

class ConfidentialTickets
{
    const GROUP_TOKEN = 'CS';

    public static function ensureSchema(PDO $conn): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        self::checkColumn($conn, 'chamados', 'is_confidential');
        self::checkColumn($conn, 'chamados', 'confidential_created_by');
        self::checkColumn($conn, 'chamados', 'confidential_created_at');
        self::checkTable($conn, 'ticket_confidential_acl');

        $checked = true;
    }

    public static function parseFlag($value): int
    {
        $value = strtolower(trim((string)$value));
        return in_array($value, ['1', 'true', 'on', 'sim', 'yes'], true) ? 1 : 0;
    }

    public static function groupAllowsAccess($groupValue): bool
    {
        $normalized = strtoupper(preg_replace('/\s+/', '', (string)$groupValue));
        return $normalized !== '' && strpos($normalized, self::GROUP_TOKEN) !== false;
    }

    public static function currentUserCanHandle(PDO $conn): bool
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        $stmt = $conn->prepare("SELECT grupo FROM usuarios WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        return self::groupAllowsAccess((string)$stmt->fetchColumn());
    }

    public static function isTicketConfidential(array $ticket): bool
    {
        return (int)($ticket['is_confidential'] ?? 0) === 1;
    }

    public static function currentUserCanViewTicket(PDO $conn, array $ticket): bool
    {
        if (!self::isTicketConfidential($ticket)) {
            return true;
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId > 0 && (int)($ticket['usuario_id'] ?? 0) === $userId) {
            return true;
        }

        return self::currentUserCanHandle($conn);
    }

    public static function currentUserCanHandleTicket(PDO $conn, array $ticket): bool
    {
        if (!self::isTicketConfidential($ticket)) {
            return true;
        }

        return self::currentUserCanHandle($conn);
    }

    public static function assertCurrentUserCanHandleTicket(PDO $conn, int $ticketId): array
    {
        $stmt = $conn->prepare("
            SELECT id, usuario_id, is_confidential
            FROM chamados
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$ticketId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            return ['allowed' => false, 'message' => 'Chamado não encontrado.', 'ticket' => null];
        }

        if (!self::currentUserCanHandleTicket($conn, $ticket)) {
            return ['allowed' => false, 'message' => 'Chamado sigiloso restrito a usuários autorizados.', 'ticket' => $ticket];
        }

        return ['allowed' => true, 'message' => '', 'ticket' => $ticket];
    }

    private static function checkColumn(PDO $conn, string $table, string $column): void
    {
        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :table_name
              AND COLUMN_NAME = :column_name
        ");
        $stmt->execute([':table_name' => $table, ':column_name' => $column]);

        if ((int)$stmt->fetchColumn() === 0) {
            error_log("[ConfidentialTickets] Coluna {$table}.{$column} não encontrada. Aplique a migration de schema.");
        }
    }

    private static function checkTable(PDO $conn, string $table): void
    {
        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :table_name
        ");
        $stmt->execute([':table_name' => $table]);

        if ((int)$stmt->fetchColumn() === 0) {
            error_log("[ConfidentialTickets] Tabela {$table} não encontrada. Aplique a migration de schema.");
        }
    }
}
