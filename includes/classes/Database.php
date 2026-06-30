<?php
declare(strict_types=1);

/**
 * Conexão PDO nomeada para múltiplos bancos de dados.
 *
 * Suporta:
 * - Banco principal da aplicação AUTO (cohab_auto)
 * - Banco legado/externo GLPI (cohab_chamados)
 *
 * Uso:
 *   $connAuto  = (new Database())->getConnection();
 *   $connGlpi  = (new Database(Database::CONFIG_GLPI))->getConnection();
 *
 * Ou via helper:
 *   $connAuto  = app_db_connection('auto');
 *   $connGlpi  = app_db_connection('glpi');
 */
class Database
{
    public const CONFIG_DEFAULT = [
        'host'    => 'localhost',
        'db'      => 'cohab_auto',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
        'env_prefix' => 'AUTO',
    ];

    public const CONFIG_GLPI = [
        'host'    => 'localhost',
        'db'      => 'cohab_chamados',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
        'env_prefix' => 'GLPI',
    ];

    private string $host;
    private string $dbName;
    private string $user;
    private string $pass;
    private string $charset;
    private ?string $timezone;
    private ?string $envPrefix;
    private ?PDO $conn = null;

    public function __construct(array $config = self::CONFIG_DEFAULT)
    {
        $prefix = $config['env_prefix'] ?? '';

        $this->host     = $this->readConfig($prefix, 'DB_HOST',     $config['host']     ?? self::CONFIG_DEFAULT['host']);
        $this->dbName   = $this->readConfig($prefix, 'DB_NAME',     $config['db']       ?? self::CONFIG_DEFAULT['db']);
        $this->user     = $this->readConfig($prefix, 'DB_USER',     $config['user']     ?? self::CONFIG_DEFAULT['user']);
        $this->charset  = $this->readConfig($prefix, 'DB_CHARSET',  $config['charset']  ?? self::CONFIG_DEFAULT['charset']);
        $this->timezone = $this->readConfig($prefix, 'DB_TIMEZONE', '-03:00');
        $this->envPrefix = $prefix;

        // Senha: prioriza variável de ambiente, depois config explícita.
        $envPass = $this->readRawEnv("{$prefix}_DB_PASS", null);
        $this->pass = ($envPass !== null && $envPass !== false)
            ? (string)$envPass
            : ($config['pass'] ?? self::CONFIG_DEFAULT['pass']);

        if ($this->pass === '' && !app_environment_is_local()) {
            error_log("{$prefix}_DB_PASS não configurado para ambiente de produção.");
            throw new RuntimeException('Credencial do banco de dados não configurada para produção.');
        }
    }

    public function getConnection(): PDO
    {
        if ($this->conn !== null) {
            return $this->conn;
        }

        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                $this->host,
                $this->dbName,
                $this->charset
            );

            $safeTz = preg_replace('/[^A-Za-z0-9\/._+:\-]/', '', (string)$this->timezone) ?: '-03:00';

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_general_ci; SET time_zone = '{$safeTz}'",
            ];

            $this->conn = new PDO($dsn, $this->user, $this->pass, $options);

            // Profiling de queries — ativo apenas quando flag criada pelo admin
            $perfFlag = __DIR__ . '/../config/.perf_deep_profiling';
            if (is_file($perfFlag)) {
                if (!class_exists('PerfPDOStatement')) {
                    @require_once __DIR__ . '/ProfiledPDO.php';
                }
                if (class_exists('PerfPDOStatement')) {
                    $this->conn->setAttribute(PDO::ATTR_STATEMENT_CLASS, ['PerfPDOStatement', []]);
                }
            }
        } catch (PDOException $e) {
            error_log("Erro de conexão [{$this->envPrefix}]: " . $e->getMessage());
            throw new RuntimeException('Falha ao conectar ao banco de dados.');
        }

        return $this->conn;
    }

    /**
     * Retorna configuração resolvida: config explícita < variável de ambiente < database.local.php
     */
    private function readConfig(string $prefix, string $suffix, string $default): string
    {
        $key = $prefix !== '' ? "{$prefix}_{$suffix}" : $suffix;
        $value = $this->readRawEnv($key, null);

        if ($value !== null && $value !== false && (string)$value !== '') {
            return (string)$value;
        }

        return $default;
    }

    /**
     * Lê variável de ambiente do sistema ou do database.local.php.
     */
    private function readRawEnv(string $key, $default)
    {
        $value = getenv($key);
        if ($value === false && function_exists('apache_getenv')) {
            $apacheValue = @apache_getenv($key);
            if ($apacheValue !== false) {
                $value = $apacheValue;
            }
        }
        if ($value === false && isset($_SERVER[$key])) {
            $value = $_SERVER[$key];
        }
        if ($value === false && isset($_SERVER['REDIRECT_' . $key])) {
            $value = $_SERVER['REDIRECT_' . $key];
        }
        if ($value === false && isset($_ENV[$key])) {
            $value = $_ENV[$key];
        }
        if ($value === false) {
            $local = $this->readLocalConfig();
            if (isset($local[$key])) {
                $value = $local[$key];
            }
        }

        return $value === false ? $default : $value;
    }

    private function readLocalConfig(): array
    {
        $path = __DIR__ . '/../config/database.local.php';
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $config = @include $path;
        return is_array($config) ? $config : [];
    }
}
