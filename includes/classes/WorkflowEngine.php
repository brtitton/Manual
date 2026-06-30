<?php

/**
 * WorkflowEngine — gerencia status configuráveis e transições de chamados.
 *
 * Compatível com PHP 5.6+ (sem arrow functions, sem typed properties).
 */
class WorkflowEngine
{
    /** Mapa legado para normalizar slugs vindos de código antigo */
    private static $legacyMap = array(
        'ABERTO'       => 'aberto',
        'EM ANDAMENTO' => 'em_andamento',
        'AGUARDANDO'   => 'aguardando',
        'AGENDADO'     => 'agendado',
        'RESOLVIDO'    => 'resolvido',
        'CANCELADO'    => 'cancelado',
    );

    /** Verifica se as tabelas de workflow existem (DDL deve ser aplicado via migration). */
    public static function ensureSchema(PDO $conn)
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        self::checkTable($conn, 'ticket_statuses');
        self::checkTable($conn, 'ticket_status_transitions');

        $checked = true;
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
            error_log("[WorkflowEngine] Tabela {$table} não encontrada. Aplique a migration de schema.");
        }
    }

    /**
     * Normaliza um valor de status (legado ou slug) para slug canônico.
     */
    public static function normalizeSlug($value)
    {
        $v = strtoupper(trim((string)$value));
        if (isset(self::$legacyMap[$v])) {
            return self::$legacyMap[$v];
        }
        return strtolower(trim((string)$value));
    }

    /**
     * Retorna todos os status ativos ordenados.
     */
    public static function allStatuses(PDO $conn)
    {
        $st = $conn->query("
            SELECT id, slug, name, color, icon, sort_order,
                   is_initial, is_final, is_active, allowed_roles, can_user_open
            FROM ticket_statuses
            WHERE is_active = 1
            ORDER BY sort_order ASC, id ASC
        ");
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retorna um status pelo slug.
     */
    public static function getBySlug(PDO $conn, $slug)
    {
        $slug = self::normalizeSlug($slug);
        $st = $conn->prepare("SELECT * FROM ticket_statuses WHERE slug = ? LIMIT 1");
        $st->execute(array($slug));
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Retorna o nome de exibição do status (legado-safe).
     * Se não achar na tabela, retorna o valor original capitalizado.
     */
    public static function getDisplayName(PDO $conn, $slug)
    {
        $row = self::getBySlug($conn, $slug);
        if ($row) {
            return $row['name'];
        }
        // fallback: capitaliza o slug
        return ucwords(str_replace('_', ' ', strtolower(trim((string)$slug))));
    }

    /**
     * Verifica se a transição de $fromSlug para $toSlug é permitida para o role dado.
     *
     * @param PDO    $conn
     * @param string $fromSlug   slug atual ou valor legado (ex: "ABERTO")
     * @param string $toSlug     slug destino
     * @param string $role       'admin', 'tecnico', 'usuario'
     * @return bool
     */
    public static function canTransition(PDO $conn, $fromSlug, $toSlug, $role)
    {
        $from = self::normalizeSlug($fromSlug);
        $to   = self::normalizeSlug($toSlug);
        $role = strtolower(trim((string)$role));

        // Dev/admin sempre pode
        if ($role === 'admin' || $role === 'desenvolvedor' || $role === 'developer' || $role === 'dev') {
            return true;
        }

        $st = $conn->prepare("
            SELECT allowed_roles
            FROM ticket_status_transitions
            WHERE from_slug = ? AND to_slug = ?
            LIMIT 1
        ");
        $st->execute(array($from, $to));
        $row = $st->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return false;
        }

        $roles = json_decode((string)$row['allowed_roles'], true);
        if (!is_array($roles)) {
            return false;
        }

        return in_array($role, $roles, true);
    }

    /**
     * Retorna os status para os quais o chamado pode ir a partir do status atual,
     * filtrado pelo role do usuário.
     *
     * @return array  lista de rows de ticket_statuses
     */
    public static function availableTransitions(PDO $conn, $fromSlug, $role)
    {
        $from = self::normalizeSlug($fromSlug);
        $role = strtolower(trim((string)$role));

        // Dev/admin vê tudo
        $isAdmin = in_array($role, array('admin', 'desenvolvedor', 'developer', 'dev'), true);

        $st = $conn->prepare("
            SELECT tst.to_slug, tst.allowed_roles,
                   ts.name, ts.color, ts.icon, ts.sort_order, ts.is_final
            FROM ticket_status_transitions tst
            JOIN ticket_statuses ts ON ts.slug = tst.to_slug AND ts.is_active = 1
            WHERE tst.from_slug = ?
            ORDER BY ts.sort_order ASC
        ");
        $st->execute(array($from));
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        if ($isAdmin) {
            return $rows;
        }

        $filtered = array();
        foreach ($rows as $row) {
            $roles = json_decode((string)$row['allowed_roles'], true);
            if (is_array($roles) && in_array($role, $roles, true)) {
                $filtered[] = $row;
            }
        }
        return $filtered;
    }

    /**
     * Converte slug canônico para o valor legado usado na coluna `chamados.status`.
     */
    public static function slugToLegacyStatus($slug)
    {
        $slug = strtolower(trim((string)$slug));
        $map = array(
            'aberto'       => 'ABERTO',
            'em_andamento' => 'EM ANDAMENTO',
            'aguardando'   => 'AGUARDANDO',
            'agendado'     => 'AGENDADO',
            'resolvido'    => 'RESOLVIDO',
            'cancelado'    => 'CANCELADO',
        );
        return isset($map[$slug]) ? $map[$slug] : strtoupper($slug);
    }

    /**
     * Resolve o role do usuário para uso nas verificações de transição.
     * Considera nivel + cargo.
     */
    public static function resolveRole($nivel, $cargo = '')
    {
        $n = strtolower(trim((string)$nivel));
        $c = strtolower(trim((string)$cargo));

        if (in_array($n, array('desenvolvedor', 'developer', 'dev'), true)) {
            return 'admin'; // dev trata-se como admin para workflow
        }
        if ($n === 'admin') {
            return 'admin';
        }
        if (in_array($n, array('tecnico', 'técnico'), true) || $c === 'ti') {
            return 'tecnico';
        }
        return 'usuario';
    }
}
