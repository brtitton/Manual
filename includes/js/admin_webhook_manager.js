(function () {
    'use strict';

    const CSRF = window.CSRF_TOKEN || '';
    const API  = 'includes/api/admin/admin_webhook_manager.php';
    const LOGS = 'includes/api/admin/admin_webhook_logs.php';

    let currentPage = 1;
    let logFilters  = {};
    let webhookLogCache = {};
    let webhookEndpointCache = {};
    let allWebhookEndpoints = [];

    // â”€â”€â”€ Inicializa�§Ã£o â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    let sghPage = 1;

    function init() {
        loadEndpoints();
        loadLogs();
        loadSgh();

        document.getElementById('btnNewWebhook')?.addEventListener('click', () => openModal());
        document.getElementById('btnNewSghWebhook')?.addEventListener('click', () => openModal({
            name: 'COHAB - Recuperacao de Boletos',
            slug: 'cohab-boletos',
            description: 'Recebe dados do chatbot/WhatsApp para recuperacao de boletos COHAB.',
            handler_class: 'SghBoletoHandler',
            is_active: 1,
            config_json: JSON.stringify({ platform: 'sgh', spec: 'cohab_boletos_v1' }),
        }));
        document.querySelectorAll('[data-open-webhook-section]').forEach((button) => {
            button.addEventListener('click', () => openWebhookSection(button.dataset.openWebhookSection));
        });
        document.getElementById('btnReloadWebhooks')?.addEventListener('click', loadEndpoints);
        document.getElementById('whEndpointSearch')?.addEventListener('input', applyEndpointFilters);
        document.getElementById('whEndpointPlatform')?.addEventListener('change', applyEndpointFilters);
        document.getElementById('whEndpointStatus')?.addEventListener('change', applyEndpointFilters);
        document.getElementById('whEndpointHandler')?.addEventListener('change', applyEndpointFilters);
        document.getElementById('webhookEndpointsBody')?.addEventListener('click', handleEndpointTableClick);
        document.getElementById('webhookModalClose')?.addEventListener('click', closeModal);
        document.getElementById('webhookModalCancel')?.addEventListener('click', closeModal);
        document.getElementById('webhookForm')?.addEventListener('submit', saveEndpoint);
        document.getElementById('webhookHandler')?.addEventListener('change', () => {
            const handler = document.getElementById('webhookHandler')?.value || '';
            const platform = document.getElementById('webhookPlatform');
            if (handler === 'SghBoletoHandler' && platform) platform.value = 'sgh';
        });

        document.getElementById('wlFilterEndpoint')?.addEventListener('change', () => { currentPage = 1; loadLogs(); });
        document.getElementById('wlFilterStatus')?.addEventListener('change',   () => { currentPage = 1; loadLogs(); });
        document.getElementById('wlFilterFrom')?.addEventListener('change',     () => { currentPage = 1; loadLogs(); });
        document.getElementById('wlFilterTo')?.addEventListener('change',       () => { currentPage = 1; loadLogs(); });
        document.getElementById('btnLogPrune')?.addEventListener('click', pruneLogs);
        document.getElementById('btnLogPrev')?.addEventListener('click', () => { if (currentPage > 1) { currentPage--; loadLogs(); } });
        document.getElementById('btnLogNext')?.addEventListener('click', () => { currentPage++; loadLogs(); });

        document.getElementById('btnSghSearch')?.addEventListener('click', () => { sghPage = 1; loadSgh(); });
        document.getElementById('btnSghExportCsv')?.addEventListener('click', exportSghCsv);
        document.getElementById('btnSghPrev')?.addEventListener('click', () => { if (sghPage > 1) { sghPage--; loadSgh(); } });
        document.getElementById('btnSghNext')?.addEventListener('click', () => { sghPage++; loadSgh(); });

        document.getElementById('btnCopyToken')?.addEventListener('click', () => {
            const val = document.getElementById('tokenDisplay')?.textContent || '';
            navigator.clipboard?.writeText(val).then(() => showToast('Token copiado!', 'success'));
        });

        document.getElementById('webhookModal')?.addEventListener('click', (e) => {
            if (e.target === document.getElementById('webhookModal')) closeModal();
        });
        document.getElementById('webhookName')?.addEventListener('input', autoSlugFromName);
        document.getElementById('webhookSlug')?.addEventListener('input', updateWebhookUrlPreview);
        document.getElementById('webhookSlug')?.addEventListener('blur', normalizeSlugField);
    }

    // â”€â”€â”€ Endpoints â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    function loadEndpoints() {
        fetch(API)
            .then(r => r.json())
            .then(d => {
                if (!d.success) return;
                allWebhookEndpoints = d.endpoints || [];
                populateEndpointFilter(allWebhookEndpoints);
                populateCrudFilters(allWebhookEndpoints);
                renderEndpointStats(allWebhookEndpoints);
                applyEndpointFilters();
            })
            .catch(() => showToast('Erro ao carregar endpoints.', 'error'));
    }

    function applyEndpointFilters() {
        const term = (document.getElementById('whEndpointSearch')?.value || '').trim().toLowerCase();
        const platformFilter = document.getElementById('whEndpointPlatform')?.value || '';
        const statusFilter = document.getElementById('whEndpointStatus')?.value || '';
        const handlerFilter = document.getElementById('whEndpointHandler')?.value || '';

        const filtered = allWebhookEndpoints.filter(ep => {
            const config = parseJsonMaybe(ep.config_json) || {};
            const platform = String(config.platform || 'auto');
            const haystack = [
                ep.name,
                ep.slug,
                ep.description,
                ep.handler_class,
                platform,
            ].join(' ').toLowerCase();

            if (term && !haystack.includes(term)) return false;
            if (platformFilter && platform !== platformFilter) return false;
            if (handlerFilter && ep.handler_class !== handlerFilter) return false;
            if (statusFilter === 'active' && ep.is_active != 1) return false;
            if (statusFilter === 'inactive' && ep.is_active == 1) return false;
            return true;
        });

        renderEndpointsTable(filtered);
    }

    function populateCrudFilters(endpoints) {
        const platformSel = document.getElementById('whEndpointPlatform');
        const handlerSel = document.getElementById('whEndpointHandler');
        if (platformSel) {
            const current = platformSel.value;
            const platforms = [...new Set(endpoints.map(ep => {
                const config = parseJsonMaybe(ep.config_json) || {};
                return String(config.platform || 'auto');
            }))].sort();
            platformSel.innerHTML = '<option value="">Todas</option>' + platforms.map(p => `<option value="${escapeHtml(p)}">${escapeHtml(p)}</option>`).join('');
            platformSel.value = platforms.includes(current) ? current : '';
        }
        if (handlerSel) {
            const current = handlerSel.value;
            const handlers = [...new Set(endpoints.map(ep => ep.handler_class).filter(Boolean))].sort();
            handlerSel.innerHTML = '<option value="">Todos</option>' + handlers.map(h => `<option value="${escapeHtml(h)}">${escapeHtml(h)}</option>`).join('');
            handlerSel.value = handlers.includes(current) ? current : '';
        }
    }

    function renderEndpointStats(endpoints) {
        const el = document.getElementById('whEndpointStats');
        if (!el) return;
        const total = endpoints.length;
        const active = endpoints.filter(ep => ep.is_active == 1).length;
        const withErrors = endpoints.filter(ep => Number(ep.total_errors || 0) > 0).length;
        el.innerHTML = `
            <span><strong>${total}</strong> receptores</span>
            <span><strong>${active}</strong> ativos</span>
            <span><strong>${withErrors}</strong> com erro</span>
        `;
    }

    function renderEndpointsTable(endpoints) {
        const tbody = document.getElementById('webhookEndpointsBody');
        if (!tbody) return;

        webhookEndpointCache = {};

        if (!endpoints.length) {
            tbody.innerHTML = '<tr><td colspan="9"><div class="empty-state"><span class="material-symbols-outlined">webhook</span><p>Nenhum endpoint cadastrado.</p></div></td></tr>';
            return;
        }

        tbody.innerHTML = endpoints.map(ep => {
            webhookEndpointCache[String(ep.id)] = ep;
            const url = endpointFullUrl(ep);
            const activeClass = ep.is_active == 1 ? 'badge-active' : 'badge-inactive';
            const activeLabel = ep.is_active == 1 ? 'Ativo' : 'Inativo';
            const config = parseJsonMaybe(ep.config_json) || {};
            const platform = config.platform || 'auto';
            return `<tr>
                <td>${escapeHtml(ep.name)}</td>
                <td><code class="webhook-url" title="${escapeHtml(url)}">/receive.php?slug=${escapeHtml(ep.slug)}</code></td>
                <td>${escapeHtml(ep.handler_class)}</td>
                <td><span class="webhook-platform-pill">${escapeHtml(platform)}</span></td>
                <td><code class="token-hint">${escapeHtml(ep.token_hint)}</code></td>
                <td><span class="status-badge ${activeClass}">${activeLabel}</span></td>
                <td>${ep.total_received || 0} <small class="text-muted">(${ep.total_errors || 0} erros)</small></td>
                <td>
                    <div class="webhook-op-actions">
                        <button type="button" class="btn-icon" title="Copiar URL" data-wh-action="copy" data-id="${ep.id}"><span class="material-symbols-outlined">content_copy</span></button>
                        <button type="button" class="btn-icon" title="Abrir no testador" data-wh-action="tester" data-id="${ep.id}"><span class="material-symbols-outlined">science</span></button>
                        <button type="button" class="btn-icon" title="Ver instruções" data-wh-action="details" data-id="${ep.id}"><span class="material-symbols-outlined">info</span></button>
                    </div>
                </td>
                <td class="actions-cell">
                    <button type="button" class="btn-icon" title="Editar" data-wh-action="edit" data-id="${ep.id}"><span class="material-symbols-outlined">edit</span></button>
                    <button type="button" class="btn-icon" title="${ep.is_active == 1 ? 'Desativar' : 'Ativar'}" data-wh-action="toggle" data-id="${ep.id}">
                        <span class="material-symbols-outlined">${ep.is_active == 1 ? 'toggle_on' : 'toggle_off'}</span>
                    </button>
                    <button type="button" class="btn-icon" title="Rotacionar token" data-wh-action="rotate" data-id="${ep.id}">
                        <span class="material-symbols-outlined">key_vertical</span>
                    </button>
                    <button type="button" class="btn-icon btn-icon-danger" title="Excluir" data-wh-action="delete" data-id="${ep.id}">
                        <span class="material-symbols-outlined">delete</span>
                    </button>
                </td>
            </tr>`;
        }).join('');
    }

    function handleEndpointTableClick(e) {
        const btn = e.target.closest('[data-wh-action]');
        if (!btn) return;
        e.preventDefault();

        const id = btn.dataset.id;
        const ep = webhookEndpointCache[String(id)];
        const action = btn.dataset.whAction;

        if (action === 'copy') return window.whCopyEndpointUrl(id);
        if (action === 'tester') return window.whOpenTester(id);
        if (action === 'details') return window.whShowEndpointDetails(id);
        if (action === 'edit') return window.whEdit(id);
        if (action === 'toggle') return window.whToggle(id);
        if (action === 'rotate') return window.whRotateToken(id, ep?.name || '');
        if (action === 'delete') return window.whDelete(id, ep?.name || '');
    }

    function appBaseUrl() {
        return window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '/');
    }

    function endpointFullUrl(ep) {
        return `${appBaseUrl()}includes/api/webhook/receive.php?slug=${encodeURIComponent(ep.slug || '')}`;
    }

    function populateEndpointFilter(endpoints) {
        const sel = document.getElementById('wlFilterEndpoint');
        if (!sel) return;
        const current = sel.value;
        sel.innerHTML = '<option value="">Todos os endpoints</option>'
            + endpoints.map(ep => `<option value="${ep.id}" ${ep.id == current ? 'selected' : ''}>${escapeHtml(ep.name)}</option>`).join('');
    }

    function openWebhookSection(sectionId) {
        if (!sectionId) return;
        const section = document.getElementById(sectionId);
        if (!section) return;

        if (section.tagName === 'DETAILS') {
            section.open = true;
        }

        const parentDetails = section.closest('details');
        if (parentDetails) {
            parentDetails.open = true;
        }

        section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        section.classList.add('webhook-section-focus');
        window.setTimeout(() => section.classList.remove('webhook-section-focus'), 1400);
    }

    // â”€â”€â”€ Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    function openModal(data = null) {
        const form = document.getElementById('webhookForm');
        if (!form) return;
        const isEdit = Boolean(data?.id);

        form.reset();
        form.style.display = '';
        document.getElementById('webhookId').value = data?.id || '';
        document.getElementById('webhookModalTitle').textContent = isEdit ? 'Editar receptor webhook' : 'Novo receptor webhook';
        document.getElementById('webhookName').value = data?.name || '';
        const slugInput = document.getElementById('webhookSlug');
        slugInput.value = data?.slug || '';
        slugInput.readOnly = false;
        slugInput.disabled = false;
        slugInput.closest('label')?.classList.toggle('is-editing-slug', isEdit);
        document.getElementById('webhookDescription').value = data?.description || '';
        document.getElementById('webhookAllowedIps').value = data?.allowed_ips || '';
        document.getElementById('webhookActive').checked = data ? data.is_active == 1 : true;

        const handlerSel = document.getElementById('webhookHandler');
        if (data?.handler_class) handlerSel.value = data.handler_class;
        const config = parseJsonMaybe(data?.config_json) || {};
        document.getElementById('webhookPlatform').value = config.platform || (data?.handler_class === 'SghBoletoHandler' ? 'sgh' : 'auto');

        document.getElementById('tokenSection').style.display = 'none';
        document.getElementById('webhookModal').style.display = 'flex';
        updateWebhookUrlPreview();
        document.getElementById('webhookName')?.focus();
    }

    function autoSlugFromName() {
        if (document.getElementById('webhookId')?.value) return;
        const slugInput = document.getElementById('webhookSlug');
        if (!slugInput) return;
        slugInput.value = slugify(this.value);
        updateWebhookUrlPreview();
    }

    function updateWebhookUrlPreview() {
        const preview = document.getElementById('webhookUrlPreview');
        if (!preview) return;
        const slug = slugify(document.getElementById('webhookSlug')?.value || '');
        preview.textContent = `/includes/api/webhook/receive.php?slug=${slug || 'seu-slug'}`;
    }

    function normalizeSlugField() {
        const input = document.getElementById('webhookSlug');
        if (!input) return '';
        const normalized = slugify(input.value || '');
        input.value = normalized;
        updateWebhookUrlPreview();
        return normalized;
    }

    function closeModal() {
        document.getElementById('webhookModal').style.display = 'none';
    }

    function saveEndpoint(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaveWebhook');
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'save');
        fd.append('csrf_token', CSRF);
        fd.append('id', document.getElementById('webhookId').value);
        fd.append('name', document.getElementById('webhookName').value);
        const normalizedSlug = normalizeSlugField();
        if (!normalizedSlug) {
            showToast('Informe um slug valido para a URL.', 'error');
            btn.disabled = false;
            return;
        }
        fd.append('slug', normalizedSlug);
        fd.append('description', document.getElementById('webhookDescription').value);
        fd.append('handler_class', document.getElementById('webhookHandler').value);
        fd.append('allowed_ips', document.getElementById('webhookAllowedIps').value);
        fd.append('is_active', document.getElementById('webhookActive').checked ? '1' : '0');
        const handlerClass = document.getElementById('webhookHandler').value;
        const platform = document.getElementById('webhookPlatform')?.value || 'auto';
        fd.append('config_json', JSON.stringify({
            platform,
            spec: handlerClass === 'SghBoletoHandler' ? 'cohab_boletos_v1' : 'generic',
        }));

        fetch(API, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (!d.success) { showToast(d.message || 'Erro ao salvar.', 'error'); return; }

                if (d.endpoint?.token_plain) {
                    document.getElementById('tokenDisplay').textContent = d.endpoint.token_plain;
                    document.getElementById('tokenSection').style.display = 'block';
                    showToast('Endpoint criado! Copie o token agora - ele não será exibido novamente.', 'info');
                } else {
                    closeModal();
                    showToast('Endpoint atualizado.', 'success');
                }
                loadEndpoints();
                loadLogs();
            })
            .catch(() => showToast('Erro de comunicação.', 'error'))
            .finally(() => { btn.disabled = false; });
    }

    // â”€â”€â”€ A�§Ãµes globais (chamadas via onclick inline) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    window.whEdit = function (id) {
        const cached = webhookEndpointCache[String(id)];
        fetch(`${API}?action=get&id=${id}`)
            .then(r => r.json())
            .then(d => {
                if (d.success && d.endpoint) openModal(d.endpoint);
                else if (cached) openModal(cached);
                else showToast(d.message || 'Recarregue a página para editar.', 'info');
            })
            .catch(() => {
                if (cached) openModal(cached);
                else showToast('Erro ao carregar endpoint.', 'error');
            });
    };

    window.whCopyEndpointUrl = function (id) {
        const ep = webhookEndpointCache[String(id)];
        if (!ep) return;
        copyText(endpointFullUrl(ep), 'URL do endpoint copiada.');
    };

    window.whOpenTester = function (id) {
        const ep = webhookEndpointCache[String(id)];
        if (!ep) return;
        const config = parseJsonMaybe(ep.config_json) || {};
        const params = new URLSearchParams({
            profile: 'custom',
            name: ep.name || '',
            slug: ep.slug || '',
            platform: config.platform || 'auto',
            handler: ep.handler_class || '',
            url: endpointFullUrl(ep),
        });
        window.open(`/webhook-tester/?${params.toString()}`, '_blank', 'noopener');
    };

    window.whShowEndpointDetails = function (id) {
        const ep = webhookEndpointCache[String(id)];
        if (!ep) return;
        const config = parseJsonMaybe(ep.config_json) || {};
        const url = endpointFullUrl(ep);
        const content = [
            `Endpoint: ${ep.name || '-'}`,
            `Slug: ${ep.slug || '-'}`,
            `Status: ${ep.is_active == 1 ? 'Ativo' : 'Inativo'}`,
            `Handler: ${ep.handler_class || '-'}`,
            `Plataforma: ${config.platform || 'auto'}`,
            `Token atual: ${ep.token_hint || 'sem dica'}`,
            '',
            'URL:',
            url,
            '',
            'Headers esperados:',
            'Content-Type: application/json',
            ep.handler_class === 'SghBoletoHandler' ? 'x-api-key: SEU_TOKEN' : 'X-Webhook-Token: SEU_TOKEN',
            '',
            'cURL modelo:',
            `curl -sS -X POST "${url}" \\`,
            '  -H "Content-Type: application/json" \\',
            ep.handler_class === 'SghBoletoHandler' ? '  -H "x-api-key: SEU_TOKEN" \\' : '  -H "X-Webhook-Token: SEU_TOKEN" \\',
            ep.handler_class === 'SghBoletoHandler'
                ? "  -d '{\"rec_1\":\"12345\",\"rec_2\":\"67890\",\"numero_contrato\":\"0000.0000.0000-00\",\"nome_mutuario\":\"Joao da Silva\",\"cpf\":\"000.000.000-00\",\"telefone\":\"(31) 90000-0000\",\"data_contato\":\"22/06/2026\",\"hora_contato\":\"14:30\",\"numero_prestacao\":\"045\",\"cidade\":\"Belo Horizonte\"}'"
                : "  -d '{\"action\":\"ping\",\"message\":\"teste\"}'",
            '',
            'Observação:',
            'O token completo só é exibido ao criar ou rotacionar. Se perdeu o token, use Rotacionar token e atualize a plataforma externa.'
        ].join('\n');
        showTextModal('Instruções do receptor', content);
    };

    window.whToggle = function (id) {
        const fd = new FormData();
        fd.append('action', 'toggle');
        fd.append('id', id);
        fd.append('csrf_token', CSRF);
        fetch(API, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.success) { loadEndpoints(); showToast('Status alterado.', 'success'); }
                else showToast(d.message || 'Erro.', 'error');
            });
    };

    window.whDelete = function (id, name) {
        confirmDialog({
            type: 'danger',
            title: 'Excluir endpoint',
            message: `Excluir <strong>${escapeHtml(name)}</strong>? Esta ação não pode ser desfeita.`,
        }).then(confirmed => {
            if (!confirmed) return;
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('id', id);
            fd.append('csrf_token', CSRF);
            fetch(API, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.success) { loadEndpoints(); loadLogs(); showToast('Endpoint excluído.', 'success'); }
                    else showToast(d.message || 'Erro.', 'error');
                });
        });
    };

    window.whRotateToken = function (id, name) {
        confirmDialog({
            type: 'warning',
            title: 'Rotacionar token',
            message: `O token atual de <strong>${escapeHtml(name)}</strong> será invalidado imediatamente. Sistemas que usam o token antigo precisarão ser atualizados.`,
        }).then(confirmed => {
            if (!confirmed) return;
            const fd = new FormData();
            fd.append('action', 'rotate_token');
            fd.append('id', id);
            fd.append('csrf_token', CSRF);
            fetch(API, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (!d.success) { showToast(d.message || 'Erro.', 'error'); return; }
                    document.getElementById('tokenDisplay').textContent = d.token_plain;
                    document.getElementById('tokenSection').style.display = 'block';
                    document.getElementById('webhookModal').style.display = 'flex';
                    document.getElementById('webhookModalTitle').textContent = 'Novo token gerado';
                    document.getElementById('webhookForm').style.display = 'none';
                    showToast('Token rotacionado! Copie agora.', 'info');
                    loadEndpoints();
                });
        });
    };

    // â”€â”€â”€ Logs â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    function loadLogs() {
        const params = new URLSearchParams({
            endpoint_id: document.getElementById('wlFilterEndpoint')?.value || '',
            status:      document.getElementById('wlFilterStatus')?.value || '',
            from:        document.getElementById('wlFilterFrom')?.value || '',
            to:          document.getElementById('wlFilterTo')?.value || '',
            page:        currentPage,
        });
        fetch(`${LOGS}?${params}`)
            .then(r => r.json())
            .then(d => {
                if (!d.success) return;
                renderLogs(d.logs || [], d.total || 0, d.pages || 1);
            })
            .catch(() => {});
    }

    function renderLogs(logs, total, pages) {
        const tbody = document.getElementById('webhookLogsBody');
        if (!tbody) return;
        webhookLogCache = {};

        document.getElementById('wlTotal').textContent = total + ' registros';
        document.getElementById('btnLogPrev').disabled = currentPage <= 1;
        document.getElementById('btnLogNext').disabled = currentPage >= pages;
        document.getElementById('wlPage').textContent  = `Pág. ${currentPage}/${pages}`;

        const statusMap = {
            processed:    '<span class="badge-status badge-processed">processado</span>',
            duplicate:    '<span class="badge-status badge-duplicate">duplicado</span>',
            error:        '<span class="badge-status badge-error">erro</span>',
            unauthorized: '<span class="badge-status badge-unauthorized">não autorizado</span>',
            received:     '<span class="badge-status badge-received">recebido</span>',
        };

        if (!logs.length) {
            tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><span class="material-symbols-outlined">receipt_long</span><p>Nenhum log encontrado.</p></div></td></tr>';
            return;
        }

        tbody.innerHTML = logs.map(log => {
            webhookLogCache[String(log.id)] = log;
            const hasDetail = log.received_payload_json || log.normalized_payload_json || log.handler_result_json || log.error_msg;
            return `<tr>
            <td>${escapeHtml(log.received_at || '')}</td>
            <td>${escapeHtml(log.endpoint_slug || '')}</td>
            <td>${escapeHtml(log.ip || '-')}</td>
            <td>${statusMap[log.status] || escapeHtml(log.status || '-')}</td>
            <td>${log.processing_ms != null ? log.processing_ms + 'ms' : '-'}</td>
            <td>${log.response_code || '-'}</td>
            <td>${hasDetail ? `<button class="btn-secondary btn-sm" onclick="showWebhookLogDetails(${log.id})"><span class="material-symbols-outlined" style="font-size:1rem">visibility</span> Ver</button>` : '-'}</td>
            <td>${log.status === 'error' ? `<button class="btn-secondary btn-sm" onclick="retryWebhookLog(${log.id})"><span class="material-symbols-outlined" style="font-size:1rem">replay</span></button>` : '-'}</td>
        </tr>`;
        }).join('');
    }

    function parseJsonMaybe(value) {
        if (!value) return null;
        if (typeof value === 'object') return value;
        try { return JSON.parse(value); } catch (error) { return value; }
    }

    function prettyJson(value) {
        const parsed = parseJsonMaybe(value);
        if (parsed === null || parsed === '') return '-';
        return typeof parsed === 'string' ? parsed : JSON.stringify(parsed, null, 2);
    }

    window.showWebhookLogDetails = function(logId) {
        const log = webhookLogCache[String(logId)];
        if (!log) return;
        const content = [
            `Log: #${log.id}`,
            `Endpoint: ${log.endpoint_slug || '-'}`,
            `Status: ${log.status || '-'}`,
            `Código HTTP: ${log.response_code || '-'}`,
            '',
            'Payload recebido:',
            prettyJson(log.received_payload_json),
            '',
            'Payload normalizado/gravado:',
            prettyJson(log.normalized_payload_json),
            '',
            'Resultado do handler:',
            prettyJson(log.handler_result_json),
            log.error_msg ? `\nErro:\n${log.error_msg}` : ''
        ].join('\n');

        let modal = document.getElementById('webhookLogDetailModal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'webhookLogDetailModal';
            modal.style.cssText = [
                'display:none',
                'position:fixed',
                'inset:0',
                'z-index:9999',
                'align-items:center',
                'justify-content:center',
                'padding:24px',
                'background:rgba(15,23,42,.62)',
                'backdrop-filter:blur(3px)'
            ].join(';');
            modal.innerHTML = `
                <div style="width:min(920px, calc(100vw - 48px));max-height:calc(100vh - 48px);background:#ffffff;border-radius:10px;box-shadow:0 24px 70px rgba(15,23,42,.30);display:flex;flex-direction:column;overflow:hidden;">
                    <div style="display:flex;align-items:center;gap:12px;min-height:58px;padding:14px 18px;border-bottom:1px solid #e5edf5;background:#f8fafc;">
                        <span class="material-symbols-outlined">data_object</span>
                        <h3 style="margin:0;flex:1;font-size:18px;color:#0f172a;">Detalhe do recebimento</h3>
                        <button type="button" data-webhook-log-close style="width:36px;height:36px;border:1px solid #dbe4ef;border-radius:8px;background:#fff;color:#0f172a;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;">
                            <span class="material-symbols-outlined">close</span>
                        </button>
                    </div>
                    <div style="padding:16px;background:#ffffff;overflow:hidden;">
                        <pre id="webhookLogDetailContent" style="height:min(68vh, 640px);margin:0;overflow:auto;white-space:pre-wrap;word-break:break-word;background:#0f172a;color:#e5edf8;border-radius:8px;padding:16px;font:12px/1.55 Consolas, 'Courier New', monospace;"></pre>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
            modal.addEventListener('click', (event) => {
                if (event.target === modal || event.target.closest('[data-webhook-log-close]')) {
                    modal.style.display = 'none';
                }
            });
        }
        document.getElementById('webhookLogDetailContent').textContent = content;
        modal.style.display = 'flex';
    };
    window.retryWebhookLog = function(logId) {
        confirmDialog({ type: 'warning', title: 'Reprocessar webhook', message: 'Tentará reprocessar este log com o payload original. Continuar?' })
            .then(confirmed => {
                if (!confirmed) return;
                const fd = new FormData();
                fd.append('action', 'retry');
                fd.append('log_id', logId);
                fd.append('csrf_token', CSRF);
                fetch(LOGS, { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(d => {
                        if (d.success) { loadLogs(); showToast(`Reprocessado: ${d.new_status}`, 'success'); }
                        else showToast(d.message || 'Erro ao reprocessar.', 'error');
                    });
            });
    };

    function pruneLogs() {
        confirmDialog({
            type: 'warning',
            title: 'Limpar logs antigos',
            message: 'Logs com mais de 90 dias serão excluídos permanentemente.',
        }).then(confirmed => {
            if (!confirmed) return;
            const fd = new FormData();
            fd.append('action', 'prune');
            fd.append('days', '90');
            fd.append('csrf_token', CSRF);
            fetch(LOGS, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.success) { loadLogs(); showToast(`${d.deleted} logs removidos.`, 'success'); }
                    else showToast(d.message || 'Erro.', 'error');
                });
        });
    }

    // â”€â”€â”€ Painel SGH Boleto â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    const SGH_API = 'includes/api/admin/admin_sgh_boleto_panel.php';

    function loadSgh() {
        const params = new URLSearchParams({
            search: document.getElementById('sghSearch')?.value || '',
            from:   document.getElementById('sghFrom')?.value || '',
            to:     document.getElementById('sghTo')?.value || '',
            page:   sghPage,
        });
        fetch(`${SGH_API}?${params}`)
            .then(r => r.json())
            .then(d => {
                if (!d.success) return;
                renderSgh(d.rows || [], d.total || 0, d.pages || 1);
            })
            .catch(() => {});
    }

    function exportSghCsv() {
        const params = new URLSearchParams({
            search: document.getElementById('sghSearch')?.value || '',
            from:   document.getElementById('sghFrom')?.value || '',
            to:     document.getElementById('sghTo')?.value || '',
            export: 'csv',
        });
        window.location.href = `${SGH_API}?${params}`;
    }

    function renderSgh(rows, total, pages) {
        const tbody = document.getElementById('sghBoletoBody');
        if (!tbody) return;
        document.getElementById('sghTotal').textContent = total + ' registros';
        document.getElementById('btnSghPrev').disabled  = sghPage <= 1;
        document.getElementById('btnSghNext').disabled  = sghPage >= pages;
        document.getElementById('sghPage').textContent  = `Pág. ${sghPage}/${pages}`;

        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="10"><div class="empty-state"><span class="material-symbols-outlined">receipt</span><p>Nenhum registro encontrado.</p></div></td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => `<tr>
            <td>${escapeHtml(r.created_at || '')}</td>
            <td>${escapeHtml(r.contrato || '-')}</td>
            <td>${escapeHtml(r.nome || '-')}</td>
            <td>${escapeHtml(r.cpf || '-')}</td>
            <td>${escapeHtml(r.telefone || '-')}</td>
            <td>${escapeHtml(r.cidade || '-')}</td>
            <td>${escapeHtml(r.numero_prestacao || '-')}</td>
            <td>${escapeHtml(r.rec1 || '-')}</td>
            <td>${escapeHtml(r.rec2 || '-')}</td>
            <td>${escapeHtml(r.origem_ip || '-')}</td>
        </tr>`).join('');
    }

    // â”€â”€â”€ Utilidades â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    function slugify(text) {
        return text.toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    function escapeHtml(str) {
        if (window.escapeHtml) return window.escapeHtml(str);
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function copyText(value, message) {
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(value).then(() => showToast(message || 'Copiado.', 'success'));
            return;
        }
        const input = document.createElement('textarea');
        input.value = value;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        input.remove();
        showToast(message || 'Copiado.', 'success');
    }

    function showTextModal(title, content) {
        let modal = document.getElementById('webhookTextModal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'webhookTextModal';
            modal.style.cssText = 'display:none;position:fixed;inset:0;z-index:10000;align-items:center;justify-content:center;padding:24px;background:rgba(15,23,42,.62);backdrop-filter:blur(3px)';
            modal.innerHTML = `
                <div style="width:min(880px, calc(100vw - 48px));max-height:calc(100vh - 48px);background:#fff;border-radius:10px;box-shadow:0 24px 70px rgba(15,23,42,.30);display:flex;flex-direction:column;overflow:hidden;">
                    <div style="display:flex;align-items:center;gap:12px;min-height:58px;padding:14px 18px;border-bottom:1px solid #e5edf5;background:#f8fafc;">
                        <span class="material-symbols-outlined">webhook</span>
                        <h3 id="webhookTextModalTitle" style="margin:0;flex:1;font-size:18px;color:#0f172a;"></h3>
                        <button type="button" data-webhook-text-copy style="height:36px;border:1px solid #dbe4ef;border-radius:8px;background:#fff;color:#0f172a;display:inline-flex;align-items:center;gap:6px;padding:0 10px;cursor:pointer;">
                            <span class="material-symbols-outlined">content_copy</span> Copiar
                        </button>
                        <button type="button" data-webhook-text-close style="width:36px;height:36px;border:1px solid #dbe4ef;border-radius:8px;background:#fff;color:#0f172a;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;">
                            <span class="material-symbols-outlined">close</span>
                        </button>
                    </div>
                    <div style="padding:16px;background:#ffffff;overflow:hidden;">
                        <pre id="webhookTextModalContent" style="height:min(68vh, 620px);margin:0;overflow:auto;white-space:pre-wrap;word-break:break-word;background:#0f172a;color:#e5edf8;border-radius:8px;padding:16px;font:12px/1.55 Consolas, 'Courier New', monospace;"></pre>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
            modal.addEventListener('click', (event) => {
                if (event.target === modal || event.target.closest('[data-webhook-text-close]')) {
                    modal.style.display = 'none';
                }
                if (event.target.closest('[data-webhook-text-copy]')) {
                    copyText(document.getElementById('webhookTextModalContent')?.textContent || '', 'Instruções copiadas.');
                }
            });
        }
        document.getElementById('webhookTextModalTitle').textContent = title;
        document.getElementById('webhookTextModalContent').textContent = content;
        modal.style.display = 'flex';
    }

    function showToast(msg, type) {
        if (window.showToast) window.showToast(msg, type);
    }

    function confirmDialog(opts) {
        if (window.confirmDialog) return window.confirmDialog(opts);
        return Promise.resolve(confirm(opts.message));
    }

    document.addEventListener('DOMContentLoaded', init);
})();

