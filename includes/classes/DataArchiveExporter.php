<?php
/**
 * DataArchiveExporter — exporta os DADOS do projeto (arquivos físicos), preservando estrutura.
 * Complemento dos exports de Projeto (código) e Banco (SQL): aqui ficam anexos, imagens
 * de KB, logos personalizados, etc. Tudo que ficaria órfão numa restauração.
 */
class DataArchiveExporter
{
    private $root;
    private $environment;
    private $dataDirs;

    public function __construct($root, $environmentSlug = null, array $extraDataDirs = array())
    {
        $this->root = rtrim(str_replace('\\', '/', (string)$root), '/');
        $this->environment = trim((string)$environmentSlug);
        $this->dataDirs = array_values(array_unique(array_merge(
            $this->defaultDataDirs(),
            array_map(function ($p) { return trim(str_replace('\\', '/', $p), '/'); }, $extraDataDirs)
        )));
    }

    public function export($dir = null)
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('A extensão zip do PHP é obrigatória para exportar os dados.');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $dir = $dir ?: ($this->root . '/includes/exports/data_archives');
        $this->ensureDir($dir);

        $stamp = date('Ymd_His');
        $envSlug = $this->environmentSlug();
        $base = $dir . '/glpi_data_' . $envSlug . '_' . $stamp;
        $file = $base . '.zip';
        if (is_file($file)) {
            @unlink($file);
        }

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o ZIP de dados em: ' . $file);
        }

        $files = 0;
        $bytes = 0;
        $skipped = 0;
        $perDir = array();

        try {
            foreach ($this->dataDirs as $rel) {
                $abs = $this->root . '/' . $rel;
                $stats = array('files' => 0, 'bytes' => 0, 'exists' => is_dir($abs));
                if (!$stats['exists']) {
                    $perDir[$rel] = $stats;
                    continue;
                }
                // sempre cria o diretório (mesmo vazio) para preservar a estrutura
                $zip->addEmptyDir($rel . '/');

                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($it as $item) {
                    $path = $item->getPathname();
                    $relative = $this->relativePath($path);

                    if ($item->isDir()) {
                        $zip->addEmptyDir(rtrim($relative, '/') . '/');
                        continue;
                    }
                    if (!$item->isFile() || !is_readable($path)) {
                        $skipped++;
                        continue;
                    }
                    if ($this->shouldSkipFile($relative)) {
                        $skipped++;
                        continue;
                    }
                    $zip->addFile($path, $relative);
                    $size = (int)$item->getSize();
                    $files++; $bytes += $size;
                    $stats['files']++; $stats['bytes'] += $size;
                }
                $perDir[$rel] = $stats;
            }

            $manifest = array(
                'generated_at' => date('Y-m-d H:i:s'),
                'environment'  => $envSlug,
                'purpose'      => 'Backup dos diretórios de dados (anexos, KB, logos). Para restauração junto com Projeto + Banco.',
                'data_dirs'    => $perDir,
                'totals'       => array('files' => $files, 'bytes' => $bytes, 'skipped' => $skipped),
            );
            $zip->addEmptyDir('docs/');
            $zip->addFromString('docs/data_manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        } finally {
            $zip->close();
        }

        if (!is_file($file) || filesize($file) <= 0) {
            throw new RuntimeException('O ZIP de dados não foi gerado corretamente.');
        }

        return array(
            'file'          => $file,
            'relative_path' => $this->relativePath($file),
            'filename'      => basename($file),
            'size'          => filesize($file),
            'files'         => $files,
            'source_bytes'  => $bytes,
            'skipped'       => $skipped,
            'environment'   => $envSlug,
            'data_dirs'     => $perDir,
            'generated_at'  => date('Y-m-d H:i:s'),
            'metadata_file' => 'docs/data_manifest.json',
        );
    }

    /** Diretórios padrão de dados — só os que de fato guardam arquivos físicos de conteúdo. */
    private function defaultDataDirs()
    {
        return array(
            'uploads',                // anexos de chamados / KB
            'base_conhecimento',      // PDFs/imagens da Base de Conhecimento (e subpastas)
            'includes/logos',         // logos personalizados (branding)
        );
    }

    /** Mesmo dentro de dirs de dados, ignora ruído (lixo de SO/editor). */
    private function shouldSkipFile($relative)
    {
        $lower = strtolower($relative);
        $base = strtolower(basename($relative));
        if ($base === 'thumbs.db' || $base === '.ds_store' || $base === 'desktop.ini') return true;
        if (substr($base, -4) === '.tmp' || substr($base, -1) === '~') return true;
        return false;
    }

    private function relativePath($abs)
    {
        $abs = str_replace('\\', '/', $abs);
        if (strpos($abs, $this->root) === 0) {
            return ltrim(substr($abs, strlen($this->root)), '/');
        }
        return $abs;
    }

    private function ensureDir($dir)
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório: ' . $dir);
        }
    }

    private function environmentSlug()
    {
        $slug = strtolower(preg_replace('/[^a-z0-9_-]+/i', '-', $this->environment));
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : 'dev';
    }
}
