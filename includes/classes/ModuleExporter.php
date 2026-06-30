<?php
/**
 * ModuleExporter — exporta módulos com rastreamento de status git
 * Classifica cada arquivo como: new, modified, unchanged
 * Gera ZIP preservando estrutura de diretórios
 */
class ModuleExporter {

    private $projectRoot;
    private $registry;

    /** @var array|null cache de status git */
    private $gitStatusCache = null;

    public function __construct($projectRoot = null) {
        $this->projectRoot = $projectRoot ?: realpath(__DIR__ . '/../../');
        $registryPath = $this->projectRoot . '/includes/config/module_registry.json';
        if (!file_exists($registryPath)) {
            throw new RuntimeException('module_registry.json não encontrado');
        }
        $this->registry = json_decode(file_get_contents($registryPath), true);
        if (!$this->registry || empty($this->registry['modules'])) {
            throw new RuntimeException('module_registry.json inválido');
        }
    }

    // ──────────────────────────────────────────────
    //  STATUS GIT
    // ──────────────────────────────────────────────

    /**
     * Retorna mapa: caminho_relativo => status ('new'|'modified'|'unchanged')
     */
    public function getGitStatus() {
        if ($this->gitStatusCache !== null) {
            return $this->gitStatusCache;
        }

        $status = array();
        $root   = $this->projectRoot;

        // Arquivos rastreados pelo git (existentes em algum commit)
        $tracked = array();
        $output  = array();
        exec('git -C ' . escapeshellarg($root) . ' ls-files 2>&1', $output);
        foreach ($output as $line) {
            $line = trim($line);
            if ($line !== '') {
                $tracked[$line] = true;
            }
        }

        // Arquivos modificados (rastreados mas com diff vs HEAD)
        $modified = array();
        $output   = array();
        exec('git -C ' . escapeshellarg($root) . ' diff --name-only HEAD 2>&1', $output);
        foreach ($output as $line) {
            $line = trim($line);
            if ($line !== '') {
                $modified[$line] = true;
            }
        }
        // Também staged
        $output = array();
        exec('git -C ' . escapeshellarg($root) . ' diff --cached --name-only 2>&1', $output);
        foreach ($output as $line) {
            $line = trim($line);
            if ($line !== '') {
                $modified[$line] = true;
            }
        }

        // Arquivos não rastreados (novos, nunca commitados)
        $untracked = array();
        $output    = array();
        exec('git -C ' . escapeshellarg($root) . ' ls-files --others --exclude-standard 2>&1', $output);
        foreach ($output as $line) {
            $line = trim($line);
            if ($line !== '') {
                $untracked[$line] = true;
            }
        }

        // Montar mapa final para todos os arquivos do projeto
        $allFiles = array_merge(array_keys($tracked), array_keys($untracked));
        foreach ($allFiles as $rel) {
            if (isset($untracked[$rel])) {
                $status[$rel] = 'new';
            } elseif (isset($modified[$rel])) {
                $status[$rel] = 'modified';
            } else {
                $status[$rel] = 'unchanged';
            }
        }

        $this->gitStatusCache = $status;
        return $status;
    }

    // ──────────────────────────────────────────────
    //  LISTAGEM DE ARQUIVOS POR MÓDULO
    // ──────────────────────────────────────────────

    /**
     * Retorna lista de caminhos relativos que pertencem ao módulo
     */
    public function getModuleFiles($moduleKey) {
        if (!isset($this->registry['modules'][$moduleKey])) {
            return array();
        }
        $def   = $this->registry['modules'][$moduleKey];
        $files = array();

        // exact_paths
        if (!empty($def['exact_paths'])) {
            foreach ($def['exact_paths'] as $p) {
                $abs = $this->projectRoot . '/' . $p;
                if (file_exists($abs)) {
                    $files[] = $p;
                }
            }
        }

        // prefix (único)
        if (!empty($def['prefix'])) {
            $dir = $this->projectRoot . '/' . rtrim($def['prefix'], '/');
            if (is_dir($dir)) {
                foreach ($this->scanDirRecursive($dir) as $abs) {
                    $files[] = $this->relativePath($abs);
                }
            }
        }

        // prefixes (lista)
        if (!empty($def['prefixes'])) {
            foreach ($def['prefixes'] as $prefix) {
                $dir = $this->projectRoot . '/' . rtrim($prefix, '/');
                if (is_dir($dir)) {
                    foreach ($this->scanDirRecursive($dir) as $abs) {
                        $files[] = $this->relativePath($abs);
                    }
                }
            }
        }

        return array_values(array_unique($files));
    }

