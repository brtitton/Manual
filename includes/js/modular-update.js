// Sistema de Atualização Modular - JavaScript

let currentStep = 1;
let modulesData = {};
let selectedModules = [];
let detectedChanges = {};
let updatePackageFile = null;
let preflightData = null;

function modularDebug(label, payload = null, level = 'log') {
    const prefix = '[modular-update]';
    const method = console[level] ? level : 'log';

    if (payload !== null && payload !== undefined) {
        console[method](prefix, label, payload);
    } else {
        console[method](prefix, label);
    }
}

function appendCsrf(formData) {
    if (window.CSRF_TOKEN) {
        formData.append('csrf_token', window.CSRF_TOKEN);
    }
    return formData;
}

async function readApiResponse(response) {
    const raw = await response.text();
    let data = null;

    try {
        data = raw ? JSON.parse(raw) : {};
    } catch (error) {
        const snippet = raw ? raw.replace(/\s+/g, ' ').slice(0, 220) : 'sem conteudo';
        throw new Error(`Resposta invalida do servidor (${response.status}): ${snippet}`);
    }

    if (!response.ok || data.success === false) {
        const error = new Error(data.message || `Erro HTTP ${response.status}`);
        error.status = response.status;
        error.payload = data;
        error.diagnosticCode = data.diagnostic_code || null;
        error.diagnostics = data.diagnostics || [];
        throw error;
    }

    return data;
}

function renderApiError(error, fallbackMessage) {
    const payload = error && error.payload ? error.payload : null;
    const diagnosticCode = error && error.diagnosticCode ? error.diagnosticCode : (payload && payload.diagnostic_code ? payload.diagnostic_code : '');
    const diagnostics = error && error.diagnostics ? error.diagnostics : (payload && payload.diagnostics ? payload.diagnostics : []);
    const message = error && error.message ? error.message : fallbackMessage;

    if (payload || diagnostics.length) {
        console.groupCollapsed('[modular-update] Falha na API');
        console.error('Mensagem:', message);
        if (diagnosticCode) console.info('Código diagnóstico:', diagnosticCode);
        if (payload) console.info('Resposta:', payload);
        if (diagnostics.length) console.table(diagnostics.flatMap(item => {
            if (item.candidates) return item.candidates;
            if (item.directory) return [item.directory];
            return [item];
        }));
        console.groupEnd();
    } else {
        console.error('[modular-update] Erro:', error);
    }

    return diagnosticCode ? `${message} (código: ${diagnosticCode})` : message;
}

// Navegação entre steps
function goToStep(step) {
    // Validações
    if (step === 2 && Object.keys(modulesData).length === 0) {
        showToast('Detecte as mudanças primeiro', 'warning');
        return;
    }

    if (step === 3 && selectedModules.length === 0) {
        showToast('Selecione pelo menos um módulo', 'warning');
        return;
    }

    // Ocultar todos os steps
    document.querySelectorAll('.step-panel').forEach(panel => {
        panel.classList.remove('active');
    });

    document.querySelectorAll('.step-item').forEach(item => {
        item.classList.remove('active', 'completed');
    });

    // Mostrar step atual
    const currentPanel = document.getElementById(`step-${step}`);
    const currentIndicator = document.getElementById(`step-ind-${step}`);
    if (currentPanel) currentPanel.classList.add('active');
    if (currentIndicator) currentIndicator.classList.add('active');

    // Marcar steps anteriores como completos
    for (let i = 1; i < step; i++) {
        const previousIndicator = document.getElementById(`step-ind-${i}`);
        if (previousIndicator) previousIndicator.classList.add('completed');
    }

    currentStep = step;

    // Ações específicas de cada step
    if (step === 3) {
        renderPreview();
        runPreflightPermissions();
    }
}

