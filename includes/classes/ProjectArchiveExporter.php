<?php

class ProjectArchiveExporter
{
    private $root;
    private $extraExcludedPrefixes = array();
    private $environmentSlug = null;
    private $includeDataDirs = false;

    public function __construct($root, array $extraExcludedPrefixes = array(), $environmentSlug = null, $includeDataDirs = false)
    {
        $real = realpath((string)$root);
        if (!$real || !is_dir($real)) {
            throw new RuntimeException('Diretório do projeto inválido.');
        }
        $this->root = rtrim($real, '/\\');
        $this->extraExcludedPrefixes = array_map(function ($prefix) {
            return rtrim(str_replace('\\', '/', trim((string)$prefix, '/')), '/') . '/';
        }, $extraExcludedPrefixes);
        $this->environmentSlug = trim((string)$environmentSlug) !== '' ? $this->slug($environmentSlug) : null;
        // Quando true ("projeto completo"), inclui as pastas de dados de usuário
        // (uploads/, imagens da KB) que normalmente ficam fora do pacote de código.
        $this->includeDataDirs = (bool)$includeDataDirs;
    }

    public function export($targetDir = null)
    {
        if (!class_exists('ZipArchive') && !class_exists('PharData')) {
            throw new RuntimeException('Nenhum compactador disponível. Habilite php-zip ou PharData no servidor.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $dir = $targetDir ? rtrim((string)$targetDir, '/\\') : $this->root . '/includes/exports/project_archives';
        $this->ensureDir($dir);

        if (class_exists('ZipArchive')) {
            return $this->exportZip($dir);
        }

        return $this->exportTarGz($dir);
    }

    private function exportZip($dir)
    {
        $environment = $this->environmentSlug();
        $file = $dir . '/auto_project_' . $environment . '_' . date('Ymd_His') . '.zip';
        $zip = new ZipArchive();
        $opened = $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) {
            throw new RuntimeException('Não foi possível criar o arquivo ZIP do projeto.');
        }

        $files = 0;
        $bytes = 0;
        $skipped = 0;
        $permissions = array();

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                $path = $item->getPathname();
                $relative = $this->relativePath($path);

                if ($this->shouldSkip($relative, $path)) {
                    $skipped++;
                    continue;
                }

                if ($item->isDir()) {
                    $zip->addEmptyDir($relative);
                    $permissions[] = $this->entryInfo($path, $relative, 'dir', true);
                    $this->applyZipPermissions($zip, $relative, $path, true);
                    continue;
                }

                if (!$item->isFile() || !is_readable($path)) {
                    $skipped++;
                    continue;
                }

                if ($zip->addFile($path, $relative)) {
                    $permissions[] = $this->entryInfo($path, $relative, 'file', false);
                    $this->applyZipPermissions($zip, $relative, $path, false);
                    $files++;
                    $bytes += (int)$item->getSize();
                } else {
                    $skipped++;
                }
            }

            foreach ($this->defaultPreservedEmptyDirs() as $relativeDir) {
                $relativeDir = rtrim($relativeDir, '/') . '/';
                $zip->addEmptyDir($relativeDir);
                $permissions[] = $this->virtualDirInfo($relativeDir);
                $this->applyZipMode($zip, $relativeDir, 16893);
            }

            $metadata = $this->buildStructureMetadata($permissions, $skipped, 'zip');
            $zip->addEmptyDir('docs/');
            $zip->addFromString('docs/project_structure_permissions.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        } finally {
            $zip->close();
        }

        if (!is_file($file) || filesize($file) <= 0) {
            throw new RuntimeException('O arquivo ZIP não foi gerado corretamente.');
        }

        return array(
            'file' => $file,
            'relative_path' => $this->relativePath($file),
            'filename' => basename($file),
            'size' => filesize($file),
            'files' => $files,
            'source_bytes' => $bytes,
            'skipped' => $skipped,
            'generated_at' => date('Y-m-d H:i:s'),
            'format' => 'zip',
            'environment' => $environment,
            'excluded_paths' => $this->mergedExcludedPaths(),
            'preserved_empty_dirs' => $this->defaultPreservedEmptyDirs(),
            'metadata_file' => 'docs/project_structure_permissions.json',
        );
    }

