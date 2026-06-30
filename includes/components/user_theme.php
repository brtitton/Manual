<?php
/**
 * user_theme.php — Injeta variáveis CSS de tema do usuário no HTML
 * Incluído pelo sidebar.php (presente em TODAS as páginas autenticadas)
 *
 * Fluxo:
 *  1. Lê $_SESSION['user_prefs'] (populado no login ou na última alteração)
 *  2. Se não existir na sessão, busca do banco UMA VEZ e armazena na sessão
 *  3. Injeta <style>:root{...}</style> com as variáveis corretas
 *
 * Resultado: cor correta em TODAS as páginas, sem JS async, sem flash, sem race condition.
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
    'contrast'  => array('gradient' => 'linear-gradient(135deg,#000000 0%,#1a1a1a 100%)',    'primary' => '#000000', 'primaryDark' => '#000000'),
    'ocean'     => array('gradient' => 'linear-gradient(135deg,#0c4a6e 0%,#082f49 100%)',    'primary' => '#0c4a6e', 'primaryDark' => '#082f49'),
    'forest'    => array('gradient' => 'linear-gradient(135deg,#14532d 0%,#0a3a1f 100%)',    'primary' => '#14532d', 'primaryDark' => '#0a3a1f'),
    'crimson'   => array('gradient' => 'linear-gradient(135deg,#7f1d1d 0%,#5c1414 100%)',    'primary' => '#7f1d1d', 'primaryDark' => '#5c1414'),
    'midnight'  => array('gradient' => 'linear-gradient(135deg,#1e1b4b 0%,#0f0c2e 100%)',    'primary' => '#1e1b4b', 'primaryDark' => '#0f0c2e'),
    'royal'     => array('gradient' => 'linear-gradient(135deg,#1e3a8a 0%,#1e2a6b 100%)',    'primary' => '#1e3a8a', 'primaryDark' => '#1e2a6b'),
);

// Carregar prefs da sessão ou do banco (UMA vez por sessão)
if (!isset($_SESSION['user_prefs']) && !empty($_SESSION['user_id'])) {
    $_SESSION['user_prefs'] = array('color' => 'green', 'font' => 'system', 'size' => 'medium');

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
                $__stmt->execute(array(':uid' => (int) $_SESSION['user_id']));
                foreach ($__stmt->fetchAll(PDO::FETCH_ASSOC) as $__row) {
                    $_SESSION['user_prefs'][$__row['preference_key']] = $__row['preference_value'];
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
?>
<style id="glpi-user-theme">
:root {
    --custom-gradient:       <?= htmlspecialchars($_scheme['gradient'],  ENT_QUOTES) ?>;
    --custom-primary:        <?= htmlspecialchars($_p,                   ENT_QUOTES) ?>;
    --custom-primary-dark:   <?= htmlspecialchars($_pd,                  ENT_QUOTES) ?>;
    --custom-primary-soft:   <?= _userThemeRgba($_p, '0.10') ?>;
    --custom-primary-soft-2: <?= _userThemeRgba($_p, '0.16') ?>;
    --custom-primary-soft-3: <?= _userThemeRgba($_p, '0.22') ?>;
    --custom-primary-border: <?= _userThemeRgba($_p, '0.24') ?>;
    --custom-primary-hover:  <?= _userThemeRgba($_p, '0.12') ?>;
    --custom-primary-shadow: <?= _userThemeRgba($_p, '0.18') ?>;
    --custom-primary-text:   <?= htmlspecialchars($_pd, ENT_QUOTES) ?>;
}
</style>
<script>
// Sincronizar localStorage com a cor resolvida pelo PHP Session (fonte de verdade)
// Isso garante que o localStorage local reflita o que está no banco
(function() {
    try {
        var phpColor = <?= json_encode($_colorKey) ?>;
        if (phpColor && typeof localStorage !== 'undefined') {
            localStorage.setItem('glpi-banner-color', phpColor);
        }
    } catch(e) {}
})();
</script>
<?php
// Limpar variáveis temporárias do escopo global
unset($_colorSchemes, $_colorKey, $_scheme, $_p, $_pd);