// Handler para seleção de arquivo
function handlePackageSelection(input) {
    const file = input.files[0];

    if (!file) {
        document.getElementById('packageInfo').style.display = 'none';
        document.getElementById('btnDetectChanges').disabled = true;
        updatePackageFile = null;
        return;
    }

    if (!file.name.endsWith('.zip')) {
        showToast('Por favor, selecione um arquivo .zip', 'error');
        input.value = '';
        return;
    }

    updatePackageFile = file;
    document.getElementById('packageFileName').textContent = file.name + ' (' + formatFileSize(file.size) + ')';
    document.getElementById('packageInfo').style.display = 'block';
    document.getElementById('btnDetectChanges').disabled = false;
}

// Detectar mudanças
async function detectChanges() {
    if (!updatePackageFile) {
        showToast('Selecione um pacote de atualização', 'error');
        return;
    }

    showProgress('Analisando pacote...', 'Extraindo e comparando arquivos');
    modularDebug('detect_changes iniciado', {
        file: updatePackageFile.name,
        size: updatePackageFile.size
    });

    try {
        const formData = new FormData();
        formData.append('action', 'detect_changes');
        formData.append('update_package', updatePackageFile);
        appendCsrf(formData);

        const response = await fetch('includes/api/admin/modular_update_api.php', {
            method: 'POST',
            body: formData
        });

        const data = await readApiResponse(response);
        modularDebug('detect_changes concluído', data.data);

        hideProgress();

        if (data.success) {
            modulesData = data.data.modules;
            detectedChanges = data.data;

            showToast(`${data.data.total_changes} mudanças detectadas em ${Object.keys(modulesData).length} módulos`, 'success');

            renderModuleGrid();
            goToStep(2);
        }
    } catch (error) {
        hideProgress();
        showToast(renderApiError(error, 'Erro ao detectar mudanças'), 'error');
    }
}

// Renderizar grid de módulos
function renderModuleGrid() {
    const grid = document.getElementById('moduleGrid');

    if (Object.keys(modulesData).length === 0) {
        grid.innerHTML = '<p style="text-align: center; padding: 40px; color: var(--muted);">Nenhuma mudança detectada</p>';
        return;
    }

    grid.innerHTML = Object.entries(modulesData).map(([moduleName, moduleData]) => {
        const color = getModuleColor(moduleName);

        return `
            <div class="module-card" data-module="${moduleName}" onclick="toggleModule('${moduleName}')">
                <input type="checkbox" class="module-checkbox" id="check-${moduleName}" />
                <div class="module-card-header">
                    <div class="module-icon" style="background: ${color};">
                        <span class="material-icons">${moduleData.icon}</span>
                    </div>
                    <div>
                        <div class="module-title">${moduleData.name}</div>
                        <div class="module-description">${moduleData.description}</div>
                    </div>
                </div>
                <div class="module-stats">
                    ${moduleData.stats.new > 0 ? `<span class="stat-badge new">+${moduleData.stats.new} novo(s)</span>` : ''}
                    ${moduleData.stats.modified > 0 ? `<span class="stat-badge modified">~${moduleData.stats.modified} modificado(s)</span>` : ''}
                    ${moduleData.stats.deleted > 0 ? `<span class="stat-badge deleted">-${moduleData.stats.deleted} deletado(s)</span>` : ''}
                </div>
            </div>
        `;
    }).join('');
}

// Toggle seleção de módulo
function toggleModule(moduleName) {
    const card = document.querySelector(`.module-card[data-module="${moduleName}"]`);
    const checkbox = document.getElementById(`check-${moduleName}`);

    if (selectedModules.includes(moduleName)) {
        selectedModules = selectedModules.filter(m => m !== moduleName);
        card.classList.remove('selected');
        checkbox.checked = false;
    } else {
        selectedModules.push(moduleName);
        card.classList.add('selected');
        checkbox.checked = true;
    }
}

