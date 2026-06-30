<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/Permissions.php';

// Apenas desenvolvedores podem acessar
if (!Permissions::canUseDeveloperTools()) {
    header('Location: home.php');
    exit;
}

$userId = Permissions::currentUserId();
$userNome  = 'Usuário';
$userCargo = 'Cargo';
$userFoto  = 'includes/logos/profile-img.png';

$db = new Database();
$conn = $db->getConnection();

if ($conn && $userId > 0) {
    try {
        $stmt = $conn->prepare("SELECT nome, cargo, foto FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $userNome  = $result['nome'] ?? $userNome;
            $userCargo = $result['cargo'] ?? $userCargo;
            $userFoto  = !empty($result['foto']) ? $result['foto'] : $userFoto;
        }
    } catch (Exception $e) {
        // mantém padrão
    }
}

if (empty($userFoto) || !is_string($userFoto) || (!filter_var($userFoto, FILTER_VALIDATE_URL) && !file_exists(__DIR__ . '/' . ltrim($userFoto, '/')))) {
    $userFoto = 'includes/logos/profile-img.png';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Atualização Modular - GLPI</title>

    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css?v=<?= ver('includes/css/material-icons-local.css') ?>">
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <script>
        (function() {
            var temaSalvo = 'light';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
        })();
        window.CSRF_TOKEN = <?= json_encode(security_csrf_token()) ?>;
    </script>
    <style>
        .modular-container {
            padding: 24px;
            max-width: 1440px;
            margin: 0 auto;
        }

        .modular-container .page-header {
            margin-bottom: 18px;
        }

        .step-indicator {
            display: flex;
            gap: 12px;
            margin-bottom: 18px;
            background: var(--card);
            padding: 14px;
            border-radius: 12px;
            border: 1px solid var(--line);
        }

        .step-item {
            flex: 1;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px;
            border-radius: 8px;
            background: var(--custom-primary-soft, var(--bg));
            border: 1px solid transparent;
            position: relative;
        }

        .step-item.active {
            background: var(--custom-primary-soft, rgba(47, 134, 211, 0.10));
            border: 2px solid var(--custom-primary);
        }

        .step-item.completed {
            background: #d1fae5;
            border: 2px solid #10b981;
        }

        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--custom-primary-soft-2, var(--line));
            color: var(--custom-primary-text, var(--muted));
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 18px;
        }

        .step-item.active .step-number {
            background: var(--custom-primary);
            color: white;
        }

        .step-item.completed .step-number {
            background: #10b981;
            color: white;
        }

        .step-content h3 {
            margin: 0 0 4px 0;
            font-size: 15px;
            font-weight: 600;
        }

        .step-content p {
            margin: 0;
            font-size: 12px;
            color: var(--muted);
        }

        .modular-result-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .modular-result-stat {
            padding: 16px;
            border-radius: 10px;
            text-align: center;
            border: 1px solid var(--line);
            background: var(--custom-primary-soft, var(--bg));
        }

        .modular-result-number {
            font-size: 30px;
            line-height: 1;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .modular-result-label {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--muted);
        }

        .modular-result-stat-success .modular-result-number {
            color: #059669;
        }

        .modular-result-stat-danger .modular-result-number {
            color: #dc2626;
        }

        .modular-result-stat-warning .modular-result-number {
            color: #d97706;
        }

        .step-panel {
            display: none;
        }

        .step-panel.active {
            display: block;
        }

        .card-modular {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 18px;
        }

        .card-modular-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .module-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 16px;
        }

        .module-card {
            background: var(--custom-primary-soft, var(--bg));
            border: 2px solid var(--line);
            border-radius: 10px;
            padding: 16px;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .module-card:hover {
            border-color: var(--custom-primary);
            box-shadow: 0 4px 12px var(--custom-primary-shadow, rgba(47, 134, 211, 0.18));
        }

        .module-card.selected {
            border-color: var(--custom-primary);
            background: var(--custom-primary-soft-2, rgba(47, 134, 211, 0.16));
        }

        .module-card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .module-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }

        .module-checkbox {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 24px;
            height: 24px;
        }

        .module-title {
            font-size: 16px;
            font-weight: 600;
        }

        .module-description {
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 12px;
        }

        .module-stats {
            display: flex;
            gap: 12px;
            font-size: 12px;
        }

        .stat-badge {
            padding: 4px 8px;
            border-radius: 8px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .stat-badge.new {
            background: var(--custom-primary-soft-2, #dbeafe);
            color: var(--custom-primary-text, #2563eb);
        }

        .stat-badge.modified {
            background: #fef3c7;
            color: #d97706;
        }

        .stat-badge.deleted {
            background: #fee2e2;
            color: #dc2626;
        }

        .file-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .file-item {
            padding: 10px;
            border-bottom: 1px solid var(--line);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
        }

        .file-item:last-child {
            border-bottom: none;
        }

        .file-status-icon {
            width: 24px;
            height: 24px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .btn-modular {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-modular:disabled,
        .btn-modular.is-disabled {
            opacity: 0.58;
            cursor: not-allowed;
            filter: grayscale(0.25);
            box-shadow: none;
        }

        .btn-primary-mod {
            background: var(--custom-gradient);
            color: white;
        }

        .btn-primary-mod:hover {
            filter: brightness(1.05);
        }

        .btn-success-mod {
            background: #10b981;
            color: white;
        }

        .btn-success-mod:hover {
            background: #059669;
        }

        .btn-secondary-mod {
            background: var(--custom-primary-soft, var(--line));
            color: var(--custom-primary-text, var(--text));
            border: 1px solid var(--custom-primary-border, var(--line));
        }

        .btn-secondary-mod:hover {
            background: var(--custom-primary-soft-2, var(--muted));
            color: var(--custom-primary-text, var(--text));
            border-color: var(--custom-primary-border, var(--line));
        }

        .btn-danger-mod {
            background: #ef4444;
            color: white;
        }

        .btn-danger-mod:hover {
            background: #dc2626;
        }

        .actions-bar {
            display: flex;
            gap: 12px;
            justify-content: space-between;
            margin-top: 20px;
        }

        .backup-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .backup-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 14px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--line);
        }

        .backup-toolbar p {
            margin: 4px 0 0;
            color: var(--muted);
            font-size: 13px;
        }

        .backup-item {
            background: var(--custom-primary-soft, var(--bg));
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .backup-info h4 {
            margin: 0 0 4px 0;
            font-size: 15px;
        }

        .backup-info p {
            margin: 0;
            font-size: 12px;
            color: var(--muted);
        }

        .backup-actions {
            display: flex;
            gap: 8px;
        }

        .progress-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
        }

        .progress-overlay.active {
            display: flex;
        }

        .progress-box {
            background: var(--card);
            padding: 40px;
            border-radius: 12px;
            text-align: center;
            max-width: 400px;
        }

        .spinner {
            border: 4px solid var(--line);
            border-top: 4px solid var(--custom-primary);
            border-radius: 50%;
            width: 60px;
            height: 60px;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .alert-info {
            background: var(--custom-primary-soft-2, #dbeafe);
            border-left: 4px solid var(--custom-primary, #2563eb);
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            gap: 12px;
        }

        .alert-info .material-icons {
            color: var(--custom-primary, #2563eb);
        }

        .alert-warning {
            background: #fef3c7;
            border-left: 4px solid #f59e0b;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            gap: 12px;
        }

        .alert-success {
            background: #d1fae5;
            border-left: 4px solid #10b981;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            gap: 12px;
        }

        .preflight-card {
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 16px;
            margin: 18px 0;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            background: var(--card);
        }

        .preflight-card-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }

        .preflight-card-icon .material-icons {
            font-size: 22px;
        }

        .preflight-main {
            min-width: 0;
            width: 100%;
        }

        .preflight-card strong {
            display: block;
            margin-bottom: 4px;
        }

        .preflight-card p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
        }

        .preflight-ok {
            border-color: #86efac;
            background: #f0fdf4;
        }

        .preflight-ok .preflight-card-icon {
            background: #dcfce7;
            color: #15803d;
        }

        .preflight-blocked {
            border-color: #fecaca;
            background: #fff1f2;
        }

        .preflight-blocked .preflight-card-icon {
            background: #fee2e2;
            color: #dc2626;
        }

        .preflight-loading {
            border-color: var(--custom-primary-border, var(--line));
            background: var(--custom-primary-soft, var(--bg));
        }

        .preflight-loading .preflight-card-icon {
            background: var(--custom-primary-soft-2, #dbeafe);
            color: var(--custom-primary, #2563eb);
        }

        .preflight-metrics {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 12px 0;
        }

        .preflight-metrics span {
            padding: 7px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.72);
            border: 1px solid var(--line);
            font-size: 12px;
            color: var(--text);
        }

        .preflight-issues {
            display: grid;
            gap: 8px;
            margin-top: 12px;
        }

        .preflight-issue {
            border: 1px solid var(--line);
            background: rgba(255, 255, 255, 0.82);
            border-radius: 10px;
            padding: 10px 12px;
        }

        .preflight-issue div {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: baseline;
        }

        .preflight-issue strong {
            margin: 0;
            font-size: 13px;
        }

        .preflight-issue span {
            color: var(--muted);
            font-size: 12px;
            word-break: break-all;
        }

        .preflight-issue p {
            margin-top: 4px;
        }

        .preflight-issue.is-blocking {
            border-left: 4px solid #ef4444;
        }

        .preflight-issue.is-warning {
            border-left: 4px solid #f59e0b;
        }

        .preflight-commands {
            margin-top: 12px;
        }

        .preflight-commands summary {
            cursor: pointer;
            font-weight: 700;
            color: var(--text);
        }

        .preflight-commands pre {
            white-space: pre-wrap;
            word-break: break-word;
            background: #0f172a;
            color: #e2e8f0;
            border-radius: 10px;
            padding: 12px;
            font-size: 12px;
            line-height: 1.5;
            overflow: auto;
        }
    </style>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body>
    <?php require_once 'includes/components/sidebar.php'; ?>

    <button type="button" class="theme-toggle theme-toggle-home" data-theme-toggle aria-label="Alternar tema">
        <span class="material-icons" data-theme-icon>dark_mode</span>
        <span data-theme-label>Escuro</span>
    </button>

    <main class="modular-container">
        <div class="page-header">
            <div class="page-header-content">
                <h1>
                    <span class="material-icons">build_circle</span>
                    Atualização Modular do Sistema
                </h1>
                <p class="page-header-subtitle">
                    Detecte mudanças, selecione módulos e atualize com segurança
                </p>
            </div>
            <div class="page-header-actions">
                <a href="admin.php" class="page-header-back-btn">
                    <span class="material-icons">arrow_back</span>
                    Voltar
                </a>
            </div>
        </div>

        <!-- Step Indicator -->
        <div class="step-indicator">
            <div class="step-item" id="step-ind-1">
                <div class="step-number">1</div>
                <div class="step-content">
                    <h3>Detectar Mudanças</h3>
                    <p>Analisar diferenças entre versões</p>
                </div>
            </div>
            <div class="step-item" id="step-ind-2">
                <div class="step-number">2</div>
                <div class="step-content">
                    <h3>Selecionar Módulos</h3>
                    <p>Escolher o que atualizar</p>
                </div>
            </div>
            <div class="step-item" id="step-ind-3">
                <div class="step-number">3</div>
                <div class="step-content">
                    <h3>Preview</h3>
                    <p>Revisar mudanças</p>
                </div>
            </div>
            <div class="step-item" id="step-ind-4">
                <div class="step-number">4</div>
                <div class="step-content">
                    <h3>Aplicar</h3>
                    <p>Executar atualização</p>
                </div>
            </div>
        </div>

        <!-- Backups e restauração ficam disponíveis antes de qualquer nova aplicação -->
        <div class="card-modular" id="backupsSection">
            <div class="backup-toolbar">
                <div>
                    <div class="card-modular-title" style="margin-bottom: 2px;">
                        <span class="material-icons">restore</span>
                        Backups e restauração
                    </div>
                    <p>Consulte backups criados antes das atualizações e restaure a versão anterior quando precisar desfazer uma aplicação.</p>
                </div>
                <button class="btn-modular btn-secondary-mod" onclick="showBackups()">
                    <span class="material-icons">history</span>
                    Carregar backups
                </button>
            </div>

            <div class="backup-list" id="backupList">
                <p style="margin: 0; color: var(--muted);">Clique em Carregar backups para listar os pontos de restauração disponíveis.</p>
            </div>
        </div>

        <!-- Step 1: Detect Changes -->
        <div class="step-panel active" id="step-1">
            <div class="card-modular">
                <div class="card-modular-title">
                    <span class="material-icons">upload_file</span>
                    Enviar Pacote de Atualização
                </div>

                <div class="alert-info">
                    <span class="material-icons">info</span>
                    <div>
                        <strong>Instruções:</strong> Envie o pacote oficial (.zip) gerado no ambiente de desenvolvimento.
                        O sistema irá extrair, validar e comparar com a versão atual para detectar todas as mudanças.
                    </div>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 600;">Pacote Oficial de Atualização (.zip):</label>
                    <div style="position: relative;">
                        <input type="file" id="updatePackage" accept=".zip" style="display: none;" onchange="handlePackageSelection(this)">
                        <button type="button" class="btn-modular btn-secondary-mod" onclick="document.getElementById('updatePackage').click()" style="width: 100%; justify-content: center;">
                            <span class="material-icons">upload_file</span>
                            Selecionar arquivo .zip
                        </button>
                    </div>
                    <small style="color: var(--muted); display: block; margin-top: 6px;">
                        Arquivo gerado em: <strong>Painel de Administração → Check servidor → Atualização de Sistema → Gerar pacote oficial</strong>
                    </small>
                    <div id="packageInfo" style="margin-top: 12px; display: none;">
                    <div style="background: var(--custom-primary-soft-2, #dbeafe); padding: 12px; border-radius: 8px; border-left: 4px solid var(--custom-primary, #3b82f6);">
                            <strong style="color: #1e40af;">Arquivo selecionado:</strong>
                            <p id="packageFileName" style="margin: 4px 0 0 0; color: #1e3a8a;"></p>
                        </div>
                    </div>
                </div>

                <button class="btn-modular btn-primary-mod" onclick="detectChanges()" id="btnDetectChanges" disabled>
                    <span class="material-icons">sync</span>
                    Analisar Pacote
                </button>
            </div>
        </div>

        <!-- Step 2: Select Modules -->
        <div class="step-panel" id="step-2">
            <div class="card-modular">
                <div class="card-modular-title">
                    <span class="material-icons">check_box</span>
                    Selecionar Módulos para Atualização
                </div>

                <div class="alert-warning">
                    <span class="material-icons">warning</span>
                    <div>
                        <strong>Atenção:</strong> Selecione apenas os módulos que deseja atualizar.
                        Módulos não selecionados permanecerão na versão atual.
                    </div>
                </div>

                <div style="margin-bottom: 16px; display: flex; gap: 12px;">
                    <button class="btn-modular btn-secondary-mod" onclick="selectAllModules()">
                        <span class="material-icons">select_all</span>
                        Selecionar Todos
                    </button>
                    <button class="btn-modular btn-secondary-mod" onclick="deselectAllModules()">
                        <span class="material-icons">deselect</span>
                        Desmarcar Todos
                    </button>
                </div>

                <div class="module-grid" id="moduleGrid"></div>

                <div class="actions-bar">
                    <button class="btn-modular btn-secondary-mod" onclick="goToStep(1)">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </button>
                    <button class="btn-modular btn-primary-mod" onclick="goToStep(3)">
                        Continuar
                        <span class="material-icons">arrow_forward</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Step 3: Preview -->
        <div class="step-panel" id="step-3">
            <div class="card-modular">
                <div class="card-modular-title">
                    <span class="material-icons">preview</span>
                    Preview das Mudanças
                </div>

                <div id="previewContent"></div>

                <div class="actions-bar">
                    <button class="btn-modular btn-secondary-mod" onclick="goToStep(2)">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </button>
                    <button class="btn-modular btn-success-mod" onclick="applyUpdate()" id="btnApplyUpdate">
                        <span class="material-icons">check_circle</span>
                        <span data-apply-label>Aplicar Atualização</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Step 4: Result -->
        <div class="step-panel" id="step-4">
            <div class="card-modular">
                <div class="card-modular-title">
                    <span class="material-icons">task_alt</span>
                    Resultado da Atualização
                </div>

                <div id="resultContent"></div>

                <div class="actions-bar">
                    <button class="btn-modular btn-primary-mod" onclick="location.reload()">
                        <span class="material-icons">refresh</span>
                        Iniciar nova análise
                    </button>
                    <button class="btn-modular btn-secondary-mod" onclick="showBackups()">
                        <span class="material-icons">history</span>
                        Ver pontos de restauração
                    </button>
                </div>
            </div>
        </div>

    </main>

    <!-- Progress Overlay -->
    <div class="progress-overlay" id="progressOverlay">
        <div class="progress-box">
            <div class="spinner"></div>
            <h3 id="progressText">Processando...</h3>
            <p id="progressSubtext" style="color: var(--muted); margin-top: 10px;"></p>
        </div>
    </div>

    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/home.js"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script src="includes/js/confirm-dialog.js?v=<?= ver('includes/js/confirm-dialog.js') ?>"></script>
    <script src="includes/js/modular-update.js?v=<?= ver('includes/js/modular-update.js') ?>"></script>

</body>
</html>