    // ──────────────────────────────────────────────
    //  STATUS POR MÓDULO
    // ──────────────────────────────────────────────

    /**
     * Retorna array completo de status de todos os módulos
     */
    public function getModulesStatus() {
        $gitStatus = $this->getGitStatus();
        $result    = array();

        $order = isset($this->registry['priority_order']) ? $this->registry['priority_order'] : array_keys($this->registry['modules']);

        foreach ($order as $key) {
            if (!isset($this->registry['modules'][$key])) continue;
            $def   = $this->registry['modules'][$key];
            $files = $this->getModuleFiles($key);

            $fileDetails = array();
            $countNew      = 0;
            $countModified = 0;
            $countUnchanged = 0;

            foreach ($files as $rel) {
                // Normaliza separadores
                $relNorm = str_replace('\\', '/', $rel);
                $fileStatus = isset($gitStatus[$relNorm]) ? $gitStatus[$relNorm] : 'new';

                $fileDetails[] = array(
                    'path'   => $relNorm,
                    'status' => $fileStatus,
                    'size'   => file_exists($this->projectRoot . '/' . $relNorm)
                                 ? filesize($this->projectRoot . '/' . $relNorm)
                                 : 0,
                );

                if ($fileStatus === 'new')       $countNew++;
                elseif ($fileStatus === 'modified') $countModified++;
                else                               $countUnchanged++;
            }

            // Ordenar: new primeiro, depois modified, depois unchanged
            usort($fileDetails, function($a, $b) {
                $order = array('new' => 0, 'modified' => 1, 'unchanged' => 2);
                return $order[$a['status']] - $order[$b['status']];
            });

            $hasChanges = ($countNew > 0 || $countModified > 0);

            $result[$key] = array(
                'key'         => $key,
                'label'       => $def['label'],
                'description' => $def['description'],
                'sensitivity' => $def['sensitivity'],
                'icon'        => isset($def['icon']) ? $def['icon'] : 'folder',
                'files'       => $fileDetails,
                'total'       => count($files),
                'new'         => $countNew,
                'modified'    => $countModified,
                'unchanged'   => $countUnchanged,
                'has_changes' => $hasChanges,
            );
        }

        return $result;
    }

    // ──────────────────────────────────────────────
    //  EXPORTAÇÃO ZIP
    // ──────────────────────────────────────────────

    /**
     * Gera ZIP com os arquivos dos módulos selecionados
     * Preserva estrutura de diretórios completa
     *
     * @param array  $moduleKeys   lista de chaves de módulo
     * @param string $filter       'all'|'changed' (só new+modified)
     * @return string              caminho absoluto do ZIP gerado
     */
    public function exportModules($moduleKeys, $filter = 'all') {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Extensão ZipArchive não disponível no PHP');
        }

