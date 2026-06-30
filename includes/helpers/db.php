<?php
declare(strict_types=1);

require_once __DIR__ . '/../classes/Database.php';

/**
 * Retorna uma conexão PDO nomeada, reusando instâncias no mesmo request.
 *
 * @param string $name 'auto' | 'glpi' | 'default'
 * @throws InvalidArgumentException|RuntimeException
 */
function app_db_connection(string $name = 'auto'): PDO
{
    static $connections = [];

    if (isset($connections[$name])) {
        return $connections[$name];
    }

    $connection = match ($name) {
        'default', 'auto' => (new Database(Database::CONFIG_DEFAULT))->getConnection(),
        'glpi', 'legacy'  => (new Database(Database::CONFIG_GLPI))->getConnection(),
        default => throw new InvalidArgumentException("Conexão de banco desconhecida: {$name}"),
    };

    $connections[$name] = $connection;
    return $connection;
}
