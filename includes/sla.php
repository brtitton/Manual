<?php

function sla_normalize_priority($priority): string {
    $value = strtoupper(trim((string)$priority));
    $value = str_replace(['É', 'È', 'Ê'], 'E', $value);

    if (in_array($value, ['ALTA', 'HIGH', 'URGENTE'], true)) {
        return 'ALTA';
    }

    if (in_array($value, ['MEDIA', 'MEDIUM', 'NORMAL'], true)) {
        return 'MEDIA';
    }

    return 'BAIXA';
}

function sla_default_hours(string $priority): int {
    return match (sla_normalize_priority($priority)) {
        'ALTA' => 24,
        'MEDIA' => 48,
        default => 72,
    };
}

function sla_ensure_table(PDO $conn): void {
    static $checked = false;
    if ($checked) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'ticket_sla_rules'
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() === 0) {
        error_log('[sla] Tabela ticket_sla_rules nao encontrada. Aplique a migration de schema.');
    }

    $checked = true;
}

function sla_seed_missing_rules(PDO $conn): void {
    sla_ensure_table($conn);

    $types = $conn->query("SELECT id FROM ticket_types WHERE is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
    if (!$types) {
        return;
    }

    $stmt = $conn->prepare("
        INSERT IGNORE INTO ticket_sla_rules (ticket_type_id, priority, hours, active)
        VALUES (:ticket_type_id, :priority, :hours, 1)
    ");

    foreach ($types as $typeId) {
        foreach (['BAIXA', 'MEDIA', 'ALTA'] as $priority) {
            $stmt->execute([
                ':ticket_type_id' => (int)$typeId,
                ':priority' => $priority,
                ':hours' => sla_default_hours($priority),
            ]);
        }
    }
}

function sla_get_rules_map(PDO $conn): array {
    sla_seed_missing_rules($conn);

    $rows = $conn->query("
        SELECT ticket_type_id, priority, hours
        FROM ticket_sla_rules
        WHERE active = 1
    ")->fetchAll(PDO::FETCH_ASSOC);

    $map = [];
    foreach ($rows as $row) {
        $typeId = (int)($row['ticket_type_id'] ?? 0);
        $priority = sla_normalize_priority($row['priority'] ?? '');
        $hours = max(1, min(8760, (int)($row['hours'] ?? sla_default_hours($priority))));
        $map[$typeId][$priority] = $hours;
    }

    return $map;
}

function sla_resolve_hours(array $ticket, array $rulesMap): int {
    $typeId = (int)($ticket['ticket_type_id'] ?? 0);
    $priority = sla_normalize_priority($ticket['prioridade'] ?? $ticket['urgencia'] ?? 'BAIXA');

    return (int)($rulesMap[$typeId][$priority] ?? sla_default_hours($priority));
}
