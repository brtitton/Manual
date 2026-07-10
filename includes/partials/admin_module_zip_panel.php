<?php
$mzManifestPath = __DIR__ . '/../config/module_zip_manifest.json';
$mzManifest     = is_file($mzManifestPath) ? json_decode(file_get_contents($mzManifestPath), true) : [];
$mzModulos      = $mzManifest['modulos'] ?? [];

$mzTabs = [];
foreach ($mzModulos as $m) {
    $mzTabs[$m['tab'] ?? 'geral'][] = $m;
}
$mzTabLabels = [
    'overview'     => 'Visão Geral',
    'builder'      => 'Regras',
    'connectors'   => 'Conectores',
    'integrations' => 'Integrações',
    'ops'          => 'Ops',
    'envio-lote'   => 'Envio em Lote',
    'geral'        => 'Geral',
];
?>

<!-- ACCORDION — Download de Módulos -->
<details class="automation-card automation-accordion" id="mzAccordion">
    <summary class="automation-card-header">
        <div class="automation-card-header-left">
            <span class="material-symbols-outlined automation-card-icon" style="color:var(--custom-primary)">folder_zip</span>
            <div>
                <h3 class="automation-card-title">Download de Módulos</h3>
                <p class="automation-card-subtitle">Baixe o .zip com todos os arquivos de cada módulo da Automação</p>
            </div>
        </div>
        <span class="automation-accordion-chevron material-symbols-outlined">expand_more</span>
    </summary>

    <div class="automation-accordion-body">

        <!-- Filtro por tab -->
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:1.25rem" id="mzTabFilter">
            <button type="button" class="mz-tab-btn active" data-tab="all" onclick="mzFilterTab('all',this)">Todos</button>
            <?php foreach (array_keys($mzTabs) as $tabKey): ?>
                <button type="button" class="mz-tab-btn" data-tab="<?= htmlspecialchars($tabKey, ENT_QUOTES) ?>"
                        onclick="mzFilterTab(<?= json_encode($tabKey) ?>,this)">
                    <?= htmlspecialchars($mzTabLabels[$tabKey] ?? ucfirst($tabKey), ENT_QUOTES) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <!-- Grid de módulos -->
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px;margin-bottom:1.5rem" id="mzGrid">
            <?php foreach ($mzModulos as $m): ?>
                <?php $nArq = count($m['arquivos'] ?? []); ?>
                <div class="mz-card" data-tab="<?= htmlspecialchars($m['tab'] ?? 'geral', ENT_QUOTES) ?>">
                    <div class="mz-card-top">
                        <div>
                            <p class="mz-card-tab"><?= htmlspecialchars($mzTabLabels[$m['tab'] ?? 'geral'] ?? ($m['tab'] ?? ''), ENT_QUOTES) ?></p>
                            <p class="mz-card-name"><?= htmlspecialchars($m['nome'], ENT_QUOTES) ?></p>
                            <p class="mz-card-desc"><?= htmlspecialchars($m['descricao'] ?? '', ENT_QUOTES) ?></p>
                        </div>
                    </div>
                    <div class="mz-card-footer">
                        <span class="mz-badge"><?= $nArq ?> arquivo<?= $nArq !== 1 ? 's' : '' ?></span>
                        <a href="includes/api/admin/module_zip_download.php?modulo=<?= urlencode($m['id']) ?>"
                           class="mz-btn-dl" data-no-loader title="Baixar .zip do módulo">
                            <span class="material-symbols-outlined">download</span>
                            Baixar .zip
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Detectar não catalogados -->
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:1rem;padding:.75rem 1rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px">
            <span class="material-symbols-outlined" style="color:var(--custom-primary);font-size:20px">radar</span>
            <div style="flex:1;font-size:13px;color:#475569">
                <strong style="color:#1e293b">Detectar módulos não catalogados</strong>
                <span style="display:block;font-size:11.5px;margin-top:1px">Escaneia os arquivos PHP e lista accordions que ainda não estão no manifesto.</span>
            </div>
            <button type="button" onclick="mzDetectar()" id="mzBtnDetectar"
                    style="display:inline-flex;align-items:center;gap:6px;font-size:.875rem;padding:.45rem 1rem;background:var(--custom-gradient)!important;color:#fff;border:none;border-radius:var(--ui-radius-md,8px);cursor:pointer;font-weight:600;white-space:nowrap">
                <span class="material-symbols-outlined" style="font-size:17px">search</span>
                Escanear
            </button>
        </div>
        <div id="mzScanResult" style="display:none;margin-bottom:1.25rem"></div>

        <!-- Editor de catálogo -->
        <details class="mz-editor-wrap" id="mzEditorWrap">
            <summary class="mz-editor-toggle">
                <span class="material-symbols-outlined">edit_note</span>
                Editar catálogo (JSON)
                <span class="material-symbols-outlined mz-editor-chevron">expand_more</span>
            </summary>
            <div class="mz-editor-body">
                <p style="font-size:12px;color:#64748b;margin:0 0 .75rem">
                    Edite o JSON e clique em <strong>Salvar catálogo</strong>. Arquivos ausentes serão reportados sem cancelar o salvamento.
                </p>
                <textarea id="mzJsonEditor" spellcheck="false"><?= htmlspecialchars(
                    json_encode($mzManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ENT_QUOTES, 'UTF-8'
                ) ?></textarea>
                <div id="mzAusentes" style="display:none;margin-top:.75rem;padding:.75rem 1rem;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;font-size:12.5px;color:#991b1b"></div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:1rem">
                    <button type="button" onclick="mzResetEditor()" style="font-size:.875rem;padding:.45rem 1rem;border:1px solid #cbd5e1;background:#f8fafc;border-radius:var(--ui-radius-md,8px);cursor:pointer">
                        <span class="material-symbols-outlined" style="font-size:16px;vertical-align:-3px">refresh</span>
                        Restaurar original
                    </button>
                    <button type="button" onclick="mzSalvarCatalogo()" style="font-size:.875rem;padding:.45rem 1rem;background:var(--custom-gradient)!important;color:#fff;border:none;border-radius:var(--ui-radius-md,8px);cursor:pointer;display:inline-flex;align-items:center;gap:6px">
                        <span class="material-symbols-outlined" style="font-size:16px">save</span>
                        Salvar catálogo
                    </button>
                </div>
            </div>
        </details>

    </div>
</details>

<style>
.mz-tab-btn {
    font-size: 12px;
    padding: .3rem .75rem;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    background: #f8fafc;
    color: #64748b;
    cursor: pointer;
    transition: all .18s;
}
.mz-tab-btn:hover, .mz-tab-btn.active {
    background: var(--custom-primary);
    color: #fff;
    border-color: var(--custom-primary);
}
.mz-card {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    display: flex;
    flex-direction: column;
    transition: box-shadow .18s;
}
.mz-card:hover { box-shadow: 0 4px 14px rgba(0,0,0,.08); }
.mz-card[hidden] { display: none !important; }
.mz-card-top { padding: .875rem 1rem; flex: 1; }
.mz-card-tab {
    font-size: 10.5px;
    font-weight: 600;
    color: var(--custom-primary);
    text-transform: uppercase;
    letter-spacing: .06em;
    margin: 0 0 3px;
}
.mz-card-name {
    font-size: 13.5px;
    font-weight: 600;
    color: #1e293b;
    margin: 0 0 4px;
}
.mz-card-desc {
    font-size: 12px;
    color: #64748b;
    margin: 0;
    line-height: 1.4;
}
.mz-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: .6rem 1rem;
    border-top: 1px solid #f1f5f9;
}
.mz-badge {
    font-size: 11px;
    color: #94a3b8;
}
.mz-btn-dl {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12.5px;
    font-weight: 600;
    padding: .3rem .75rem;
    background: var(--custom-gradient) !important;
    color: #fff !important;
    border-radius: 7px;
    text-decoration: none;
    transition: opacity .18s;
}
.mz-btn-dl:hover { opacity: .88; }
.mz-btn-dl .material-symbols-outlined { font-size: 15px; }
.mz-editor-wrap {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
}
.mz-editor-toggle {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: .75rem 1rem;
    background: #f8fafc;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    color: #475569;
    list-style: none;
    user-select: none;
}
.mz-editor-toggle::-webkit-details-marker { display: none; }
.mz-editor-toggle::marker { display: none; content: ''; }
.mz-editor-toggle .material-symbols-outlined:first-child { color: var(--custom-primary); font-size: 18px; }
.mz-editor-chevron { margin-left: auto; font-size: 18px; transition: transform .25s; }
#mzEditorWrap[open] .mz-editor-chevron { transform: rotate(180deg); }
.mz-editor-body { padding: 1rem; background: #fff; }
#mzJsonEditor {
    width: 100%;
    min-height: 340px;
    font-family: 'Consolas', 'Courier New', monospace;
    font-size: 12.5px;
    line-height: 1.5;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: .75rem;
    resize: vertical;
    color: #1e293b;
    background: #f8fafc;
    outline: none;
}
#mzJsonEditor:focus { border-color: var(--custom-primary); }
</style>

