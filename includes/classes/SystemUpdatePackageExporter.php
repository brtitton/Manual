<?php
require_once __DIR__ . '/ProjectArchiveExporter.php';
require_once __DIR__ . '/DatabaseSchemaExporter.php';
require_once __DIR__ . '/SystemManifest.php';
require_once __DIR__ . '/../config/app_version.php';

class SystemUpdatePackageExporter
{
    private string $root;

    public function __construct(?string $root = null)
    {
        $real = $root ? realpath($root) : realpath(__DIR__ . '/../..');
        if (!$real || !is_dir($real)) {
            throw new RuntimeException('Diretório do projeto inválido.');
        }
        $this->root = rtrim(str_replace('\\', '/', $real), '/');
    }

    public function export(): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('A extensão zip do PHP é obrigatória para gerar o pacote oficial de atualização.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $stamp = date('Ymd_His');
        $dir = $this->root . '/includes/exports/update_packages';
        $workDir = $dir . '/work_' . $stamp;
        $this->ensureDir($dir);
        $this->ensureDir($workDir . '/manifest');
        $this->ensureDir($workDir . '/database');
        $this->ensureDir($workDir . '/project');
        $this->ensureDir($workDir . '/docs');

        $project = (new ProjectArchiveExporter($this->root, [
            'backup',
            'includes/backups',
            'includes/exports',
            'includes/logs',
            'node_modules',
            'uploads',
        ]))->export($workDir . '/project');
        $schema = (new DatabaseSchemaExporter(null, $this->root))->export($workDir . '/database');
        $manifestResult = (new SystemManifest(null, $this->root))->generateAndSave('official_update_package');
        $version = app_version_info();

        $systemManifestPath = $workDir . '/manifest/system_manifest.json';
        $systemManifestJson = json_encode($manifestResult['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($systemManifestJson === false || file_put_contents($systemManifestPath, $systemManifestJson . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível gravar o manifesto do sistema no pacote.');
        }

        $packageManifest = [
            'package_type' => 'glpi_official_update_package',
            'package_version' => '1.0',
            'generated_at' => date('Y-m-d H:i:s'),
            'app' => [
                'brand' => $version['brand'],
                'name' => $version['name'],
                'version' => $version['version'],
                'release_channel' => $version['release_channel'],
                'version_label' => $version['version_label'],
                'source_root' => $this->root,
            ],
            'contents' => [
                'project_archive' => 'project/' . basename($project['file']),
                'database_schema' => 'database/' . basename($schema['file']),
                'system_manifest' => 'manifest/system_manifest.json',
                'checksums' => 'docs/checksums.sha256',
                'module_registry' => 'manifest/module_registry.json',
            ],
            'summary' => [
                'project_files' => $project['files'],
                'project_skipped' => $project['skipped'],
                'schema_tables' => $schema['tables'],
                'manifest_files' => $manifestResult['manifest']['summary']['files'] ?? null,
                'manifest_routes' => $manifestResult['manifest']['summary']['routes'] ?? null,
                'manifest_tables' => $manifestResult['manifest']['summary']['tables'] ?? null,
            ],
        ];

        $packageManifestPath = $workDir . '/manifest/package_manifest.json';
        $packageManifestJson = json_encode($packageManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($packageManifestJson === false || file_put_contents($packageManifestPath, $packageManifestJson . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível gravar o manifesto do pacote.');
        }

        // Inclui o module registry no pacote para atualização por módulo
        $moduleRegistrySource = $this->root . '/includes/config/module_registry.json';
        if (is_file($moduleRegistrySource)) {
            $moduleRegistryDest = $workDir . '/manifest/module_registry.json';
            copy($moduleRegistrySource, $moduleRegistryDest);
        }

        $this->writeReadme($workDir . '/docs/README_ATUALIZACAO.txt', $packageManifest);
        $this->writeChecksums($workDir . '/docs/checksums.sha256', $workDir);

        $packageFile = $dir . '/glpi_pacote_oficial_atualizacao_v' . $this->slug((string)$version['version']) . '_' . $stamp . '.zip';
        $this->zipDirectory($workDir, $packageFile);
        $this->removeDirectory($workDir);

        if (!is_file($packageFile) || filesize($packageFile) <= 0) {
            throw new RuntimeException('O pacote oficial de atualização não foi gerado corretamente.');
        }

        return [
            'file' => $packageFile,
            'relative_path' => $this->relativePath($packageFile),
            'filename' => basename($packageFile),
            'size' => filesize($packageFile),
            'size_label' => $this->formatBytes(filesize($packageFile) ?: 0),
            'sha256' => hash_file('sha256', $packageFile) ?: '',
            'generated_at' => date('Y-m-d H:i:s'),
            'project_files' => $project['files'],
            'schema_tables' => $schema['tables'],
            'manifest_files' => $manifestResult['manifest']['summary']['files'] ?? 0,
            'app_version' => $version['version'],
            'app_version_label' => $version['version_label'],
        ];
    }

    private function writeReadme(string $file, array $manifest): void
    {
        $text = [
            ($manifest['app']['name'] ?? APP_NAME) . ' - Pacote Oficial de Atualização',
            '',
            'Versão da aplicação: ' . ($manifest['app']['version_label'] ?? APP_VERSION_LABEL),
            'Gerado em: ' . ($manifest['generated_at'] ?? date('Y-m-d H:i:s')),
            'Tipo: ' . ($manifest['package_type'] ?? ''),
            'Versão do pacote: ' . ($manifest['package_version'] ?? ''),
            '',
            'Conteúdo:',
            '- project/: arquivo compactado do projeto',
            '- database/: estrutura do banco sem dados',
            '- manifest/: manifestos técnicos do sistema e do pacote',
            '- docs/checksums.sha256: hashes para validação de integridade',
            '',
            'Observação: este pacote não contém dados do banco. Ele foi criado para análise e atualização controlada.',
            '',
        ];
        file_put_contents($file, implode(PHP_EOL, $text), LOCK_EX);
    }

    private function writeChecksums(string $file, string $workDir): void
    {
        $lines = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($workDir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($path, strlen(str_replace('\\', '/', $workDir))), '/');
            if ($relative === 'docs/checksums.sha256') {
                continue;
            }
            $lines[] = hash_file('sha256', $path) . '  ' . $relative;
        }
        sort($lines);
        file_put_contents($file, implode(PHP_EOL, $lines) . PHP_EOL, LOCK_EX);
    }

    private function zipDirectory(string $sourceDir, string $targetFile): void
    {
        $zip = new ZipArchive();
        if ($zip->open($targetFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o pacote oficial de atualização.');
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                if (!$item->isFile()) {
                    continue;
                }
                $path = str_replace('\\', '/', $item->getPathname());
                $relative = ltrim(substr($path, strlen(str_replace('\\', '/', $sourceDir))), '/');
                $zip->addFile($path, $relative);
            }
        } finally {
            $zip->close();
        }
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

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        return strpos($path, $this->root . '/') === 0 ? substr($path, strlen($this->root) + 1) : $path;
    }

    private function slug(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_-]+/', '_', $value);
        return trim((string)$value, '_') ?: 'atual';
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
