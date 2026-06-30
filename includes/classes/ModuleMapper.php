<?php
class ModuleMapper
{
    private array $registry;
    private string $root;

    public function __construct(?string $root = null)
    {
        $real = $root ? realpath($root) : realpath(__DIR__ . '/../..');
        $this->root = rtrim(str_replace('\\', '/', $real ?: ''), '/');
        $registryPath = $this->root . '/includes/config/module_registry.json';
        $content = is_file($registryPath) ? file_get_contents($registryPath) : false;
        $this->registry = ($content !== false ? json_decode($content, true) : null) ?? [];
    }

    // Resolve qual módulo pertence um path relativo. Retorna array com keys:
    // module (string id), label, sensitivity, icon  — ou null se não mapeado
    public function resolve(string $path): ?array
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        $modules = $this->registry['modules'] ?? [];

        // 1. Tenta exact_paths primeiro (mais específico)
        foreach ($modules as $moduleId => $module) {
            $exactPaths = $module['exact_paths'] ?? [];
            foreach ($exactPaths as $ep) {
                if ($path === ltrim($ep, '/')) {
                    return $this->buildResult($moduleId, $module);
                }
            }
        }

        // 2. Tenta prefix (singular) ou prefixes (plural)
        // Ordena módulos por comprimento de prefix desc para matches mais específicos primeiro
        $prefixModules = [];
        foreach ($modules as $moduleId => $module) {
            $prefixes = [];
            if (!empty($module['prefix'])) {
                $prefixes[] = ltrim((string)$module['prefix'], '/');
            }
            foreach ($module['prefixes'] ?? [] as $pfx) {
                $prefixes[] = ltrim((string)$pfx, '/');
            }
            foreach ($prefixes as $pfx) {
                $prefixModules[] = ['id' => $moduleId, 'module' => $module, 'prefix' => $pfx];
            }
        }

        usort($prefixModules, fn($a, $b) => strlen($b['prefix']) - strlen($a['prefix']));

        foreach ($prefixModules as $entry) {
            if (strpos($path, $entry['prefix']) === 0) {
                return $this->buildResult($entry['id'], $entry['module']);
            }
        }

        return null;
    }

    // Agrupa uma lista de paths por módulo. Retorna array keyed by module_id.
    // Cada entry tem: module_id, label, sensitivity, icon, files (array of ['path'=>..., 'status'=>'added|changed|removed'])
    public function groupByModule(array $files): array
    {
        $groups = [];
        $unknown = [];

        foreach ($files as $entry) {
            $path   = is_string($entry) ? $entry : (string)($entry['path'] ?? '');
            $status = is_array($entry) ? (string)($entry['status'] ?? 'changed') : 'changed';
            $extra  = is_array($entry) ? $entry : [];

            $mod = $this->resolve($path);
            if ($mod === null) {
                $unknown[] = array_merge($extra, ['path' => $path, 'status' => $status]);
                continue;
            }

            $id = $mod['module'];
            if (!isset($groups[$id])) {
                $groups[$id] = [
                    'module_id'   => $id,
                    'label'       => $mod['label'],
                    'sensitivity' => $mod['sensitivity'],
                    'icon'        => $mod['icon'],
                    'added'       => 0,
                    'changed'     => 0,
                    'removed'     => 0,
                    'files'       => [],
                ];
            }

            if ($status === 'added')   $groups[$id]['added']++;
            if ($status === 'changed') $groups[$id]['changed']++;
            if ($status === 'removed') $groups[$id]['removed']++;
            $groups[$id]['files'][] = array_merge($extra, ['path' => $path, 'status' => $status]);
        }

        if ($unknown) {
            $groups['_unknown'] = [
                'module_id'   => '_unknown',
                'label'       => 'Sem módulo',
                'sensitivity' => 'low',
                'icon'        => 'help',
                'added'       => count(array_filter($unknown, fn($f) => ($f['status'] ?? '') === 'added')),
                'changed'     => count(array_filter($unknown, fn($f) => ($f['status'] ?? '') === 'changed')),
                'removed'     => count(array_filter($unknown, fn($f) => ($f['status'] ?? '') === 'removed')),
                'files'       => $unknown,
            ];
        }

        // Ordena por priority_order do registry
        $priorityOrder = $this->registry['priority_order'] ?? [];
        uksort($groups, function ($a, $b) use ($priorityOrder) {
            $pa = array_search($a, $priorityOrder, true);
            $pb = array_search($b, $priorityOrder, true);
            $pa = $pa === false ? 999 : $pa;
            $pb = $pb === false ? 999 : $pb;
            return $pa - $pb;
        });

        return $groups;
    }

    public function getModules(): array
    {
        return $this->registry['modules'] ?? [];
    }

    public function getModuleIds(string $sensitivity = ''): array
    {
        $modules = $this->registry['modules'] ?? [];
        if ($sensitivity === '') return array_keys($modules);
        return array_keys(array_filter($modules, fn($m) => ($m['sensitivity'] ?? '') === $sensitivity));
    }

    private function buildResult(string $moduleId, array $module): array
    {
        return [
            'module'      => $moduleId,
            'label'       => $module['label'] ?? $moduleId,
            'sensitivity' => $module['sensitivity'] ?? 'low',
            'icon'        => $module['icon'] ?? 'folder',
        ];
    }
}
