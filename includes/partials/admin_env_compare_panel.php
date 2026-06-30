<?php /* Painel: Comparador Dev × Produção (incluído dentro de server-accordion) */ ?>
<div id="envCompareWrap">

    <!-- Upload -->
    <details class="num-accordion">
        <summary>
            <span class="num-accordion-badge">1</span>
            <div>
                <strong>Upload do ZIP do ambiente de desenvolvimento</strong>
                <small>Gere o ZIP pelo ProjectArchiveExporter no dev e faça upload aqui</small>
            </div>
        </summary>

        <div class="num-accordion-body">
            <form id="envCompareForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">

                <!-- Linha 1: seleção do arquivo -->
                <div class="env-form-row">
                    <div class="fu-card fu-card--blue" id="envZipCard">
                        <div class="fu-card-header">
                            <span class="material-symbols-outlined">computer</span>
                            <div>
                                <strong>ZIP do ambiente de desenvolvimento</strong>
                                <small>Gerado pelo ProjectExporter no servidor dev (.zip)</small>
                            </div>
                        </div>
                        <label class="fu-card-label">
                            <span class="material-symbols-outlined" id="envZipIcon">upload_file</span>
                            <span id="envZipName">Selecionar arquivo</span>
                            <input type="file" name="zip_dev" id="envZipInput" accept=".zip" required style="display:none">
                        </label>
                    </div>
                </div>

                <!-- Linha 2: grupos de extensão -->
                <div class="env-form-row">
                    <span class="env-field-label">Grupos de extensão</span>
                    <div style="display:flex;gap:0.75rem;flex-wrap:wrap;">
                        <?php foreach (EnvComparator::$groups as $key => $exts): ?>
                        <label style="display:flex;align-items:center;gap:4px;font-size:0.8rem;cursor:pointer;white-space:nowrap;">
                            <input type="checkbox" name="groups[]" value="<?= $key ?>" checked>
                            <strong><?= htmlspecialchars($key) ?></strong>
                            <span style="color:var(--color-text-subtle,#9ca3af);">(<?= implode(', ', array_map(fn($e) => '.'.$e, $exts)) ?>)</span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Linha 3: ação -->
                <div style="display:flex;justify-content:flex-end;margin-top:0.5rem;">
                    <button type="submit" class="btn-add-type" id="envCompareBtn">
                        <span class="material-symbols-outlined">search</span>
                        Comparar ambientes
                    </button>
                </div>
            </form>

            <div id="envCompareProgress" style="display:none;margin-top:1rem;align-items:center;gap:8px;color:var(--custom-primary);font-size:0.875rem;">
                <span class="material-symbols-outlined" style="animation:spin 1s linear infinite;font-size:1.125rem;">sync</span>
                Analisando arquivos, aguarde...
            </div>
        </div>
    </details>

    <!-- Resultado de arquivos (aparece dinamicamente) -->
    <details class="admin-module-accordion" id="envResultAccordion" hidden>
        <summary>
            <span class="material-symbols-outlined">fact_check</span>
            <div>
                <strong>Resultado da comparação de arquivos</strong>
                <small id="envResultSummary">—</small>
            </div>
        </summary>

        <div style="padding:1rem 1.5rem;">
            <!-- Contadores + Export -->
            <div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-bottom:1rem;align-items:center;">
                <span class="env-badge env-badge-novo" id="cntNovo">0 novos</span>
                <span class="env-badge env-badge-modificado" id="cntMod">0 modificados</span>
                <span class="env-badge env-badge-prod" id="cntProd">0 apenas em prod</span>
                <span class="env-badge env-badge-igual" id="cntIgual">0 iguais</span>
                <button type="button" class="btn-add-type" id="envExportPatchBtnTop" disabled style="margin-left:auto;">
                    <span class="material-symbols-outlined">download</span>
                    Exportar patch ZIP (<span id="envSelectedCountTop">0</span> arquivo(s))
                </button>
            </div>

            <!-- Filtros -->
            <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.75rem;align-items:center;">
                <span style="font-size:0.8rem;font-weight:600;">Filtrar:</span>
                <button type="button" class="env-filter-btn is-active" data-filter="all">Todos</button>
                <button type="button" class="env-filter-btn" data-filter="novo">Novos</button>
                <button type="button" class="env-filter-btn" data-filter="modificado">Modificados</button>
                <button type="button" class="env-filter-btn" data-filter="apenas_prod">Apenas prod</button>
                <button type="button" class="env-filter-btn" data-filter="igual">Iguais</button>

                <input type="text" id="envSearchInput" placeholder="Buscar arquivo..."
                       style="margin-left:auto;padding:0.3rem 0.6rem;border:1px solid var(--border-color,#e2e8f0);border-radius:var(--ui-radius-md);font-size:0.8rem;min-width:200px;">

                <label style="font-size:0.8rem;display:flex;align-items:center;gap:4px;cursor:pointer;">
                    <input type="checkbox" id="envSelectAll"> Selecionar todos visíveis
                </label>
            </div>

            <!-- Tabela -->
            <div style="overflow-x:auto;">
                <table class="env-compare-table" id="envCompareTable">
                    <thead>
                        <tr>
                            <th style="width:32px;"></th>
                            <th>Arquivo</th>
                            <th>Status</th>
                            <th>Tam. Dev</th>
                            <th>Tam. Prod</th>
                            <th>Linhas Dev</th>
                            <th>Linhas Prod</th>
                            <th>MD5 Dev</th>
                            <th>MD5 Prod</th>
                        </tr>
                    </thead>
                    <tbody id="envCompareBody"></tbody>
                </table>
            </div>

            <!-- Ações -->
            <div style="display:flex;justify-content:flex-end;">
                <button type="button" class="btn-add-type" id="envExportPatchBtn" disabled>
                    <span class="material-symbols-outlined">download</span>
                    Exportar patch ZIP (<span id="envSelectedCount">0</span> arquivo(s))
                </button>
            </div>
        </div>
    </details>

    <!-- ── SQL: Upload dump ───────────────────────────────────────────── -->
    <details class="num-accordion">
        <summary>
            <span class="num-accordion-badge">2</span>
            <div>
                <strong>Dump do .SQL do ambiente de desenvolvimento</strong>
                <small>Faça upload do dump SQL do dev e compare com o banco de produção atual</small>
            </div>
        </summary>

        <div class="num-accordion-body">
            <form id="envSqlForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">

                <div class="env-form-row">
                    <div class="fu-card fu-card--blue" id="envSqlCard">
                        <div class="fu-card-header">
                            <span class="material-symbols-outlined">storage</span>
                            <div>
                                <strong>Dump SQL do ambiente de desenvolvimento</strong>
                                <small>Exportado do banco de dados dev (.sql)</small>
                            </div>
                        </div>
                        <label class="fu-card-label">
                            <span class="material-symbols-outlined" id="envSqlIcon">upload_file</span>
                            <span id="envSqlName">Selecionar arquivo</span>
                            <input type="file" name="sql_dump" id="envSqlInput" accept=".sql,.txt" required style="display:none">
                        </label>
                    </div>
                </div>

                <div class="env-form-row">
                    <p class="adm-hint" style="margin:0;">
                        O dump será comparado com o <strong>banco de produção atual</strong>.
                        Tabelas novas no dev, removidas ou com colunas diferentes serão destacadas.
                        Nenhuma alteração é feita automaticamente.
                    </p>
                </div>

                <div style="display:flex;justify-content:flex-end;">
                    <button type="submit" class="btn-add-type" id="envSqlCompareBtn">
                        <span class="material-symbols-outlined">schema</span>
                        Comparar banco de dados
                    </button>
                </div>
            </form>

            <div id="envSqlProgress" style="display:none;margin-top:1rem;align-items:center;gap:8px;color:var(--custom-primary);font-size:0.875rem;">
                <span class="material-symbols-outlined" style="animation:spin 1s linear infinite;font-size:1.125rem;">sync</span>
                Analisando dump e banco de dados, aguarde...
            </div>
        </div>
    </details>

    <!-- Resultado SQL (aparece dinamicamente) -->
    <details class="admin-module-accordion" id="envSqlResultAccordion" hidden>
        <summary>
            <span class="material-symbols-outlined">schema</span>
            <div>
                <strong>Resultado da comparação do banco de dados</strong>
                <small id="envSqlResultSummary">—</small>
            </div>
        </summary>

        <div style="padding:1rem 1.5rem;">
            <!-- Contadores -->
            <div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-bottom:1rem;align-items:center;">
                <span class="env-badge env-badge-novo"      id="sqlCntNovo">0 novas</span>
                <span class="env-badge env-badge-modificado" id="sqlCntMod">0 modificadas</span>
                <span class="env-badge env-badge-prod"       id="sqlCntRem">0 removidas</span>
                <span class="env-badge env-badge-igual"      id="sqlCntIgual">0 iguais</span>
            </div>

            <!-- Filtros -->
            <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.75rem;align-items:center;">
                <span style="font-size:0.8rem;font-weight:600;">Filtrar:</span>
                <button type="button" class="sql-filter-btn is-active" data-filter="all">Todos</button>
                <button type="button" class="sql-filter-btn" data-filter="novo">Novas</button>
                <button type="button" class="sql-filter-btn" data-filter="modificado">Modificadas</button>
                <button type="button" class="sql-filter-btn" data-filter="removido">Removidas</button>
                <button type="button" class="sql-filter-btn" data-filter="igual">Iguais</button>
                <input type="text" id="sqlSearchInput" placeholder="Buscar tabela..."
                       style="margin-left:auto;padding:0.3rem 0.6rem;border:1px solid var(--border-color,#e2e8f0);border-radius:var(--ui-radius-md);font-size:0.8rem;min-width:180px;">
            </div>

            <!-- Tabela -->
            <div style="overflow-x:auto;">
                <table class="env-compare-table" id="envSqlTable">
                    <thead>
                        <tr>
                            <th>Tabela</th>
                            <th>Status</th>
                            <th>Colunas Dev</th>
                            <th>Colunas Prod</th>
                            <th>Diferenças</th>
                        </tr>
                    </thead>
                    <tbody id="envSqlBody"></tbody>
                </table>
            </div>
        </div>
    </details>
