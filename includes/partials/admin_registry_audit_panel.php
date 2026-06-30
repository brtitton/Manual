<?php /* Painel: Integridade do Registry de Módulos */ ?>
<div id="registryAuditWrap">

    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem;">
        <p class="adm-hint" style="margin:0;font-size:0.85rem;">
            Compara o <code>module_registry.json</code> com os arquivos reais do disco e as tabelas do banco.
            Itens com sugestão automática podem ser corrigidos em lote.
        </p>
        <div style="display:flex;gap:0.5rem;align-items:center;">
            <button type="button" id="registryAutoFixBtn" hidden
                    style="padding:0.45rem 1rem;border:none;border-radius:var(--ui-radius-md,6px);background:var(--custom-gradient);color:#fff;font-size:0.875rem;cursor:pointer;display:flex;align-items:center;gap:6px;font-weight:600;">
                <span class="material-symbols-outlined" style="font-size:1rem;">auto_fix_high</span>
                Auto-corrigir
            </button>
            <button type="button" class="btn-add-type" id="registryRunBtn">
                <span class="material-symbols-outlined">manage_search</span>
                Executar auditoria
            </button>
        </div>
    </div>

    <div id="registryAuditProgress" style="display:none;align-items:center;gap:8px;color:var(--custom-primary);font-size:0.875rem;margin-bottom:1rem;">
        <span class="material-symbols-outlined" style="animation:reg-spin 1s linear infinite;font-size:1.125rem;">sync</span>
        Analisando projeto e banco de dados...
    </div>

    <!-- Resumo -->
    <div id="registryAuditSummary" style="display:none;margin-bottom:1rem;">
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <span class="reg-badge" id="regBadgeOrphanFiles" style="background:#fef9c3;color:#a16207;"></span>
            <span class="reg-badge" id="regBadgeGhosts"      style="background:#fee2e2;color:#b91c1c;"></span>
            <span class="reg-badge" id="regBadgeOrphanTbls"  style="background:#fef3c7;color:#92400e;"></span>
            <span class="reg-badge" id="regBadgeSqlTbls"     style="background:#ede9fe;color:#6d28d9;"></span>
            <span class="reg-badge" id="regBadgeEmptyMods"   style="background:var(--color-gray-100,#f1f5f9);color:var(--color-text-muted,#6b7280);"></span>
        </div>
        <p id="registryAuditDate" class="adm-subtle" style="font-size:0.78rem;margin:6px 0 0;"></p>
    </div>

    <!-- Seção: Arquivos Órfãos -->
    <details class="admin-module-accordion" id="regOrphanSection" hidden>
        <summary>
            <span class="material-symbols-outlined" style="color:#a16207;">folder_off</span>
            <div>
                <strong>Arquivos sem módulo</strong>
                <small>Existem no disco mas não estão mapeados no registry</small>
            </div>
            <span class="reg-count-badge" id="regOrphanCount">0</span>
        </summary>
        <div style="padding:0.75rem 1.5rem;">
            <table class="reg-table" id="regOrphanTable">
                <thead><tr>
                    <th>Arquivo</th><th>Ext</th><th>Tamanho</th><th>Sugestão</th><th>Ações</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </details>

    <!-- Seção: Paths Fantasma -->
    <details class="admin-module-accordion" id="regGhostSection" hidden>
        <summary>
            <span class="material-symbols-outlined" style="color:#b91c1c;">ghost</span>
            <div>
                <strong>Paths fantasma no registry</strong>
                <small>exact_paths apontando para arquivos que não existem no disco</small>
            </div>
            <span class="reg-count-badge" id="regGhostCount">0</span>
        </summary>
        <div style="padding:0.75rem 1.5rem;">
            <table class="reg-table" id="regGhostTable">
                <thead><tr>
                    <th>Path</th><th>Módulo</th><th>Ações</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </details>

    <!-- Seção: Tabelas Órfãs -->
    <details class="admin-module-accordion" id="regTblSection" hidden>
        <summary>
            <span class="material-symbols-outlined" style="color:#92400e;">table_chart</span>
            <div>
                <strong>Tabelas sem módulo</strong>
                <small>Tabelas do banco não mapeadas em nenhum módulo</small>
            </div>
            <span class="reg-count-badge" id="regTblCount">0</span>
        </summary>
        <div style="padding:0.75rem 1.5rem;">
            <table class="reg-table" id="regTblTable">
                <thead><tr>
                    <th>Tabela</th><th>Sugestão</th><th>Ações</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </details>

    <!-- Seção: Tabelas em SQL -->
    <details class="admin-module-accordion" id="regSqlSection" hidden>
        <summary>
            <span class="material-symbols-outlined" style="color:#6d28d9;">code</span>
            <div>
                <strong>Novas tabelas detectadas em SQLs</strong>
                <small>CREATE TABLE encontrado em arquivos SQL não mapeados</small>
            </div>
            <span class="reg-count-badge" id="regSqlCount">0</span>
        </summary>
        <div style="padding:0.75rem 1.5rem;">
            <table class="reg-table" id="regSqlTable">
                <thead><tr>
                    <th>Tabela</th><th>Encontrada em</th><th>Ações</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </details>

    <!-- Seção: Módulos Vazios -->
    <details class="admin-module-accordion" id="regEmptySection" hidden>
        <summary>
            <span class="material-symbols-outlined" style="color:#64748b;">inventory_2</span>
            <div>
                <strong>Módulos sem arquivos</strong>
                <small>Módulos cujo prefix não cobre nenhum arquivo real no disco</small>
            </div>
            <span class="reg-count-badge" id="regEmptyCount">0</span>
        </summary>
        <div style="padding:0.75rem 1.5rem;">
            <table class="reg-table" id="regEmptyTable">
                <thead><tr>
                    <th>Módulo</th><th>Prefixes</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </details>

    <div id="registryAuditOk" style="display:none;text-align:center;padding:1.5rem 0;color:#15803d;">
        <span class="material-symbols-outlined" style="font-size:2rem;display:block;margin-bottom:6px;">check_circle</span>
        Nenhuma divergência encontrada — registry está sincronizado.
    </div>