// Selecionar todos os módulos
function selectAllModules() {
    selectedModules = Object.keys(modulesData);

    document.querySelectorAll('.module-card').forEach(card => {
        card.classList.add('selected');
    });

    document.querySelectorAll('.module-checkbox').forEach(checkbox => {
        checkbox.checked = true;
    });

    showToast(`${selectedModules.length} módulos selecionados`, 'info');
}

// Desmarcar todos os módulos
function deselectAllModules() {
    selectedModules = [];

    document.querySelectorAll('.module-card').forEach(card => {
        card.classList.remove('selected');
    });

    document.querySelectorAll('.module-checkbox').forEach(checkbox => {
        checkbox.checked = false;
    });

    showToast('Seleção limpa', 'info');
}

// Renderizar preview
function renderPreview() {
    const previewContent = document.getElementById('previewContent');
    preflightData = null;
    updateApplyButtonState(false, 'Validando permissões...');

    if (selectedModules.length === 0) {
        previewContent.innerHTML = '<p style="text-align: center; padding: 40px; color: var(--muted);">Nenhum módulo selecionado</p>';
        return;
    }

    let totalNew = 0;
    let totalModified = 0;
    let totalDeleted = 0;

    selectedModules.forEach(moduleName => {
        const moduleData = modulesData[moduleName];
        totalNew += moduleData.stats.new;
        totalModified += moduleData.stats.modified;
        totalDeleted += moduleData.stats.deleted;
    });

    let html = `
        <div class="alert-info" style="margin-bottom: 20px;">
            <span class="material-icons">info</span>
            <div>
                <strong>Resumo da Atualização:</strong><br>
                ${selectedModules.length} módulo(s) selecionado(s) |
                ${totalNew} arquivo(s) novo(s) |
                ${totalModified} modificado(s) |
                ${totalDeleted} deletado(s)
            </div>
        </div>

        <div class="alert-warning" style="margin-bottom: 20px;">
            <span class="material-icons">warning</span>
            <div>
                <strong>Backup automático:</strong> Um backup completo será criado antes da atualização.
                Você poderá fazer rollback a qualquer momento.
            </div>
        </div>
    `;

    selectedModules.forEach(moduleName => {
        const moduleData = modulesData[moduleName];
        const color = getModuleColor(moduleName);

        html += `
            <div style="background: var(--bg); border-left: 4px solid ${color}; padding: 16px; border-radius: 8px; margin-bottom: 16px;">
                <h4 style="margin: 0 0 8px 0; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons" style="color: ${color};">${moduleData.icon}</span>
                    ${moduleData.description}
                </h4>
                <div style="font-size: 13px; color: var(--muted);">
                    <strong>${moduleData.total}</strong> arquivo(s) serão atualizados neste módulo
                </div>
            </div>
        `;
    });

    html += '<div id="preflightPermissionsReport"></div>';
    previewContent.innerHTML = html;
}

async function runPreflightPermissions() {
    const reportTarget = document.getElementById('preflightPermissionsReport');
    if (!reportTarget || selectedModules.length === 0) {
        return;
    }

    reportTarget.innerHTML = renderPreflightLoading();
    updateApplyButtonState(false, 'Validando permissões...');
    modularDebug('preflight_permissions iniciado', { selectedModules });

    try {
        const formData = new FormData();
        formData.append('action', 'preflight_permissions');
        formData.append('modules', JSON.stringify(selectedModules));
        appendCsrf(formData);

        const response = await fetch('includes/api/admin/modular_update_api.php', {
            method: 'POST',
            body: formData
        });

        const data = await readApiResponse(response);
        preflightData = data.data || null;
        modularDebug('preflight_permissions concluído', preflightData);

        reportTarget.innerHTML = renderPreflightReport(preflightData);
        updateApplyButtonState(!!(preflightData && preflightData.ok));
    } catch (error) {
        const message = renderApiError(error, 'Erro ao validar permissões');
        preflightData = error && error.payload && error.payload.preflight ? error.payload.preflight : null;
        reportTarget.innerHTML = preflightData ? renderPreflightReport(preflightData) : renderPreflightFailure(message);
        updateApplyButtonState(false);
    }
}

