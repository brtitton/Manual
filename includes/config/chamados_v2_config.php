<?php
/**
 * Chamados V2 — Feature Flag e Configurações
 *
 * Para ativar a V2:
 *   1. Defina CHAMADOS_V2_ENABLED = true
 *   2. Teste com CHAMADOS_V2_ADMIN_ONLY = true (só admin/técnico vê V2)
 *   3. Quando estável, mude CHAMADOS_V2_ADMIN_ONLY = false para todos
 *
 * A V1 continua funcionando em chamados.php e openticket.php.
 */

if (!defined('CHAMADOS_V2_ENABLED')) {
    define('CHAMADOS_V2_ENABLED', true);
}

// true = apenas admin/técnico/dev vê a V2; outros continuam na V1
// false = todos os usuários veem a V2
if (!defined('CHAMADOS_V2_ADMIN_ONLY')) {
    define('CHAMADOS_V2_ADMIN_ONLY', false);
}

// Itens por página na listagem V2
if (!defined('CHAMADOS_V2_PER_PAGE_DEFAULT')) {
    define('CHAMADOS_V2_PER_PAGE_DEFAULT', 25);
}

if (!defined('CHAMADOS_V2_PER_PAGE_OPTIONS')) {
    define('CHAMADOS_V2_PER_PAGE_OPTIONS', '10,25,50,100');
}

/**
 * Retorna true se o usuário atual deve usar a interface V2.
 *
 * @param string $nivel   Nível do usuário (admin, tecnico, usuario…)
 * @return bool
 */
function chamados_v2_ativo(string $nivel = 'usuario'): bool
{
    if (!CHAMADOS_V2_ENABLED) {
        return false;
    }

    if (!CHAMADOS_V2_ADMIN_ONLY) {
        return true;
    }

    // Quando restrito a staff: admin, dev, tecnico
    $staffNiveis = ['admin', 'desenvolvedor', 'developer', 'dev', 'tecnico', 'técnico'];
    return in_array(strtolower(trim($nivel)), $staffNiveis, true);
}

/**
 * Garante que as tabelas e colunas V2 existem no banco.
 * Deve ser chamado uma vez por requisição (idempotente).
 *
 * @param PDO $conn
 */
function chamados_v2_ensure_schema(PDO $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $tables = ['ticket_response_templates', 'ticket_satisfaction'];
    foreach ($tables as $table) {
        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :table_name
        ");
        $stmt->execute([':table_name' => $table]);

        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[chamados_v2_config] Tabela ' . $table . ' nao encontrada. Aplique a migration de schema.');
        }
    }

    $columns = ['tags', 'satisfaction_sent', 'closed_reason', 'v2_viewed_at'];
    foreach ($columns as $column) {
        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'chamados'
              AND COLUMN_NAME = :column_name
        ");
        $stmt->execute([':column_name' => $column]);

        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[chamados_v2_config] Coluna chamados.' . $column . ' nao encontrada. Aplique a migration de schema.');
        }
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'chamados'
          AND INDEX_NAME = 'ft_chamados_busca'
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() === 0) {
        error_log('[chamados_v2_config] Indice FULLTEXT ft_chamados_busca nao encontrado. Aplique a migration de schema.');
    }

    $checked = true;
}
