<?php
require_once __DIR__ . '/ExpectedDatabaseSchema.php';

class DatabaseSqlExporter
{
    private $conn;
    private $root;

    public function __construct(PDO $conn, $root)
    {
        $this->conn = $conn;
        $this->root = rtrim((string)$root, '/\\');
    }

    public function export($targetDir = null, $mode = 'full')
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $mode = strtolower(trim((string)$mode));
        if (!in_array($mode, array('full', 'data'), true)) {
            $mode = 'full';
        }

        $database = $this->databaseName();
        if ($database === '') {
            throw new RuntimeException('Não foi possível identificar o banco de dados atual.');
        }

        $dir = $targetDir ? rtrim((string)$targetDir, '/\\') : $this->root . '/includes/exports/database_dumps';
        $this->ensureDir($dir);

        $environment = $this->environmentSlug();
        $modeSuffix = $mode === 'data' ? '_dados' : '';
        $file = $dir . '/dump_' . $this->slug($database) . '_' . $environment . $modeSuffix . '_' . date('Ymd_His') . '.sql';
        $fh = fopen($file, 'wb');
        if (!$fh) {
            throw new RuntimeException('Não foi possível criar o arquivo de exportação.');
        }

        try {
            $this->writeHeader($fh, $database, $mode);
            $tables = $this->writeTables($fh, $database, $mode !== 'data', true);
            $expectedMissing = array();
            if ($mode !== 'data') {
                $expected = new ExpectedDatabaseSchema($this->root);
                $expectedMissing = $expected->missingFromTables($tables);
                $expected->appendMissingTablesSection($fh, $expectedMissing);
            }
            if ($mode !== 'data') {
                $this->writeViews($fh, $database);
                $this->writeTriggers($fh, $database);
            }
            $this->writeFooter($fh);
        } finally {
            fclose($fh);
        }