    private function exportTarGz($dir)
    {
        $environment = $this->environmentSlug();
        $base = $dir . '/auto_project_' . $environment . '_' . date('Ymd_His');
        $tarFile = $base . '.tar';
        $gzFile = $base . '.tar.gz';

        if (is_file($tarFile)) {
            @unlink($tarFile);
        }
        if (is_file($gzFile)) {
            @unlink($gzFile);
        }

        $tar = new PharData($tarFile);
        $files = 0;
        $bytes = 0;
        $skipped = 0;
        $permissions = array();

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();
            $relative = $this->relativePath($path);

            if ($this->shouldSkip($relative, $path)) {
                $skipped++;
                continue;
            }

            if ($item->isDir()) {
                $tar->addEmptyDir($relative);
                $permissions[] = $this->entryInfo($path, $relative, 'dir', true);
                continue;
            }

            if (!$item->isFile() || !is_readable($path)) {
                $skipped++;
                continue;
            }

            $tar->addFile($path, $relative);
            $permissions[] = $this->entryInfo($path, $relative, 'file', false);
            $files++;
            $bytes += (int)$item->getSize();
        }

        foreach ($this->defaultPreservedEmptyDirs() as $relativeDir) {
            $relativeDir = rtrim($relativeDir, '/') . '/';
            $tar->addEmptyDir($relativeDir);
            $permissions[] = $this->virtualDirInfo($relativeDir);
        }

        $metadata = $this->buildStructureMetadata($permissions, $skipped, 'tar.gz');
        $tar->addEmptyDir('docs');
        $tar->addFromString('docs/project_structure_permissions.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);

        $tar->compress(Phar::GZ);
        unset($tar);
        @unlink($tarFile);

        if (!is_file($gzFile) || filesize($gzFile) <= 0) {
            throw new RuntimeException('O arquivo TAR.GZ não foi gerado corretamente.');
        }

        return array(
            'file' => $gzFile,
            'relative_path' => $this->relativePath($gzFile),
            'filename' => basename($gzFile),
            'size' => filesize($gzFile),
            'files' => $files,
            'source_bytes' => $bytes,
            'skipped' => $skipped,
            'generated_at' => date('Y-m-d H:i:s'),
            'format' => 'tar.gz',
            'environment' => $environment,
            'excluded_paths' => $this->mergedExcludedPaths(),
            'preserved_empty_dirs' => $this->defaultPreservedEmptyDirs(),
            'metadata_file' => 'docs/project_structure_permissions.json',
        );
    }

    private function defaultExcludedPaths()
    {
        $paths = array(
            '.git/',
            '.github/',
            '.gitlab/',
            '.svn/',
            '.hg/',
            '.claude/',
            'claude/',
            '.codex/',
            'codex/',
            'backups/',
            'backup/',
            'database/backups/',
            'includes/quarantine/',
            'includes/exports/',
            'includes/logs/',
            'includes/backups/',
            'logs/',
            'temp/',
            'tmp/',
            'backup/scheduled/',
            'relatorios/',
            'reports/',
            'report/',
            'includes/relatorios/',
            'includes/reports/',
            'includes/exports/scheduled_reports/',
            'node_modules/',
        );

        // Dados de usuário/conteúdo (NÃO são código). Ficam de fora no export
        // normal; no modo "projeto completo" ($includeDataDirs) são incluídos.
        if (!$this->includeDataDirs) {
            $paths[] = 'uploads/';                   // anexos de chamados/KB
            $paths[] = 'base_conhecimento/imagens/'; // imagens/PDFs da Base de Conhecimento
        }

        return $paths;
    }

    /** Lista efetiva de exclusões (padrão + extras do construtor), para o manifesto. */
    private function mergedExcludedPaths()
    {
        return array_values(array_unique(array_merge(
            $this->defaultExcludedPaths(),
            $this->extraExcludedPrefixes
        )));
    }

    private function environmentSlug()
    {
        // Localhost tem prioridade absoluta — independente do AppSettings/construtor.
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        $host = trim(explode(':', $host)[0], '[] ');
        if (in_array($host, array('localhost', '127.0.0.1', '::1'), true)) {
            return 'local';
        }

        if ($this->environmentSlug !== null) {
            return $this->environmentSlug;
        }

        if (function_exists('app_environment_name')) {
            return $this->slug((string)app_environment_name());
        }

        return $host !== '' ? $this->slug($host) : 'producao';
    }

    private function slug($value)
    {
        $value = strtolower(trim((string)$value));
        $value = preg_replace('/[^a-z0-9]+/i', '_', $value) ?: '';
        $value = trim($value, '_');

        return $value !== '' ? $value : 'ambiente';
    }