        $gitStatus = $this->getGitStatus();
        $zipName   = 'modulos_' . implode('-', $moduleKeys) . '_' . date('Ymd_His') . '.zip';
        $tmpDir    = sys_get_temp_dir();
        $zipPath   = $tmpDir . DIRECTORY_SEPARATOR . $zipName;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o ZIP em ' . $zipPath);
        }

        $addedFiles = 0;

        foreach ($moduleKeys as $key) {
            $files = $this->getModuleFiles($key);
            foreach ($files as $rel) {
                $relNorm = str_replace('\\', '/', $rel);
                $abs     = $this->projectRoot . '/' . $relNorm;

                if (!file_exists($abs) || is_dir($abs)) continue;

                // Filtro changed-only
                if ($filter === 'changed') {
                    $fileStatus = isset($gitStatus[$relNorm]) ? $gitStatus[$relNorm] : 'new';
                    if ($fileStatus === 'unchanged') continue;
                }

                // Adiciona ao ZIP com o caminho relativo completo (preserva estrutura)
                $zip->addFile($abs, $relNorm);
                $addedFiles++;
            }
        }

        // Adiciona manifesto de exportação
        $manifest = $this->buildManifest($moduleKeys, $filter, $addedFiles);
        $zip->addFromString('_EXPORTACAO/manifesto.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $zip->addFromString('_EXPORTACAO/README.txt', $this->buildReadme($manifest));

        $zip->close();

        if ($addedFiles === 0) {
            unlink($zipPath);
            throw new RuntimeException('Nenhum arquivo encontrado para exportar com os filtros selecionados');
        }

        return $zipPath;
    }

    // ──────────────────────────────────────────────
    //  AUXILIARES
    // ──────────────────────────────────────────────

    private function buildManifest($moduleKeys, $filter, $addedFiles) {
        $gitStatus = $this->getGitStatus();
        $modules   = array();

        foreach ($moduleKeys as $key) {
            if (!isset($this->registry['modules'][$key])) continue;
            $def   = $this->registry['modules'][$key];
            $files = $this->getModuleFiles($key);
            $exported = array();

            foreach ($files as $rel) {
                $relNorm    = str_replace('\\', '/', $rel);
                $fileStatus = isset($gitStatus[$relNorm]) ? $gitStatus[$relNorm] : 'new';
                if ($filter === 'changed' && $fileStatus === 'unchanged') continue;
                $exported[] = array('path' => $relNorm, 'status' => $fileStatus);
            }

            $modules[$key] = array(
                'label'       => $def['label'],
                'sensitivity' => $def['sensitivity'],
                'files'       => $exported,
            );
        }

        return array(
            'exported_at'   => date('Y-m-d H:i:s'),
            'filter'        => $filter,
            'total_files'   => $addedFiles,
            'modules'       => $modules,
        );
    }

    private function buildReadme($manifest) {
        $lines = array();
        $lines[] = '=== EXPORTAÇÃO DE MÓDULOS GLPI ===';
        $lines[] = 'Data: ' . $manifest['exported_at'];
        $lines[] = 'Filtro: ' . ($manifest['filter'] === 'changed' ? 'Apenas alterados/novos' : 'Todos os arquivos');
        $lines[] = 'Total de arquivos: ' . $manifest['total_files'];
        $lines[] = '';
        $lines[] = 'COMO USAR:';
        $lines[] = '  Extraia o ZIP e copie os arquivos para o servidor de destino';
        $lines[] = '  mantendo a estrutura de diretórios exatamente como está.';
        $lines[] = '';
        $lines[] = 'MÓDULOS INCLUÍDOS:';
        foreach ($manifest['modules'] as $key => $m) {
            $lines[] = '  [' . strtoupper($key) . '] ' . $m['label'] . ' (' . count($m['files']) . ' arquivos)';
            foreach ($m['files'] as $f) {
                $tag = $f['status'] === 'new' ? '[NOVO]' : ($f['status'] === 'modified' ? '[MODIFICADO]' : '');
                $lines[] = '    ' . ($tag ? $tag . ' ' : '') . $f['path'];
            }
        }
        return implode("\n", $lines);
    }

    private function scanDirRecursive($dir) {
        $result = array();
        if (!is_dir($dir)) return $result;
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $result = array_merge($result, $this->scanDirRecursive($path));
            } else {
                $result[] = $path;
            }
        }
        return $result;
    }

    private function relativePath($abs) {
        $root = rtrim($this->projectRoot, '/\\') . DIRECTORY_SEPARATOR;
        $rel  = str_replace($root, '', $abs);
        return str_replace('\\', '/', $rel);
    }
}
