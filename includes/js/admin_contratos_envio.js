// Helper global de paginação da grid (topo-direita + rodapé) — reutilizado
// pelas grids de Correios, Indexador e Usuários. Injeta uma barra acima e outra
// abaixo da tabela e devolve update(page, pages, total). onGo recebe
// 'first'|'prev'|'next'|'last'|<número> e deve navegar/recarregar.
window.criarPagerTopo = window.criarPagerTopo || function (tableId, onGo) {
    const table = document.getElementById(tableId);
    if (!table) return { update() {} };
    const wrap = table.closest('.ce-table-wrap') || table.parentElement || table;
    const controls = `
        <span class="pgt-info" style="font-size:.8rem;color:var(--text-muted,#6b7280)"></span>
        <button type="button" class="btn-secondary btn-sm pgt-first" title="Primeira página">&#171;</button>
        <button type="button" class="btn-secondary btn-sm pgt-prev" title="Anterior">&#8249;</button>
        <span class="pgt-jump" style="font-size:.8rem;color:var(--text-muted,#6b7280);display:inline-flex;align-items:center;gap:.3rem">ir p/ <input type="number" class="pgt-input" min="1" style="width:56px;padding:.2rem .35rem;border:1px solid #e5e7eb;border-radius:6px;text-align:center;font-size:.8rem"></span>
        <button type="button" class="btn-secondary btn-sm pgt-next" title="Próxima">&#8250;</button>
        <button type="button" class="btn-secondary btn-sm pgt-last" title="Última página">&#187;</button>`;

    function build(id, topo) {
        let bar = document.getElementById(id);
        if (bar) return bar;
        bar = document.createElement('div');
        bar.id = id;
        bar.style.cssText = 'display:none;justify-content:flex-end;align-items:center;gap:.5rem;' + (topo ? 'margin-bottom:.5rem' : 'margin-top:.5rem');
        bar.innerHTML = controls;
        if (topo) wrap.parentNode.insertBefore(bar, wrap);
        else wrap.parentNode.insertBefore(bar, wrap.nextSibling);
        bar.querySelector('.pgt-first').addEventListener('click', () => onGo('first'));
        bar.querySelector('.pgt-prev').addEventListener('click', () => onGo('prev'));
        bar.querySelector('.pgt-next').addEventListener('click', () => onGo('next'));
        bar.querySelector('.pgt-last').addEventListener('click', () => onGo('last'));
        const inp = bar.querySelector('.pgt-input');
        inp.addEventListener('change', () => onGo(inp.value));
        inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); onGo(inp.value); } });
        return bar;
    }

    const bars = [build(tableId + '_pagerTopo', true), build(tableId + '_pagerRodape', false)];

    function updateBar(bar, page, pages, total) {
        bar.style.display = total > 0 ? 'flex' : 'none';
        bar.querySelector('.pgt-info').textContent = `Página ${page} de ${pages} (${total} registros)`;
        const solo = pages <= 1;
        bar.querySelectorAll('.pgt-first,.pgt-prev,.pgt-next,.pgt-last,.pgt-jump').forEach(el => el.style.display = solo ? 'none' : '');
        if (!solo) {
            const inp = bar.querySelector('.pgt-input');
            inp.max = pages; inp.value = page;
            bar.querySelector('.pgt-first').disabled = page <= 1;
            bar.querySelector('.pgt-prev').disabled  = page <= 1;
            bar.querySelector('.pgt-next').disabled  = page >= pages;
            bar.querySelector('.pgt-last').disabled  = page >= pages;
        }
    }
    return { update(page, pages, total) { bars.forEach(b => updateBar(b, page, pages, total)); } };
};

// Resolve 'first'|'prev'|'next'|'last'|<n> para um número de página válido.
window.resolverPagina = window.resolverPagina || function (cmd, atual, total) {
    let p = cmd === 'first' ? 1 : cmd === 'last' ? total : cmd === 'prev' ? atual - 1 : cmd === 'next' ? atual + 1 : parseInt(cmd, 10);
    if (isNaN(p)) return null;
    return Math.max(1, Math.min(total, p));
};