    private function defaultPreservedEmptyDirs()
    {
        return array(
            'includes/exports/',
            'includes/exports/database_dumps/',
            'includes/exports/database_schema/',
            'includes/exports/project_archives/',
            'includes/exports/update_packages/',
            'includes/exports/version_manifest/',
            'includes/exports/system_updates/',
            'includes/exports/scheduled_reports/',
            'includes/logs/',
            'backup/',
            'backup/scheduled/',
            'uploads/',
            'uploads/chamados/',
            'uploads/usuarios/',
        );
    }

    private function buildStructureMetadata($entries, $skipped, $format)
    {
        usort($entries, function ($a, $b) {
            return strcmp($a['path'], $b['path']);
        });

        return array(
            'generated_at' => date('Y-m-d H:i:s'),
            'format' => $format,
            'source_root' => $this->root,
            'purpose' => 'Estrutura de diretórios e permissões para restauração/atualização controlada.',
            'excluded_paths' => $this->mergedExcludedPaths(),
            'preserved_empty_dirs' => $this->defaultPreservedEmptyDirs(),
            'skipped_entries' => $skipped,
            'entries' => $entries,
        );
    }

    private function entryInfo($path, $relative, $type, $preservedEmpty)
    {
        $perms = @fileperms($path);
        return array(
            'path' => str_replace('\\', '/', rtrim((string)$relative, '/')),
            'type' => $type,
            'mode' => $perms === false ? null : substr(sprintf('%o', $perms), -4),
            'readable' => is_readable($path),
            'writable' => is_writable($path),
            'preserved_empty_dir' => (bool)$preservedEmpty,
            'size' => is_file($path) ? (filesize($path) ?: 0) : 0,
        );
    }

    private function virtualDirInfo($relative)
    {
        $path = $this->root . '/' . trim(str_replace('\\', '/', (string)$relative), '/');
        if (is_dir($path)) {
            return $this->entryInfo($path, $relative, 'dir', true);
        }

        return array(
            'path' => rtrim(str_replace('\\', '/', (string)$relative), '/'),
            'type' => 'dir',
            'mode' => '0775',
            'readable' => false,
            'writable' => false,
            'preserved_empty_dir' => true,
            'size' => 0,
        );
    }

    private function applyZipPermissions($zip, $relative, $path, $isDir)
    {
        $perms = @fileperms($path);
        if ($perms === false) {
            return;
        }
        $this->applyZipMode($zip, $relative, $perms);
    }

    private function applyZipMode($zip, $relative, $mode)
    {
        if (!method_exists($zip, 'setExternalAttributesName')) {
            return;
        }
        $zip->setExternalAttributesName($relative, ZipArchive::OPSYS_UNIX, ((int)$mode) << 16);
    }

    private function shouldSkip($relative, $path)
    {
        $relative = str_replace('\\', '/', ltrim((string)$relative, '/'));
        $path = str_replace('\\', '/', (string)$path);

        $excludedPrefixes = $this->defaultExcludedPaths();
        $excludedPrefixes = array_merge($excludedPrefixes, $this->extraExcludedPrefixes);

        foreach ($excludedPrefixes as $prefix) {
            if (strpos($relative . '/', $prefix) === 0) {
                return true;
            }
        }

        if ($relative === 'docs/project_structure_permissions.json') {
            return true;
        }

        if (preg_match('#(^|/)(Thumbs\.db|desktop\.ini)$#i', $relative)) {
            return true;
        }

        if (preg_match('#(^|/)\.(git|svn|hg|claude)(/|$)#i', $relative)) {
            return true;
        }

        if (preg_match('#(^|/)\.?codex([^/]*)?(/|$)#i', $relative)) {
            return true;
        }

        if (preg_match('#(^|/)(backup|backups|logs?|temp|tmp|relatorios|reports?)(/|$)#i', $relative)) {
            return true;
        }

        if (preg_match('#(^|/).*\.(bak|backup|old|tmp|log)$#i', $relative)) {
            return true;
        }

        return false;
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

    private function relativePath($path)
    {
        $path = str_replace('\\', '/', (string)$path);
        $root = str_replace('\\', '/', $this->root);

        if (strpos($path, $root) === 0) {
            return ltrim(substr($path, strlen($root)), '/');
        }

        return basename($path);
    }
}
