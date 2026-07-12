<?php
declare(strict_types=1);

/**
 * Script utilitário para aplicar migrations SQL versionadas.
 *
 * Uso (Git Bash / terminal do Laragon):
 *   php tools/apply_migrations.php
 *
 * O script aplica TODAS as migrations de database/migrations/ que ainda
 * não constarem na tabela de controle `applied_migrations`.
 *
 * Em ambientes sem tabela de controle, basta comentar as linhas que
 * verificam/inserem no histórico — o script aplicará todas as migrations.
 */

require_once __DIR__ . '/../includes/config/database.php';

$migrationsDir = __DIR__ . '/../database/migrations';

function listMigrations(string $dir): array
{
    if (!is_dir($dir)) {
        throw new RuntimeException("Diretório de migrations não encontrado: {$dir}");
    }

    $files = [];
    foreach (new DirectoryIterator($dir) as $item) {
        if ($item->isFile() && $item->getExtension() === 'sql') {
            $files[] = $item->getFilename();
        }
    }

    sort($files, SORT_NATURAL);
    return $files;
}

function ensureAppliedMigrationsTable(PDO $conn): void
{
    $conn->exec("CREATE TABLE IF NOT EXISTS applied_migrations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        filename VARCHAR(255) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_applied_migration (filename)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

function alreadyApplied(PDO $conn, string $filename): bool
{
    $stmt = $conn->prepare("SELECT COUNT(*) FROM applied_migrations WHERE filename = ?");
    $stmt->execute([$filename]);
    return (int)$stmt->fetchColumn() > 0;
}

function markApplied(PDO $conn, string $filename): void
{
    $stmt = $conn->prepare("INSERT IGNORE INTO applied_migrations (filename) VALUES (?)");
    $stmt->execute([$filename]);
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco de dados.');
    }

    ensureAppliedMigrationsTable($conn);

    $files = listMigrations($migrationsDir);
    $applied = 0;
    $skipped = 0;

    echo "Aplicando migrations em: {$migrationsDir}\n";
    echo str_repeat('-', 60) . "\n";

    foreach ($files as $filename) {
        if (alreadyApplied($conn, $filename)) {
            echo "[IGNORADO] {$filename}\n";
            $skipped++;
            continue;
        }

        $sql = file_get_contents($migrationsDir . '/' . $filename);
        if ($sql === false) {
            throw new RuntimeException("Não foi possível ler: {$filename}");
        }

        $conn->exec($sql);
        markApplied($conn, $filename);
        echo "[APLICADO] {$filename}\n";
        $applied++;
    }

    echo str_repeat('-', 60) . "\n";
    echo "Total: " . count($files) . " | Aplicadas: {$applied} | Ignoradas: {$skipped}\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "ERRO: " . $e->getMessage() . "\n");
    exit(1);
}