function renderPreflightLoading() {
    return `
        <div class="preflight-card preflight-loading">
            <div class="preflight-card-icon"><span class="material-icons">hourglass_top</span></div>
            <div>
                <strong>Validando permissões do servidor...</strong>
                <p>Conferindo diretórios de backup, logs, temporários e arquivos que serão atualizados.</p>
            </div>
        </div>
    `;
}

function renderPreflightFailure(message) {
    return `
        <div class="preflight-card preflight-blocked">
            <div class="preflight-card-icon"><span class="material-icons">error</span></div>
            <div>
                <strong>Não foi possível validar permissões</strong>
                <p>${escapeHtml(message)}</p>
            </div>
        </div>
    `;
}

function renderPreflightReport(report) {
    if (!report) {
        return renderPreflightFailure('Relatório de permissões indisponível.');
    }

    const blocking = report.blocking || [];
    const warnings = report.warnings || [];
    const summary = report.summary || {};
    const environment = report.environment || {};
    const commands = report.suggested_commands || [];
    const statusClass = report.ok ? 'preflight-ok' : 'preflight-blocked';
    const statusIcon = report.ok ? 'verified' : 'lock';
    const statusTitle = report.ok ? 'Permissões validadas' : 'Aplicação bloqueada por permissão';
    const statusText = report.ok
        ? 'O servidor permite criar backups e aplicar os arquivos dos módulos selecionados.'
        : 'Corrija as permissões abaixo antes de aplicar a atualização modular.';

    const issueItems = blocking.concat(warnings).slice(0, 12).map(item => `
        <div class="preflight-issue ${item.severity === 'blocking' ? 'is-blocking' : 'is-warning'}">
            <div>
                <strong>${escapeHtml(item.operation || 'operação')}</strong>
                <span>${escapeHtml(item.path || item.label || '')}</span>
            </div>
            <p>${escapeHtml(item.message || 'Permissão insuficiente.')}</p>
        </div>
    `).join('');

    const commandsHtml = commands.length ? `
        <details class="preflight-commands">
            <summary>Comandos sugeridos para Linux</summary>
            <pre>${escapeHtml(commands.join('\n'))}</pre>
        </details>
    ` : '';

    return `
        <div class="preflight-card ${statusClass}">
            <div class="preflight-card-icon"><span class="material-icons">${statusIcon}</span></div>
            <div class="preflight-main">
                <strong>${statusTitle}</strong>
                <p>${statusText}</p>
                <div class="preflight-metrics">
                    <span><b>${Number(summary.checked || 0)}</b> verificações</span>
                    <span><b>${Number(summary.blocking || 0)}</b> bloqueios</span>
                    <span><b>${Number(summary.warnings || 0)}</b> avisos</span>
                    <span>PHP: <b>${escapeHtml(environment.posix_user || environment.php_user || 'não identificado')}</b></span>
                </div>
                ${issueItems ? `<div class="preflight-issues">${issueItems}</div>` : ''}
                ${commandsHtml}
            </div>
        </div>
    `;
}

function updateApplyButtonState(enabled, label = null) {
    const button = document.getElementById('btnApplyUpdate');
    if (!button) return;
    button.disabled = !enabled;
    button.classList.toggle('is-disabled', !enabled);
    const textNode = button.querySelector('[data-apply-label]');
    if (textNode) {
        textNode.textContent = label || 'Aplicar Atualização';
    }
}

