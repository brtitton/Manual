<?php /* Painel: Exportação por Módulo */ ?>

<div class="mex-wrap">

    <!-- HEADER DO PAINEL -->
    <div class="mex-header">
        <div class="mex-header-left">
            <div class="mex-header-icon">
                <span class="material-symbols-outlined">package_2</span>
            </div>
            <div>
                <h2>Exportação por Módulo</h2>
                <p>Selecione os módulos e baixe apenas os arquivos que foram criados ou alterados</p>
            </div>
        </div>
        <div class="mex-header-actions">
            <button class="mex-btn mex-btn-secondary" id="mexRefreshBtn" type="button">
                <span class="material-symbols-outlined">refresh</span>
                Atualizar status
            </button>
            <button class="mex-btn mex-btn-primary" id="mexExportBtn" type="button" disabled>
                <span class="material-symbols-outlined">download</span>
                Exportar selecionados
            </button>
        </div>
    </div>

    <!-- BARRA DE FILTROS -->
    <div class="mex-toolbar">
        <div class="mex-filter-group">
            <span class="mex-toolbar-label">Mostrar:</span>
            <button class="mex-filter-btn active" data-filter="all" type="button">Todos os módulos</button>
            <button class="mex-filter-btn" data-filter="changed" type="button">
                <span class="mex-dot mex-dot-new"></span>
                Com alterações
            </button>
        </div>
        <div class="mex-filter-group">
            <span class="mex-toolbar-label">Exportar arquivos:</span>
            <label class="mex-radio" title="Inclui todos os arquivos do módulo">
                <input type="radio" name="mexFileFilter" value="all" checked>
                <span>Todos</span>
            </label>
            <label class="mex-radio" title="Inclui apenas novos e modificados">
                <input type="radio" name="mexFileFilter" value="changed">
                <span>Somente alterados</span>
            </label>
        </div>
        <div class="mex-select-actions">
            <button class="mex-link-btn" id="mexSelectAll" type="button">Selecionar todos</button>
            <span class="mex-sep">|</span>
            <button class="mex-link-btn" id="mexSelectChanged" type="button">Selecionar com alterações</button>
            <span class="mex-sep">|</span>
            <button class="mex-link-btn" id="mexDeselectAll" type="button">Limpar seleção</button>
        </div>
    </div>

    <!-- RESUMO GLOBAL -->
    <div class="mex-summary" id="mexSummary" style="display:none">
        <div class="mex-summary-card mex-sc-changed">
            <span class="material-symbols-outlined">edit_note</span>
            <div>
                <strong id="mexSumModulesChanged">—</strong>
                <span>módulos com alterações</span>
            </div>
        </div>
        <div class="mex-summary-card mex-sc-new">
            <span class="material-symbols-outlined">fiber_new</span>
            <div>
                <strong id="mexSumNew">—</strong>
                <span>arquivos novos</span>
            </div>
        </div>
        <div class="mex-summary-card mex-sc-modified">
            <span class="material-symbols-outlined">published_with_changes</span>
            <div>
                <strong id="mexSumModified">—</strong>
                <span>arquivos modificados</span>
            </div>
        </div>
        <div class="mex-summary-card mex-sc-unchanged">
            <span class="material-symbols-outlined">check_circle</span>
            <div>
                <strong id="mexSumUnchanged">—</strong>
                <span>arquivos sem alteração</span>
            </div>
        </div>
    </div>

    <!-- LOADING -->
    <div class="mex-loading" id="mexLoading">
        <div class="mex-spinner"></div>
        <span>Analisando módulos e status git...</span>
    </div>

    <!-- GRID DE MÓDULOS -->
    <div class="mex-grid" id="mexGrid" style="display:none"></div>

    <!-- RODAPÉ COM SELECIONADOS -->
    <div class="mex-footer" id="mexFooter" style="display:none">
        <div class="mex-footer-info">
            <span class="material-symbols-outlined">check_box</span>
            <span id="mexFooterText">Nenhum módulo selecionado</span>
        </div>
        <button class="mex-btn mex-btn-primary mex-btn-lg" id="mexExportBtnBottom" type="button">
            <span class="material-symbols-outlined">download</span>
            Baixar ZIP
        </button>
    </div>