(function () {
    'use strict';

    /* ---------------------------------------------------------------
       Definição de colunas (key, label, visível por padrão, renderizador)
    --------------------------------------------------------------- */
    const COLS = [
        { key: 'protocolo',       label: 'Protocolo',    def: true,  render: r => `<small>${esc(r.protocolo||'—')}</small>` },
        { key: 'numero_contrato', label: 'N° Contrato',  def: true,  render: r => `<small>${esc(r.numero_contrato||'—')}</small>` },
        { key: 'nome_titular',    label: 'Nome',         def: true,  render: r => `<span class="ce-nome">${esc(r.nome_titular)}</span>` },
        { key: 'autorizacao',     label: 'Autorização',  def: true,  render: r => `<span class="ce-autorizacao ${r.autorizacao==='Sim'?'ce-aut-sim':'ce-aut-nao'}">${esc(r.autorizacao||'—')}</span>` },
        { key: 'meio_envio',      label: 'Meio',         def: true,  render: r => meioBadges(r) },
        { key: 'whatsapp',        label: 'WhatsApp',     def: true,  render: r => `<small>${esc(r.whatsapp||'—')}</small>` },
        { key: 'telefone',        label: 'Telefone',     def: true,  render: r => `<small>${esc(r.telefone||'—')}</small>` },
        { key: 'telefone_1',      label: 'Tel. 1',       def: false, render: r => `<small>${esc(r.telefone_1||'—')}</small>` },
        { key: 'telefone_2',      label: 'Tel. 2',       def: false, render: r => `<small>${esc(r.telefone_2||'—')}</small>` },
        { key: 'telefone_3',      label: 'Tel. 3',       def: false, render: r => `<small>${esc(r.telefone_3||'—')}</small>` },
        { key: 'email',           label: 'E-mail',       def: true,  render: r => `<small class="${!r.email?'ce-sem-email':''}">${esc(r.email||'—')}</small>` },
        { key: 'email_confirmado', label: 'E-mail confirmado', def: true, render: r => r.email_confirmado
            ? '<span class="ce-status ce-status--enviado" style="font-size:.68rem;padding:.1rem .45rem">Sim</span>'
            : '<span class="ce-status ce-status--pendente" style="font-size:.68rem;padding:.1rem .45rem">Não</span>' },
        { key: 'email_2',         label: 'E-mail 2',     def: false, render: r => `<small class="${!r.email_2?'ce-sem-email':''}">${esc(r.email_2||'—')}</small>` },
        { key: 'arquivo_pdf',     label: 'PDF',          def: true,  render: r => r.arquivo_pdf
            ? (() => {
                const nome = r.arquivo_pdf.split('/').pop();
                const url  = 'includes/api/contratos/visualizar_pdf.php?arquivo=' + encodeURIComponent(nome);
                return `<span class="ce-pdf-chip"><span class="material-symbols-outlined" style="font-size:13px;color:#ef4444">picture_as_pdf</span><a href="${esc(url)}" target="_blank" rel="noopener" title="Visualizar PDF" style="color:inherit;text-decoration:none">${esc(nome)}</a><button class="ce-btn-unlink-pdf" data-id="${r.id}" title="Desvincular PDF" style="background:none;border:none;cursor:pointer;padding:0 0 0 .25rem;line-height:1;color:#9ca3af;vertical-align:middle"><span class="material-symbols-outlined" style="font-size:13px;pointer-events:none">link_off</span></button></span>`;
            })()
            : '<small style="color:var(--text-muted,#9ca3af)">—</small>' },
        { key: 'link_wpp',        label: 'Link WhatsApp', def: true, render: r => r.link_pdf
            ? `<span style="display:inline-flex;align-items:center;gap:.4rem">
                <button class="ce-btn-copy-link btn-secondary" style="padding:.2rem .5rem;font-size:.75rem" data-url="${esc(r.link_pdf)}" data-id="${r.id}" data-nome="${esc(r.nome_titular || '')}" title="Copiar link para WhatsApp"><span class="material-symbols-outlined" style="font-size:14px;pointer-events:none">content_copy</span></button>
                <button class="ce-btn-unlink-link" data-id="${r.id}" title="Desativar apenas o link (mantém o PDF vinculado)" style="background:none;border:none;cursor:pointer;padding:0;line-height:1;color:#9ca3af;vertical-align:middle"><span class="material-symbols-outlined" style="font-size:15px;pointer-events:none">link_off</span></button>
                ${linkExpInline(r)}
               </span>`
            : '<small style="color:var(--text-muted,#9ca3af)">—</small>' },
        { key: 'cpf',             label: 'CPF',          def: true,  render: r => `<small>${esc(r.cpf||'—')}</small>` },
        { key: 'status_contrato', label: 'Status contrato', def: true, render: r => r.status_contrato
            ? `<span style="display:inline-block;padding:.1rem .5rem;border-radius:999px;font-size:.72rem;font-weight:600;background:var(--custom-primary-soft,rgba(var(--custom-primary-rgb,47,134,211),.1));color:var(--custom-primary,#2f86d3)">${esc(r.status_contrato)}</span>`
            : '<small style="color:var(--text-muted,#9ca3af)">—</small>' },
        { key: 'status_email',    label: 'Status',       def: true,  render: r => statusBadge(r.status_email) },
        { key: 'retido_ate',      label: 'Retenção',     def: true,  render: r => retencaoBadge(r) },
        { key: 'data_envio',      label: 'Envio',        def: true,  render: r => `<small>${fmtDate(r.data_envio_email)}</small>` },
    ];

    /* ---------------------------------------------------------------
       Estado
    --------------------------------------------------------------- */
    function loadColVisibility() {
        try {
            const saved = JSON.parse(localStorage.getItem('ce_col_visibility') || '{}');
            const v = {};
            COLS.forEach(c => { v[c.key] = saved.hasOwnProperty(c.key) ? !!saved[c.key] : c.def; });
            return v;
        } catch { return Object.fromEntries(COLS.map(c => [c.key, c.def])); }
    }

    function loadColOrder() {
        try {
            const saved = JSON.parse(localStorage.getItem('ce_col_order') || '[]');
            const keys  = COLS.map(c => c.key);
            // mantém apenas chaves válidas; acrescenta novas colunas no final
            const valid = saved.filter(k => keys.includes(k));
            keys.forEach(k => { if (!valid.includes(k)) valid.push(k); });
            return valid;
        } catch { return COLS.map(c => c.key); }
    }

    function saveColOrder() {
        localStorage.setItem('ce_col_order', JSON.stringify(state.colOrder));
    }

    const state = {
        page: 1, pages: 1,
        busca: '', status: '',
        tipoProtocolo: '', temBoleto: '', canal: '', retencao: '',
        filtrosAvancados: [],   // lista de critérios { campo, condicao, valor } combinados com AND
        selectedIds: new Set(),
        rowsCache: [],
        templates: [],
        templatesCached: false,
        colVisibility: loadColVisibility(),
        colOrder: loadColOrder(),
        colPickerOpen: false,
        anexosList: [],
        onlySelected: false,
    };

    /* ---------------------------------------------------------------
       Helpers
    --------------------------------------------------------------- */
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

    // ── Filtro avançado com múltiplos critérios (AND) ──
    const FA_CAMPOS = [
        ['', '—'],
        ['numero_contrato', 'Nº Contrato'],
        ['protocolo', 'Protocolo'],
        ['nome_titular', 'Nome do titular'],
        ['cpf', 'CPF'],
        ['email', 'E-mail'],
        ['autorizacao', 'Autorização'],
        ['status_email', 'Status'],
        ['meio_envio', 'Meio de envio'],
    ];
    const FA_CONDICOES = [
        ['comeca_com', 'Começa com'],
        ['nao_comeca_com', 'Não começa com'],
        ['contem', 'Contém'],
        ['nao_contem', 'Não contém'],
        ['igual', 'Igual a'],
        ['diferente', 'Diferente de'],
        ['vazio', 'Vazio'],
        ['nao_vazio', 'Não vazio'],
    ];
    const FA_SEM_VALOR = ['vazio', 'nao_vazio'];

    function criterioAtivo(c) {
        return !!(c.campo && (FA_SEM_VALOR.includes(c.condicao) || String(c.valor).trim() !== ''));
    }
    function filtroAvancadoAtivo() {
        return state.filtrosAvancados.some(criterioAtivo);
    }

    // Renderiza as linhas de critério em #ceFaLista (mantém o state sincronizado).
    function renderFiltrosAvancados() {
        const box = $('ceFaLista');
        if (!box) return;
        if (!state.filtrosAvancados.length) state.filtrosAvancados = [{ campo: '', condicao: 'comeca_com', valor: '' }];
        box.innerHTML = state.filtrosAvancados.map((c, i) => {
            const semValor = FA_SEM_VALOR.includes(c.condicao);
            const campos = FA_CAMPOS.map(([v, l]) => `<option value="${v}" ${v === c.campo ? 'selected' : ''}>${l}</option>`).join('');
            const conds  = FA_CONDICOES.map(([v, l]) => `<option value="${v}" ${v === c.condicao ? 'selected' : ''}>${l}</option>`).join('');
            return `
            <div class="ce-fa-row" style="border:1px solid #e5e7eb;border-radius:8px;padding:.5rem;margin-bottom:.4rem;background:#fff">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.4rem;margin-bottom:.35rem">
                    <span style="font-size:.66rem;font-weight:700;color:var(--text-muted,#9ca3af);text-transform:uppercase;letter-spacing:.03em">Critério ${i + 1}</span>
                    <button type="button" class="ce-fa-del" data-idx="${i}" title="Remover critério" style="border:none;background:none;cursor:pointer;color:#ef4444;line-height:1;padding:0;display:inline-flex">
                        <span class="material-symbols-outlined" style="font-size:18px">close</span>
                    </button>
                </div>
                <select class="ce-select ce-fa-campo" data-idx="${i}" style="width:100%;margin-bottom:.3rem">${campos}</select>
                <select class="ce-select ce-fa-condicao" data-idx="${i}" style="width:100%;margin-bottom:.3rem">${conds}</select>
                <input type="text" class="ce-input-search ce-fa-valor" data-idx="${i}" value="${esc(c.valor)}" ${semValor ? 'disabled' : ''}
                    placeholder="${semValor ? '(sem valor)' : 'Digite o valor'}" title="Use vírgula ou ponto-e-vírgula para vários valores"
                    style="width:100%${semValor ? ';opacity:.5' : ''}">
            </div>`;
        }).join('');

        box.querySelectorAll('.ce-fa-campo').forEach(el =>
            el.addEventListener('change', () => { state.filtrosAvancados[+el.dataset.idx].campo = el.value; }));
        box.querySelectorAll('.ce-fa-condicao').forEach(el =>
            el.addEventListener('change', () => {
                const i = +el.dataset.idx;
                state.filtrosAvancados[i].condicao = el.value;
                if (FA_SEM_VALOR.includes(el.value)) state.filtrosAvancados[i].valor = '';
                renderFiltrosAvancados();
            }));
        box.querySelectorAll('.ce-fa-valor').forEach(el => {
            el.addEventListener('input', () => { state.filtrosAvancados[+el.dataset.idx].valor = el.value; });
            el.addEventListener('keydown', e => { if (e.key === 'Enter') aplicarFiltroAvancado(); });
        });
        box.querySelectorAll('.ce-fa-del').forEach(el =>
            el.addEventListener('click', () => {
                state.filtrosAvancados.splice(+el.dataset.idx, 1);
                if (!state.filtrosAvancados.length) state.filtrosAvancados = [{ campo: '', condicao: 'comeca_com', valor: '' }];
                renderFiltrosAvancados();
            }));
    }

    function aplicarFiltroAvancado() {
        state.page = 1;
        atualizarContadorFiltros();
        loadContratos();
    }

    function statusBadge(s) {
        const map = { enviado:['ce-status--enviado','Enviado'], erro:['ce-status--erro','Erro'], pendente:['ce-status--pendente','Pendente'] };
        const [cls, lbl] = map[s] || map.pendente;
        return `<span class="ce-status ${cls}">${lbl}</span>`;
    }

    // Chip de retenção por canal — verde (WhatsApp) / azul (e-mail). Mostra
    // ativo (retido até a data) ou expirado. Considera também retido_ate antigo
    // (genérico) como fallback quando não há retenção por canal específica.
    function retencaoBadge(r) {
        const hoje = new Date().toISOString().slice(0, 10);
        const chip = (rot, ate, cor, corBg) => {
            if (!ate) return '';
            const ativo = ate >= hoje;
            return `<span class="ce-status" title="${ativo ? 'Retido' : 'Retenção expirada'} — ${rot}" style="background:${ativo ? corBg : '#f3f4f6'};color:${ativo ? cor : '#9ca3af'};font-size:.68rem;margin:1px">${rot} ${ativo ? 'até' : 'exp.'} ${esc(ate)}</span>`;
        };
        const partes = [
            chip('WhatsApp', r.retido_wpp_ate,   '#166534', '#dcfce7'),
            chip('E-mail',   r.retido_email_ate, '#1e40af', '#dbeafe'),
        ].filter(Boolean);
        // Fallback: retenção antiga genérica (só se não houver nenhuma por canal).
        if (!partes.length && r.retido_ate) {
            partes.push(chip('Geral', r.retido_ate, '#92400e', '#fef3c7'));
        }
        return partes.length
            ? `<span style="display:inline-flex;flex-direction:column;gap:2px;align-items:flex-start">${partes.join('')}</span>`
            : '<small style="color:var(--text-muted,#9ca3af)">—</small>';
    }

    function fmtDate(d) {
        if (!d) return '—';
        const dt = new Date(d.replace(' ','T'));
        return dt.toLocaleDateString('pt-BR') + ' ' + dt.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'});
    }

    // Classifica a validade do link: vencido / vencendo (≤7 dias) / valido.
    // Retorna null se não há PDF vinculado ou não há data definida.
    function linkExpStatus(r) {
        if (!r.arquivo_pdf || !r.link_exp_date) return null;
        const [y, m, d] = r.link_exp_date.split('-').map(Number);
        const exp  = new Date(y, m - 1, d);
        const hoje = new Date(); hoje.setHours(0, 0, 0, 0);
        const diffDias = Math.round((exp - hoje) / 86400000);
        const status = diffDias < 0 ? 'vencido' : (diffDias <= 7 ? 'vencendo' : 'valido');
        return { diffDias, dataFmt: exp.toLocaleDateString('pt-BR'), status };
    }

    // Texto discreto (cor clara) ao lado do botão de copiar link — mostra a
    // validade sem ocupar uma coluna própria na grade.
    function linkExpInline(r) {
        const info = linkExpStatus(r);
        if (!info) return r.arquivo_pdf ? '<small style="color:#d97706" title="Sem validade definida">sem validade</small>' : '';
        const cor = info.status === 'vencido' ? '#dc2626' : (info.status === 'vencendo' ? '#b45309' : '#9ca3af');
        const title = info.status === 'vencido' ? `Venceu há ${Math.abs(info.diffDias)} dia(s)`
                    : info.status === 'vencendo' ? `Vence em ${info.diffDias} dia(s)` : 'Válido';
        return `<small style="color:${cor};font-size:.72rem" title="${esc(title)}">${info.dataFmt}</small>`;
    }

    function fmtSize(b) {
        if (b >= 1048576) return (b/1048576).toFixed(1)+' MB';
        if (b >= 1024)    return (b/1024).toFixed(0)+' KB';
        return b+' B';
    }

    function meioBadges(r) {
        const wpp   = parseInt(r.via_whatsapp) === 1;
        const email = parseInt(r.via_email)    === 1;
        if (!wpp && !email) return '<small style="color:var(--text-muted,#9ca3af)">—</small>';
        return (wpp   ? '<span class="ce-meio-chip ce-meio-wpp"><span class="material-symbols-outlined" style="font-size:13px">phone_iphone</span>WhatsApp</span>' : '')
             + (email ? '<span class="ce-meio-chip ce-meio-email"><span class="material-symbols-outlined" style="font-size:13px">email</span>E-mail</span>' : '');
    }

    /* ---------------------------------------------------------------
       Modais
    --------------------------------------------------------------- */
    function openModal(modalId, backdropId) {
        const m = $(modalId), b = $(backdropId);
        // "Portal": move o modal para <body> antes de abrir. #automacao (ancestral)
        // recebe transform:translateY() quando visível, e QUALQUER transform em um
        // ancestral quebra position:fixed — o modal passa a se posicionar relativo
        // a esse ancestral (não ao viewport), exigindo rolar a página para ver.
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
    window.openModal = openModal;
    window.closeModal = closeModal;

    /* ---------------------------------------------------------------
       API fetch helper
    --------------------------------------------------------------- */
    async function api(url, opts = {}) {
        const r = await fetch(url, { ...opts, credentials: 'same-origin' });
        const text = await r.text();
        if (!r.ok) {
            let msg = 'HTTP ' + r.status;
            try {
                const body = JSON.parse(text);
                if (body && body.message) msg = body.message + ' (' + msg + ')';
            } catch (_) {
                // Resposta nao e JSON — inclui trecho do HTML/texto para diagnostico.
                const snippet = text.replace(/\s+/g, ' ').trim().substring(0, 200);
                if (snippet) msg += ' — ' + snippet;
            }
            throw new Error(msg);
        }
        try {
            return JSON.parse(text);
        } catch (e) {
            const snippet = text.replace(/\s+/g, ' ').trim().substring(0, 200);
            throw new Error('Resposta invalida do servidor' + (snippet ? ': ' + snippet : '') + ' (' + e.message + ')');
        }
    }

    /* ---------------------------------------------------------------
       Column visibility & picker
    --------------------------------------------------------------- */
    function saveColVisibility() {
        localStorage.setItem('ce_col_visibility', JSON.stringify(state.colVisibility));
    }

    function orderedCols() {
        return state.colOrder.map(k => COLS.find(c => c.key === k)).filter(Boolean);
    }

    function buildColPicker() {
        const picker = $('ceColPicker');
        let dragSrc = null;

        function render() {
            picker.innerHTML = `<div class="ce-col-picker-title" style="display:flex;align-items:center;justify-content:space-between">
                <span>Colunas</span>
                <small style="color:var(--text-muted,#9ca3af);font-size:.7rem;font-weight:400">arraste para reordenar</small>
            </div>`
            + orderedCols().map(c => `
                <div class="ce-col-picker-item ce-col-drag-item" draggable="true" data-col-key="${c.key}"
                     style="display:flex;align-items:center;gap:.4rem;cursor:default">
                    <span class="ce-drag-handle material-symbols-outlined"
                          style="font-size:16px;color:#9ca3af;cursor:grab;flex-shrink:0;user-select:none">drag_indicator</span>
                    <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;flex:1;margin:0">
                        <input type="checkbox" data-col="${c.key}" ${state.colVisibility[c.key] !== false ? 'checked' : ''}>
                        ${esc(c.label)}
                    </label>
                </div>`).join('');

            picker.querySelectorAll('input[data-col]').forEach(ck => {
                ck.addEventListener('change', () => {
                    state.colVisibility[ck.dataset.col] = ck.checked;
                    saveColVisibility();
                    renderHeader();
                    renderRows(state.rowsCache);
                });
            });

            picker.querySelectorAll('.ce-col-drag-item').forEach(item => {
                item.addEventListener('dragstart', e => {
                    dragSrc = item;
                    e.dataTransfer.effectAllowed = 'move';
                    item.style.opacity = '.4';
                });
                item.addEventListener('dragend', () => { item.style.opacity = ''; });
                item.addEventListener('dragover', e => { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; });
                item.addEventListener('dragenter', e => { e.preventDefault(); item.style.background = 'var(--bg,#f1f5f9)'; });
                item.addEventListener('dragleave', () => { item.style.background = ''; });
                item.addEventListener('drop', e => {
                    e.preventDefault();
                    item.style.background = '';
                    if (!dragSrc || dragSrc === item) return;
                    const keys = [...picker.querySelectorAll('.ce-col-drag-item')].map(el => el.dataset.colKey);
                    const from = keys.indexOf(dragSrc.dataset.colKey);
                    const to   = keys.indexOf(item.dataset.colKey);
                    if (from < 0 || to < 0) return;
                    state.colOrder.splice(to, 0, state.colOrder.splice(from, 1)[0]);
                    saveColOrder();
                    render();
                    renderHeader();
                    renderRows(state.rowsCache);
                });
            });
        }

        render();
    }

    function toggleColPicker() {
        const picker = $('ceColPicker');
        state.colPickerOpen = !state.colPickerOpen;
        picker.style.display = state.colPickerOpen ? '' : 'none';
    }

    /* ---------------------------------------------------------------
       GRID: header dinâmico
    --------------------------------------------------------------- */
    function visCols() {
        return orderedCols().filter(c => state.colVisibility[c.key] !== false);
    }

    function renderHeader() {
        const thead = document.querySelector('#ceTable thead');
        if (!thead) return;
        const cols = visCols();
        thead.innerHTML = `<tr>
            <th style="width:36px"><input type="checkbox" id="ceCkAll" title="Selecionar todos"></th>
            ${cols.map(c => `<th${c.thStyle ? ' style="' + c.thStyle + '"' : ''}>${c.label}</th>`).join('')}
            <th style="width:70px;text-align:center">Ações</th>
        </tr>`;
        // Re-bind select-all (recriado no DOM) — marca/desmarca TODOS os
        // registros que atendem ao filtro atual (todas as páginas), não só a
        // página exibida.
        $('ceCkAll').addEventListener('change', function () {
            const marcar = this.checked;
            // Atualiza imediatamente os checkboxes visíveis (feedback instantâneo).
            document.querySelectorAll('.ce-ck-row').forEach(ck => {
                if (ck.disabled) return;
                ck.checked = marcar;
                const id = Number(ck.dataset.id);
                marcar ? state.selectedIds.add(id) : state.selectedIds.delete(id);
            });
            updateEnviarBtn();
            selecionarTodosDoFiltro(marcar);
        });
    }

    // Busca no servidor todos os IDs do filtro atual e marca/desmarca todos.
    async function selecionarTodosDoFiltro(marcar) {
        const ckAll = $('ceCkAll');
        if (ckAll) ckAll.disabled = true;
        try {
            const d = await api('includes/api/contratos/listar_contratos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    only_ids: 1,
                    busca: state.busca, status: state.status,
                    tipo_protocolo: state.tipoProtocolo,
                    tem_boleto: state.temBoleto, canal: state.canal, retencao: state.retencao,
                    filtros_avancados: state.filtrosAvancados,
                }),
            });
            if (!d.success) { showToast(d.message || 'Erro ao selecionar todos.', 'error'); return; }
            (d.ids || []).forEach(id => marcar ? state.selectedIds.add(id) : state.selectedIds.delete(id));
            updateEnviarBtn();
            // Sincroniza os checkboxes visíveis com o estado final.
            document.querySelectorAll('.ce-ck-row').forEach(ck => {
                if (!ck.disabled) ck.checked = state.selectedIds.has(Number(ck.dataset.id));
            });
            showToast(marcar
                ? `${d.total} registro(s) do filtro selecionado(s).`
                : 'Seleção removida.', 'success');
        } catch (e) {
            showToast('Erro ao selecionar todos do filtro.', 'error');
        } finally {
            if (ckAll) ckAll.disabled = false;
        }
    }

    /* ---------------------------------------------------------------
       GRID: carregar e renderizar contratos
    --------------------------------------------------------------- */
    async function loadContratos() {
        let data;
        // Filtro "Ver selecionados" sem seleção → não lista nada (evita mostrar tudo)
        if (state.onlySelected && state.selectedIds.size === 0) {
            state.pages = 1; state.rowsCache = [];
            renderHeader(); renderRows([]); renderPagination(0);
            return;
        }
        try {
            if (state.onlySelected) {
                // Filtra apenas os selecionados (lista de IDs enviada via POST)
                data = await api('includes/api/contratos/listar_contratos.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        page: state.page, busca: state.busca, status: state.status,
                        tipo_protocolo: state.tipoProtocolo,
                        tem_boleto: state.temBoleto, canal: state.canal, retencao: state.retencao,
                        filtros_avancados: state.filtrosAvancados,
                        ids: [...state.selectedIds],
                    }),
                });
            } else {
                const params = new URLSearchParams({
                    page: state.page, busca: state.busca, status: state.status,
                    tipo_protocolo: state.tipoProtocolo,
                    tem_boleto: state.temBoleto, canal: state.canal, retencao: state.retencao,
                    filtros_avancados: JSON.stringify(state.filtrosAvancados),
                });
                data = await api('includes/api/contratos/listar_contratos.php?' + params);
            }
        }
        catch (e) { showToast('Erro ao carregar contratos.', 'error'); return; }
        if (!data.success) { showToast(data.message, 'error'); return; }

        state.pages     = data.pages || 1;
        state.rowsCache = data.rows  || [];
        renderStats(data.stats);
        renderHeader();
        renderRows(data.rows);
        updateEnviarBtn();
        renderPagination(data.total);
        const total = data.stats.total;
        $('ceBadgeTotal').textContent   = total;
        $('ceBadgeTotal').style.display = total ? '' : 'none';
        renderSnapshotInfo(data.last_snapshot, data.last_snapshot_at);
    }

    // Mostra, acima da grid, qual foi o último snapshot restaurado.
    function renderSnapshotInfo(nome, at) {
        const el = $('ceSnapshotInfo');
        if (!el) return;
        if (!nome) { el.style.display = 'none'; el.innerHTML = ''; return; }
        let quando = '';
        if (at) { const d = new Date(at.replace(' ', 'T')); if (!isNaN(d)) quando = ' · ' + d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
        el.innerHTML = `<span class="material-symbols-outlined" style="font-size:16px;vertical-align:-3px">history</span> Snapshot carregado: <strong>${esc(nome)}</strong>${esc(quando)}`;
        el.style.display = '';
    }

    function renderStats(s) {
        $('ceStatPendente').textContent = s.pendente || 0;
        $('ceStatEnviado').textContent  = s.enviado  || 0;
        $('ceStatErro').textContent     = s.erro     || 0;
    }

    function renderRows(rows) {
        const tbody = $('ceTbody');
        if (!rows || !rows.length) {
            const span = visCols().length + 2;
            tbody.innerHTML = `<tr><td colspan="${span}" class="ce-empty">Nenhum registro encontrado.</td></tr>`;
            return;
        }

        const hoje = new Date().toISOString().slice(0, 10);
        const isRetido = r => !!r.retido_ate && r.retido_ate >= hoje;

        const cols = visCols();
        tbody.innerHTML = rows.map(r => {
            const retido = isRetido(r);
            const podeAnexar = r.cpf && !retido;
            const tituloAnexar = retido
                ? `Retido até ${r.retido_ate} — não é possível alterar o PDF agora`
                : (r.cpf ? 'Anexar PDF a este contrato' : 'Cadastre o CPF antes de anexar o PDF');
            if (retido) state.selectedIds.delete(Number(r.id));
            return `<tr data-id="${r.id}">
            <td><input type="checkbox" class="ce-ck-row" data-id="${r.id}" ${state.selectedIds.has(Number(r.id)) ? 'checked' : ''}
                ${retido ? `disabled title="Retido até ${r.retido_ate} — não pode ser enviado agora"` : ''}></td>
            ${cols.map(c => `<td>${c.render(r)}</td>`).join('')}
            <td style="text-align:center;white-space:nowrap">
                <button class="ce-btn-edit" data-id="${r.id}" title="${retido ? `Editar (retido até ${r.retido_ate} — alterações serão bloqueadas ao salvar)` : 'Editar'}">
                    <span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">edit</span>
                </button>
                <button class="ce-btn-anexar" data-id="${r.id}" ${podeAnexar ? '' : 'disabled'}
                    title="${tituloAnexar}"
                    style="${podeAnexar ? '' : 'opacity:.35;cursor:not-allowed'}">
                    <span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">picture_as_pdf</span>
                </button>
            </td>
        </tr>`;
        }).join('');

        tbody.querySelectorAll('.ce-ck-row').forEach(ck => {
            ck.addEventListener('change', () => {
                const id = Number(ck.dataset.id);
                ck.checked ? state.selectedIds.add(id) : state.selectedIds.delete(id);
                updateEnviarBtn();
            });
        });

        tbody.querySelectorAll('.ce-btn-edit').forEach(btn => {
            btn.addEventListener('click', () => openEditModal(Number(btn.dataset.id)));
        });

        tbody.querySelectorAll('.ce-btn-anexar').forEach(btn => {
            btn.addEventListener('click', () => { if (!btn.disabled) openAnexarModal(Number(btn.dataset.id)); });
        });

        tbody.querySelectorAll('.ce-btn-unlink-pdf').forEach(btn => {
            btn.addEventListener('click', e => { e.stopPropagation(); desvinularPdf(Number(btn.dataset.id)); });
        });

        tbody.querySelectorAll('.ce-btn-copy-link').forEach(btn => {
            btn.addEventListener('click', async () => {
                await navigator.clipboard.writeText(btn.dataset.url);
                showToast('Link copiado! Envie via WhatsApp.', 'success');
                // Oferece reter este contrato por WhatsApp (o link foi enviado manualmente).
                const id = Number(btn.dataset.id);
                if (!id || !window.confirmDialog) return;
                const ok = await confirmDialog({
                    type: 'info',
                    title: 'Reter por WhatsApp?',
                    message: `Você enviou o link de "${btn.dataset.nome || 'este contrato'}" por WhatsApp? Reter para não reencaminhar até a validade do link.`,
                });
                if (!ok) return;
                try {
                    const d = await api('includes/api/contratos/reter_contrato.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, canal: 'wpp', acao: 'reter', ids: [id] }),
                    });
                    showToast(d.message, d.success ? 'success' : 'error');
                    if (d.success) loadContratos();
                } catch (e) { showToast('Erro ao reter.', 'error'); }
            });
        });

        tbody.querySelectorAll('.ce-btn-unlink-link').forEach(btn => {
            btn.addEventListener('click', e => { e.stopPropagation(); desvinularLink(Number(btn.dataset.id)); });
        });
    }

    function renderPagination(total) {
        const info = `Página ${state.page} de ${state.pages} (${total} registros)`;
        const solo = state.pages <= 1;
        // Aplica o MESMO conjunto de controles no topo e no rodapé.
        [
            ['ceGridTopbar', 'cePagInfoTop', 'ceFirstPageTop', 'cePrevPageTop', 'ceNextPageTop', 'ceLastPageTop', 'cePageInputTop'],
            ['cePagination', 'cePagInfo',    'ceFirstPage',    'cePrevPage',    'ceNextPage',    'ceLastPage',    'cePageInput'],
        ].forEach(([barId, infoId, firstId, prevId, nextId, lastId, inputId]) => {
            const bar = $(barId);
            if (!bar) return;
            bar.style.display = total > 0 ? 'flex' : 'none';
            if ($(infoId)) $(infoId).textContent = info;
            [firstId, prevId, nextId, lastId].forEach(id => { const el = $(id); if (el) el.style.display = solo ? 'none' : ''; });
            const inp = $(inputId);
            if (inp && inp.closest('span')) inp.closest('span').style.display = solo ? 'none' : '';
            if (!solo) {
                if (inp) { inp.max = state.pages; inp.value = state.page; }
                if ($(firstId)) $(firstId).disabled = state.page <= 1;
                if ($(prevId))  $(prevId).disabled  = state.page <= 1;
                if ($(nextId))  $(nextId).disabled  = state.page >= state.pages;
                if ($(lastId))  $(lastId).disabled  = state.page >= state.pages;
            }
        });
    }

    // Vai para uma página (com validação/limites) e recarrega.
    function irParaPagina(n) {
        n = parseInt(n, 10);
        if (isNaN(n)) return;
        n = Math.max(1, Math.min(state.pages, n));
        if (n === state.page) return;
        state.page = n;
        loadContratos();
    }

    function updateEnviarBtn() {
        const btn = $('btnCeEnviarSelecionados');
        const n   = state.selectedIds.size;
        btn.disabled = n === 0;
        btn.innerHTML = `<span class="material-symbols-outlined">send</span> ${n ? `Enviar ${n} selecionado(s)` : 'Enviar selecionados'}`;
        const reterBtn = $('ceBtnReterMenu');
        if (reterBtn) reterBtn.disabled = n === 0;
    }

    // Retenção por canal (WhatsApp/e-mail) dos marcados na grade.
    async function reterSelecionados(canal, acao) {
        $('ceReterMenu').style.display = 'none';
        const ids = [...state.selectedIds];
        if (!ids.length) { showToast('Nenhum registro marcado.', 'error'); return; }
        const canalLabel = canal === 'wpp' ? 'WhatsApp' : 'e-mail';
        if (window.confirmDialog) {
            const ok = await confirmDialog({
                type: acao === 'reter' ? 'warning' : 'info',
                title: (acao === 'reter' ? 'Reter' : 'Liberar') + ' por ' + canalLabel,
                message: acao === 'reter'
                    ? `Reter ${ids.length} contrato(s) para reenvio por ${canalLabel} até a validade do link? Use após enviar o link.`
                    : `Liberar ${ids.length} contrato(s) para voltar à fila de ${canalLabel}?`,
            });
            if (!ok) return;
        }
        try {
            const d = await api('includes/api/contratos/reter_contrato.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, canal, acao, ids }),
            });
            showToast(d.message + (d.afetados != null ? ` (${d.afetados})` : ''), d.success ? 'success' : 'error');
            if (d.success) loadContratos();
        } catch (e) { showToast('Erro ao aplicar retenção.', 'error'); }
    }

    /* ---------------------------------------------------------------
       MODAL: Editar contrato (todos os campos)
    --------------------------------------------------------------- */
    async function openEditModal(id) {
        const isNew = !id;
        const r     = isNew ? {} : state.rowsCache.find(x => Number(x.id) === id);
        if (!isNew && !r) { showToast('Registro não encontrado. Recarregue a lista.', 'error'); return; }

        $('ceModalEditIcon').textContent  = isNew ? 'person_add' : 'edit';
        $('ceModalEditTitle').textContent = isNew ? 'Novo contrato' : 'Editar registro';
        $('ceEditId').value          = r.id               || '';
        $('ceEditProtocolo').value   = r.protocolo        || '';
        $('ceEditContrato').value    = r.numero_contrato  || '';
        $('ceEditNome').value        = r.nome_titular     || '';
        $('ceEditAutorizacao').value = r.autorizacao      || '';
        $('ceEditLinkExp').value     = r.link_exp_date    || '';
        $('ceEditViaWpp').checked    = parseInt(r.via_whatsapp) === 1;
        $('ceEditViaEmail').checked  = parseInt(r.via_email)    === 1;
        $('ceEditWhatsapp').value    = r.whatsapp        || '';
        $('ceEditTel').value         = r.telefone        || '';
        $('ceEditTel1').value        = r.telefone_1      || '';
        $('ceEditTel2').value        = r.telefone_2      || '';
        $('ceEditEmail').value       = r.email           || '';
        $('ceEditEmail2').value      = r.email_2         || '';
        $('ceEditStatusContrato').value = r.status_contrato || '';
        $('ceEditObs').value         = r.observacao      || '';

        if (isNew) {
            $('ceEditInfo').innerHTML = '';
        } else {
            $('ceEditInfo').innerHTML = `<div class="ce-edit-info-row">
                <span><strong>Protocolo:</strong> ${esc(r.protocolo)}</span>
                <span><strong>Contrato:</strong> ${esc(r.numero_contrato)}</span>
            </div>`;
        }

        await carregarAnexosSelect('ceEditArquivoPdf', r.arquivo_pdf || '');
        setEditLinkBox(r.link_pdf || '', r.arquivo_pdf || '', r.link_exp || '');
        $('ceEditExpRow').style.display = r.arquivo_pdf ? '' : 'none';

        // Retido: bloqueia o formulário inteiro (evita chegar até "Salvar" e
        // só então ser rejeitado pelo servidor) e explica o motivo de cara.
        const hoje = new Date().toISOString().slice(0, 10);
        const retido = !isNew && !!r.retido_ate && r.retido_ate >= hoje;
        $('ceEditFieldset').disabled = retido;
        $('ceBtnSalvarEdit').disabled = retido;
        $('ceBtnSalvarEdit').title = retido ? `Retido até ${r.retido_ate} — não é possível editar agora` : '';
        $('ceEditRetidoBanner').style.display = retido ? 'flex' : 'none';
        if (retido) {
            $('ceEditRetidoTexto').textContent =
                `Este contrato já foi enviado e está retido até ${r.retido_ate} (o link do boleto ainda é válido). ` +
                `Edição fica bloqueada até essa data para não gerar reenvio duplicado — depois volta sozinho para a fila.`;
        }

        openModal('ceModalEdit', 'ceModalEditBackdrop');
    }

    function setEditLinkBox(linkPdf, arquivo, expLabel) {
        const box = $('ceEditLinkBox');
        if (!linkPdf || !arquivo) { box.style.display = 'none'; return; }
        $('ceEditLinkUrl').value  = linkPdf;
        $('ceEditLinkAbre').href  = linkPdf;
        const exp = box.querySelector('.ce-link-exp');
        if (exp) exp.textContent = expLabel ? `Válido até ${expLabel}` : '';
        box.style.display = '';
    }

    async function carregarAnexosSelect(selectId, currentVal) {
        try {
            if (!state.anexosList.length) {
                const d = await api('includes/api/contratos/listar_anexos.php');
                state.anexosList = d.files || [];
            }
            const sel = $(selectId);
            sel.innerHTML = '<option value="">Sem PDF vinculado</option>'
                + state.anexosList.map(f =>
                    `<option value="${esc(f.path)}" ${f.path === currentVal ? 'selected' : ''}>${esc(f.name)} (${fmtSize(f.size)})</option>`
                ).join('');
            if (currentVal) sel.value = currentVal;
        } catch (e) { /* silencioso */ }
    }

    async function onEditPdfChange() {
        const path = $('ceEditArquivoPdf').value;
        const expRow = $('ceEditExpRow');
        if (!path) {
            $('ceEditLinkBox').style.display = 'none';
            expRow.style.display = 'none';
            return;
        }
        expRow.style.display = '';
        const filename = path.split('/').pop();
        const date     = $('ceEditLinkExp').value; // YYYY-MM-DD ou ''
        const qs       = 'file=' + encodeURIComponent(filename) + (date ? '&date=' + encodeURIComponent(date) : '');
        try {
            const d = await api('includes/api/contratos/gerar_link_pdf.php?' + qs);
            if (d.success) setEditLinkBox(d.url, path, d.exp_label);
        } catch (e) { $('ceEditLinkBox').style.display = 'none'; }
    }

    async function uploadEditPdf(file) {
        const status = $('ceEditPdfUploadStatus');
        status.textContent = '⟳ Enviando…';
        const fd = new FormData();
        fd.append('arquivo', file);
        fd.append('csrf_token', window.CSRF_TOKEN);
        try {
            const r = await fetch('includes/api/contratos/upload_anexo.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const d = await r.json();
            if (d.success) {
                status.textContent = '✓ ' + d.name;
                state.anexosList = [];
                await carregarAnexosSelect('ceEditArquivoPdf', d.path);
                await onEditPdfChange();
                showToast('PDF enviado com sucesso.', 'success');
            } else {
                status.textContent = '✗ ' + d.message;
                showToast(d.message, 'error');
            }
        } catch (e) {
            status.textContent = '✗ Erro no upload.';
            showToast('Erro ao enviar PDF.', 'error');
        }
    }

    /* ---------------------------------------------------------------
       MODAL: Anexar PDF a um contrato específico (exige CPF cadastrado)
    --------------------------------------------------------------- */
    let _anexarArquivoPdf = '';

    function openAnexarModal(id) {
        const r = state.rowsCache.find(x => Number(x.id) === id);
        if (!r) { showToast('Registro não encontrado. Recarregue a lista.', 'error'); return; }
        if (!r.cpf) {
            showToast('Este contrato não possui CPF cadastrado. Importe o CPF antes de anexar o PDF.', 'error');
            return;
        }

        _anexarArquivoPdf = '';
        $('ceAnexarId').value = r.id;
        $('ceAnexarInfo').innerHTML = `<div class="ce-edit-info-row">
            <span><strong>Contrato:</strong> ${esc(r.numero_contrato || '—')}</span>
            <span><strong>Titular:</strong> ${esc(r.nome_titular || '—')}</span>
            <span><strong>CPF:</strong> ${esc(r.cpf)}</span>
        </div>`;
        $('ceAnexarFileInput').value = '';
        $('ceAnexarFileName').textContent = 'Nenhum arquivo selecionado';
        $('ceAnexarValidade').value = r.link_exp_date || '';
        $('ceBtnAnexarConfirmar').disabled = true;

        openModal('ceModalAnexar', 'ceModalAnexarBackdrop');
    }

    async function uploadAnexarPdf(file) {
        const nameEl = $('ceAnexarFileName');
        nameEl.textContent = '⟳ Enviando…';
        const fd = new FormData();
        fd.append('arquivo', file);
        fd.append('csrf_token', window.CSRF_TOKEN);
        try {
            const r = await fetch('includes/api/contratos/upload_anexo.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const d = await r.json();
            if (d.success) {
                _anexarArquivoPdf = d.path;
                nameEl.textContent = '✓ ' + d.name;
            } else {
                _anexarArquivoPdf = '';
                nameEl.textContent = '✗ ' + d.message;
                showToast(d.message, 'error');
            }
        } catch (e) {
            _anexarArquivoPdf = '';
            nameEl.textContent = '✗ Erro no upload.';
            showToast('Erro ao enviar PDF.', 'error');
        }
        $('ceBtnAnexarConfirmar').disabled = !_anexarArquivoPdf || !$('ceAnexarValidade').value;
    }

    async function confirmarAnexarPdf() {
        const id = parseInt($('ceAnexarId').value) || 0;
        const linkExpDate = $('ceAnexarValidade').value;
        if (!id || !_anexarArquivoPdf || !linkExpDate) return;

        const btn = $('ceBtnAnexarConfirmar');
        btn.disabled = true;
        try {
            const d = await api('includes/api/contratos/anexar_pdf_cpf.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN,
                    id, arquivo_pdf: _anexarArquivoPdf, link_exp_date: linkExpDate,
                }),
            });
            if (!d.success) throw new Error(d.message || 'Erro ao anexar PDF.');
            showToast('PDF anexado com sucesso.', 'success');
            closeModal('ceModalAnexar', 'ceModalAnexarBackdrop');
            loadContratos();
        } catch (e) {
            showToast(e.message || 'Erro ao anexar PDF.', 'error');
            btn.disabled = false;
        }
    }

    async function salvarEdit() {
        const id = parseInt($('ceEditId').value) || 0;

        // Validade do link é obrigatória sempre que um PDF estiver vinculado —
        // evita links que "nunca expiram de verdade" por falta de data.
        if ($('ceEditArquivoPdf').value && !$('ceEditLinkExp').value) {
            showToast('Informe a validade do link antes de salvar (o boleto tem PDF vinculado).', 'error');
            $('ceEditLinkExp').focus();
            return;
        }

        // id=0 é válido (novo registro)
        const payload = {
            csrf_token:      window.CSRF_TOKEN,
            id,
            protocolo:       $('ceEditProtocolo').value.trim(),
            numero_contrato: $('ceEditContrato').value.trim(),
            nome_titular:    $('ceEditNome').value.trim(),
            autorizacao:     $('ceEditAutorizacao').value,
            via_whatsapp:  $('ceEditViaWpp').checked   ? 1 : 0,
            via_email:     $('ceEditViaEmail').checked  ? 1 : 0,
            whatsapp:      $('ceEditWhatsapp').value.trim(),
            telefone:      $('ceEditTel').value.trim(),
            telefone_1:    $('ceEditTel1').value.trim(),
            telefone_2:    $('ceEditTel2').value.trim(),
            email:         $('ceEditEmail').value.trim(),
            email_2:       $('ceEditEmail2').value.trim(),
            arquivo_pdf:   $('ceEditArquivoPdf').value,
            link_exp_date: $('ceEditLinkExp').value || null,
            status_contrato: $('ceEditStatusContrato').value.trim(),
            observacao:    $('ceEditObs').value.trim(),
        };
        try {
            const d = await api('includes/api/contratos/editar_contrato.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            if (d.success) {
                showToast('Registro atualizado.', 'success');
                closeModal('ceModalEdit', 'ceModalEditBackdrop');
                loadContratos();
            } else { showToast(d.message, 'error'); }
        } catch (e) { showToast('Erro ao salvar.', 'error'); }
    }

    /* ---------------------------------------------------------------
       TEMPLATES
    --------------------------------------------------------------- */
    async function loadTemplates() {
        try {
            const d = await api('includes/api/contratos/salvar_template.php', {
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

    function canalLabel(canal) {
        return canal === 'whatsapp'
            ? '<span class="ce-meio-chip ce-meio-wpp"><span class="material-symbols-outlined" style="font-size:13px">phone_iphone</span>WhatsApp</span>'
            : '<span class="ce-meio-chip ce-meio-email"><span class="material-symbols-outlined" style="font-size:13px">email</span>E-mail</span>';
    }
    function protocoloTipoLabel(tipo) {
        const map = { '0015': 'Protocolo 0015', fiducial: 'Fiducial' };
        return map[tipo] || '<small style="color:var(--text-muted,#9ca3af)">Qualquer um</small>';
    }

    function renderTemplatesTable() {
        const tbody = $('ceTplTbody');
        if (!state.templates.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="ce-empty">Nenhum template cadastrado.</td></tr>';
            return;
        }
        tbody.innerHTML = state.templates.map(t => {
            const arquivo = t.arquivo_anexo ? t.arquivo_anexo.split('/').pop() : '';
            return `<tr>
                <td><strong>${esc(t.nome)}</strong></td>
                <td>${canalLabel(t.canal)}</td>
                <td>${protocoloTipoLabel(t.protocolo_tipo)}</td>
                <td><small>${esc(t.assunto)}</small></td>
                <td><small>${arquivo
                    ? `<span class="ce-pdf-chip"><span class="material-symbols-outlined" style="font-size:14px;color:#ef4444">picture_as_pdf</span> ${esc(arquivo)}</span>`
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
        } else { if (!confirm('Excluir este template?')) return; }
        try {
            const d = await api('includes/api/contratos/salvar_template.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, acao: 'excluir', id }),
            });
            if (d.success) { showToast(d.message, 'success'); state.templatesCached = false; loadTemplates(); }
            else showToast(d.message, 'error');
        } catch (e) { showToast('Erro ao excluir.', 'error'); }
    }

    /* ---------------------------------------------------------------
       MODAL: Template (criar/editar)
    --------------------------------------------------------------- */
    function setAnexoModo(modo) {
        $('ceTplAnexoModoFixo').checked     = modo !== 'contrato';
        $('ceTplAnexoModoContrato').checked = modo === 'contrato';
        $('ceTplAnexoFixoBlock').style.display = modo === 'contrato' ? 'none' : '';
        if (modo === 'contrato') $('ceLinkPdfBox').style.display = 'none';
    }
    function setLinkModo(modo) {
        $('ceTplLinkModoFixo').checked     = modo !== 'contrato';
        $('ceTplLinkModoContrato').checked = modo === 'contrato';
        $('ceTplLinkFixoBlock').style.display = modo === 'contrato' ? 'none' : '';
    }

    async function openTplModal(id) {
        $('ceTplId').value           = id || '';
        $('ceTplNome').value         = '';
        $('ceTplCanal').value        = 'email';
        $('ceTplProtocoloTipo').value = '';
        $('ceTplAssunto').value      = '';
        $('ceTplCorpo').value        = '';
        $('ceTplLinkExterno').value  = '';
        $('ceTplUploadStatus').textContent = '';
        $('ceModalTplTitle').textContent = id ? 'Editar template' : 'Novo template';
        setPdfVinculado('');
        setAnexoModo('fixo');
        setLinkModo('fixo');

        await carregarAnexos();

        if (id) {
            try {
                const d = await api('includes/api/contratos/salvar_template.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, acao: 'buscar', id }),
                });
                const tpl = d.template || {};
                $('ceTplNome').value          = tpl.nome           || '';
                $('ceTplCanal').value         = tpl.canal          || 'email';
                $('ceTplProtocoloTipo').value = tpl.protocolo_tipo || '';
                $('ceTplAssunto').value       = tpl.assunto        || '';
                $('ceTplCorpo').value         = tpl.corpo_html     || '';
                $('ceTplLinkExterno').value   = tpl.link_externo   || '';
                setPdfVinculado(tpl.arquivo_anexo || '');
                setAnexoModo(tpl.anexo_modo || 'fixo');
                setLinkModo(tpl.link_modo || 'fixo');
            } catch (e) { /* silencioso */ }
        }
        openModal('ceModalTpl', 'ceModalTplBackdrop');
    }

    function setPdfVinculado(path) {
        const preview = $('cePdfVinculadoPreview');
        if (!path) {
            preview.style.display = 'none';
            $('ceTplArquivo').value = '';
            $('ceLinkPdfBox').style.display = 'none';
            return;
        }
        $('cePdfVinculadoNome').textContent = path.split('/').pop();
        $('ceTplArquivo').value = path;
        preview.style.display = 'flex';
        gerarLinkPdf(path.split('/').pop());
    }

    async function gerarLinkPdf(filename) {
        const box = $('ceLinkPdfBox');
        box.style.display = 'none';
        if (!filename) return;
        try {
            const d = await api('includes/api/contratos/gerar_link_pdf.php?file=' + encodeURIComponent(filename));
            if (d.success) {
                $('ceLinkPdfUrl').value = d.url;
                const exp = box.querySelector('.ce-link-exp');
                if (exp) exp.textContent = d.exp_label ? `Válido até ${d.exp_label}` : '';
                box.style.display = '';
            }
        } catch (e) { /* silencioso */ }
    }

    async function carregarAnexos() {
        try {
            const d   = await api('includes/api/contratos/listar_anexos.php');
            state.anexosList = d.files || [];
            const sel = $('ceTplArquivo');
            const cur = sel.value;
            sel.innerHTML = '<option value="">Sem anexo</option>'
                + state.anexosList.map(f =>
                    `<option value="${esc(f.path)}">${esc(f.name)} (${fmtSize(f.size)})</option>`
                ).join('');
            if (cur) sel.value = cur;
        } catch (e) { /* silencioso */ }
    }

    async function uploadAnexo(file) {
        $('ceTplUploadStatus').innerHTML = '<span class="ce-spin" style="display:inline-block">⟳</span> Enviando…';
        const fd = new FormData();
        fd.append('arquivo', file);
        fd.append('csrf_token', window.CSRF_TOKEN);
        try {
            const r = await fetch('includes/api/contratos/upload_anexo.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const d = await r.json();
            if (d.success) {
                $('ceTplUploadStatus').textContent = '✓ ' + d.name;
                state.anexosList = []; // força recarregar
                await carregarAnexos();
                $('ceTplArquivo').value = d.path;
                setPdfVinculado(d.path);
                showToast('Arquivo enviado.', 'success');
            } else {
                $('ceTplUploadStatus').textContent = '✗ ' + d.message;
                showToast(d.message, 'error');
            }
        } catch (e) {
            $('ceTplUploadStatus').textContent = '✗ Erro no upload.';
            showToast('Erro ao enviar arquivo.', 'error');
        }
    }

    async function salvarTemplate() {
        const id             = parseInt($('ceTplId').value) || 0;
        const nome           = $('ceTplNome').value.trim();
        const canal          = $('ceTplCanal').value;
        const protocolo_tipo = $('ceTplProtocoloTipo').value;
        const assunto        = $('ceTplAssunto').value.trim();
        const corpo          = $('ceTplCorpo').value.trim();
        const arquivo        = $('ceTplArquivo').value;
        const anexo_modo     = $('ceTplAnexoModoContrato').checked ? 'contrato' : 'fixo';
        const link_externo   = $('ceTplLinkExterno').value.trim();
        const link_modo      = $('ceTplLinkModoContrato').checked ? 'contrato' : 'fixo';

        if (!nome || !assunto || !corpo) {
            showToast('Nome, assunto e corpo são obrigatórios.', 'error'); return;
        }
        try {
            const d = await api('includes/api/contratos/salvar_template.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN, acao: 'salvar', id, nome, canal, protocolo_tipo, assunto,
                    corpo_html: corpo, arquivo_anexo: arquivo, anexo_modo, link_externo, link_modo,
                }),
            });
            if (d.success) {
                showToast(d.message, 'success');
                closeModal('ceModalTpl', 'ceModalTplBackdrop');
                state.templatesCached = false;
                loadTemplates();
            } else { showToast(d.message, 'error'); }
        } catch (e) { showToast('Erro ao salvar template: ' + (e.message || 'falha na comunicação'), 'error'); }
    }

    /* ---------------------------------------------------------------
       MODAL: Envio em lote
    --------------------------------------------------------------- */
    function preencherSelectTemplate() {
        const sel = $('ceSelectTemplate');
        const tipoLabel = { '0015': 'Protocolo 0015', fiducial: 'Fiducial' };
        sel.innerHTML = state.templates.length
            ? '<option value="">Selecione um template…</option>' + state.templates.map(t => {
                const canal = t.canal === 'whatsapp' ? 'WhatsApp' : 'E-mail';
                const tipo  = tipoLabel[t.protocolo_tipo] ? ` · ${tipoLabel[t.protocolo_tipo]}` : '';
                return `<option value="${t.id}" data-assunto="${esc(t.assunto)}" data-arquivo="${esc(t.arquivo_anexo||'')}">${esc(t.nome)} (${canal}${tipo})</option>`;
              }).join('')
            : '<option value="">Nenhum template cadastrado.</option>';
        $('ceTemplatePreview').style.display = 'none';
    }

    async function abrirModalEnvio() {
        if (!state.templatesCached) await loadTemplates();
        $('ceEnvioCount').textContent = state.selectedIds.size;
        preencherSelectTemplate();
        await carregarLoteConfig();
        openModal('ceModalEnvio', 'ceModalEnvioBackdrop');
    }

    // Parâmetros configuráveis (carregados de AppSettings via email_lote_config.php).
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
        const t = $('ceLoteTamanho'), p = $('cePausa');
        if (t) t.value = loteConfig.tamanho;
        if (p) p.value = loteConfig.pausa;
        const tl = $('ceLoteTamanhoLbl'), pl = $('cePausaLbl');
        if (tl) tl.textContent = loteConfig.tamanho;
        if (pl) pl.textContent = loteConfig.pausa;
    }

    async function salvarLoteConfig() {
        const tamanho = Math.max(1, Math.min(200, parseInt($('ceLoteTamanho').value) || 30));
        const pausa   = Math.max(0, Math.min(600, parseInt($('cePausa').value) || 30));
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
        const tplId = parseInt($('ceSelectTemplate').value);
        if (!tplId) { showToast('Selecione um template.', 'error'); return; }

        const tamanhoLote = Math.max(1, Math.min(200, parseInt($('ceLoteTamanho')?.value) || loteConfig.tamanho));
        const pausaMs     = Math.max(0, Math.min(600, parseInt($('cePausa')?.value) || loteConfig.pausa)) * 1000;

        const ids = [...state.selectedIds];
        const lotes = [];
        for (let i = 0; i < ids.length; i += tamanhoLote) lotes.push(ids.slice(i, i + tamanhoLote));

        const btn  = $('ceBtnConfirmarEnvio');
        const prog = $('ceEnvioProgresso');
        const bar  = $('ceEnvioProgressoBar');
        const txt  = $('ceEnvioProgressoTxt');
        btn.disabled = true;
        if (prog) prog.style.display = 'block';

        let enviados = 0, aguardando = 0, retidos = 0, erros = 0, feitos = 0;

        try {
            for (let l = 0; l < lotes.length; l++) {
                btn.innerHTML = '<span class="material-symbols-outlined ce-spin">autorenew</span> Enviando lote ' + (l + 1) + '/' + lotes.length + '…';
                if (txt) txt.textContent = `Lote ${l + 1} de ${lotes.length} — enviando ${lotes[l].length} e-mail(s)…`;
                try {
                    const d = await api('includes/api/contratos/enviar_email_contrato.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, ids: lotes[l], template_id: tplId }),
                    });
                    if (d.success) {
                        enviados += d.enviados || 0; aguardando += d.aguardando || 0;
                        retidos += d.retidos || 0; erros += d.erros || 0;
                    } else { erros += lotes[l].length; }
                } catch (e) { erros += lotes[l].length; }

                feitos += lotes[l].length;
                if (bar) bar.style.width = Math.round((feitos / ids.length) * 100) + '%';

                // Pausa de 30s entre lotes (não após o último).
                if (l < lotes.length - 1) {
                    await sleepComContagem(pausaMs, (seg) => {
                        if (txt) txt.textContent = `Aguardando ${seg}s antes do próximo lote… (${feitos}/${ids.length} processados)`;
                    });
                }
            }
            showToast(`Enviados: ${enviados} | Aguardando validação: ${aguardando} | Retidos: ${retidos} | Erros: ${erros}`, erros > 0 ? 'info' : 'success');
            state.selectedIds.clear();
            closeModal('ceModalEnvio', 'ceModalEnvioBackdrop');
            loadContratos();
        } catch (e) {
            showToast('Erro ao enviar: ' + e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">send</span> Confirmar envio';
            if (prog) prog.style.display = 'none';
            if (bar) bar.style.width = '0';
        }
    }

    /* ---------------------------------------------------------------
       Importação de CPFs via XLSX
    --------------------------------------------------------------- */
    function abrirModalCpf() {
        $('ceCpfFileInput').value = '';
        $('ceCpfFileName').textContent = 'Nenhum arquivo selecionado';
        $('ceBtnEnviarCpf').disabled = true;
        openModal('ceModalCpfUpload');
    }

    function renderResultadoCpf(atualizados, nao_encontrados, erros) {
        const nAtual = atualizados ?? 0;
        const nNao   = nao_encontrados?.length ?? 0;
        const nErro  = erros?.length ?? 0;

        let html = `<div style="display:grid;grid-template-columns:${nErro?'1fr 1fr 1fr':'1fr 1fr'};gap:.6rem;margin-bottom:1rem">
            <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:.65rem .75rem;text-align:center">
                <div style="font-size:1.5rem;font-weight:600;color:#166534">${nAtual}</div>
                <div style="font-size:.72rem;color:#15803d;margin-top:2px">CPFs atualizados</div>
            </div>
            <div style="background:${nNao?'#fffbeb':'#f9fafb'};border:1px solid ${nNao?'#fde68a':'#e5e7eb'};border-radius:8px;padding:.65rem .75rem;text-align:center">
                <div style="font-size:1.5rem;font-weight:600;color:${nNao?'#92400e':'#9ca3af'}">${nNao}</div>
                <div style="font-size:.72rem;color:${nNao?'#b45309':'#9ca3af'};margin-top:2px">Não encontrados</div>
            </div>
            ${nErro ? `<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:.65rem .75rem;text-align:center">
                <div style="font-size:1.5rem;font-weight:600;color:#991b1b">${nErro}</div>
                <div style="font-size:.72rem;color:#b91c1c;margin-top:2px">Linhas com erro</div>
            </div>` : ''}
        </div>`;

        if (nErro > 0) {
            html += `<details open style="font-size:.82rem;margin-bottom:.6rem"><summary style="cursor:pointer;color:#b91c1c;font-weight:500;margin-bottom:.4rem">Ver linhas com erro (${nErro})</summary>
                <ul style="margin:.4rem 0 0 0;padding:0 0 0 1.25rem;line-height:1.9">${erros.map(c => `<li>${esc(c)}</li>`).join('')}</ul>
            </details>`;
        }

        if (nNao > 0) {
            html += `<details style="font-size:.82rem"><summary style="cursor:pointer;color:#b45309;font-weight:500;margin-bottom:.4rem">Ver contratos não encontrados (${nNao})</summary>
                <ul style="margin:.4rem 0 0 0;padding:0 0 0 1.25rem;line-height:1.9">${nao_encontrados.map(c => `<li>${esc(c)}</li>`).join('')}</ul>
            </details>`;
        }

        $('ceCpfResult').innerHTML = html;
        if (nAtual > 0) loadContratos();
    }

    // Importação de CPFs em 2 fases: 'iniciar' resolve tudo contra a base
    // (sem gravar) e devolve um token + total de linhas; 'lote' grava fatias
    // de 100 em 100, atualizando a barra a cada resposta — progresso real
    // (X/Y), não um spinner cego numa request só.
    const CE_CPF_LOTE = 100;

    async function importarCpf() {
        const file = $('ceCpfFileInput').files[0];
        if (!file) return;

        closeModal('ceModalCpfUpload');
        $('ceCpfResultLoadingMsg').textContent = 'Analisando planilha…';
        $('ceCpfProgressoBar').style.width = '0%';
        $('ceCpfProgressoTexto').textContent = '0 / 0';
        $('ceCpfResultLoading').style.display = 'flex';
        $('ceCpfResult').style.display = 'none';
        $('ceCpfResult').innerHTML = '';
        openModal('ceModalCpfResult');

        const form = new FormData();
        form.append('acao', 'iniciar');
        form.append('planilha_cpf', file);
        form.append('csrf_token', window.CSRF_TOKEN);

        try {
            const respIni = await fetch('includes/api/contratos/importar_cpf.php', {
                method: 'POST', body: form, credentials: 'same-origin',
            });
            const textIni = await respIni.text();
            let dIni;
            try { dIni = JSON.parse(textIni); } catch (_) {
                throw new Error('Resposta inválida:\n' + textIni.substring(0, 300));
            }
            if (!dIni.success) throw new Error(dIni.message || 'Erro desconhecido.');

            const total = dIni.total || 0;
            $('ceCpfProgressoTexto').textContent = `0 / ${total}`;
            if (total === 0) {
                renderResultadoCpf(0, [], []);
                return;
            }

            $('ceCpfResultLoadingMsg').textContent = 'Gravando…';
            let atualizados = 0;
            const nao_encontrados = [];
            const erros = [];

            for (let offset = 0; offset < total; offset += CE_CPF_LOTE) {
                const fd = new FormData();
                fd.append('acao', 'lote');
                fd.append('token', dIni.token);
                fd.append('offset', offset);
                fd.append('limit', CE_CPF_LOTE);
                fd.append('csrf_token', window.CSRF_TOKEN);

                const respLote = await fetch('includes/api/contratos/importar_cpf.php', {
                    method: 'POST', body: fd, credentials: 'same-origin',
                });
                const textLote = await respLote.text();
                let dLote;
                try { dLote = JSON.parse(textLote); } catch (_) {
                    throw new Error('Resposta inválida:\n' + textLote.substring(0, 300));
                }
                if (!dLote.success) throw new Error(dLote.message || 'Erro ao gravar lote.');

                atualizados += dLote.atualizados || 0;
                nao_encontrados.push(...(dLote.nao_encontrados || []));
                erros.push(...(dLote.erros || []));

                const processado = dLote.processado ?? Math.min(offset + CE_CPF_LOTE, total);
                $('ceCpfProgressoBar').style.width = Math.round((processado / total) * 100) + '%';
                $('ceCpfProgressoTexto').textContent = `${processado} / ${total}`;
            }

            renderResultadoCpf(atualizados, nao_encontrados, erros);
        } catch (e) {
            $('ceCpfResult').innerHTML = `<div style="display:flex;flex-direction:column;align-items:center;gap:.6rem;padding:1.5rem 0;text-align:center">
                <span class="material-symbols-outlined" style="font-size:2.2rem;color:#ef4444">error_outline</span>
                <strong style="color:#991b1b;font-size:.95rem">Erro na importação</strong>
                <p style="font-size:.82rem;color:var(--text-muted,#6b7280);max-width:340px;line-height:1.5;margin:.4rem 0 0;white-space:pre-wrap;word-break:break-word">${esc(e.message)}</p>
            </div>`;
        } finally {
            $('ceCpfResultLoading').style.display = 'none';
            $('ceCpfResult').style.display = 'block';
        }
    }

    /* ---------------------------------------------------------------
       Vinculação automática PDF ↔ N° Contrato
    --------------------------------------------------------------- */
    let _lastVincularResult = null;

    function baixarRelatorioVincular() {
        if (!_lastVincularResult) return;
        const d = _lastVincularResult;
        const ts = new Date().toLocaleString('pt-BR').replace(/[/:]/g,'-').replace(',','');
        const rows = [['Arquivo', 'Status', 'Detalhe']];
        (d.vinculados || []).forEach(v => rows.push([v.arquivo, 'Vinculado', `Contrato ID ${v.contrato_id} · Validade ${v.validade}`]));
        (d.nao_encontrados || []).forEach(f => rows.push([f, 'Sem contrato', '']));
        (d.erros || []).forEach(e => rows.push([e.arquivo, 'Erro', e.erro]));
        const csv = '﻿' + rows.map(r => r.map(c => '"' + String(c).replace(/"/g,'""') + '"').join(';')).join('\r\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'vinculacao_pdfs_' + ts.trim() + '.csv';
        a.setAttribute('data-no-loader', '');
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(a.href);
    }

    function abrirModalVincular() {
        $('ceVincularForm').style.display    = 'block';
        $('ceVincularLoading').style.display = 'none';
        $('ceVincularResult').style.display  = 'none';
        $('ceVincularResult').innerHTML      = '';
        $('ceBtnVincularIniciar').style.display  = '';
        $('ceBtnVincularRelatorio').style.display = 'none';
        if ($('ceBtnLimparNaoEncontrados')) $('ceBtnLimparNaoEncontrados').style.display = 'none';
        $('ceVincularDataValidade').value = '';
        openModal('ceModalVincular');
    }

    async function executarVincularPdfAuto() {
        const dataValidade = $('ceVincularDataValidade').value;
        if (!dataValidade) {
            showToast('Informe a validade dos links deste lote (obrigatório).', 'error');
            $('ceVincularDataValidade').focus();
            return;
        }

        const btn = $('btnCeVincularPdf');
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined ce-spin">autorenew</span> Vinculando…';

        $('ceVincularForm').style.display    = 'none';
        $('ceBtnVincularIniciar').style.display = 'none';
        $('ceVincularLoading').style.display = 'flex';
        $('ceVincularResult').style.display  = 'none';
        $('ceVincularResult').innerHTML      = '';

        try {
            const resp = await fetch('includes/api/contratos/vincular_pdf_auto.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN,
                    data_validade: dataValidade,
                }),
                credentials: 'same-origin',
            });
            const text = await resp.text();
            let d;
            try { d = JSON.parse(text); } catch (_) {
                throw new Error('Resposta inválida do servidor:\n' + text.substring(0, 300));
            }
            if (!d.success) throw new Error(d.message || 'Erro desconhecido.');

            const nVinc  = d.vinculados?.length ?? 0;
            const nNao   = d.nao_encontrados?.length ?? 0;
            const nErr   = d.erros?.length ?? 0;

            const listaHTML = (items, fn) => items.length
                ? `<ul style="margin:.5rem 0 0 0;padding:0;list-style:none;font-size:.82rem;line-height:2">${items.map(fn).join('')}</ul>`
                : '';

            let html = '';

            // Cards de resumo
            html += `<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;margin-bottom:1.1rem">
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:.65rem .75rem;text-align:center">
                    <div style="font-size:1.5rem;font-weight:600;color:#166534">${nVinc}</div>
                    <div style="font-size:.72rem;color:#15803d;margin-top:2px">Vinculados</div>
                </div>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.65rem .75rem;text-align:center">
                    <div style="font-size:1.5rem;font-weight:600;color:#92400e">${nNao}</div>
                    <div style="font-size:.72rem;color:#b45309;margin-top:2px">Sem contrato</div>
                </div>
                <div style="background:${nErr ? '#fef2f2' : '#f9fafb'};border:1px solid ${nErr ? '#fecaca' : '#e5e7eb'};border-radius:8px;padding:.65rem .75rem;text-align:center">
                    <div style="font-size:1.5rem;font-weight:600;color:${nErr ? '#991b1b' : '#9ca3af'}">${nErr}</div>
                    <div style="font-size:.72rem;color:${nErr ? '#b91c1c' : '#9ca3af'};margin-top:2px">Erros</div>
                </div>
            </div>`;

            if (nVinc === 0 && nNao === 0 && nErr === 0) {
                html += `<div style="text-align:center;padding:1rem 0;color:var(--text-muted,#6b7280)">
                    <span class="material-symbols-outlined" style="font-size:2rem;display:block;margin-bottom:.4rem;color:#d1d5db">folder_open</span>
                    Nenhum PDF encontrado na pasta de importação.<br>
                    <small>Coloque os arquivos em <code>includes/docs/contratos_pdf_import/</code></small>
                </div>`;
            }

            if (nVinc) {
                html += `<details open style="margin-bottom:.75rem">
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:600;color:#166534;display:flex;align-items:center;gap:5px;list-style:none;padding:.4rem 0">
                        <span class="material-symbols-outlined" style="font-size:16px">check_circle</span>
                        Vinculados com sucesso — validade ${esc(d.data_validade || '')}
                    </summary>
                    ${listaHTML(d.vinculados, v =>
                        `<li style="display:flex;align-items:center;gap:6px;padding:.1rem 0;border-bottom:1px solid #f0fdf4">
                            <span class="material-symbols-outlined" style="font-size:14px;color:#22c55e">picture_as_pdf</span>
                            <span style="font-family:monospace;font-size:.8rem">${esc(v.arquivo)}</span>
                        </li>`
                    )}
                </details>`;
            }

            if (nNao) {
                html += `<details style="margin-bottom:.75rem">
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:600;color:#92400e;display:flex;align-items:center;gap:5px;list-style:none;padding:.4rem 0">
                        <span class="material-symbols-outlined" style="font-size:16px">warning</span>
                        Sem contrato correspondente
                    </summary>
                    <p style="font-size:.78rem;color:var(--text-muted,#6b7280);margin:.3rem 0 .4rem">Nome do arquivo (sem extensão) não coincidiu com nenhum N° Contrato no banco.</p>
                    ${listaHTML(d.nao_encontrados, f =>
                        `<li style="display:flex;align-items:center;gap:6px;padding:.1rem 0;border-bottom:1px solid #fffbeb">
                            <span class="material-symbols-outlined" style="font-size:14px;color:#f59e0b">description</span>
                            <span style="font-family:monospace;font-size:.8rem">${esc(f)}</span>
                        </li>`
                    )}
                </details>`;
            }

            if (nErr) {
                html += `<details style="margin-bottom:.75rem">
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:600;color:#991b1b;display:flex;align-items:center;gap:5px;list-style:none;padding:.4rem 0">
                        <span class="material-symbols-outlined" style="font-size:16px">error</span>
                        Erros ao copiar
                    </summary>
                    ${listaHTML(d.erros, e =>
                        `<li style="display:flex;align-items:center;gap:6px;padding:.1rem 0;border-bottom:1px solid #fef2f2">
                            <span class="material-symbols-outlined" style="font-size:14px;color:#ef4444">cancel</span>
                            <span style="font-family:monospace;font-size:.8rem">${esc(e.arquivo)}</span>
                            <span style="font-size:.78rem;color:var(--text-muted,#9ca3af)">— ${esc(e.erro)}</span>
                        </li>`
                    )}
                </details>`;
            }

            _lastVincularResult = d;
            $('ceVincularLoading').style.display = 'none';
            $('ceVincularResult').style.display  = 'block';
            $('ceVincularResult').innerHTML      = html;
            if ($('ceBtnVincularRelatorio')) $('ceBtnVincularRelatorio').style.display = '';
            if ($('ceBtnLimparNaoEncontrados')) $('ceBtnLimparNaoEncontrados').style.display = nNao ? '' : 'none';

            if (nVinc > 0) loadContratos();
        } catch (e) {
            $('ceVincularLoading').style.display = 'none';
            $('ceVincularResult').style.display  = 'block';
            $('ceVincularResult').innerHTML      = `
                <div style="display:flex;flex-direction:column;align-items:center;gap:.6rem;padding:1.5rem 0;text-align:center">
                    <span class="material-symbols-outlined" style="font-size:2.2rem;color:#ef4444">error_outline</span>
                    <strong style="color:#991b1b;font-size:.95rem">Não foi possível processar a vinculação</strong>
                    <p style="font-size:.82rem;color:var(--text-muted,#6b7280);max-width:340px;line-height:1.5;margin:.4rem 0 0;white-space:pre-wrap;word-break:break-word">
                        ${esc(e.message)}
                    </p>
                </div>`;
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">link</span> Vincular PDFs';
        }
    }

    async function limparNaoEncontrados() {
        const arquivos = _lastVincularResult?.nao_encontrados || [];
        if (!arquivos.length) return;

        if (window.confirmDialog) {
            const ok = await confirmDialog({
                type: 'warning',
                title: 'Remover arquivos sem correspondência',
                message: `Remove ${arquivos.length} arquivo(s) de contratos_pdf_import/ que não têm CPF/N° Contrato correspondente. O arquivo é apagado do disco — não é possível desfazer.`,
            });
            if (!ok) return;
        }

        const btn = $('ceBtnLimparNaoEncontrados');
        btn.disabled = true;
        try {
            const d = await api('includes/api/contratos/limpar_pdf_import.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, arquivos }),
            });
            if (!d.success) throw new Error(d.message || 'Erro ao remover arquivos.');
            showToast(`${d.removidos.length} arquivo(s) removido(s).`, 'success');
            btn.style.display = 'none';
        } catch (e) {
            showToast(e.message || 'Erro ao remover arquivos.', 'error');
        } finally {
            btn.disabled = false;
        }
    }

    /* ---------------------------------------------------------------
       MODAL: Importar Boletos (pasta local, matching client-side por CPF)
    --------------------------------------------------------------- */
    let ibArquivosSelecionados = [];
    let ibMatches = [];

    function resetModalImportarBoletos() {
        $('ceImpBoletosForm').style.display = '';
        $('ceImpBoletosAnalisando').style.display = 'none';
        $('ceImpBoletosConfirmacao').style.display = 'none';
        $('ceImpBoletosEnviando').style.display = 'none';
        $('ceImpBoletosResultado').style.display = 'none';
        $('ceImpBoletosResultado').innerHTML = '';
        $('ceBtnImpBoletosAnalisar').style.display = '';
        $('ceBtnImpBoletosAnalisar').disabled = true;
        $('ceBtnImpBoletosConfirmar').style.display = 'none';
        $('ceImpBoletosPastaNome').textContent = 'Nenhuma pasta selecionada';
        $('ceImpBoletosValidade').value = '';
        $('ceImpBoletosInput').value = '';
        ibArquivosSelecionados = [];
        ibMatches = [];
    }

    function atualizarBotaoAnalisarBoletos() {
        $('ceBtnImpBoletosAnalisar').disabled = !$('ceImpBoletosValidade').value || !ibArquivosSelecionados.length;
    }

    function abrirModalImportarBoletos() {
        resetModalImportarBoletos();
        openModal('ceModalImportarBoletos', 'ceModalImportarBoletosBackdrop');
    }

    async function analisarPastaBoletos() {
        const validade = $('ceImpBoletosValidade').value;
        if (!validade) { showToast('Informe a validade dos links deste lote.', 'error'); return; }
        if (!ibArquivosSelecionados.length) { showToast('Selecione uma pasta com arquivos .pdf.', 'error'); return; }

        $('ceImpBoletosForm').style.display = 'none';
        $('ceImpBoletosAnalisando').style.display = 'flex';
        $('ceBtnImpBoletosAnalisar').style.display = 'none';

        try {
            const data = await api('includes/api/contratos/listar_cpfs_grid.php');
            if (!data.success) throw new Error(data.message || 'Erro ao carregar registros.');

            // Indexa arquivos da pasta pelo sufixo de 14 dígitos do CPF (padrão Boleto_X_<cpf14>.pdf)
            const porCpf = new Map();
            const regex = /^Boleto_\d+_(\d{14})\.pdf$/i;
            ibArquivosSelecionados.forEach(file => {
                const m = file.name.match(regex);
                if (m) {
                    if (!porCpf.has(m[1])) porCpf.set(m[1], []);
                    porCpf.get(m[1]).push(file);
                }
            });

            const hoje = new Date().toISOString().slice(0, 10);
            let semCorrespondencia = 0;
            ibMatches = [];

            data.registros.forEach(r => {
                if (r.retido_ate && r.retido_ate >= hoje) return; // retido: fora da fila, nem conta como "sem correspondência"
                const cpfDigits = String(r.cpf || '').replace(/\D/g, '');
                if (!cpfDigits) return;
                const cpf14 = cpfDigits.padStart(14, '0');
                const arquivos = porCpf.get(cpf14);
                if (!arquivos || !arquivos.length) { semCorrespondencia++; return; }
                ibMatches.push({ id: r.id, nome: r.nome_titular, file: arquivos[0], substituicao: !!r.arquivo_pdf });
            });

            const novos = ibMatches.filter(m => !m.substituicao).length;
            const substituicoes = ibMatches.filter(m => m.substituicao).length;

            $('ceImpBoletosNovos').textContent = novos;
            $('ceImpBoletosSubstituicoes').textContent = substituicoes;
            $('ceImpBoletosSemCorrespondencia').textContent = semCorrespondencia;
            $('ceImpBoletosTotalEnviar').textContent = ibMatches.length;

            const listaSubst = ibMatches.filter(m => m.substituicao);
            $('ceImpBoletosSubstDetalhes').style.display = listaSubst.length ? '' : 'none';
            $('ceImpBoletosSubstLista').innerHTML = listaSubst.length
                ? `<ul style="margin:.4rem 0 0;padding:0 0 0 1.25rem;line-height:1.9">${listaSubst.map(m => `<li>${esc(m.nome)}</li>`).join('')}</ul>`
                : '';

            $('ceImpBoletosAnalisando').style.display = 'none';

            if (!ibMatches.length) {
                showToast('Nenhum arquivo da pasta corresponde a um registro do grid.', 'info');
                $('ceImpBoletosForm').style.display = '';
                $('ceBtnImpBoletosAnalisar').style.display = '';
                return;
            }

            $('ceImpBoletosConfirmacao').style.display = 'block';
            $('ceBtnImpBoletosConfirmar').style.display = '';
        } catch (e) {
            $('ceImpBoletosAnalisando').style.display = 'none';
            $('ceImpBoletosForm').style.display = '';
            $('ceBtnImpBoletosAnalisar').style.display = '';
            showToast('Erro ao analisar pasta: ' + e.message, 'error');
        }
    }

    async function confirmarImportarBoletos() {
        const validade = $('ceImpBoletosValidade').value;
        const TAMANHO_LOTE = 15;

        $('ceImpBoletosConfirmacao').style.display = 'none';
        $('ceBtnImpBoletosConfirmar').style.display = 'none';
        $('ceImpBoletosEnviando').style.display = 'block';

        let importadosTotal = [];
        let errosTotal = [];

        for (let i = 0; i < ibMatches.length; i += TAMANHO_LOTE) {
            const lote = ibMatches.slice(i, i + TAMANHO_LOTE);
            const fd = new FormData();
            fd.append('csrf_token', window.CSRF_TOKEN || '');
            fd.append('data_validade', validade);
            const mapeamento = lote.map((m, idx) => ({ campo: 'arquivo_' + idx, id: m.id }));
            lote.forEach((m, idx) => fd.append('arquivo_' + idx, m.file, m.file.name));
            fd.append('mapeamento', JSON.stringify(mapeamento));

            try {
                const resp = await fetch('includes/api/contratos/importar_boletos_upload.php', {
                    method: 'POST', body: fd, credentials: 'same-origin',
                });
                const data = await resp.json();
                if (data.success) {
                    importadosTotal = importadosTotal.concat(data.importados || []);
                    errosTotal = errosTotal.concat(data.erros || []);
                } else {
                    errosTotal.push({ erro: data.message || 'Falha no lote.' });
                }
            } catch (e) {
                errosTotal.push({ erro: e.message });
            }

            const feito = Math.min(i + TAMANHO_LOTE, ibMatches.length);
            $('ceImpBoletosProgressoBar').style.width = Math.round((feito / ibMatches.length) * 100) + '%';
            $('ceImpBoletosProgressoTexto').textContent = `${feito} / ${ibMatches.length}`;
        }

        $('ceImpBoletosEnviando').style.display = 'none';
        $('ceImpBoletosResultado').style.display = 'block';
        $('ceImpBoletosResultado').innerHTML = `
            <div style="display:flex;flex-direction:column;align-items:center;gap:.6rem;padding:1rem 0;text-align:center">
                <span class="material-symbols-outlined" style="font-size:2.2rem;color:${errosTotal.length && !importadosTotal.length ? '#dc2626' : '#16a34a'}">${errosTotal.length && !importadosTotal.length ? 'error' : 'check_circle'}</span>
                <strong style="font-size:.95rem">Importação concluída</strong>
                <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0">
                    ${importadosTotal.length} importado(s) · ${errosTotal.length} erro(s)
                </p>
                ${errosTotal.length ? `<details open style="width:100%;text-align:left;font-size:.78rem">
                    <summary style="cursor:pointer;color:#991b1b;font-weight:600">Ver erros (${errosTotal.length})</summary>
                    <ul class="ce-imp-boletos-erros">${errosTotal.map(e => `<li>${esc(e.nome || ('id ' + (e.id || '?')))}: ${esc(e.erro)}</li>`).join('')}</ul>
                </details>` : ''}
            </div>`;

        showToast(`${importadosTotal.length} boleto(s) importado(s).`, importadosTotal.length ? 'success' : 'info');
        if (importadosTotal.length) loadContratos();
    }

    /* ---------------------------------------------------------------
       Padronizar campos
    --------------------------------------------------------------- */
    function abrirModalPadronizar() {
        openModal('ceModalPadronizar');
    }

    async function aplicarPadronizar() {
        const ops = ['ceOpNomeMaiusculo','ceOpCpfMascara','ceOpEmailMinusculo','ceOpTelMascara','ceOpTelDeWpp']
            .filter(id => $(id)?.checked)
            .map(id => $(id).value);

        if (!ops.length) { showToast('Selecione ao menos uma operação.', 'error'); return; }

        if (window.confirmDialog) {
            const ok = await confirmDialog({ type: 'warning', title: 'Padronizar campos', message: `Aplica ${ops.length} operação(ões) a todos os registros. Não pode ser desfeito.` });
            if (!ok) return;
        } else if (!confirm('Aplicar padronização a todos os registros?')) return;

        const btn = $('ceBtnAplicarPadronizar');
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined ce-spin">autorenew</span> Processando…';

        try {
            const d = await api('includes/api/contratos/padronizar_campos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, ops }),
            });
            if (d.success) {
                showToast(d.message, 'success');
                closeModal('ceModalPadronizar');
                loadContratos();
            } else showToast(d.message, 'error');
        } catch (e) { showToast('Erro ao padronizar: ' + e.message, 'error'); }
        finally {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">auto_fix_high</span> Aplicar a todos';
        }
    }

    /* ---------------------------------------------------------------
       Seleção avançada por critério (marca/desmarca em toda a base)
    --------------------------------------------------------------- */
    // Todos os campos filtráveis da tabela (value = coluna real; label = exibição)
    const CE_CAMPOS = [
        ['protocolo', 'Protocolo'], ['numero_contrato', 'N° Contrato'], ['cpf', 'CPF'],
        ['autorizacao', 'Autorização'], ['meio_envio', 'Meio de envio'], ['nome_titular', 'Nome'],
        ['whatsapp', 'WhatsApp'], ['telefone', 'Telefone'], ['telefone_1', 'Tel. 1'],
        ['telefone_2', 'Tel. 2'], ['telefone_3', 'Tel. 3'], ['email', 'E-mail'], ['email_2', 'E-mail 2'],
        ['arquivo_pdf', 'PDF (arquivo)'], ['link_exp_date', 'Validade do link'],
        ['status_email', 'Status'], ['data_envio_email', 'Data de envio'], ['observacao', 'Observação'],
    ];
    // Condições de texto que NÃO exigem valor digitado
    const CE_COND_SEM_VALOR = ['empty', 'filled'];

    function popularCamposSelecao() {
        const html = CE_CAMPOS.map(([v, l]) => `<option value="${v}">${l}</option>`).join('');
        document.querySelectorAll('#ceModalSelecao .ce-campo-opts').forEach(sel => {
            const cur = sel.value;
            sel.innerHTML = html;
            if (cur) sel.value = cur;
            else if (sel.id === 'ceSelTxtCampo' || sel.id === 'ceSelLenCampo') sel.value = 'nome_titular';
        });
    }

    function abrirModalSelecao() {
        syncSelBlocks();
        $('ceSelResumo').textContent = '';
        openModal('ceModalSelecao');
    }

    function syncSelBlocks() {
        const crit = $('ceSelCriterio').value;
        document.querySelectorAll('#ceModalSelecao .ce-sel-block').forEach(b => {
            b.style.display = b.dataset.sel === crit ? '' : 'none';
        });
        // Campo "valor" do texto some apenas em "Vazio"/"Preenchido"
        const cond = $('ceSelTxtCond').value;
        $('ceSelTxtValorRow').style.display = CE_COND_SEM_VALOR.includes(cond) ? 'none' : '';
    }

    function buildSelPayload() {
        const crit = $('ceSelCriterio').value;
        const p = { csrf_token: window.CSRF_TOKEN, criterio: crit };
        if (crit === 'contrato_prefixo') {
            p.op       = $('ceSelPrefOp').value;
            p.prefixos = $('ceSelPrefValor').value.trim();
            if (!p.prefixos) { showToast('Informe ao menos um prefixo.', 'error'); return null; }
        } else if (crit === 'comprimento') {
            p.campo = $('ceSelLenCampo').value;
            p.op    = $('ceSelLenOp').value;
            p.valor = parseInt($('ceSelLenValor').value, 10);
            if (isNaN(p.valor) || p.valor < 0) { showToast('Informe o nº de caracteres.', 'error'); return null; }
        } else if (crit === 'texto') {
            p.campo = $('ceSelTxtCampo').value;
            p.cond  = $('ceSelTxtCond').value;
            p.valor = $('ceSelTxtValor').value;
            if (!CE_COND_SEM_VALOR.includes(p.cond) && !p.valor.trim()) {
                showToast('Informe o valor.', 'error'); return null;
            }
        } else if (crit === 'vazio') {
            p.qual = $('ceSelVazioQual').value;
        }
        return p;
    }

    async function aplicarSelecao(modo) {
        const payload = buildSelPayload();
        if (!payload) return;

        const btn = modo === 'marcar' ? $('ceSelBtnMarcar') : $('ceSelBtnDesmarcar');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined ce-spin">autorenew</span> Processando…';

        try {
            const d = await api('includes/api/contratos/selecionar_ids.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            if (!d.success) { showToast(d.message, 'error'); return; }

            if (!d.ids.length) { $('ceSelResumo').textContent = 'Nenhum registro corresponde ao critério.'; return; }

            if (modo === 'marcar') d.ids.forEach(id => state.selectedIds.add(Number(id)));
            else                   d.ids.forEach(id => state.selectedIds.delete(Number(id)));

            const verbo = modo === 'marcar' ? 'marcado(s)' : 'desmarcado(s)';
            showToast(`${d.count} registro(s) ${verbo}. Total selecionado: ${state.selectedIds.size}.`, 'success');

            // Fecha o modal e mostra imediatamente os selecionados na grade,
            // para que o resultado fique visível (a página 1 pode conter só
            // registros que não correspondem ao critério).
            closeModal('ceModalSelecao');
            setVerSelecionados(state.selectedIds.size > 0);
            state.page = 1;
            loadContratos();
            updateEnviarBtn();
        } catch (e) {
            showToast('Erro na seleção: ' + e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }

    function setVerSelecionados(on) {
        const btn = $('ceBtnVerSelecionados');
        state.onlySelected = !!on;
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.classList.toggle('is-active', !!on);
        btn.innerHTML = on
            ? '<span class="material-symbols-outlined">filter_alt_off</span> Ver todos'
            : '<span class="material-symbols-outlined">filter_alt</span> Ver selecionados';
    }

    function toggleVerSelecionados() {
        if (!state.onlySelected && state.selectedIds.size === 0) {
            showToast('Nenhum registro selecionado.', 'info');
            return;
        }
        setVerSelecionados(!state.onlySelected);
        state.page = 1;
        loadContratos();
    }

    /* ---------------------------------------------------------------
       Desvincular PDF
    --------------------------------------------------------------- */
    async function desvinularPdf(id) {
        if (window.confirmDialog) {
            const ok = await confirmDialog({ type: 'warning', title: 'Desvincular PDF', message: 'Remove o vínculo deste PDF com o contrato. O arquivo não é excluído.' });
            if (!ok) return;
        } else if (!confirm('Desvincular este PDF?')) return;
        try {
            const d = await api('includes/api/contratos/desvincular_pdf.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, id }),
            });
            if (d.success) { showToast(d.message, 'success'); loadContratos(); }
            else showToast(d.message, 'error');
        } catch (e) { showToast('Erro ao desvincular: ' + e.message, 'error'); }
    }

    async function desvinularLink(id) {
        if (window.confirmDialog) {
            const ok = await confirmDialog({ type: 'warning', title: 'Desativar link', message: 'Desativa o link de acesso ao boleto (fica inválido para quem tentar abrir). O PDF continua vinculado ao contrato — para reativar, edite o contrato e informe uma nova validade.' });
            if (!ok) return;
        } else if (!confirm('Desativar este link (mantendo o PDF vinculado)?')) return;
        try {
            const d = await api('includes/api/contratos/desvincular_link.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, id }),
            });
            if (d.success) { showToast(d.message, 'success'); loadContratos(); }
            else showToast(d.message, 'error');
        } catch (e) { showToast('Erro ao desativar link: ' + e.message, 'error'); }
    }

    async function desvinularTodos() {
        if (window.confirmDialog) {
            const ok = await confirmDialog({ type: 'danger', title: 'Desvincular todos os PDFs', message: 'Remove o vínculo de PDF de TODOS os contratos. Os arquivos não são excluídos. Esta ação não pode ser desfeita.' });
            if (!ok) return;
        } else if (!confirm('Desvincular TODOS os PDFs?')) return;
        try {
            const d = await api('includes/api/contratos/desvincular_pdf.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, action: 'all' }),
            });
            if (d.success) { showToast(d.message, 'success'); loadContratos(); }
            else showToast(d.message, 'error');
        } catch (e) { showToast('Erro ao desvincular (todos): ' + e.message, 'error'); }
    }

    /* ---------------------------------------------------------------
       Export CSV / JSON
    --------------------------------------------------------------- */
    // Dropdown genérico para os menus agrupadores (Filtros/Importar/Ferramentas).
    // fechaAoClicarItem=true → fecha o menu quando um item interno é clicado
    // (ações); para Filtros fica aberto enquanto o usuário mexe nos selects.
    function setupDropdown(btnId, menuId, wrapId, fechaAoClicarItem) {
        const btn = $(btnId), menu = $(menuId), wrap = $(wrapId);
        if (!btn || !menu || !wrap) return;
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const abrir = menu.style.display === 'none' || !menu.style.display;
            // Fecha os outros menus agrupadores antes de abrir este.
            ['ceFiltrosMenu', 'ceImportarMenu', 'ceFerramentasMenu', 'ceSnapshotMenu'].forEach(id => {
                if (id !== menuId) { const m = $(id); if (m) m.style.display = 'none'; }
            });
            menu.style.display = abrir ? 'block' : 'none';
        });
        if (fechaAoClicarItem) {
            menu.addEventListener('click', (e) => {
                if (e.target.closest('.ce-col-picker-item')) menu.style.display = 'none';
            });
        }
        document.addEventListener('click', (e) => {
            if (menu.style.display === 'block' && !wrap.contains(e.target)) {
                menu.style.display = 'none';
            }
        });
    }

    // Conta filtros ativos (exceto busca) e mostra o badge no botão Filtros.
    function atualizarContadorFiltros() {
        const ativos = [state.status, state.tipoProtocolo, state.temBoleto, state.canal, state.retencao]
            .filter(v => v && v !== '').length + state.filtrosAvancados.filter(criterioAtivo).length;
        const badge = $('ceFiltrosCount');
        if (badge) {
            badge.textContent = ativos;
            badge.style.display = ativos ? '' : 'none';
        }
    }

    function limparFiltros() {
        ['ceFiltroStatus', 'ceFiltroTipoProtocolo', 'ceFiltroBoleto', 'ceFiltroCanal', 'ceFiltroRetencao']
            .forEach(id => { const el = $(id); if (el) el.value = ''; });
        state.status = state.tipoProtocolo = state.temBoleto = state.canal = state.retencao = '';
        state.filtrosAvancados = [{ campo: '', condicao: 'comeca_com', valor: '' }];
        renderFiltrosAvancados();
        state.page = 1;
        // Limpa seleção para evitar que o botão "Enviar selecionados" fique preso com IDs antigos
        state.selectedIds.clear();
        state.onlySelected = false;
        const ckAll = $('ceCkAll');
        if (ckAll) ckAll.checked = false;
        document.querySelectorAll('.ce-ck-row').forEach(ck => ck.checked = false);
        const btnVerSelecionados = $('ceBtnVerSelecionados');
        if (btnVerSelecionados) btnVerSelecionados.setAttribute('aria-pressed', 'false');
        atualizarContadorFiltros();
        updateEnviarBtn();
        loadContratos();
        showToast('Filtros limpos.', 'success');
    }

    let exportMenuOpen = false;

    function toggleExportMenu() {
        exportMenuOpen = !exportMenuOpen;
        $('ceExportMenu').style.display = exportMenuOpen ? 'block' : 'none';
        if (exportMenuOpen) {
            $('ceExportCountMarcados').textContent = `(${state.selectedIds.size})`;
        }
    }

    async function exportarContratos(formato) {
        exportMenuOpen = false;
        $('ceExportMenu').style.display = 'none';

        const escopoEl = document.querySelector('input[name="ceExportEscopo"]:checked');
        const escopo   = escopoEl ? escopoEl.value : 'todos';

        if (escopo === 'marcados' && state.selectedIds.size === 0) {
            showToast('Nenhum registro marcado para exportar.', 'error');
            return;
        }

        let url, fetchOpts;
        if (escopo === 'todos') {
            const params = new URLSearchParams({ formato, busca: state.busca, status: state.status });
            url = 'includes/api/contratos/exportar_contratos.php?' + params.toString();
            fetchOpts = { credentials: 'same-origin' };
        } else {
            url = 'includes/api/contratos/exportar_contratos.php';
            fetchOpts = {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN,
                    formato, modo: escopo,
                    ids: [...state.selectedIds],
                }),
            };
        }

        await baixarExport(url, fetchOpts, formato);
    }

    async function baixarExport(url, fetchOpts, formato) {
        try {
            const r = await fetch(url, fetchOpts);
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const blob = await r.blob();
            const disposition = r.headers.get('Content-Disposition') || '';
            const fnMatch = disposition.match(/filename="([^"]+)"/);
            const filename = fnMatch ? fnMatch[1] : ('export_' + formato + '_' + Date.now());
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = filename;
            a.setAttribute('data-no-loader', '');
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(a.href);
            showToast('Arquivo gerado com sucesso.', 'success');
        } catch (e) { showToast('Erro ao exportar: ' + e.message, 'error'); }
    }

    // Exporta um grupo de pendência (sem_cpf / sem_boleto / vinculo_quebrado) —
    // ignora seleção/busca, é sempre a base inteira filtrada pelo grupo.
    async function exportarPendencia(modo) {
        exportMenuOpen = false;
        $('ceExportMenu').style.display = 'none';
        const params = new URLSearchParams({ formato: 'csv', modo });
        await baixarExport('includes/api/contratos/exportar_contratos.php?' + params.toString(), { credentials: 'same-origin' }, 'csv');
    }

    async function validarVinculos() {
        const btn = $('ceBtnValidarVinculos');
        const original = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="material-symbols-outlined ce-spin">progress_activity</span> Validando…'; }
        try {
            const d = await api('includes/api/contratos/validar_vinculos.php');
            if (!d.success) { showToast(d.message || 'Erro ao validar.', 'error'); return; }
            const g = d.grupos;
            const linha = (rot, obj, modo) => `
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.6rem .2rem;border-bottom:1px solid #f1f5f9">
                    <div><strong style="font-size:1.1rem">${obj.total}</strong> <span style="color:var(--text-muted,#6b7280);font-size:.85rem">${rot}</span></div>
                    <button type="button" class="btn-secondary btn-sm" data-export-pend="${modo}" ${obj.total ? '' : 'disabled'}>
                        <span class="material-symbols-outlined" style="font-size:15px">download</span> CSV
                    </button>
                </div>`;
            const html = `
                <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 .5rem">
                    Base: <strong>${d.total}</strong> registro(s). Cruzamento com os arquivos em <code>contratos_anexos/</code>.
                </p>
                ${linha('sem CPF preenchido', g.sem_cpf, 'sem_cpf')}
                ${linha('com CPF, mas sem boleto vinculado', g.sem_boleto, 'sem_boleto')}
                ${linha('arquivo vinculado não existe no diretório', g.vinculo_quebrado, 'vinculo_quebrado')}`;
            const body = $('ceValidarBody');
            if (body) body.innerHTML = html;
            body?.querySelectorAll('[data-export-pend]').forEach(b =>
                b.addEventListener('click', () => exportarPendencia(b.dataset.exportPend)));
            openModal('ceModalValidar', 'ceModalValidarBackdrop');
        } catch (e) {
            showToast('Erro ao validar: ' + e.message, 'error');
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = original; }
        }
    }

    /* ---------------------------------------------------------------
       Backup / restauração da tabela whatsapp_contratos
    --------------------------------------------------------------- */
    async function fazerBackupTabela() {
        const btn = $('btnCeSnapshotSalvar');
        const original = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="material-symbols-outlined ce-spin">progress_activity</span> Salvando…'; }
        try {
            const d = await api('includes/api/contratos/backup_whatsapp_contratos.php');
            if (!d.success || !d.content) { showToast(d.message || 'Erro ao salvar snapshot.', 'error'); return; }
            // Faz download no navegador
            const blob = new Blob([Uint8Array.from(atob(d.content), c => c.charCodeAt(0))], { type: 'application/sql' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = d.filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            showToast(`${d.message} (${d.registros} registros) — download iniciado.`, 'success');
        } catch (e) {
            showToast('Erro ao fazer snapshot: ' + e.message, 'error');
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = original; }
        }
    }

    async function carregarListaBackups() {
        const lista = $('ceRestaurarLista');
        lista.innerHTML = '<p class="ce-empty" style="text-align:center">Carregando backups…</p>';
        try {
            const d = await api('includes/api/contratos/listar_backups_whatsapp_contratos.php');
            if (!d.success || !d.backups.length) {
                lista.innerHTML = '<p class="ce-empty" style="text-align:center">Nenhum backup encontrado.</p>';
                return;
            }
            lista.innerHTML = d.backups.map(b => {
                // Classifica o backup pelo nome para exibir um rótulo claro.
                let chipTxt, chipBg, chipCor, titulo;
                if (/_auto_antes_upload_/.test(b.filename)) {
                    chipTxt = 'automático'; chipBg = '#fef3c7'; chipCor = '#92400e';
                    titulo = 'Antes de carregar um arquivo externo';
                } else if (/_auto_antes_restaurar_/.test(b.filename)) {
                    chipTxt = 'automático'; chipBg = '#fef3c7'; chipCor = '#92400e';
                    titulo = 'Antes de restaurar um backup do servidor';
                } else {
                    chipTxt = 'manual'; chipBg = '#dbeafe'; chipCor = '#1e40af';
                    titulo = 'Snapshot criado manualmente';
                }
                return `
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.6rem .7rem;border:1px solid var(--line,#e5e7eb);border-radius:var(--ui-radius-md,8px);background:var(--card,#fff)">
                    <div style="min-width:0;flex:1">
                        <div style="font-weight:600;font-size:.85rem;color:var(--text,#1e293b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${esc(titulo)} — ${esc(b.filename)}">${esc(titulo)}</div>
                        <div style="display:flex;align-items:center;gap:.5rem;margin-top:4px">
                            <span style="font-size:.6rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;padding:.1rem .45rem;border-radius:10px;background:${chipBg};color:${chipCor};flex:none">${chipTxt}</span>
                            <span style="color:var(--text-muted,#6b7280);font-size:.72rem">${esc(b.created)} · ${fmtSize(b.size)}</span>
                        </div>
                    </div>
                    <button type="button" class="btn-secondary btn-sm" data-restore-file="${esc(b.filename)}" style="flex:none">
                        <span class="material-symbols-outlined" style="font-size:15px">restore</span>
                        Restaurar
                    </button>
                </div>`;
            }).join('');
            lista.querySelectorAll('[data-restore-file]').forEach(b => {
                b.addEventListener('click', () => restaurarBackup(b.dataset.restoreFile));
            });
        } catch (e) {
            lista.innerHTML = '<p class="ce-empty" style="text-align:center">Erro ao carregar backups.</p>';
        }
    }

    // Restaurar de backup do servidor → fase de análise (detecta conflitos).
    async function restaurarBackup(filename) {
        if (!filename) return;
        const ok = await confirmDialog({
            type: 'warning',
            title: 'Restaurar backup?',
            message: `O estado atual será salvo automaticamente antes de substituir pelo conteúdo de ${filename}.`,
        });
        if (!ok) return;
        try {
            const d = await api('includes/api/contratos/restaurar_whatsapp_contratos_resolver.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'analyze', csrf_token: window.CSRF_TOKEN, filename }),
            });
            await tratarAnaliseRestauracao(d);
        } catch (e) {
            showToast('Erro ao restaurar backup: ' + e.message, 'error');
        }
    }

    // Restaurar de arquivo externo → fase de análise (via upload multipart).
    async function restaurarBackupUpload(file) {
        if (!file) return;
        const btn = $('ceBtnRestaurarUpload');
        const original = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="material-symbols-outlined ce-spin">progress_activity</span> Analisando…'; }
        try {
            const form = new FormData();
            form.append('action', 'analyze');
            form.append('csrf_token', window.CSRF_TOKEN || '');
            form.append('arquivo', file);
            const r = await fetch('includes/api/contratos/restaurar_whatsapp_contratos_resolver.php', {
                method: 'POST', credentials: 'same-origin', body: form,
            });
            const d = await r.json();
            await tratarAnaliseRestauracao(d);
        } catch (e) {
            showToast('Erro ao analisar snapshot: ' + e.message, 'error');
        } finally {
            if (btn) { btn.innerHTML = original; btn.disabled = true; }
            const input = $('ceRestaurarArquivo');
            if (input) input.value = '';
            const nome = $('ceRestaurarArquivoNome');
            if (nome) nome.textContent = 'Nenhum arquivo selecionado';
        }
    }

    // Recebe o resultado do analyze: sem conflito → confirma direto;
    // com conflito → abre o modal de resolução.
    async function tratarAnaliseRestauracao(d) {
        if (!d || !d.success) { showToast((d && d.message) || 'Falha na análise.', 'error'); return; }
        if (!d.has_conflicts) {
            await commitRestauracao(d.token, []);
            return;
        }
        abrirModalConflitos(d.token, d.conflicts, d.total_rows);
    }

    async function commitRestauracao(token, excluir) {
        try {
            const d = await api('includes/api/contratos/restaurar_whatsapp_contratos_resolver.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'commit', csrf_token: window.CSRF_TOKEN, token, excluir }),
            });
            if (!d.success) { showToast(d.message || 'Erro ao confirmar.', 'error'); return false; }
            showToast(d.message, 'success');
            fecharModalConflitos();
            closeModal('ceModalRestaurar', 'ceModalRestaurarBackdrop');
            state.selectedIds.clear();
            state.page = 1;
            loadContratos();
            return true;
        } catch (e) { showToast('Erro ao confirmar restauração: ' + e.message, 'error'); return false; }
    }

    // ── Modal de resolução de conflitos (protocolo/contrato duplicado) ──
    function fecharModalConflitos() {
        document.getElementById('ceModalConflitos')?.remove();
        document.getElementById('ceModalConflitosBackdrop')?.remove();
    }

    function abrirModalConflitos(token, conflicts, totalRows) {
        fecharModalConflitos();
        const fmt = v => v == null || v === '' ? '—' : esc(String(v));
        const cardRow = (c, idx) => {
            const opcoes = c.rows.map((r, i) => `
                <label style="display:flex;gap:.5rem;align-items:flex-start;padding:.5rem .6rem;border:1px solid #e5e7eb;border-radius:8px;cursor:pointer;margin-top:.4rem">
                    <input type="radio" name="cf_${idx}" value="${r.id}" ${i === 0 ? 'checked' : ''} style="margin-top:2px">
                    <div style="font-size:.8rem;line-height:1.35;min-width:0">
                        <div style="font-weight:600">${fmt(r.nome_titular)}</div>
                        <div style="color:#64748b">CPF: ${fmt(r.cpf)} · Tel/WhatsApp: ${fmt(r.whatsapp)}</div>
                        <div style="color:#64748b">E-mail: ${fmt(r.email)}</div>
                        <div style="color:#64748b">Status: ${fmt(r.status_email)} · Envio: ${fmt(r.data_envio_email)} · Boleto: ${r.arquivo_pdf ? 'sim' : 'não'}</div>
                    </div>
                </label>`).join('');
            return `
                <div class="cf-item" data-cf="${idx}" style="border:1px solid #fde68a;background:#fffbeb;border-radius:10px;padding:.75rem;margin-bottom:.75rem">
                    <div style="font-size:.82rem;font-weight:700;color:#92400e">Protocolo ${fmt(c.protocolo)} · Contrato ${fmt(c.numero_contrato)}</div>
                    <div style="font-size:.75rem;color:#b45309;margin-bottom:.2rem">${c.rows.length} registros com essa mesma chave — escolha qual manter:</div>
                    ${opcoes}
                </div>`;
        };

        const backdrop = document.createElement('div');
        backdrop.id = 'ceModalConflitosBackdrop';
        backdrop.className = 'modal-backdrop is-open';
        const modal = document.createElement('div');
        modal.id = 'ceModalConflitos';
        modal.className = 'modal is-open';
        modal.setAttribute('role', 'dialog');
        modal.style.background = 'transparent';
        modal.innerHTML = `
            <div class="modal-content" style="max-width:600px">
                <div class="modal-header">
                    <span class="material-symbols-outlined">rule</span>
                    <h3>Resolver conflitos de restauração</h3>
                    <button class="modal-close" type="button" id="ceCfClose"><span class="material-symbols-outlined">close</span></button>
                </div>
                <div class="modal-body" style="max-height:62vh;overflow-y:auto">
                    <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 .75rem">
                        O snapshot tem <strong>${totalRows}</strong> registro(s), mas <strong>${conflicts.length}</strong> grupo(s) têm o mesmo protocolo/contrato — só um de cada pode ser mantido (chave única). Escolha qual manter em cada caso.
                    </p>
                    ${conflicts.map(cardRow).join('')}
                </div>
                <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
                    <button type="button" class="btn-secondary" id="ceCfCancelar" style="font-size:.875rem;padding:.45rem 1rem">Cancelar</button>
                    <button type="button" class="btn-add-type" id="ceCfConfirmar" style="min-width:180px;justify-content:center">
                        <span class="material-symbols-outlined">check</span> Confirmar restauração
                    </button>
                </div>
            </div>`;
        document.body.appendChild(backdrop);
        document.body.appendChild(modal);

        modal.querySelector('#ceCfClose').addEventListener('click', fecharModalConflitos);
        modal.querySelector('#ceCfCancelar').addEventListener('click', fecharModalConflitos);
        modal.querySelector('#ceCfConfirmar').addEventListener('click', async () => {
            // Para cada conflito: mantém o id escolhido; exclui os demais do grupo.
            const excluir = [];
            conflicts.forEach((c, idx) => {
                const escolhido = Number(modal.querySelector(`input[name="cf_${idx}"]:checked`)?.value);
                c.rows.forEach(r => { if (Number(r.id) !== escolhido) excluir.push(Number(r.id)); });
            });
            const btn = modal.querySelector('#ceCfConfirmar');
            btn.disabled = true;
            btn.innerHTML = '<span class="material-symbols-outlined ce-spin">progress_activity</span> Restaurando…';
            await commitRestauracao(token, excluir);
        });
    }

    function fecharModalDuplicatasPlanilha() {
        document.getElementById('ceModalDupPlan')?.remove();
        document.getElementById('ceModalDupPlanBackdrop')?.remove();
    }

    // Duplicatas de protocolo+contrato DENTRO da própria planilha. Usuário
    // escolhe, por grupo, qual linha manter; onResolver(excluirLinhas) recebe
    // os números de linha (Excel) a descartar.
    function abrirModalDuplicatasPlanilha(duplicatas, onResolver) {
        fecharModalDuplicatasPlanilha();
        const fmt = v => v == null || v === '' ? '—' : esc(String(v));
        const cardGrupo = (grupo, idx) => {
            const opcoes = grupo.linhas.map((l, i) => `
                <label style="display:flex;gap:.5rem;align-items:flex-start;padding:.5rem .6rem;border:1px solid #e5e7eb;border-radius:8px;cursor:pointer;margin-top:.4rem">
                    <input type="radio" name="dp_${idx}" value="${l.linha}" ${i === 0 ? 'checked' : ''} style="margin-top:2px">
                    <div style="font-size:.8rem;line-height:1.35;min-width:0">
                        <div style="font-weight:600">Linha ${l.linha} — ${fmt(l.nome_titular)}</div>
                        <div style="color:#64748b">Meio: ${fmt(l.meio_envio)} · WhatsApp: ${fmt(l.whatsapp)}</div>
                        <div style="color:#64748b">E-mail: ${fmt(l.email)}</div>
                    </div>
                </label>`).join('');
            return `
                <div class="dp-item" data-dp="${idx}" style="border:1px solid #fde68a;background:#fffbeb;border-radius:10px;padding:.75rem;margin-bottom:.75rem">
                    <div style="font-size:.82rem;font-weight:700;color:#92400e">Protocolo ${fmt(grupo.protocolo)} · Contrato ${fmt(grupo.numero_contrato)}</div>
                    <div style="font-size:.75rem;color:#b45309;margin-bottom:.2rem">${grupo.linhas.length} linhas com essa mesma chave — escolha qual manter:</div>
                    ${opcoes}
                </div>`;
        };

        const backdrop = document.createElement('div');
        backdrop.id = 'ceModalDupPlanBackdrop';
        backdrop.className = 'modal-backdrop is-open';
        const modal = document.createElement('div');
        modal.id = 'ceModalDupPlan';
        modal.className = 'modal is-open';
        modal.setAttribute('role', 'dialog');
        modal.style.background = 'transparent';
        modal.innerHTML = `
            <div class="modal-card" style="width:100%;max-width:600px;padding:0;overflow:hidden">
                <div class="modal-header" style="background:var(--custom-gradient)">
                    <div class="modal-title" style="color:#fff">
                        <span class="material-symbols-outlined">rule</span>
                        <h3>Resolver duplicatas da planilha</h3>
                    </div>
                    <button class="modal-close" type="button" id="ceDpClose"><span class="material-symbols-outlined">close</span></button>
                </div>
                <div class="modal-body" style="padding:1.25rem;max-height:62vh;overflow-y:auto">
                    <p style="font-size:.85rem;color:var(--text-muted,#6b7280);margin:0 0 .75rem">
                        <strong>${duplicatas.length}</strong> grupo(s) de linhas com o mesmo protocolo/contrato — a tabela não aceita repetir essa combinação. Escolha qual linha manter em cada caso; as demais serão ignoradas nesta importação.
                    </p>
                    ${duplicatas.map(cardGrupo).join('')}
                </div>
                <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e5e7eb;background:#fff">
                    <button type="button" class="btn-secondary" id="ceDpCancelar" style="font-size:.875rem;padding:.45rem 1rem">Cancelar</button>
                    <button type="button" class="btn-add-type" id="ceDpConfirmar" style="font-size:.875rem;padding:.45rem 1rem;justify-content:center">
                        <span class="material-symbols-outlined" style="font-size:18px">check</span> Usar esta escolha
                    </button>
                </div>
            </div>`;
        document.body.appendChild(backdrop);
        document.body.appendChild(modal);

        modal.querySelector('#ceDpClose').addEventListener('click', fecharModalDuplicatasPlanilha);
        modal.querySelector('#ceDpCancelar').addEventListener('click', fecharModalDuplicatasPlanilha);
        modal.querySelector('#ceDpConfirmar').addEventListener('click', () => {
            const excluir = [];
            duplicatas.forEach((grupo, idx) => {
                const escolhida = Number(modal.querySelector(`input[name="dp_${idx}"]:checked`)?.value);
                grupo.linhas.forEach(l => { if (Number(l.linha) !== escolhida) excluir.push(Number(l.linha)); });
            });
            fecharModalDuplicatasPlanilha();
            onResolver(excluir);
        });
    }

    function abrirModalRestaurar() {
        carregarListaBackups();
        const input = $('ceRestaurarArquivo');
        const btn = $('ceBtnRestaurarUpload');
        if (input) input.value = '';
        if (btn) btn.disabled = true;
        openModal('ceModalRestaurar', 'ceModalRestaurarBackdrop');
    }

    /* ---------------------------------------------------------------
       Import planilha
    --------------------------------------------------------------- */
    // Mostra detalhes de erro de importação (lista de strings ou de objetos
    // {linha, campo, motivo, valor}) num modal, em vez de só um toast genérico.
    // extras = { avisoColunas, preview } — ajudam a explicar erros causados por
    // colunas fora de ordem, mostrando exatamente o que o sistema leu.
    function abrirModalImportErros(titulo, mensagem, items, extras) {
        extras = extras || {};
        $('ceImportErrosTitle').textContent = titulo;
        $('ceImportErrosMsg').textContent = mensagem || '';

        let html = '';

        if (extras.cabecalho && extras.cabecalho.length) {
            html += `<p style="font-size:.82rem;font-weight:600;margin:0 0 .4rem">Cabeçalho (linha 1) da sua planilha:</p>
                <div style="overflow-x:auto;margin-bottom:1rem">
                <table class="ce-table" style="width:100%;font-size:.78rem;white-space:nowrap">
                    <thead><tr>${extras.cabecalho.map(h => `<th style="text-align:center">${esc(h.coluna)}</th>`).join('')}</tr></thead>
                    <tbody><tr>${extras.cabecalho.map(h => `<td>${esc(h.texto || '—')}</td>`).join('')}</tr></tbody>
                </table>
                </div>`;
        }

        if (extras.avisoColunas) {
            html += `<div style="display:flex;gap:.5rem;align-items:flex-start;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:.7rem .85rem;margin-bottom:1rem;font-size:.82rem;color:#991b1b">
                <span class="material-symbols-outlined" style="font-size:18px;flex-shrink:0">warning</span>
                <span>${esc(extras.avisoColunas)}</span>
            </div>`;
        }

        if (extras.preview && extras.preview.length) {
            const cols = Object.keys(extras.preview[0]).filter(k => k !== 'linha');
            html += `<p style="font-size:.82rem;font-weight:600;margin:0 0 .4rem">Como o sistema leu suas primeiras linhas:</p>
                <div style="overflow-x:auto;margin-bottom:1rem">
                <table class="ce-table" style="width:100%;font-size:.76rem;white-space:nowrap">
                    <thead><tr><th style="text-align:center">Linha</th>${cols.map(c => `<th>${esc(c)}</th>`).join('')}</tr></thead>
                    <tbody>${extras.preview.map(row => `<tr>
                        <td style="text-align:center">${esc(row.linha)}</td>
                        ${cols.map(c => `<td><small>${esc(row[c] || '—')}</small></td>`).join('')}
                    </tr>`).join('')}</tbody>
                </table>
                </div>`;
        }

        if (!items || !items.length) {
            html += '';
        } else if (typeof items[0] === 'string') {
            html += `<ul style="margin:0;padding:0 0 0 1.25rem;line-height:1.9;font-size:.85rem">${items.map(s => `<li>${esc(s)}</li>`).join('')}</ul>`;
        } else {
            html += `<p style="font-size:.82rem;font-weight:600;margin:0 0 .4rem">Detalhe dos campos fora do padrão:</p>
                <table class="ce-table ce-table--compact" style="width:100%;font-size:.82rem">
                <thead><tr><th style="width:60px;text-align:center">Linha</th><th>Campo</th><th>Motivo</th><th>Valor recebido</th></tr></thead>
                <tbody>${items.map(it => `<tr>
                    <td style="text-align:center">${esc(it.linha)}</td>
                    <td>${esc(it.campo)}</td>
                    <td>${esc(it.motivo)}</td>
                    <td><small>${esc(it.valor ?? '')}</small></td>
                </tr>`).join('')}</tbody>
            </table>`;
        }

        $('ceImportErrosBody').innerHTML = html;
        openModal('ceModalImportErros');
    }

    // Alterna os 3 estados do modal de fluxo: 'analisando' | 'check' | 'gravando'
    function setImpFlowEstado(estado) {
        $('ceImpFlowAnalisando').style.display = estado === 'analisando' ? 'flex' : 'none';
        $('ceImpFlowCheck').style.display      = estado === 'check'      ? 'block' : 'none';
        $('ceImpFlowGravando').style.display   = estado === 'gravando'   ? 'flex' : 'none';
        $('ceImpFlowFooter').style.display     = estado === 'check'      ? 'flex' : 'none';
    }

    // Etapa 1: envia a planilha para validar_planilha.php (somente leitura).
    // Se validar, mostra o resumo e aguarda confirmação antes de gravar.
    async function iniciarFluxoImportacao(file) {
        setImpFlowEstado('analisando');
        openModal('ceModalImportFlow');

        const fd = new FormData();
        fd.append('planilha', file);
        fd.append('csrf_token', window.CSRF_TOKEN);

        let d;
        try {
            const r = await fetch('includes/api/contratos/validar_planilha.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const text = await r.text();
            try { d = JSON.parse(text); }
            catch (_) { throw new Error('O servidor retornou uma resposta inesperada (não-JSON). Detalhe: ' + text.substring(0, 300)); }
        } catch (e) {
            closeModal('ceModalImportFlow');
            showToast('Erro ao analisar planilha: ' + e.message, 'error');
            $('cePlanilhaInput').value = '';
            return;
        }

        if (!d.success) {
            closeModal('ceModalImportFlow');
            showToast(d.message, 'error');
            if (d.errors && d.errors.length) {
                const extra = d.total_errors > d.errors.length
                    ? ` (mostrando ${d.errors.length} de ${d.total_errors})` : '';
                abrirModalImportErros('Erros na planilha' + extra, d.message, d.errors,
                    { avisoColunas: d.aviso_colunas, preview: d.preview, cabecalho: d.cabecalho });
            }
            $('cePlanilhaInput').value = '';
            return;
        }

        // Validado — mostra resumo e aguarda o usuário confirmar
        const r = d.resumo || {};
        $('ceImpFlowTotalLinhas').textContent  = r.total_linhas ?? 0;
        $('ceImpFlowNovos').textContent        = r.novos_contratos ?? 0;
        $('ceImpFlowAtualizacoes').textContent = r.atualizacoes ?? 0;
        $('ceImpFlowTotalAtual').textContent   = r.total_atual_base ?? 0;

        const avisosEl = $('ceImpFlowAvisos');
        const avisosHtml = (d.avisos && d.avisos.length) ? d.avisos.map(a => esc(a)).join('<br>') : '';
        if (avisosHtml) {
            avisosEl.innerHTML = avisosHtml;
            avisosEl.style.display = 'block';
        } else {
            avisosEl.style.display = 'none';
        }

        setImpFlowEstado('check');

        // Confirmar/Cancelar — rebind a cada chamada para capturar o `file` atual
        const btnConfirmar = $('ceImpFlowConfirmar');
        const btnCancelar  = $('ceImpFlowCancelar');
        const novoConfirmar = btnConfirmar.cloneNode(true);
        const novoCancelar  = btnCancelar.cloneNode(true);
        btnConfirmar.replaceWith(novoConfirmar);
        btnCancelar.replaceWith(novoCancelar);

        // Duplicatas de protocolo+contrato dentro da própria planilha — precisa
        // resolver (escolher qual linha manter) antes de poder confirmar.
        let excluirLinhas = [];
        const duplicatas = d.duplicatas || [];
        if (duplicatas.length) {
            novoConfirmar.disabled = true;
            novoConfirmar.title = 'Resolva as linhas duplicadas antes de confirmar.';
            const dupBox = document.createElement('div');
            dupBox.style.cssText = 'font-size:.8rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.6rem .75rem;margin-bottom:.75rem;display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap';
            dupBox.innerHTML = `
                <span><span class="material-symbols-outlined" style="font-size:15px;vertical-align:-3px">warning</span>
                ${duplicatas.length} grupo(s) de linhas duplicadas (mesmo protocolo+contrato) na planilha.</span>
                <button type="button" class="btn-secondary btn-sm" id="ceImpFlowResolverDup" style="font-size:.8rem;padding:.35rem .75rem">Resolver duplicatas</button>`;
            avisosEl.parentNode.insertBefore(dupBox, avisosEl);

            dupBox.querySelector('#ceImpFlowResolverDup').addEventListener('click', () => {
                abrirModalDuplicatasPlanilha(duplicatas, (excluir) => {
                    excluirLinhas = excluir;
                    novoConfirmar.disabled = false;
                    novoConfirmar.title = '';
                    dupBox.style.background = '#f0fdf4';
                    dupBox.style.borderColor = '#bbf7d0';
                    dupBox.style.color = '#166534';
                    dupBox.querySelector('span').innerHTML =
                        `<span class="material-symbols-outlined" style="font-size:15px;vertical-align:-3px">check_circle</span> Duplicatas resolvidas (${excluir.length} linha(s) serão ignoradas).`;
                    dupBox.querySelector('#ceImpFlowResolverDup').textContent = 'Revisar escolha';
                });
            });
        }

        novoCancelar.addEventListener('click', () => {
            closeModal('ceModalImportFlow');
            $('cePlanilhaInput').value = '';
        });
        novoConfirmar.addEventListener('click', async () => {
            setImpFlowEstado('gravando');
            try {
                await importarPlanilha(file, excluirLinhas);
            } finally {
                closeModal('ceModalImportFlow');
            }
        });
    }

    async function importarPlanilha(file, excluirLinhas) {
        $('ceProgress').style.display = 'flex';
        $('ceProgressMsg').textContent = 'Enviando planilha…';
        const fd = new FormData();
        fd.append('planilha', file);
        fd.append('csrf_token', window.CSRF_TOKEN);
        if (excluirLinhas && excluirLinhas.length) {
            fd.append('excluir_linhas', JSON.stringify(excluirLinhas));
        }
        try {
            const r = await fetch('includes/api/contratos/importar_planilha.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const text = await r.text();
            let d;
            try { d = JSON.parse(text); }
            catch (_) { throw new Error('O servidor retornou uma resposta inesperada (não-JSON). Detalhe: ' + text.substring(0, 300)); }

            if (d.success) {
                showToast(d.message, 'success');
                state.page = 1;
                state.selectedIds.clear();
                state.anexosList = [];
                loadContratos();
            } else if (d.duplicatas && d.duplicatas.length) {
                // Rede de segurança: servidor revalidou e ainda achou duplicata
                // (resolução incompleta ou planilha mudou) — pede pra resolver de novo.
                showToast(d.message, 'error');
                abrirModalDuplicatasPlanilha(d.duplicatas, (excluir) => {
                    importarPlanilha(file, excluir);
                });
            } else {
                showToast(d.message, 'error');
                if (d.errors && d.errors.length) {
                    const extra = d.total_errors > d.errors.length
                        ? ` (mostrando ${d.errors.length} de ${d.total_errors})` : '';
                    abrirModalImportErros('Erros na planilha' + extra, d.message, d.errors,
                        { avisoColunas: d.aviso_colunas, preview: d.preview, cabecalho: d.cabecalho });
                }
            }
        } catch (e) {
            showToast('Erro ao importar planilha: ' + e.message, 'error');
        }
        finally {
            $('ceProgress').style.display = 'none';
            $('cePlanilhaInput').value = '';
        }
    }

    /* ---------------------------------------------------------------
       Init & bindings
    --------------------------------------------------------------- */
    function bindEvents() {
        // Busca
        let searchTimer;
        $('ceBusca').addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => { state.busca = $('ceBusca').value.trim(); state.page = 1; loadContratos(); }, 350);
        });
        $('ceFiltroStatus').addEventListener('change', () => { state.status = $('ceFiltroStatus').value; state.page = 1; atualizarContadorFiltros(); loadContratos(); });
        $('ceFiltroTipoProtocolo').addEventListener('change', () => { state.tipoProtocolo = $('ceFiltroTipoProtocolo').value; state.page = 1; atualizarContadorFiltros(); loadContratos(); });
        $('ceFiltroBoleto').addEventListener('change', () => { state.temBoleto = $('ceFiltroBoleto').value; state.page = 1; atualizarContadorFiltros(); loadContratos(); });

        renderFiltrosAvancados();
        $('ceBtnAddCriterio')?.addEventListener('click', () => {
            state.filtrosAvancados.push({ campo: '', condicao: 'comeca_com', valor: '' });
            renderFiltrosAvancados();
        });
        $('ceBtnAplicarFiltroAvancado')?.addEventListener('click', aplicarFiltroAvancado);
        $('ceFiltroCanal').addEventListener('change', () => { state.canal = $('ceFiltroCanal').value; state.page = 1; atualizarContadorFiltros(); loadContratos(); });
        $('ceFiltroRetencao').addEventListener('change', () => { state.retencao = $('ceFiltroRetencao').value; state.page = 1; atualizarContadorFiltros(); loadContratos(); });

        // ── Menus agrupadores (Filtros / Importar / Ferramentas) ──
        setupDropdown('ceBtnFiltrosMenu', 'ceFiltrosMenu', 'ceFiltrosWrap', false);
        setupDropdown('ceBtnImportarMenu', 'ceImportarMenu', 'ceImportarWrap', true);
        setupDropdown('ceBtnFerramentasMenu', 'ceFerramentasMenu', 'ceFerramentasWrap', true);
        $('ceBtnLimparFiltros')?.addEventListener('click', limparFiltros);

        // Paginação (rodapé) — primeira/última + salto (espelha o topo)
        $('ceFirstPage')?.addEventListener('click', () => irParaPagina(1));
        $('cePrevPage')?.addEventListener('click',  () => irParaPagina(state.page - 1));
        $('ceNextPage')?.addEventListener('click',  () => irParaPagina(state.page + 1));
        $('ceLastPage')?.addEventListener('click',  () => irParaPagina(state.pages));
        $('cePageInput')?.addEventListener('change', (e) => irParaPagina(e.target.value));
        $('cePageInput')?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); irParaPagina(e.target.value); } });

        // Paginação (cabeçalho da grid, topo-direita) — primeira/última + salto
        $('ceFirstPageTop')?.addEventListener('click', () => irParaPagina(1));
        $('cePrevPageTop')?.addEventListener('click',  () => irParaPagina(state.page - 1));
        $('ceNextPageTop')?.addEventListener('click',  () => irParaPagina(state.page + 1));
        $('ceLastPageTop')?.addEventListener('click',  () => irParaPagina(state.pages));
        $('cePageInputTop')?.addEventListener('change', (e) => irParaPagina(e.target.value));
        $('cePageInputTop')?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); irParaPagina(e.target.value); } });

        // Column picker
        $('ceBtnColunas').addEventListener('click', (e) => { e.stopPropagation(); toggleColPicker(); });
        document.addEventListener('click', (e) => {
            if (state.colPickerOpen && !$('ceColPickerWrap').contains(e.target)) {
                state.colPickerOpen = false;
                $('ceColPicker').style.display = 'none';
            }
        });

        // Modal envio
        [$('ceModalEnvioClose'), $('ceModalEnvioCancelar'), $('ceModalEnvioBackdrop')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalEnvio','ceModalEnvioBackdrop')));
        $('btnCeEnviarSelecionados').addEventListener('click', abrirModalEnvio);
        $('ceBtnSalvarLoteConfig')?.addEventListener('click', salvarLoteConfig);
        $('ceBtnConfirmarEnvio').addEventListener('click', confirmarEnvio);
        $('ceSelectTemplate').addEventListener('change', function () {
            const opt  = this.options[this.selectedIndex];
            const prev = $('ceTemplatePreview');
            if (!this.value) { prev.style.display = 'none'; return; }
            $('cePrevAssunto').textContent = opt.dataset.assunto || '—';
            $('cePrevArquivo').textContent = opt.dataset.arquivo ? opt.dataset.arquivo.split('/').pop() : 'Sem anexo';
            prev.style.display = '';
        });

        // Novo contrato manual
        $('btnCeNovoContrato').addEventListener('click', () => openEditModal(0));

        // Modal anexar PDF (por contrato, exige CPF)
        [$('ceModalAnexarClose'), $('ceModalAnexarCancelar'), $('ceModalAnexarBackdrop')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalAnexar', 'ceModalAnexarBackdrop')));
        $('ceAnexarFileInput').addEventListener('change', function () {
            if (this.files && this.files[0]) uploadAnexarPdf(this.files[0]);
        });
        $('ceAnexarValidade').addEventListener('change', () => {
            $('ceBtnAnexarConfirmar').disabled = !_anexarArquivoPdf || !$('ceAnexarValidade').value;
        });
        $('ceBtnAnexarConfirmar').addEventListener('click', confirmarAnexarPdf);

        // Modal editar — todos os campos
        [$('ceModalEditClose'), $('ceModalEditCancelar'), $('ceModalEditBackdrop')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalEdit','ceModalEditBackdrop')));
        $('ceBtnSalvarEdit').addEventListener('click', salvarEdit);
        $('ceEditArquivoPdf').addEventListener('change', onEditPdfChange);
        $('ceEditLinkExp').addEventListener('change', onEditPdfChange);
        $('ceEditPdfUpload').addEventListener('change', function () {
            if (this.files && this.files[0]) uploadEditPdf(this.files[0]);
        });
        $('ceBtnCopiarEditLink').addEventListener('click', () => {
            const url = $('ceEditLinkUrl').value;
            if (url) navigator.clipboard.writeText(url).then(() => showToast('Link copiado! Envie via WhatsApp.', 'success'));
        });

        // Modal template
        $('btnCeNovoTemplate').addEventListener('click', () => openTplModal(0));
        [$('ceModalTplClose'), $('ceModalTplCancelar'), $('ceModalTplBackdrop')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalTpl','ceModalTplBackdrop')));
        $('ceBtnSalvarTemplate').addEventListener('click',  salvarTemplate);
        $('ceBtnRefreshAnexos').addEventListener('click',   () => { state.anexosList = []; carregarAnexos(); });
        $('ceBtnRemoverPdf').addEventListener('click',      () => setPdfVinculado(''));
        $('ceBtnCopiarLink').addEventListener('click', () => {
            const url = $('ceLinkPdfUrl').value;
            if (url) navigator.clipboard.writeText(url).then(() => showToast('Link copiado!', 'success'));
        });

        $('ceTplArquivoUpload').addEventListener('change', function () {
            if (this.files && this.files[0]) uploadAnexo(this.files[0]);
        });
        $('ceTplArquivo').addEventListener('change', function () { setPdfVinculado(this.value); });

        [$('ceTplAnexoModoFixo'), $('ceTplAnexoModoContrato')].forEach(r =>
            r.addEventListener('change', () => setAnexoModo($('ceTplAnexoModoContrato').checked ? 'contrato' : 'fixo')));
        [$('ceTplLinkModoFixo'), $('ceTplLinkModoContrato')].forEach(r =>
            r.addEventListener('change', () => setLinkModo($('ceTplLinkModoContrato').checked ? 'contrato' : 'fixo')));

        document.querySelectorAll('.ce-var-tag').forEach(tag => {
            tag.addEventListener('click', () => {
                const textarea = $('ceTplCorpo');
                const inicio = textarea.selectionStart ?? textarea.value.length;
                const fim = textarea.selectionEnd ?? textarea.value.length;
                const variavel = tag.dataset.var;
                textarea.value = textarea.value.slice(0, inicio) + variavel + textarea.value.slice(fim);
                textarea.focus();
                textarea.selectionStart = textarea.selectionEnd = inicio + variavel.length;
            });
        });

        // Padronizar campos
        $('btnCePadronizar').addEventListener('click', abrirModalPadronizar);
        [$('ceModalPadronizarClose'), $('ceModalPadronizarCancelar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalPadronizar')));
        $('ceBtnAplicarPadronizar').addEventListener('click', aplicarPadronizar);

        // Seleção avançada
        $('ceBtnSelecao').addEventListener('click', abrirModalSelecao);
        [$('ceModalSelecaoClose'), $('ceModalSelecaoCancelar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalSelecao')));
        // Fechar ao clicar fora do card (no overlay) e com ESC
        $('ceModalSelecao').addEventListener('click', (e) => {
            if (e.target === $('ceModalSelecao')) closeModal('ceModalSelecao');
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && $('ceModalSelecao').classList.contains('is-open')) closeModal('ceModalSelecao');
        });
        $('ceSelCriterio').addEventListener('change', syncSelBlocks);
        $('ceSelTxtCond').addEventListener('change', syncSelBlocks);
        $('ceSelBtnMarcar').addEventListener('click',   () => aplicarSelecao('marcar'));
        $('ceSelBtnDesmarcar').addEventListener('click', () => aplicarSelecao('desmarcar'));
        $('ceBtnVerSelecionados').addEventListener('click', toggleVerSelecionados);

        // Modal "como funciona" — botão fica dentro do <summary> do accordion,
        // por isso precisa impedir o toggle nativo do <details> ao clicar.
        $('ceBtnAjudaContratos')?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            openModal('ceModalAjudaContratos');
        });
        [$('ceModalAjudaContratosClose'), $('ceModalAjudaContratosFechar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalAjudaContratos')));
        $('ceModalAjudaContratos')?.addEventListener('click', (e) => {
            if (e.target === $('ceModalAjudaContratos')) closeModal('ceModalAjudaContratos');
        });

        // Modal "planilha padrão"
        $('ceBtnVerPadrao').addEventListener('click', () => openModal('ceModalPadrao'));
        [$('ceModalPadraoClose'), $('ceModalPadraoFechar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalPadrao')));
        $('ceModalPadrao').addEventListener('click', (e) => {
            if (e.target === $('ceModalPadrao')) closeModal('ceModalPadrao');
        });

        // Modal "planilha padrão" — Importar CPFs
        $('ceBtnVerPadraoCpf').addEventListener('click', () => openModal('ceModalPadraoCpf'));
        [$('ceModalPadraoCpfClose'), $('ceModalPadraoCpfFechar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalPadraoCpf')));
        $('ceModalPadraoCpf').addEventListener('click', (e) => {
            if (e.target === $('ceModalPadraoCpf')) closeModal('ceModalPadraoCpf');
        });

        // Modal erros detalhados de importação
        [$('ceModalImportErrosClose'), $('ceModalImportErrosFechar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalImportErros')));
        $('ceModalImportErros').addEventListener('click', (e) => {
            if (e.target === $('ceModalImportErros')) closeModal('ceModalImportErros');
        });

        // Menu de retenção por canal (marcados)
        $('ceBtnReterMenu')?.addEventListener('click', (e) => {
            e.stopPropagation();
            const m = $('ceReterMenu');
            if (m) m.style.display = m.style.display === 'none' ? 'block' : 'none';
        });
        document.querySelectorAll('#ceReterMenu [data-reter]').forEach(b =>
            b.addEventListener('click', () => reterSelecionados(b.dataset.reter, b.dataset.acao)));
        document.addEventListener('click', (e) => {
            const menu = $('ceReterMenu');
            if (menu && menu.style.display === 'block' && !e.target.closest('#ceReterMenu') && e.target.id !== 'ceBtnReterMenu') {
                menu.style.display = 'none';
            }
        });

        // Desvincular PDFs
        $('btnCeDesvinularTodos').addEventListener('click', desvinularTodos);

        // Snapshot (salvar/carregar backup da tabela)
        setupDropdown('ceBtnSnapshot', 'ceSnapshotMenu', 'ceSnapshotWrap', true);
        $('btnCeSnapshotSalvar').addEventListener('click', fazerBackupTabela);
        $('btnCeSnapshotCarregar').addEventListener('click', () => { abrirModalRestaurar(); $('ceSnapshotMenu').style.display = 'none'; });
        // Fecha só pelo X ou Cancelar — clicar fora NÃO fecha (evita perder a
        // seleção/lista ao interagir com o seletor de arquivo).
        [$('ceModalRestaurarClose'), $('ceModalRestaurarCancelar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalRestaurar', 'ceModalRestaurarBackdrop')));
        $('ceRestaurarArquivo')?.addEventListener('change', function () {
            const btn = $('ceBtnRestaurarUpload');
            const file = this.files && this.files[0];
            if (btn) btn.disabled = !file;
            const nome = $('ceRestaurarArquivoNome');
            if (nome) nome.textContent = file ? file.name : 'Nenhum arquivo selecionado';
        });
        $('ceBtnRestaurarUpload')?.addEventListener('click', () => {
            const input = $('ceRestaurarArquivo');
            const file = input && input.files ? input.files[0] : null;
            if (file) restaurarBackupUpload(file);
        });

        // Vincular PDFs automático
        $('btnCeVincularPdf').addEventListener('click', abrirModalVincular);
        $('ceBtnVincularIniciar').addEventListener('click', executarVincularPdfAuto);
        $('btnCeImportarCpf').addEventListener('click', abrirModalCpf);
        $('ceModalCpfUploadClose').addEventListener('click',   () => closeModal('ceModalCpfUpload'));
        $('ceModalCpfUploadCancelar').addEventListener('click', () => closeModal('ceModalCpfUpload'));
        $('ceModalCpfResultClose').addEventListener('click',   () => closeModal('ceModalCpfResult'));
        $('ceModalCpfResultFechar').addEventListener('click',  () => closeModal('ceModalCpfResult'));
        $('ceCpfFileInput').addEventListener('change', e => {
            const f = e.target.files[0];
            $('ceCpfFileName').textContent = f ? f.name : 'Nenhum arquivo selecionado';
            $('ceBtnEnviarCpf').disabled = !f;
        });
        $('ceBtnEnviarCpf').addEventListener('click', importarCpf);
        [$('ceModalVincularClose'), $('ceModalVincularFechar')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('ceModalVincular')));
        if ($('ceBtnVincularRelatorio'))
            $('ceBtnVincularRelatorio').addEventListener('click', baixarRelatorioVincular);
        if ($('ceBtnLimparNaoEncontrados'))
            $('ceBtnLimparNaoEncontrados').addEventListener('click', limparNaoEncontrados);

        // Importar Boletos (pasta local)
        $('btnCeImportarBoletos')?.addEventListener('click', abrirModalImportarBoletos);
        $('ceModalImportarBoletosClose')?.addEventListener('click', () => closeModal('ceModalImportarBoletos', 'ceModalImportarBoletosBackdrop'));
        $('ceImpBoletosFechar')?.addEventListener('click', () => closeModal('ceModalImportarBoletos', 'ceModalImportarBoletosBackdrop'));
        $('ceImpBoletosInput')?.addEventListener('change', function () {
            ibArquivosSelecionados = Array.from(this.files || []).filter(f => f.name.toLowerCase().endsWith('.pdf'));
            $('ceImpBoletosPastaNome').textContent = this.files.length
                ? `${this.files.length} arquivo(s) na pasta, ${ibArquivosSelecionados.length} .pdf`
                : 'Nenhuma pasta selecionada';
            atualizarBotaoAnalisarBoletos();
        });
        $('ceImpBoletosValidade')?.addEventListener('input', atualizarBotaoAnalisarBoletos);
        $('ceBtnImpBoletosAnalisar')?.addEventListener('click', analisarPastaBoletos);
        $('ceBtnImpBoletosConfirmar')?.addEventListener('click', confirmarImportarBoletos);

        // Export
        $('ceBtnExportar').addEventListener('click', (e) => { e.stopPropagation(); toggleExportMenu(); });
        $('ceBtnExportCsv').addEventListener('click',   () => exportarContratos('csv'));
        $('ceBtnExportJson').addEventListener('click',  () => exportarContratos('json'));
        $('ceBtnExportLinks').addEventListener('click', () => exportarContratos('links'));
        $('ceBtnExportSemCpf')?.addEventListener('click',          () => exportarPendencia('sem_cpf'));
        $('ceBtnExportSemBoleto')?.addEventListener('click',       () => exportarPendencia('sem_boleto'));
        $('ceBtnExportVinculoQuebrado')?.addEventListener('click', () => exportarPendencia('vinculo_quebrado'));
        $('ceBtnValidarVinculos')?.addEventListener('click', validarVinculos);
        $('ceModalValidarClose')?.addEventListener('click',  () => closeModal('ceModalValidar', 'ceModalValidarBackdrop'));
        $('ceModalValidarFechar')?.addEventListener('click', () => closeModal('ceModalValidar', 'ceModalValidarBackdrop'));
        document.addEventListener('click', (e) => {
            if (exportMenuOpen && !$('ceExportWrap').contains(e.target)) {
                exportMenuOpen = false;
                $('ceExportMenu').style.display = 'none';
            }
        });

        // Import
        $('cePlanilhaInput').addEventListener('change', function () {
            if (this.files && this.files[0]) iniciarFluxoImportacao(this.files[0]);
        });
    }

    function onPanelVisible() {
        if (!state.templatesCached) loadTemplates();
        loadContratos();
    }

    function init() {
        // Data mínima do date picker = hoje
        const todayISO = new Date().toISOString().slice(0, 10);
        $('ceEditLinkExp').min = todayISO;

        buildColPicker();
        popularCamposSelecao();
        bindEvents();

        // Carrega dados sempre que o painel ficar visível
        // (tab clicada pelo usuário OU restaurada via sessionStorage/hash pelo admin_automation.js)
        const painel = document.getElementById('automation-panel-envio-lote');
        if (painel) {
            // Dispara no clique direto da aba "Envio em Lote"
            document.querySelector('[data-automation-tab="envio-lote"]')
                ?.addEventListener('click', onPanelVisible);

            // Fallback: MutationObserver para restauração via sessionStorage no load inicial
            let _wasHidden = painel.hidden;
            new MutationObserver(() => {
                const nowHidden = painel.hidden;
                if (_wasHidden && !nowHidden) onPanelVisible();
                _wasHidden = nowHidden;
            }).observe(painel, { attributes: true, attributeFilter: ['hidden'] });

            // Checa se o painel já está visível (sessionStorage restaurou antes do init)
            if (!painel.hidden) onPanelVisible();
        }

        // Recarrega a grid também quando o accordion "Contratos Importados" for aberto
        // (garante que os registros apareçam mesmo se o carregamento inicial falhou).
        const accordionContratos = document.getElementById('accordionContratosGrid');
        if (accordionContratos) {
            accordionContratos.addEventListener('toggle', () => {
                if (accordionContratos.open) {
                    loadContratos();
                }
            });
        }
    }

    window.AdminContratosEnvio = { reload: loadContratos };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

// ── Indexador de PDFs ─────────────────────────────────────────────────────────
function _pdfEsc(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function pdfIdxGetDir() {
    const input = document.getElementById('pdfIdxDirInput');
    const val = (input?.value || '').trim().replace(/^\/+|\/+$/g, '') || 'contratos_anexos';
    return val;
}

window.pdfIndexarPdfs = async function () {
    const btn    = document.getElementById('pdfIdxBtn');
    const stats  = document.getElementById('pdfIdxStats');
    const falhas = document.getElementById('pdfIdxFalhas');
    const dlLink = document.getElementById('pdfIdxDownload');
    const diretorio = pdfIdxGetDir();

    localStorage.setItem('ce_pdfidx_dir', diretorio);

    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:17px;animation:spin 1s linear infinite">progress_activity</span> Indexando…';
    showToast(`Iniciando indexação em includes/docs/${diretorio}/ — pode levar alguns minutos conforme a quantidade de arquivos…`, 'info');

    const fd = new FormData();
    fd.append('csrf_token', window.CSRF_TOKEN || '');
    fd.append('diretorio', diretorio);

    try {
        const res  = await fetch('includes/api/contratos/extrair_pdf_info.php', { method: 'POST', body: fd });
        const data = await res.json();

        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:17px">manage_search</span> Indexar PDFs';

        if (!data.success) { showToast(data.message || 'Erro na indexação.', 'error'); return; }

        showToast(`${data.sucesso} PDF(s) indexado(s) com sucesso.`, 'success');
        dlLink.style.display = 'inline-flex';
        dlLink.href = 'includes/api/contratos/download_pdf_index.php?diretorio=' + encodeURIComponent(diretorio);

        // Stats
        const mkBadge = (val, label, color) =>
            `<span style="display:inline-flex;align-items:center;gap:5px;padding:.3rem .75rem;border-radius:20px;font-size:12px;font-weight:600;background:${color}15;color:${color}">
                <strong>${val}</strong> ${label}
             </span>`;
        stats.innerHTML =
            mkBadge(data.total,   'total',   '#64748b') +
            mkBadge(data.sucesso, 'lidos',   '#16a34a') +
            (data.falhas ? mkBadge(data.falhas, 'falhas', '#dc2626') : '') +
            (data.nao_reconhecidos ? mkBadge(data.nao_reconhecidos, 'modelo não reconhecido', '#d97706') : '');

        // Falhas + modelos não reconhecidos
        const avisos = [];
        if (data.falhas > 0 && data.arquivos_com_falha?.length) {
            avisos.push('<strong>Arquivos com falha (pdftotext):</strong><br>' + data.arquivos_com_falha.map(f => '• ' + f).join('<br>'));
        }
        if (data.nao_reconhecidos > 0 && data.exemplos_nao_reconhecidos?.length) {
            const extra = data.nao_reconhecidos > data.exemplos_nao_reconhecidos.length
                ? ` (mostrando ${data.exemplos_nao_reconhecidos.length} de ${data.nao_reconhecidos})` : '';
            avisos.push(`<strong>Modelo de boleto não reconhecido${extra}:</strong> campos essenciais (nome, vencimento, contrato ou CEP) não foram encontrados — layout diferente dos já tratados.<br>` +
                data.exemplos_nao_reconhecidos.map(f => '• ' + f).join('<br>'));
        }
        if (avisos.length) {
            falhas.style.display = 'block';
            falhas.innerHTML = avisos.join('<hr style="margin:.6rem 0;border:none;border-top:1px solid #fecaca">');
        } else {
            falhas.style.display = 'none';
        }

        // Recarrega a listagem completa a partir do index.json recém-gravado
        window.AdminPdfIndexer?.reload();

    } catch (e) {
        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:17px">manage_search</span> Indexar PDFs';
        showToast('Erro na requisição: ' + e.message, 'error');
    }
};

// Listagem persistida (lê o index.json salvo em disco, não depende de rodar "Indexar PDFs")
(function () {
    const statePdf = { page: 1, pages: 1, busca: '' };
    let pagerPdf = null;
    const $pi = id => document.getElementById(id);

    async function loadPdfIndexList() {
        const tbody = $pi('pdfIdxTbody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="8" class="ce-empty">Carregando…</td></tr>';
        try {
            const diretorio = pdfIdxGetDir();
            const params = new URLSearchParams({ page: statePdf.page, busca: statePdf.busca, diretorio });
            const resp = await fetch('includes/api/contratos/listar_pdf_index.php?' + params, { credentials: 'same-origin' });
            const data = await resp.json();
            if (!data.success) { tbody.innerHTML = `<tr><td colspan="8" class="ce-empty">${_pdfEsc(data.message || 'Erro ao carregar.')}</td></tr>`; return; }

            statePdf.pages = data.pages || 1;

            if ($pi('pdfIdxIndexadoEm')) {
                $pi('pdfIdxIndexadoEm').textContent = data.indexado_em ? `Última indexação: ${data.indexado_em}` : '';
            }
            if ($pi('pdfIdxTotal')) $pi('pdfIdxTotal').textContent = `${data.total} registro(s)`;
            if ($pi('pdfIdxDownload')) {
                $pi('pdfIdxDownload').style.display = data.total > 0 ? 'inline-flex' : 'none';
                $pi('pdfIdxDownload').href = 'includes/api/contratos/download_pdf_index.php?diretorio=' + encodeURIComponent(diretorio);
            }

            if (!data.registros.length) {
                tbody.innerHTML = `<tr><td colspan="8" class="ce-empty">${data.indexado_em ? 'Nenhum PDF indexado ainda corresponde à busca.' : 'Nenhum PDF indexado ainda. Coloque arquivos em <code>' + _pdfEsc(data.diretorio) + '</code> e clique em "Indexar PDFs".'}</td></tr>`;
            } else {
                tbody.innerHTML = '';
                data.registros.forEach(r => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = [
                        r.arquivo       || '—',
                        r.nome_titular  || '—',
                        r.contrato      || '—',
                        r.vencimento    || '—',
                        r.valor_total   || '—',
                        r.periodo_referencia || '—',
                        r.cep           || '—',
                    ].map(v => `<td>${_pdfEsc(v)}</td>`).join('');
                    const tdAcoes = document.createElement('td');
                    tdAcoes.style.textAlign = 'center';
                    const btnGerar = document.createElement('button');
                    btnGerar.className = 'ce-btn-edit';
                    btnGerar.title = 'Gerar boleto (PDF) com estes dados';
                    btnGerar.innerHTML = '<span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">picture_as_pdf</span>';
                    btnGerar.addEventListener('click', () => gerarBoletoIndexado(r, btnGerar));
                    tdAcoes.appendChild(btnGerar);
                    tr.appendChild(tdAcoes);
                    tbody.appendChild(tr);
                });
            }

            const pag = $pi('pdfIdxPagination');
            if (pag) {
                pag.style.display = statePdf.pages > 1 ? 'flex' : 'none';
                $pi('pdfIdxPagInfo').textContent = `Página ${statePdf.page} de ${statePdf.pages}`;
                $pi('pdfIdxPrevPage').disabled = statePdf.page <= 1;
                $pi('pdfIdxNextPage').disabled = statePdf.page >= statePdf.pages;
            }
            if (!pagerPdf) pagerPdf = window.criarPagerTopo('pdfIdxTable', (cmd) => {
                const p = window.resolverPagina(cmd, statePdf.page, statePdf.pages);
                if (p && p !== statePdf.page) { statePdf.page = p; loadPdfIndexList(); }
            });
            pagerPdf.update(statePdf.page, statePdf.pages, (typeof data.total === 'number' ? data.total : (data.rows ? data.rows.length : 0)));
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="8" class="ce-empty">Erro: ${_pdfEsc(e.message)}</td></tr>`;
        }
    }

    function bindPdfIndexEvents() {
        if (!$pi('pdfIdxTbody')) return;

        const dirInput = $pi('pdfIdxDirInput');
        if (dirInput) {
            const salvo = localStorage.getItem('ce_pdfidx_dir');
            if (salvo) dirInput.value = salvo;
            dirInput.addEventListener('change', () => {
                localStorage.setItem('ce_pdfidx_dir', pdfIdxGetDir());
                statePdf.page = 1;
                loadPdfIndexList();
            });
        }
        $pi('pdfIdxDirReset')?.addEventListener('click', () => {
            if (dirInput) dirInput.value = 'contratos_anexos';
            localStorage.setItem('ce_pdfidx_dir', 'contratos_anexos');
            statePdf.page = 1;
            loadPdfIndexList();
        });

        let timer;
        $pi('pdfIdxBusca')?.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { statePdf.busca = $pi('pdfIdxBusca').value.trim(); statePdf.page = 1; loadPdfIndexList(); }, 350);
        });
        $pi('pdfIdxPrevPage')?.addEventListener('click', () => { if (statePdf.page > 1) { statePdf.page--; loadPdfIndexList(); } });
        $pi('pdfIdxNextPage')?.addEventListener('click', () => { if (statePdf.page < statePdf.pages) { statePdf.page++; loadPdfIndexList(); } });

        const accordion = document.getElementById('accordionPdfIndexer');
        if (accordion) {
            let carregado = false;
            accordion.addEventListener('toggle', () => {
                if (accordion.open && !carregado) { carregado = true; loadPdfIndexList(); }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindPdfIndexEvents);
    } else {
        bindPdfIndexEvents();
    }

    window.AdminPdfIndexer = { reload: () => { statePdf.page = 1; loadPdfIndexList(); } };
})();

async function gerarBoletoIndexado(registro, btn) {
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">hourglass_top</span>';
    try {
        const resp = await fetch('includes/api/contratos/gerar_boleto_indexado.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, ...registro }),
        });
        if (!resp.ok) throw new Error(await resp.text());
        const blob = await resp.blob();
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href = url;
        a.download = 'DAE_' + (registro.contrato || 'boleto').replace(/[^A-Za-z0-9]+/g, '_') + '.pdf';
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    } catch (e) {
        showToast('Erro ao gerar boleto: ' + e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = original;
    }
}


// ── Gerar Boleto — arquivo Correios ─────────────────────────────────────────
(function () {
    function loadCrColVisibility() {
        try {
            const saved = JSON.parse(localStorage.getItem('cr_col_visibility') || '{}');
            const defaults = { arquivo: true, cidade: true, contrato: true, vencimento: true, total: true, modelo: true, email: true, validade_link: true, email_enviado: true, template_email: true };
            return { ...defaults, ...saved };
        } catch { return { arquivo: true, cidade: true, contrato: true, vencimento: true, total: true, modelo: true, email: true, validade_link: true, email_enviado: true, template_email: true }; }
    }
    function saveCrColVisibility() {
        localStorage.setItem('cr_col_visibility', JSON.stringify(stateCr.colVisibility));
    }
    function loadCrColOrder() {
        try {
            const saved = JSON.parse(localStorage.getItem('cr_col_order') || '[]');
            const keys = COLS.map(c => c.key);
            const valid = saved.filter(k => keys.includes(k));
            keys.forEach(k => { if (!valid.includes(k)) valid.push(k); });
            return valid;
        } catch { return COLS.map(c => c.key); }
    }
    function saveCrColOrder() {
        localStorage.setItem('cr_col_order', JSON.stringify(stateCr.colOrder));
    }

    const $cr = id => document.getElementById(id);

    const COLS = [
        { key: 'nome', label: 'Nome', render: r => _pdfEsc(r.nome) },
        { key: 'arquivo', label: 'Arquivo', render: r => `<small>${_pdfEsc(r.nome_arquivo || '')}</small>` },
        { key: 'cidade', label: 'Cidade/UF', render: r => `<small>${_pdfEsc(r.municipio)}/${_pdfEsc(r.uf)}</small>` },
        { key: 'contrato', label: 'Contrato', render: r => `<small>${_pdfEsc(r.numero_contrato)}</small>` },
        { key: 'vencimento', label: 'Vencimento', render: r => `<small>${_pdfEsc(r.vencimento)}</small>` },
        { key: 'total', label: 'Total', render: r => `<small>${_pdfEsc(r.total_a_pagar)}</small>` },
        { key: 'modelo', label: 'Modelo DAE', thStyle: 'text-align:center', render: r => `<div style="text-align:center"><small>${_pdfEsc(r.modelo || 'padrão')}</small></div>` },
        { key: 'template_email', label: 'Template E-mail', render: r => { const tpl = stateCr.templates.find(t => Number(t.id) === Number(r.template_email_id)); return `<small>${_pdfEsc(tpl ? tpl.nome : '—')}</small>`; } },
        { key: 'email', label: 'E-mail', render: r => `<small>${_pdfEsc(r.email || '')}</small>` },
        { key: 'validade_link', label: 'Validade', render: r => `<small>${_pdfEsc(r.validade_link ? r.validade_link.split('-').reverse().join('/') : '')}</small>` },
        { key: 'email_enviado', label: 'Envio', render: r => `<small>${r.email_enviado ? '<span style="color:#16a34a">enviado</span>' : '<span style="color:#9ca3af">—</span>'}</small>` },
    ];

    const stateCr = {
        page: 1,
        pages: 1,
        busca: '',
        arquivo: '',
        modelo: '',
        filtroModelo: '',
        filtroGerado: '',
        onlySelected: false,
        selectedLinhas: new Set(),
        colVisibility: loadCrColVisibility(),
        colOrder: loadCrColOrder(),
        arquivos: [],
        modeloPadrao: '',
        templates: [],
        rowsCache: [],
        colPickerOpen: false,
        stats: { total: 0, gerados: 0, pendentes: 0 },
    };

    function orderedColsCr() {
        return stateCr.colOrder.map(k => COLS.find(c => c.key === k)).filter(Boolean);
    }
    function visCols() {
        return orderedColsCr().filter(c => c.key === 'nome' || stateCr.colVisibility[c.key] !== false);
    }

    function renderHeader() {
        const thead = document.querySelector('#crTable thead');
        if (!thead) return;
        const cols = visCols();
        thead.innerHTML = `<tr>
            <th style="width:36px"><input type="checkbox" id="crCkAll" title="Selecionar todos"></th>
            ${cols.map(c => `<th${c.thStyle ? ' style="' + c.thStyle + '"' : ''}>${c.label}</th>`).join('')}
            <th style="width:90px;text-align:center">Ações</th>
        </tr>`;
        $cr('crCkAll')?.addEventListener('change', function () {
            const marcar = this.checked;
            document.querySelectorAll('.cr-ck-row').forEach(ck => {
                if (ck.disabled) return;
                ck.checked = marcar;
                const linha = Number(ck.dataset.linha);
                marcar ? stateCr.selectedLinhas.add(linha) : stateCr.selectedLinhas.delete(linha);
            });
            updateGerarBtn();
            selecionarTodosDoFiltro(marcar);
        });
    }

    async function selecionarTodosDoFiltro(marcar) {
        const ckAll = $cr('crCkAll');
        if (ckAll) ckAll.disabled = true;
        try {
            const body = {
                only_linhas: 1,
                arquivo: stateCr.arquivo,
                busca: stateCr.busca,
                modelo: stateCr.filtroModelo,
                gerado: stateCr.filtroGerado,
            };
            const r = await fetch('includes/api/contratos/listar_correios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });
            const d = await r.json();
            if (!d.success) { showToast(d.message || 'Erro ao selecionar todos.', 'error'); return; }
            (d.linhas || []).forEach(l => marcar ? stateCr.selectedLinhas.add(l) : stateCr.selectedLinhas.delete(l));
            updateGerarBtn();
            document.querySelectorAll('.cr-ck-row').forEach(ck => {
                if (!ck.disabled) ck.checked = stateCr.selectedLinhas.has(Number(ck.dataset.linha));
            });
            showToast(marcar ? `${d.total} registro(s) do filtro selecionado(s).` : 'Seleção removida.', 'success');
        } catch (e) {
            showToast('Erro ao selecionar todos do filtro.', 'error');
        } finally {
            if (ckAll) ckAll.disabled = false;
        }
    }

    function renderColPicker() {
        const picker = $cr('crColPicker');
        if (!picker) return;
        let dragSrc = null;

        function render() {
            picker.innerHTML = `<div class="ce-col-picker-title" style="display:flex;align-items:center;justify-content:space-between">
                <span>Colunas</span>
                <small style="color:var(--text-muted,#9ca3af);font-size:.7rem;font-weight:400">arraste para reordenar</small>
            </div>`
            + orderedColsCr().filter(c => c.key !== 'nome').map(c => `
                <div class="ce-col-picker-item ce-col-drag-item" draggable="true" data-col-key="${c.key}"
                     style="display:flex;align-items:center;gap:.4rem;cursor:default">
                    <span class="ce-drag-handle material-symbols-outlined"
                          style="font-size:16px;color:#9ca3af;cursor:grab;flex-shrink:0;user-select:none">drag_indicator</span>
                    <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;flex:1;margin:0">
                        <input type="checkbox" data-col="${c.key}" ${stateCr.colVisibility[c.key] !== false ? 'checked' : ''}>
                        ${_pdfEsc(c.label)}
                    </label>
                </div>`).join('');

            picker.querySelectorAll('input[data-col]').forEach(chk => {
                chk.addEventListener('change', () => {
                    stateCr.colVisibility[chk.dataset.col] = chk.checked;
                    saveCrColVisibility();
                    renderHeader();
                    loadCorreios();
                });
            });

            picker.querySelectorAll('.ce-col-drag-item').forEach(item => {
                item.addEventListener('dragstart', e => {
                    dragSrc = item;
                    e.dataTransfer.effectAllowed = 'move';
                    item.style.opacity = '.4';
                });
                item.addEventListener('dragend', () => { item.style.opacity = ''; });
                item.addEventListener('dragover', e => { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; });
                item.addEventListener('dragenter', e => { e.preventDefault(); item.style.background = 'var(--bg,#f1f5f9)'; });
                item.addEventListener('dragleave', () => { item.style.background = ''; });
                item.addEventListener('drop', e => {
                    e.preventDefault();
                    item.style.background = '';
                    if (!dragSrc || dragSrc === item) return;
                    const keys = [...picker.querySelectorAll('.ce-col-drag-item')].map(el => el.dataset.colKey);
                    const from = keys.indexOf(dragSrc.dataset.colKey);
                    const to   = keys.indexOf(item.dataset.colKey);
                    if (from < 0 || to < 0) return;
                    stateCr.colOrder.splice(to, 0, stateCr.colOrder.splice(from, 1)[0]);
                    saveCrColOrder();
                    render();
                    renderHeader();
                    loadCorreios();
                });
            });
        }

        render();
    }

    function toggleColPicker() {
        const picker = $cr('crColPicker');
        if (!picker) return;
        stateCr.colPickerOpen = !stateCr.colPickerOpen;
        picker.style.display = stateCr.colPickerOpen ? 'block' : 'none';
        if (stateCr.colPickerOpen) renderColPicker();
    }

    function buildParams() {
        const p = new URLSearchParams({
            page: stateCr.page,
            busca: stateCr.busca,
            arquivo: stateCr.arquivo,
            modelo: stateCr.filtroModelo,
            gerado: stateCr.filtroGerado,
        });
        return p;
    }

    async function loadCorreios() {
        const tbody = $cr('crTbody');
        if (!tbody) return;
        const colCount = visCols().length + 2;
        tbody.innerHTML = `<tr><td colspan="${colCount}" class="ce-empty">Carregando…</td></tr>`;
        try {
            let data;
            if (stateCr.onlySelected) {
                if (stateCr.selectedLinhas.size === 0) {
                    stateCr.pages = 1;
                    renderHeader();
                    renderRows([]);
                    renderPagination(0);
                    updateStats({ total: 0, gerados: 0, pendentes: 0 });
                    return;
                }
                data = await fetch('includes/api/contratos/listar_correios.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        page: stateCr.page,
                        busca: stateCr.busca,
                        arquivo: stateCr.arquivo,
                        modelo: stateCr.filtroModelo,
                        gerado: stateCr.filtroGerado,
                        linhas: [...stateCr.selectedLinhas],
                    }),
                }).then(r => r.json());
            } else {
                data = await fetch('includes/api/contratos/listar_correios.php?' + buildParams(), { credentials: 'same-origin' }).then(r => r.json());
            }

            if (!data.success) { tbody.innerHTML = `<tr><td colspan="${colCount}" class="ce-empty">${_pdfEsc(data.message || 'Erro ao carregar.')}</td></tr>`; return; }

            stateCr.pages = data.pages || 1;
            stateCr.arquivo = data.arquivo || '';
            stateCr.arquivos = data.arquivos || [];
            stateCr.modeloPadrao = data.modelo_padrao || '';
            stateCr.templates = data.templates || [];

            const selArquivo = $cr('crSeletorArquivo');
            if (selArquivo) {
                selArquivo.innerHTML = (stateCr.arquivos.length ? '' : '<option value="">Nenhum arquivo</option>')
                    + stateCr.arquivos.map(a => `<option value="${_pdfEsc(a)}" ${a === stateCr.arquivo ? 'selected' : ''}>${_pdfEsc(a)}</option>`).join('');
            }

            const selModelo = $cr('crModeloPadrao');
            if (selModelo) selModelo.value = String(stateCr.modeloPadrao);

            const selTemplate = $cr('crTemplateEmail');
            if (selTemplate) {
                selTemplate.innerHTML = '<option value="">— selecione —</option>'
                    + stateCr.templates.map(t => `<option value="${t.id}">${_pdfEsc(t.nome)}</option>`).join('');
            }

            updateStats(data.stats || { total: data.total || 0, gerados: 0, pendentes: data.total || 0 });
            const badge = $cr('crBadgeTotal');
            if (badge) { badge.textContent = data.total || 0; badge.style.display = (data.total || 0) ? '' : 'none'; }

            stateCr.rowsCache = data.registros || [];
            renderHeader();
            renderRows(data.registros || []);
            updateGerarBtn();
            renderPagination(data.total || 0);
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="${colCount}" class="ce-empty">Erro: ${_pdfEsc(e.message)}</td></tr>`;
        }
    }

    function updateStats(s) {
        stateCr.stats = s;
        $cr('crStatTotal').textContent = s.total || 0;
        $cr('crStatGerados').textContent = s.gerados || 0;
        $cr('crStatPendentes').textContent = s.pendentes || 0;
    }

    function renderRows(registros) {
        const tbody = $cr('crTbody');
        const cols = visCols();
        if (!registros.length) {
            tbody.innerHTML = `<tr><td colspan="${cols.length + 2}" class="ce-empty">Nenhum registro encontrado.</td></tr>`;
            return;
        }
        tbody.innerHTML = registros.map(r => {
            const modelo = String(r.modelo || stateCr.modeloPadrao || '');
            const gerarUrl = 'includes/api/contratos/gerar_boleto_correios.php?arquivo='
                + encodeURIComponent(stateCr.arquivo) + '&linha=' + r._linha
                + (modelo ? '&modelo=' + encodeURIComponent(modelo) : '');
            return `<tr data-linha="${r._linha}">
                <td><input type="checkbox" class="cr-ck-row" data-linha="${r._linha}" ${stateCr.selectedLinhas.has(r._linha) ? 'checked' : ''}></td>
                ${cols.map(c => `<td>${c.render(r)}</td>`).join('')}
                <td style="text-align:center;white-space:nowrap">
                    <a class="ce-btn-edit" href="${gerarUrl}" data-no-loader title="Gerar boleto (PDF)">
                        <span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">picture_as_pdf</span>
                    </a>
                    <button type="button" class="ce-btn-edit cr-btn-edit-reg" data-id="${r.id}" title="Editar registro">
                        <span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">edit</span>
                    </button>
                    <button type="button" class="ce-btn-del cr-btn-del-linha" data-linha="${r._linha}" data-nome="${_pdfEsc(r.nome)}" title="Excluir este registro do arquivo" style="color:#ef4444">
                        <span class="material-symbols-outlined" style="font-size:18px;pointer-events:none">delete</span>
                    </button>
                </td>
            </tr>`;
        }).join('');

        tbody.querySelectorAll('.cr-ck-row').forEach(ck => {
            ck.addEventListener('change', () => {
                const linha = Number(ck.dataset.linha);
                ck.checked ? stateCr.selectedLinhas.add(linha) : stateCr.selectedLinhas.delete(linha);
                updateGerarBtn();
            });
        });
        tbody.querySelectorAll('.cr-btn-edit-reg').forEach(btn => {
            btn.addEventListener('click', () => openEditRegModal(Number(btn.dataset.id)));
        });
        tbody.querySelectorAll('.cr-btn-del-linha').forEach(btn => {
            btn.addEventListener('click', () => excluirLinhaCorreios(Number(btn.dataset.linha), btn.dataset.nome || 'este registro'));
        });
    }

    let pagerCr = null;
    function renderPagination(total) {
        const pag = $cr('crPagination');
        if (pag) {
            pag.style.display = stateCr.pages > 1 ? 'flex' : 'none';
            if (stateCr.pages > 1) {
                $cr('crPagInfo').textContent = `Página ${stateCr.page} de ${stateCr.pages} (${total} registros)`;
                $cr('crPrevPage').disabled = stateCr.page <= 1;
                $cr('crNextPage').disabled = stateCr.page >= stateCr.pages;
            }
        }
        if (!pagerCr) pagerCr = window.criarPagerTopo('crTable', (cmd) => {
            const p = window.resolverPagina(cmd, stateCr.page, stateCr.pages);
            if (p && p !== stateCr.page) { stateCr.page = p; loadCorreios(); }
        });
        pagerCr.update(stateCr.page, stateCr.pages, total || 0);
    }

    function updateGerarBtn() {
        const n = stateCr.selectedLinhas.size;
        const btnGerar = $cr('crBtnGerarSelecionados');
        if (btnGerar) {
            btnGerar.disabled = n === 0;
            btnGerar.innerHTML = `<span class="material-symbols-outlined">picture_as_pdf</span> ${n ? `Gerar ${n} selecionado(s)` : 'Gerar selecionados'}`;
        }
        const btnEmail = $cr('crBtnEmailMenu');
        if (btnEmail) btnEmail.disabled = n === 0;
    }

    function atualizarContadorFiltros() {
        let n = 0;
        if (stateCr.filtroModelo) n++;
        if (stateCr.filtroGerado) n++;
        const badge = $cr('crFiltrosCount');
        if (badge) { badge.textContent = n || ''; badge.style.display = n ? '' : 'none'; }
    }

    async function uploadCorreiosFile(file) {
        const input = $cr('crFileInput');
        const fd = new FormData();
        fd.append('arquivo', file);
        fd.append('modelo_padrao', $cr('crModeloPadrao')?.value || '');
        fd.append('csrf_token', window.CSRF_TOKEN || '');
        try {
            const r = await fetch('includes/api/contratos/upload_correios.php', {
                method: 'POST', body: fd, credentials: 'same-origin',
            });
            const d = await r.json();
            if (d.success) {
                showToast('Arquivo "' + d.name + '" enviado com sucesso.', 'success');
                stateCr.arquivo = d.name;
                stateCr.page = 1;
                await loadCorreios();
            } else {
                showToast(d.message || 'Erro ao enviar arquivo.', 'error');
            }
        } catch (e) {
            showToast('Erro ao enviar arquivo: ' + e.message, 'error');
        } finally {
            if (input) input.value = '';
        }
    }

    async function excluirCorreios(body) {
        const d = await fetch('includes/api/contratos/excluir_correios.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ csrf_token: window.CSRF_TOKEN || '', ...body }),
        }).then(r => r.json());
        showToast(d.message || (d.success ? 'Excluído.' : 'Erro ao excluir.'), d.success ? 'success' : 'error');
        return d.success;
    }

    async function excluirArquivoCorreios() {
        if (!stateCr.arquivo) { showToast('Nenhum arquivo selecionado.', 'error'); return; }
        if (window.confirmDialog) {
            const ok = await confirmDialog({
                type: 'danger',
                title: 'Excluir arquivo',
                message: `Excluir o arquivo "${stateCr.arquivo}" inteiro? Ele será movido para a pasta excluidos/ (recuperável pelo suporte).`,
            });
            if (!ok) return;
        } else if (!confirm(`Excluir o arquivo "${stateCr.arquivo}"?`)) return;

        if (await excluirCorreios({ acao: 'arquivo', arquivo: stateCr.arquivo })) {
            stateCr.arquivo = '';
            stateCr.page = 1;
            loadCorreios();
        }
    }

    async function excluirLinhaCorreios(linha, nome) {
        if (window.confirmDialog) {
            const ok = await confirmDialog({
                type: 'danger',
                title: 'Excluir registro',
                message: `Excluir o registro de "${nome}" do arquivo? A linha é removida do .txt e não pode ser desfeita.`,
            });
            if (!ok) return;
        } else if (!confirm(`Excluir o registro de "${nome}"?`)) return;

        if (await excluirCorreios({ acao: 'linha', arquivo: stateCr.arquivo, linha })) {
            stateCr.selectedLinhas.delete(linha);
            const linhasRestantes = $cr('crTbody')?.querySelectorAll('.cr-btn-del-linha').length ?? 0;
            if (linhasRestantes <= 1 && stateCr.page > 1) stateCr.page--;
            loadCorreios();
        }
    }

    async function excluirSelecionados() {
        const linhas = [...stateCr.selectedLinhas];
        if (!linhas.length) { showToast('Nenhum registro selecionado.', 'error'); return; }
        if (window.confirmDialog) {
            const ok = await confirmDialog({
                type: 'danger',
                title: 'Excluir selecionados',
                message: `Excluir ${linhas.length} registro(s) do arquivo? As linhas serão removidas do .txt e não poderão ser desfeitas.`,
            });
            if (!ok) return;
        } else if (!confirm(`Excluir ${linhas.length} registro(s)?`)) return;

        if (await excluirCorreios({ acao: 'linhas', arquivo: stateCr.arquivo, linhas })) {
            linhas.forEach(l => stateCr.selectedLinhas.delete(l));
            stateCr.page = 1;
            loadCorreios();
        }
    }

    async function salvarModeloPadrao() {
        const modelo = $cr('crModeloPadrao')?.value || '';
        if (!stateCr.arquivo) return;
        try {
            const r = await fetch('includes/api/contratos/upload_correios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    acao: 'definir_modelo_padrao',
                    arquivo: stateCr.arquivo,
                    modelo_padrao: modelo,
                    csrf_token: window.CSRF_TOKEN || '',
                }),
            });
            const d = await r.json();
            if (d.success) {
                showToast('Modelo padrão salvo.', 'success');
                stateCr.modeloPadrao = modelo;
                loadCorreios();
            } else {
                showToast(d.message || 'Erro ao salvar modelo.', 'error');
            }
        } catch (e) {
            showToast('Erro ao salvar modelo: ' + e.message, 'error');
        }
    }

    async function gerarSelecionados() {
        const linhas = [...stateCr.selectedLinhas];
        if (!linhas.length) return;
        const modeloPadrao = $cr('crModeloPadrao')?.value || '';
        let ok = 0, falha = 0;
        for (const linha of linhas) {
            try {
                const url = 'includes/api/contratos/gerar_boleto_correios.php?arquivo='
                    + encodeURIComponent(stateCr.arquivo) + '&linha=' + linha
                    + (modeloPadrao ? '&modelo=' + encodeURIComponent(modeloPadrao) : '');
                const resp = await fetch(url, { credentials: 'same-origin' });
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                const blob = await resp.blob();
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'DAE_linha_' + linha + '.pdf';
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(a.href);
                ok++;
            } catch (e) {
                falha++;
            }
        }
        showToast(`${ok} boleto(s) gerado(s)${falha ? `, ${falha} falha(s)` : ''}.`, falha ? 'warning' : 'success');
        loadCorreios();
    }

    function openEditRegModal(id) {
        const r = stateCr.rowsCache?.find(x => Number(x.id) === id);
        if (!r) { showToast('Registro não encontrado. Recarregue a lista.', 'error'); return; }
        $cr('crEditId').value = r.id;
        $cr('crEditArquivoLabel').textContent = r.nome_arquivo || '—';

        // Dados do destinatário
        $cr('crEditNome').value = r.nome || '';
        $cr('crEditEndereco').value = r.endereco || '';
        $cr('crEditBairro').value = r.bairro || '';
        $cr('crEditMunicipio').value = r.municipio || '';
        $cr('crEditUf').value = r.uf || '';
        $cr('crEditCep').value = r.cep || '';

        // Dados do documento
        $cr('crEditContrato').value = r.numero_contrato || '';
        $cr('crEditDocumento').value = r.numero_documento || '';
        $cr('crEditPrt').value = r.prt || '';
        $cr('crEditMesAno').value = r.mes_ano_referencia || '';

        // Valores
        $cr('crEditEncMensal').value = r.enc_mensal || '';
        $cr('crEditDifPrestacao').value = r.dif_prestacao || '';
        $cr('crEditFgtsSub').value = r.fgts_sub || '';
        $cr('crEditAcresAbat').value = r.acres_abat || '';
        $cr('crEditOnusAtraso').value = r.onus_atraso || '';
        $cr('crEditTotal').value = r.total_a_pagar || '';

        // Vencimento e pagamento
        $cr('crEditVencimento').value = r.vencimento || '';
        $cr('crEditLinhaDigitavel').value = r.linha_digitavel || '';

        // Configurações editáveis
        $cr('crEditEmail').value = r.email || '';
        $cr('crEditValidade').value = r.validade_link || '';
        $cr('crEditModelo').value = r.modelo || '';
        $cr('crEditTemplate').innerHTML = '<option value="">— nenhum —</option>'
            + stateCr.templates.map(t => `<option value="${t.id}" ${Number(r.template_email_id) === Number(t.id) ? 'selected' : ''}>${_pdfEsc(t.nome)}</option>`).join('');
        openModal('crModalEditRegistro', 'crModalEditRegistroBackdrop');
    }

    async function salvarRegistroCorreios() {
        const id = Number($cr('crEditId').value);
        const body = {
            csrf_token: window.CSRF_TOKEN || '',
            id,
            email: $cr('crEditEmail').value.trim(),
            validade_link: $cr('crEditValidade').value,
            modelo: $cr('crEditModelo').value,
            template_email_id: Number($cr('crEditTemplate').value),
        };
        try {
            const r = await fetch('includes/api/contratos/salvar_registro_correios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });
            const d = await r.json();
            showToast(d.message, d.success ? 'success' : 'error');
            if (d.success) {
                closeModal('crModalEditRegistro');
                loadCorreios();
            }
        } catch (e) {
            showToast('Erro ao salvar registro: ' + e.message, 'error');
        }
    }

    async function aplicarTemplateSelecionados() {
        const templateId = Number($cr('crTemplateEmail').value);
        if (!templateId) { showToast('Selecione um modelo de e-mail.', 'error'); return; }
        const ids = stateCr.rowsCache.filter(r => stateCr.selectedLinhas.has(r._linha)).map(r => r.id);
        if (!ids.length) { showToast('Nenhum registro selecionado.', 'error'); return; }
        try {
            const r = await fetch('includes/api/contratos/aplicar_template_correios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN || '',
                    ids,
                    template_id: templateId,
                }),
            });
            const d = await r.json();
            showToast(d.message, d.success ? 'success' : 'error');
            if (d.success) loadCorreios();
        } catch (e) {
            showToast('Erro ao aplicar modelo: ' + e.message, 'error');
        }
    }

    async function enviarEmailSelecionados() {
        const ids = stateCr.rowsCache.filter(r => stateCr.selectedLinhas.has(r._linha)).map(r => r.id);
        if (!ids.length) { showToast('Nenhum registro selecionado.', 'error'); return; }
        if (window.confirmDialog) {
            const ok = await confirmDialog({
                type: 'warning',
                title: 'Enviar e-mail',
                message: `Enviar e-mail para ${ids.length} registro(s) selecionado(s)?`,
            });
            if (!ok) return;
        } else if (!confirm(`Enviar e-mail para ${ids.length} registro(s)?`)) return;

        try {
            const r = await fetch('includes/api/contratos/enviar_email_correios.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ csrf_token: window.CSRF_TOKEN || '', ids }),
            });
            const d = await r.json();
            showToast(d.message, d.success ? 'success' : 'error');
            if (d.success) loadCorreios();
        } catch (e) {
            showToast('Erro ao enviar e-mails: ' + e.message, 'error');
        }
    }

    function setVerSelecionados(on) {
        const btn = $cr('crBtnVerSelecionados');
        stateCr.onlySelected = !!on;
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.classList.toggle('is-active', !!on);
        btn.innerHTML = on
            ? '<span class="material-symbols-outlined">filter_alt_off</span> Ver todos'
            : '<span class="material-symbols-outlined">filter_alt</span> Ver selecionados';
    }

    function toggleVerSelecionados() {
        if (!stateCr.onlySelected && stateCr.selectedLinhas.size === 0) {
            showToast('Nenhum registro selecionado.', 'info');
            return;
        }
        setVerSelecionados(!stateCr.onlySelected);
        stateCr.page = 1;
        loadCorreios();
    }

    function limparFiltros() {
        stateCr.filtroModelo = '';
        stateCr.filtroGerado = '';
        stateCr.busca = '';
        $cr('crFiltroModelo').value = '';
        $cr('crFiltroGerado').value = '';
        $cr('crBusca').value = '';
        stateCr.page = 1;
        atualizarContadorFiltros();
        loadCorreios();
    }

    function setupDropdown(btnId, menuId, wrapId, closeOnInsideClick) {
        const btn = $cr(btnId);
        const menu = $cr(menuId);
        const wrap = $cr(wrapId);
        if (!btn || !menu || !wrap) return;
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = menu.style.display === 'none';
            document.querySelectorAll('.ce-col-picker').forEach(m => {
                if (m.id !== menuId) m.style.display = 'none';
            });
            menu.style.display = open ? 'block' : 'none';
        });
        if (closeOnInsideClick) {
            menu.addEventListener('click', (e) => {
                if (e.target.closest('button, label') && !e.target.closest('input, select')) {
                    menu.style.display = 'none';
                }
            });
        }
    }

    function bindCorreiosEvents() {
        if (!$cr('crTbody')) return;
        let timer;
        $cr('crBusca')?.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { stateCr.busca = $cr('crBusca').value.trim(); stateCr.page = 1; loadCorreios(); }, 350);
        });
        $cr('crFiltroModelo')?.addEventListener('change', () => {
            stateCr.filtroModelo = $cr('crFiltroModelo').value;
            stateCr.page = 1;
            atualizarContadorFiltros();
            loadCorreios();
        });
        $cr('crFiltroGerado')?.addEventListener('change', () => {
            stateCr.filtroGerado = $cr('crFiltroGerado').value;
            stateCr.page = 1;
            atualizarContadorFiltros();
            loadCorreios();
        });
        $cr('crBtnLimparFiltros')?.addEventListener('click', limparFiltros);
        $cr('crFileInput')?.addEventListener('change', (ev) => {
            const file = ev.target.files && ev.target.files[0];
            if (file) uploadCorreiosFile(file);
        });
        $cr('crSeletorArquivo')?.addEventListener('change', (ev) => {
            stateCr.arquivo = ev.target.value;
            stateCr.page = 1;
            stateCr.selectedLinhas.clear();
            updateGerarBtn();
            loadCorreios();
        });
        $cr('crModeloPadrao')?.addEventListener('change', salvarModeloPadrao);
        $cr('crBtnExcluirArquivo')?.addEventListener('click', excluirArquivoCorreios);
        $cr('crBtnExcluirSelecionados')?.addEventListener('click', excluirSelecionados);
        $cr('crBtnGerarSelecionados')?.addEventListener('click', gerarSelecionados);
        $cr('crBtnVerSelecionados')?.addEventListener('click', toggleVerSelecionados);
        $cr('crPrevPage')?.addEventListener('click', () => { if (stateCr.page > 1) { stateCr.page--; loadCorreios(); } });
        $cr('crNextPage')?.addEventListener('click', () => { if (stateCr.page < stateCr.pages) { stateCr.page++; loadCorreios(); } });
        $cr('crBtnColunas')?.addEventListener('click', (e) => { e.stopPropagation(); toggleColPicker(); });
        document.addEventListener('click', (e) => {
            if (stateCr.colPickerOpen && !$cr('crColPickerWrap').contains(e.target)) {
                stateCr.colPickerOpen = false;
                $cr('crColPicker').style.display = 'none';
            }
        });

        setupDropdown('crBtnFiltrosMenu', 'crFiltrosMenu', 'crFiltrosWrap', false);
        setupDropdown('crBtnAcoesMenu', 'crAcoesMenu', 'crAcoesWrap', true);
        setupDropdown('crBtnFerramentasMenu', 'crFerramentasMenu', 'crFerramentasWrap', true);
        setupDropdown('crBtnEmailMenu', 'crEmailMenu', 'crEmailWrap', true);

        $cr('crBtnAplicarTemplate')?.addEventListener('click', aplicarTemplateSelecionados);
        $cr('crBtnEnviarEmail')?.addEventListener('click', enviarEmailSelecionados);
        $cr('crBtnSalvarRegistro')?.addEventListener('click', salvarRegistroCorreios);
        [$cr('crModalEditRegistroClose'), $cr('crModalEditRegistroCancelar'), $cr('crModalEditRegistroBackdrop')].forEach(el =>
            el && el.addEventListener('click', () => closeModal('crModalEditRegistro', 'crModalEditRegistroBackdrop')));

        const accordion = document.getElementById('accordionBoletoCorreios');
        if (accordion) {
            let carregado = false;
            accordion.addEventListener('toggle', () => {
                if (accordion.open && !carregado) { carregado = true; loadCorreios(); }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindCorreiosEvents);
    } else {
        bindCorreiosEvents();
    }
})();