</div>

<!-- Modal: Auto-corrigir -->
<div id="regAutoFixModal" style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:var(--ui-radius-md,8px);width:680px;max-width:96vw;max-height:90vh;display:flex;flex-direction:column;box-shadow:0 24px 60px rgba(0,0,0,0.3);overflow:hidden;">
        <div style="background:var(--custom-gradient);color:#fff;padding:1rem 1.25rem;display:flex;justify-content:space-between;align-items:center;flex-shrink:0;">
            <div style="display:flex;align-items:center;gap:8px;">
                <span class="material-symbols-outlined" style="font-size:1.25rem;">auto_fix_high</span>
                <span style="font-weight:700;font-size:0.95rem;">Auto-corrigir Registry</span>
            </div>
            <button type="button" onclick="document.getElementById('regAutoFixModal').style.display='none'"
                    style="background:rgba(255,255,255,.2);border:none;border-radius:50%;width:28px;height:28px;color:#fff;cursor:pointer;font-size:1rem;line-height:1;">×</button>
        </div>
        <div style="overflow-y:auto;flex:1;padding:1rem 1.25rem;" id="regAutoFixContent"></div>
        <div style="padding:0.75rem 1.25rem;background:#f8fafc;display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--border-color,#e2e8f0);flex-shrink:0;">
            <span id="regAutoFixCount" style="font-size:0.8rem;color:var(--color-text-muted,#6b7280);"></span>
            <div style="display:flex;gap:0.5rem;">
                <button type="button" onclick="document.getElementById('regAutoFixModal').style.display='none'"
                        style="padding:0.4rem 1rem;border:1px solid var(--border-color,#e2e8f0);border-radius:var(--ui-radius-md,6px);background:#fff;font-size:0.875rem;cursor:pointer;">
                    Cancelar
                </button>
                <button type="button" id="regAutoFixApply"
                        style="padding:0.45rem 1rem;border:none;border-radius:var(--ui-radius-md,6px);background:var(--custom-gradient);color:#fff;font-size:0.875rem;cursor:pointer;font-weight:600;">
                    Aplicar correções
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: vincular ao módulo -->
<div id="regModuleModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.45);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:var(--ui-radius-md,8px);width:440px;max-width:95vw;box-shadow:0 20px 60px rgba(0,0,0,0.25);overflow:hidden;">
        <div style="background:var(--custom-gradient);color:#fff;padding:1rem 1.25rem;display:flex;justify-content:space-between;align-items:center;">
            <span style="font-weight:600;font-size:0.95rem;" id="regModalTitle">Vincular ao módulo</span>
            <button type="button" onclick="document.getElementById('regModuleModal').style.display='none'"
                    style="background:rgba(255,255,255,.2);border:none;border-radius:50%;width:28px;height:28px;color:#fff;cursor:pointer;font-size:1rem;line-height:1;">×</button>
        </div>
        <div style="padding:1.25rem;">
            <p style="margin:0 0 .75rem;font-size:0.85rem;color:#64748b;" id="regModalDesc"></p>
            <label style="font-size:0.85rem;font-weight:600;">Módulo destino</label>
            <select id="regModalSelect" style="width:100%;margin-top:6px;padding:0.45rem 0.6rem;border:1px solid var(--border-color,#e2e8f0);border-radius:var(--ui-radius-md,6px);font-size:0.875rem;"></select>
        </div>
        <div style="padding:0.75rem 1.25rem;background:#f8fafc;display:flex;justify-content:flex-end;gap:0.5rem;border-top:1px solid var(--border-color,#e2e8f0);">
            <button type="button" onclick="document.getElementById('regModuleModal').style.display='none'"
                    style="padding:0.4rem 1rem;border:1px solid var(--border-color,#e2e8f0);border-radius:var(--ui-radius-md,6px);background:#fff;font-size:0.875rem;cursor:pointer;">
                Cancelar
            </button>
            <button type="button" id="regModalConfirm" class="btn-add-type">Confirmar</button>
        </div>
    </div>
