<?php

function scheduled_tickets_ensure_column(PDO $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'chamados'
          AND COLUMN_NAME = 'data_agendamento'
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() === 0) {
        error_log('[scheduled_tickets] Coluna chamados.data_agendamento nao encontrada. Aplique a migration de schema.');
    }

    $checked = true;
}

function scheduled_tickets_reopen_due(PDO $conn): int
{
    scheduled_tickets_ensure_column($conn);

    $stmtIds = $conn->query("
        SELECT id
        FROM chamados
        WHERE UPPER(status) = 'AGENDADO'
          AND data_agendamento IS NOT NULL
          AND data_agendamento <= NOW()
    ");
    $ids = array_map('intval', $stmtIds->fetchAll(PDO::FETCH_COLUMN));

    if (!$ids) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmtHistory = $conn->prepare("
        INSERT INTO atualizacoes_chamado (chamado_id, autor, mensagem, anexo, data)
        SELECT id, 'Sistema', 'Chamado reaberto automaticamente na data agendada.', NULL, NOW()
        FROM chamados
        WHERE id IN ($placeholders)
    ");
    $stmtHistory->execute($ids);

    $stmt = $conn->prepare("
        UPDATE chamados
        SET
            status = 'ABERTO',
            data_atualizacao = NOW(),
            updated_at = NOW()
        WHERE id IN ($placeholders)
    ");
    $stmt->execute($ids);

    return $stmt->rowCount();
}
