<?php
/**
 * user_theme.php — Injeta variáveis CSS de tema do usuário no HTML
 * Incluído pelo sidebar.php (presente em TODAS as páginas autenticadas)
 *
 * Fluxo:
 *  1. Lê $_SESSION['user_prefs'] (populado no login ou na última alteração)
 *  2. Se não existir na sessão, busca do banco UMA VEZ e armazena na sessão
 *  3. Injeta <style>:root{...}</style> com as variáveis corretas
 *  4. Resolve e aplica tema claro/escuro (data-theme) e acessibilidade (data-a11y)
 *  5. Sincroniza localStorage com a fonte de verdade do servidor
 *
 * Resultado: cor e tema corretos em TODAS as páginas, sem JS async, sem flash,
 * sem race condition.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    return; // sessão não iniciada, ignora
}

// Esquemas de cores — espelho do custom-colors.js
$_colorSchemes = array(
    'blue'      => array('gradient' => 'linear-gradient(135deg,#2f86d3 0%,#5ba4e8 100%)',    'primary' => '#2f86d3', 'primaryDark' => '#236db0'),
    'green'     => array('gradient' => 'linear-gradient(135deg,#10b981 0%,#059669 100%)',    'primary' => '#10b981', 'primaryDark' => '#059669'),
    'purple'    => array('gradient' => 'linear-gradient(135deg,#8b5cf6 0%,#7c3aed 100%)',    'primary' => '#8b5cf6', 'primaryDark' => '#7c3aed'),
    'red'       => array('gradient' => 'linear-gradient(135deg,#ef4444 0%,#dc2626 100%)',    'primary' => '#ef4444', 'primaryDark' => '#dc2626'),
    'orange'    => array('gradient' => 'linear-gradient(135deg,#f97316 0%,#ea580c 100%)',    'primary' => '#f97316', 'primaryDark' => '#ea580c'),
    'pink'      => array('gradient' => 'linear-gradient(135deg,#ec4899 0%,#db2777 100%)',    'primary' => '#ec4899', 'primaryDark' => '#db2777'),
    'amber'     => array('gradient' => 'linear-gradient(135deg,#f59e0b 0%,#d97706 100%)',    'primary' => '#f59e0b', 'primaryDark' => '#d97706'),
    'lime'      => array('gradient' => 'linear-gradient(135deg,#84cc16 0%,#65a30d 100%)',    'primary' => '#84cc16', 'primaryDark' => '#65a30d'),
    'cyan'      => array('gradient' => 'linear-gradient(135deg,#06b6d4 0%,#0891b2 100%)',    'primary' => '#06b6d4', 'primaryDark' => '#0891b2'),
    'teal'      => array('gradient' => 'linear-gradient(135deg,#14b8a6 0%,#0d9488 100%)',    'primary' => '#14b8a6', 'primaryDark' => '#0d9488'),
    'indigo'    => array('gradient' => 'linear-gradient(135deg,#6366f1 0%,#4f46e5 100%)',    'primary' => '#6366f1', 'primaryDark' => '#4f46e5'),
    'sky'       => array('gradient' => 'linear-gradient(135deg,#0ea5e9 0%,#0284c7 100%)',    'primary' => '#0ea5e9', 'primaryDark' => '#0284c7'),
    'dark'      => array('gradient' => 'linear-gradient(135deg,#374151 0%,#1f2937 100%)',    'primary' => '#374151', 'primaryDark' => '#1f2937'),
    'slate'     => array('gradient' => 'linear-gradient(135deg,#64748b 0%,#475569 100%)',    'primary' => '#64748b', 'primaryDark' => '#475569'),
    'emerald'   => array('gradient' => 'linear-gradient(135deg,#059669 0%,#047857 100%)',    'primary' => '#059669', 'primaryDark' => '#047857'),
    'rose'      => array('gradient' => 'linear-gradient(135deg,#f43f5e 0%,#e11d48 100%)',    'primary' => '#f43f5e', 'primaryDark' => '#e11d48'),
    'steel'     => array('gradient' => 'linear-gradient(135deg,#3b82a0 0%,#25637a 100%)',    'primary' => '#3b82a0', 'primaryDark' => '#25637a'),
    'sage'      => array('gradient' => 'linear-gradient(135deg,#4f8a6d 0%,#2f6b55 100%)',    'primary' => '#4f8a6d', 'primaryDark' => '#2f6b55'),
    'graphite'  => array('gradient' => 'linear-gradient(135deg,#53606f 0%,#334155 100%)',    'primary' => '#53606f', 'primaryDark' => '#334155'),
    'gold'      => array('gradient' => 'linear-gradient(135deg,#d59b2d 0%,#b7791f 100%)',    'primary' => '#d59b2d', 'primaryDark' => '#9a5f12'),
    'petrol'    => array('gradient' => 'linear-gradient(135deg,#16786f 0%,#115e59 100%)',    'primary' => '#16786f', 'primaryDark' => '#115e59'),
    'wine'      => array('gradient' => 'linear-gradient(135deg,#a83f5f 0%,#842043 100%)',    'primary' => '#a83f5f', 'primaryDark' => '#842043'),

    // ── Tons claros / pastel — visual leve e arejado ──────────────────────────
    'mint'      => array('gradient' => 'linear-gradient(135deg,#6ee7b7 0%,#34d399 100%)',    'primary' => '#34d399', 'primaryDark' => '#10b981'),
    'lavender'  => array('gradient' => 'linear-gradient(135deg,#c4b5fd 0%,#a78bfa 100%)',    'primary' => '#a78bfa', 'primaryDark' => '#8b5cf6'),
    'peach'     => array('gradient' => 'linear-gradient(135deg,#fdba74 0%,#fb923c 100%)',    'primary' => '#fb923c', 'primaryDark' => '#f97316'),
    'coral'     => array('gradient' => 'linear-gradient(135deg,#fda4af 0%,#fb7185 100%)',    'primary' => '#fb7185', 'primaryDark' => '#f43f5e'),
    'powder'    => array('gradient' => 'linear-gradient(135deg,#93c5fd 0%,#60a5fa 100%)',    'primary' => '#60a5fa', 'primaryDark' => '#3b82f6'),
    'butter'    => array('gradient' => 'linear-gradient(135deg,#fde68a 0%,#fcd34d 100%)',    'primary' => '#eab308', 'primaryDark' => '#ca8a04'),

    // ── Alto contraste — máxima legibilidade (WCAG AA/AAA) ────────────────────
    'cloud'     => array('gradient' => 'linear-gradient(135deg,#f0f9ff 0%,#e0f2fe 100%)',   'primary' => '#38bdf8', 'primaryDark' => '#0ea5e9'),
    'snow'      => array('gradient' => 'linear-gradient(135deg,#f8fafc 0%,#f1f5f9 100%)',    'primary' => '#94a3b8', 'primaryDark' => '#64748b'),
    'vanilla'   => array('gradient' => 'linear-gradient(135deg,#fff7ed 0%,#ffedd5 100%)',    'primary' => '#fb923c', 'primaryDark' => '#ea580c'),
    'blush'     => array('gradient' => 'linear-gradient(135deg,#fff1f2 0%,#ffe4e6 100%)',    'primary' => '#fb7185', 'primaryDark' => '#e11d48'),
    'seafoam'   => array('gradient' => 'linear-gradient(135deg,#f0fdfa 0%,#ccfbf1 100%)',    'primary' => '#2dd4bf', 'primaryDark' => '#0d9488'),
    'skyblue'   => array('gradient' => 'linear-gradient(135deg,#e0f2fe 0%,#bae6fd 100%)',    'primary' => '#38bdf8', 'primaryDark' => '#0284c7'),
    'lilac'     => array('gradient' => 'linear-gradient(135deg,#faf5ff 0%,#f3e8ff 100%)',    'primary' => '#c084fc', 'primaryDark' => '#9333ea'),
    'cream'     => array('gradient' => 'linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%)',    'primary' => '#fbbf24', 'primaryDark' => '#d97706'),
    'pearl'     => array('gradient' => 'linear-gradient(135deg,#fafaf9 0%,#f5f5f4 100%)',    'primary' => '#a8a29e', 'primaryDark' => '#78716c'),
    'morning'   => array('gradient' => 'linear-gradient(135deg,#f0fdf4 0%,#dcfce7 100%)',    'primary' => '#4ade80', 'primaryDark' => '#16a34a'),
    'breeze'    => array('gradient' => 'linear-gradient(135deg,#f5f3ff 0%,#ede9fe 100%)',    'primary' => '#a78bfa', 'primaryDark' => '#7c3aed'),
    'mist'      => array('gradient' => 'linear-gradient(135deg,#f8fafc 0%,#e2e8f0 100%)',    'primary' => '#cbd5e1', 'primaryDark' => '#64748b'),
    'dawn'      => array('gradient' => 'linear-gradient(135deg,#fff7ed 0%,#ffedd5 100%)',    'primary' => '#fdba74', 'primaryDark' => '#f97316'),
    'honey'     => array('gradient' => 'linear-gradient(135deg,#fefce8 0%,#fef9c3 100%)',    'primary' => '#facc15', 'primaryDark' => '#ca8a04'),
    'fern'      => array('gradient' => 'linear-gradient(135deg,#f7fee7 0%,#ecfccb 100%)',    'primary' => '#84cc16', 'primaryDark' => '#65a30d'),
    'aqua'      => array('gradient' => 'linear-gradient(135deg,#ecfeff 0%,#cffafe 100%)',    'primary' => '#22d3ee', 'primaryDark' => '#0891b2'),
    'petal'     => array('gradient' => 'linear-gradient(135deg,#fdf2f8 0%,#fce7f3 100%)',    'primary' => '#f472b6', 'primaryDark' => '#db2777'),

    'contrast'  => array('gradient' => 'linear-gradient(135deg,#000000 0%,#1a1a1a 100%)',    'primary' => '#000000', 'primaryDark' => '#000000'),
    'ocean'     => array('gradient' => 'linear-gradient(135deg,#0c4a6e 0%,#082f49 100%)',    'primary' => '#0c4a6e', 'primaryDark' => '#082f49'),
    'forest'    => array('gradient' => 'linear-gradient(135deg,#14532d 0%,#0a3a1f 100%)',    'primary' => '#14532d', 'primaryDark' => '#0a3a1f'),
    'crimson'   => array('gradient' => 'linear-gradient(135deg,#7f1d1d 0%,#5c1414 100%)',    'primary' => '#7f1d1d', 'primaryDark' => '#5c1414'),
    'midnight'  => array('gradient' => 'linear-gradient(135deg,#1e1b4b 0%,#0f0c2e 100%)',    'primary' => '#1e1b4b', 'primaryDark' => '#0f0c2e'),
    'royal'     => array('gradient' => 'linear-gradient(135deg,#1e3a8a 0%,#1e2a6b 100%)',    'primary' => '#1e3a8a', 'primaryDark' => '#1e2a6b'),
);

// Mapas de fontes — espelho do custom-colors.js
$_fontFamilies = array(
    'system'    => "-apple-system, BlinkMacSystemFont, 'Segoe UI', 'Roboto', 'Oxygen', 'Ubuntu', sans-serif",
    'roboto'    => "'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
    'opensans'  => "'Open Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
    'montserrat'=> "'Montserrat', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
    'poppins'   => "'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
    'nunito'    => "'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
    'arial'     => "Arial, 'Helvetica Neue', Helvetica, sans-serif",
    'calibri'   => "Calibri, 'Segoe UI', Tahoma, sans-serif",
    'verdana'   => "Verdana, Geneva, Tahoma, sans-serif",
    'georgia'   => "Georgia, 'Times New Roman', Times, serif",
    'times'     => "'Times New Roman', Times, Georgia, serif",
    'lucida'    => "'Lucida Sans Unicode', 'Lucida Grande', 'Lucida Sans', sans-serif"
);

$_fontSizes = array(
    'small'  => array('base' => '12px', 'small' => '10px', 'large' => '14px', 'heading' => '20px', 'lineHeight' => '1.4'),
    'medium' => array('base' => '14px', 'small' => '12px', 'large' => '16px', 'heading' => '24px', 'lineHeight' => '1.5'),
    'large'  => array('base' => '16px', 'small' => '14px', 'large' => '18px', 'heading' => '28px', 'lineHeight' => '1.6'),
    'xlarge' => array('base' => '18px', 'small' => '16px', 'large' => '20px', 'heading' => '32px', 'lineHeight' => '1.7')
);

// Carregar prefs da sessão ou do banco (UMA vez por sessão, ou quando o user_id mudar)
$__currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$__prefsOwnerId  = (int) ($_SESSION['user_prefs_user_id'] ?? 0);

if ($__currentUserId > 0 && ($__prefsOwnerId !== $__currentUserId || !isset($_SESSION['user_prefs']))) {
    $_SESSION['user_prefs'] = array('color' => 'green', 'font' => 'system', 'size' => 'medium', 'theme' => 'light', 'a11y' => '');
    $_SESSION['user_prefs_user_id'] = $__currentUserId;

    if (!class_exists('Database')) {
        $__dbFile = __DIR__ . '/../config/database.php';
        if (file_exists($__dbFile)) require_once $__dbFile;
    }

    if (class_exists('Database')) {
        try {
            $__db   = new Database();
            $__conn = $__db->getConnection();
            if ($__conn) {
                $__stmt = $__conn->prepare(
                    "SELECT preference_key, preference_value FROM user_preferences WHERE user_id = :uid"
                );
                $__stmt->execute(array(':uid' => $__currentUserId));
                foreach ($__stmt->fetchAll(PDO::FETCH_ASSOC) as $__row) {
                    $_SESSION['user_prefs'][$__row['preference_key']] = $__row['preference_value'];
                }

                // Garante padrão explícito para tema e acessibilidade
                if (empty($_SESSION['user_prefs']['theme'])) {
                    $_SESSION['user_prefs']['theme'] = 'light';
                    app_salvar_tema_no_banco($__currentUserId, 'light');
                }
            }
        } catch (Exception $__e) {
            // mantém padrões
        }
    }
}

// Resolver esquema de cor
$_colorKey = isset($_SESSION['user_prefs']['color']) ? $_SESSION['user_prefs']['color'] : 'green';
$_scheme   = isset($_colorSchemes[$_colorKey]) ? $_colorSchemes[$_colorKey] : $_colorSchemes['green'];

// Resolver fonte
$_fontKey = isset($_SESSION['user_prefs']['font']) ? $_SESSION['user_prefs']['font'] : 'system';
$_font    = isset($_fontFamilies[$_fontKey]) ? $_fontFamilies[$_fontKey] : $_fontFamilies['system'];

// Resolver tamanho de fonte
$_sizeKey = isset($_SESSION['user_prefs']['size']) ? $_SESSION['user_prefs']['size'] : 'medium';
$_size    = isset($_fontSizes[$_sizeKey]) ? $_fontSizes[$_sizeKey] : $_fontSizes['medium'];

// Resolver fonte e tamanho
$_fontKey = isset($_SESSION['user_prefs']['font']) ? $_SESSION['user_prefs']['font'] : 'system';
$_font    = isset($_fontFamilies[$_fontKey]) ? $_fontFamilies[$_fontKey] : $_fontFamilies['system'];

$_sizeKey = isset($_SESSION['user_prefs']['size']) ? $_SESSION['user_prefs']['size'] : 'medium';
$_size    = isset($_fontSizes[$_sizeKey]) ? $_fontSizes[$_sizeKey] : $_fontSizes['medium'];

// Resolver tema e acessibilidade (fonte de verdade do servidor)
$_theme = function_exists('app_resolve_user_theme') ? app_resolve_user_theme() : 'light';
$_a11y  = function_exists('app_resolve_user_a11y') ? app_resolve_user_a11y() : '';

// Derivar tokens rgba
function _userThemeRgba($hex, $alpha) {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    return 'rgba(' . $r . ',' . $g . ',' . $b . ',' . $alpha . ')';
}

$_p  = $_scheme['primary'];
$_pd = $_scheme['primaryDark'];

// Derivar componentes RGB para variável --custom-primary-rgb
$_hex = ltrim($_p, '#');
if (strlen($_hex) === 3) {
    $_hex = $_hex[0].$_hex[0].$_hex[1].$_hex[1].$_hex[2].$_hex[2];
}
$_rgb = hexdec(substr($_hex, 0, 2)) . ',' . hexdec(substr($_hex, 2, 2)) . ',' . hexdec(substr($_hex, 4, 2));
?>
<style id="glpi-user-theme">
:root {
    --custom-gradient:       <?= htmlspecialchars($_scheme['gradient'],  ENT_QUOTES) ?>;
    --custom-primary:        <?= htmlspecialchars($_p,                   ENT_QUOTES) ?>;
    --custom-primary-dark:   <?= htmlspecialchars($_pd,                  ENT_QUOTES) ?>;
    --custom-primary-rgb:    <?= $_rgb ?>;
    --custom-primary-soft:   <?= _userThemeRgba($_p, '0.10') ?>;
    --custom-primary-soft-2: <?= _userThemeRgba($_p, '0.16') ?>;
    --custom-primary-soft-3: <?= _userThemeRgba($_p, '0.22') ?>;
    --custom-primary-border: <?= _userThemeRgba($_p, '0.24') ?>;
    --custom-primary-hover:  <?= _userThemeRgba($_p, '0.12') ?>;
    --custom-primary-shadow: <?= _userThemeRgba($_p, '0.18') ?>;
    --custom-primary-text:   <?= htmlspecialchars($_pd, ENT_QUOTES) ?>;
    --custom-font-family:    <?= htmlspecialchars($_font, ENT_QUOTES) ?>;
    --custom-font-size-base: <?= htmlspecialchars($_size['base'],     ENT_QUOTES) ?>;
    --custom-font-size-small:<?= htmlspecialchars($_size['small'],    ENT_QUOTES) ?>;
    --custom-font-size-large:<?= htmlspecialchars($_size['large'],    ENT_QUOTES) ?>;
    --custom-font-size-heading:<?= htmlspecialchars($_size['heading'], ENT_QUOTES) ?>;
    --custom-line-height:    <?= htmlspecialchars($_size['lineHeight'], ENT_QUOTES) ?>;
}
</style>
<script>
// Aplicar tema e acessibilidade o mais cedo possível (fonte de verdade: servidor)
(function() {
    try {
        var theme = <?= json_encode($_theme) ?>;
        var a11y  = <?= json_encode($_a11y) ?>;
        document.documentElement.setAttribute('data-theme', theme);
        if (a11y) {
            document.documentElement.setAttribute('data-a11y', a11y);
        }
        if (typeof localStorage !== 'undefined') {
            localStorage.setItem('glpi-theme', theme);
            localStorage.setItem('glpi-banner-color', <?= json_encode($_colorKey) ?>);
            localStorage.setItem('glpi-font-family', <?= json_encode($_fontKey) ?>);
            localStorage.setItem('glpi-font-size', <?= json_encode($_sizeKey) ?>);
            if (a11y) {
                localStorage.setItem('glpi-a11y-mode', a11y);
            } else {
                localStorage.removeItem('glpi-a11y-mode');
            }
        }
    } catch(e) {}
})();

// Token CSRF e base URL para requisições de tema/a11y vindas do JS
(function() {
    if (typeof window.GLPI_CSRF_TOKEN === 'undefined') {
        window.GLPI_CSRF_TOKEN = <?= json_encode(function_exists('security_csrf_token') ? security_csrf_token() : ($_SESSION['csrf_token'] ?? '')) ?>;
    }
    if (typeof window.GLPI_BASE_URL === 'undefined') {
        window.GLPI_BASE_URL = <?= json_encode(function_exists('app_base_url') ? app_base_url() : app_base_path()) ?>;
    }
})();
</script>
<?php
// Limpar variáveis temporárias do escopo global
unset($_colorSchemes, $_fontFamilies, $_fontSizes, $_colorKey, $_fontKey, $_sizeKey, $_scheme, $_font, $_size, $_p, $_pd, $_hex, $_rgb, $_theme, $_a11y);