</div>

<style>
.reg-badge { display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:0.78rem;font-weight:600; }
.reg-count-badge { margin-left:auto;background:rgba(0,0,0,.12);color:inherit;border-radius:999px;padding:1px 8px;font-size:0.78rem;font-weight:700; }
.reg-table { width:100%;border-collapse:collapse;font-size:0.8rem; }
.reg-table th { background:var(--custom-gradient);color:#fff;padding:7px 10px;text-align:center;white-space:nowrap; }
.reg-table td { padding:6px 10px;border-bottom:1px solid var(--border-color,#e2e8f0);text-align:center;vertical-align:middle; }
.reg-table td:first-child { text-align:left;font-family:var(--font-family-mono,monospace);font-size:0.75rem;word-break:break-all; }
.reg-table tr:hover td { background:var(--hover-bg,#f8fafc); }
.reg-action { padding:3px 8px;border-radius:var(--ui-radius-md,6px);font-size:0.75rem;cursor:pointer;border:none;font-weight:500; }
.reg-action-link { background:var(--custom-gradient);color:#fff; }
.reg-action-ignore { background:var(--color-gray-100,#f1f5f9);color:var(--color-text-muted,#6b7280); }
@keyframes reg-spin { to { transform:rotate(360deg); } }
.af-section { margin-bottom:1rem; }
.af-section-header { display:flex;align-items:center;gap:6px;padding:6px 0;margin-bottom:6px;border-bottom:1px solid var(--border-color,#e2e8f0); }
.af-section-header strong { font-size:0.85rem;color:#0f172a; }
.af-item { display:flex;align-items:flex-start;gap:8px;padding:5px 6px;border-radius:6px;cursor:pointer;transition:background .15s; }
.af-item:hover { background:var(--hover-bg,#f8fafc); }
.af-item-info { display:flex;flex-direction:column; }
.af-item-info code { font-size:0.78rem;word-break:break-all; }
.af-item-info small { font-size:0.73rem;color:var(--color-text-muted,#6b7280);margin-top:1px; }
.af-skipped { margin-top:0.5rem;padding:0.5rem 0.75rem;background:#fef9c3;border-radius:6px;font-size:0.78rem;color:#92400e; }
</style>

<script>
(function () {
    const CSRF = '<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>';
    let auditData = null;
    let moduleMap  = {};

    // ── Carregar módulos disponíveis ──────────────────────────────────────
    fetch('includes/api/admin/registry_audit.php?action=modules')
        .then(r => r.json())
        .then(d => { if (d.ok) moduleMap = d.modules; });

    // ── Executar auditoria ────────────────────────────────────────────────
    document.getElementById('registryRunBtn').addEventListener('click', async function () {
        const btn      = this;
        const progress = document.getElementById('registryAuditProgress');
        btn.disabled = true;
        progress.style.display = 'flex';
        document.getElementById('registryAuditSummary').style.display = 'none';
        document.getElementById('registryAuditOk').style.display = 'none';
        hideAllSections();

        try {
            const res  = await fetch('includes/api/admin/registry_audit.php?action=run');
            const data = await res.json();
            if (!data.ok) { showToast(data.error || 'Erro na auditoria.', 'error'); return; }
            auditData = data.result;
            renderAll(auditData);
        } catch (e) {
            showToast('Erro de comunicação com o servidor.', 'error');
        } finally {
            progress.style.display = 'none';
            btn.disabled = false;
        }
    });

    function hideAllSections() {
        ['regOrphanSection','regGhostSection','regTblSection','regSqlSection','regEmptySection']
            .forEach(id => { const el = document.getElementById(id); if (el) el.hidden = true; });
    }

    function renderAll(d) {
        // Badges de resumo
        document.getElementById('regBadgeOrphanFiles').textContent = d.orphan_files.length   + ' arquivo(s) órfão(s)';
        document.getElementById('regBadgeGhosts').textContent      = d.ghost_paths.length    + ' path(s) fantasma';
        document.getElementById('regBadgeOrphanTbls').textContent  = d.orphan_tables.length  + ' tabela(s) sem módulo';
        document.getElementById('regBadgeSqlTbls').textContent     = d.new_sql_tables.length + ' tabela(s) em SQL';
        document.getElementById('regBadgeEmptyMods').textContent   = d.empty_modules.length  + ' módulo(s) vazio(s)';
        document.getElementById('registryAuditDate').textContent   = 'Gerado em: ' + d.generated_at;
        document.getElementById('registryAuditSummary').style.display = 'flex';
        document.getElementById('registryAuditSummary').style.flexDirection = 'column';

        const autoFixBtn = document.getElementById('registryAutoFixBtn');
        if (d.total_issues === 0) {
            document.getElementById('registryAuditOk').style.display = 'block';
            autoFixBtn.hidden = true;
            return;
        }

        autoFixBtn.hidden = false;
        renderOrphans(d.orphan_files);
        renderGhosts(d.ghost_paths);
        renderOrphanTables(d.orphan_tables);
        renderSqlTables(d.new_sql_tables);
        renderEmptyModules(d.empty_modules);
    }

    // ── Órfãos de arquivo ──────────────────────────────────────────────────
    function renderOrphans(rows) {
        const sec = document.getElementById('regOrphanSection');
        if (!rows.length) { sec.hidden = true; return; }
        document.getElementById('regOrphanCount').textContent = rows.length;
        const tbody = sec.querySelector('tbody');
        tbody.innerHTML = rows.map(r => `
            <tr data-path="${esc(r.path)}">
                <td>${esc(r.path)}</td>
                <td><code>${esc(r.ext)}</code></td>
                <td>${fmtSize(r.size)}</td>
                <td>${r.suggested ? `<code>${esc(r.suggested)}</code>` : '<em style="color:var(--color-text-subtle,#94a3b8)">—</em>'}</td>
                <td style="white-space:nowrap;">
                    <button class="reg-action reg-action-link"   onclick="openLinkModal('path',${JSON.stringify(r.path)},${JSON.stringify(r.suggested)})">Vincular</button>
                    <button class="reg-action reg-action-ignore" onclick="ignoreItem('path',${JSON.stringify(r.path)},this)">Ignorar</button>
                </td>
            </tr>`).join('');
        sec.hidden = false;
    }

    // ── Paths fantasma ─────────────────────────────────────────────────────
    function renderGhosts(rows) {
        const sec = document.getElementById('regGhostSection');
        if (!rows.length) { sec.hidden = true; return; }
        document.getElementById('regGhostCount').textContent = rows.length;
        const tbody = sec.querySelector('tbody');
        tbody.innerHTML = rows.map(r => `
            <tr data-ghost-path="${esc(r.path)}" data-ghost-module="${esc(r.module)}">
                <td>${esc(r.path)}</td>
                <td><code>${esc(r.module)}</code> — ${esc(r.label)}</td>
                <td><button class="reg-action reg-action-link" onclick="removeGhost(${JSON.stringify(r.path)},${JSON.stringify(r.module)},this)">Remover</button></td>
            </tr>`).join('');
        sec.hidden = false;
    }

    // ── Tabelas órfãs ──────────────────────────────────────────────────────
    function renderOrphanTables(rows) {
        const sec = document.getElementById('regTblSection');
        if (!rows.length) { sec.hidden = true; return; }
        document.getElementById('regTblCount').textContent = rows.length;
        const tbody = sec.querySelector('tbody');
        tbody.innerHTML = rows.map(r => `
            <tr>
                <td>${esc(r.table)}</td>
                <td>${r.suggested ? `<code>${esc(r.suggested)}</code>` : '<em style="color:var(--color-text-subtle,#94a3b8)">—</em>'}</td>
                <td style="white-space:nowrap;">
                    <button class="reg-action reg-action-link"   onclick="openLinkModal('table',${JSON.stringify(r.table)},${JSON.stringify(r.suggested)})">Vincular</button>
                    <button class="reg-action reg-action-ignore" onclick="ignoreItem('table',${JSON.stringify(r.table)},this)">Ignorar</button>
                </td>
            </tr>`).join('');
        sec.hidden = false;
    }

    // ── Tabelas em SQL ─────────────────────────────────────────────────────
    function renderSqlTables(rows) {
        const sec = document.getElementById('regSqlSection');
        if (!rows.length) { sec.hidden = true; return; }
        document.getElementById('regSqlCount').textContent = rows.length;
        const tbody = sec.querySelector('tbody');
        tbody.innerHTML = rows.map(r => `
            <tr>
                <td>${esc(r.table)}</td>
                <td style="font-family:var(--font-family-mono,monospace);font-size:0.75rem;">${esc(r.found_in)}</td>
                <td style="white-space:nowrap;">
                    <button class="reg-action reg-action-link"   onclick="openLinkModal('table',${JSON.stringify(r.table)},null)">Vincular</button>
                    <button class="reg-action reg-action-ignore" onclick="ignoreItem('table',${JSON.stringify(r.table)},this)">Ignorar</button>
                </td>
            </tr>`).join('');
        sec.hidden = false;
    }

    // ── Módulos vazios ─────────────────────────────────────────────────────
    function renderEmptyModules(rows) {
        const sec = document.getElementById('regEmptySection');
        if (!rows.length) { sec.hidden = true; return; }
        document.getElementById('regEmptyCount').textContent = rows.length;
        const tbody = sec.querySelector('tbody');
        tbody.innerHTML = rows.map(r => `
            <tr>
                <td><code>${esc(r.module)}</code> — ${esc(r.label)}</td>
                <td style="font-family:var(--font-family-mono,monospace);font-size:0.75rem;">${r.prefixes.map(esc).join('<br>')}</td>
            </tr>`).join('');
        sec.hidden = false;
    }

    // ── Modal de vínculo ───────────────────────────────────────────────────
    let pendingLink = null;

    function openLinkModal(type, value, suggested) {
        pendingLink = { type, value };
        document.getElementById('regModalTitle').textContent =
            type === 'path' ? 'Vincular arquivo ao módulo' : 'Vincular tabela ao módulo';
        document.getElementById('regModalDesc').textContent =
            type === 'path' ? value : 'Tabela: ' + value;

        const sel = document.getElementById('regModalSelect');
        sel.innerHTML = Object.entries(moduleMap)
            .map(([id, label]) => `<option value="${esc(id)}" ${suggested===id?'selected':''}>${esc(label)} (${esc(id)})</option>`)
            .join('');

        const modal = document.getElementById('regModuleModal');
        modal.style.display = 'flex';
    }

    document.getElementById('regModalConfirm').addEventListener('click', async function () {
        if (!pendingLink) return;
        const module = document.getElementById('regModalSelect').value;
        const fd = new FormData();
        fd.append('csrf_token', CSRF);
        fd.append('module', module);

        if (pendingLink.type === 'path') {
            fd.append('action', 'add_path');
            fd.append('path', pendingLink.value);
        } else {
            fd.append('action', 'add_table');
            fd.append('table', pendingLink.value);
        }

        const res  = await fetch('includes/api/admin/registry_suggest.php', { method:'POST', body:fd });
        const data = await res.json();
        if (data.ok) {
            showToast(data.message, 'success');
            document.getElementById('regModuleModal').style.display = 'none';
            removeRowByValue(pendingLink.type, pendingLink.value);
        } else {
            showToast(data.error || 'Erro ao vincular.', 'error');
        }
        pendingLink = null;
    });

    // ── Ignorar item ───────────────────────────────────────────────────────
    async function ignoreItem(type, value, btn) {
        const fd = new FormData();
        fd.append('csrf_token', CSRF);
        if (type === 'path') {
            fd.append('action', 'ignore_path');
            fd.append('path', value);
        } else {
            fd.append('action', 'ignore_table');
            fd.append('table', value);
        }

        btn.disabled = true;
        const res  = await fetch('includes/api/admin/registry_suggest.php', { method:'POST', body:fd });
        const data = await res.json();
        if (data.ok) {
            showToast(data.message, 'success');
            removeRowByValue(type, value);
        } else {
            showToast(data.error || 'Erro.', 'error');
            btn.disabled = false;
        }
    }

    function removeRowByValue(type, value) {
        document.querySelectorAll('.reg-table tbody tr').forEach(tr => {
            const cell = tr.querySelector('td:first-child');
            if (cell && cell.textContent.trim() === value) tr.remove();
        });
    }

    // ── Remover path fantasma individualmente ─────────────────────────────
    async function removeGhost(path, module, btn) {
        const fd = new FormData();
        fd.append('csrf_token', CSRF);
        fd.append('action', 'apply');
        fd.append('items', JSON.stringify([{type:'ghost', path, module}]));
        btn.disabled = true;
        const res  = await fetch('includes/api/admin/registry_auto_fix.php', {method:'POST', body:fd});
        const data = await res.json();
        if (data.ok) {
            showToast(data.message, 'success');
            btn.closest('tr').remove();
        } else {
            showToast(data.error || 'Erro.', 'error');
            btn.disabled = false;
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────
    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    function fmtSize(b) { return b >= 1024 ? (b/1024).toFixed(1)+' KB' : b+' B'; }
})();

// ── Auto-corrigir Registry ─────────────────────────────────────────────────
(function () {
    const CSRF = '<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>';

    document.getElementById('registryAutoFixBtn').addEventListener('click', async function () {
        this.disabled = true;
        this.querySelector('.material-symbols-outlined').textContent = 'sync';
        try {
            const res  = await fetch('includes/api/admin/registry_auto_fix.php?action=preview');
            const data = await res.json();
            if (!data.ok) { showToast(data.error || 'Erro na pré-visualização.', 'error'); return; }
            if (data.auto_fixable === 0) {
                showToast('Nenhum item pode ser corrigido automaticamente — todos precisam de vinculação manual.', 'info');
                return;
            }
            renderAutoFixModal(data);
        } catch (e) {
            showToast('Erro de comunicação.', 'error');
        } finally {
            this.disabled = false;
            this.querySelector('.material-symbols-outlined').textContent = 'auto_fix_high';
        }
    });

    function renderAutoFixModal(data) {
        const p = data.preview;
        const sections = [];

        if (p.ghost_paths.length) {
            sections.push(`<div class="af-section">
                <div class="af-section-header">
                    <span class="material-symbols-outlined" style="font-size:1.1rem;color:#b91c1c;">delete_sweep</span>
                    <strong>${p.ghost_paths.length} path(s) fantasma a remover do registry</strong>
                </div>
                ${p.ghost_paths.map(r => `
                <label class="af-item">
                    <input type="checkbox" class="af-check" checked
                           data-json='${JSON.stringify({type:'ghost',path:r.path,module:r.module})}'>
                    <span class="af-item-info">
                        <code>${esc(r.path)}</code>
                        <small>módulo: ${esc(r.label)} (${esc(r.module)})</small>
                    </span>
                </label>`).join('')}
            </div>`);
        }

        if (p.orphan_files.length) {
            sections.push(`<div class="af-section">
                <div class="af-section-header">
                    <span class="material-symbols-outlined" style="font-size:1.1rem;color:#a16207;">folder_special</span>
                    <strong>${p.orphan_files.length} arquivo(s) a vincular</strong>
                </div>
                ${p.orphan_files.map(r => `
                <label class="af-item">
                    <input type="checkbox" class="af-check" checked
                           data-json='${JSON.stringify({type:'file',path:r.path,module:r.module})}'>
                    <span class="af-item-info">
                        <code>${esc(r.path)}</code>
                        <small>→ ${esc(r.label)} (${esc(r.module)})</small>
                    </span>
                </label>`).join('')}
            </div>`);
        }

        const allTables = [...p.orphan_tables, ...p.sql_tables];
        if (allTables.length) {
            sections.push(`<div class="af-section">
                <div class="af-section-header">
                    <span class="material-symbols-outlined" style="font-size:1.1rem;color:#6d28d9;">table_chart</span>
                    <strong>${allTables.length} tabela(s) a vincular</strong>
                </div>
                ${allTables.map(r => `
                <label class="af-item">
                    <input type="checkbox" class="af-check" checked
                           data-json='${JSON.stringify({type:'table',table:r.table,module:r.module})}'>
                    <span class="af-item-info">
                        <code>${esc(r.table)}</code>
                        <small>→ ${esc(r.label)} (${esc(r.module)})</small>
                    </span>
                </label>`).join('')}
            </div>`);
        }

        const totalSkipped = (data.skipped.orphan_files.length || 0)
                           + (data.skipped.orphan_tables.length || 0)
                           + (data.skipped.sql_tables.length || 0);
        if (totalSkipped) {
            sections.push(`<div class="af-skipped">
                <strong>${totalSkipped} item(s) sem sugestão automática</strong> — serão ignorados e
                precisam de vinculação manual na tabela de resultados.
            </div>`);
        }

        document.getElementById('regAutoFixContent').innerHTML = sections.join('');
        document.querySelectorAll('.af-check').forEach(cb => cb.addEventListener('change', updateCount));
        updateCount();
        document.getElementById('regAutoFixModal').style.display = 'flex';
    }

    function updateCount() {
        const total = document.querySelectorAll('.af-check:checked').length;
        document.getElementById('regAutoFixCount').textContent = total + ' item(s) selecionado(s)';
        document.getElementById('regAutoFixApply').disabled = (total === 0);
    }

    document.getElementById('regAutoFixApply').addEventListener('click', async function () {
        const checks = document.querySelectorAll('.af-check:checked');
        if (!checks.length) return;

        const items = Array.from(checks).map(cb => JSON.parse(cb.dataset.json));
        const fd = new FormData();
        fd.append('csrf_token', CSRF);
        fd.append('action', 'apply');
        fd.append('items', JSON.stringify(items));

        this.disabled = true;
        this.textContent = 'Aplicando…';

        try {
            const res  = await fetch('includes/api/admin/registry_auto_fix.php', {method:'POST', body:fd});
            const data = await res.json();
            if (data.ok) {
                showToast(data.message, 'success');
                document.getElementById('regAutoFixModal').style.display = 'none';
                document.getElementById('registryAutoFixBtn').hidden = true;
                // Re-executar auditoria para atualizar badges
                document.getElementById('registryRunBtn').click();
            } else {
                showToast(data.error || 'Erro ao aplicar.', 'error');
            }
        } catch (e) {
            showToast('Erro de comunicação.', 'error');
        } finally {
            this.disabled = false;
            this.textContent = 'Aplicar correções';
        }
    });

    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
})();
</script>
