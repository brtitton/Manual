(function () {
    'use strict';

    const state = {
        page: 1, pages: 1,
        busca: '', nivel: '', ativo: '',
        selectedIds: new Set(),
        templates: [],
        templatesCached: false,
    };

    let pagerUe = null;
    const $   = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

    function fmtDate(d) {
        if (!d) return '—';
        const dt = new Date(d.replace(' ', 'T'));
        return dt.toLocaleDateString('pt-BR') + ' ' + dt.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    }

    function fmtSize(b) {
        if (b >= 1048576) return (b / 1048576).toFixed(1) + ' MB';
        if (b >= 1024)    return (b / 1024).toFixed(0) + ' KB';
        return b + ' B';
    }

    function niveisLabel(n) {
        const map = { admin: 'Admin', dev: 'Dev', tecnico: 'Técnico', usuario: 'Usuário' };
        return map[n] || (n || '—');
    }

    function openModal(modalId, backdropId) {
        const m = $(modalId), b = $(backdropId);
        if (m && m.parentElement !== document.body) document.body.appendChild(m);
        if (b && b.parentElement !== document.body) document.body.appendChild(b);
        if (m) m.classList.add('is-open');
        if (b) b.classList.add('is-open');
    }
    function closeModal(modalId, backdropId) {
        const m = $(modalId), b = $(backdropId);
        if (m) m.classList.remove('is-open');
        if (b) b.classList.remove('is-open');
    }

    async function api(url, opts = {}) {
        const r = await fetch(url, { ...opts, credentials: 'same-origin' });
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    }

    /* ---------------------------------------------------------------
       GRID de usuários
    --------------------------------------------------------------- */
    async function loadUsuarios() {
        const tbody = $('ueTbody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="10" class="ce-empty">Carregando…</td></tr>';
        try {
            const params = new URLSearchParams({ page: state.page, busca: state.busca, nivel: state.nivel, ativo: state.ativo });
            const d = await api('includes/api/usuarios/listar_usuarios_grid.php?' + params);
            if (!d.success) { tbody.innerHTML = `<tr><td colspan="10" class="ce-empty">${esc(d.message || 'Erro ao carregar.')}</td></tr>`; return; }

            state.pages = d.pages || 1;

            if (!d.rows.length) {
                tbody.innerHTML = '<tr><td colspan="10" class="ce-empty">Nenhum usuário encontrado.</td></tr>';
            } else {
                tbody.innerHTML = d.rows.map(r => `<tr>
                    <td><input type="checkbox" class="ue-ck-row" data-id="${r.id}" ${state.selectedIds.has(r.id) ? 'checked' : ''}></td>
                    <td><strong>${esc(r.nome)}</strong></td>
                    <td><small>${esc(r.cpf || '—')}</small></td>
                    <td><small>${esc(r.matricula || '—')}</small></td>
                    <td><small class="${!r.email ? 'ce-sem-email' : ''}">${esc(r.email || '—')}</small></td>
                    <td><small class="${!r.email_particular ? 'ce-sem-email' : ''}">${esc(r.email_particular || '—')}</small></td>
                    <td><small>${esc(r.cargo || '—')}</small></td>
                    <td><small>${esc(r.setor || '—')}</small></td>
                    <td><small>${esc(niveisLabel(r.nivel))}</small></td>
                    <td>${Number(r.ativo) === 1
                        ? '<span class="ce-status ce-status--enviado">Ativo</span>'
                        : '<span class="ce-status ce-status--erro">Inativo</span>'}</td>
                </tr>`).join('');

                tbody.querySelectorAll('.ue-ck-row').forEach(ck => {
                    ck.addEventListener('change', () => {
                        const id = Number(ck.dataset.id);
                        ck.checked ? state.selectedIds.add(id) : state.selectedIds.delete(id);
                        updateEnviarBtn();
                        syncCkAll();
                    });
                });
            }

            syncCkAll();
            updateEnviarBtn();

            const pag = $('uePagination');
            if (pag) {
                pag.style.display = state.pages > 1 ? 'flex' : 'none';
                $('uePagInfo').textContent = `Página ${state.page} de ${state.pages}`;
                $('uePrevPage').disabled = state.page <= 1;
                $('ueNextPage').disabled = state.page >= state.pages;
            }
            if (!pagerUe && window.criarPagerTopo) pagerUe = window.criarPagerTopo('ueTable', (cmd) => {
                const p = window.resolverPagina(cmd, state.page, state.pages);
                if (p && p !== state.page) { state.page = p; loadUsuarios(); }
            });
            if (pagerUe) pagerUe.update(state.page, state.pages, (typeof d.total === 'number' ? d.total : 0));
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="10" class="ce-empty">Erro: ${esc(e.message)}</td></tr>`;
        }
    }

    function syncCkAll() {
        const ckAll = $('ueCkAll');
        if (!ckAll) return;
        const rows = [...document.querySelectorAll('.ue-ck-row')];
        ckAll.checked = rows.length > 0 && rows.every(ck => ck.checked);
    }

    function updateEnviarBtn() {
        const btn = $('btnUeEnviarSelecionados');
        const n   = state.selectedIds.size;
        if ($('ueSelecionadosCount')) $('ueSelecionadosCount').textContent = n;
        if (btn) btn.disabled = n === 0;
    }

    // Busca no servidor todos os IDs do filtro atual e marca/desmarca todos.
    async function selecionarTodosDoFiltro(marcar) {
        const ckAll = $('ueCkAll');
        if (ckAll) ckAll.disabled = true;
        try {
            const d = await api('includes/api/usuarios/listar_usuarios_grid.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    only_ids: 1,
                    busca: state.busca, nivel: state.nivel, ativo: state.ativo,
                }),
            });
            if (!d.success) { showToast(d.message || 'Erro ao selecionar todos.', 'error'); return; }
            (d.ids || []).forEach(id => marcar ? state.selectedIds.add(id) : state.selectedIds.delete(id));
            updateEnviarBtn();
            document.querySelectorAll('.ue-ck-row').forEach(ck => {
                ck.checked = state.selectedIds.has(Number(ck.dataset.id));
            });
            showToast(marcar ? `${d.total} usuário(s) do filtro selecionado(s).` : 'Seleção removida.', 'success');
        } catch (e) {
            showToast('Erro ao selecionar todos do filtro.', 'error');
        } finally {
            if (ckAll) ckAll.disabled = false;
        }
    }

    /* ---------------------------------------------------------------
       Templates de e-mail
    --------------------------------------------------------------- */
    async function loadTemplates() {
        try {
            const d = await api('includes/api/usuarios/salvar_template_usuario.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, acao: 'listar' }),
            });
            if (d.success) {
                state.templates       = d.templates || [];
                state.templatesCached = true;
                renderTemplatesTable();
            }
        } catch (e) { showToast('Erro ao carregar templates.', 'error'); }
    }

    function renderTemplatesTable() {
        const tbody = $('ueTplTbody');
        if (!tbody) return;
        if (!state.templates.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="ce-empty">Nenhum template cadastrado.</td></tr>';
            return;
        }
        tbody.innerHTML = state.templates.map(t => {
            const arquivo = t.arquivo_anexo ? t.arquivo_anexo.split('/').pop() : '';
            return `<tr>
                <td><strong>${esc(t.nome)}</strong></td>
                <td><small>${esc(t.assunto)}</small></td>
                <td><small>${arquivo
                    ? `<span class="ce-pdf-chip"><span class="material-symbols-outlined" style="font-size:14px;color:#2563eb">description</span> ${esc(arquivo)}</span>`
                    : '<em style="color:var(--text-muted,#9ca3af)">Sem anexo</em>'}</small></td>
                <td><small>${fmtDate(t.updated_at)}</small></td>
                <td style="text-align:center;white-space:nowrap">
                    <button class="ce-btn-edit" data-id="${t.id}" title="Editar template">
                        <span class="material-symbols-outlined" style="font-size:18px">edit</span>
                    </button>
                    <button class="ce-btn-del" data-id="${t.id}" title="Excluir template">
                        <span class="material-symbols-outlined" style="font-size:18px;color:#ef4444">delete</span>
                    </button>
                </td>
            </tr>`;
        }).join('');

        tbody.querySelectorAll('.ce-btn-edit').forEach(btn =>
            btn.addEventListener('click', () => openTplModal(Number(btn.dataset.id))));
        tbody.querySelectorAll('.ce-btn-del').forEach(btn =>
            btn.addEventListener('click', () => excluirTemplate(Number(btn.dataset.id))));
    }

    async function excluirTemplate(id) {
        if (window.confirmDialog) {
            const ok = await confirmDialog({ type: 'danger', title: 'Excluir template', message: 'Esta ação não pode ser desfeita.' });
            if (!ok) return;
        } else if (!confirm('Excluir este template?')) return;
        try {
            const d = await api('includes/api/usuarios/salvar_template_usuario.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, acao: 'excluir', id }),
            });
            if (d.success) { showToast(d.message, 'success'); state.templatesCached = false; loadTemplates(); }
            else showToast(d.message, 'error');
        } catch (e) { showToast('Erro ao excluir.', 'error'); }
    }

    function setAnexoVinculado(path) {
        const preview = $('ueAnexoVinculadoPreview');
        if (!path) {
            preview.style.display = 'none';
            $('ueTplArquivoAtual').value = '';
            return;
        }
        $('ueAnexoVinculadoNome').textContent = path.split('/').pop();
        $('ueTplArquivoAtual').value = path;
        preview.style.display = 'flex';
    }

    async function openTplModal(id) {
        $('ueTplId').value       = id || '';
        $('ueTplNome').value     = '';
        $('ueTplAssunto').value  = '';
        $('ueTplCorpo').value    = '';
        $('ueTplUploadStatus').textContent = '';
        $('ueModalTplTitle').textContent = id ? 'Editar template' : 'Novo template';
        setAnexoVinculado('');

        if (id) {
            try {
                const d = await api('includes/api/usuarios/salvar_template_usuario.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, acao: 'buscar', id }),
                });
                const tpl = d.template || {};
                $('ueTplNome').value    = tpl.nome       || '';
                $('ueTplAssunto').value = tpl.assunto    || '';
                $('ueTplCorpo').value   = tpl.corpo_html || '';
                setAnexoVinculado(tpl.arquivo_anexo || '');
            } catch (e) { /* silencioso */ }
        }
        openModal('ueModalTpl', 'ueModalTplBackdrop');
    }

    async function uploadAnexo(file) {
        $('ueTplUploadStatus').innerHTML = '<span class="ce-spin" style="display:inline-block">⟳</span> Enviando…';
        const fd = new FormData();
        fd.append('arquivo', file);
        fd.append('csrf_token', window.CSRF_TOKEN);
        try {
            const r = await fetch('includes/api/usuarios/upload_template_usuario_anexo.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const d = await r.json();
            if (d.success) {
                $('ueTplUploadStatus').textContent = '✓ ' + d.name + ' (' + fmtSize(d.size) + ')';
                setAnexoVinculado(d.path);
                showToast('Arquivo enviado.', 'success');
            } else {
                $('ueTplUploadStatus').textContent = '✗ ' + d.message;
                showToast(d.message, 'error');
            }
        } catch (e) {
            $('ueTplUploadStatus').textContent = '✗ Erro no upload.';
            showToast('Erro ao enviar arquivo.', 'error');
        }
    }

    async function salvarTemplate() {
        const id      = parseInt($('ueTplId').value) || 0;
        const nome    = $('ueTplNome').value.trim();
        const assunto = $('ueTplAssunto').value.trim();
        const corpo   = $('ueTplCorpo').value.trim();
        const arquivo = $('ueTplArquivoAtual').value;

        if (!nome || !assunto || !corpo) {
            showToast('Nome, assunto e corpo são obrigatórios.', 'error'); return;
        }
        try {
            const d = await api('includes/api/usuarios/salvar_template_usuario.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, acao: 'salvar', id, nome, assunto, corpo_html: corpo, arquivo_anexo: arquivo }),
            });
            if (d.success) {
                showToast(d.message, 'success');
                closeModal('ueModalTpl', 'ueModalTplBackdrop');
                state.templatesCached = false;
                loadTemplates();
            } else { showToast(d.message, 'error'); }
        } catch (e) { showToast('Erro ao salvar template.', 'error'); }
    }

    /* ---------------------------------------------------------------
       Envio em lote
    --------------------------------------------------------------- */
    function preencherSelectTemplate() {
        const sel = $('ueSelectTemplate');
        sel.innerHTML = state.templates.length
            ? '<option value="">Selecione um template…</option>' + state.templates.map(t =>
                `<option value="${t.id}" data-assunto="${esc(t.assunto)}" data-arquivo="${esc(t.arquivo_anexo || '')}">${esc(t.nome)}</option>`
              ).join('')
            : '<option value="">Nenhum template cadastrado.</option>';
        $('ueTemplatePreview').style.display = 'none';
    }

    async function abrirModalEnvio() {
        if (!state.templatesCached) await loadTemplates();
        $('ueEnvioCount').textContent = state.selectedIds.size;
        preencherSelectTemplate();
        await carregarLoteConfig();
        openModal('ueModalEnvio', 'ueModalEnvioBackdrop');
    }

    const loteConfig = { tamanho: 30, pausa: 30 };

    async function carregarLoteConfig() {
        try {
            const d = await api('includes/api/contratos/email_lote_config.php');
            if (d.success) {
                loteConfig.tamanho = d.tamanho; loteConfig.pausa = d.pausa;
                aplicarLoteConfigNaUI();
            }
        } catch (e) { /* usa defaults */ }
    }

    function aplicarLoteConfigNaUI() {
        const t = $('ueLoteTamanho'), p = $('uePausa');
        if (t) t.value = loteConfig.tamanho;
        if (p) p.value = loteConfig.pausa;
        const tl = $('ueLoteTamanhoLbl'), pl = $('uePausaLbl');
        if (tl) tl.textContent = loteConfig.tamanho;
        if (pl) pl.textContent = loteConfig.pausa;
    }

    async function salvarLoteConfig() {
        const tamanho = Math.max(1, Math.min(200, parseInt($('ueLoteTamanho').value) || 30));
        const pausa   = Math.max(0, Math.min(600, parseInt($('uePausa').value) || 30));
        try {
            const d = await api('includes/api/contratos/email_lote_config.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, tamanho, pausa }),
            });
            if (d.success) {
                loteConfig.tamanho = d.tamanho; loteConfig.pausa = d.pausa;
                aplicarLoteConfigNaUI();
                showToast('Configuração de lote salva.', 'success');
            } else showToast(d.message || 'Erro ao salvar.', 'error');
        } catch (e) { showToast('Erro ao salvar configuração.', 'error'); }
    }

    function sleepComContagem(ms, onTick) {
        return new Promise(resolve => {
            let restante = Math.ceil(ms / 1000);
            onTick(restante);
            const t = setInterval(() => {
                restante--;
                if (restante <= 0) { clearInterval(t); resolve(); }
                else onTick(restante);
            }, 1000);
        });
    }

    async function confirmarEnvio() {
        const tplId = parseInt($('ueSelectTemplate').value);
        if (!tplId) { showToast('Selecione um template.', 'error'); return; }

        const tamanhoLote = Math.max(1, Math.min(200, parseInt($('ueLoteTamanho')?.value) || loteConfig.tamanho));
        const pausaMs     = Math.max(0, Math.min(600, parseInt($('uePausa')?.value) || loteConfig.pausa)) * 1000;

        const ids = [...state.selectedIds];
        const lotes = [];
        for (let i = 0; i < ids.length; i += tamanhoLote) lotes.push(ids.slice(i, i + tamanhoLote));

        const btn  = $('ueBtnConfirmarEnvio');
        const prog = $('ueEnvioProgresso');
        const bar  = $('ueEnvioProgressoBar');
        const txt  = $('ueEnvioProgressoTxt');
        btn.disabled = true;
        if (prog) prog.style.display = 'block';

        let enviados = 0, aguardando = 0, erros = 0, feitos = 0;

        try {
            for (let l = 0; l < lotes.length; l++) {
                btn.innerHTML = '<span class="material-symbols-outlined ce-spin">autorenew</span> Enviando lote ' + (l + 1) + '/' + lotes.length + '…';
                if (txt) txt.textContent = `Lote ${l + 1} de ${lotes.length} — enviando ${lotes[l].length} e-mail(s)…`;
                try {
                    const d = await api('includes/api/usuarios/enviar_email_usuario.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, ids: lotes[l], template_id: tplId }),
                    });
                    if (d.success) {
                        enviados += d.enviados || 0; aguardando += d.aguardando || 0; erros += d.erros || 0;
                    } else { erros += lotes[l].length; }
                } catch (e) { erros += lotes[l].length; }

                feitos += lotes[l].length;
                if (bar) bar.style.width = Math.round((feitos / ids.length) * 100) + '%';

                if (l < lotes.length - 1) {
                    await sleepComContagem(pausaMs, (seg) => {
                        if (txt) txt.textContent = `Aguardando ${seg}s antes do próximo lote… (${feitos}/${ids.length} processados)`;
                    });
                }
            }
            showToast(`Enviados: ${enviados} | Aguardando validação: ${aguardando} | Erros: ${erros}`, erros > 0 ? 'info' : 'success');
            closeModal('ueModalEnvio', 'ueModalEnvioBackdrop');
            state.selectedIds.clear();
            loadUsuarios();
        } catch (e) {
            showToast('Erro na requisição de envio.', 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">send</span> Confirmar envio';
            if (prog) prog.style.display = 'none';
            if (bar) bar.style.width = '0';
        }
    }

    /* ---------------------------------------------------------------
       Bind de eventos
    --------------------------------------------------------------- */
    function bindEvents() {
        if (!$('ueTbody')) return;

        let timer;
        $('ueBusca')?.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { state.busca = $('ueBusca').value.trim(); state.page = 1; loadUsuarios(); }, 350);
        });
        $('ueFiltroNivel')?.addEventListener('change', () => { state.nivel = $('ueFiltroNivel').value; state.page = 1; loadUsuarios(); });
        $('ueFiltroAtivo')?.addEventListener('change', () => { state.ativo = $('ueFiltroAtivo').value; state.page = 1; loadUsuarios(); });
        $('uePrevPage')?.addEventListener('click', () => { if (state.page > 1) { state.page--; loadUsuarios(); } });
        $('ueNextPage')?.addEventListener('click', () => { if (state.page < state.pages) { state.page++; loadUsuarios(); } });

        $('ueCkAll')?.addEventListener('change', function () {
            const marcar = this.checked;
            document.querySelectorAll('.ue-ck-row').forEach(ck => {
                ck.checked = marcar;
                const id = Number(ck.dataset.id);
                marcar ? state.selectedIds.add(id) : state.selectedIds.delete(id);
            });
            updateEnviarBtn();
            selecionarTodosDoFiltro(marcar);
        });

        $('btnUeEnviarSelecionados')?.addEventListener('click', abrirModalEnvio);
        $('ueBtnSalvarLoteConfig')?.addEventListener('click', salvarLoteConfig);
        $('ueModalEnvioClose')?.addEventListener('click', () => closeModal('ueModalEnvio', 'ueModalEnvioBackdrop'));
        $('ueModalEnvioCancelar')?.addEventListener('click', () => closeModal('ueModalEnvio', 'ueModalEnvioBackdrop'));
        $('ueModalEnvioBackdrop')?.addEventListener('click', () => closeModal('ueModalEnvio', 'ueModalEnvioBackdrop'));
        $('ueBtnConfirmarEnvio')?.addEventListener('click', confirmarEnvio);
        $('ueSelectTemplate')?.addEventListener('change', function () {
            const opt = this.selectedOptions[0];
            if (!opt || !opt.value) { $('ueTemplatePreview').style.display = 'none'; return; }
            $('uePrevAssunto').textContent = opt.dataset.assunto || '';
            $('uePrevArquivo').textContent = opt.dataset.arquivo ? opt.dataset.arquivo.split('/').pop() : 'Sem anexo';
            $('ueTemplatePreview').style.display = 'block';
        });

        $('btnUeNovoTemplate')?.addEventListener('click', () => openTplModal(null));
        $('ueModalTplClose')?.addEventListener('click', () => closeModal('ueModalTpl', 'ueModalTplBackdrop'));
        $('ueModalTplCancelar')?.addEventListener('click', () => closeModal('ueModalTpl', 'ueModalTplBackdrop'));
        $('ueModalTplBackdrop')?.addEventListener('click', () => closeModal('ueModalTpl', 'ueModalTplBackdrop'));
        $('ueBtnSalvarTemplate')?.addEventListener('click', salvarTemplate);
        $('ueTplArquivoUpload')?.addEventListener('change', function () {
            if (this.files[0]) uploadAnexo(this.files[0]);
        });
        $('ueBtnRemoverAnexo')?.addEventListener('click', () => setAnexoVinculado(''));

        // Inserir variável no cursor do textarea ao clicar na tag
        document.querySelectorAll('#ueModalTpl .ce-var-tag').forEach(tag => {
            tag.addEventListener('click', () => {
                const ta = $('ueTplCorpo');
                const v  = tag.dataset.var;
                const start = ta.selectionStart, end = ta.selectionEnd;
                ta.value = ta.value.slice(0, start) + v + ta.value.slice(end);
                ta.focus();
                ta.selectionStart = ta.selectionEnd = start + v.length;
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindEvents);
    } else {
        bindEvents();
    }

    window.AdminUsuariosEnvio = {
        load: () => { if (!$('ueTbody')) return; loadUsuarios(); if (!state.templatesCached) loadTemplates(); },
    };
})();
