<?php
declare(strict_types=1);

/**
 * theme_helper.php — Helpers para resolução do tema claro/escuro do usuário.
 *
 * Resolve a preferência no seguinte ordem:
 *   1. $_SESSION['user_prefs']['theme']
 *   2. Banco (user_preferences.preference_key = 'theme')
 *   3. Padrão 'light'
 *
 * Quando não existe preferência salva, o padrão 'light' é gravado no banco
 * para que o usuário tenha uma escolha explícita até decidir trocar.
 */

if (!function_exists('app_resolve_user_theme')) {
    function app_resolve_user_theme(): string
    {
        // 1. Sessão já carregada
        if (!empty($_SESSION['user_prefs']['theme'])) {
            return $_SESSION['user_prefs']['theme'] === 'dark' ? 'dark' : 'light';
        }

        // 2. Banco (apenas usuários autenticados)
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId > 0) {
            $tema = app_carregar_tema_do_banco($userId);
            if ($tema !== null) {
                $_SESSION['user_prefs']['theme'] = $tema;
                return $tema;
            }

            // 3. Padrão: salva 'light' no banco e retorna
            app_salvar_tema_no_banco($userId, 'light');
            $_SESSION['user_prefs']['theme'] = 'light';
            return 'light';
        }

        // Visitante não autenticado: padrão claro
        return 'light';
    }
}

if (!function_exists('app_resolve_user_a11y')) {
    function app_resolve_user_a11y(): string
    {
        if (!empty($_SESSION['user_prefs']['a11y'])) {
            return $_SESSION['user_prefs']['a11y'];
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId > 0) {
            $modo = app_carregar_a11y_do_banco($userId);
            if ($modo !== null) {
                $_SESSION['user_prefs']['a11y'] = $modo;
                return $modo;
            }
        }

        return '';
    }
}

if (!function_exists('app_user_theme_html_attrs')) {
    function app_user_theme_html_attrs(): string
    {
        $theme = htmlspecialchars(app_resolve_user_theme(), ENT_QUOTES, 'UTF-8');
        $a11y  = htmlspecialchars(app_resolve_user_a11y(), ENT_QUOTES, 'UTF-8');
        $attrs = 'data-theme="' . $theme . '"';
        if ($a11y !== '') {
            $attrs .= ' data-a11y="' . $a11y . '"';
        }
        return $attrs;
    }
}

if (!function_exists('app_carregar_tema_do_banco')) {
    function app_carregar_tema_do_banco(int $userId): ?string
    {
        if (!class_exists('Database')) {
            $dbFile = __DIR__ . '/../config/database.php';
            if (file_exists($dbFile)) {
                require_once $dbFile;
            }
        }

        if (!class_exists('Database')) {
            return null;
        }

        try {
            $db = new Database();
            $conn = $db->getConnection();
            if (!$conn) {
                return null;
            }

            $stmt = $conn->prepare(
                "SELECT preference_value FROM user_preferences WHERE user_id = :uid AND preference_key = 'theme' LIMIT 1"
            );
            $stmt->execute([':uid' => $userId]);
            $valor = $stmt->fetchColumn();

            if (is_string($valor) && $valor !== '') {
                return $valor === 'dark' ? 'dark' : 'light';
            }
        } catch (Throwable $e) {
            error_log('[theme_helper] Erro ao carregar tema: ' . $e->getMessage());
        }

        return null;
    }
}

if (!function_exists('app_carregar_a11y_do_banco')) {
    function app_carregar_a11y_do_banco(int $userId): ?string
    {
        if (!class_exists('Database')) {
            $dbFile = __DIR__ . '/../config/database.php';
            if (file_exists($dbFile)) {
                require_once $dbFile;
            }
        }

        if (!class_exists('Database')) {
            return null;
        }

        try {
            $db = new Database();
            $conn = $db->getConnection();
            if (!$conn) {
                return null;
            }

            $stmt = $conn->prepare(
                "SELECT preference_value FROM user_preferences WHERE user_id = :uid AND preference_key = 'a11y' LIMIT 1"
            );
            $stmt->execute([':uid' => $userId]);
            $valor = $stmt->fetchColumn();

            if (is_string($valor)) {
                $permitidos = ['', 'high-contrast', 'protanopia', 'deuteranopia', 'tritanopia'];
                return in_array($valor, $permitidos, true) ? $valor : '';
            }
        } catch (Throwable $e) {
            error_log('[theme_helper] Erro ao carregar a11y: ' . $e->getMessage());
        }

        return null;
    }
}

if (!function_exists('app_salvar_tema_no_banco')) {
    function app_salvar_tema_no_banco(int $userId, string $theme): bool
    {
        if (!class_exists('Database')) {
            $dbFile = __DIR__ . '/../config/database.php';
            if (file_exists($dbFile)) {
                require_once $dbFile;
            }
        }

        if (!class_exists('Database')) {
            return false;
        }

        try {
            $db = new Database();
            $conn = $db->getConnection();
            if (!$conn) {
                return false;
            }

            $stmt = $conn->prepare(
                "INSERT INTO user_preferences (user_id, preference_key, preference_value)
                 VALUES (:uid, 'theme', :value)
                 ON DUPLICATE KEY UPDATE
                    preference_value = VALUES(preference_value),
                    updated_at = CURRENT_TIMESTAMP"
            );
            $stmt->execute([':uid' => $userId, ':value' => $theme]);
            return true;
        } catch (Throwable $e) {
            error_log('[theme_helper] Erro ao salvar tema: ' . $e->getMessage());
        }

        return false;
    }
}
