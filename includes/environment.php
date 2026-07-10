<?php

/**
 * Lê uma variável de ambiente do sistema (getenv, $_SERVER, $_ENV).
 * Opcionalmente busca fallback no database.local.php (não versionado).
 */
function app_env($key, $default = null) {
    $value = getenv($key);
    if ($value === false && isset($_SERVER[$key])) {
        $value = $_SERVER[$key];
    }
    if ($value === false && isset($_ENV[$key])) {
        $value = $_ENV[$key];
    }

    // Fallback não-versionado: database.local.php pode conter qualquer chave
    if ($value === false) {
        $local = app_environment_read_local_config();
        if (isset($local[$key]) && (string)$local[$key] !== '') {
            $value = $local[$key];
        }
    }

    return $value === false ? $default : (string)$value;
}

function app_environment_read_local_config(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $path = __DIR__ . '/config/database.local.php';
    if (!is_file($path) || !is_readable($path)) {
        $cache = [];
        return $cache;
    }

    $config = @include $path;
    $cache  = is_array($config) ? $config : [];
    return $cache;
}

function app_environment_request_is_local(): bool {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $host = trim(explode(':', $host)[0], '[] ');

    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function app_environment_value(): string {
    // Lê apenas variáveis de ambiente do sistema — GLPI_ENV do database.local.php
    // é ignorado para não sobrescrever a detecção por hostname/senha.
    $env = getenv('GLPI_ENV');
    if ($env === false && isset($_SERVER['GLPI_ENV'])) $env = $_SERVER['GLPI_ENV'];
    if ($env === false && isset($_ENV['GLPI_ENV']))    $env = $_ENV['GLPI_ENV'];

    return strtolower(trim((string)($env === false ? '' : $env)));
}

function app_environment_database_password_from_env(): bool {
    // 1. Variáveis de ambiente do sistema
    foreach (['GLPI_DB_PASS'] as $key) {
        $value = getenv($key);
        if ($value === false && isset($_SERVER[$key])) $value = $_SERVER[$key];
        if ($value === false && isset($_ENV[$key]))    $value = $_ENV[$key];
        if ($value !== false && (string)$value !== '') return true;
    }

    // 2. database.local.php — senha não-vazia indica ambiente de produção
    $local = app_environment_read_local_config();
    if (isset($local['GLPI_DB_PASS']) && (string)$local['GLPI_DB_PASS'] !== '') {
        return true;
    }

    return false;
}

function app_environment_database_password_is_empty(): bool {
    if (app_environment_database_password_from_env()) {
        return false;
    }

    $configPath = __DIR__ . '/config/database.php';
    if (!is_file($configPath) || !is_readable($configPath)) {
        return false;
    }

    $source = @file_get_contents($configPath);
    if (!is_string($source) || $source === '') {
        return false;
    }

    if (!preg_match('/^\s*private\s+\$password\s*=\s*([\'"])(.*?)\1\s*;/m', $source, $match)) {
        return false;
    }

    return trim((string)($match[2] ?? '')) === '';
}

function app_environment_is_local(): bool {
    // Marcação explícita via variável de ambiente do sistema tem prioridade máxima
    $env = app_environment_value();
    if (in_array($env, ['prod', 'producao', 'production'], true)) {
        return false;
    }
    if (in_array($env, ['local', 'dev', 'desenvolvimento', 'development'], true)) {
        return true;
    }

    // Hostname localhost → sempre local, independente de qualquer config de arquivo
    if (app_environment_request_is_local()) {
        return true;
    }

    // Fora do localhost: senha definida no local config ou env var → produção
    if (app_environment_database_password_from_env()) {
        return false;
    }

    // Fora do localhost sem nenhum indicador → produção (padrão seguro)
    return false;
}

function app_environment_body_class(string $extraClasses = ''): string {
    $classes   = preg_split('/\s+/', trim($extraClasses), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $classes[] = app_environment_is_local() ? 'env-local' : 'env-production';

    return implode(' ', array_unique($classes));
}

/**
 * Base web do app (ex.: "/auto" localmente, "" se instalado na raiz).
 * Derivada de DOCUMENT_ROOT — funciona em qualquer subpasta (local/produção)
 * e NUNCA aponta para outra instalação (ex.: /glpi).
 */
function app_base_path(): string {
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $appRoot = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
    $docRoot = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $base = ($docRoot !== '' && strpos($appRoot, $docRoot) === 0)
        ? rtrim(substr($appRoot, strlen($docRoot)), '/')
        : '';

    return $base;
}

function app_environment_name(): string {
    // Retorna nome curto do ambiente para uso em exportações, logs, etc
    $env = app_environment_value();

    // Se tem valor explícito, usar
    if (in_array($env, ['prod', 'producao', 'production'], true)) {
        return 'PROD';
    }
    if (in_array($env, ['local', 'dev', 'desenvolvimento', 'development'], true)) {
        return 'DEV';
    }

    // Senão, detectar automaticamente
    return app_environment_is_local() ? 'DEV' : 'PROD';
}

/**
 * Resolve a URL da foto do usuário.
 *
 * Se o arquivo físico não existir e o caminho estiver dentro de uploads/usuarios/,
 * copia a imagem padrão para o local esperado, garantindo que o avatar exista.
 *
 * @param string|null $foto Caminho relativo do arquivo ou URL absoluta
 * @param string $default Caminho relativo da imagem padrão
 * @return string Caminho seguro para exibição
 */
function app_user_foto_url(?string $foto, string $default = 'includes/logos/profile-img.png'): string {
    if (empty($foto) || !is_string($foto)) {
        return $default;
    }

    // URL absoluta: mantém sem validar existência
    if (filter_var($foto, FILTER_VALIDATE_URL)) {
        return $foto;
    }

    $relativePath = ltrim($foto, '/');
    $absolutePath = __DIR__ . '/../' . $relativePath;

    if (is_file($absolutePath)) {
        return $foto;
    }

    // Só recria arquivos de avatar dentro do diretório de uploads de usuários
    if (strpos($relativePath, 'uploads/usuarios/') !== 0) {
        return $default;
    }

    $projectDir = realpath(__DIR__ . '/..');
    $targetDir  = dirname($absolutePath);
    $realDir    = realpath($targetDir);

    if ($realDir === false) {
        @mkdir($targetDir, 0755, true);
        $realDir = realpath($targetDir);
    }

    if (
        $realDir === false ||
        $projectDir === false ||
        strpos(str_replace('\\', '/', $realDir), str_replace('\\', '/', $projectDir)) !== 0
    ) {
        return $default;
    }

    $defaultRelative = ltrim($default, '/');
    $defaultAbsolute = __DIR__ . '/../' . $defaultRelative;
    if (!is_file($defaultAbsolute)) {
        return $default;
    }

    $targetFile = $realDir . '/' . basename($absolutePath);
    if (@copy($defaultAbsolute, $targetFile)) {
        return $foto;
    }

    return $default;
}

/**
 * Resolve a URL base do projeto na URL.
 * Exemplo: projeto em /var/www/auto e document root /var/www → retorna /auto/
 *          projeto na raiz do document root → retorna ''
 */
function app_base_url(): string {
    $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($docRoot === '') {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '';
        if (strpos($scriptName, '/auto/') !== false) {
            return '/auto/';
        }
        return '';
    }

    $projectDir = realpath(__DIR__ . '/..');
    $docRootReal = realpath($docRoot);

    if ($projectDir === false || $docRootReal === false) {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '';
        if (strpos($scriptName, '/auto/') !== false) {
            return '/auto/';
        }
        return '';
    }

    $projectDir = str_replace('\\', '/', $projectDir);
    $docRootReal = str_replace('\\', '/', $docRootReal);

    if (strpos($projectDir, $docRootReal) !== 0) {
        return '';
    }

    $base = substr($projectDir, strlen($docRootReal));
    return $base === '' || $base === '/' ? '' : rtrim($base, '/') . '/';
}