// Aplicar atualização
async function applyUpdate() {
    if (!preflightData || preflightData.ok !== true) {
        await runPreflightPermissions();
        if (!preflightData || preflightData.ok !== true) {
            showToast('Atualização bloqueada: corrija as permissões indicadas na validação.', 'error');
            return;
        }
    }

    const confirmed = await confirmDialog({
        type: 'warning',
        title: 'Confirmar Atualização',
        message: `Deseja aplicar a atualização em ${selectedModules.length} módulo(s)?`,
        details: 'Um backup será criado automaticamente. A operação pode levar alguns minutos.',
        confirmText: 'Sim, aplicar',
        cancelText: 'Cancelar'
    });

    if (!confirmed) return;

    showProgress('Aplicando atualização...', 'Criando backup e copiando arquivos');
    modularDebug('apply_update iniciado', {
        selectedModules,
        createBackup: true
    });

    try {
        const formData = new FormData();
        formData.append('action', 'apply_update');
        formData.append('modules', JSON.stringify(selectedModules));
        formData.append('create_backup', '1');
        appendCsrf(formData);

        const response = await fetch('includes/api/admin/modular_update_api.php', {
            method: 'POST',
            body: formData
        });

        const data = await readApiResponse(response);
        modularDebug('apply_update concluído', data.data);

        hideProgress();

        renderResult(data.data);
        goToStep(4);
    } catch (error) {
        hideProgress();
        if (error && error.payload && error.payload.preflight) {
            preflightData = error.payload.preflight;
            goToStep(3);
            const reportTarget = document.getElementById('preflightPermissionsReport');
            if (reportTarget) {
                reportTarget.innerHTML = renderPreflightReport(preflightData);
            }
            updateApplyButtonState(false);
        }
        showToast(renderApiError(error, 'Erro ao aplicar atualização'), 'error');
    }
}

// Renderizar resultado
function renderResult(resultData) {
    const resultContent = document.getElementById('resultContent');

    const { backup_id, results } = resultData;

    let html = `
        <div class="alert-success" style="margin-bottom: 20px;">
            <span class="material-icons">check_circle</span>
            <div>
                <strong>Atualização concluída com sucesso!</strong><br>
                Backup criado: <code>${backup_id}</code>
            </div>
        </div>

        <div class="modular-result-grid">
            <div class="modular-result-stat modular-result-stat-success">
                <div class="modular-result-number">${results.stats.copied}</div>
                <div class="modular-result-label">Arquivos copiados</div>
            </div>
            <div class="modular-result-stat modular-result-stat-danger">
                <div class="modular-result-number">${results.stats.deleted}</div>
                <div class="modular-result-label">Arquivos removidos</div>
            </div>
            <div class="modular-result-stat modular-result-stat-warning">
                <div class="modular-result-number">${results.stats.errors}</div>
                <div class="modular-result-label">Erros</div>
            </div>
        </div>
    `;

    if (results.errors.length > 0) {
        html += `
            <div class="alert-warning">
                <span class="material-icons">warning</span>
                <div>
                    <strong>Alguns erros ocorreram:</strong>
                    <ul style="margin: 8px 0 0 0; padding-left: 20px;">
                        ${results.errors.slice(0, 5).map(err => `<li>${err}</li>`).join('')}
                        ${results.errors.length > 5 ? `<li><em>... e mais ${results.errors.length - 5} erro(s)</em></li>` : ''}
                    </ul>
                </div>
            </div>
        `;
    }

    resultContent.innerHTML = html;
    const finalStepIndicator = document.getElementById('step-ind-4');
    if (finalStepIndicator) {
        finalStepIndicator.classList.add('completed');
    }
}

// Mostrar seção de backups
async function showBackups() {
    showProgress('Carregando backups...', 'Buscando backups disponíveis');
    modularDebug('list_backups iniciado');

    try {
        const response = await fetch('includes/api/admin/modular_update_api.php?action=list_backups');
        const data = await readApiResponse(response);
        modularDebug('list_backups concluído', data.data);

        hideProgress();

        renderBackups(data.data);
        document.getElementById('backupsSection').style.display = 'block';
        document.getElementById('backupsSection').scrollIntoView({ behavior: 'smooth' });
    } catch (error) {
        hideProgress();
        showToast(renderApiError(error, 'Erro ao carregar backups'), 'error');
    }
}