        return array(
            'file' => $file,
            'relative_path' => $this->relativePath($file),
            'filename' => basename($file),
            'size' => filesize($file),
            'generated_at' => date('Y-m-d H:i:s'),
            'database' => $database,
            'environment' => $environment,
            'mode' => $mode,
            'mode_label' => $mode === 'data' ? 'Somente dados' : 'Estrutura + dados',
            'tables_count' => count($tables ?? array()),
            'expected_missing_tables' => $expectedMissing ?? array(),
            'expected_missing_tables_count' => count($expectedMissing ?? array()),
            'warnings' => $this->exportWarnings($expectedMissing ?? array()),
        );
    }

    private function writeHeader($fh, $database, $mode = 'full')
    {
        $serverVersion = (string)$this->conn->query('SELECT VERSION()')->fetchColumn();
        $schema = $this->schemaInfo($database);
        $charset = 'utf8mb4';
        $collation = 'utf8mb4_general_ci';

        $this->writeln($fh, '-- phpMyAdmin SQL Dump');
        $this->writeln($fh, '-- version GLPI 2026 - Exportador interno');
        $this->writeln($fh, '-- https://www.phpmyadmin.net/');
        $this->writeln($fh, '--');
        $this->writeln($fh, '-- Host: ' . $this->serverHost());
        $this->writeln($fh, '-- Tempo de geração: ' . date('d/m/Y \à\s H:i'));
        $this->writeln($fh, '-- Versão do servidor: ' . $serverVersion);
        $this->writeln($fh, '-- Versão do PHP: ' . PHP_VERSION);
        $this->writeln($fh, '-- Ambiente: ' . $this->environmentSlug());
        $this->writeln($fh, '-- Modo: ' . ($mode === 'data' ? 'Somente dados' : 'Estrutura + dados'));
        $this->writeln($fh, '');
        $this->writeln($fh, 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";');
        $this->writeln($fh, 'START TRANSACTION;');
        $this->writeln($fh, 'SET time_zone = "+00:00";');
        $this->writeln($fh, '');
        $this->writeln($fh, '/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;');
        $this->writeln($fh, '/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;');
        $this->writeln($fh, '/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;');
        $this->writeln($fh, '/*!40101 SET NAMES utf8mb4 */;');
        $this->writeln($fh, 'SET FOREIGN_KEY_CHECKS=0;');
        $this->writeln($fh, '');
        $this->writeln($fh, '--');
        $this->writeln($fh, '-- Banco de dados: `' . $this->escapeIdentifier($database) . '`');
        $this->writeln($fh, '--');
        $this->writeln($fh, 'CREATE DATABASE IF NOT EXISTS `' . $this->escapeIdentifier($database) . '` DEFAULT CHARACTER SET ' . $charset . ' COLLATE ' . $collation . ';');
        $this->writeln($fh, 'USE `' . $this->escapeIdentifier($database) . '`;');
        $this->writeln($fh, '');
    }

    private function writeTables($fh, $database, $includeStructure = true, $includeData = true)
    {
        $tables = $this->objects($database, 'BASE TABLE');
        foreach ($tables as $table) {
            $this->writeln($fh, '-- --------------------------------------------------------');
            $this->writeln($fh, '');

            if ($includeStructure) {
                $this->writeln($fh, '--');
                $this->writeln($fh, '-- Estrutura para tabela `' . $this->escapeIdentifier($table) . '`');
                $this->writeln($fh, '--');
                $this->writeln($fh, '');
                $this->writeln($fh, 'DROP TABLE IF EXISTS `' . $this->escapeIdentifier($table) . '`;');

                $create = $this->showCreate($table, 'table');
                $this->writeln($fh, $create . ';');
                $this->writeln($fh, '');
            }

            if (!$includeData) {
                continue;
            }

            $columns = $this->insertableColumns($database, $table);
            if (empty($columns)) {
                continue;
            }

            $count = (int)$this->conn->query('SELECT COUNT(*) FROM `' . $this->escapeIdentifier($table) . '`')->fetchColumn();
            if ($count <= 0) {
                continue;
            }

            $this->writeln($fh, '--');
            $this->writeln($fh, '-- Despejando dados para a tabela `' . $this->escapeIdentifier($table) . '`');
            $this->writeln($fh, '--');
            $this->writeln($fh, '');

            $this->writeTableData($fh, $table, $columns);
            $this->writeln($fh, '');
        }

        return $tables;
    }

    private function exportWarnings(array $expectedMissing)
    {
        $warnings = array();
        foreach ($expectedMissing as $item) {
            $warnings[] = 'Tabela esperada pelo projeto ausente no banco exportado: '
                . (string)($item['table'] ?? '-')
                . ' | origem: '
                . (string)($item['source'] ?? 'includes/sql');
        }
        return $warnings;
    }

    private function writeViews($fh, $database)
    {
        $views = $this->objects($database, 'VIEW');
        foreach ($views as $view) {
            $this->writeln($fh, '-- --------------------------------------------------------');
            $this->writeln($fh, '');
            $this->writeln($fh, '--');
            $this->writeln($fh, '-- Estrutura para view `' . $this->escapeIdentifier($view) . '`');
            $this->writeln($fh, '--');
            $this->writeln($fh, '');
            $this->writeln($fh, 'DROP VIEW IF EXISTS `' . $this->escapeIdentifier($view) . '`;');
            $this->writeln($fh, $this->showCreate($view, 'view') . ';');
            $this->writeln($fh, '');
        }
    }

    private function writeTriggers($fh, $database)
    {
        $stmt = $this->conn->prepare("
            SELECT TRIGGER_NAME
            FROM INFORMATION_SCHEMA.TRIGGERS
            WHERE TRIGGER_SCHEMA = :schema
            ORDER BY EVENT_OBJECT_TABLE, ACTION_ORDER, TRIGGER_NAME
        ");
        $stmt->execute(array(':schema' => $database));
        $triggers = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($triggers as $trigger) {
            $this->writeln($fh, '-- --------------------------------------------------------');
            $this->writeln($fh, '');
            $this->writeln($fh, '--');
            $this->writeln($fh, '-- Gatilho `' . $this->escapeIdentifier($trigger) . '`');
            $this->writeln($fh, '--');
            $this->writeln($fh, '');
            $this->writeln($fh, 'DROP TRIGGER IF EXISTS `' . $this->escapeIdentifier($trigger) . '`;');

            $row = $this->conn->query('SHOW CREATE TRIGGER `' . $this->escapeIdentifier($trigger) . '`')->fetch(PDO::FETCH_ASSOC);
            if ($row && isset($row['SQL Original Statement'])) {
                $this->writeln($fh, 'DELIMITER ;;');
                $this->writeln($fh, $row['SQL Original Statement'] . ';;');
                $this->writeln($fh, 'DELIMITER ;');
                $this->writeln($fh, '');
            }
        }
    }

    private function writeFooter($fh)
    {
        $this->writeln($fh, 'SET FOREIGN_KEY_CHECKS=1;');
        $this->writeln($fh, 'COMMIT;');
        $this->writeln($fh, '');
        $this->writeln($fh, '/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;');
        $this->writeln($fh, '/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;');
        $this->writeln($fh, '/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;');
    }

    private function writeTableData($fh, $table, array $columns)
    {
        $escapedColumns = array();
        foreach ($columns as $column) {
            $escapedColumns[] = '`' . $this->escapeIdentifier($column) . '`';
        }

        $selectColumns = implode(', ', $escapedColumns);
        $insertPrefix = 'INSERT INTO `' . $this->escapeIdentifier($table) . '` (' . implode(', ', $escapedColumns) . ') VALUES ';

        $stmt = $this->conn->query('SELECT ' . $selectColumns . ' FROM `' . $this->escapeIdentifier($table) . '`');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $values = array();
            foreach ($columns as $column) {
                $values[] = $this->sqlValue(array_key_exists($column, $row) ? $row[$column] : null);
            }
            $this->writeln($fh, $insertPrefix . '(' . implode(', ', $values) . ');');
        }
    }

    private function insertableColumns($database, $table)
    {
        $stmt = $this->conn->prepare("
            SELECT COLUMN_NAME, EXTRA
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = :schema
              AND TABLE_NAME = :table
            ORDER BY ORDINAL_POSITION
        ");
        $stmt->execute(array(':schema' => $database, ':table' => $table));

        $columns = array();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $extra = strtolower((string)$row['EXTRA']);
            if (strpos($extra, 'generated') !== false) {
                continue;
            }
            $columns[] = $row['COLUMN_NAME'];
        }

        return $columns;
    }

    private function objects($database, $type)
    {
        $stmt = $this->conn->prepare("
            SELECT TABLE_NAME
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = :schema
              AND TABLE_TYPE = :type
            ORDER BY TABLE_NAME
        ");
        $stmt->execute(array(':schema' => $database, ':type' => $type));
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function showCreate($name, $kind)
    {
        $sql = strtoupper($kind) === 'VIEW'
            ? 'SHOW CREATE VIEW `' . $this->escapeIdentifier($name) . '`'
            : 'SHOW CREATE TABLE `' . $this->escapeIdentifier($name) . '`';

        $row = $this->conn->query($sql)->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Não foi possível obter estrutura de ' . $name . '.');
        }

        foreach (array('Create Table', 'Create View') as $key) {
            if (isset($row[$key])) {
                return $this->withOfficialCollation((string)$row[$key]);
            }
        }

        $values = array_values($row);
        return $this->withOfficialCollation((string)end($values));
    }

    private function withOfficialCollation($create)
    {
        $create = preg_replace('/\bCHARACTER\s+SET\s+[A-Za-z0-9_]+/i', 'CHARACTER SET utf8mb4', (string)$create) ?: (string)$create;
        $create = preg_replace('/\bCOLLATE\s*=\s*[A-Za-z0-9_]+/i', 'COLLATE=utf8mb4_general_ci', $create) ?: $create;
        $create = preg_replace('/\bCOLLATE\s+([A-Za-z0-9_]+)/i', 'COLLATE utf8mb4_general_ci', $create) ?: $create;

        if (stripos($create, 'DEFAULT CHARSET=') !== false) {
            return preg_replace(
                '/DEFAULT\s+CHARSET\s*=\s*[A-Za-z0-9_]+(?:\s+COLLATE\s*=?\s*[A-Za-z0-9_]+)?/i',
                'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci',
                $create
            ) ?: $create;
        }

        return preg_replace('/ENGINE=([A-Za-z0-9_]+)/i', 'ENGINE=$1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci', $create) ?: $create;
    }

    private function databaseName()
    {
        return (string)$this->conn->query('SELECT DATABASE()')->fetchColumn();
    }

    private function schemaInfo($database)
    {
        $stmt = $this->conn->prepare("
            SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME
            FROM INFORMATION_SCHEMA.SCHEMATA
            WHERE SCHEMA_NAME = :schema
            LIMIT 1
        ");
        $stmt->execute(array(':schema' => $database));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: array(
            'DEFAULT_CHARACTER_SET_NAME' => 'utf8mb4',
            'DEFAULT_COLLATION_NAME' => 'utf8mb4_general_ci',
        );
    }

    private function serverHost()
    {
        $host = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
        $port = isset($_SERVER['SERVER_PORT']) ? $_SERVER['SERVER_PORT'] : '3306';
        return $host . ':' . $port;
    }

    private function environmentSlug()
    {
        // Localhost tem prioridade absoluta — independente do que está configurado no banco
        $host = strtolower((string)(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ($_SERVER['SERVER_NAME'] ?? '')));
        $host = trim(explode(':', $host)[0], '[] ');
        $isLocal = in_array($host, array('localhost', '127.0.0.1', '::1'), true);

        if ($isLocal) {
            return 'local';
        }

        if (class_exists('AppSettings')) {
            try {
                $configured = (string)AppSettings::get($this->conn, 'app_environment', '');
                if (trim($configured) !== '') {
                    return $this->slug($configured);
                }
            } catch (Throwable $e) {
                // fallback para detecção automática abaixo
            }
        }

        if (function_exists('app_environment_name')) {
            return $this->slug((string)app_environment_name());
        }

        if ($host !== '') {
            return $this->slug($host);
        }

        return 'producao';
    }

    private function sqlValue($value)
    {
        if ($value === null) {
            return 'NULL';
        }
        return $this->conn->quote((string)$value);
    }

    private function ensureDir($dir)
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new RuntimeException('Não foi possível criar o diretório: ' . $dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('Diretório sem permissão de escrita: ' . $dir);
        }
    }

    private function relativePath($file)
    {
        $file = str_replace('\\', '/', realpath($file));
        $root = str_replace('\\', '/', realpath($this->root));
        if (strpos($file, $root) === 0) {
            return ltrim(substr($file, strlen($root)), '/');
        }
        return basename($file);
    }

    private function slug($value)
    {
        $value = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string)$value);
        return trim($value, '_') ?: 'database';
    }

    private function escapeIdentifier($value)
    {
        return str_replace('`', '``', (string)$value);
    }

    private function writeln($fh, $line)
    {
        fwrite($fh, $line . PHP_EOL);
    }
}