<script>
(function () {
    const _mzOriginal = document.getElementById('mzJsonEditor')?.value || '';

    window.mzFilterTab = function (tab, btn) {
        document.querySelectorAll('.mz-tab-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        document.querySelectorAll('#mzGrid .mz-card').forEach(card => {
            card.hidden = tab !== 'all' && card.dataset.tab !== tab;
        });
    };

    window.mzDetectar = async function () {
        const btn = document.getElementById('mzBtnDetectar');
        const res_div = document.getElementById('mzScanResult');
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:17px;animation:spin 1s linear infinite">progress_activity</span> Escaneando…';

        try {
            const res  = await fetch('includes/api/admin/module_zip_scan.php');
            const data = await res.json();

            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:17px">search</span> Escanear';

            if (!data.success) { showToast(data.message || 'Erro.', 'error'); return; }

            res_div.style.display = 'block';

            if (!data.nao_catalogados.length) {
                res_div.innerHTML = '<div style="padding:.75rem 1rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-size:13px;color:#166534">' +
                    '<strong>Tudo catalogado!</strong> ' + data.total_catalogados + ' módulos no manifesto, nenhum accordion faltando.</div>';
                return;
            }

            let html = '<div style="padding:.75rem 1rem;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;font-size:13px;color:#92400e;margin-bottom:.75rem">' +
                '<strong>' + data.nao_catalogados.length + ' accordion(s) não catalogado(s)</strong> — adicione-os ao manifesto via editor abaixo.</div>';

            html += '<table class="ce-table"><thead><tr><th>ID detectado</th><th>Arquivo fonte</th><th>Tipo</th><th>Ação</th></tr></thead><tbody>';
            data.nao_catalogados.forEach(function(item) {
                html += '<tr>' +
                    '<td><code>' + item.id + '</code></td>' +
                    '<td style="font-size:11.5px;color:#64748b">' + item.fonte + '</td>' +
                    '<td style="font-size:11.5px">' + item.tipo + '</td>' +
                    '<td><button type="button" onclick="mzAdicionarRascunho(' + JSON.stringify(item.id) + ')" ' +
                    'style="font-size:12px;padding:.25rem .6rem;background:var(--custom-gradient)!important;color:#fff;border:none;border-radius:6px;cursor:pointer">+ Adicionar</button></td>' +
                    '</tr>';
            });
            html += '</tbody></table>';
            res_div.innerHTML = html;

        } catch (e) {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:17px">search</span> Escanear';
            showToast('Erro: ' + e.message, 'error');
        }
    };

    window.mzAdicionarRascunho = function (id) {
        const editor = document.getElementById('mzJsonEditor');
        if (!editor) return;
        let manifest;
        try { manifest = JSON.parse(editor.value); } catch(e) { showToast('JSON inválido no editor.', 'error'); return; }
        const jaExiste = (manifest.modulos || []).some(function(m){ return m.id === id; });
        if (jaExiste) { showToast('Módulo "' + id + '" já existe no editor.', 'info'); return; }
        manifest.modulos = manifest.modulos || [];
        manifest.modulos.push({
            id: id,
            nome: '(preencher) ' + id,
            tab: '(preencher)',
            descricao: '(preencher)',
            arquivos: []
        });
        editor.value = JSON.stringify(manifest, null, 2);
        document.getElementById('mzEditorWrap').open = true;
        editor.focus();
        showToast('Rascunho de "' + id + '" adicionado ao editor. Preencha nome, tab e arquivos.', 'info');
    };

    window.mzResetEditor = function () {
        const el = document.getElementById('mzJsonEditor');
        if (el) el.value = _mzOriginal;
        document.getElementById('mzAusentes').style.display = 'none';
    };

    window.mzSalvarCatalogo = async function () {
        const el     = document.getElementById('mzJsonEditor');
        const ausDiv = document.getElementById('mzAusentes');
        ausDiv.style.display = 'none';

        let parsed;
        try { parsed = JSON.parse(el.value); }
        catch (e) { showToast('JSON inválido: ' + e.message, 'error'); return; }

        try {
            const res = await fetch('includes/api/admin/module_zip_save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ json: JSON.stringify(parsed), csrf_token: window.CSRF_TOKEN }),
            });
            const data = await res.json();
            if (!data.success) { showToast(data.message || 'Erro ao salvar.', 'error'); return; }
            showToast(data.message + ' (' + data.modulos + ' módulos)', 'success');
            if (data.ausentes?.length) {
                ausDiv.style.display = 'block';
                ausDiv.innerHTML = '<strong>Arquivos não encontrados no disco:</strong><br>' +
                    data.ausentes.map(f => '• ' + f).join('<br>');
            }
        } catch (e) {
            showToast('Erro na requisição.', 'error');
        }
    };
})();
</script>
