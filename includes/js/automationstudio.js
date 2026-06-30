(function () {
    'use strict';

    var NODE_WIDTH = 236;
    var NODE_HEIGHT = 86;
    var NODE_GAP = 310;
    var NODE_START_X = 70;
    var NODE_START_Y = 110;

    var state = {
        catalog: [],
        catalogQuery: '',
        catalogFilter: 'all',
        flows: [],
        nodes: [],
        edges: [],
        selected: null,
        selectedNodes: [],
        dragging: null,
        catalogDrag: null,
        edgeFrame: null,
        zoom: 1,
        contextMenu: null,
        historyPast: [],
        historyFuture: [],
        theme: 'light',
        execution: { running: false, nodeStatus: {}, edgeStatus: {}, logs: [] },
        permissions: null,
        schemaReport: null,
        flowVersions: [],
        canvasPan: null,
        spacePan: false
    };

    function qs(selector) {
        return document.querySelector(selector);
    }

    function qsa(selector) {
        return Array.prototype.slice.call(document.querySelectorAll(selector));
    }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char];
        });
    }

    function toast(message, type) {
        if (window.showToast) {
            window.showToast(message, type || 'info');
            return;
        }
        console.log(message);
    }

    function api(action, payload) {
        var form = new FormData();
        form.append('csrf_token', window.CSRF_TOKEN || '');
        form.append('action', action);
        form.append('payload', JSON.stringify(payload || {}));

        return fetch('includes/api/automationstudio.php', {
            method: 'POST',
            body: form,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().catch(function () {
                throw new Error('Resposta invalida da API (' + response.status + ').');
            });
        }).then(function (json) {
            if (!json.success) {
                var error = new Error(json.message || 'Falha na API');
                error.correlationId = json.correlation_id || '';
                throw error;
            }
            return json;
        });
    }

    function init() {
        initTheme();
        bindTabs();
        bindActions();
        bindKeyboardShortcuts();
        bindCanvasDrag();
        bindCatalogDrop();
        bindCanvasWheelZoom();
        bindCanvasContextMenu();
        bindCanvasPan();
        bindZoomInput();
        bindImportInput();
        collapseDefaultRails();
        setZoom(1, { silent: true });
        loadAll();
    }


    function initTheme() {
        applyTheme('light', { silent: true, persist: false });
    }

    function ensureThemeToggle() {}

    function toggleTheme() {
        applyTheme(state.theme === 'dark' ? 'light' : 'dark');
    }

    function applyTheme(theme, options) {
        state.theme = theme === 'dark' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-as-theme', state.theme);
        document.body.classList.toggle('as-theme-dark', state.theme === 'dark');
        document.body.classList.toggle('as-theme-light', state.theme !== 'dark');
        if (!options || options.persist !== false) {
            try { localStorage.setItem('automationstudio.theme', state.theme); } catch (error) {}
        }
        updateThemeToggle();
        if (!options || !options.silent) {
            toast(state.theme === 'dark' ? 'Modo escuro ativado.' : 'Modo claro ativado.', 'success');
        }
        window.setTimeout(function () {
            renderEdges();
            renderFlowInspector();
        }, 40);
    }

    function updateThemeToggle() {}

    function bindTabs() {
        qsa('.as-tab').forEach(function (button) {
            button.addEventListener('click', function () {
                qsa('.as-tab').forEach(function (item) {
                    item.classList.remove('active');
                });
                qsa('.as-panel').forEach(function (panel) {
                    panel.classList.remove('active');
                });
                button.classList.add('active');
                qs('#as-' + button.dataset.tab).classList.add('active');
            });
        });
    }

    function bindActions() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-action]');
            if (!button) {
                return;
            }

            var action = button.dataset.action;
            if (action === 'refresh') {
                loadAll();
            }
            if (action === 'new-flow') {
                newFlow();
            }
            if (action === 'save-flow') {
                saveFlow(false);
            }
            if (action === 'save-block') {
                saveBlock();
            }
            if (action === 'publish-flow') {
                saveFlow(true);
            }
            if (action === 'validate-flow') {
                validateFlow();
            }
            if (action === 'execute-flow') {
                executeFlow();
            }
            if (action === 'execute-selected-node') {
                executeSelectedNodeTrace();
            }
            if (action === 'import-flow') {
                var importInput = qs('#as-flow-import');
                if (importInput) { importInput.click(); }
            }
            if (action === 'apply-node') {
                applyNode();
            }
            if (action === 'delete-node') {
                deleteNode();
            }
            if (action === 'toggle-node-disabled') {
                toggleNodeDisabled();
            }
            if (action === 'toggle-flows') {
                toggleFlows();
            }
            if (action === 'toggle-properties') {
                toggleProperties();
            }
            if (action === 'auto-layout') {
                autoLayout();
            }
            if (action === 'duplicate-node') {
                duplicateSelection();
            }
            if (action === 'export-flow') {
                exportFlowJson();
            }
            if (action === 'fit-workflow') {
                fitWorkflow();
            }
            if (action === 'undo-flow') {
                undoFlow();
            }
            if (action === 'redo-flow') {
                redoFlow();
            }
            if (action === 'template-password-reset') {
                applyTemplate('password_reset');
            }
            if (action === 'template-ticket-triage') {
                applyTemplate('ticket_triage');
            }
            if (action === 'zoom-out') {
                setZoom(state.zoom - 0.1);
            }
            if (action === 'zoom-in') {
                setZoom(state.zoom + 0.1);
            }
            if (action === 'zoom-reset') {
                setZoom(1);
            }
        });
    }

    function bindKeyboardShortcuts() {
        document.addEventListener('keydown', function (event) {
            if (!isFlowEditorActive()) {
                return;
            }
            if (isTypingTarget(event.target)) {
                return;
            }
            if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 'a') {
                event.preventDefault();
                state.selectedNodes = state.nodes.map(function (node) { return node.id; });
                state.selected = state.selectedNodes[0] || null;
                renderCanvas();
                toast(state.selectedNodes.length + ' nos selecionados.', 'info');
                return;
            }
            if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 'z') {
                event.preventDefault();
                undoFlow();
                return;
            }
            if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 'y') {
                event.preventDefault();
                redoFlow();
                return;
            }
            if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 'd') {
                event.preventDefault();
                duplicateSelection();
                return;
            }
            if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 'l') {
                event.preventDefault();
                autoLayout();
                return;
            }
            if (event.key === 'Backspace' || event.key === 'Delete') {
                if (state.selected) {
                    event.preventDefault();
                    deleteNode();
                }
            }
            if ((event.ctrlKey || event.metaKey) && (event.key === '+' || event.key === '=')) {
                event.preventDefault();
                setZoom(state.zoom + 0.1);
            }
            if ((event.ctrlKey || event.metaKey) && event.key === '-') {
                event.preventDefault();
                setZoom(state.zoom - 0.1);
            }
            if ((event.ctrlKey || event.metaKey) && event.key === '0') {
                event.preventDefault();
                setZoom(1);
            }
        });
    }


    function bindConnectionPointer() {
        document.addEventListener('click', function (event) {
            if (!state.connecting || !isFlowEditorActive()) {
                return;
            }
            if (event.target.closest('.as-node-port')) {
                return;
            }
            if (event.target.closest('.as-toolbar') || event.target.closest('.as-properties') || event.target.closest('.as-catalog')) {
                return;
            }
            state.connecting = null;
            renderCanvas();
            toast('Conexao cancelada.', 'info');
        });
    }
    function bindCanvasContextMenu() {
        var canvas = qs('#as-canvas');
        if (!canvas) { return; }
        canvas.addEventListener('contextmenu', function (event) {
            if (!isFlowEditorActive()) { return; }
            var nodeEl = event.target.closest('.as-node');
            event.preventDefault();
            if (nodeEl && nodeEl.dataset.nodeId) {
                selectNode(nodeEl.dataset.nodeId, event.ctrlKey || event.metaKey || event.shiftKey);
            }
            state.contextMenu = {
                x: event.clientX,
                y: event.clientY,
                canvasX: event.clientX,
                canvasY: event.clientY,
                nodeId: nodeEl ? nodeEl.dataset.nodeId : null
            };
            renderCanvas();
        });
        document.addEventListener('click', function (event) {
            var action = event.target.closest('[data-context-action]');
            if (action) {
                handleContextAction(action.dataset.contextAction);
                return;
            }
            if (!event.target.closest('.as-context-menu')) {
                closeContextMenu();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { closeContextMenu(); }
        });
    }

    function bindCanvasWheelZoom() {
        var canvas = qs('#as-canvas');
        if (!canvas) {
            return;
        }
        canvas.addEventListener('wheel', function (event) {
            if (!isFlowEditorActive()) {
                return;
            }
            event.preventDefault();
            var direction = event.deltaY > 0 ? -1 : 1;
            setZoom(state.zoom + (direction * 0.08), { focusEvent: event });
        }, { passive: false });
    }

    function bindZoomInput() {
        var input = qs('#as-zoom-input');
        if (!input) {
            return;
        }
        input.addEventListener('input', function () {
            setZoom(Number(input.value) / 100);
        });
    }


    function bindImportInput() {
        var input = qs('#as-flow-import');
        if (!input) { return; }
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            if (!file) { return; }
            var reader = new FileReader();
            reader.onload = function () {
                try { importFlowJson(JSON.parse(String(reader.result || '{}'))); }
                catch (error) { toast('JSON inválido para importação.', 'error'); }
                input.value = '';
            };
            reader.readAsText(file, 'UTF-8');
        });
    }

    function flowSnapshot() {
        return {
            nodes: JSON.parse(JSON.stringify(state.nodes || [])),
            edges: JSON.parse(JSON.stringify(state.edges || [])),
            selected: state.selected,
            selectedNodes: (state.selectedNodes || []).slice()
        };
    }

    function restoreFlowSnapshot(snapshot) {
        if (!snapshot) { return; }
        state.nodes = JSON.parse(JSON.stringify(snapshot.nodes || []));
        state.edges = JSON.parse(JSON.stringify(snapshot.edges || []));
        state.selected = snapshot.selected || null;
        state.selectedNodes = (snapshot.selectedNodes || []).slice();
        clearExecutionState();
        closeContextMenu(true);
        renderCanvas();
    }

    function pushHistory(label, snapshot) {
        snapshot = snapshot || flowSnapshot();
        snapshot.label = label || 'alteracao';
        state.historyPast.push(snapshot);
        if (state.historyPast.length > 60) {
            state.historyPast.shift();
        }
        state.historyFuture = [];
        renderWorkflowStatus();
        renderFlowInspector();
        renderContextMenu();
    }

    function undoFlow() {
        if (!state.historyPast.length) {
            toast('Nada para desfazer.', 'info');
            return;
        }
        var current = flowSnapshot();
        current.label = 'redo';
        state.historyFuture.push(current);
        restoreFlowSnapshot(state.historyPast.pop());
        toast('Alteracao desfeita.', 'success');
    }

    function redoFlow() {
        if (!state.historyFuture.length) {
            toast('Nada para refazer.', 'info');
            return;
        }
        var current = flowSnapshot();
        current.label = 'undo';
        state.historyPast.push(current);
        restoreFlowSnapshot(state.historyFuture.pop());
        toast('Alteracao refeita.', 'success');
    }

    function closeContextMenu(silent) {
        if (!state.contextMenu) { return; }
        state.contextMenu = null;
        if (!silent) { renderContextMenu(); }
    }

    function importFlowJson(json) {
        var flow = json.flow || json.flow_json || json;
        if (!flow || !Array.isArray(flow.nodes)) { throw new Error('JSON sem nodes.'); }
        if (flow.nodes.length > 200) { throw new Error('Fluxo muito grande para importar com segurança.'); }
        pushHistory('importar fluxo');
        var known = {};
        state.nodes = flow.nodes.map(function (raw) {
            var node = Object.assign({}, raw || {});
            node.id = String(node.id || id()).slice(0, 120);
            node.type = String(node.type || 'control.success');
            node.position = node.position || { x: NODE_START_X, y: NODE_START_Y };
            node.position.x = snap(Math.max(16, Number(node.position.x || NODE_START_X)));
            node.position.y = snap(Math.max(16, Number(node.position.y || NODE_START_Y)));
            node.config = (node.config && typeof node.config === 'object' && !Array.isArray(node.config)) ? node.config : {};
            known[node.id] = true;
            return node;
        });
        state.edges = Array.isArray(flow.edges) ? normalizeEdges(flow.edges).filter(function (edge) { return known[edge.from] && known[edge.to]; }) : [];
        qs('#as-flow-id').value = '0';
        qs('#as-flow-name').value = json.name || (flow.meta && flow.meta.name) || 'Fluxo importado';
        clearExecutionState();
        clearSelection();
        renderCanvas();
        toast('Fluxo importado via JSON.', 'success');
    }

    function bindCanvasDrag() {
        document.addEventListener('pointermove', function (event) {
            if (!state.dragging) {
                return;
            }

            var canvas = qs('#as-canvas');
            var node = findNode(state.dragging.id);
            if (!canvas || !node) {
                return;
            }

            var rect = canvas.getBoundingClientRect();
            var nextX = snap(Math.max(16, ((event.clientX - rect.left + canvas.scrollLeft) / state.zoom) - state.dragging.offsetX));
            var nextY = snap(Math.max(16, ((event.clientY - rect.top + canvas.scrollTop) / state.zoom) - state.dragging.offsetY));
            var dx = nextX - (node.position.x || 0);
            var dy = nextY - (node.position.y || 0);

            selectedIdsForMove(node.id).forEach(function (nodeId) {
                var item = findNode(nodeId);
                if (!item) { return; }
                item.position.x = snap(Math.max(16, (item.position.x || 0) + dx));
                item.position.y = snap(Math.max(16, (item.position.y || 0) + dy));
                var element = canvas.querySelector('[data-node-id="' + cssEsc(item.id) + '"]');
                if (element) {
                    element.style.left = item.position.x + 'px';
                    element.style.top = item.position.y + 'px';
                }
            });
            state.dragging.moved = true;
            scheduleRenderEdges();
        });

        document.addEventListener('pointerup', function () {
            if (!state.dragging) {
                return;
            }
            if (state.dragging.moved) {
                pushHistory('mover no', state.dragging.snapshot);
            }
            state.dragging = null;
            document.body.classList.remove('as-is-dragging');
        });
    }


    function bindCanvasPan() {
        document.addEventListener('keydown', function (event) {
            if (!isFlowEditorActive() || isTypingTarget(event.target) || event.code !== 'Space') { return; }
            state.spacePan = true;
            document.body.classList.add('as-space-pan');
            event.preventDefault();
        });
        document.addEventListener('keyup', function (event) {
            if (event.code !== 'Space') { return; }
            state.spacePan = false;
            document.body.classList.remove('as-space-pan');
        });
        document.addEventListener('pointerdown', function (event) {
            var canvas = qs('#as-canvas');
            if (!canvas || !isFlowEditorActive()) { return; }
            if (!canvas.contains(event.target)) { return; }
            if (event.target.closest('.as-node, .as-node-port, .as-context-menu, button, input, textarea, select')) { return; }
            var shouldPan = event.button === 1 || (state.spacePan && event.button === 0);
            if (!shouldPan) { return; }
            event.preventDefault();
            state.canvasPan = { x: event.clientX, y: event.clientY, left: canvas.scrollLeft, top: canvas.scrollTop };
            document.body.classList.add('as-canvas-panning');
        });
        document.addEventListener('pointermove', function (event) {
            if (!state.canvasPan) { return; }
            var canvas = qs('#as-canvas');
            if (!canvas) { return; }
            canvas.scrollLeft = state.canvasPan.left - (event.clientX - state.canvasPan.x);
            canvas.scrollTop = state.canvasPan.top - (event.clientY - state.canvasPan.y);
        });
        document.addEventListener('pointerup', function () {
            if (!state.canvasPan) { return; }
            state.canvasPan = null;
            document.body.classList.remove('as-canvas-panning');
        });
        document.addEventListener('pointercancel', function () {
            if (!state.canvasPan) { return; }
            state.canvasPan = null;
            document.body.classList.remove('as-canvas-panning');
        });
    }


    function bindCatalogDrop() {
        var canvas = qs('#as-canvas');
        if (!canvas) {
            return;
        }
        canvas.addEventListener('dragover', function (event) {
            var type = state.catalogDrag || (event.dataTransfer && (event.dataTransfer.getData('application/x-automation-node') || event.dataTransfer.getData('text/plain')));
            if (!type) { return; }
            event.preventDefault();
            if (event.dataTransfer) { event.dataTransfer.dropEffect = 'copy'; }
            canvas.classList.add('is-drop-ready');
        });
        canvas.addEventListener('dragleave', function (event) {
            if (!canvas.contains(event.relatedTarget)) {
                canvas.classList.remove('is-drop-ready');
            }
        });
        canvas.addEventListener('drop', function (event) {
            var type = state.catalogDrag || (event.dataTransfer && (event.dataTransfer.getData('application/x-automation-node') || event.dataTransfer.getData('text/plain')));
            if (!type) { return; }
            event.preventDefault();
            canvas.classList.remove('is-drop-ready');
            var rect = canvas.getBoundingClientRect();
            var x = ((event.clientX - rect.left + canvas.scrollLeft) / state.zoom) - Math.round(NODE_WIDTH / 2);
            var y = ((event.clientY - rect.top + canvas.scrollTop) / state.zoom) - Math.round(NODE_HEIGHT / 2);
            state.catalogDrag = null;
            addNodeAt(type, x, y);
        });
    }
    function loadAll() {
        if (!window.AUTOMATION_SCHEMA_READY) {
            qs('#as-dashboard').innerHTML = '<div class="as-card"><strong>Migration pendente</strong><span>Aplique database/migrations/20260625_automationstudio.sql.</span></div>';
            return;
        }

        Promise.all([
            api('dashboard'),
            api('catalog'),
            api('flows'),
            api('connections'),
            api('executions'),
            api('permissions'),
            api('schema_report')
        ]).then(function (responses) {
            renderDashboard(responses[0].data);
            state.catalog = mergeVirtualBlocks(responses[1].data || []);
            state.flows = responses[2].data || [];
            renderCatalog();
            renderBlocks();
            renderFlows();
            renderConnections(responses[3].data || []);
            renderExecutions(responses[4].data || []);
            state.permissions = responses[5].data || null;
            state.schemaReport = responses[6].data || null;
            renderSecurityPanel();
            if (!state.nodes.length) {
                newFlow();
            }
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }


    function mergeVirtualBlocks(rows) {
        var merged = rows.slice();
        var found = {};
        merged.forEach(function (block) { found[block.code] = true; });
        virtualBlocks().forEach(function (block) {
            if (!found[block.code]) { merged.push(block); }
        });
        return merged;
    }

    function virtualBlocks() {
        return [
            { code: 'trigger.cronos', name: 'Cronos / Agendamento', category: 'trigger', provider: 'core', icon: 'schedule' },
            { code: 'control.delay', name: 'Delay / Aguardar', category: 'control', provider: 'core', icon: 'timer' },
            { code: 'control.branch', name: 'Bifurcação lógica', category: 'control', provider: 'core', icon: 'call_split' },
            { code: 'human.approval', name: 'Aprovação humana TI', category: 'approval', provider: 'cohab', icon: 'approval' },
            { code: 'cohab.camg_guard', name: 'Guard CAMG', category: 'security', provider: 'cohab', icon: 'policy' },
            { code: 'cohab.secret_mask', name: 'Mascarar dados sensiveis', category: 'security', provider: 'cohab', icon: 'shield_lock' },
            { code: 'cohab.audit_note', name: 'Nota de auditoria', category: 'governance', provider: 'cohab', icon: 'fact_check' },
            { code: 'glpi.ticket_assume', name: 'Assumir chamado (N8n)', category: 'ticket', provider: 'glpi', icon: 'support_agent' },
            { code: 'glpi.ticket_reply', name: 'Responder chamado (N8n)', category: 'ticket', provider: 'glpi', icon: 'forum' },
            { code: 'glpi.ticket_status', name: 'Alterar status (N8n)', category: 'ticket', provider: 'glpi', icon: 'published_with_changes' },
            { code: 'glpi.ticket_close', name: 'Fechar chamado (N8n)', category: 'ticket', provider: 'glpi', icon: 'task_alt' },
            { code: 'glpi.ticket_triage', name: 'Triagem inteligente GLPI', category: 'ticket', provider: 'glpi', icon: 'rule_settings' },
            { code: 'http.internal_webhook', name: 'Webhook interno seguro', category: 'integration', provider: 'cohab', icon: 'webhook' }
        ];
    }

    function renderDashboard(data) {
        data = data || {};
        var actor = data.automation_user || null;
        var health = [
            { icon: 'database', label: 'Schema', value: data.schema_ready ? 'Pronto' : 'Pendente', tone: data.schema_ready ? 'success' : 'error' },
            { icon: 'smart_toy', label: 'Usuario robo', value: actor ? (actor.nome || 'N8n') : 'Nao vinculado', tone: actor ? 'success' : 'error' },
            { icon: 'security', label: 'Guardrails', value: (data.guardrails || []).length || 0, tone: 'control' },
            { icon: 'deployed_code', label: 'Blocos', value: data.catalog_total || state.catalog.length || 0, tone: 'default' }
        ];
        qs('#as-dashboard').innerHTML =
            '<div class="as-command-center as-card">' +
                '<div><span class="as-form-eyebrow">Centro de orquestração</span><h2>Automação Studio</h2><p>Operação visual inspirada no n8n, com execução auditável pelo usuário N8n, guardrails CAMG e ações nativas de chamados GLPI.</p></div>' +
                '<div class="as-command-actions"><button type="button" class="as-btn as-btn-primary" data-action="new-flow"><span class="material-symbols-outlined">account_tree</span>Novo fluxo</button><button type="button" class="as-btn as-btn-secondary" data-action="template-password-reset"><span class="material-symbols-outlined">bolt</span>Senha AD</button><button type="button" class="as-btn as-btn-secondary" data-action="template-ticket-triage"><span class="material-symbols-outlined">rule_settings</span>Triagem GLPI</button></div>' +
            '</div>' +
            '<div class="as-kpis">' +
                kpiCard('account_tree', data.published_flows || 0, 'Fluxos publicados', 'trigger') +
                kpiCard('edit_square', data.draft_flows || 0, 'Rascunhos', 'control') +
                kpiCard('bolt', data.executions_24h || 0, 'Execucoes em 24h', 'http') +
                kpiCard('verified', (data.success_rate || 0) + '%', 'Sucesso em 7 dias', 'success') +
                kpiCard('lan', data.active_connections || 0, 'Conexoes ativas', 'ad') +
            '</div>' +
            '<div class="as-health-grid">' + health.map(healthCard).join('') + '</div>' +
            '<div class="as-grid"><div class="as-card as-data-card"><h3><span class="material-symbols-outlined">warning</span>Ultimas falhas</h3>' +
                list((data.last_failures || []).map(function (item) { return '#' + item.id + ' ' + (item.error_message || item.result_summary || 'Falha'); })) +
            '</div><div class="as-card as-data-card"><h3><span class="material-symbols-outlined">analytics</span>Blocos mais usados</h3>' +
                list((data.top_blocks || []).map(function (item) { return item.node_code + ' (' + item.total + ')'; })) +
            '</div><div class="as-card as-data-card"><h3><span class="material-symbols-outlined">policy</span>Regras exclusivas</h3>' +
                list(data.guardrails || ['N8n assume e fecha chamados', 'CAMG nunca e bloqueado/desativado', 'Segredos sao mascarados nos logs']) +
            '</div></div>';
    }

    function renderSecurityPanel() {
        var data = state.permissions || {};
        var schema = state.schemaReport || {};
        var target = qs('#as-dashboard');
        if (!target) { return; }
        var caps = data.current || {};
        var capItems = [
            ['Editar', caps.can_edit],
            ['Publicar', caps.can_publish],
            ['Executar', caps.can_execute],
            ['Ver logs', caps.can_view_logs],
            ['Credenciais', caps.can_manage_credentials],
            ['Rollback', caps.can_rollback]
        ];
        target.insertAdjacentHTML('beforeend',
            '<div class="as-grid as-security-grid">' +
            '<div class="as-card as-data-card"><h3><span class="material-symbols-outlined">admin_panel_settings</span>Permissões do perfil</h3><p>Perfil atual: <strong>' + esc((data.current && data.current.label) || data.profile || '-') + '</strong></p><div class="as-permission-chips">' + capItems.map(function (item) { return '<span class="as-status-pill ' + (item[1] ? 'is-active' : 'is-muted') + '">' + esc(item[0]) + '</span>'; }).join('') + '</div></div>' +
            '<div class="as-card as-data-card"><h3><span class="material-symbols-outlined">database</span>Validação de migrations</h3><p>' + (schema.ok ? 'Schema da fase 6 pronto.' : 'Atenção: há migration pendente.') + '</p>' + (schema.migration_required ? '<code>' + esc(schema.migration_required) + '</code>' : '') + list([].concat(schema.missing_tables || [], schema.missing_columns || [], schema.connection_type_enum_ready ? [] : ['ENUM de tipos de conexão precisa da fase 6'])) + '</div>' +
            '<div class="as-card as-data-card"><h3><span class="material-symbols-outlined">encrypted</span>Cofre interno</h3><p>Senhas e tokens ficam somente no backend em <code>password_encrypted</code>; o front recebe apenas <code>has_password</code> e máscara.</p></div>' +
            '</div>');
    }

    function healthCard(item) {
        return '<div class="as-health-card as-tone-' + esc(item.tone || 'default') + '"><span class="material-symbols-outlined">' + esc(item.icon) + '</span><small>' + esc(item.label) + '</small><strong>' + esc(item.value) + '</strong></div>';
    }
    function kpiCard(icon, value, label, tone) {
        return '<div class="as-card as-kpi as-tone-' + esc(tone || 'default') + '"><span class="as-kpi-icon material-symbols-outlined">' + esc(icon) + '</span><strong>' + esc(value) + '</strong><small>' + label + '</small></div>';
    }
    function list(items) {
        return items.length ? '<ul><li>' + items.map(esc).join('</li><li>') + '</li></ul>' : '<p class="as-empty">Sem dados.</p>';
    }

    function renderConnections(rows) {
        rows = rows || [];
        var active = rows.filter(function (row) { return row.is_active == 1; }).length;
        qs('#as-connections').innerHTML = '<div class="as-connections-page">' +
            '<div class="as-conn-summary">' +
                connectionSummaryCard('lan', rows.length, 'Conexoes cadastradas', 'default') +
                connectionSummaryCard('check_circle', active, 'Ativas', 'success') +
                connectionSummaryCard('shield_lock', rows.filter(function (row) { return row.type === 'ad'; }).length, 'Active Directory', 'ad') +
                connectionSummaryCard('terminal', rows.filter(function (row) { return row.type === 'linux_executor'; }).length, 'Executores Linux', 'linux') +
            '</div>' +
            '<form class="as-conn-form" id="as-conn-form">' +
                '<div class="as-conn-form-head"><div><span class="as-form-eyebrow">Cadastro seguro</span><h3>Nova conexao tecnica</h3><p>Use codigos curtos e ambientes separados para manter os fluxos previsiveis em HML, DEV e producao.</p></div><span class="as-conn-lock material-symbols-outlined">encrypted</span></div>' +
                '<div class="as-conn-section"><h4><span class="material-symbols-outlined">badge</span>Identificacao</h4><label>Nome<input name="name" placeholder="Ex.: AD COHAB HML"></label><label>Codigo<input name="code" placeholder="Ex.: ad_cohab_hml"></label><label>Tipo<select name="type"><option value="ad">Active Directory</option><option value="glpi">GLPI local</option><option value="linux_executor">Executor Linux</option><option value="http_api">HTTP/API</option><option value="sgh">SGH</option><option value="whatsapp">WhatsApp</option><option value="n8n">n8n</option><option value="custom">Custom</option></select></label></div>' +
                '<div class="as-conn-section"><h4><span class="material-symbols-outlined">dns</span>Endpoint</h4><label>Ambiente<select name="environment"><option value="hml">HML</option><option value="prod">Producao</option><option value="dev">DEV</option></select></label><label>Host<input name="host" placeholder="servidor, IP ou URL"></label><label>Porta<input name="port" placeholder="389, 636, 22, 443"></label><label>Dominio<input name="domain_name" placeholder="dominio.local"></label></div>' +
                '<div class="as-conn-section"><h4><span class="material-symbols-outlined">key</span>Credenciais</h4><label>Usuario tecnico<input name="username" placeholder="svc_automacao"></label><label>Senha tecnica<input name="password" type="password" placeholder="Mantida mascarada"></label><label class="as-switch"><input name="is_active" type="checkbox" checked><span></span><strong>Conexao ativa</strong></label></div>' +
                '<div class="as-conn-actions"><span><span class="material-symbols-outlined">info</span>As senhas não sao exibidas depois do cadastro.</span><button type="submit" class="as-btn as-btn-primary"' + (!canManageCredentials() ? ' disabled title="Perfil sem permissao para credenciais"' : '') + '><span class="material-symbols-outlined">save</span>Salvar conexao</button></div>' +
            '</form>' +
            '<div class="as-conn-list as-card"><div class="as-conn-list-head"><div><span class="as-form-eyebrow">Inventario</span><h3>Conexoes disponiveis</h3></div><span class="as-badge neutral">' + esc(rows.length) + ' registro(s)</span></div>' + connectionTable(rows) + '</div>' +
            '</div>';

        qs('#as-conn-form').addEventListener('submit', function (event) {
            event.preventDefault();
            var payload = {};
            var form = event.target;
            new FormData(form).forEach(function (value, key) {
                payload[key] = value;
            });
            payload.is_active = form.elements.is_active.checked ? 1 : 0;
            api('save_connection', payload).then(function () {
                toast('Conexao salva.', 'success');
                loadAll();
            }).catch(function (error) {
                toast(error.message, 'error');
            });
        });
    }

    function connectionSummaryCard(icon, value, label, tone) {
        return '<div class="as-conn-summary-card as-tone-' + esc(tone || 'default') + '"><span class="material-symbols-outlined">' + esc(icon) + '</span><strong>' + esc(value) + '</strong><small>' + label + '</small></div>';
    }

    function connectionTable(rows) {
        if (!rows.length) {
            return '<div class="as-empty as-conn-empty"><span class="material-symbols-outlined">hub</span><strong>Nenhuma conexao cadastrada</strong><small>Cadastre uma conexao AD, Linux ou HTTP/API para usar nos fluxos.</small></div>';
        }
        return '<div class="as-conn-table-wrap"><table class="as-table as-conn-table"><thead><tr><th>Conexao</th><th>Tipo</th><th>Ambiente</th><th>Status</th><th>Teste</th></tr></thead><tbody>' + rows.map(function (row) {
            var tone = connectionTone(row.type);
            return '<tr><td><strong>' + esc(row.name || '-') + '</strong><small>' + esc(row.code || '-') + '</small></td><td><span class="as-type-pill as-tone-' + esc(tone) + '"><span class="material-symbols-outlined">' + esc(connectionIcon(row.type)) + '</span>' + esc(connectionTypeLabel(row.type)) + '</span></td><td><span class="as-env-pill">' + esc(String(row.environment || '-').toUpperCase()) + '</span></td><td><span class="as-status-pill ' + (row.is_active == 1 ? 'is-active' : 'is-muted') + '">' + (row.is_active == 1 ? 'Ativa' : 'Inativa') + '</span></td><td><button type="button" class="as-mini-action" data-action="test-connection" data-id="' + esc(row.id || 0) + '" title="Testar conexão"' + (!canManageCredentials() ? ' disabled' : '') + '><span class="material-symbols-outlined">network_check</span>' + esc(row.last_test_status || 'Testar') + '</button></td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    function canManageCredentials() {
        return !!(state.permissions && state.permissions.current && state.permissions.current.can_manage_credentials);
    }

    function canEditFlow() {
        return !!(state.permissions && state.permissions.current && state.permissions.current.can_edit);
    }

    function canPublishFlow() {
        return !!(state.permissions && state.permissions.current && state.permissions.current.can_publish);
    }

    function canExecuteFlow() {
        return !!(state.permissions && state.permissions.current && state.permissions.current.can_execute);
    }

    function applyPermissionState() {
        var caps = (state.permissions && state.permissions.current) || {};
        qsa('[data-action="save-flow"], [data-action="apply-node"], [data-action="delete-node"], [data-action="duplicate-node"], [data-action="auto-layout"], [data-action="import-flow"]').forEach(function (button) { button.disabled = !caps.can_edit; });
        qsa('[data-action="publish-flow"]').forEach(function (button) { button.disabled = !caps.can_publish; });
        qsa('[data-action="execute-flow"], [data-action="execute-selected-node"]').forEach(function (button) { button.disabled = !caps.can_execute; });
    }

    function connectionTone(type) {
        type = String(type || '').toLowerCase();
        if (type === 'ad') {
            return 'ad';
        }
        if (type === 'linux_executor') {
            return 'linux';
        }
        if (type === 'http_api') {
            return 'http';
        }
        return 'default';
    }

    function connectionIcon(type) {
        type = String(type || '').toLowerCase();
        if (type === 'ad') {
            return 'shield_person';
        }
        if (type === 'linux_executor') {
            return 'terminal';
        }
        if (type === 'http_api') {
            return 'webhook';
        }
        return 'settings_ethernet';
    }

    function testConnection(id) {
        if (!id) { return; }
        api('test_connection', { id: id }).then(function (response) {
            var data = response.data || {};
            toast(data.message || 'Teste concluido.', data.status === 'success' ? 'success' : (data.status === 'error' ? 'error' : 'warning'));
            loadAll();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function connectionTypeLabel(type) {
        type = String(type || '').toLowerCase();
        if (type === 'ad') {
            return 'Active Directory';
        }
        if (type === 'linux_executor') {
            return 'Executor Linux';
        }
        if (type === 'http_api') {
            return 'HTTP/API';
        }
        return 'Custom';
    }
    function renderBlocks() {
        var blocks = state.catalog || [];
        qs('#as-blocks').innerHTML = '<div class="as-blocks-page">' +
            '<div class="as-blocks-hero as-card"><div><span class="as-form-eyebrow">Biblioteca operacional</span><h3>Blocos disponiveis</h3><p>Componentes reutilizaveis para montar fluxos com gatilhos, identidade, chamados, execucao e integracoes internas.</p></div><div class="as-blocks-hero-actions"><button type="button" class="as-btn as-btn-primary" data-action="save-block"><span class="material-symbols-outlined">add_box</span>Salvar novo bloco</button><span class="as-blocks-hero-icon material-symbols-outlined">widgets</span></div></div>' +
            blockCreateForm() +
            '<div class="as-block-summary">' +
                blockSummaryCard('extension', blocks.length, 'Total de blocos', 'default') +
                blockSummaryCard('play_circle', countBlocksByTone(blocks, 'trigger'), 'Gatilhos', 'trigger') +
                blockSummaryCard('admin_panel_settings', countBlocksByTone(blocks, 'ad'), 'Identidade AD', 'ad') +
                blockSummaryCard('terminal', countBlocksByTone(blocks, 'linux'), 'Execução', 'linux') +
                blockSummaryCard('confirmation_number', countBlocksByTone(blocks, 'glpi'), 'Chamados', 'glpi') +
                blockSummaryCard('webhook', countBlocksByTone(blocks, 'http'), 'Integracoes', 'http') +
            '</div>' +
            '<div class="as-block-layout">' +
                '<div class="as-block-gallery">' + blocks.map(blockCard).join('') + '</div>' +
                '<div class="as-block-audit as-card"><div class="as-block-audit-head"><div><span class="as-form-eyebrow">Mapa tecnico</span><h3>Codigos do catalogo</h3></div><span class="as-badge neutral">' + esc(blocks.length) + ' item(s)</span></div>' + blockAuditTable(blocks) + '</div>' +
            '</div>' +
            '</div>';
    }

    function blockCreateForm() {
        return '<form class="as-block-create as-card" id="as-block-create-form">' +
            '<div class="as-block-create-head"><div><span class="as-form-eyebrow">Novo componente</span><h3>Adicionar bloco ao catalogo</h3><p>Depois de salvar, o bloco aparece no catalogo da aba Fluxos para ser arrastado ao workspace.</p></div><span class="material-symbols-outlined">add_box</span></div>' +
            '<div class="as-block-create-grid">' +
                '<label>Nome<input id="as-block-name" placeholder="Ex.: Enviar mensagem WhatsApp"></label>' +
                '<label>Codigo<input id="as-block-code" placeholder="Ex.: whatsapp.send_message"></label>' +
                '<label>Categoria<select id="as-block-category"><option value="action">Acao</option><option value="trigger">Gatilho</option><option value="condition">Condicao</option><option value="control">Controle</option><option value="integration">Integracao</option></select></label>' +
                '<label>Provider<input id="as-block-provider" value="custom" placeholder="custom, glpi, cohab, ad"></label>' +
                '<label>Icone Material<input id="as-block-icon" value="extension" placeholder="extension, webhook, key"></label>' +
                '<label class="as-block-switch"><input id="as-block-active" type="checkbox" checked><span></span><strong>Ativo no catalogo</strong></label>' +
                '<label class="as-block-wide">Descricao<textarea id="as-block-description" rows="3" placeholder="Explique para que este bloco serve."></textarea></label>' +
                '<label class="as-block-wide">Schema JSON<textarea id="as-block-schema" rows="5">{}</textarea></label>' +
                '<label class="as-block-wide">Saida JSON<textarea id="as-block-output-schema" rows="4">{}</textarea></label>' +
            '</div>' +
            '<div class="as-block-create-actions"><span><span class="material-symbols-outlined">info</span>Use codigos estaveis; eles serao usados como tipo do no no fluxo.</span><button type="button" class="as-btn as-btn-primary" data-action="save-block"><span class="material-symbols-outlined">save</span>Salvar bloco</button></div>' +
            '</form>';
    }

    function saveBlock() {
        var payload;
        try {
            payload = blockPayload();
        } catch (error) {
            toast(error.message, 'error');
            return;
        }
        api('save_block', payload).then(function () {
            toast('Bloco adicionado ao catalogo.', 'success');
            resetBlockForm();
            return loadAll();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function blockPayload() {
        var name = (qs('#as-block-name') && qs('#as-block-name').value || '').trim();
        var code = (qs('#as-block-code') && qs('#as-block-code').value || '').trim();
        if (!name || !code) { throw new Error('Informe nome e codigo do bloco.'); }
        return {
            name: name,
            code: code,
            category: qs('#as-block-category') ? qs('#as-block-category').value : 'action',
            provider: (qs('#as-block-provider') && qs('#as-block-provider').value || 'custom').trim(),
            icon: (qs('#as-block-icon') && qs('#as-block-icon').value || 'extension').trim(),
            description: (qs('#as-block-description') && qs('#as-block-description').value || '').trim(),
            schema_json: parseBlockJson('#as-block-schema'),
            output_schema_json: parseBlockJson('#as-block-output-schema'),
            ui_schema_json: {},
            is_active: qs('#as-block-active') ? qs('#as-block-active').checked : true
        };
    }

    function parseBlockJson(selector) {
        var value = (qs(selector) && qs(selector).value || '').trim();
        if (!value) { return {}; }
        try { return JSON.parse(value); } catch (error) { throw new Error('JSON invalido em ' + selector.replace('#as-block-', '') + '.'); }
    }

    function resetBlockForm() {
        var form = qs('#as-block-create-form');
        if (form) { form.reset(); }
        if (qs('#as-block-provider')) { qs('#as-block-provider').value = 'custom'; }
        if (qs('#as-block-icon')) { qs('#as-block-icon').value = 'extension'; }
        if (qs('#as-block-schema')) { qs('#as-block-schema').value = '{}'; }
        if (qs('#as-block-output-schema')) { qs('#as-block-output-schema').value = '{}'; }
        if (qs('#as-block-active')) { qs('#as-block-active').checked = true; }
    }
    function blockSummaryCard(icon, value, label, tone) {
        return '<div class="as-block-summary-card as-tone-' + esc(tone || 'default') + '"><span class="material-symbols-outlined">' + esc(icon) + '</span><strong>' + esc(value) + '</strong><small>' + label + '</small></div>';
    }

    function blockCard(block) {
        var tone = toneFor(block.code || block.provider || block.category);
        return '<article class="as-block-card as-tone-' + esc(tone) + '">' +
            '<div class="as-block-card-top"><span class="as-block-icon material-symbols-outlined">' + esc(block.icon || iconFor(block.code || '')) + '</span><span class="as-type-pill as-tone-' + esc(tone) + '">' + esc(categoryFor(block)) + '</span></div>' +
            '<h4>' + esc(block.name || block.code || 'Bloco') + '</h4>' +
            '<code>' + esc(block.code || '-') + '</code>' +
            '<div class="as-block-meta"><span><span class="material-symbols-outlined">api</span>' + esc(block.provider || 'core') + '</span><span><span class="material-symbols-outlined">layers</span>' + esc(block.category || 'block') + '</span></div>' +
            '</article>';
    }

    function blockAuditTable(blocks) {
        if (!blocks.length) {
            return '<div class="as-empty as-conn-empty"><span class="material-symbols-outlined">inventory_2</span><strong>Nenhum bloco encontrado</strong><small>O catalogo sera exibido aqui quando a API retornar os blocos.</small></div>';
        }
        return '<div class="as-block-table-wrap"><table class="as-table as-block-table"><thead><tr><th>Bloco</th><th>Provider</th><th>Categoria</th></tr></thead><tbody>' + blocks.map(function (block) {
            var tone = toneFor(block.code || block.provider || block.category);
            return '<tr><td><span class="as-block-mini as-tone-' + esc(tone) + '"><span class="material-symbols-outlined">' + esc(block.icon || iconFor(block.code || '')) + '</span><strong>' + esc(block.name || '-') + '</strong></span><small>' + esc(block.code || '-') + '</small></td><td><span class="as-env-pill">' + esc(block.provider || 'core') + '</span></td><td><span class="as-type-pill as-tone-' + esc(tone) + '">' + esc(categoryFor(block)) + '</span></td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    function countBlocksByTone(blocks, tone) {
        return blocks.filter(function (block) {
            return toneFor(block.code || block.provider || block.category) === tone;
        }).length;
    }
    function renderCatalog() {
        var visible = filteredCatalog();
        var categories = catalogCategories();
        qs('#as-catalog').innerHTML =
            '<div class="as-section-title"><span class="material-symbols-outlined">category</span>Catalogo</div>' +
            '<div class="as-catalog-tools"><label class="as-catalog-search"><span class="material-symbols-outlined">search</span><input id="as-catalog-search" type="search" placeholder="Buscar no..." value="' + esc(state.catalogQuery) + '"></label>' +
            '<div class="as-catalog-filters">' + categories.map(function (item) {
                return '<button type="button" class="as-filter-chip ' + (state.catalogFilter === item.key ? 'active' : '') + '" data-filter="' + esc(item.key) + '">' + esc(item.label) + '</button>';
            }).join('') + '</div></div>' +
            '<div class="as-recipe-strip"><button type="button" class="as-recipe as-tone-ad" data-action="template-password-reset"><span class="material-symbols-outlined">bolt</span><strong>Senha AD</strong></button><button type="button" class="as-recipe as-tone-glpi" data-action="template-ticket-triage"><span class="material-symbols-outlined">rule_settings</span><strong>Triagem</strong></button></div>' +
            '<div class="as-catalog-count">' + visible.length + ' de ' + state.catalog.length + ' bloco(s)</div>' +
            visible.map(function (block) {
                var tone = toneFor(block.code || block.provider || block.category);
                return '<button type="button" draggable="true" class="as-catalog-item as-tone-' + esc(tone) + '" data-type="' + esc(block.code) + '" aria-label="Adicionar ' + esc(block.name) + ' ao fluxo">' +
                    '<span class="as-catalog-icon material-symbols-outlined">' + esc(block.icon || iconFor(block.code || '')) + '</span>' +
                    '<span class="as-catalog-copy"><strong>' + esc(block.name) + '</strong><small>' + esc(categoryFor(block)) + ' &middot; ' + esc(block.provider || 'core') + '</small></span>' +
                    '</button>';
            }).join('') +
            (visible.length ? '' : '<div class="as-empty">Nenhum bloco encontrado.</div>');

        bindCatalogControls();
        qsa('.as-catalog-item').forEach(function (button) {
            button.addEventListener('click', function () {
                addNode(button.dataset.type);
            });
            button.addEventListener('dragstart', function (event) {
                state.catalogDrag = button.dataset.type;
                button.classList.add('is-dragging');
                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = 'copy';
                    event.dataTransfer.setData('text/plain', button.dataset.type || '');
                    event.dataTransfer.setData('application/x-automation-node', button.dataset.type || '');
                }
            });
            button.addEventListener('dragend', function () {
                state.catalogDrag = null;
                button.classList.remove('is-dragging');
                var canvas = qs('#as-canvas');
                if (canvas) { canvas.classList.remove('is-drop-ready'); }
            });
        });
    }

    function bindCatalogControls() {
        var search = qs('#as-catalog-search');
        if (search) {
            search.addEventListener('input', function () {
                var value = search.value || '';
                state.catalogQuery = value;
                renderCatalog();
                var restored = qs('#as-catalog-search');
                if (restored) {
                    restored.focus();
                    restored.setSelectionRange(value.length, value.length);
                }
            });
        }
        qsa('.as-filter-chip').forEach(function (button) {
            button.addEventListener('click', function () {
                state.catalogFilter = button.dataset.filter || 'all';
                renderCatalog();
            });
        });
    }

    function filteredCatalog() {
        var query = String(state.catalogQuery || '').toLowerCase();
        return (state.catalog || []).filter(function (block) {
            var category = String(block.category || '').toLowerCase();
            var text = [block.code, block.name, block.provider, block.category, block.description].join(' ').toLowerCase();
            return (state.catalogFilter === 'all' || category === state.catalogFilter || toneFor(block.code || '') === state.catalogFilter) && (!query || text.indexOf(query) >= 0);
        });
    }

    function catalogCategories() {
        return [
            { key: 'all', label: 'Todos' },
            { key: 'trigger', label: 'Gatilhos' },
            { key: 'ticket', label: 'GLPI' },
            { key: 'ad', label: 'AD' },
            { key: 'security', label: 'Segurança' },
            { key: 'control', label: 'Controle' }
        ];
    }
    function renderFlows() {
        var currentId = Number(qs('#as-flow-id') && qs('#as-flow-id').value || 0);
        qs('#as-flow-list').innerHTML = state.flows.map(function (flow) {
            var isActive = Number(flow.id) === currentId;
            var version = flow.published_version || flow.current_version || '-';
            return '<button type="button" class="as-flow-item' + (isActive ? ' active' : '') + '" data-id="' + flow.id + '">' +
                '<span class="as-flow-item-icon material-symbols-outlined">account_tree</span>' +
                '<span class="as-flow-item-copy"><strong>' + esc(flow.name) + '</strong><small>' + esc(flow.code) + '</small></span>' +
                '<span class="as-flow-item-version">v' + esc(version) + '</span>' +
                '</button>';
        }).join('') || '<div class="as-empty">Nenhum fluxo.</div>';

        qsa('.as-flow-item').forEach(function (button) {
            button.addEventListener('click', function () {
                loadFlow(button.dataset.id);
            });
        });
    }

    function renderExecutions(rows) {
        rows = rows || [];
        var total = rows.length;
        var success = rows.filter(function (row) { return String(row.status || '').toLowerCase() === 'success'; }).length;
        var failed = rows.filter(function (row) { return String(row.status || '').toLowerCase() === 'error'; }).length;
        var running = rows.filter(function (row) { return String(row.status || '').toLowerCase() === 'running'; }).length;
        qs('#as-executions').innerHTML = '<div class="as-executions-page">' +
            '<div class="as-exec-summary">' +
                executionSummaryCard('history', total, 'Execuções registradas', 'default') +
                executionSummaryCard('check_circle', success, 'Sucesso', 'success') +
                executionSummaryCard('error', failed, 'Falhas', 'error') +
                executionSummaryCard('sync', running, 'Em andamento', 'trigger') +
            '</div>' +
            '<div class="as-exec-timeline as-card"><div class="as-exec-head"><div><span class="as-form-eyebrow">Auditoria operacional</span><h3>Histórico de execuções</h3></div><button type="button" class="as-btn as-btn-secondary" data-action="refresh"><span class="material-symbols-outlined">refresh</span>Atualizar</button></div>' +
            (rows.length ? rows.map(executionCard).join('') : '<div class="as-empty as-exec-empty"><span class="material-symbols-outlined">history</span><strong>Nenhuma execução registrada</strong><small>Publique e execute um fluxo para acompanhar a trilha aqui.</small></div>') +
            '</div></div>';
    }

    function executionSummaryCard(icon, value, label, tone) {
        return '<div class="as-exec-summary-card as-tone-' + esc(tone || 'default') + '"><span class="material-symbols-outlined">' + esc(icon) + '</span><strong>' + esc(value) + '</strong><small>' + esc(label) + '</small></div>';
    }

    function executionCard(row) {
        var status = String(row.status || 'unknown').toLowerCase();
        var tone = status === 'success' ? 'success' : (status === 'error' ? 'error' : (status === 'running' ? 'trigger' : 'default'));
        var icon = status === 'success' ? 'check_circle' : (status === 'error' ? 'cancel' : (status === 'running' ? 'sync' : 'radio_button_unchecked'));
        var summary = row.result_summary || row.error_message || 'Sem resumo informado.';
        return '<article class="as-exec-card as-tone-' + esc(tone) + '">' +
            '<span class="as-exec-dot material-symbols-outlined">' + esc(icon) + '</span>' +
            '<div class="as-exec-main"><div class="as-exec-title"><strong>#' + esc(row.id || '-') + ' ' + esc(row.flow_name || 'Fluxo') + '</strong><span class="as-status-pill as-exec-status-' + esc(status) + '">' + esc(statusLabel(status)) + '</span></div>' +
            '<p>' + esc(summary) + '</p><small>' + esc(row.date_creation || '-') + '</small></div>' +
            '</article>';
    }

    function statusLabel(status) {
        if (status === 'success') { return 'Sucesso'; }
        if (status === 'error') { return 'Falha'; }
        if (status === 'running') { return 'Executando'; }
        if (status === 'warning') { return 'Aviso'; }
        return status || 'Desconhecido';
    }

    function table(headers, rows) {
        return '<table class="as-table"><thead><tr><th>' + headers.map(esc).join('</th><th>') + '</th></tr></thead><tbody>' + rows.map(function (row) {
            return '<tr><td>' + row.map(esc).join('</td><td>') + '</td></tr>';
        }).join('') + '</tbody></table>';
    }

    function newFlow() {
        qs('#as-flow-id').value = '0';
        qs('#as-flow-name').value = 'Troca de senha AD';
        state.nodes = [
            { id: id(), type: 'trigger.manual', position: { x: NODE_START_X, y: NODE_START_Y }, config: {} },
            { id: id(), type: 'ad.select_connection', position: { x: NODE_START_X + NODE_GAP, y: NODE_START_Y }, config: { allowed_connections: ['ad_cohab', 'ad_camg'] } },
            { id: id(), type: 'ad.reset_password', position: { x: NODE_START_X + (NODE_GAP * 2), y: NODE_START_Y }, config: { mask_fields: ['new_password'], timeout: 30, fail_fast: true } },
            { id: id(), type: 'glpi.ticket_update', position: { x: NODE_START_X + (NODE_GAP * 3), y: NODE_START_Y }, config: { message: 'Execução concluída sem registrar senha.' } }
        ];
        state.edges = [];
        state.selected = null;
        setZoom(1, { silent: true });
        renderFlows();
        renderCanvas();
    }

    function loadFlow(flowId) {
        api('flow', { id: flowId }).then(function (response) {
            var flow = response.data;
            if (!flow) {
                return;
            }
            qs('#as-flow-id').value = flow.id;
            qs('#as-flow-name').value = flow.name;
            var flowData = flow.version && flow.version.flow ? flow.version.flow : { nodes: [], edges: [] };
            state.nodes = flowData.nodes || [];
            state.edges = flowData.edges || [];
            state.selected = null;
            renderFlows();
            renderCanvas();
            loadFlowVersions(flow.id);
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function loadFlowVersions(flowId) {
        if (!flowId || Number(flowId) <= 0) { state.flowVersions = []; renderVersionPanel(); return; }
        api('flow_versions', { flow_id: Number(flowId) }).then(function (response) {
            state.flowVersions = response.data || [];
            renderVersionPanel();
        }).catch(function () {
            state.flowVersions = [];
            renderVersionPanel();
        });
    }

    function renderVersionPanel() {
        var target = qs('#as-validation');
        if (!target || !state.flowVersions.length) { return; }
        var flowId = Number(qs('#as-flow-id').value || 0);
        target.innerHTML = '<div class="as-version-panel"><strong><span class="material-symbols-outlined">history</span>Versões do fluxo</strong>' + state.flowVersions.slice(0, 5).map(function (version) {
            return '<div class="as-version-row"><span>v' + esc(version.version_number) + ' · ' + esc(version.status) + '</span><small>' + esc(version.date_creation || '-') + '</small><button type="button" class="as-mini-action" data-action="rollback-version" data-flow-id="' + flowId + '" data-version-id="' + esc(version.id) + '"><span class="material-symbols-outlined">restore</span>Rollback</button></div>';
        }).join('') + '</div>';
    }

    function rollbackVersion(flowId, versionId) {
        if (!flowId || !versionId) { return; }
        api('rollback_flow', { flow_id: flowId, version_id: versionId }).then(function () {
            toast('Rollback publicado como nova versão.', 'success');
            loadFlow(flowId);
            loadAll();
        }).catch(function (error) { toast(error.message, 'error'); });
    }

    function addNode(type) {
        var last = state.nodes.slice().sort(function (a, b) {
            return (a.position.x || 0) - (b.position.x || 0);
        }).pop();
        var x = last ? snap((last.position.x || NODE_START_X) + NODE_GAP) : NODE_START_X;
        var y = last ? snap(last.position.y || NODE_START_Y) : NODE_START_Y;
        addNodeAt(type, x, y);
    }

    function addNodeAt(type, x, y) {
        if (!type) {
            toast('Tipo de nó inválido.', 'error');
            return;
        }
        pushHistory('adicionar no');
        var node = {
            id: id(),
            type: type,
            position: {
                x: snap(Math.max(16, Number(x) || NODE_START_X)),
                y: snap(Math.max(16, Number(y) || NODE_START_Y))
            },
            config: defaultConfigFor(type)
        };
        state.nodes.push(node);
        clearExecutionState();
        selectNode(node.id, false);
        renderCanvas();
        renderNodeForm();
        toast('Nó adicionado: ' + labelFor(type), 'success');
    }

    function renderCanvas() {
        var canvas = qs('#as-canvas');
        canvas.innerHTML = '<div class="as-canvas-brand"><span class="material-symbols-outlined">hub</span><strong>Automação Studio</strong><small>canvas operacional</small></div><div class="as-workspace" id="as-workspace"><div class="as-edges" id="as-edges"></div></div><div class="as-flow-inspector" id="as-flow-inspector"></div><div class="as-context-menu" id="as-context-menu" hidden></div>';

        var workspace = qs('#as-workspace');
        state.nodes.forEach(function (node) {
            var element = document.createElement('div');
            var execStatus = state.execution.nodeStatus[node.id] || '';
            element.className = 'as-node as-shape-' + shapeFor(node.type) + ' as-tone-' + toneFor(node.type) + nodeConnectivityClass(node) + (node.disabled ? ' is-disabled' : '') + (isSelected(node.id) ? ' selected' : '') + (execStatus ? ' as-exec-' + execStatus : '');
            element.dataset.nodeId = node.id;
            element.style.left = (node.position.x || 40) + 'px';
            element.style.top = (node.position.y || 40) + 'px';
            element.innerHTML = '<span class="as-node-sheen"></span><div class="as-node-icon material-symbols-outlined">' + esc(iconFor(node.type)) + '</div><div class="as-node-body"><div class="as-node-kicker">' + esc(categoryLabelFor(node.type)) + '</div><div class="as-node-title">' + esc(labelFor(node.type)) + '</div><div class="as-node-type">' + esc(node.type) + '</div></div>' + nodeBadge(node, execStatus) + '<span class="as-node-grip material-symbols-outlined">drag_indicator</span>' + renderNodePorts(node);
            element.addEventListener('pointerdown', function (event) {
                startDrag(event, node, element);
            });
            element.addEventListener('click', function (event) {
                selectNode(node.id, event.ctrlKey || event.metaKey || event.shiftKey);
                renderCanvas();
                renderNodeForm();
            });
            bindNodePortEvents(element, node);
            workspace.appendChild(element);
        });

        applyZoom();
        renderEdges();
        renderNodeForm();
        renderWorkflowStatus();
        renderFlowInspector();
        renderContextMenu();
    }


    function renderContextMenu() {
        var menu = qs('#as-context-menu');
        if (!menu) { return; }
        if (!state.contextMenu) {
            menu.hidden = true;
            return;
        }
        var hasNode = !!state.contextMenu.nodeId;
        menu.hidden = false;
        menu.style.left = Math.max(8, state.contextMenu.x) + 'px';
        menu.style.top = Math.max(8, state.contextMenu.y) + 'px';
        menu.innerHTML = '<button type="button" data-context-action="execute"><span class="material-symbols-outlined">play_circle</span>Executar no</button>' +
            '<button type="button" data-context-action="duplicate"><span class="material-symbols-outlined">content_copy</span>Duplicar</button>' +
            '<button type="button" data-context-action="toggle"><span class="material-symbols-outlined">toggle_off</span>Habilitar/Desabilitar</button>' +
            '<button type="button" data-context-action="layout"><span class="material-symbols-outlined">schema</span>Organizar</button>' +
            '<button type="button" data-context-action="add-delay"><span class="material-symbols-outlined">timer</span>Adicionar delay</button>' +
            '<button type="button" class="is-danger" data-context-action="delete"><span class="material-symbols-outlined">delete</span>Apagar</button>';
        qsa('[data-context-action]', menu).forEach(function (button) {
            button.disabled = !hasNode && ['execute', 'duplicate', 'toggle', 'delete'].indexOf(button.dataset.contextAction) !== -1;
        });
    }

    function handleContextAction(action) {
        if (state.contextMenu && state.contextMenu.nodeId) {
            state.selected = state.contextMenu.nodeId;
            state.selectedNodes = [state.contextMenu.nodeId];
        }
        if (action === 'execute') { executeSelectedNodeTrace(); }
        if (action === 'duplicate') { duplicateSelection(); }
        if (action === 'toggle') { toggleNodeDisabled(); }
        if (action === 'layout') { autoLayout(); }
        if (action === 'delete') { deleteNode(); }
        if (action === 'add-delay') {
            var canvas = qs('#as-canvas');
            var rect = canvas.getBoundingClientRect();
            addNodeAt('control.delay', ((state.contextMenu.canvasX - rect.left + canvas.scrollLeft) / state.zoom), ((state.contextMenu.canvasY - rect.top + canvas.scrollTop) / state.zoom));
        }
        closeContextMenu(true);
        renderCanvas();
    }


    function isTerminalNode(nodeOrType) {
        var type = typeof nodeOrType === 'string' ? nodeOrType : (nodeOrType && nodeOrType.type);
        return ['control.success', 'control.error', 'glpi.ticket_close'].indexOf(type) !== -1;
    }

    function inputPortsFor(node) {
        if (!node || node.type.indexOf('trigger.') === 0) {
            return [];
        }
        return [{ id: 'in', label: 'in', title: 'Entrada' }];
    }

    function outputPortsFor(node) {
        if (!node || isTerminalNode(node)) {
            return [];
        }
        if (node.type === 'control.branch') {
            return [
                { id: 'true', label: 'sim', title: 'Caminho verdadeiro' },
                { id: 'false', label: 'não', title: 'Caminho falso' }
            ];
        }
        return [
            { id: 'success', label: 'ok', title: 'Sucesso' },
            { id: 'error', label: 'erro', title: 'Erro' }
        ];
    }

    function portOffsetY(node, portId, side) {
        var type = node && node.type ? node.type : '';
        var id = portId || (side === 'in' ? 'in' : 'success');
        if (side === 'in') {
            return Math.round(NODE_HEIGHT / 2);
        }
        if (type === 'control.branch') {
            return id === 'false' ? 60 : 30;
        }
        if (id === 'error') {
            return 60;
        }
        return 32;
    }

    function edgeLabelForPort(portId) {
        if (portId === 'true') { return 'sim'; }
        if (portId === 'false') { return 'não'; }
        if (portId === 'error') { return 'erro'; }
        return '';
    }

    function renderNodePorts(node) {
        var inputs = inputPortsFor(node).map(function (port) {
            return '<button type="button" class="as-node-port as-port-in" data-port-side="in" data-port-id="' + esc(port.id) + '" aria-label="' + esc(port.title) + '" style="top:' + portOffsetY(node, port.id, 'in') + 'px" title="' + esc(port.title) + '"><span>' + esc(port.label || port.id) + '</span></button>';
        }).join('');
        var outputs = outputPortsFor(node).map(function (port) {
            return '<button type="button" class="as-node-port as-port-out as-port-' + esc(port.id) + '" data-port-side="out" data-port-id="' + esc(port.id) + '" aria-label="' + esc(port.title) + '" style="top:' + portOffsetY(node, port.id, 'out') + 'px" title="' + esc(port.title) + '"><span>' + esc(port.label || port.id) + '</span></button>';
        }).join('');
        var issues = nodeConnectivityIssues(node);
        var badge = issues.length ? '<span class="as-node-connectivity-badge material-symbols-outlined" title="' + esc(issues.join(' / ')) + '">priority_high</span>' : '';
        return inputs + outputs + badge;
    }

    function bindNodePortEvents(element, node) {
        qsa('.as-node-port', element).forEach(function (port) {
            port.addEventListener('pointerdown', function (event) {
                event.preventDefault();
                event.stopPropagation();
            });
            port.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                if (port.dataset.portSide === 'out') {
                    startPortConnection(node, port.dataset.portId);
                    return;
                }
                finishPortConnection(node, port.dataset.portId);
            });
        });
    }

    function startPortConnection(node, portId) {
        if (!node || !outputPortsFor(node).some(function (port) { return port.id === portId; })) {
            return;
        }
        state.connecting = { from: node.id, fromPort: portId };
        selectNode(node.id, false);
        renderCanvas();
        toast('Escolha a porta de entrada do próximo nó.', 'info');
    }

    function finishPortConnection(node, portId) {
        if (!state.connecting) {
            selectNode(node.id, false);
            renderCanvas();
            renderNodeForm();
            return;
        }
        if (!node || state.connecting.from === node.id) {
            toast('Conecte em outro no.', 'warning');
            return;
        }
        if (!inputPortsFor(node).some(function (port) { return port.id === portId; })) {
            toast('Este nó não aceita entrada nesta porta.', 'warning');
            return;
        }
        var edge = {
            from: state.connecting.from,
            to: node.id,
            fromPort: state.connecting.fromPort || 'success',
            toPort: portId || 'in',
            label: edgeLabelForPort(state.connecting.fromPort),
            branch: ['true', 'false'].indexOf(state.connecting.fromPort) !== -1 ? state.connecting.fromPort : ''
        };
        if (edgeExists(edge)) {
            state.connecting = null;
            toast('Ligacao ja existe.', 'warning');
            renderCanvas();
            return;
        }
        pushHistory('conectar nos');
        state.edges = normalizeEdges(autoEdges()).filter(function (item) {
            return !(item.from === edge.from && (item.fromPort || item.branch || 'success') === edge.fromPort && item.to === edge.to);
        });
        state.edges.push(edge);
        state.connecting = null;
        clearExecutionState();
        selectNode(node.id, false);
        renderCanvas();
        renderNodeForm();
        toast('Nos conectados.', 'success');
    }

    function normalizeEdges(edges) {
        return (edges || []).map(function (edge) {
            var from = edge.from || edge.source || edge.source_id || edge.sourceId || edge.from_node || edge.fromNode || edge.fromNodeId || edge.node_from;
            var to = edge.to || edge.target || edge.target_id || edge.targetId || edge.to_node || edge.toNode || edge.toNodeId || edge.node_to;
            var fromNode = findNode(from);
            var port = edge.fromPort || edge.from_port || edge.sourcePort || edge.source_port || edge.branch || (fromNode && fromNode.type === 'control.branch' ? 'true' : 'success');
            return {
                from: from,
                to: to,
                fromPort: port,
                toPort: edge.toPort || edge.to_port || edge.targetPort || edge.target_port || 'in',
                label: edge.label || edge.name || edgeLabelForPort(port),
                branch: edge.branch || (['true', 'false'].indexOf(port) !== -1 ? port : '')
            };
        });
    }

    function edgeExists(edge) {
        return normalizeEdges(autoEdges()).some(function (item) {
            return edgeKey(item) === edgeKey(edge);
        });
    }

    function nodeConnectivityIssues(node) {
        if (!node || !state.nodes.length) {
            return [];
        }
        var edges = normalizeEdges(autoEdges());
        var issues = [];
        if (inputPortsFor(node).length && !edges.some(function (edge) { return edge.to === node.id; })) {
            issues.push('sem entrada');
        }
        if (outputPortsFor(node).length && !edges.some(function (edge) { return edge.from === node.id; })) {
            issues.push('sem saída');
        }
        return issues;
    }

    function nodeConnectivityClass(node) {
        if (!node || node.disabled) {
            return '';
        }
        return nodeConnectivityIssues(node).length ? ' is-incomplete' : '';
    }
    function nodeBadge(node, execStatus) {
        if (execStatus === 'error') {
            return '<span class="as-node-error-badge material-symbols-outlined" title="Erro neste no">close</span>';
        }
        if (execStatus === 'success') {
            return '<span class="as-node-success-badge material-symbols-outlined" title="Nó executado">check</span>';
        }
        if (execStatus === 'running') {
            return '<span class="as-node-running-badge material-symbols-outlined" title="Executando">sync</span>';
        }
        if (execStatus === 'warning') {
            return '<span class="as-node-warning-badge material-symbols-outlined" title="Aviso neste no">priority_high</span>';
        }
        if (node.disabled) {
            return '<span class="as-node-disabled-badge material-symbols-outlined" title="Nó desabilitado">block</span>';
        }
        return '';
    }

    function updateNodeStateButton(node) {
        var button = qs('#as-node-toggle');
        var status = qs('#as-node-status');
        if (!button) { return; }
        var disabled = !!(node && node.disabled);
        button.classList.toggle('is-disabled', disabled);
        button.title = disabled ? 'Habilitar nó selecionado' : 'Desabilitar nó selecionado';
        button.innerHTML = '<span class="material-symbols-outlined">' + (disabled ? 'toggle_on' : 'toggle_off') + '</span>' + (disabled ? 'Habilitar no' : 'Desabilitar no');
        if (status) {
            status.className = 'as-node-state ' + (disabled ? 'is-disabled' : 'is-active');
            status.innerHTML = '<span class="material-symbols-outlined">' + (disabled ? 'block' : 'check_circle') + '</span>' + (disabled ? 'Nó desabilitado' : 'Nó habilitado');
        }
    }

    function toggleNodeDisabled() {
        var ids = selectedNodeIds();
        if (!ids.length) {
            toast('Selecione um nó para habilitar ou desabilitar.', 'warning');
            return;
        }
        pushHistory('habilitar/desabilitar no');
        var shouldDisable = ids.some(function (nodeId) {
            var node = findNode(nodeId);
            return node && !node.disabled;
        });
        ids.forEach(function (nodeId) {
            var node = findNode(nodeId);
            if (node) { node.disabled = shouldDisable; }
        });
        clearExecutionState();
        renderCanvas();
        toast(shouldDisable ? 'No(s) desabilitado(s).' : 'No(s) habilitado(s).', shouldDisable ? 'warning' : 'success');
    }    function renderNodeForm() {
        var node = findNode(state.selected);
        qs('#as-node-empty').hidden = !!node;
        qs('#as-node-form').hidden = !node;
        if (!node) {
            renderSelectionInfo();
            renderExecutionPanel();
            return;
        }
        qs('#as-node-type').value = node.type;
        qs('#as-node-config').value = JSON.stringify(node.config || {}, null, 2);
        renderGuidedConfig(node);
        updateNodeStateButton(node);
        renderSelectionInfo();
        renderExecutionPanel();
    }


    function ensureGuidedConfigContainer() {
        var textarea = qs('#as-node-config');
        if (!textarea) { return null; }
        var container = qs('#as-node-guided');
        if (!container) {
            container = document.createElement('div');
            container.id = 'as-node-guided';
            container.className = 'as-node-guided';
            var label = textarea.closest('label');
            if (label && label.parentNode) {
                label.parentNode.insertBefore(container, label);
            }
        }
        return container;
    }

    function renderGuidedConfig(node) {
        var container = ensureGuidedConfigContainer();
        if (!container) { return; }
        var schema = guidedSchemaFor(node.type);
        if (!schema.length) {
            container.innerHTML = '<div class="as-guided-empty"><span class="material-symbols-outlined">data_object</span>Config avancada em JSON</div>';
            return;
        }
        var config = node.config || {};
        container.innerHTML = '<div class="as-guided-head"><span class="material-symbols-outlined">tune</span><strong>Config visual</strong><small>' + esc(labelFor(node.type)) + '</small></div>' +
            '<div class="as-guided-grid">' + schema.map(function (field) {
                var value = config[field.key];
                if (value == null && field.defaultValue != null) { value = field.defaultValue; }
                if (field.type === 'select') {
                    return '<label class="as-guided-field"><span>' + esc(field.label) + '</span><select data-config-key="' + esc(field.key) + '">' + (field.options || []).map(function (option) {
                        return '<option value="' + esc(option) + '"' + (String(value) === String(option) ? ' selected' : '') + '>' + esc(option) + '</option>';
                    }).join('') + '</select></label>';
                }
                if (field.type === 'boolean') {
                    return '<label class="as-guided-field as-guided-check"><input type="checkbox" data-config-key="' + esc(field.key) + '"' + (value ? ' checked' : '') + '><span>' + esc(field.label) + '</span></label>';
                }
                if (field.type === 'textarea') {
                    return '<label class="as-guided-field as-guided-wide"><span>' + esc(field.label) + '</span><textarea rows="3" data-config-key="' + esc(field.key) + '">' + esc(value == null ? '' : value) + '</textarea></label>';
                }
                return '<label class="as-guided-field"><span>' + esc(field.label) + '</span><input type="' + esc(field.type || 'text') + '" data-config-key="' + esc(field.key) + '" value="' + esc(value == null ? '' : value) + '"></label>';
            }).join('') + '</div>';
        bindGuidedConfigControls(container);
    }

    function bindGuidedConfigControls(container) {
        qsa('[data-config-key]', container).forEach(function (field) {
            field.addEventListener('input', syncGuidedConfigToJson);
            field.addEventListener('change', syncGuidedConfigToJson);
        });
    }

    function syncGuidedConfigToJson() {
        var node = findNode(state.selected);
        var textarea = qs('#as-node-config');
        if (!node || !textarea) { return; }
        var config;
        try { config = JSON.parse(textarea.value || '{}'); }
        catch (error) { config = Object.assign({}, node.config || {}); }
        qsa('#as-node-guided [data-config-key]').forEach(function (field) {
            var key = field.dataset.configKey;
            if (!key) { return; }
            if (field.type === 'checkbox') {
                config[key] = !!field.checked;
            } else if (field.type === 'number') {
                config[key] = field.value === '' ? '' : Number(field.value);
            } else {
                config[key] = field.value;
            }
        });
        textarea.value = JSON.stringify(config, null, 2);
    }

    function guidedSchemaFor(type) {
        if (type === 'trigger.cronos') {
            return [
                { key: 'schedule_type', label: 'Tipo', type: 'select', options: ['interval', 'daily', 'weekly', 'date'] },
                { key: 'every', label: 'A cada', type: 'number', defaultValue: 15 },
                { key: 'unit', label: 'Unidade', type: 'select', options: ['minutes', 'hours', 'days'] },
                { key: 'start_at', label: 'Inicio', type: 'datetime-local' }
            ];
        }
        if (type === 'control.delay') {
            return [
                { key: 'amount', label: 'Tempo', type: 'number', defaultValue: 5 },
                { key: 'unit', label: 'Unidade', type: 'select', options: ['seconds', 'minutes'] },
                { key: 'delay_ms', label: 'Delay ms', type: 'number', defaultValue: 5000 }
            ];
        }
        if (type === 'control.branch') {
            return [
                { key: 'condition', label: 'Condicao', type: 'textarea' },
                { key: 'true_label', label: 'Caminho sim', type: 'text', defaultValue: 'sim' },
                { key: 'false_label', label: 'Caminho não', type: 'text', defaultValue: 'não' }
            ];
        }
        if (type === 'human.approval') {
            return [
                { key: 'approver_group', label: 'Grupo aprovador', type: 'text', defaultValue: 'TI' },
                { key: 'timeout_minutes', label: 'Timeout min', type: 'number', defaultValue: 30 },
                { key: 'required', label: 'Obrigatoria', type: 'boolean', defaultValue: true }
            ];
        }
        if (type === 'cohab.camg_guard') {
            return [
                { key: 'target_directory', label: 'Diretorio alvo', type: 'text', defaultValue: '{{directory}}' },
                { key: 'policy', label: 'Politica', type: 'textarea' }
            ];
        }
        if (type === 'http.internal_webhook') {
            return [
                { key: 'method', label: 'Metodo', type: 'select', options: ['POST', 'GET', 'PUT', 'PATCH'] },
                { key: 'url', label: 'URL interna', type: 'text' },
                { key: 'timeout', label: 'Timeout s', type: 'number', defaultValue: 20 }
            ];
        }
        if (type.indexOf('glpi.ticket_') === 0 || type === 'glpi.ticket_update') {
            return [
                { key: 'ticket_id', label: 'Chamado', type: 'text', defaultValue: '{{ticket_id}}' },
                { key: 'status', label: 'Status', type: 'select', options: ['', 'NOVO', 'EM ANDAMENTO', 'PENDENTE', 'SOLUCIONADO', 'FECHADO'] },
                { key: 'message', label: 'Mensagem', type: 'textarea' },
                { key: 'reason', label: 'Motivo', type: 'textarea' }
            ];
        }
        if (type.indexOf('ad.') === 0) {
            return [
                { key: 'connection', label: 'Conexao AD', type: 'text' },
                { key: 'timeout', label: 'Timeout s', type: 'number', defaultValue: 30 },
                { key: 'fail_fast', label: 'Parar ao falhar', type: 'boolean', defaultValue: true }
            ];
        }
        return [];
    }

    function renderSelectionInfo() {
        var info = qs('#as-selection-info');
        if (!info) { return; }
        var total = selectedNodeIds().length;
        info.textContent = total > 1 ? total + ' nos selecionados. Delete apaga todos.' : 'Ctrl+clique seleciona varios; Ctrl+A seleciona todos.';
    }

    function renderExecutionPanel() {
        var panel = qs('#as-node-execution');
        if (!panel) { return; }
        var node = findNode(state.selected);
        var status = node ? (state.execution.nodeStatus[node.id] || 'não executado') : 'sem nó selecionado';
        var log = node ? state.execution.logs.filter(function (item) { return item.nodeId === node.id; }).slice(-1)[0] : null;
        panel.innerHTML = '<div class="as-exec-panel-title"><span class="material-symbols-outlined">fact_check</span>Diagnóstico do nó</div>' +
            '<div class="as-exec-io"><strong>Status</strong><code>' + esc(status) + '</code>' +
            '<strong>Entrada</strong><pre>' + esc(JSON.stringify(log ? log.input : {}, null, 2)) + '</pre>' +
            '<strong>Saida</strong><pre>' + esc(JSON.stringify(log ? log.output : {}, null, 2)) + '</pre></div>';
    }

    function applyNode() {
        var node = findNode(state.selected);
        if (!node) {
            return;
        }
        try {
            pushHistory('editar no');
            node.config = JSON.parse(qs('#as-node-config').value || '{}');
            renderCanvas();
            toast('Nó atualizado.', 'success');
        } catch (error) {
            toast('JSON inválido.', 'error');
        }
    }

    function deleteNode() {
        var ids = selectedNodeIds();
        if (!ids.length) {
            toast('Selecione um nó para apagar.', 'warning');
            return;
        }
        pushHistory('apagar no');
        state.nodes = state.nodes.filter(function (item) {
            return ids.indexOf(item.id) === -1;
        });
        state.edges = (state.edges || []).filter(function (edge) {
            return ids.indexOf(edge.from) === -1 && ids.indexOf(edge.to) === -1;
        });
        clearSelection();
        clearExecutionState();
        renderCanvas();
        toast(ids.length + ' nó(s) apagado(s).', 'success');
    }

    function autoLayout() {
        if (!state.nodes.length) {
            toast('Nenhum nó para organizar.', 'warning');
            return;
        }
        var ids = selectedNodeIds();
        var target = ids.length > 1 ? state.nodes.filter(function (node) { return ids.indexOf(node.id) !== -1; }) : state.nodes.slice();
        pushHistory('organizar layout');
        target.sort(function (a, b) {
            return ((a.position.x || 0) - (b.position.x || 0)) || ((a.position.y || 0) - (b.position.y || 0));
        });
        var x = NODE_START_X;
        var y = NODE_START_Y;
        target.forEach(function (node, index) {
            node.position.x = snap(x + (index * NODE_GAP));
            node.position.y = snap(y + (node.type === 'control.branch' ? 26 : 0));
            if (node.type === 'control.branch' && target[index + 1]) {
                target[index + 1].position.y = snap(y - 84);
            }
            if (node.type === 'control.branch' && target[index + 2]) {
                target[index + 2].position.y = snap(y + 98);
            }
        });
        clearExecutionState();
        renderCanvas();
        fitWorkflow();
        toast('Layout organizado.', 'success');
    }

    function duplicateSelection() {
        var ids = selectedNodeIds();
        if (!ids.length) {
            toast('Selecione um nó para duplicar.', 'warning');
            return;
        }
        pushHistory('duplicar no');
        var map = {};
        var copies = [];
        state.nodes.forEach(function (node) {
            if (ids.indexOf(node.id) === -1) { return; }
            var copy = JSON.parse(JSON.stringify(node));
            copy.id = id();
            copy.position = { x: snap((node.position.x || NODE_START_X) + 42), y: snap((node.position.y || NODE_START_Y) + 42) };
            map[node.id] = copy.id;
            copies.push(copy);
        });
        var copiedEdges = (state.edges || []).filter(function (edge) {
            return map[edge.from] && map[edge.to];
        }).map(function (edge) {
            var next = Object.assign({}, edge);
            next.from = map[edge.from];
            next.to = map[edge.to];
            return next;
        });
        state.nodes = state.nodes.concat(copies);
        state.edges = state.edges.concat(copiedEdges);
        state.selectedNodes = copies.map(function (node) { return node.id; });
        state.selected = state.selectedNodes[0] || null;
        clearExecutionState();
        renderCanvas();
        toast(copies.length + ' nó(s) duplicado(s).', 'success');
    }

    function exportFlowJson() {
        var payload = {
            name: qs('#as-flow-name').value || 'Fluxo Automação Studio',
            exported_at: new Date().toISOString(),
            flow: { nodes: state.nodes, edges: autoEdges(), meta: { created_with: 'Automação Studio', actor: 'N8n' } }
        };
        var blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
        var url = URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.href = url;
        link.download = slug(payload.name) + '.json';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        toast('Fluxo exportado em JSON.', 'success');
    }

    function fitWorkflow() {
        var canvas = qs('#as-canvas');
        if (!canvas || !state.nodes.length) { return; }
        setZoom(Math.min(1.12, Math.max(0.72, canvas.clientWidth / Math.max(760, workflowWidth()))), { silent: true });
        canvas.scrollLeft = Math.max(0, ((workflowWidth() * state.zoom) - canvas.clientWidth) / 2);
        canvas.scrollTop = 0;
        renderEdges();
        renderWorkflowStatus();
        renderContextMenu();
    }

    function applyTemplate(kind) {
        pushHistory('aplicar receita');
        var baseY = NODE_START_Y;
        if (kind === 'password_reset') {
            qs('#as-flow-id').value = '0';
            qs('#as-flow-name').value = 'Troca de senha AD com N8n';
            state.nodes = [
                { id: id(), type: 'trigger.manual', position: { x: NODE_START_X, y: baseY }, config: {} },
                { id: id(), type: 'cohab.camg_guard', position: { x: NODE_START_X + NODE_GAP, y: baseY }, config: { target_directory: '{{directory}}', unsafe_actions: ['disable', 'lock', 'block'] } },
                { id: id(), type: 'ad.select_connection', position: { x: NODE_START_X + NODE_GAP * 2, y: baseY }, config: { allowed_connections: ['ad_cohab', 'ad_camg'] } },
                { id: id(), type: 'ad.reset_password', position: { x: NODE_START_X + NODE_GAP * 3, y: baseY }, config: { mask_fields: ['new_password'], timeout: 30, fail_fast: true } },
                { id: id(), type: 'glpi.ticket_assume', position: { x: NODE_START_X + NODE_GAP * 4, y: baseY }, config: { ticket_id: '{{ticket_id}}', status_on_assume: 'EM ANDAMENTO' } },
                { id: id(), type: 'glpi.ticket_reply', position: { x: NODE_START_X + NODE_GAP * 5, y: baseY }, config: { ticket_id: '{{ticket_id}}', message: 'Senha alterada com sucesso.' } },
                { id: id(), type: 'glpi.ticket_close', position: { x: NODE_START_X + NODE_GAP * 6, y: baseY }, config: { ticket_id: '{{ticket_id}}', reason: 'Chamado concluido automaticamente pelo N8n.' } }
            ];
        } else {
            qs('#as-flow-id').value = '0';
            qs('#as-flow-name').value = 'Triagem GLPI com N8n';
            state.nodes = [
                { id: id(), type: 'trigger.ticket_created', position: { x: NODE_START_X, y: baseY }, config: { ticket_type: 'Senha' } },
                { id: id(), type: 'glpi.ticket_triage', position: { x: NODE_START_X + NODE_GAP, y: baseY }, config: { ticket_id: '{{ticket_id}}', priority_map: { senha: 'ALTA', acesso: 'MEDIA' } } },
                { id: id(), type: 'control.branch', position: { x: NODE_START_X + NODE_GAP * 2, y: baseY }, config: { condition: 'context.priority == "ALTA"', true_label: 'alta', false_label: 'normal' } },
                { id: id(), type: 'human.approval', position: { x: NODE_START_X + NODE_GAP * 3, y: baseY - 84 }, config: { approver_group: 'TI', timeout_minutes: 30 } },
                { id: id(), type: 'glpi.ticket_status', position: { x: NODE_START_X + NODE_GAP * 3, y: baseY + 98 }, config: { ticket_id: '{{ticket_id}}', status: 'EM ANDAMENTO', reason: 'Triagem automatica N8n.' } }
            ];
        }
        state.edges = [];
        clearSelection();
        clearExecutionState();
        renderCanvas();
        fitWorkflow();
        toast('Receita aplicada.', 'success');
    }


    function renderFlowInspector() {
        var panel = qs('#as-flow-inspector');
        if (!panel) { return; }
        var diagnostics = flowDiagnostics();
        var tone = diagnostics.errors.length ? 'error' : (diagnostics.warnings.length ? 'warning' : 'success');
        var icon = diagnostics.errors.length ? 'error' : (diagnostics.warnings.length ? 'rule' : 'verified');
        var items = diagnostics.errors.concat(diagnostics.warnings).slice(0, 1);
        panel.className = 'as-flow-inspector as-tone-' + tone;
        panel.innerHTML = '<div class="as-flow-inspector-head"><span class="material-symbols-outlined">' + icon + '</span><div><strong>Saúde</strong><small>' + diagnostics.score + '% pronto</small></div><em>' + state.nodes.length + ' nós</em></div>' +
            '<div class="as-flow-meter"><span style="width:' + diagnostics.score + '%"></span></div>' +
            (items.length ? '<p>' + esc(items[0]) + '</p>' : '<p>Fluxo consistente.</p>');
    }

    function categoryLabelFor(type) {
        var value = String(type || '');
        if (value.indexOf('trigger.') === 0) { return 'gatilho'; }
        if (value.indexOf('ad.') === 0) { return 'active directory'; }
        if (value.indexOf('linux.') === 0) { return 'linux'; }
        if (value.indexOf('glpi.') === 0) { return 'glpi'; }
        if (value.indexOf('http.') === 0 || value.indexOf('webhook.') === 0) { return 'api'; }
        if (value.indexOf('control.') === 0) { return 'controle'; }
        if (value.indexOf('security.') === 0) { return 'segurança'; }
        return 'bloco';
    }

    function flowDiagnostics() {
        var edges = normalizeEdges(autoEdges());
        var diagnostics = { errors: [], warnings: [], info: [], score: 100 };
        if (!state.nodes.length) {
            diagnostics.errors.push('Adicione pelo menos um nó.');
        }
        var triggers = state.nodes.filter(function (node) { return node.type.indexOf('trigger.') === 0; });
        if (!triggers.length) {
            diagnostics.warnings.push('Inclua um gatilho para deixar o início explícito.');
        }
        state.nodes.forEach(function (node) {
            nodeConnectivityIssues(node).forEach(function (issue) {
                diagnostics.warnings.push(labelFor(node.type) + ': ' + issue + '.');
            });
            if (node.type === 'control.branch') {
                var ports = edges.filter(function (edge) { return edge.from === node.id; }).map(function (edge) { return String(edge.fromPort || edge.branch || ''); });
                if (ports.indexOf('true') === -1 || ports.indexOf('false') === -1) {
                    diagnostics.warnings.push(labelFor(node.type) + ': conecte as saídas sim e não.');
                }
            }
            if (node.type.indexOf('glpi.ticket_') === 0 && !(node.config || {}).ticket_id) {
                diagnostics.warnings.push(labelFor(node.type) + ': informe ticket_id ou {{ticket_id}}.');
            }
        });
        if (hasExecutionCycle(edges)) {
            diagnostics.errors.push('Possível ciclo detectado. Revise as ligações.');
        }
        unreachableNodes(edges).forEach(function (node) {
            diagnostics.warnings.push(labelFor(node.type) + ': nó fora do caminho principal.');
        });
        var penalty = diagnostics.errors.length * 30 + diagnostics.warnings.length * 8;
        diagnostics.score = Math.max(0, Math.min(100, 100 - penalty));
        return diagnostics;
    }

    function hasExecutionCycle(edges) {
        var outgoing = {};
        edges.forEach(function (edge) {
            if (!outgoing[edge.from]) { outgoing[edge.from] = []; }
            outgoing[edge.from].push(edge.to);
        });
        var visiting = {};
        var visited = {};
        function visit(id) {
            if (visiting[id]) { return true; }
            if (visited[id]) { return false; }
            visiting[id] = true;
            var next = outgoing[id] || [];
            for (var i = 0; i < next.length; i++) {
                if (visit(next[i])) { return true; }
            }
            visiting[id] = false;
            visited[id] = true;
            return false;
        }
        return state.nodes.some(function (node) { return visit(node.id); });
    }

    function unreachableNodes(edges) {
        if (!state.nodes.length) { return []; }
        var graph = executionGraph();
        var starts = startExecutionNodes(graph);
        var seen = {};
        var queue = starts.map(function (node) { return node.id; });
        while (queue.length) {
            var id = queue.shift();
            if (seen[id]) { continue; }
            seen[id] = true;
            (graph.outgoing[id] || []).forEach(function (edge) {
                if (!seen[edge.to]) { queue.push(edge.to); }
            });
        }
        return state.nodes.filter(function (node) {
            return !node.disabled && !seen[node.id] && node.type.indexOf('trigger.') !== 0;
        });
    }

    function renderWorkflowStatus() {
        var bar = qs('#as-workflow-status');
        if (!bar) { return; }
        var edges = autoEdges();
        var disabled = state.nodes.filter(function (node) { return node.disabled; }).length;
        var selected = selectedNodeIds().length;
        var incomplete = state.nodes.filter(function (node) { return nodeConnectivityIssues(node).length; }).length;
        var health = flowDiagnostics();
        var connecting = state.connecting ? '<span class="as-status-connecting"><span class="material-symbols-outlined">cable</span>conectando...</span>' : '';
        bar.innerHTML = '<span><span class="material-symbols-outlined">account_tree</span>' + state.nodes.length + ' nos</span>' +
            '<span><span class="material-symbols-outlined">timeline</span>' + edges.length + ' ligacoes</span>' +
            '<span><span class="material-symbols-outlined">select_all</span>' + selected + ' selecionado(s)</span>' +
            '<span><span class="material-symbols-outlined">block</span>' + disabled + ' desabilitado(s)</span>' +
            '<span class="as-status-warning"><span class="material-symbols-outlined">priority_high</span>' + incomplete + ' incompleto(s)</span>' +
            '<span class="as-status-health"><span class="material-symbols-outlined">verified</span>' + health.score + '% saúde</span>' +
            connecting +
            '<span class="as-status-hotkeys">Clique na porta de saída e depois na entrada &middot; Esc cancela &middot; Ctrl+L layout &middot; Delete apagar</span>';
    }
    function flowPayload() {
        return {
            id: Number(qs('#as-flow-id').value || 0),
            name: qs('#as-flow-name').value,
            code: slug(qs('#as-flow-name').value),
            is_active: 1,
            flow_json: {
                nodes: state.nodes,
                edges: autoEdges(),
                meta: { version: 1, created_with: 'Automação Studio' }
            }
        };
    }

    function saveFlow(publish) {
        if (publish && !canPublishFlow()) { toast('Seu perfil nao pode publicar fluxos.', 'warning'); return; }
        if (!publish && !canEditFlow()) { toast('Seu perfil nao pode editar fluxos.', 'warning'); return; }
        var payload = flowPayload();
        var local = localFlowDiagnostics(payload.flow_json);
        if (publish && !local.valid) {
            qs('#as-validation').innerHTML = '<span class="as-badge error">Inválido</span>' + list(local.errors.concat(local.warnings));
            toast('Corrija os erros antes de publicar.', 'error');
            return;
        }
        api(publish ? 'publish_flow' : 'save_flow', payload).then(function (response) {
            qs('#as-flow-id').value = response.id;
            toast(publish ? 'Fluxo publicado.' : 'Rascunho salvo.', 'success');
            loadAll();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function validateFlow() {
        api('validate_flow', { flow_json: { nodes: state.nodes, edges: autoEdges() } }).then(function (response) {
            var data = response.data;
            qs('#as-validation').innerHTML = '<span class="as-badge ' + (data.valid ? 'success' : 'error') + '">' + (data.valid ? 'Válido' : 'Inválido') + '</span>' + list((data.errors || []).concat(data.warnings || []));
            toast(data.valid ? 'Fluxo válido.' : 'Fluxo inválido.', data.valid ? 'success' : 'error');
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function executeFlow() {
        runVisualExecution(null, true);
    }

    function executeSelectedNodeTrace() {
        if (!state.selected) {
            toast('Selecione um nó para executar isolado.', 'warning');
            return;
        }
        runVisualExecution(state.selected, false);
    }

    function runVisualExecution(onlyNodeId, runBackendAfter) {
        if (state.execution.running) { return; }
        clearExecutionState();
        state.execution.running = true;
        var context = {
            user_login: 'usuario.teste',
            ticket_id: 0,
            status: 'ok',
            last_status: 'ok',
            simulated_at: new Date().toISOString(),
            outputs: {}
        };
        var graph = executionGraph();
        var queue = onlyNodeId ? [findNode(onlyNodeId)].filter(Boolean) : startExecutionNodes(graph);
        var visits = {};
        renderCanvas();

        function finish(message, type) {
            state.execution.running = false;
            renderCanvas();
            if (runBackendAfter && type !== 'error') {
                executeBackendIfPossible();
                return;
            }
            toast(message, type || 'success');
        }

        function next() {
            if (!queue.length) {
                finish(runBackendAfter ? 'Simulação visual concluída.' : 'Diagnóstico concluído.', 'success');
                return;
            }
            var node = queue.shift();
            if (!node || node.disabled) {
                next();
                return;
            }
            visits[node.id] = (visits[node.id] || 0) + 1;
            if (visits[node.id] > 16) {
                state.execution.nodeStatus[node.id] = 'error';
                finish('Execução parada: possível loop no nó ' + labelFor(node.type), 'error');
                return;
            }

            state.execution.nodeStatus[node.id] = 'running';
            renderCanvas();

            window.setTimeout(function () {
                var result = simulateNode(node, context);
                context.last_status = result.status === 'error' ? 'error' : 'ok';
                context.last_node = node.type;
                context.outputs[node.id] = result.output;
                state.execution.nodeStatus[node.id] = result.status;
                state.execution.logs.push({ nodeId: node.id, type: node.type, input: result.input, output: result.output });
                renderCanvas();

                if (result.status === 'error') {
                    markOutgoingEdges(node.id, 'error', graph);
                    finish('Execução parada no nó: ' + labelFor(node.type), 'error');
                    return;
                }

                var chosenEdges = nextEdgesForExecution(node, result, graph);
                markBranchAlternatives(node, chosenEdges, graph);
                if (!chosenEdges.length || onlyNodeId) {
                    next();
                    return;
                }

                chosenEdges.forEach(function (edge) {
                    state.execution.edgeStatus[edgeKey(edge)] = 'running';
                });
                renderCanvas();

                window.setTimeout(function () {
                    chosenEdges.forEach(function (edge) {
                        var target = findNode(edge.to);
                        state.execution.edgeStatus[edgeKey(edge)] = target && target.disabled ? 'warning' : 'success';
                        if (target && !target.disabled) {
                            queue.push(target);
                        }
                    });
                    next();
                }, 180);
            }, Math.min(900, Math.max(220, Number((node.config || {}).delay_ms || 360))));
        }

        if (!queue.length) {
            finish('Nenhum nó executável encontrado.', 'warning');
            return;
        }
        next();
    }

    function localFlowDiagnostics(flow) {
        var errors = [];
        var warnings = [];
        var ids = {};
        (flow.nodes || []).forEach(function (node) {
            if (!node.id || !node.type) { errors.push('Existe nó sem id ou tipo.'); return; }
            if (ids[node.id]) { errors.push('Nó duplicado: ' + node.id); }
            ids[node.id] = true;
            var config = node.config || {};
            ['password', 'new_password', 'senha', 'token', 'secret', 'api_key'].forEach(function (key) {
                if (config[key] && config[key] !== '********') { errors.push('Nó ' + node.id + ' contém segredo persistido em config.'); }
            });
            if (node.type === 'linux.run_script' && (config.command || config.script)) { errors.push('Nó Linux deve usar script_id permitido, sem comando arbitrário.'); }
        });
        (flow.edges || []).forEach(function (edge) {
            if (!ids[edge.from] || !ids[edge.to]) { errors.push('Ligação aponta para nó inexistente.'); }
            if (edge.from === edge.to) { errors.push('Ligação circular no mesmo nó: ' + edge.from); }
        });
        return { valid: !errors.length, errors: errors, warnings: warnings };
    }

    function executionGraph() {
        var edges = normalizeEdges(autoEdges()).filter(function (edge) {
            return !!findNode(edge.from) && !!findNode(edge.to);
        });
        var incoming = {};
        var outgoing = {};
        edges.forEach(function (edge) {
            if (!incoming[edge.to]) { incoming[edge.to] = []; }
            if (!outgoing[edge.from]) { outgoing[edge.from] = []; }
            incoming[edge.to].push(edge);
            outgoing[edge.from].push(edge);
        });
        return { edges: edges, incoming: incoming, outgoing: outgoing };
    }

    function startExecutionNodes(graph) {
        var triggers = state.nodes.filter(function (node) {
            return !node.disabled && node.type.indexOf('trigger.') === 0;
        });
        if (triggers.length) {
            return sortNodesForExecution(triggers);
        }
        var roots = state.nodes.filter(function (node) {
            return !node.disabled && !(graph.incoming[node.id] || []).length;
        });
        if (roots.length) {
            return sortNodesForExecution(roots);
        }
        return sortNodesForExecution(state.nodes.filter(function (node) { return !node.disabled; })).slice(0, 1);
    }

    function sortNodesForExecution(nodes) {
        return nodes.slice().sort(function (a, b) {
            return ((a.position.x || 0) - (b.position.x || 0)) || ((a.position.y || 0) - (b.position.y || 0));
        });
    }

    function nextEdgesForExecution(node, result, graph) {
        var edges = (graph.outgoing[node.id] || []).filter(function (edge) {
            var target = findNode(edge.to);
            return target && !target.disabled;
        });
        if (!edges.length || result.status === 'error') {
            return [];
        }
        if (node.type === 'control.branch') {
            var branch = normalizeBranchDecision(result.branch || (result.output && result.output.branch), evaluateBranch(node, result.input.context));
            var selected = edges.filter(function (edge) {
                return String(edge.fromPort || edge.branch || '') === branch || String(edge.branch || '') === branch;
            });
            return selected.length ? selected : edges.slice(0, 1);
        }
        var port = result.status === 'warning' ? 'success' : 'success';
        var preferred = edges.filter(function (edge) {
            return String(edge.fromPort || 'success') === port;
        });
        return preferred.length ? preferred : edges;
    }

    function normalizeBranchDecision(value, fallback) {
        if (String(value) === 'false') { return 'false'; }
        if (String(value) === 'true') { return 'true'; }
        return fallback ? 'true' : 'false';
    }

    function evaluateBranch(node, context) {
        var config = node.config || {};
        var condition = String(config.condition || '').trim();
        if (!condition) { return true; }
        var lower = condition.toLowerCase();
        if (lower === 'false' || lower.indexOf('false_path') >= 0 || lower.indexOf('não') >= 0) {
            return false;
        }
        var match = condition.match(/context\.([a-zA-Z0-9_]+)\s*={1,2}\s*["']?([^"']+)["']?/);
        if (match) {
            return String(context[match[1]] == null ? '' : context[match[1]]) === String(match[2]);
        }
        return true;
    }

    function markBranchAlternatives(node, chosenEdges, graph) {
        if (node.type !== 'control.branch') { return; }
        var chosen = {};
        chosenEdges.forEach(function (edge) { chosen[edgeKey(edge)] = true; });
        (graph.outgoing[node.id] || []).forEach(function (edge) {
            if (!chosen[edgeKey(edge)]) {
                state.execution.edgeStatus[edgeKey(edge)] = 'skipped';
            }
        });
    }

    function markOutgoingEdges(nodeId, status, graph) {
        (graph.outgoing[nodeId] || []).forEach(function (edge) {
            state.execution.edgeStatus[edgeKey(edge)] = status;
        });
    }

    function executeBackendIfPossible() {
        var flowId = Number(qs('#as-flow-id').value || 0);
        if (!flowId) {
            toast('Simulação concluída. Salve e publique para executar no backend.', 'warning');
            return;
        }
        api('execute_flow', {
            flow_id: flowId,
            context: { user_login: 'usuario.teste', new_password: '__SEGREDO_RUNTIME_MASCARADO__', ticket_id: 0 }
        }).then(function (response) {
            toast(response.data.summary, response.data.status === 'error' ? 'error' : 'success');
            loadAll();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function simulateNode(node, context) {
        var config = node.config || {};
        var input = { context: context, config: config };
        if (config.force_error === true || node.type === 'control.error') {
            return { status: 'error', input: input, output: { message: 'Falha simulada ou nó de erro controlado.', node: node.type } };
        }
        if (node.type === 'control.delay') {
            return { status: 'success', input: input, output: { message: 'Delay aplicado antes do próximo nó.', delay: config.amount + ' ' + config.unit } };
        }
        if (node.type === 'trigger.cronos') {
            return { status: 'success', input: input, output: { message: 'Cronos validou janela de agendamento.', schedule: config } };
        }
        if (node.type === 'control.branch') {
            var branchDecision = evaluateBranch(node, context) ? 'true' : 'false';
            return { status: 'success', branch: branchDecision, input: input, output: { message: 'Bifurcação avaliada.', condition: config.condition || 'true_path', branch: branchDecision, label: branchDecision === 'true' ? (config.true_label || 'sim') : (config.false_label || 'não') } };
        }
        if (node.type === 'cohab.camg_guard') {
            var payload = JSON.stringify([config, context]).toLowerCase();
            var unsafe = ['disable', 'desabilitar', 'bloquear', 'lock', 'block'].some(function (word) { return payload.indexOf(word) >= 0; });
            return { status: (payload.indexOf('camg') >= 0 && unsafe) ? 'error' : 'success', input: input, output: { message: 'Guard CAMG validado.', camg_detectado: payload.indexOf('camg') >= 0 } };
        }
        if (node.type === 'cohab.secret_mask') {
            return { status: 'success', input: input, output: { message: 'Campos sensíveis mascarados no diagnóstico.', mask_fields: config.fields || ['password', 'new_password'] } };
        }
        if (node.type === 'human.approval') {
            return { status: 'warning', input: input, output: { message: 'Aguardaria aprovação humana.', approver_group: config.approver_group || 'TI' } };
        }
        if (node.type.indexOf('glpi.ticket_') === 0) {
            return { status: 'success', input: input, output: { message: 'Ação GLPI seria executada como N8n.', actor: 'N8n', ticket_id: config.ticket_id || context.ticket_id } };
        }
        return { status: 'success', input: input, output: { message: 'Nó processado em simulação.', node: node.type } };
    }
    function orderedExecutableNodes() {
        return state.nodes.slice().filter(function (node) { return !node.disabled; }).sort(function (a, b) {
            return ((a.position.x || 0) - (b.position.x || 0)) || ((a.position.y || 0) - (b.position.y || 0));
        });
    }

    function markIncomingEdge(nodeId, status) {
        autoEdges().forEach(function (edge) {
            if (edge.to === nodeId || (edge.from === nodeId && status === 'running')) {
                state.execution.edgeStatus[edgeKey(edge)] = status;
            }
        });
    }

    function startDrag(event, node, element) {
        if (event.button !== undefined && event.button !== 0) {
            return;
        }
        var rect = element.getBoundingClientRect();
        if (!isSelected(node.id)) {
            selectNode(node.id, event.ctrlKey || event.metaKey || event.shiftKey);
        }
        state.dragging = {
            id: node.id,
            moved: false,
            snapshot: flowSnapshot(),
            offsetX: (event.clientX - rect.left) / state.zoom,
            offsetY: (event.clientY - rect.top) / state.zoom
        };
        document.body.classList.add('as-is-dragging');
        if (element.setPointerCapture) {
            element.setPointerCapture(event.pointerId);
        }
        renderNodeForm();
    }

    function scheduleRenderEdges() {
        if (state.edgeFrame) {
            return;
        }
        state.edgeFrame = window.requestAnimationFrame(function () {
            state.edgeFrame = null;
            renderEdges();
        });
    }

    function renderEdges() {
        var layer = qs('#as-edges');
        if (!layer) {
            return;
        }

        var svg = qs('#as-edge-svg');
        if (!svg) {
            svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.id = 'as-edge-svg';
            svg.setAttribute('class', 'as-edge-svg');
            layer.appendChild(svg);
        }
        svg.setAttribute('width', String(Math.max(1, workflowWidth() + 120)));
        svg.setAttribute('height', String(Math.max(1, workflowHeight() + 120)));
        svg.setAttribute('viewBox', '0 0 ' + Math.max(1, workflowWidth() + 120) + ' ' + Math.max(1, workflowHeight() + 120));

        var existing = {};
        qsa('#as-edge-svg .as-edge-path').forEach(function (line) {
            if (line.dataset.edgeKey) {
                existing[line.dataset.edgeKey] = line;
            }
        });
        var existingLabels = {};
        qsa('#as-edge-svg .as-edge-label').forEach(function (label) {
            if (label.dataset.edgeKey) {
                existingLabels[label.dataset.edgeKey] = label;
            }
        });

        var active = {};
        autoEdges().forEach(function (edge) {
            var from = findNode(edge.from);
            var to = findNode(edge.to);
            if (!from || !to) {
                return;
            }

            var key = edgeKey(edge);
            var sourcePort = edge.fromPort || edge.branch || 'success';
            var targetPort = edge.toPort || 'in';
            var x1 = (from.position.x || 0) + NODE_WIDTH;
            var y1 = (from.position.y || 0) + portOffsetY(from, sourcePort, 'out');
            var x2 = (to.position.x || 0);
            var y2 = (to.position.y || 0) + portOffsetY(to, targetPort, 'in');
            var route = softRoute(x1, y1, x2, y2);

            var line = existing[key];
            if (!line) {
                line = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                line.dataset.edgeKey = key;
                svg.appendChild(line);
            }

            var edgeStatus = state.execution.edgeStatus[key] || '';
            line.setAttribute('class', 'as-edge-path as-edge' + (edgeStatus ? ' as-edge-' + edgeStatus : '') + (edge.branch ? ' as-edge-branch' : ''));
            line.setAttribute('d', route.path);
            active[key] = true;

            var label = existingLabels[key];
            if (edge.label) {
                if (!label) {
                    label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                    label.dataset.edgeKey = key;
                    svg.appendChild(label);
                }
                label.setAttribute('class', 'as-edge-label');
                label.setAttribute('x', String(route.labelX));
                label.setAttribute('y', String(route.labelY));
                label.textContent = edge.label;
                active[key + ':label'] = true;
            } else if (label) {
                label.remove();
            }
        });

        Object.keys(existing).forEach(function (key) {
            if (!active[key]) {
                existing[key].remove();
            }
        });
        Object.keys(existingLabels).forEach(function (key) {
            if (!active[key + ':label']) {
                existingLabels[key].remove();
            }
        });
    }
    function softRoute(x1, y1, x2, y2) {
        var points;
        if (Math.abs(y2 - y1) < 8) {
            points = [[x1, y1], [x2, y2]];
        } else if (x2 >= x1 + 72) {
            var midX = roundPath((x1 + x2) / 2);
            points = [[x1, y1], [midX, y1], [midX, y2], [x2, y2]];
        } else {
            var outX = roundPath(x1 + 82);
            var inX = roundPath(x2 - 48);
            var midY = roundPath((y1 + y2) / 2);
            points = [[x1, y1], [outX, y1], [outX, midY], [inX, midY], [inX, y2], [x2, y2]];
        }
        var path = roundedPath(points, 8);
        var labelPoint = points[Math.max(1, Math.floor(points.length / 2))] || [x2, y2];
        return {
            path: path,
            labelX: roundPath(labelPoint[0]),
            labelY: roundPath(labelPoint[1] - 12)
        };
    }

    function orthogonalRoute(x1, y1, x2, y2) {
        return softRoute(x1, y1, x2, y2);
    }
    function roundedPath(points, radius) {
        if (!points.length) { return ''; }
        if (points.length === 1) { return 'M ' + roundPath(points[0][0]) + ' ' + roundPath(points[0][1]); }
        var path = ['M', roundPath(points[0][0]), roundPath(points[0][1])];
        for (var i = 1; i < points.length; i++) {
            var previous = points[i - 1];
            var current = points[i];
            var next = points[i + 1];
            if (!next) {
                path.push('L', roundPath(current[0]), roundPath(current[1]));
                continue;
            }
            var inPoint = cornerPoint(current, previous, radius);
            var outPoint = cornerPoint(current, next, radius);
            path.push('L', roundPath(inPoint[0]), roundPath(inPoint[1]));
            path.push('Q', roundPath(current[0]), roundPath(current[1]), roundPath(outPoint[0]), roundPath(outPoint[1]));
        }
        return path.join(' ');
    }

    function cornerPoint(origin, towards, radius) {
        var dx = towards[0] - origin[0];
        var dy = towards[1] - origin[1];
        var distance = Math.max(1, Math.sqrt(dx * dx + dy * dy));
        var amount = Math.min(radius, distance / 2);
        return [origin[0] + (dx / distance) * amount, origin[1] + (dy / distance) * amount];
    }

    function roundPath(value) {
        return Math.round(Number(value) * 10) / 10;
    }
    function autoEdges() {
        if (state.edges && state.edges.length) {
            var explicitEdges = normalizeEdges(state.edges).filter(function (edge) {
                return findNode(edge.from) && findNode(edge.to);
            });
            if (explicitEdges.length) {
                return explicitEdges;
            }
        }
        var ordered = state.nodes.slice().sort(function (a, b) {
            return (a.position.x || 0) - (b.position.x || 0);
        });
        var edges = [];
        for (var i = 0; i < ordered.length - 1; i++) {
            if (ordered[i].type === 'control.branch' && ordered[i + 1] && ordered[i + 2]) {
                edges.push({ from: ordered[i].id, to: ordered[i + 1].id, fromPort: 'true', toPort: 'in', label: 'sim', branch: 'true' });
                edges.push({ from: ordered[i].id, to: ordered[i + 2].id, fromPort: 'false', toPort: 'in', label: 'não', branch: 'false' });
                i++;
            } else {
                edges.push({ from: ordered[i].id, to: ordered[i + 1].id, fromPort: 'success', toPort: 'in' });
            }
        }
        return edges;
    }

    function collapseDefaultRails() {
        var shell = qs('.as-studio-shell');
        if (!shell) {
            return;
        }
        shell.classList.add('as-flows-collapsed', 'as-properties-collapsed');
        updateRailToggleStates();
    }

    function updateRailToggleStates() {
        var shell = qs('.as-studio-shell');
        if (!shell) {
            return;
        }
        var flowsCollapsed = shell.classList.contains('as-flows-collapsed');
        var propertiesCollapsed = shell.classList.contains('as-properties-collapsed');
        var flowButton = qs('[data-action="toggle-flows"]');
        var propertiesButton = qs('[data-action="toggle-properties"]');
        if (flowButton) {
            flowButton.title = flowsCollapsed ? 'Expandir lista de fluxos' : 'Recolher lista de fluxos';
            var flowIcon = flowButton.querySelector('.material-symbols-outlined');
            if (flowIcon) { flowIcon.textContent = flowsCollapsed ? 'chevron_right' : 'chevron_left'; }
        }
        if (propertiesButton) {
            propertiesButton.title = propertiesCollapsed ? 'Expandir propriedades' : 'Recolher propriedades';
            var propertiesIcon = propertiesButton.querySelector('.material-symbols-outlined');
            if (propertiesIcon) { propertiesIcon.textContent = propertiesCollapsed ? 'chevron_left' : 'chevron_right'; }
        }
    }

    function toggleFlows() {
        var shell = qs('.as-studio-shell');
        if (!shell) {
            return;
        }
        shell.classList.toggle('as-flows-collapsed');
        updateRailToggleStates();
        setTimeout(renderEdges, 220);
    }


    function toggleProperties() {
        var shell = qs('.as-studio-shell');
        if (!shell) {
            return;
        }
        shell.classList.toggle('as-properties-collapsed');
        updateRailToggleStates();
        setTimeout(renderEdges, 220);
    }
    function setZoom(nextZoom, options) {
        options = options || {};
        var canvas = qs('#as-canvas');
        var previousZoom = state.zoom;
        var zoom = Math.max(0.45, Math.min(1.8, Number(nextZoom) || 1));
        state.zoom = Math.round(zoom * 100) / 100;

        if (canvas && options.focusEvent) {
            var rect = canvas.getBoundingClientRect();
            var originX = (options.focusEvent.clientX - rect.left + canvas.scrollLeft) / previousZoom;
            var originY = (options.focusEvent.clientY - rect.top + canvas.scrollTop) / previousZoom;
            canvas.scrollLeft = (originX * state.zoom) - (options.focusEvent.clientX - rect.left);
            canvas.scrollTop = (originY * state.zoom) - (options.focusEvent.clientY - rect.top);
        }

        syncZoomControls();
        applyZoom();
        if (!options.silent) {
            renderEdges();
        }
    }

    function applyZoom() {
        var workspace = qs('#as-workspace');
        var canvas = qs('#as-canvas');
        if (!workspace) {
            return;
        }
        var visibleWidth = canvas ? Math.ceil(canvas.clientWidth / state.zoom) : 980;
        var visibleHeight = canvas ? Math.ceil(canvas.clientHeight / state.zoom) : 520;
        workspace.style.transform = 'scale(' + state.zoom + ')';
        workspace.style.width = Math.max(visibleWidth + 160, workflowWidth()) + 'px';
        workspace.style.height = Math.max(visibleHeight + 120, workflowHeight()) + 'px';
    }

    function syncZoomControls() {
        var value = Math.round(state.zoom * 100);
        var input = qs('#as-zoom-input');
        var label = qs('#as-zoom-label');
        if (input) {
            input.value = String(value);
        }
        if (label) {
            label.textContent = value + '%';
        }
    }

    function workflowWidth() {
        return Math.max.apply(null, state.nodes.map(function (node) {
            return Number(node.position.x || 0);
        }).concat([0])) + 360;
    }

    function workflowHeight() {
        return Math.max.apply(null, state.nodes.map(function (node) {
            return Number(node.position.y || 0);
        }).concat([0])) + 220;
    }

    function toneFor(type) {
        type = String(type || '').toLowerCase();
        if (type.indexOf('trigger.') === 0) {
            return 'trigger';
        }
        if (type.indexOf('ad.') === 0 || type.indexOf('ldap') >= 0) {
            return 'ad';
        }
        if (type.indexOf('linux.') === 0 || type.indexOf('script') >= 0) {
            return 'linux';
        }
        if (type.indexOf('glpi.') === 0 || type.indexOf('ticket') >= 0) {
            return 'glpi';
        }
        if (type.indexOf('http.') === 0 || type.indexOf('webhook') >= 0 || type.indexOf('api') >= 0) {
            return 'http';
        }
        if (type.indexOf('control.error') === 0 || type.indexOf('error') >= 0) {
            return 'error';
        }
        if (type.indexOf('control.success') === 0 || type.indexOf('success') >= 0) {
            return 'success';
        }
        if (type.indexOf('cohab.') === 0 || type.indexOf('security') >= 0 || type.indexOf('guard') >= 0) {
            return 'security';
        }
        if (type.indexOf('human.') === 0 || type.indexOf('approval') >= 0) {
            return 'approval';
        }
        if (type.indexOf('audit') >= 0 || type.indexOf('governance') >= 0) {
            return 'governance';
        }
        if (type.indexOf('control.') === 0 || type.indexOf('condition') >= 0 || type.indexOf('if') >= 0) {
            return 'control';
        }
        return 'default';
    }

    function categoryFor(block) {
        var category = String((block && block.category) || '').toLowerCase();
        if (category === 'trigger') { return 'Gatilho'; }
        if (category === 'identity') { return 'Identidade'; }
        if (category === 'execution') { return 'Execução'; }
        if (category === 'ticket') { return 'Chamado'; }
        if (category === 'control') { return 'Controle'; }
        if (category === 'security') { return 'Segurança'; }
        if (category === 'approval') { return 'Aprovação'; }
        if (category === 'governance') { return 'Governança'; }
        if (category === 'integration') { return 'Integração'; }
        return category || 'Bloco';
    }    function defaultConfigFor(type) {
        if (type === 'trigger.cronos') { return { schedule_type: 'interval', every: 15, unit: 'minutes', start_at: '', timezone: 'America/Sao_Paulo' }; }
        if (type === 'control.delay') { return { amount: 5, unit: 'seconds', delay_ms: 5000 }; }
        if (type === 'control.branch') { return { condition: 'context.status == "ok"', true_label: 'sim', false_label: 'não' }; }
        if (type === 'human.approval') { return { approver_group: 'TI', timeout_minutes: 30, required: true }; }
        if (type === 'cohab.camg_guard') { return { target_directory: '{{directory}}', unsafe_actions: ['disable', 'lock', 'block'], policy: 'CAMG nunca deve ser bloqueado/desativado' }; }
        if (type === 'cohab.secret_mask') { return { fields: ['password', 'new_password', 'token', 'secret'], mode: 'mask' }; }
        if (type === 'cohab.audit_note') { return { message: 'Evento auditado pela automacao.', severity: 'info' }; }
        if (type === 'http.internal_webhook') { return { method: 'POST', url: '/glpi/includes/api/webhook/receive.php?slug=', timeout: 20, mask_response_fields: ['password', 'token'] }; }
        if (type === 'glpi.ticket_assume') { return { ticket_id: '{{ticket_id}}', status_on_assume: 'EM ANDAMENTO' }; }
        if (type === 'glpi.ticket_reply') { return { ticket_id: '{{ticket_id}}', message: 'Atualizacao automatica registrada por N8n.' }; }
        if (type === 'glpi.ticket_status') { return { ticket_id: '{{ticket_id}}', status: 'EM ANDAMENTO', reason: 'Status alterado pela automacao N8n.' }; }
        if (type === 'glpi.ticket_close') { return { ticket_id: '{{ticket_id}}', reason: 'Chamado concluido pela automacao N8n.' }; }
        if (type === 'glpi.ticket_triage') { return { ticket_id: '{{ticket_id}}', priority_map: { senha: 'ALTA', acesso: 'MEDIA', outros: 'BAIXA' }, assign_to_n8n: true }; }
        if (type === 'glpi.ticket_update') { return { ticket_id: '{{ticket_id}}', action: 'status', status: 'EM ANDAMENTO', message: '' }; }
        return {};
    }
    function shapeFor(type) {
        type = String(type || '');
        if (type === 'control.branch') { return 'diamond'; }
        if (type === 'control.success' || type === 'control.error') { return 'square'; }
        if (type.indexOf('trigger.') === 0 || type === 'control.delay') { return 'circle'; }
        if (type.indexOf('control.') === 0) { return 'diamond'; }
        return 'square';
    }

    function iconFor(type) {
        type = String(type || '');
        if (type === 'trigger.cronos') { return 'schedule'; }
        if (type === 'control.delay') { return 'timer'; }
        if (type === 'control.branch') { return 'call_split'; }
        if (type === 'human.approval') { return 'approval'; }
        if (type === 'cohab.camg_guard') { return 'policy'; }
        if (type === 'cohab.secret_mask') { return 'shield_lock'; }
        if (type === 'cohab.audit_note') { return 'fact_check'; }
        if (type === 'http.internal_webhook') { return 'webhook'; }
        if (type === 'glpi.ticket_assume') { return 'support_agent'; }
        if (type === 'glpi.ticket_reply') { return 'forum'; }
        if (type === 'glpi.ticket_status') { return 'published_with_changes'; }
        if (type === 'glpi.ticket_close') { return 'task_alt'; }
        if (type === 'glpi.ticket_triage') { return 'rule_settings'; }
        if (type.indexOf('trigger.') === 0) { return 'play_circle'; }
        if (type.indexOf('ad.') === 0) { return 'admin_panel_settings'; }
        if (type.indexOf('linux.') === 0) { return 'terminal'; }
        if (type.indexOf('glpi.') === 0) { return 'confirmation_number'; }
        if (type.indexOf('http.') === 0) { return 'webhook'; }
        return 'extension';
    }
    function labelFor(type) {
        var block = state.catalog.filter(function (item) {
            return item.code === type;
        })[0];
        return block ? block.name : type;
    }

    function findNode(value) {
        return state.nodes.filter(function (node) {
            return node.id === value;
        })[0];
    }

    function isFlowEditorActive() {
        var panel = qs('#as-flows');
        return !!panel && panel.classList.contains('active');
    }

    function isTypingTarget(target) {
        if (!target) {
            return false;
        }
        var tag = String(target.tagName || '').toLowerCase();
        return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
    }

    function id() {
        return 'node_' + Math.random().toString(16).slice(2, 10);
    }

    function snap(value) {
        return Math.round(value / 14) * 14;
    }

    function cssEsc(value) {
        return String(value).replace(/[^a-zA-Z0-9_-]/g, '\\$&');
    }

    function slug(value) {
        return String(value || 'fluxo')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_|_$/g, '') || 'fluxo';
    }


    function clearSelection() {
        state.selected = null;
        state.selectedNodes = [];
    }

    function selectNode(nodeId, additive) {
        if (additive) {
            if (state.selectedNodes.indexOf(nodeId) === -1) {
                state.selectedNodes.push(nodeId);
            } else {
                state.selectedNodes = state.selectedNodes.filter(function (value) { return value !== nodeId; });
            }
            state.selected = state.selectedNodes[state.selectedNodes.length - 1] || null;
        } else {
            state.selected = nodeId;
            state.selectedNodes = [nodeId];
        }
    }

    function isSelected(nodeId) { return state.selectedNodes.indexOf(nodeId) !== -1 || state.selected === nodeId; }

    function selectedNodeIds() {
        var ids = state.selectedNodes.slice();
        if (state.selected && ids.indexOf(state.selected) === -1) { ids.push(state.selected); }
        return ids.filter(Boolean);
    }

    function selectedIdsForMove(nodeId) { return isSelected(nodeId) && selectedNodeIds().length > 1 ? selectedNodeIds() : [nodeId]; }

    function clearExecutionState() { state.execution = { running: false, nodeStatus: {}, edgeStatus: {}, logs: [] }; }

    function edgeKey(edge) { return String(edge.from || '') + ':' + String(edge.fromPort || edge.branch || 'success') + '>' + String(edge.to || '') + ':' + String(edge.toPort || 'in'); }

    document.addEventListener('DOMContentLoaded', init);
})();