</div>

<style>
.env-form-row { display:block;width:100%;margin-bottom:0.875rem; }
.env-field-label { display:block;font-size:0.8rem;font-weight:600;margin-bottom:6px;color:var(--custom-primary); }
.env-badge { display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:0.78rem;font-weight:600; }
.env-badge-novo       { background:#dcfce7;color:#15803d; }
.env-badge-modificado { background:#fef9c3;color:#a16207; }
.env-badge-prod       { background:#fee2e2;color:#b91c1c; }
.env-badge-igual      { background:var(--color-gray-100,#f1f5f9);color:var(--color-text-muted,#6b7280); }

.env-filter-btn { padding:3px 10px;border:1px solid var(--border-color,#e2e8f0);border-radius:999px;background:#fff;font-size:0.78rem;cursor:pointer; }
.env-filter-btn.is-active { background:var(--custom-primary,#2563eb);color:#fff;border-color:transparent; }

.env-compare-table { width:100%;border-collapse:collapse;font-size:0.8rem; }
.env-compare-table th { background:var(--custom-gradient);color:#fff;padding:8px 10px;text-align:center;white-space:nowrap; }
.env-compare-table td { padding:6px 10px;border-bottom:1px solid var(--border-color,#e2e8f0);text-align:center;vertical-align:middle; }
.env-compare-table td:nth-child(2) { text-align:left;font-family:monospace;font-size:0.75rem;word-break:break-all; }
.env-compare-table tr:hover td { background:var(--hover-bg,#f8fafc); }
.env-compare-table tr[data-status="igual"] { opacity:.5; }

.env-status-novo       { color:#15803d;font-weight:600; }
.env-status-modificado { color:#a16207;font-weight:600; }
.env-status-apenas_prod{ color:#b91c1c;font-weight:600; }
.env-status-igual      { color:var(--color-text-subtle,#94a3b8); }

@keyframes spin { to { transform:rotate(360deg); } }
.sql-filter-btn { padding:3px 10px;border:1px solid var(--border-color,#e2e8f0);border-radius:999px;background:#fff;font-size:0.78rem;cursor:pointer; }
.sql-filter-btn.is-active { background:var(--custom-primary,#2563eb);color:#fff;border-color:transparent; }
</style>

<script>
(function () {
    function fuCardBind(inputId, cardId, nameId, iconId) {
        const input = document.getElementById(inputId);
        const card  = document.getElementById(cardId);
        const name  = document.getElementById(nameId);
        const icon  = document.getElementById(iconId);
        if (!input) return;
        input.addEventListener('change', function () {
            const f = this.files[0];
            card?.classList.toggle('has-file', !!f);
            if (name) name.textContent = f ? f.name : 'Selecionar arquivo';
            if (icon) icon.textContent = f ? 'description' : 'upload_file';
        });
    }
    fuCardBind('envZipInput', 'envZipCard', 'envZipName', 'envZipIcon');
    fuCardBind('envSqlInput', 'envSqlCard', 'envSqlName', 'envSqlIcon');

    const form           = document.getElementById('envCompareForm');
    const progress       = document.getElementById('envCompareProgress');
    const accordion      = document.getElementById('envResultAccordion');
    const tbody          = document.getElementById('envCompareBody');
    const exportBtn      = document.getElementById('envExportPatchBtn');
    const exportBtnTop   = document.getElementById('envExportPatchBtnTop');
    const selectedCnt    = document.getElementById('envSelectedCount');
    const selectedCntTop = document.getElementById('envSelectedCountTop');
    const selectAll      = document.getElementById('envSelectAll');
    const searchInput    = document.getElementById('envSearchInput');
    const summary        = document.getElementById('envResultSummary');

    let allRows = [];
    let activeFilter = 'all';

    // ── Comparar ──────────────────────────────────────────────────────────
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(form);
        progress.style.display = 'flex';
        form.querySelector('button[type=submit]').disabled = true;
        accordion.hidden = true;
        tbody.innerHTML = '';

        try {
            const res = await fetch('includes/api/admin/env_compare.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) { showToast(data.error || 'Erro na comparação.', 'error'); return; }

            allRows = data.files;
            renderTable(allRows);
            updateCounts(data.counts);
            summary.textContent = `${allRows.length} arquivo(s) analisado(s)`;
            accordion.hidden = false;
            accordion.open = true;
        } catch (err) {
            showToast('Erro de comunicação com o servidor.', 'error');
        } finally {
            progress.style.display = 'none';
            form.querySelector('button[type=submit]').disabled = false;
        }
    });

    // ── Renderizar tabela ─────────────────────────────────────────────────
    function renderTable(rows) {
        const search = (searchInput.value || '').toLowerCase();
        const filtered = rows.filter(r => {
            if (activeFilter !== 'all' && r.status !== activeFilter) return false;
            if (search && !r.path.toLowerCase().includes(search)) return false;
            return true;
        });

        tbody.innerHTML = filtered.map(r => {
            const checked = (r.status === 'novo' || r.status === 'modificado') ? 'checked' : '';
            const disabled = r.status === 'apenas_prod' ? 'disabled' : '';
            const title = r.status === 'apenas_prod' ? 'title="Arquivos apenas em prod nunca entram no patch"' : '';
            return `<tr data-status="${r.status}" data-path="${escHtml(r.path)}">
                <td><input type="checkbox" class="env-row-check" data-path="${escHtml(r.path)}" ${checked} ${disabled} ${title}></td>
                <td>${escHtml(r.path)}</td>
                <td><span class="env-status-${r.status}">${labelStatus(r.status)}</span></td>
                <td>${fmt(r.dev_size, 'B')}</td>
                <td>${fmt(r.prod_size, 'B')}</td>
                <td>${r.dev_lines ?? '—'}</td>
                <td>${r.prod_lines ?? '—'}</td>
                <td style="font-family:monospace;font-size:0.7rem">${r.dev_md5 ? r.dev_md5.substring(0,8)+'…' : '—'}</td>
                <td style="font-family:monospace;font-size:0.7rem">${r.prod_md5 ? r.prod_md5.substring(0,8)+'…' : '—'}</td>
            </tr>`;
        }).join('');

        document.querySelectorAll('.env-row-check').forEach(cb => cb.addEventListener('change', updateExportCount));
        updateExportCount();
    }

    function updateCounts(c) {
        document.getElementById('cntNovo').textContent      = (c.novo || 0) + ' novos';
        document.getElementById('cntMod').textContent       = (c.modificado || 0) + ' modificados';
        document.getElementById('cntProd').textContent      = (c.apenas_prod || 0) + ' apenas em prod';
        document.getElementById('cntIgual').textContent     = (c.igual || 0) + ' iguais';
    }

    function updateExportCount() {
        const checked = document.querySelectorAll('.env-row-check:checked:not(:disabled)');
        const n = checked.length;
        selectedCnt.textContent    = n;
        selectedCntTop.textContent = n;
        exportBtn.disabled    = n === 0;
        exportBtnTop.disabled = n === 0;
    }

    // ── Filtros ───────────────────────────────────────────────────────────
    document.querySelectorAll('.env-filter-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.env-filter-btn').forEach(b => b.classList.remove('is-active'));
            this.classList.add('is-active');
            activeFilter = this.dataset.filter;
            renderTable(allRows);
        });
    });

    searchInput.addEventListener('input', () => renderTable(allRows));

    selectAll.addEventListener('change', function () {
        document.querySelectorAll('.env-row-check:not(:disabled)').forEach(cb => { cb.checked = this.checked; });
        updateExportCount();
    });

    // ── Exportar patch ────────────────────────────────────────────────────
    async function doExport() {
        const checks = document.querySelectorAll('.env-row-check:checked:not(:disabled)');
        const paths = Array.from(checks).map(cb => cb.dataset.path);
        if (!paths.length) return;

        const fd = new FormData();
        fd.append('csrf_token', document.querySelector('[name=csrf_token]').value);
        paths.forEach(p => fd.append('paths[]', p));

        const spinnerHtml = '<span class="material-symbols-outlined" style="animation:spin 1s linear infinite;font-size:18px;">sync</span> Gerando patch...';
        exportBtn.disabled    = true;
        exportBtnTop.disabled = true;
        exportBtn.innerHTML    = spinnerHtml;
        exportBtnTop.innerHTML = spinnerHtml;

        try {
            const res = await fetch('includes/api/admin/env_patch_export.php', { method: 'POST', body: fd });
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                showToast(err.error || 'Erro ao gerar patch.', 'error');
                return;
            }
            const blob = await res.blob();
            const disp = res.headers.get('Content-Disposition') || '';
            const match = disp.match(/filename="([^"]+)"/);
            const fname = match ? match[1] : 'glpi_patch.zip';
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url; a.download = fname; a.click();
            URL.revokeObjectURL(url);
            showToast('Patch gerado com sucesso.', 'success');
        } catch (err) {
            showToast('Erro de comunicação.', 'error');
        } finally {
            exportBtn.disabled    = false;
            exportBtnTop.disabled = false;
            exportBtn.innerHTML    = '<span class="material-symbols-outlined">download</span> Exportar patch ZIP (<span id="envSelectedCount">' + paths.length + '</span> arquivo(s))';
            exportBtnTop.innerHTML = '<span class="material-symbols-outlined">download</span> Exportar patch ZIP (<span id="envSelectedCountTop">' + paths.length + '</span> arquivo(s))';
        }
    }

    exportBtn.addEventListener('click', doExport);
    exportBtnTop.addEventListener('click', doExport);

    function labelStatus(s) {
        return { novo:'Novo', modificado:'Modificado', apenas_prod:'Apenas prod', igual:'Igual' }[s] || s;
    }
    function fmt(v, unit) {
        if (v === null || v === undefined) return '—';
        if (unit === 'B' && v >= 1024) return (v/1024).toFixed(1) + ' KB';
        return v + (unit ? ' ' + unit : '');
    }
    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
})();

// ── Comparação SQL ────────────────────────────────────────────────────────
(function () {
    const input      = document.getElementById('envSqlInput');
    const form       = document.getElementById('envSqlForm');
    const progress   = document.getElementById('envSqlProgress');
    const accordion  = document.getElementById('envSqlResultAccordion');
    const tbody      = document.getElementById('envSqlBody');
    const searchInp  = document.getElementById('sqlSearchInput');
    const summary    = document.getElementById('envSqlResultSummary');

    let allTables = [];
    let activeFilter = 'all';

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(form);
        progress.style.display = 'flex';
        form.querySelector('button[type=submit]').disabled = true;
        accordion.hidden = true;
        tbody.innerHTML = '';

        try {
            const res  = await fetch('includes/api/admin/env_sql_compare.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) { showToast(data.error || 'Erro na comparação SQL.', 'error'); return; }

            allTables = data.tables;
            renderSqlTable(allTables);
            updateSqlCounts(data.counts);
            summary.textContent = `${data.total} tabela(s) analisada(s) — ${data.dev_file}`;
            accordion.hidden = false;
            accordion.open = true;
        } catch (err) {
            showToast('Erro de comunicação com o servidor.', 'error');
        } finally {
            progress.style.display = 'none';
            form.querySelector('button[type=submit]').disabled = false;
        }
    });

    function renderSqlTable(rows) {
        const search   = (searchInp.value || '').toLowerCase();
        const filtered = rows.filter(r => {
            if (activeFilter !== 'all' && r.status !== activeFilter) return false;
            if (search && !r.name.toLowerCase().includes(search)) return false;
            return true;
        });

        tbody.innerHTML = filtered.map(r => {
            const label = { novo:'Nova', modificado:'Modificada', removido:'Removida', igual:'Igual' }[r.status] || r.status;
            const diffCount = r.diffs ? r.diffs.length : 0;
            const diffCell  = diffCount > 0
                ? `<span style="color:var(--color-warning,#d97706);font-weight:600;">${diffCount} coluna(s)</span>`
                : (r.status === 'igual' ? '<span class="adm-subtle">—</span>' : '—');

            const devCols  = r.dev_cols  !== null ? r.dev_cols  : '—';
            const prodCols = r.prod_cols !== null ? r.prod_cols : '—';

            let rows = `<tr data-status="${r.status}">
                <td style="text-align:left;font-family:var(--font-family-mono,monospace);font-size:0.78rem;">${escHtml(r.name)}</td>
                <td><span class="env-status-${r.status}">${label}</span></td>
                <td>${devCols}</td>
                <td>${prodCols}</td>
                <td>${diffCell}</td>
            </tr>`;

            // Sub-linhas de diffs de colunas para tabelas modificadas
            if (r.status === 'modificado' && r.diffs && r.diffs.length > 0) {
                const changeLabel = { novo:'nova', removido:'removida', tipo:'tipo alterado', nullability:'nullability alterado' };
                const colRows = r.diffs.map(d => {
                    const dev  = d.dev  ? `<code>${escHtml(d.dev)}</code>`  : '—';
                    const prod = d.prod ? `<code>${escHtml(d.prod)}</code>` : '—';
                    return `<tr style="background:var(--color-surface-muted,#f8fafc);font-size:0.75rem;">
                        <td style="padding-left:2rem;text-align:left;color:var(--color-text-muted,#64748b);">
                            ↳ <em>${escHtml(d.col)}</em>
                            <span style="margin-left:6px;font-size:0.7rem;background:#fef9c3;color:#a16207;border-radius:4px;padding:1px 5px;">${changeLabel[d.change] || d.change}</span>
                        </td>
                        <td colspan="2">${dev}</td>
                        <td colspan="2">${prod}</td>
                    </tr>`;
                }).join('');
                rows += colRows;
            }

            return rows;
        }).join('');
    }

    function updateSqlCounts(c) {
        document.getElementById('sqlCntNovo').textContent  = (c.novo     || 0) + ' novas';
        document.getElementById('sqlCntMod').textContent   = (c.modificado || 0) + ' modificadas';
        document.getElementById('sqlCntRem').textContent   = (c.removido  || 0) + ' removidas';
        document.getElementById('sqlCntIgual').textContent = (c.igual     || 0) + ' iguais';
    }

    document.querySelectorAll('.sql-filter-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.sql-filter-btn').forEach(b => b.classList.remove('is-active'));
            this.classList.add('is-active');
            activeFilter = this.dataset.filter;
            renderSqlTable(allTables);
        });
    });

    searchInp.addEventListener('input', () => renderSqlTable(allTables));

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
})();
</script>
