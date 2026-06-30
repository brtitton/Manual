<?php
/**
 * AppSettings — chave/valor de configurações da aplicação.
 * Schema real (do dump): setting_key, setting_value, setting_group, description, updated_by, updated_at.
 * Compatível PHP 5.6+.
 */
class AppSettings
{
    const TABLE = 'app_settings';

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
              AND TABLE_NAME = :table_name
        ");
        $stmt->execute([':table_name' => self::TABLE]);

        if ((int)$stmt->fetchColumn() === 0) {
            error_log('[AppSettings] Tabela ' . self::TABLE . ' não encontrada. Aplique a migration de schema.');
        }

        $checked = true;
    }

    /** Recupera um valor. Retorna $default se não existir. */
    public static function get(PDO $conn, $key, $default = null)
    {
        try {
            $st = $conn->prepare("SELECT `setting_value` FROM " . self::TABLE . " WHERE `setting_key` = ? LIMIT 1");
            $st->execute(array((string)$key));
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row !== false) {
                return $row['setting_value'];
            }
        } catch (Exception $e) {
            error_log('[AppSettings::get] ' . $e->getMessage());
        }
        return $default;
    }

    /** Recupera um valor booleano (aceita 1/0/true/false/'1'/'0'/'true'/'false'/'on'/'off'/'yes'/'no'). */
    public static function getBool(PDO $conn, $key, $default = false)
    {
        $raw = self::get($conn, $key, null);
        if ($raw === null) return (bool)$default;
        if (is_bool($raw)) return $raw;
        $s = strtolower(trim((string)$raw));
        if (in_array($s, array('1','true','on','yes','y','sim','enabled'), true)) return true;
        if (in_array($s, array('0','false','off','no','n','nao','não','disabled',''), true)) return false;
        return (bool)$raw;
    }

    /** Persiste um valor (INSERT … ON DUPLICATE KEY UPDATE).
     *  Assinatura compatível com versões antigas (apenas $key/$value) e nova (com grupo, descrição, usuário). */
    public static function set(PDO $conn, $key, $value, $group = null, $description = null, $userId = null)
    {
        try {
            $sql = "INSERT INTO " . self::TABLE . "
                        (`setting_key`, `setting_value`, `setting_group`, `description`, `updated_by`)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        `setting_value` = VALUES(`setting_value`),
                        `setting_group` = COALESCE(VALUES(`setting_group`), `setting_group`),
                        `description`   = COALESCE(VALUES(`description`),   `description`),
                        `updated_by`    = VALUES(`updated_by`)";
            $st = $conn->prepare($sql);
            $st->execute(array(
                (string)$key,
                ($value !== null) ? (string)$value : null,
                ($group !== null && $group !== '') ? (string)$group : 'general',
                ($description !== null && $description !== '') ? (string)$description : null,
                ($userId !== null) ? (int)$userId : null,
            ));
            return true;
        } catch (Exception $e) {
            error_log('[AppSettings::set] ' . $e->getMessage());
            return false;
        }
    }

    /** Persiste vários pares de uma vez (formato antigo: ['key' => 'value']) */
    public static function setMany(PDO $conn, array $map)
    {
        $ok = true;
        foreach ($map as $k => $v) {
            if (!self::set($conn, $k, $v)) $ok = false;
        }
        return $ok;
    }

    /** Persiste vários valores em um único grupo (chamado por admin_app_settings::save) */
    public static function setMultiple(PDO $conn, array $map, $group, $userId = null)
    {
        $ok = true;
        foreach ($map as $k => $v) {
            if (!self::set($conn, $k, $v, $group, null, $userId)) $ok = false;
        }
        return $ok;
    }

    /** Retorna todos os pares de um grupo como ['setting_key' => 'setting_value'] */
    public static function getGroup(PDO $conn, $group)
    {
        $result = array();
        try {
            $st = $conn->prepare("SELECT `setting_key`, `setting_value` FROM " . self::TABLE . " WHERE `setting_group` = ?");
            $st->execute(array((string)$group));
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $result[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Exception $e) {
            error_log('[AppSettings::getGroup] ' . $e->getMessage());
        }
        return $result;
    }

    /** Retorna todos os pares como array ['setting_key' => 'setting_value'] */
    public static function all(PDO $conn)
    {
        $result = array();
        try {
            $st = $conn->query("SELECT `setting_key`, `setting_value` FROM " . self::TABLE);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $result[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Exception $e) {
            error_log('[AppSettings::all] ' . $e->getMessage());
        }
        return $result;
    }

    /** Retorna vários valores de uma vez como array associativo */
    public static function getMany(PDO $conn, array $keys, array $defaults = array())
    {
        $result = $defaults;
        if (empty($keys)) return $result;
        try {
            $placeholders = implode(',', array_fill(0, count($keys), '?'));
            $st = $conn->prepare("SELECT `setting_key`, `setting_value` FROM " . self::TABLE . " WHERE `setting_key` IN ($placeholders)");
            $st->execute(array_values($keys));
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $result[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Exception $e) {
            error_log('[AppSettings::getMany] ' . $e->getMessage());
        }
        return $result;
    }
}
