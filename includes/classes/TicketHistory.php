<?php

/**
 * TicketHistory — registra e recupera eventos do histórico de chamados.
 * Compatível PHP 5.6+.
 */
class TicketHistory
{
    // Tipos de ação
    const ACTION_CREATION    = 'creation';
    const ACTION_STATUS      = 'status_change';
    const ACTION_ASSIGNMENT  = 'assignment';
    const ACTION_COMMENT     = 'comment';
    const ACTION_ATTACHMENT  = 'attachment';
    const ACTION_DYNAMIC     = 'dynamic_form';
    const ACTION_SLA         = 'sla_alert';
    const ACTION_NOTE        = 'note';
    const ACTION_REOPEN      = 'reopen';
    const ACTION_CLOSE       = 'close';

    /** Verifica se a tabela existe (DDL deve ser aplicado via migration). */
    public static function ensureSchema(PDO $conn)
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        $stmt = $conn->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'ticket_history'
        ");
        $stmt->execute();

        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[TicketHistory] Tabela ticket_history nao encontrada. Aplique a migration de schema.');
        }

        $checked = true;
    }

    /**
     * Registra um evento no histórico.
     *
     * @param PDO    $conn
     * @param int    $chamadoId
     * @param string $actionType  Constante ACTION_*
     * @param string $userName    Nome do autor (fallback 'Sistema')
     * @param int|null $userId
     * @param string|null $oldValue
     * @param string|null $newValue
     * @param array  $extraData   Dados extras serializados como JSON
     */
    public static function record(
        PDO $conn,
        $chamadoId,
        $actionType,
        $userName    = 'Sistema',
        $userId      = null,
        $oldValue    = null,
        $newValue    = null,
        array $extraData = array()
    ) {
        if ((int)$chamadoId <= 0) {
            return;
        }
        try {
            self::ensureSchema($conn);
            $extra = empty($extraData) ? null : json_encode($extraData, JSON_UNESCAPED_UNICODE);
            $st = $conn->prepare("
                INSERT INTO ticket_history
                    (chamado_id, user_id, user_name, action_type, old_value, new_value, extra_data, created_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $st->execute(array(
                (int)$chamadoId,
                $userId ? (int)$userId : null,
                substr((string)$userName, 0, 120),
                substr((string)$actionType, 0, 50),
                $oldValue !== null ? (string)$oldValue : null,
                $newValue !== null ? (string)$newValue : null,
                $extra,
            ));
        } catch (Throwable $e) {
            error_log('[TicketHistory::record] ' . $e->getMessage());
        }
    }

    /**
     * Retorna a timeline completa de um chamado mesclando:
     *  - ticket_history (eventos estruturados)
     *  - atualizacoes_chamado (comentários legados)
     *
     * @return array  Ordenado por created_at ASC
     */
    public static function timeline(PDO $conn, $chamadoId)
    {
        $chamadoId = (int)$chamadoId;
        if ($chamadoId <= 0) return array();

        $events = array();

        // 1. Eventos estruturados
        try {
            self::ensureSchema($conn);
            $st = $conn->prepare("
                SELECT h.id, h.chamado_id, h.user_id, h.user_name,
                       h.action_type, h.old_value, h.new_value, h.extra_data,
                       h.created_at,
                       u.foto AS user_foto
                FROM ticket_history h
                LEFT JOIN usuarios u ON u.id = h.user_id
                WHERE h.chamado_id = ?
                ORDER BY h.created_at ASC
            ");
            $st->execute(array($chamadoId));
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $extra = $r['extra_data'] ? json_decode((string)$r['extra_data'], true) : array();
                $events[] = array(
                    'source'      => 'history',
                    'id'          => 'h-' . $r['id'],
                    'action_type' => $r['action_type'],
                    'user_id'     => $r['user_id'],
                    'user_name'   => $r['user_name'],
                    'user_foto'   => $r['user_foto'],
                    'old_value'   => $r['old_value'],
                    'new_value'   => $r['new_value'],
                    'extra'       => $extra,
                    'created_at'  => $r['created_at'],
                );
            }
        } catch (Throwable $e) {}

        // 2. Comentários legados (atualizacoes_chamado) — apenas se não há evento history equivalente
        try {
            $st = $conn->prepare("
                SELECT id, autor, mensagem, anexo, data AS created_at
                FROM atualizacoes_chamado
                WHERE chamado_id = ?
                ORDER BY data ASC
            ");
            $st->execute(array($chamadoId));
            $legados = $st->fetchAll(PDO::FETCH_ASSOC);

            foreach ($legados as $l) {
                // Determina tipo pelo prefixo da mensagem legada
                $msg  = (string)$l['mensagem'];
                $atype = self::ACTION_COMMENT;
                if (strpos($msg, 'status') !== false || strpos($msg, 'Status') !== false) {
                    $atype = self::ACTION_STATUS;
                } elseif (strpos($msg, 'atribuído') !== false || strpos($msg, 'assumiu') !== false) {
                    $atype = self::ACTION_ASSIGNMENT;
                } elseif (!empty($l['anexo'])) {
                    $atype = self::ACTION_ATTACHMENT;
                } elseif (strpos($msg, 'SLA') !== false || strpos($msg, 'risco') !== false) {
                    $atype = self::ACTION_SLA;
                }

                $events[] = array(
                    'source'      => 'legacy',
                    'id'          => 'l-' . $l['id'],
                    'action_type' => $atype,
                    'user_id'     => null,
                    'user_name'   => $l['autor'],
                    'user_foto'   => null,
                    'old_value'   => null,
                    'new_value'   => $msg,
                    'extra'       => !empty($l['anexo']) ? array('anexo' => $l['anexo']) : array(),
                    'created_at'  => $l['created_at'],
                );
            }
        } catch (Throwable $e) {}

        // Ordena tudo por data
        usort($events, function($a, $b) {
            return strcmp((string)$a['created_at'], (string)$b['created_at']);
        });

        return $events;
    }

    /** Labels e ícones por action_type */
    public static function actionMeta($actionType)
    {
        $map = array(
            'creation'    => array('label' => 'Chamado criado',         'icon' => 'add_circle',      'color' => '#10b981'),
            'status_change'=> array('label' => 'Status alterado',       'icon' => 'swap_horiz',      'color' => '#3b82f6'),
            'assignment'  => array('label' => 'Técnico atribuído',      'icon' => 'person_add',      'color' => '#8b5cf6'),
            'comment'     => array('label' => 'Comentário',             'icon' => 'chat_bubble',     'color' => '#6b7280'),
            'attachment'  => array('label' => 'Anexo adicionado',       'icon' => 'attach_file',     'color' => '#f59e0b'),
            'dynamic_form'=> array('label' => 'Formulário preenchido',  'icon' => 'dynamic_form',    'color' => '#06b6d4'),
            'sla_alert'   => array('label' => 'Alerta de SLA',          'icon' => 'warning',         'color' => '#ef4444'),
            'note'        => array('label' => 'Nota interna',           'icon' => 'sticky_note_2',   'color' => '#d97706'),
            'reopen'      => array('label' => 'Chamado reaberto',       'icon' => 'restart_alt',     'color' => '#f59e0b'),
            'close'       => array('label' => 'Chamado encerrado',      'icon' => 'check_circle',    'color' => '#10b981'),
        );
        return isset($map[$actionType]) ? $map[$actionType] : array('label' => ucfirst($actionType), 'icon' => 'radio_button_unchecked', 'color' => '#6b7280');
    }
}
