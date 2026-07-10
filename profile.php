<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';

$db = new Database();
$conn = $db->getConnection();

$userId = (int) ($_SESSION['user_id'] ?? 0);

$userNome  = 'Usuário';
$userEmail = 'Sem email';
$userCargo = 'Cargo';
$userNivel = 'usuario';
$userFoto  = 'includes/logos/profile-img.png';
$userLogin = '-';

$totalChamados = 0;
$abertos = 0;
$fechados = 0;

if ($conn && $userId > 0) {
    try {
        $stmt = $conn->prepare("
            SELECT nome, email, usuario, nivel, cargo, foto
            FROM usuarios
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $userNome  = $result['nome'] ?? $userNome;
            $userEmail = $result['email'] ?? $userEmail;
            $userCargo = $result['cargo'] ?? $userCargo;
            $userNivel = $result['nivel'] ?? $userNivel;
            $userFoto  = !empty($result['foto']) ? $result['foto'] : $userFoto;
            $userLogin = $result['usuario'] ?? $userLogin;
        }

        $stmtTotal = $conn->prepare("
            SELECT COUNT(*) 
            FROM chamados 
            WHERE usuario_id = :user_id
        ");
        $stmtTotal->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmtTotal->execute();
        $totalChamados = (int) $stmtTotal->fetchColumn();

        $stmtAbertos = $conn->prepare("
            SELECT COUNT(*) 
            FROM chamados 
            WHERE usuario_id = :user_id
              AND UPPER(status) IN ('ABERTO', 'OPEN', 'AGUARDANDO')
        ");
        $stmtAbertos->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmtAbertos->execute();
        $abertos = (int) $stmtAbertos->fetchColumn();

        $stmtFechados = $conn->prepare("
            SELECT COUNT(*) 
            FROM chamados 
            WHERE usuario_id = :user_id
              AND UPPER(status) IN ('FECHADO', 'CLOSED', 'RESOLVIDO')
        ");
        $stmtFechados->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmtFechados->execute();
        $fechados = (int) $stmtFechados->fetchColumn();

    } catch (Exception $e) {
        // mantém valores padrão se der erro
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>AUTO</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>" />
    <link rel="stylesheet" href="includes/css/material-icons-local.css" />
    <link rel="stylesheet" href="includes/css/custom-fonts.css?v=<?= ver('includes/css/custom-fonts.css') ?>" />
    <link rel="stylesheet" href="includes/css/cropper.min.css?v=<?= ver('includes/css/cropper.min.css') ?>">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <?php if (defined('APP_ENV') && APP_ENV === 'local'): ?>
    <script src="includes/debug_console.php?page=profile.php&v=20260509_debug"></script>
    <?php endif; ?>
    <script>
        (function() {
            if (document.documentElement.hasAttribute('data-theme')) return;
            var temaSalvo = 'light';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
        })();
    </script>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">
    <?php require_once 'includes/components/sidebar.php'; ?>

    <main>
        <div class="page-header">
            <div class="page-header-content">
                <h1>Meu Perfil</h1>
                <p>Gerencie suas informações e configurações</p>
            </div>
            <div class="page-header-actions">
                <a href="home.php" class="btn-back">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
            </div>
        </div>

<section class="profile-hero" id="profileHero">
    <div class="profile-left">
        <div class="profile-avatar-wrap">
            <img src="<?= htmlspecialchars($userFoto) ?>" class="profile-avatar" alt="Foto de perfil" id="profileAvatar">

            <label for="uploadFoto" class="avatar-edit" title="Trocar foto">
                <span class="material-icons">photo_camera</span>
            </label>

            <input type="file" id="uploadFoto" accept="image/*" hidden>
        </div>

        <div class="profile-main-info">
            <h2><?= htmlspecialchars($userNome) ?></h2>
            <p class="profile-role"><?= htmlspecialchars($userCargo) ?></p>

            <div class="profile-badges">
                <span class="badge badge-blue">
                    <?= htmlspecialchars(strtoupper($userNivel)) ?>
                </span>

                <span class="badge badge-gray">
                    <?= htmlspecialchars($userEmail) ?>
                </span>
            </div>
        </div>
    </div>
</section>

        <!-- SEÇÃO: PERSONALIZAÇÃO VISUAL -->
        <section class="profile-customization">
            <h3 class="customization-title">
                <span class="material-icons">palette</span>
                Personalização Visual
            </h3>
            <div class="custom-settings-panel">

                <!-- CORES -->
                <button class="custom-settings-row" id="colorPickerBtn">
                    <div class="csr-icon" style="background:linear-gradient(135deg,#ec4899,#db2777)">
                        <span class="material-icons">palette</span>
                    </div>
                    <div class="csr-body">
                        <span class="csr-label">Esquema de Cores</span>
                        <span class="csr-sub">Cor principal do sistema</span>
                    </div>
                    <div class="csr-value">
                        <span class="csr-dot" id="currentColorPreview"></span>
                        <span class="csr-val-text" id="currentColorName">Verde</span>
                    </div>
                    <span class="material-icons csr-arrow">chevron_right</span>
                </button>

                <div class="csr-divider"></div>

                <!-- FONTES -->
                <button class="custom-settings-row" id="fontPickerBtn">
                    <div class="csr-icon" style="background:linear-gradient(135deg,#8b5cf6,#7c3aed)">
                        <span class="material-icons">text_fields</span>
                    </div>
                    <div class="csr-body">
                        <span class="csr-label">Família Tipográfica</span>
                        <span class="csr-sub">Fonte usada no sistema</span>
                    </div>
                    <div class="csr-value">
                        <span class="csr-val-text font-preview" id="currentFontName">System</span>
                    </div>
                    <span class="material-icons csr-arrow">chevron_right</span>
                </button>

                <div class="csr-divider"></div>

                <!-- TAMANHOS -->
                <button class="custom-settings-row" id="sizePickerBtn">
                    <div class="csr-icon" style="background:linear-gradient(135deg,#06b6d4,#0891b2)">
                        <span class="material-icons">format_size</span>
                    </div>
                    <div class="csr-body">
                        <span class="csr-label">Tamanho do Texto</span>
                        <span class="csr-sub">Tamanho da fonte base</span>
                    </div>
                    <div class="csr-value">
                        <span class="csr-val-text" id="currentSizeName">Médio</span>
                    </div>
                    <span class="material-icons csr-arrow">chevron_right</span>
                </button>

            </div>
        </section>

        <section class="profile-grid">
            <div class="card">
                <h3>Informações</h3>

                <div class="info-item">
                    <span>Nome:</span>
                    <span><?= htmlspecialchars($userNome) ?></span>
                </div>

                <div class="info-item">
                    <span>Login:</span>
                    <span><?= htmlspecialchars($userLogin) ?></span>
                </div>

                <div class="info-item">
                    <span>Email:</span>
                    <span><?= htmlspecialchars($userEmail) ?></span>
                </div>

                <div class="info-item">
                    <span>Cargo:</span>
                    <span><?= htmlspecialchars($userCargo) ?></span>
                </div>

                <div class="info-item">
                    <span>Nível:</span>
                    <span><?= htmlspecialchars($userNivel) ?></span>
                </div>
            </div>

            <div class="card">
                <h3>Resumo</h3>

                <div class="stat-box">
                    <strong>Chamados criados</strong>
                    <p id="totalChamados"><?= e($totalChamados) ?></p>
                </div>

                <div class="stat-box">
                    <strong>Abertos</strong>
                    <p id="abertos"><?= e($abertos) ?></p>
                </div>

                <div class="stat-box">
                    <strong>Fechados</strong>
                    <p id="fechados"><?= e($fechados) ?></p>
                </div>
            </div>
        </section>

    </main>
    <div id="cropModal" class="crop-modal">
        <div class="crop-box">
            <h3>Recortar imagem</h3>

            <div class="crop-container">
                <img id="cropImage" alt="Prévia para recorte">
            </div>

            <div class="crop-actions">
                <button type="button" id="cancelCrop">Cancelar</button>
                <button type="button" id="saveCrop">Salvar</button>
            </div>
        </div>
    </div>
    <script>
        window.CSRF_TOKEN = <?= json_encode(security_csrf_token()) ?>;
    </script>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/modals-personalizacao.js?v=<?= ver('includes/js/modals-personalizacao.js') ?>"></script>
    <script src="includes/js/profile-customization.js?v=<?= ver('includes/js/profile-customization.js') ?>"></script>
    <script src="includes/js/cropper/cropper.min.js?v=<?= ver('includes/js/cropper/cropper.min.js') ?>"></script>
    <script src="includes/js/profile.js"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/theme-widget.js?v=<?= ver('includes/js/theme-widget.js') ?>"></script>

    <!-- MODAIS DE PERSONALIZAÇÃO SERÃO INJETADOS VIA JS -->
    <div class="color-modal-overlay" id="colorModalOverlay">
        <div class="color-modal">
            <div class="color-modal-header">
                <div class="color-modal-title">
                    <span class="material-icons">palette</span>
                    <h3>Tema de Cores</h3>
                </div>
                <button class="color-modal-close" id="colorModalClose">
                    <span class="material-icons">close</span>
                </button>
            </div>

            <div class="color-modal-body">

                <!-- Preview compacto -->
                <div class="color-preview-bar" id="colorPreviewDemo">
                    <span class="material-icons" style="font-size:16px">palette</span>
                    <span>Preview do tema selecionado</span>
                    <span class="color-preview-badge">Cabeçalho</span>
                </div>

                <!-- Paleta compacta -->
                <div class="color-palette">

                    <div class="color-palette-group">
                        <span class="color-palette-label">Principais</span>
                        <div class="color-swatches">
                            <button class="color-swatch" data-color="blue" title="Azul"><span class="cs-dot" style="background:linear-gradient(135deg,#2f86d3,#5ba4e8)"></span><span class="cs-name">Azul</span></button>
                            <button class="color-swatch" data-color="green" title="Verde"><span class="cs-dot" style="background:linear-gradient(135deg,#10b981,#059669)"></span><span class="cs-name">Verde</span></button>
                            <button class="color-swatch" data-color="purple" title="Roxo"><span class="cs-dot" style="background:linear-gradient(135deg,#8b5cf6,#7c3aed)"></span><span class="cs-name">Roxo</span></button>
                            <button class="color-swatch" data-color="red" title="Vermelho"><span class="cs-dot" style="background:linear-gradient(135deg,#ef4444,#dc2626)"></span><span class="cs-name">Vermelho</span></button>
                            <button class="color-swatch" data-color="orange" title="Laranja"><span class="cs-dot" style="background:linear-gradient(135deg,#f97316,#ea580c)"></span><span class="cs-name">Laranja</span></button>
                            <button class="color-swatch" data-color="pink" title="Rosa"><span class="cs-dot" style="background:linear-gradient(135deg,#ec4899,#db2777)"></span><span class="cs-name">Rosa</span></button>
                            <button class="color-swatch" data-color="amber" title="Âmbar"><span class="cs-dot" style="background:linear-gradient(135deg,#f59e0b,#d97706)"></span><span class="cs-name">Âmbar</span></button>
                        </div>
                    </div>

                    <div class="color-palette-group">
                        <span class="color-palette-label">Tons Frios</span>
                        <div class="color-swatches">
                            <button class="color-swatch" data-color="lime" title="Lima"><span class="cs-dot" style="background:linear-gradient(135deg,#84cc16,#65a30d)"></span><span class="cs-name">Lima</span></button>
                            <button class="color-swatch" data-color="cyan" title="Ciano"><span class="cs-dot" style="background:linear-gradient(135deg,#06b6d4,#0891b2)"></span><span class="cs-name">Ciano</span></button>
                            <button class="color-swatch" data-color="teal" title="Verde-Água"><span class="cs-dot" style="background:linear-gradient(135deg,#14b8a6,#0d9488)"></span><span class="cs-name">Água</span></button>
                            <button class="color-swatch" data-color="sky" title="Céu"><span class="cs-dot" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)"></span><span class="cs-name">Céu</span></button>
                            <button class="color-swatch" data-color="indigo" title="Índigo"><span class="cs-dot" style="background:linear-gradient(135deg,#6366f1,#4f46e5)"></span><span class="cs-name">Índigo</span></button>
                            <button class="color-swatch" data-color="emerald" title="Esmeralda"><span class="cs-dot" style="background:linear-gradient(135deg,#059669,#047857)"></span><span class="cs-name">Esmeralda</span></button>
                            <button class="color-swatch" data-color="rose" title="Rosa Escuro"><span class="cs-dot" style="background:linear-gradient(135deg,#f43f5e,#e11d48)"></span><span class="cs-name">Rosê</span></button>
                        </div>
                    </div>

                    <div class="color-palette-group">
                        <span class="color-palette-label">Profissionais</span>
                        <div class="color-swatches">
                            <button class="color-swatch" data-color="steel" title="Azul Aço"><span class="cs-dot" style="background:linear-gradient(135deg,#3b82a0,#25637a)"></span><span class="cs-name">Aço</span></button>
                            <button class="color-swatch" data-color="sage" title="Verde Sálvia"><span class="cs-dot" style="background:linear-gradient(135deg,#4f8a6d,#2f6b55)"></span><span class="cs-name">Sálvia</span></button>
                            <button class="color-swatch" data-color="graphite" title="Grafite"><span class="cs-dot" style="background:linear-gradient(135deg,#53606f,#334155)"></span><span class="cs-name">Grafite</span></button>
                            <button class="color-swatch" data-color="gold" title="Dourado"><span class="cs-dot" style="background:linear-gradient(135deg,#d59b2d,#b7791f)"></span><span class="cs-name">Dourado</span></button>
                            <button class="color-swatch" data-color="petrol" title="Petróleo"><span class="cs-dot" style="background:linear-gradient(135deg,#16786f,#115e59)"></span><span class="cs-name">Petróleo</span></button>
                            <button class="color-swatch" data-color="wine" title="Vinho"><span class="cs-dot" style="background:linear-gradient(135deg,#a83f5f,#842043)"></span><span class="cs-name">Vinho</span></button>
                            <button class="color-swatch" data-color="dark" title="Escuro"><span class="cs-dot" style="background:linear-gradient(135deg,#374151,#1f2937)"></span><span class="cs-name">Escuro</span></button>
                        </div>
                    </div>

                    <div class="color-palette-group">
                        <span class="color-palette-label">Tons Claros / Pastel</span>
                        <div class="color-swatches">
                            <button class="color-swatch" data-color="mint" title="Menta"><span class="cs-dot" style="background:linear-gradient(135deg,#6ee7b7,#34d399)"></span><span class="cs-name">Menta</span></button>
                            <button class="color-swatch" data-color="lavender" title="Lavanda"><span class="cs-dot" style="background:linear-gradient(135deg,#c4b5fd,#a78bfa)"></span><span class="cs-name">Lavanda</span></button>
                            <button class="color-swatch" data-color="peach" title="Pêssego"><span class="cs-dot" style="background:linear-gradient(135deg,#fdba74,#fb923c)"></span><span class="cs-name">Pêssego</span></button>
                            <button class="color-swatch" data-color="coral" title="Coral"><span class="cs-dot" style="background:linear-gradient(135deg,#fda4af,#fb7185)"></span><span class="cs-name">Coral</span></button>
                            <button class="color-swatch" data-color="powder" title="Azul Pó"><span class="cs-dot" style="background:linear-gradient(135deg,#93c5fd,#60a5fa)"></span><span class="cs-name">Azul Pó</span></button>
                            <button class="color-swatch" data-color="butter" title="Manteiga"><span class="cs-dot" style="background:linear-gradient(135deg,#fde68a,#fcd34d)"></span><span class="cs-name">Manteiga</span></button>
                        </div>
                    </div>

                    <div class="color-palette-group">
                        <span class="color-palette-label">Alto Contraste (Acessibilidade)</span>
                        <div class="color-swatches">
                            <button class="color-swatch" data-color="contrast" title="Preto puro — máxima legibilidade"><span class="cs-dot" style="background:linear-gradient(135deg,#000000,#1a1a1a)"></span><span class="cs-name">Contraste</span></button>
                            <button class="color-swatch" data-color="ocean" title="Azul profundo"><span class="cs-dot" style="background:linear-gradient(135deg,#0c4a6e,#082f49)"></span><span class="cs-name">Profundo</span></button>
                            <button class="color-swatch" data-color="forest" title="Verde floresta"><span class="cs-dot" style="background:linear-gradient(135deg,#14532d,#0a3a1f)"></span><span class="cs-name">Floresta</span></button>
                            <button class="color-swatch" data-color="crimson" title="Vermelho profundo"><span class="cs-dot" style="background:linear-gradient(135deg,#7f1d1d,#5c1414)"></span><span class="cs-name">Carmim</span></button>
                            <button class="color-swatch" data-color="midnight" title="Meia-noite"><span class="cs-dot" style="background:linear-gradient(135deg,#1e1b4b,#0f0c2e)"></span><span class="cs-name">Meia-Noite</span></button>
                            <button class="color-swatch" data-color="royal" title="Azul real"><span class="cs-dot" style="background:linear-gradient(135deg,#1e3a8a,#1e2a6b)"></span><span class="cs-name">Real</span></button>
                        </div>
                    </div>

                </div>
            </div>

            <div class="color-modal-footer">
                <button class="color-modal-btn secondary" id="colorModalCancel">
                    <span class="material-icons">close</span>
                    Cancelar
                </button>
                <button class="color-modal-btn primary" id="colorModalApply">
                    <span class="material-icons">check</span>
                    Aplicar Cor
                </button>
            </div>
        </div>
    </div>

    <!-- FONT PICKER MODAL -->
    <div class="font-modal-overlay" id="fontModalOverlay">
        <div class="font-modal">
            <div class="font-modal-header">
                <div class="font-modal-title">
                    <span class="material-icons">text_fields</span>
                    <h3>Personalizar Fonte do Sistema</h3>
                </div>
                <button class="font-modal-close" id="fontModalClose">
                    <span class="material-icons">close</span>
                </button>
            </div>

            <div class="font-modal-body">
                <div class="font-preview-section">
                    <div class="font-preview-label">Preview da fonte selecionada:</div>
                    <div class="font-preview-demo" id="fontPreviewDemo">
                        <p class="font-preview-sample">Exemplo de texto com esta fonte</p>
                        <p class="font-preview-numbers">0123456789</p>
                        <p class="font-preview-special">!@#$%&*()</p>
                    </div>
                </div>

                <div class="font-grid-section">
                    <div class="font-grid">
                        <button class="font-card" data-font="system">
                            <div class="font-card-sample" style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif">
                                <span class="font-card-name">System</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="roboto">
                            <div class="font-card-sample" style="font-family: 'Roboto', sans-serif">
                                <span class="font-card-name">Roboto</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="opensans">
                            <div class="font-card-sample" style="font-family: 'Open Sans', sans-serif">
                                <span class="font-card-name">Open Sans</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="montserrat">
                            <div class="font-card-sample" style="font-family: 'Montserrat', sans-serif">
                                <span class="font-card-name">Montserrat</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="poppins">
                            <div class="font-card-sample" style="font-family: 'Poppins', sans-serif">
                                <span class="font-card-name">Poppins</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>


                        <button class="font-card" data-font="nunito">
                            <div class="font-card-sample" style="font-family: 'Nunito', sans-serif">
                                <span class="font-card-name">Nunito</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <!-- Fontes web-safe (já no SO do usuário) -->
                        <button class="font-card" data-font="arial">
                            <div class="font-card-sample" style='font-family: Arial, sans-serif'>
                                <span class="font-card-name">Arial</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="calibri">
                            <div class="font-card-sample" style='font-family: Calibri, "Segoe UI", sans-serif'>
                                <span class="font-card-name">Calibri</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="verdana">
                            <div class="font-card-sample" style='font-family: Verdana, Geneva, sans-serif'>
                                <span class="font-card-name">Verdana</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="georgia">
                            <div class="font-card-sample" style='font-family: Georgia, serif'>
                                <span class="font-card-name">Georgia</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="times">
                            <div class="font-card-sample" style='font-family: "Times New Roman", Times, serif'>
                                <span class="font-card-name">Times New Roman</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>

                        <button class="font-card" data-font="lucida">
                            <div class="font-card-sample" style='font-family: "Lucida Sans Unicode", "Lucida Grande", sans-serif'>
                                <span class="font-card-name">Lucida Sans</span>
                                <span class="font-card-text">The quick brown fox jumps</span>
                            </div>
                            <span class="material-icons font-card-check">check_circle</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="font-modal-footer">
                <button class="font-modal-btn secondary" id="fontModalCancel">
                    <span class="material-icons">close</span>
                    Cancelar
                </button>
                <button class="font-modal-btn primary" id="fontModalApply">
                    <span class="material-icons">check</span>
                    Aplicar Fonte
                </button>
            </div>
        </div>
    </div>

    <!-- SIZE PICKER MODAL -->
    <div class="size-modal-overlay" id="sizeModalOverlay">
        <div class="size-modal">
            <div class="size-modal-header">
                <div class="size-modal-title">
                    <span class="material-icons">format_size</span>
                    <h3>Personalizar Tamanho do Texto</h3>
                </div>
                <button class="size-modal-close" id="sizeModalClose">
                    <span class="material-icons">close</span>
                </button>
            </div>

            <div class="size-modal-body">
                <div class="size-preview-section">
                    <div class="size-preview-label">Preview do tamanho selecionado:</div>
                    <div class="size-preview-demo" id="sizePreviewDemo">
                        <h3>Título de exemplo</h3>
                        <p>Este é um parágrafo de exemplo para demonstrar o tamanho da fonte selecionada. Você pode ver como o texto ficará em todo o sistema.</p>
                        <button class="size-preview-btn">Botão de Exemplo</button>
                    </div>
                </div>

                <div class="size-grid-section">
                    <div class="size-grid">
                        <button class="size-card" data-size="small">
                            <div class="size-card-icon">
                                <span class="material-icons">text_decrease</span>
                            </div>
                            <div class="size-card-info">
                                <span class="size-card-name">Pequeno</span>
                                <span class="size-card-desc">12px base</span>
                            </div>
                            <span class="material-icons size-card-check">check_circle</span>
                        </button>

                        <button class="size-card" data-size="medium">
                            <div class="size-card-icon">
                                <span class="material-icons">text_fields</span>
                            </div>
                            <div class="size-card-info">
                                <span class="size-card-name">Médio</span>
                                <span class="size-card-desc">14px base (padrão)</span>
                            </div>
                            <span class="material-icons size-card-check">check_circle</span>
                        </button>

                        <button class="size-card" data-size="large">
                            <div class="size-card-icon">
                                <span class="material-icons">text_increase</span>
                            </div>
                            <div class="size-card-info">
                                <span class="size-card-name">Grande</span>
                                <span class="size-card-desc">16px base</span>
                            </div>
                            <span class="material-icons size-card-check">check_circle</span>
                        </button>

                        <button class="size-card" data-size="xlarge">
                            <div class="size-card-icon">
                                <span class="material-icons">format_size</span>
                            </div>
                            <div class="size-card-info">
                                <span class="size-card-name">Extra Grande</span>
                                <span class="size-card-desc">18px base</span>
                            </div>
                            <span class="material-icons size-card-check">check_circle</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="size-modal-footer">
                <button class="size-modal-btn secondary" id="sizeModalCancel">
                    <span class="material-icons">close</span>
                    Cancelar
                </button>
                <button class="size-modal-btn primary" id="sizeModalApply">
                    <span class="material-icons">check</span>
                    Aplicar Tamanho
                </button>
            </div>
        </div>
    </div>

    <script>
    (function() {
        // Sistema de cores profissional com modal
        const STORAGE_KEY = 'glpi-banner-color';

        const colorSchemes = {
            blue:    { primary: '#2f86d3', primaryDark: '#236db0', gradient: 'linear-gradient(135deg, #2f86d3 0%, #5ba4e8 100%)' },
            green:   { primary: '#10b981', primaryDark: '#059669', gradient: 'linear-gradient(135deg, #10b981 0%, #059669 100%)' },
            purple:  { primary: '#8b5cf6', primaryDark: '#7c3aed', gradient: 'linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)' },
            red:     { primary: '#ef4444', primaryDark: '#dc2626', gradient: 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' },
            orange:  { primary: '#f97316', primaryDark: '#ea580c', gradient: 'linear-gradient(135deg, #f97316 0%, #ea580c 100%)' },
            pink:    { primary: '#ec4899', primaryDark: '#db2777', gradient: 'linear-gradient(135deg, #ec4899 0%, #db2777 100%)' },
            amber:   { primary: '#f59e0b', primaryDark: '#d97706', gradient: 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' },
            lime:    { primary: '#84cc16', primaryDark: '#65a30d', gradient: 'linear-gradient(135deg, #84cc16 0%, #65a30d 100%)' },
            cyan:    { primary: '#06b6d4', primaryDark: '#0891b2', gradient: 'linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)' },
            teal:    { primary: '#14b8a6', primaryDark: '#0d9488', gradient: 'linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)' },
            indigo:  { primary: '#6366f1', primaryDark: '#4f46e5', gradient: 'linear-gradient(135deg, #6366f1 0%, #4f46e5 100%)' },
            sky:     { primary: '#0ea5e9', primaryDark: '#0284c7', gradient: 'linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%)' },
            dark:    { primary: '#374151', primaryDark: '#1f2937', gradient: 'linear-gradient(135deg, #374151 0%, #1f2937 100%)' },
            slate:   { primary: '#64748b', primaryDark: '#475569', gradient: 'linear-gradient(135deg, #64748b 0%, #475569 100%)' },
            emerald: { primary: '#059669', primaryDark: '#047857', gradient: 'linear-gradient(135deg, #059669 0%, #047857 100%)' },
            rose:    { primary: '#f43f5e', primaryDark: '#e11d48', gradient: 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)' },
            steel:   { primary: '#3b82a0', primaryDark: '#25637a', gradient: 'linear-gradient(135deg, #3b82a0 0%, #25637a 100%)' },
            sage:    { primary: '#4f8a6d', primaryDark: '#2f6b55', gradient: 'linear-gradient(135deg, #4f8a6d 0%, #2f6b55 100%)' },
            graphite:{ primary: '#53606f', primaryDark: '#334155', gradient: 'linear-gradient(135deg, #53606f 0%, #334155 100%)' },
            gold:    { primary: '#d59b2d', primaryDark: '#9a5f12', gradient: 'linear-gradient(135deg, #d59b2d 0%, #b7791f 100%)' },
            petrol:  { primary: '#16786f', primaryDark: '#115e59', gradient: 'linear-gradient(135deg, #16786f 0%, #115e59 100%)' },
            wine:    { primary: '#a83f5f', primaryDark: '#842043', gradient: 'linear-gradient(135deg, #a83f5f 0%, #842043 100%)' },

            // Tons claros / pastel
            mint:     { primary: '#34d399', primaryDark: '#10b981', gradient: 'linear-gradient(135deg, #6ee7b7 0%, #34d399 100%)' },
            lavender: { primary: '#a78bfa', primaryDark: '#8b5cf6', gradient: 'linear-gradient(135deg, #c4b5fd 0%, #a78bfa 100%)' },
            peach:    { primary: '#fb923c', primaryDark: '#f97316', gradient: 'linear-gradient(135deg, #fdba74 0%, #fb923c 100%)' },
            coral:    { primary: '#fb7185', primaryDark: '#f43f5e', gradient: 'linear-gradient(135deg, #fda4af 0%, #fb7185 100%)' },
            powder:   { primary: '#60a5fa', primaryDark: '#3b82f6', gradient: 'linear-gradient(135deg, #93c5fd 0%, #60a5fa 100%)' },
            butter:   { primary: '#eab308', primaryDark: '#ca8a04', gradient: 'linear-gradient(135deg, #fde68a 0%, #fcd34d 100%)' },

            // Alto contraste — WCAG AA/AAA
            contrast: { primary: '#000000', primaryDark: '#000000', gradient: 'linear-gradient(135deg, #000000 0%, #1a1a1a 100%)' },
            ocean:    { primary: '#0c4a6e', primaryDark: '#082f49', gradient: 'linear-gradient(135deg, #0c4a6e 0%, #082f49 100%)' },
            forest:   { primary: '#14532d', primaryDark: '#0a3a1f', gradient: 'linear-gradient(135deg, #14532d 0%, #0a3a1f 100%)' },
            crimson:  { primary: '#7f1d1d', primaryDark: '#5c1414', gradient: 'linear-gradient(135deg, #7f1d1d 0%, #5c1414 100%)' },
            midnight: { primary: '#1e1b4b', primaryDark: '#0f0c2e', gradient: 'linear-gradient(135deg, #1e1b4b 0%, #0f0c2e 100%)' },
            royal:    { primary: '#1e3a8a', primaryDark: '#1e2a6b', gradient: 'linear-gradient(135deg, #1e3a8a 0%, #1e2a6b 100%)' }
        };

        const modal = document.getElementById('colorModalOverlay');
        const modalBtn = document.getElementById('colorPickerBtn');
        const closeBtn = document.getElementById('colorModalClose');
        const cancelBtn = document.getElementById('colorModalCancel');
        const applyBtn = document.getElementById('colorModalApply');
        const colorCards = document.querySelectorAll('.color-swatch');
        const previewDemo = document.getElementById('colorPreviewDemo');
        const hero = document.getElementById('profileHero');

        let selectedColor = localStorage.getItem(STORAGE_KEY) || 'blue';
        let tempColor = selectedColor;

        // Aplicar cor globalmente
        function applyGlobalColors(key) {
            const scheme = colorSchemes[key];
            if (!scheme) return;

            if (hero) {
                hero.style.setProperty('background', scheme.gradient, 'important');
            }

            document.documentElement.style.setProperty('--custom-gradient', scheme.gradient);
            document.documentElement.style.setProperty('--custom-primary', scheme.primary);
            document.documentElement.style.setProperty('--custom-primary-dark', scheme.primaryDark);
        }

        // Preview ao vivo
        function updatePreview(key) {
            const scheme = colorSchemes[key];
            if (!scheme || !previewDemo) return;
            previewDemo.style.background = scheme.gradient;
        }

        // Marcar card ativo
        function markActiveCard(key) {
            colorCards.forEach(card => {
                card.classList.toggle('active', card.dataset.color === key);
            });
        }

        // Modal de cores gerenciado por modals-personalizacao.js + profile-customization.js
        // Os event listeners abaixo só são ativados como fallback se o sistema modular não estiver disponível
        if (!window.PersonalizacaoModals) {
            // Abrir modal
            if (modalBtn) {
                modalBtn.addEventListener('click', function() {
                    tempColor = selectedColor;
                    markActiveCard(tempColor);
                    updatePreview(tempColor);
                    modal.classList.add('active');
                    document.body.style.overflow = 'hidden';
                });
            }

            // Fechar modal
            function closeModal() {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            }

            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

            modal.addEventListener('click', function(e) {
                if (e.target === modal) closeModal();
            });

            // Selecionar cor
            colorCards.forEach(card => {
                card.addEventListener('click', function() {
                    tempColor = this.dataset.color;
                    markActiveCard(tempColor);
                    updatePreview(tempColor);
                });
            });

            // Aplicar cor
            if (applyBtn) {
                applyBtn.addEventListener('click', function() {
                    selectedColor = tempColor;
                    applyGlobalColors(selectedColor);
                    if (window.saveGLPICustomization) {
                        window.saveGLPICustomization('color', selectedColor);
                    } else {
                        localStorage.setItem(STORAGE_KEY, selectedColor);
                    }
                    closeModal();
                    showToast('Cor aplicada com sucesso!', 'success');
                });
            }
        }

        // Carregar cor salva (sempre executado)
        applyGlobalColors(selectedColor);
        markActiveCard(selectedColor);
    })();
    </script>

    <script>
    (function() {
        // Sistema de fontes
        const STORAGE_KEY_FONT = 'glpi-font-family';

        const fontFamilies = {
            system:     "-apple-system, BlinkMacSystemFont, 'Segoe UI', 'Roboto', sans-serif",
            roboto:     "'Roboto', -apple-system, sans-serif",
            opensans:   "'Open Sans', -apple-system, sans-serif",
            montserrat: "'Montserrat', -apple-system, sans-serif",
            poppins:    "'Poppins', -apple-system, sans-serif",
            nunito:     "'Nunito', -apple-system, sans-serif",
            arial:      "Arial, 'Helvetica Neue', Helvetica, sans-serif",
            calibri:    "Calibri, 'Segoe UI', Tahoma, sans-serif",
            verdana:    "Verdana, Geneva, Tahoma, sans-serif",
            georgia:    "Georgia, 'Times New Roman', serif",
            times:      "'Times New Roman', Times, Georgia, serif",
            lucida:     "'Lucida Sans Unicode', 'Lucida Grande', sans-serif"
        };

        const modal = document.getElementById('fontModalOverlay');
        const modalBtn = document.getElementById('fontPickerBtn');
        const closeBtn = document.getElementById('fontModalClose');
        const cancelBtn = document.getElementById('fontModalCancel');
        const applyBtn = document.getElementById('fontModalApply');
        const fontCards = document.querySelectorAll('.font-card');
        const previewDemo = document.getElementById('fontPreviewDemo');

        let selectedFont = localStorage.getItem(STORAGE_KEY_FONT) || 'system';
        let tempFont = selectedFont;

        // Aplicar fonte globalmente
        function applyGlobalFont(key) {
            const fontFamily = fontFamilies[key];
            if (!fontFamily) return;

            document.documentElement.style.setProperty('--custom-font-family', fontFamily);
        }

        // Preview ao vivo
        function updatePreview(key) {
            const fontFamily = fontFamilies[key];
            if (!fontFamily || !previewDemo) return;

            previewDemo.style.fontFamily = fontFamily;
        }

        // Marcar card ativo
        function markActiveCard(key) {
            fontCards.forEach(card => {
                card.classList.toggle('active', card.dataset.font === key);
            });
        }

        // Modal de fontes gerenciado por modals-personalizacao.js + profile-customization.js
        if (!window.PersonalizacaoModals) {
            // Abrir modal
            if (modalBtn) {
                modalBtn.addEventListener('click', function() {
                    tempFont = selectedFont;
                    markActiveCard(tempFont);
                    updatePreview(tempFont);
                    modal.classList.add('active');
                    document.body.style.overflow = 'hidden';
                });
            }

            // Fechar modal
            function closeModal() {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            }

            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

            modal.addEventListener('click', function(e) {
                if (e.target === modal) closeModal();
            });

            // Selecionar fonte
            fontCards.forEach(card => {
                card.addEventListener('click', function() {
                    tempFont = this.dataset.font;
                    markActiveCard(tempFont);
                    updatePreview(tempFont);
                });
            });

            // Aplicar fonte
            if (applyBtn) {
                applyBtn.addEventListener('click', function() {
                    selectedFont = tempFont;
                    applyGlobalFont(selectedFont);
                    if (window.saveGLPICustomization) {
                        window.saveGLPICustomization('font', selectedFont);
                    } else {
                        localStorage.setItem(STORAGE_KEY_FONT, selectedFont);
                    }
                    closeModal();
                    showToast('Fonte aplicada com sucesso!', 'success');
                });
            }
        }

        // Carregar fonte salva (sempre executado)
        applyGlobalFont(selectedFont);
        markActiveCard(selectedFont);
    })();
    </script>

    <script>
    (function() {
        // Sistema de tamanhos
        const STORAGE_KEY_SIZE = 'glpi-font-size';

        const fontSizes = {
            small: { base: '12px', small: '10px', large: '14px', heading: '20px', lineHeight: '1.4' },
            medium: { base: '14px', small: '12px', large: '16px', heading: '24px', lineHeight: '1.5' },
            large: { base: '16px', small: '14px', large: '18px', heading: '28px', lineHeight: '1.6' },
            xlarge: { base: '18px', small: '16px', large: '20px', heading: '32px', lineHeight: '1.7' }
        };

        const modal = document.getElementById('sizeModalOverlay');
        const modalBtn = document.getElementById('sizePickerBtn');
        const closeBtn = document.getElementById('sizeModalClose');
        const cancelBtn = document.getElementById('sizeModalCancel');
        const applyBtn = document.getElementById('sizeModalApply');
        const sizeCards = document.querySelectorAll('.size-card');
        const previewDemo = document.getElementById('sizePreviewDemo');

        let selectedSize = localStorage.getItem(STORAGE_KEY_SIZE) || 'medium';
        let tempSize = selectedSize;

        // Aplicar tamanho globalmente
        function applyGlobalSize(key) {
            const sizes = fontSizes[key];
            if (!sizes) return;

            const root = document.documentElement;
            root.style.setProperty('--custom-font-size-base', sizes.base);
            root.style.setProperty('--custom-font-size-small', sizes.small);
            root.style.setProperty('--custom-font-size-large', sizes.large);
            root.style.setProperty('--custom-font-size-heading', sizes.heading);
            root.style.setProperty('--custom-line-height', sizes.lineHeight);
        }

        // Preview ao vivo
        function updatePreview(key) {
            const sizes = fontSizes[key];
            if (!sizes || !previewDemo) return;

            previewDemo.style.fontSize = sizes.base;
            previewDemo.style.lineHeight = sizes.lineHeight;

            const h3 = previewDemo.querySelector('h3');
            if (h3) h3.style.fontSize = sizes.heading;
        }

        // Marcar card ativo
        function markActiveCard(key) {
            sizeCards.forEach(card => {
                card.classList.toggle('active', card.dataset.size === key);
            });
        }

        // Modal de tamanhos gerenciado por modals-personalizacao.js + profile-customization.js
        if (!window.PersonalizacaoModals) {
            // Abrir modal
            if (modalBtn) {
                modalBtn.addEventListener('click', function() {
                    tempSize = selectedSize;
                    markActiveCard(tempSize);
                    updatePreview(tempSize);
                    modal.classList.add('active');
                    document.body.style.overflow = 'hidden';
                });
            }

            // Fechar modal
            function closeModal() {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            }

            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

            modal.addEventListener('click', function(e) {
                if (e.target === modal) closeModal();
            });

            // Selecionar tamanho
            sizeCards.forEach(card => {
                card.addEventListener('click', function() {
                    tempSize = this.dataset.size;
                    markActiveCard(tempSize);
                    updatePreview(tempSize);
                });
            });

            // Aplicar tamanho
            if (applyBtn) {
                applyBtn.addEventListener('click', function() {
                    selectedSize = tempSize;
                    applyGlobalSize(selectedSize);
                    if (window.saveGLPICustomization) {
                        window.saveGLPICustomization('size', selectedSize);
                    } else {
                        localStorage.setItem(STORAGE_KEY_SIZE, selectedSize);
                    }
                    closeModal();
                    showToast('Tamanho aplicado com sucesso!', 'success');
                });
            }
        }

        // Carregar tamanho salvo (sempre executado)
        applyGlobalSize(selectedSize);
        markActiveCard(selectedSize);
    })();
    </script>

</body>
</html>

















