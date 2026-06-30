<?php

class EnvComparator
{
    // Arquivos sensíveis nunca incluídos no patch
    private static $blockedFiles = [
        'database.php', 'database.local.php', '.env',
        'email_config.php', 'n8n_config.php',
    ];

    // Extensões bloqueadas absolutamente
    private static $blockedExts = ['key', 'pem', 'p12', 'pfx', 'cert'];

    // Extensões permitidas por grupo
    public static $groups = [
        'php'      => ['php'],
        'frontend' => ['js', 'css', 'html', 'htm'],
        'config'   => ['json', 'xml', 'ini', 'htaccess', 'env.example'],
        'sql'      => ['sql'],
        'docs'     => ['md', 'txt'],
    ];

    /**
     * Compara dois diretórios recursivamente.
     * $devRoot  = caminho extraído do ZIP dev (em /tmp)
     * $prodRoot = raiz do projeto atual (produção)
     * $groups   = array de grupos a incluir; vazio = todos
     *
     * Retorna array de ['path', 'status', 'dev_*', 'prod_*']
     */
    public static function compare(string $devRoot, string $prodRoot, array $groups = []): array
    {
        $devRoot  = rtrim(realpath($devRoot),  '/\\') . DIRECTORY_SEPARATOR;
        $prodRoot = rtrim(realpath($prodRoot), '/\\') . DIRECTORY_SEPARATOR;

        $allowedExts = self::resolveExtensions($groups);

        $devFiles  = self::scanDir($devRoot,  $devRoot,  $allowedExts);
        $prodFiles = self::scanDir($prodRoot, $prodRoot, $allowedExts);

        $allPaths = array_unique(array_merge(array_keys($devFiles), array_keys($prodFiles)));
        sort($allPaths);

        $result = [];
        foreach ($allPaths as $rel) {
            $inDev  = isset($devFiles[$rel]);
            $inProd = isset($prodFiles[$rel]);

            if ($inDev && $inProd) {
                // Compara no mesmo formato exibido na UI (KB 1 decimal) para evitar
                // falsos "modificado" causados por diferenças de apenas poucos bytes
                $sizeMatch  = self::fmtSize($devFiles[$rel]['size'])  === self::fmtSize($prodFiles[$rel]['size']);
                $linesMatch = $devFiles[$rel]['lines'] === $prodFiles[$rel]['lines'];
                $status = ($sizeMatch && $linesMatch) ? 'igual' : 'modificado';
            } elseif ($inDev) {
                $status = 'novo';
            } else {
                $status = 'apenas_prod';
            }

            $result[] = [
                'path'       => $rel,
                'status'     => $status,
                'dev_size'   => $inDev  ? $devFiles[$rel]['size']  : null,
                'dev_lines'  => $inDev  ? $devFiles[$rel]['lines'] : null,
                'dev_md5'    => $inDev  ? $devFiles[$rel]['md5']   : null,
                'dev_mtime'  => $inDev  ? $devFiles[$rel]['mtime'] : null,
                'prod_size'  => $inProd ? $prodFiles[$rel]['size']  : null,
                'prod_lines' => $inProd ? $prodFiles[$rel]['lines'] : null,
                'prod_md5'   => $inProd ? $prodFiles[$rel]['md5']   : null,
                'prod_mtime' => $inProd ? $prodFiles[$rel]['mtime'] : null,
            ];
        }

        return $result;
    }

    private static function resolveExtensions(array $groups): array
    {
        if (empty($groups)) {
            $all = [];
            foreach (self::$groups as $exts) {
                $all = array_merge($all, $exts);
            }
            return $all;
        }
        $exts = [];
        foreach ($groups as $g) {
            if (isset(self::$groups[$g])) {
                $exts = array_merge($exts, self::$groups[$g]);
            }
        }
        return array_unique($exts);
    }

    private static function scanDir(string $dir, string $root, array $allowedExts): array
    {
        $files = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $file) {
            if (!$file->isFile()) continue;

            $abs = str_replace('\\', '/', $file->getPathname());
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            $rel = ltrim($rel, '/');

            $basename = basename($rel);
            $ext = strtolower(pathinfo($basename, PATHINFO_EXTENSION));

            // Bloquear por extensão
            if (in_array($ext, self::$blockedExts, true)) continue;

            // Bloquear por nome de arquivo
            if (in_array($basename, self::$blockedFiles, true)) continue;

            // Filtrar por extensão permitida
            if (!empty($allowedExts) && !in_array($ext, $allowedExts, true)) continue;

            // Sem path traversal
            if (strpos($rel, '..') !== false) continue;

            $path = $file->getPathname();
            $lines = 0;
            $handle = fopen($path, 'r');
            if ($handle) {
                while (!feof($handle)) {
                    fgets($handle);
                    $lines++;
                }
                fclose($handle);
            }

            $files[$rel] = [
                'size'  => $file->getSize(),
                'lines' => $lines,
                'md5'   => md5_file($path),
                'mtime' => $file->getMTime(),
            ];
        }

        return $files;
    }

    /**
     * Valida e extrai ZIP de forma segura em $destDir.
     * Retorna o subdiretório raiz extraído ou $destDir se não houver pasta raiz única.
     */
    public static function extractZipSafe(string $zipPath, string $destDir): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('php-zip não disponível.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('ZIP inválido ou corrompido.');
        }

        $maxSize = 200 * 1024 * 1024; // 200 MB
        $totalSize = 0;
        $roots = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'];

            // Bloquear path traversal
            if (strpos($name, '..') !== false || strpos($name, "\0") !== false) {
                $zip->close();
                throw new RuntimeException("Entrada suspeita no ZIP: $name");
            }

            $totalSize += $stat['size'];
            if ($totalSize > $maxSize) {
                $zip->close();
                throw new RuntimeException('ZIP excede 200 MB descomprimido.');
            }

            $parts = explode('/', ltrim($name, '/'));
            if (!empty($parts[0])) {
                $roots[$parts[0]] = true;
            }
        }

        if (!is_dir($destDir)) {
            mkdir($destDir, 0700, true);
        }

        $zip->extractTo($destDir);
        $zip->close();

        // Se há uma única pasta raiz, entrar nela
        if (count($roots) === 1) {
            $sub = $destDir . DIRECTORY_SEPARATOR . array_key_first($roots);
            if (is_dir($sub)) {
                return $sub;
            }
        }

        return $destDir;
    }

    /** Formata tamanho igual ao frontend JS (1 decimal KB) — base para comparação de igualdade. */
    private static function fmtSize(int $bytes): string {
        return $bytes >= 1024
            ? number_format($bytes / 1024, 1) . ' KB'
            : $bytes . ' B';
    }
}
