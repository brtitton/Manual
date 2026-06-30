<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/environment.php';
security_require_login_redirect('Index.php');
header('Content-Type: text/html; charset=UTF-8');

// Apenas desenvolvedores
if (($_SESSION['user_level'] ?? '') !== 'dev') {
    header('Location: home.php');
    exit;
}

$userId = $_SESSION['user_id'] ?? 0;
$userNome = 'Usuário';
$userCargo = 'Desenvolvedor';
$userFoto = 'includes/logos/profile-img.png';

require_once 'includes/config/database.php';
$db = new Database();
$conn = $db->getConnection();

if ($conn && $userId > 0) {
    try {
        $stmt = $conn->prepare("SELECT nome, cargo, foto FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $userNome = $result['nome'] ?? $userNome;
            $userCargo = $result['cargo'] ?? $userCargo;
            $userFoto = !empty($result['foto']) ? $result['foto'] : $userFoto;
        }
    } catch (Exception $e) {
        // mantém padrão
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exportação de Projeto/Banco de Dados - GLPI</title>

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
        .export-container {
            padding: 30px;
            max-width: 1200px;
            margin: 0 auto;
        }

        body.export-project-page main {
            margin-left: 0;
            padding: 30px 24px;
            width: 100%;
        }

        .export-options {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
        }

        .export-section-title {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 8px;
            color: var(--text);
        }

        .export-section-title .material-icons {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #eaf4ff;
            color: var(--custom-primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .export-section-description {
            color: var(--muted);
            margin: 0 0 18px 46px;
            font-size: 14px;
            line-height: 1.5;
        }

        .export-option {
            display: flex;
            align-items: center;
            padding: 16px;
            margin-bottom: 12px;
            background: var(--bg);
            border: 1px solid var(--line);
            border-radius: 8px;
        }

        .export-option input[type="checkbox"] {
            margin-right: 12px;
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .export-option input[type="radio"] {
            margin-right: 12px;
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .export-option-label {
            flex: 1;
        }

        .export-option-label strong {
            display: block;
            font-size: 16px;
            color: var(--text);
            margin-bottom: 4px;
        }

        .export-option-label small {
            color: var(--muted);
            font-size: 13px;
        }

        .btn-export {
            background: var(--custom-gradient);
            color: white;
            border: none;
            padding: 14px 28px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s ease;
        }

        .btn-export:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
            filter: brightness(1.05);
        }

        .btn-export:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }

        .exports-list {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 24px;
        }

        .export-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px;
            background: var(--bg);
            border: 1px solid var(--line);
            border-radius: 8px;
            margin-bottom: 12px;
        }

        .export-item-info {
            flex: 1;
        }

        .export-item-name {
            font-weight: 600;
            color: var(--text);
            margin-bottom: 4px;
        }

        .export-item-meta {
            font-size: 13px;
            color: var(--muted);
        }

        .export-item-actions {
            display: flex;
            gap: 8px;
        }

        .btn-download, .btn-delete {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }

        .btn-download {
            background: var(--custom-primary);
            color: white;
        }

        .btn-download:hover {
            background: var(--custom-primary-dark);
            transform: translateY(-1px);
        }

        .btn-delete {
            background: #ef4444;
            color: white;
        }

        .btn-delete:hover {
            background: #dc2626;
        }

        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }

        .loading-overlay.active {
            display: flex;
        }

        .loading-box {
            background: var(--card);
            padding: 40px;
            border-radius: 12px;
            text-align: center;
            max-width: 400px;
        }

        .spinner {
            border: 4px solid rgba(16, 185, 129, 0.1);
            border-top: 4px solid #10b981;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .export-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 16px;
            margin-top: 20px;
            padding: 20px;
            background: var(--bg);
            border-radius: 8px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: var(--custom-primary);
        }

        /* Accordions */
        .accordion-container {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            margin-bottom: 20px;
            overflow: hidden;
        }

        .accordion-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 24px;
            background: var(--bg);
            cursor: pointer;
            transition: all 0.3s ease;
            border-bottom: 1px solid transparent;
        }

        .accordion-header:hover {
            background: var(--line);
        }

        .accordion-header.active {
            background: var(--custom-gradient);
            border-bottom-color: rgba(255, 255, 255, 0.2);
        }

        .accordion-header.active .accordion-title-wrapper {
            color: white;
        }

        .accordion-header.active .accordion-title-wrapper .material-icons {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }

        .accordion-header.active .accordion-description {
            color: rgba(255, 255, 255, 0.9);
        }

        .accordion-header.active .accordion-icon {
            color: white;
        }

        .accordion-title-wrapper {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
            transition: color 0.3s ease;
        }

        .accordion-title-wrapper .material-icons {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: var(--custom-primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            transition: all 0.3s ease;
        }

        .accordion-title-content {
            flex: 1;
        }

        .accordion-title-content h3 {
            font-size: 18px;
            font-weight: 700;
            margin: 0 0 4px 0;
            color: var(--text);
        }

        .accordion-header.active .accordion-title-content h3 {
            color: white;
        }

        .accordion-description {
            font-size: 14px;
            color: var(--muted);
            margin: 0;
            transition: color 0.3s ease;
        }

        .accordion-icon {
            font-size: 28px;
            color: var(--muted);
            transition: all 0.3s ease;
        }

        .accordion-header.active .accordion-icon {
            transform: rotate(180deg);
        }

        .accordion-body {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.4s ease;
        }

        .accordion-body.active {
            max-height: 3000px;
        }

        .accordion-content {
            padding: 24px;
        }

        .export-section-separator {
            height: 1px;
            background: var(--line);
            margin: 24px 0;
        }

        .stat-label {
            font-size: 13px;
            color: var(--muted);
            margin-top: 4px;
        }

        .database-export-result {
            display: none;
            margin-top: 20px;
            padding: 18px;
            border: 1px solid #bfdbfe;
            background: #eff6ff;
            border-radius: 12px;
        }

        .database-export-result.active {
            display: block;
        }

        .database-export-result strong {
            display: block;
            color: #0f172a;
            margin-bottom: 6px;
        }

        .database-export-result p {
            color: #475569;
            margin: 0 0 14px;
        }
    </style>
</head>
<body class="<?php echo htmlspecialchars(app_environment_body_class('export-project-page'), ENT_QUOTES, 'UTF-8'); ?>">
    <main>
        <div class="export-container">
            <div class="page-header">
                <div class="page-header-content">
                    <h1>Exportação de Projeto/Banco de Dados</h1>
                    <p>Gere pacotes técnicos do projeto e arquivos SQL do banco de dados.</p>
                </div>
                <div class="page-header-actions">
                    <a href="admin.php" class="btn-back">
                        <span class="material-icons">arrow_back</span>
                        Voltar
                    </a>
                </div>
            </div>

            <!-- ACCORDION 1: Exportação de Projeto -->
            <div class="accordion-container">
                <div class="accordion-header" onclick="toggleAccordion(this)">
                    <div class="accordion-title-wrapper">
                        <span class="material-icons">archive</span>
                        <div class="accordion-title-content">
                            <h3>1. Exportação de Projeto</h3>
                            <p class="accordion-description">Gere um pacote ZIP com a estrutura completa do projeto</p>
                        </div>
                    </div>
                    <span class="material-icons accordion-icon">expand_more</span>
                </div>
                <div class="accordion-body">
                    <div class="accordion-content">
                        <div class="export-option">
                            <input type="checkbox" id="include-vendor" checked>
                            <div class="export-option-label">
                                <strong>Incluir diretório vendor/</strong>
                                <small>Inclui todas as dependências do Composer (~50MB). Se desmarcado, será necessário executar "composer install" após restauração.</small>
                            </div>
                        </div>

                        <div style="margin-top: 24px;">
                            <button class="btn-export" onclick="exportProject()">
                                <span class="material-icons">archive</span>
                                Exportar Projeto
                            </button>
                        </div>

                        <div id="export-stats" class="export-stats" style="display: none;"></div>

                        <!-- ARQUIVOS GERADOS DE PROJETO -->
                        <div class="export-section-separator"></div>
                        <h4 style="font-size: 16px; font-weight: 700; color: var(--text); margin: 24px 0 16px 0; display: flex; align-items: center; gap: 8px;">
                            <span class="material-icons" style="font-size: 20px; color: var(--custom-primary);">folder_zip</span>
                            Arquivos Gerados
                        </h4>
                        <div id="project-exports-list">
                            <p style="text-align: center; color: var(--muted); padding: 20px;">Nenhum arquivo gerado ainda</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ACCORDION 2: Exportação de Banco de Dados -->
            <div class="accordion-container">
                <div class="accordion-header" onclick="toggleAccordion(this)">
                    <div class="accordion-title-wrapper">
                        <span class="material-icons">storage</span>
                        <div class="accordion-title-content">
                            <h3>2. Exportação de Banco de Dados</h3>
                            <p class="accordion-description">Exporte estrutura, dados ou dump completo do banco</p>
                        </div>
                    </div>
                    <span class="material-icons accordion-icon">expand_more</span>
                </div>
                <div class="accordion-body">
                    <div class="accordion-content">
                        <label class="export-option">
                            <input type="radio" name="database-export-mode" value="structure">
                            <div class="export-option-label">
                                <strong>Somente estrutura</strong>
                                <small>Gera tabelas, índices e definições sem registros. Ideal para análise e comparação de versões.</small>
                            </div>
                        </label>

                        <label class="export-option">
                            <input type="radio" name="database-export-mode" value="data">
                            <div class="export-option-label">
                                <strong>Somente dados</strong>
                                <small>Gera comandos INSERT sem DROP/CREATE de tabelas. Útil para conferência ou carga controlada.</small>
                            </div>
                        </label>

                        <label class="export-option">
                            <input type="radio" name="database-export-mode" value="full" checked>
                            <div class="export-option-label">
                                <strong>Estrutura + dados</strong>
                                <small>Gera o dump completo do banco no padrão oficial utf8mb4_general_ci.</small>
                            </div>
                        </label>

                        <div style="margin-top: 24px;">
                            <button class="btn-export" onclick="exportDatabase()">
                                <span class="material-icons">storage</span>
                                Exportar Banco de Dados
                            </button>
                        </div>

                        <div id="database-export-result" class="database-export-result"></div>

                        <!-- ARQUIVOS GERADOS DE BANCO -->
                        <div class="export-section-separator"></div>
                        <h4 style="font-size: 16px; font-weight: 700; color: var(--text); margin: 24px 0 16px 0; display: flex; align-items: center; gap: 8px;">
                            <span class="material-icons" style="font-size: 20px; color: var(--custom-primary);">folder</span>
                            Arquivos Gerados
                        </h4>
                        <div id="database-exports-list">
                            <p style="text-align: center; color: var(--muted); padding: 20px;">Nenhum arquivo gerado ainda</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <div id="loading-overlay" class="loading-overlay">
        <div class="loading-box">
            <div class="spinner"></div>
            <h3 id="loading-title" style="margin: 0 0 10px 0; color: var(--text);">Exportando...</h3>
            <p id="loading-description" style="margin: 0; color: var(--muted);">Isso pode levar alguns minutos</p>
        </div>
    </div>

    <script src="includes/js/home.js"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
    <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
    <script src="includes/js/confirm-dialog.js?v=<?= ver('includes/js/confirm-dialog.js') ?>"></script>
    <script>
        // Toggle Accordion (permite múltiplos abertos)
        function toggleAccordion(header) {
            const accordionBody = header.nextElementSibling;
            const isActive = header.classList.contains('active');

            // Toggle apenas o atual (permite múltiplos abertos)
            if (isActive) {
                header.classList.remove('active');
                accordionBody.classList.remove('active');
            } else {
                header.classList.add('active');
                accordionBody.classList.add('active');
            }
        }
    </script>
    <script>
        async function exportProject() {
            const includeVendor = document.getElementById('include-vendor').checked ? '1' : '0';

            setLoadingText('Exportando projeto...', 'Aguarde enquanto o pacote ZIP é gerado.');
            document.getElementById('loading-overlay').classList.add('active');

            try {
                const formData = new FormData();
                formData.append('action', 'export');
                formData.append('include_vendor', includeVendor);
                formData.append('csrf_token', window.CSRF_TOKEN || '');

                const response = await fetch('includes/api/admin/export_project.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    showToast('Projeto exportado com sucesso!', 'success');
                    displayStats(result.data.stats, result.data.size_formatted);
                    loadExports();
                } else {
                    showToast(result.message || 'Erro ao exportar projeto', 'error');
                }
            } catch (error) {
                console.error('Erro:', error);
                showToast('Erro ao processar exportação', 'error');
            } finally {
                document.getElementById('loading-overlay').classList.remove('active');
            }
        }

        function setLoadingText(title, description) {
            document.getElementById('loading-title').textContent = title;
            document.getElementById('loading-description').textContent = description;
        }

        function displayStats(stats, sizeFormatted) {
            const statsDiv = document.getElementById('export-stats');
            statsDiv.style.display = 'grid';
            statsDiv.innerHTML = `
                <div class="stat-item">
                    <div class="stat-value">${stats.total_files}</div>
                    <div class="stat-label">Arquivos</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">${stats.total_dirs}</div>
                    <div class="stat-label">Diretórios</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">${stats.empty_dirs_preserved}</div>
                    <div class="stat-label">Dirs Vazios Preservados</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">${sizeFormatted}</div>
                    <div class="stat-label">Tamanho do ZIP</div>
                </div>
            `;
        }

        async function exportDatabase() {
            const selected = document.querySelector('input[name="database-export-mode"]:checked');
            const mode = selected ? selected.value : 'full';
            const resultBox = document.getElementById('database-export-result');

            setLoadingText('Exportando banco de dados...', 'Aguarde enquanto o arquivo SQL é gerado.');
            document.getElementById('loading-overlay').classList.add('active');

            try {
                const formData = new FormData();
                formData.append('mode', mode);
                formData.append('csrf_token', window.CSRF_TOKEN || '');

                const response = await fetch('includes/api/admin/admin_database_export.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (!result.success) {
                    showToast(result.message || 'Erro ao exportar banco de dados', 'error');
                    return;
                }

                // Ocultar o resultado inline (não é mais usado)
                resultBox.classList.remove('active');
                resultBox.innerHTML = '';

                // Toast de sucesso
                showToast('Banco de dados exportado com sucesso!', 'success');

                // Recarregar lista de exports (igual ao projeto)
                loadExports();
            } catch (error) {
                console.error('Erro:', error);
                showToast('Erro ao processar exportação do banco', 'error');
            } finally {
                document.getElementById('loading-overlay').classList.remove('active');
            }
        }

        function downloadDatabaseExport(encodedFilename) {
            if (!encodedFilename) return;
            window.location.href = `includes/api/admin/admin_database_export.php?download=${encodedFilename}`;
        }

        function renderExportList(items, containerId, isDatabase) {
            const div = document.getElementById(containerId);
            if (!div) return;
            if (!items || items.length === 0) {
                div.innerHTML = `<p style="text-align: center; color: var(--muted); padding: 20px;">${isDatabase ? 'Nenhum banco exportado ainda' : 'Nenhum projeto exportado ainda'}</p>`;
                return;
            }
            div.innerHTML = items.map(exp => `
                <div class="export-item">
                    <div class="export-item-info">
                        <div class="export-item-name">${exp.filename}</div>
                        <div class="export-item-meta">
                            ${exp.size_formatted} • Criado em ${exp.created_at}
                        </div>
                    </div>
                    <div class="export-item-actions">
                        <button class="btn-download" onclick="${isDatabase ? 'downloadDatabaseExport' : 'downloadExport'}('${encodeURIComponent(exp.filename)}')">
                            <span class="material-icons" style="font-size: 18px;">download</span>
                            Download
                        </button>
                        <button class="btn-delete" onclick="${isDatabase ? 'deleteDatabaseExport' : 'deleteExport'}('${exp.filename}')">
                            <span class="material-icons" style="font-size: 18px;">delete</span>
                            Excluir
                        </button>
                    </div>
                </div>
            `).join('');
        }

        async function loadExports() {
            try {
                // Carregar projetos e bancos em paralelo
                const [projRes, dbRes] = await Promise.all([
                    fetch('includes/api/admin/export_project.php?action=list'),
                    fetch('includes/api/admin/admin_database_export.php?action=list'),
                ]);

                const projResult = await projRes.json();
                const dbResult   = await dbRes.json();

                renderExportList(projResult.success ? projResult.data : [], 'project-exports-list', false);
                renderExportList(dbResult.success   ? dbResult.data   : [], 'database-exports-list', true);

            } catch (error) {
                console.error('Erro ao carregar exports:', error);
                showToast('Erro ao carregar lista de exports', 'error');
            }
        }

        function downloadExport(encodedFilename) {
            window.location.href = `includes/api/admin/export_project.php?action=download&file=${encodedFilename}`;
        }

        async function deleteExport(filename) {
            const confirmed = await confirmDialog({
                type: 'danger',
                title: 'Excluir export de projeto?',
                message: 'Esta ação não pode ser desfeita. O arquivo ZIP será permanentemente removido.',
                details: filename,
                confirmText: 'Excluir',
                cancelText: 'Cancelar'
            });
            if (!confirmed) return;
            try {
                const formData = new FormData();
                formData.append('action', 'delete');
                formData.append('file', filename);
                formData.append('csrf_token', window.CSRF_TOKEN || '');
                const response = await fetch('includes/api/admin/export_project.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    showToast('Export excluído com sucesso', 'success');
                    loadExports();
                } else {
                    showToast(result.message || 'Erro ao excluir', 'error');
                }
            } catch (error) {
                console.error('Erro:', error);
                showToast('Erro ao excluir export', 'error');
            }
        }

        async function deleteDatabaseExport(filename) {
            const confirmed = await confirmDialog({
                type: 'danger',
                title: 'Excluir export de banco de dados?',
                message: 'Esta ação não pode ser desfeita. O arquivo SQL será permanentemente removido.',
                details: filename,
                confirmText: 'Excluir',
                cancelText: 'Cancelar'
            });
            if (!confirmed) return;
            try {
                const formData = new FormData();
                formData.append('action', 'delete');
                formData.append('file', filename);
                formData.append('csrf_token', window.CSRF_TOKEN || '');
                const response = await fetch('includes/api/admin/admin_database_export.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    showToast('Export excluído com sucesso', 'success');
                    loadExports();
                } else {
                    showToast(result.message || 'Erro ao excluir', 'error');
                }
            } catch (error) {
                console.error('Erro:', error);
                showToast('Erro ao excluir export de banco', 'error');
            }
        }

        // Carregar exports ao iniciar
        loadExports();
    </script>
</body>
</html>