// Renderizar lista de backups
function renderBackups(backups) {
    const backupList = document.getElementById('backupList');

    if (backups.length === 0) {
        backupList.innerHTML = '<p style="text-align: center; padding: 40px; color: var(--muted);">Nenhum backup disponível</p>';
        return;
    }

    backupList.innerHTML = backups.map(backup => `
        <div class="backup-item">
            <div class="backup-info">
                <h4>📦 ${backup.backup_id}</h4>
                <p>
                    ${backup.timestamp} |
                    ${backup.files_count} arquivo(s) |
                    ${formatFileSize(backup.size)} |
                    Módulos: ${backup.modules.join(', ')}
                </p>
            </div>
            <div class="backup-actions">
                <button class="btn-modular btn-danger-mod" onclick="executeRollback('${backup.backup_id}')">
                    <span class="material-icons">restore</span>
                    Restaurar
                </button>
            </div>
        </div>
    `).join('');
}

// Executar rollback
async function executeRollback(backupId) {
    const confirmed = await confirmDialog({
        type: 'danger',
        title: 'Confirmar Rollback',
        message: `Deseja restaurar o backup ${backupId}?`,
        details: 'ATENÇÃO: Todos os arquivos dos módulos incluídos neste backup serão restaurados para o estado anterior. Mudanças não salvas serão perdidas.',
        confirmText: 'Sim, restaurar',
        cancelText: 'Cancelar'
    });

    if (!confirmed) return;

    showProgress('Executando rollback...', 'Restaurando arquivos do backup');
    modularDebug('rollback iniciado', { backupId });

    try {
        const formData = new FormData();
        formData.append('action', 'rollback');
        formData.append('backup_id', backupId);
        appendCsrf(formData);

        const response = await fetch('includes/api/admin/modular_update_api.php', {
            method: 'POST',
            body: formData
        });

        const data = await readApiResponse(response);
        modularDebug('rollback concluído', data.data);

        hideProgress();

        showToast(data.message, 'success');

        setTimeout(() => {
            location.reload();
        }, 2000);
    } catch (error) {
        hideProgress();
        showToast(renderApiError(error, 'Erro ao executar rollback'), 'error');
    }
}

// Helpers
function getModuleColor(moduleName) {
    const colors = {
        'session': '#3b82f6',
        'auth': '#ef4444',
        'email': '#f59e0b',
        'notificacoes': '#8b5cf6',
        'usuarios': '#10b981',
        'tipos_chamado': '#06b6d4',
        'formularios': '#ec4899',
        'chamados': '#6366f1',
        'admin': '#84cc16',
        'n8n': '#14b8a6',
        'base_conhecimento': '#2563eb',
        'analytics': '#9333ea',
        'frontend': '#f97316',
        'outros': '#64748b'
    };

    return colors[moduleName] || '#9ca3af';
}

function formatFileSize(bytes) {
    const units = ['B', 'KB', 'MB', 'GB'];
    let i = 0;
    while (bytes >= 1024 && i < units.length - 1) {
        bytes /= 1024;
        i++;
    }
    return `${bytes.toFixed(2)} ${units[i]}`;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function showProgress(title, subtitle = '') {
    document.getElementById('progressText').textContent = title;
    document.getElementById('progressSubtext').textContent = subtitle;
    document.getElementById('progressOverlay').classList.add('active');
}

function hideProgress() {
    document.getElementById('progressOverlay').classList.remove('active');
}

// Sidebar toggle (copiar do home.js caso não esteja carregado)
document.addEventListener("DOMContentLoaded", function() {
    const btn = document.getElementById('sidebar-toggle');
    const icon = document.getElementById('sidebar-toggle-icon');
    const sidebar = document.querySelector('.sidebar');

    if (btn && sidebar && icon) {
        btn.addEventListener('click', function() {
            sidebar.classList.toggle('fixa');
            icon.textContent = sidebar.classList.contains('fixa') ? "close" : "chevron_right";
        });
    }
});