</div><!-- /.mex-wrap -->

<!-- ────────────────────────────────────────────────────────── ESTILOS -->
<style>
/* ── Wrapper ── */
.mex-wrap { display: flex; flex-direction: column; gap: 20px; padding: 4px 0 80px; }

/* ── Header ── */
.mex-header {
    display: flex; align-items: center; justify-content: space-between;
    gap: 16px; flex-wrap: wrap;
}
.mex-header-left { display: flex; align-items: center; gap: 16px; }
.mex-header-icon {
    width: 52px; height: 52px; border-radius: 14px;
    background: var(--custom-gradient); display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.mex-header-icon .material-symbols-outlined { font-size: 26px; color: #fff; }
.mex-header-left h2 { margin: 0 0 4px; font-size: 18px; font-weight: 700; color: #1a1a2e; }
.mex-header-left p  { margin: 0; font-size: 13px; color: #666; }
.mex-header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

/* ── Botões ── */
.mex-btn {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 9px 18px; border-radius: 8px; font-size: 13px; font-weight: 600;
    cursor: pointer; border: none; transition: all .2s; white-space: nowrap;
}
.mex-btn-primary { background: var(--custom-gradient) !important; color: #fff !important; }
.mex-btn-primary:disabled { opacity: .45; cursor: not-allowed; }
.mex-btn-primary:not(:disabled):hover { filter: brightness(1.08); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,0,0,.15); }
.mex-btn-secondary { background: #f1f5f9; color: #374151; border: 1px solid #e2e8f0; }
.mex-btn-secondary:hover { background: #e2e8f0; }
.mex-btn-lg { padding: 11px 24px; font-size: 14px; }
.mex-btn .material-symbols-outlined { font-size: 18px; }

/* ── Toolbar ── */
.mex-toolbar {
    display: flex; align-items: center; gap: 20px; flex-wrap: wrap;
    padding: 12px 16px; background: #f8fafc; border-radius: 10px;
    border: 1px solid #e2e8f0; font-size: 13px;
}
.mex-toolbar-label { color: #64748b; font-weight: 500; white-space: nowrap; }
.mex-filter-group { display: flex; align-items: center; gap: 8px; }
.mex-filter-btn {
    padding: 5px 13px; border-radius: 20px; border: 1.5px solid #e2e8f0;
    background: #fff; font-size: 12px; font-weight: 600; cursor: pointer;
    color: #64748b; display: flex; align-items: center; gap: 5px; transition: all .2s;
}
.mex-filter-btn.active { background: var(--custom-gradient) !important; color: #fff !important; border-color: transparent; }
.mex-filter-btn:not(.active):hover { border-color: var(--custom-primary); color: var(--custom-primary); }
.mex-radio { display: flex; align-items: center; gap: 5px; cursor: pointer; color: #374151; font-weight: 500; }
.mex-radio input { accent-color: var(--custom-primary); cursor: pointer; }
.mex-select-actions { display: flex; align-items: center; gap: 6px; margin-left: auto; }
.mex-link-btn { background: none; border: none; color: var(--custom-primary); font-size: 12px; font-weight: 600; cursor: pointer; padding: 0; text-decoration: underline; }
.mex-link-btn:hover { opacity: .75; }
.mex-sep { color: #cbd5e1; }
.mex-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.mex-dot-new      { background: #10b981; }
.mex-dot-modified { background: #f59e0b; }
.mex-dot-unchanged{ background: #94a3b8; }

/* ── Resumo global ── */
.mex-summary {
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px;
}
@media(max-width:720px) { .mex-summary { grid-template-columns: repeat(2,1fr); } }
.mex-summary-card {
    display: flex; align-items: center; gap: 14px;
    padding: 14px 18px; border-radius: 12px; background: #fff;
    border: 1.5px solid #e2e8f0;
}
.mex-summary-card .material-symbols-outlined { font-size: 28px; }
.mex-summary-card strong { display: block; font-size: 22px; font-weight: 800; line-height: 1; }
.mex-summary-card span  { font-size: 12px; color: #64748b; }
.mex-sc-changed  { border-color: var(--custom-primary-border,#bfdbfe); } .mex-sc-changed .material-symbols-outlined { color: var(--custom-primary,#3b82f6); }
.mex-sc-new      { border-color: #a7f3d0; } .mex-sc-new .material-symbols-outlined     { color: #10b981; }
.mex-sc-modified { border-color: #fde68a; } .mex-sc-modified .material-symbols-outlined{ color: #f59e0b; }
.mex-sc-unchanged{ border-color: #e2e8f0; } .mex-sc-unchanged .material-symbols-outlined{ color: #94a3b8; }

/* ── Loading ── */
.mex-loading { display: flex; align-items: center; justify-content: center; gap: 14px; padding: 60px 0; color: #64748b; font-size: 14px; }
.mex-spinner { width: 24px; height: 24px; border: 3px solid #e2e8f0; border-top-color: var(--custom-primary); border-radius: 50%; animation: mexSpin .7s linear infinite; }
@keyframes mexSpin { to { transform: rotate(360deg); } }

/* ── Grid de módulos ── */
.mex-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; }
.mex-grid.filter-changed .mex-module-card:not(.has-changes) { display: none; }

/* ── Card de módulo ── */
.mex-module-card {
    background: #fff; border: 2px solid #e2e8f0; border-radius: 14px;
    overflow: hidden; transition: border-color .2s, box-shadow .2s;
    cursor: pointer; display: flex; flex-direction: column;
}
.mex-module-card:hover { border-color: var(--custom-primary); box-shadow: 0 4px 16px rgba(0,0,0,.08); }
.mex-module-card.selected { border-color: var(--custom-primary) !important; box-shadow: 0 0 0 3px rgba(var(--custom-primary-rgb,16,185,129),.15); }
.mex-module-card.has-changes { border-left: 4px solid var(--custom-primary); }

.mex-card-header {
    display: flex; align-items: center; gap: 12px;
    padding: 14px 16px; border-bottom: 1px solid #f1f5f9;
}
.mex-card-checkbox { width: 18px; height: 18px; accent-color: var(--custom-primary); cursor: pointer; flex-shrink: 0; }
.mex-card-icon {
    width: 38px; height: 38px; border-radius: 10px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: var(--custom-gradient);
}
.mex-card-icon .material-symbols-outlined { font-size: 20px; color: #fff; }
.mex-card-title { flex: 1; min-width: 0; }
.mex-card-title strong { display: block; font-size: 14px; font-weight: 700; color: #1a1a2e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mex-card-title span   { font-size: 11px; color: #94a3b8; }
.mex-sensitivity {
    padding: 3px 9px; border-radius: 20px; font-size: 10px; font-weight: 700;
    text-transform: uppercase; letter-spacing: .5px; flex-shrink: 0;
}
.mex-sens-critical { background: #fee2e2; color: #dc2626; }
.mex-sens-high     { background: #ffedd5; color: #ea580c; }
.mex-sens-medium   { background: #fef9c3; color: #b45309; }
.mex-sens-low      { background: #dcfce7; color: #16a34a; }

/* Badges de contagem */
.mex-card-badges { display: flex; gap: 6px; padding: 10px 16px; flex-wrap: wrap; align-items: center; }
.mex-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 700;
}
.mex-badge-new      { background: #d1fae5; color: #065f46; }
.mex-badge-modified { background: #fef3c7; color: #92400e; }
.mex-badge-unchanged{ background: #f1f5f9; color: #64748b; }
.mex-badge .mex-dot { width: 6px; height: 6px; }
.mex-no-changes { font-size: 12px; color: #94a3b8; padding: 10px 16px; font-style: italic; }

/* Lista de arquivos (collapse) */
.mex-card-files-toggle {
    display: flex; align-items: center; gap: 6px;
    padding: 8px 16px; font-size: 12px; font-weight: 600; color: var(--custom-primary);
    cursor: pointer; border: none; background: none; width: 100%;
    border-top: 1px solid #f1f5f9; transition: background .15s;
}
.mex-card-files-toggle:hover { background: #f8fafc; }
.mex-card-files-toggle .material-symbols-outlined { font-size: 16px; transition: transform .2s; }
.mex-card-files-toggle.open .material-symbols-outlined { transform: rotate(180deg); }

.mex-card-files {
    display: none; max-height: 260px; overflow-y: auto;
    border-top: 1px solid #f1f5f9; background: #f8fafc;
}
.mex-card-files.open { display: block; }
.mex-file-item {
    display: flex; align-items: center; gap: 8px;
    padding: 6px 16px; font-size: 11px; font-family: monospace;
    border-bottom: 1px solid #f1f5f9; color: #374151;
}
.mex-file-item:last-child { border-bottom: none; }
.mex-file-status { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
.mex-fs-new      { background: #10b981; }
.mex-fs-modified { background: #f59e0b; }
.mex-fs-unchanged{ background: #cbd5e1; }
.mex-file-path { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mex-file-size { color: #94a3b8; flex-shrink: 0; }

/* ── Footer fixo ── */
.mex-footer {
    position: fixed; bottom: 0; left: 85px; right: 0; z-index: 200;
    background: #fff; border-top: 2px solid var(--custom-primary);
    padding: 14px 32px; display: flex; align-items: center; justify-content: space-between;
    box-shadow: 0 -4px 20px rgba(0,0,0,.1);
}
.mex-footer-info { display: flex; align-items: center; gap: 10px; font-size: 14px; color: #374151; font-weight: 600; }
.mex-footer-info .material-symbols-outlined { color: var(--custom-primary); font-size: 22px; }

[data-theme="dark"] .mex-module-card { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .mex-module-card:hover { border-color: var(--custom-primary); }
[data-theme="dark"] .mex-header-left h2 { color: #e2e8f0; }
[data-theme="dark"] .mex-card-files { background: #0f172a; }
[data-theme="dark"] .mex-file-item { color: #94a3b8; border-color: #1e293b; }
[data-theme="dark"] .mex-footer { background: #1e293b; border-color: var(--custom-primary); }
[data-theme="dark"] .mex-summary-card { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .mex-toolbar { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .mex-card-header { border-color: #334155; }
[data-theme="dark"] .mex-card-badges { border-color: #334155; }
</style>

<!-- ────────────────────────────────────────────────────────── SCRIPT -->
<script>
(function() {
'use strict';

var mexData   = [];      // módulos carregados
var mexFilter = 'all';   // filtro de visualização atual

// ── Elementos ──────────────────────────────────────────────
var elGrid      = document.getElementById('mexGrid');
var elLoading   = document.getElementById('mexLoading');
var elSummary   = document.getElementById('mexSummary');
var elFooter    = document.getElementById('mexFooter');
var elExportBtn = document.getElementById('mexExportBtn');
var elExportBtnB= document.getElementById('mexExportBtnBottom');
var elFooterTxt = document.getElementById('mexFooterText');

// ── Init ───────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
    loadStatus();

    document.getElementById('mexRefreshBtn').addEventListener('click', loadStatus);
    document.getElementById('mexExportBtn').addEventListener('click', doExport);
    document.getElementById('mexExportBtnBottom').addEventListener('click', doExport);

    document.getElementById('mexSelectAll').addEventListener('click', function() { setAllChecked(true); });
    document.getElementById('mexDeselectAll').addEventListener('click', function() { setAllChecked(false); });
    document.getElementById('mexSelectChanged').addEventListener('click', function() { selectChanged(); });

    document.querySelectorAll('.mex-filter-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.mex-filter-btn').forEach(function(b){ b.classList.remove('active'); });
            btn.classList.add('active');
            mexFilter = btn.dataset.filter;
            if (mexFilter === 'changed') {
                elGrid.classList.add('filter-changed');
            } else {
                elGrid.classList.remove('filter-changed');
            }
        });
    });
});

// ── Carregar status ─────────────────────────────────────────
function loadStatus() {
    elLoading.style.display = 'flex';
    elGrid.style.display    = 'none';
    elSummary.style.display = 'none';
    elFooter.style.display  = 'none';
    elGrid.innerHTML        = '';

    fetch('includes/api/admin/module_export.php?action=status', { credentials: 'same-origin' })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            elLoading.style.display = 'none';
            if (!data.success) { showToast(data.error || 'Erro ao carregar status', 'error'); return; }
            mexData = data.modules;
            renderSummary(data.summary);
            renderGrid(data.modules);
            elGrid.style.display    = 'grid';
            elSummary.style.display = 'grid';
        })
        .catch(function(e) {
            elLoading.style.display = 'none';
            showToast('Erro de comunicação: ' + e.message, 'error');
        });
}

// ── Resumo ──────────────────────────────────────────────────
function renderSummary(s) {
    document.getElementById('mexSumModulesChanged').textContent = s.modules_changed;
    document.getElementById('mexSumNew').textContent            = s.files_new;
    document.getElementById('mexSumModified').textContent       = s.files_modified;
    document.getElementById('mexSumUnchanged').textContent      = s.files_unchanged;
}

// ── Grid de cards ───────────────────────────────────────────
function renderGrid(modules) {
    elGrid.innerHTML = '';
    modules.forEach(function(m) {
        elGrid.appendChild(buildCard(m));
    });
    updateFooter();
}

function buildCard(m) {
    var card = document.createElement('div');
    card.className = 'mex-module-card' + (m.has_changes ? ' has-changes' : '');
    card.dataset.key = m.key;

    var sensClass = { critical: 'mex-sens-critical', high: 'mex-sens-high', medium: 'mex-sens-medium', low: 'mex-sens-low' };
    var sensBadge = '<span class="mex-sensitivity ' + (sensClass[m.sensitivity] || 'mex-sens-low') + '">' + m.sensitivity + '</span>';

    var badges = '';
    if (m.new > 0)       badges += '<span class="mex-badge mex-badge-new"><span class="mex-dot mex-dot-new"></span>' + m.new + ' novos</span>';
    if (m.modified > 0)  badges += '<span class="mex-badge mex-badge-modified"><span class="mex-dot mex-dot-modified"></span>' + m.modified + ' modificados</span>';
    if (m.unchanged > 0) badges += '<span class="mex-badge mex-badge-unchanged"><span class="mex-dot mex-dot-unchanged"></span>' + m.unchanged + ' sem alteração</span>';

    var noBadge = (m.new + m.modified + m.unchanged === 0) ? '<span class="mex-no-changes">Nenhum arquivo mapeado</span>' : '';

    var fileItems = m.files.map(function(f) {
        return '<div class="mex-file-item">' +
               '<span class="mex-file-status mex-fs-' + f.status + '"></span>' +
               '<span class="mex-file-path" title="' + escapeHtml(f.path) + '">' + escapeHtml(f.path) + '</span>' +
               '<span class="mex-file-size">' + formatBytes(f.size) + '</span>' +
               '</div>';
    }).join('');

    card.innerHTML =
        '<div class="mex-card-header">' +
        '  <input type="checkbox" class="mex-card-checkbox" data-key="' + m.key + '">' +
        '  <div class="mex-card-icon"><span class="material-symbols-outlined">' + escapeHtml(m.icon) + '</span></div>' +
        '  <div class="mex-card-title">' +
        '    <strong>' + escapeHtml(m.label) + '</strong>' +
        '    <span>' + escapeHtml(m.description) + '</span>' +
        '  </div>' +
        '  ' + sensBadge +
        '</div>' +
        '<div class="mex-card-badges">' + (badges || noBadge) + '</div>' +
        '<button class="mex-card-files-toggle" type="button">' +
        '  <span class="material-symbols-outlined">expand_more</span>' +
        '  Ver arquivos (' + m.total + ')' +
        '</button>' +
        '<div class="mex-card-files">' + fileItems + '</div>';

    // Toggle arquivo list
    var toggle = card.querySelector('.mex-card-files-toggle');
    var list   = card.querySelector('.mex-card-files');
    toggle.addEventListener('click', function(e) {
        e.stopPropagation();
        toggle.classList.toggle('open');
        list.classList.toggle('open');
    });

    // Checkbox
    var chk = card.querySelector('.mex-card-checkbox');
    chk.addEventListener('change', updateFooter);

    // Click no card seleciona
    card.addEventListener('click', function(e) {
        if (e.target === chk || e.target === toggle || toggle.contains(e.target)) return;
        chk.checked = !chk.checked;
        card.classList.toggle('selected', chk.checked);
        updateFooter();
    });
    chk.addEventListener('change', function() {
        card.classList.toggle('selected', chk.checked);
    });

    return card;
}

// ── Seleção ─────────────────────────────────────────────────
function setAllChecked(state) {
    document.querySelectorAll('.mex-card-checkbox').forEach(function(chk) {
        chk.checked = state;
        var card = chk.closest('.mex-module-card');
        if (card) card.classList.toggle('selected', state);
    });
    updateFooter();
}

function selectChanged() {
    document.querySelectorAll('.mex-module-card').forEach(function(card) {
        var chk = card.querySelector('.mex-card-checkbox');
        var state = card.classList.contains('has-changes');
        chk.checked = state;
        card.classList.toggle('selected', state);
    });
    updateFooter();
}

function getSelectedKeys() {
    var keys = [];
    document.querySelectorAll('.mex-card-checkbox:checked').forEach(function(chk) {
        keys.push(chk.dataset.key);
    });
    return keys;
}

function updateFooter() {
    var keys = getSelectedKeys();
    var hasSelection = keys.length > 0;
    elFooter.style.display  = hasSelection ? 'flex' : 'none';
    elExportBtn.disabled    = !hasSelection;
    elExportBtnB.disabled   = !hasSelection;

    if (hasSelection) {
        var names = keys.map(function(k) {
            var m = mexData.find(function(x){ return x.key === k; });
            return m ? m.label : k;
        });
        elFooterTxt.textContent = keys.length + ' módulo(s) selecionado(s): ' + names.join(', ');
    }
}

// ── Exportar ────────────────────────────────────────────────
function doExport() {
    var keys = getSelectedKeys();
    if (keys.length === 0) { showToast('Selecione ao menos um módulo', 'error'); return; }

    var fileFilter = document.querySelector('input[name="mexFileFilter"]:checked');
    fileFilter = fileFilter ? fileFilter.value : 'all';

    elExportBtn.disabled  = true;
    elExportBtnB.disabled = true;
    elExportBtn.innerHTML  = '<span class="mex-spinner" style="width:16px;height:16px;border-width:2px;display:inline-block"></span> Gerando ZIP...';

    var body = { modules: keys, filter: fileFilter, csrf_token: window.CSRF_TOKEN || '' };

    fetch('includes/api/admin/module_export.php?action=export', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        elExportBtn.disabled  = false;
        elExportBtnB.disabled = false;
        elExportBtn.innerHTML = '<span class="material-symbols-outlined">download</span> Exportar selecionados';

        if (!data.success) { showToast(data.error || 'Erro ao gerar ZIP', 'error'); return; }

        showToast('ZIP gerado (' + formatBytes(data.size) + '). Download iniciando...', 'success');

        // Download automático
        var a = document.createElement('a');
        a.href = data.download;
        a.download = data.filename;
        document.body.appendChild(a);
        a.click();
        setTimeout(function() { document.body.removeChild(a); }, 200);
    })
    .catch(function(e) {
        elExportBtn.disabled  = false;
        elExportBtnB.disabled = false;
        elExportBtn.innerHTML = '<span class="material-symbols-outlined">download</span> Exportar selecionados';
        showToast('Erro de comunicação: ' + e.message, 'error');
    });
}

// ── Helpers ─────────────────────────────────────────────────
function escapeHtml(s) {
    if (!s) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function formatBytes(b) {
    if (!b || b === 0) return '—';
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
    return (b/1048576).toFixed(1) + ' MB';
}

})();
</script>
