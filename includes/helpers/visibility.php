<?php
declare(strict_types=1);

/**
 * Helper global de visibilidade de interface.
 *
 * Lê o grupo 'admin_visibility' da tabela app_settings e permite
 * verificar se um determinado item/caminho da interface deve ser exibido.
 *
 * Padrão: visível (retorna true) quando a chave não existe, garantindo
 * que uma falha de banco ou ausência de configuração não quebre a UI.
 */

if (!class_exists('AppSettings')) {
    require_once __DIR__ . '/../classes/AppSettings.php';
}
if (!class_exists('Database')) {
    require_once __DIR__ . '/../config/database.php';
}

if (!function_exists('vis_get_settings')) {
    /**
     * Carrega e cacheia as configurações de visibilidade.
     *
     * @return array<string, string>
     */
    function vis_get_settings(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        try {
            $db   = new Database();
            $conn = $db->getConnection();
            if ($conn instanceof PDO) {
                $cache = AppSettings::getGroup($conn, 'admin_visibility');
                return $cache;
            }
        } catch (Throwable $e) {
            error_log('[visibility] Erro ao carregar configurações: ' . $e->getMessage());
        }

        $cache = [];
        return $cache;
    }
}

if (!function_exists('app_vis_is_on')) {
    /**
     * Verifica se uma chave de visibilidade está ativa.
     *
     * @param string $key
     * @return bool
     */
    function app_vis_is_on(string $key): bool
    {
        $settings = vis_get_settings();
        return ($settings[$key] ?? '1') === '1';
    }
}
