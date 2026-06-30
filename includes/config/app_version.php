<?php

if (!defined('APP_BRAND')) {
    define('APP_BRAND', 'GLPI 2026');
}

if (!defined('APP_NAME')) {
    define('APP_NAME', APP_BRAND . ' - Central de Serviços de TI');
}

if (!defined('APP_VERSION')) {
    define('APP_VERSION', '0.9.9');
}

if (!defined('APP_RELEASE_CHANNEL')) {
    define('APP_RELEASE_CHANNEL', 'BETA');
}

if (!defined('APP_VERSION_LABEL')) {
    define('APP_VERSION_LABEL', 'Versão ' . APP_RELEASE_CHANNEL . ' ' . APP_VERSION);
}

if (!function_exists('app_version_info')) {
    function app_version_info(): array
    {
        return [
            'brand' => APP_BRAND,
            'name' => APP_NAME,
            'version' => APP_VERSION,
            'release_channel' => APP_RELEASE_CHANNEL,
            'version_label' => APP_VERSION_LABEL,
        ];
    }
}
