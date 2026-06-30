<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
// Personalização foi unificada no Perfil
header('Location: profile.php');
exit;

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

$db = new Database();
$conn = $db->getConnection();

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userNome = $_SESSION['user_name'] ?? 'Usuário';
$userCargo = $_SESSION['user_cargo'] ?? 'Cargo';
$userNivel = $_SESSION['user_nivel'] ?? 'usuario';
$userFoto = $_SESSION['user_foto'] ?? 'includes/logos/profile-img.png';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Personalização Visual - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css" />
    <link rel="stylesheet" href="includes/css/material-icons-local.css" />
    <link rel="stylesheet" href="includes/css/custom-fonts.css?v=<?= ver('includes/css/custom-fonts.css') ?>" />
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <script src="includes/debug_console.php?page=personalizacao.php"></script>
    <script>
        (function() {
            var temaSalvo = 'light';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
        })();
    </script>
</head>
<body>
    <?php include __DIR__ . '/includes/components/sidebar.php'; ?>

    <main>
        <div class="page-header">
            <div class="page-header-content">
                <h1>
                    <span class="material-icons">palette</span>
                    Personalização Visual
                </h1>
                <p>Configure a aparência do sistema de acordo com suas preferências</p>
            </div>
            <div class="page-header-actions">
                <a href="home.php" class="btn-back">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
            </div>
        </div>

        <div class="personalizacao-container">
            <!-- SEÇÃO: TEMAS PRÉ-DEFINIDOS -->
            <section class="personalizacao-section themes-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);">
                        <span class="material-icons">style</span>
                    </div>
                    <div class="section-info">
                        <h2>Temas Pré-definidos</h2>
                        <p>Aplique um conjunto completo de configurações visuais</p>
                    </div>
                </div>
                <div class="themes-grid" id="themesGrid">
                    <!-- Preenchido via JavaScript -->
                </div>
            </section>

            <!-- SEÇÃO: CORES -->
            <section class="personalizacao-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #ec4899 0%, #db2777 100%);">
                        <span class="material-icons">palette</span>
                    </div>
                    <div class="section-info">
                        <h2>Esquema de Cores</h2>
                        <p>Escolha a cor principal que será aplicada em todo o sistema</p>
                    </div>
                    <button class="btn-customize" id="btnCustomizeColor">
                        <span class="material-icons">tune</span>
                        Personalizar
                    </button>
                </div>
                <div class="section-preview" id="colorPreview">
                    <div class="preview-badge">
                        <span class="preview-swatch" id="currentColorSwatch"></span>
                        <span class="preview-label" id="currentColorLabel">Azul</span>
                    </div>
                </div>
            </section>

            <!-- SEÇÃO: FONTES -->
            <section class="personalizacao-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);">
                        <span class="material-icons">text_fields</span>
                    </div>
                    <div class="section-info">
                        <h2>Família Tipográfica</h2>
                        <p>Defina a fonte utilizada em todo o sistema</p>
                    </div>
                    <button class="btn-customize" id="btnCustomizeFont">
                        <span class="material-icons">tune</span>
                        Personalizar
                    </button>
                </div>
                <div class="section-preview" id="fontPreview">
                    <div class="preview-text" id="currentFontPreview" style="font-family: var(--custom-font-family);">
                        The quick brown fox jumps over the lazy dog
                    </div>
                    <div class="preview-label" id="currentFontLabel">System</div>
                </div>
            </section>

            <!-- SEÇÃO: TAMANHOS -->
            <section class="personalizacao-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%);">
                        <span class="material-icons">format_size</span>
                    </div>
                    <div class="section-info">
                        <h2>Tamanho do Texto</h2>
                        <p>Ajuste o tamanho dos textos para melhor legibilidade</p>
                    </div>
                    <button class="btn-customize" id="btnCustomizeSize">
                        <span class="material-icons">tune</span>
                        Personalizar
                    </button>
                </div>
                <div class="section-preview" id="sizePreview">
                    <div class="preview-size-demo">
                        <span class="size-demo-text">Aa</span>
                        <span class="preview-label" id="currentSizeLabel">Médio</span>
                    </div>
                </div>
            </section>

            <!-- SEÇÃO: ÍCONES -->
            <section class="personalizacao-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
                        <span class="material-icons">interests</span>
                    </div>
                    <div class="section-info">
                        <h2>Estilo de Ícones</h2>
                        <p>Escolha o estilo visual dos ícones do sistema</p>
                    </div>
                    <button class="btn-customize" id="btnCustomizeIcons">
                        <span class="material-icons">tune</span>
                        Personalizar
                    </button>
                </div>
                <div class="section-preview" id="iconsPreview">
                    <div class="preview-icons-demo" id="currentIconsPreview">
                        <span class="material-icons">home</span>
                        <span class="material-icons">favorite</span>
                        <span class="material-icons">settings</span>
                    </div>
                    <div class="preview-label" id="currentIconsLabel">Material Icons (Filled)</div>
                </div>
            </section>

            <!-- SEÇÃO: EXPORTAR/IMPORTAR -->
            <section class="personalizacao-section export-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                        <span class="material-icons">upload_file</span>
                    </div>
                    <div class="section-info">
                        <h2>Exportar / Importar Tema</h2>
                        <p>Salve ou carregue suas configurações visuais</p>
                    </div>
                    <div style="display: flex; gap: 12px;">
                        <button class="btn-customize" id="btnExportTheme">
                            <span class="material-icons">download</span>
                            Exportar
                        </button>
                        <button class="btn-customize" id="btnImportTheme" style="background: linear-gradient(135deg, #059669 0%, #047857 100%);">
                            <span class="material-icons">upload</span>
                            Importar
                        </button>
                    </div>
                </div>
            </section>

            <!-- SEÇÃO: RESETAR -->
            <section class="personalizacao-section reset-section">
                <div class="section-header">
                    <div class="section-icon" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);">
                        <span class="material-icons">restart_alt</span>
                    </div>
                    <div class="section-info">
                        <h2>Restaurar Padrões</h2>
                        <p>Voltar todas as configurações visuais para o padrão do sistema</p>
                    </div>
                    <button class="btn-reset" id="btnResetAll">
                        <span class="material-icons">restart_alt</span>
                        Restaurar
                    </button>
                </div>
            </section>

            <!-- Input file escondido para importar -->
            <input type="file" id="importThemeFile" accept=".json" style="display: none;">
        </div>
    </main>

    <!-- Modais serão injetados aqui -->
    <div id="modalsContainer"></div>

    <script>
        window.CSRF_TOKEN = <?= json_encode(security_csrf_token()) ?>;
    </script>
    <script src="includes/js/toast.js"></script>
    <script src="includes/js/confirm-dialog.js"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/preset-themes.js?v=<?= ver('includes/js/preset-themes.js') ?>"></script>
    <script src="includes/js/modals-personalizacao.js?v=<?= ver('includes/js/modals-personalizacao.js') ?>"></script>
    <script src="includes/js/personalizacao.js?v=<?= ver('includes/js/personalizacao.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/theme-widget.js?v=<?= ver('includes/js/theme-widget.js') ?>"></script>
</body>
</html>


