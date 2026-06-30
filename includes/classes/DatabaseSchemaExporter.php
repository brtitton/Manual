<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app_version.php';
require_once __DIR__ . '/ExpectedDatabaseSchema.php';

class DatabaseSchemaExporter
{
    private PDO $conn;
    private string $root;

    public function __construct(?PDO $conn = null, ?string $root = null)
    {
        if ($conn instanceof PDO) {
            $this->conn = $conn;
        } else {
            $db = new Database();
            $connection = $db->getConnection();
            if (!$connection instanceof PDO) {
                throw new RuntimeException('Não foi possível conectar ao banco de dados.');
            }
            $this->conn = $connection;
        }

        $this->root = $root ? rtrim(str_replace('\\', '/', $root), '/') : str_replace('\\', '/', realpath(__DIR__ . '/../..'));
    }

    public function export(?string $targetDir = null): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $dir = $targetDir ? rtrim(str_replace('\\', '/', $targetDir), '/') : $this->root . '/includes/exports/database_schema';
        $this->ensureDir($dir);

        $database = (string)$this->conn->query('SELECT DATABASE()')->fetchColumn();
        $environment = $this->environmentSlug();
        $file = $dir . '/schema_' . $this->slug($database) . '_' . $environment . '_' . date('Ymd_His') . '.sql';
        $fh = fopen($file, 'wb');
        if (!$fh) {
            throw new RuntimeException('Não foi possível criar o arquivo de estrutura.');
        }

        fwrite($fh, "-- " . APP_NAME . " - Estrutura do banco de dados" . PHP_EOL);
        fwrite($fh, "-- Versão da aplicação: " . APP_VERSION_LABEL . PHP_EOL);
        fwrite($fh, "-- Banco: `{$database}`" . PHP_EOL);
        fwrite($fh, "-- Gerado em: " . date('Y-m-d H:i:s') . PHP_EOL);
        fwrite($fh, "-- Ambiente: " . $environment . PHP_EOL);
        fwrite($fh, "-- Sem dados. Arquivo destinado à análise de atualização." . PHP_EOL . PHP_EOL);
        fwrite($fh, "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";" . PHP_EOL);
        fwrite($fh, "START TRANSACTION;" . PHP_EOL);
        fwrite($fh, "SET time_zone = \"+00:00\";" . PHP_EOL . PHP_EOL);
        fwrite($fh, "/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;" . PHP_EOL);
        fwrite($fh, "/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;" . PHP_EOL);
        fwrite($fh, "/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;" . PHP_EOL);
        fwrite($fh, "/*!40101 SET NAMES utf8mb4 */;" . PHP_EOL . PHP_EOL);
        fwrite($fh, "CREATE DATABASE IF NOT EXISTS `{$database}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;" . PHP_EOL);
        fwrite($fh, "USE `{$database}`;" . PHP_EOL . PHP_EOL);

        $tables = $this->listTables();
        foreach ($tables as $table) {
            $stmt = $this->conn->query("SHOW CREATE TABLE `" . str_replace('`', '``', $table) . "`");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $create = $row['Create Table'] ?? $row['Create View'] ?? '';
            if ($create === '') {
                continue;
            }
            $create = $this->withOfficialCollation($table, $create);

            fwrite($fh, "-- --------------------------------------------------------" . PHP_EOL . PHP_EOL);
            fwrite($fh, "-- Estrutura para tabela `{$table}`" . PHP_EOL . PHP_EOL);
            fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;" . PHP_EOL);
            fwrite($fh, $create . ";" . PHP_EOL . PHP_EOL);
        }

        fwrite($fh, "COMMIT;" . PHP_EOL . PHP_EOL);
        fwrite($fh, "/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;" . PHP_EOL);
        fwrite($fh, "/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;" . PHP_EOL);
        fwrite($fh, "/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;" . PHP_EOL);
        fclose($fh);

        $expectedMissing = (new ExpectedDatabaseSchema($this->root))->missingFromTables($tables);

        return [
            'file' => $file,
            'relative_path' => $this->relativePath($file),
            'filename' => basename($file),
            'database' => $database,
            'environment' => $environment,
            'tables' => count($tables),
            'size' => filesize($file) ?: 0,
            'size_label' => $this->formatBytes(filesize($file) ?: 0),
            'generated_at' => date('Y-m-d H:i:s'),
            'expected_missing_tables' => $expectedMissing,
            'expected_missing_tables_count' => count($expectedMissing),
            'warnings' => array_map(function ($item) {
                return 'Tabela esperada pelo projeto ausente no banco atual: '
                    . (string)($item['table'] ?? '-')
                    . ' | origem: '
                    . (string)($item['source'] ?? 'includes/sql');
            }, $expectedMissing),
        ];
    }

    private function listTables(): array
    {
        $tables = [];
        $stmt = $this->conn->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"');
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
            $tables[] = (string)$row[0];
        }
        sort($tables);
        return $tables;
    }

    private function withOfficialCollation(string $table, string $create): string
    {
        $stmt = $this->conn->prepare('SHOW TABLE STATUS WHERE Name = ?');
        $stmt->execute([$table]);
        $status = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $collation = (string)($status['Collation'] ?? 'utf8mb4_general_ci');
        if ($collation === '') {
            $collation = 'utf8mb4_general_ci';
        }
        $collation = 'utf8mb4_general_ci';

        $create = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', 'CHARACTER SET utf8mb4', $create) ?: $create;
        $create = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE=' . $collation, $create) ?: $create;
        $create = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE ' . $collation, $create) ?: $create;

        if (stripos($create, 'DEFAULT CHARSET=') !== false) {
            return preg_replace(
                '/DEFAULT\s+CHARSET\s*=\s*[A-Za-z0-9_]+(?:\s+COLLATE\s*=?\s*[A-Za-z0-9_]+)?/i',
                'DEFAULT CHARSET=utf8mb4 COLLATE=' . $collation,
                $create
            ) ?: $create;
        }

        return preg_replace('/ENGINE=([A-Za-z0-9_]+)/i', 'ENGINE=$1 DEFAULT CHARSET=utf8mb4 COLLATE=' . $collation, $create) ?: $create;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório: ' . $dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('Diretório sem permissão de escrita: ' . $dir);
        }
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        return strpos($path, $this->root . '/') === 0 ? substr($path, strlen($this->root) + 1) : $path;
    }

    private function slug(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_-]+/', '_', $value);
        return trim((string)$value, '_') ?: 'database';
    }

    private function environmentSlug(): string
    {
        if (class_exists('AppSettings')) {
            try {
                $configured = (string)AppSettings::get($this->conn, 'app_environment', '');
                if (trim($configured) !== '') {
                    return $this->slug($configured);
                }
            } catch (Throwable $e) {
                // fallback abaixo
            }
        }

        if (function_exists('app_environment_name')) {
            return $this->slug((string)app_environment_name());
        }

        return 'ambiente';
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2, ',', '.') . ' KB';
        }
        return $bytes . ' B';
    }
}
