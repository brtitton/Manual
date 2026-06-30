<?php

function audit_ensure_table(PDO $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'audit_logs'
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() === 0) {
        error_log('[audit] Tabela audit_logs nao encontrada. Aplique a migration de schema.');
    }

    $checked = true;
}

function audit_client_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        $_SERVER['HTTP_CLIENT_IP'] ?? '',
        $_SERVER['REMOTE_ADDR'] ?? '',
    ];

    foreach ($candidates as $candidate) {
        $candidate = trim((string)$candidate);
        if ($candidate === '') {
            continue;
        }

        $ip = trim(explode(',', $candidate)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }

    return '';
}

function audit_log(PDO $conn, string $action, ?string $entityType = null, $entityId = null, string $description = '', array $metadata = []): void
{
    try {
        audit_ensure_table($conn);

        $safeMetadata = $metadata;
        foreach (['senha', 'password', 'csrf_token', 'token'] as $key) {
            if (array_key_exists($key, $safeMetadata)) {
                $safeMetadata[$key] = '[removido]';
            }
        }

        $metadataJson = !empty($safeMetadata)
            ? json_encode($safeMetadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        $stmt = $conn->prepare("
            INSERT INTO audit_logs
                (user_id, user_name, user_level, action, entity_type, entity_id, description, metadata_json, ip_address, user_agent, created_at)
            VALUES
                (:user_id, :user_name, :user_level, :action, :entity_type, :entity_id, :description, :metadata_json, :ip_address, :user_agent, NOW())
        ");

        $stmt->execute([
            ':user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
            ':user_name' => substr((string)($_SESSION['user_name'] ?? ''), 0, 150),
            ':user_level' => substr((string)($_SESSION['user_level'] ?? ''), 0, 50),
            ':action' => substr($action, 0, 80),
            ':entity_type' => $entityType !== null ? substr($entityType, 0, 80) : null,
            ':entity_id' => $entityId !== null ? substr((string)$entityId, 0, 80) : null,
            ':description' => $description !== '' ? $description : null,
            ':metadata_json' => $metadataJson,
            ':ip_address' => substr(audit_client_ip(), 0, 45),
            ':user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    } catch (Throwable $e) {
        error_log('[AUDIT] Falha ao registrar auditoria: ' . $e->getMessage());
    }
}

function audit_action_label(string $action): string
{
    $labels = [
        'login_success' => 'Login realizado',
        'login_failed' => 'Falha de login',
        'login_blocked' => 'Login bloqueado',
        'access_denied' => 'Acesso negado',
        'logout' => 'Logout',
        'ticket_create' => 'Chamado criado',
        'ticket_create_admin' => 'Chamado criado pela T.I',
        'ticket_status_update' => 'Status alterado',
        'ticket_schedule' => 'Chamado agendado',
        'ticket_priority_update' => 'Prioridade alterada',
        'ticket_assign' => 'Chamado atribuído',
        'ticket_delete' => 'Chamado excluído',
        'user_create' => 'Usuário criado',
        'user_update' => 'Usuário atualizado',
        'user_status_update' => 'Status de usuário alterado',
        'user_delete' => 'Usuário excluído/desativado',
        'scheduled_task_save' => 'Tarefa salva',
        'scheduled_task_toggle' => 'Tarefa ativada/desativada',
        'scheduled_task_delete' => 'Tarefa excluída',
        'scheduled_task_run' => 'Tarefa executada',
        'calendar_day_save' => 'Calendário salvo',
        'calendar_day_delete' => 'Calendário excluído',
        'calendar_seed_holidays' => 'Feriados carregados',
        'system_manifest_generate' => 'Extrato de versão gerado',
        'system_update_analyze' => 'Atualização analisada',
        'sla_rules_save' => 'Regras de SLA atualizadas',
    ];

    return $labels[$action] ?? $action;
}
