(function () {
    const API = "includes/api/admin/admin_automation.php";
    const WEBHOOK_RECEIVER_API = "includes/api/admin/admin_webhook_receiver.php";
    const ABSENCE_CODES = ["FERIAS", "ATESTADO", "AFASTAMENTO"];
    const CAMG_UNLOCK_MONITOR_CODE = "MONITOR_DESBLOQUEIO_CAMG";
    let currentConfig = null;
    let ticketCatalog = [];
    let statusCatalog = [];
    let automationCatalog = [];
    let agents = [];
    let agentQueues = [];
    let loaded = false;
    let loadingPromise = null;
    let webhookReceiverLoaded = false;
    let webhookReceiverOptions = {
        users: [],
        ticket_types: [],
        ticket_motives: []
    };
    const DEFAULT_WEBHOOK_PAYLOAD_EXAMPLE = JSON.stringify({
        action: "create",
        title: "Alerta externo",
        description: "Falha detectada",
        severity: "high",
        host: "srv-01"
    }, null, 2);

    const TAB_META = {
        overview: {
            icon: "dashboard_customize",
            title: "Visão geral",
            text: "Acompanhe as regras cadastradas, modelos rápidos e o mapa operacional da automação."
        },
        builder: {
            icon: "rule_settings",
            title: "Regras de automação",
            text: "Monte regras por tipo e motivo de chamado, escolhendo executor, ação, resposta e encerramento."
        },
        connectors: {
            icon: "settings_ethernet",
            title: "Agentes e executores",
            text: "Cadastre agente Python Linux, n8n ou outros executores e veja quem pode processar cada automação."
        },
        integrations: {
            icon: "webhook",
            title: "Webhooks por tópico",
            text: "Separe recebimento, envio, SGH/COHAB, GLPI chamados, n8n/API e ponte do agente Python."
        },
        ops: {
            icon: "terminal",
            title: "Fila e operação",
            text: "Acompanhe jobs, crie testes de fila e faça manutenção de execuções com erro."
        },
        "envio-lote": {
            icon: "contact_mail",
            title: "Envio em Lote",
            text: "Importe contratos do xlsx, gerencie templates de e-mail com anexo e envie em lote para os titulares."
        }
    };

    function escapeHtml(value) {
        return String(value ?? "").replace(/[&<>"']/g, (m) => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        }[m]));
    }

    function toast(message, type = "success") {
        if (window.adminToast) window.adminToast(message, type);
    }

    async function request(payload = null) {
        const options = payload
            ? {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": window.CSRF_TOKEN || ""
                },
                body: JSON.stringify({ ...payload, csrf_token: window.CSRF_TOKEN || "" })
            }
            : { method: "GET" };

        const response = await fetch(API, options);
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.success !== true) {
            throw new Error(data.message || "Falha ao processar automação.");
        }
        return data;
    }

    function value(id) {
        return document.getElementById(id)?.value?.trim() || "";
    }

    function setValue(id, val) {
        const el = document.getElementById(id);
        if (el) el.value = val ?? "";
    }

    function selectedOptionText(id) {
        const el = document.getElementById(id);
        return el && el.selectedOptions && el.selectedOptions.length ? el.selectedOptions[0].textContent.trim() : "";
    }

    function normalizeText(value) {
        return String(value || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toLowerCase();
    }

    function formatDateTime(value) {
        if (!value) return "";
        const parsed = new Date(value);
        if (Number.isNaN(parsed.getTime())) return String(value);
        return parsed.toLocaleString("pt-BR");
    }

    function statusLabel(status) {
        const labels = {
            pending: "Pendente",
            claimed: "Em execucao",
            running: "Em execucao",
            completed: "Concluido",
            failed: "Falhou",
            cancelled: "Cancelado"
        };
        return labels[status] || status || "-";
    }

    function isAbsenceCode(code) {
        return ABSENCE_CODES.includes(code || value("automationRuleCode"));
    }

    function isCamgUnlockMonitor(code) {
        return (code || value("automationRuleCode")) === CAMG_UNLOCK_MONITOR_CODE;
    }

    function defaultResponseFor(code) {
        if (isAbsenceCode(code)) {
            return "Retorno processado pela automação. Senha provisória: {{senha_provisoria}}. COHAB desbloqueado e CAMG atualizado.";
        }
        if (isCamgUnlockMonitor(code)) {
            return "Monitoramento CAMG executado. Usuários verificados: {{usuarios_verificados}}. Desbloqueios realizados: {{desbloqueios_realizados}}.";
        }
        if (code === "RESET_SENHA") {
            return "Solicitação processada pela automação. Siga as orientações enviadas.";
        }
        return "Solicitação processada pela automação. Resultado: {{resultado}}.";
    }

    function fillSettings(settings = {}) {
        setValue("automationApiBaseUrl", settings.api_base_url || "");
        setValue("automationApiKeyFallback", "");
        const fallbackHint = document.getElementById("automationApiKeyFallbackHint");
        if (fallbackHint) fallbackHint.textContent = settings.api_key_set ? "Chave global legada salva. Preencha apenas se quiser trocar." : "Nenhuma chave global salva.";
        setValue("automationCategoryName", settings.category_name || "Alteracao de Senha");
        setValue("automationDefaultAdTarget", settings.default_ad_target || "cohab");
        setValue("automationTokenMinutes", settings.token_expiration_minutes || 30);
        setValue("automationTechId", settings.glpi_tech_id || "");
        setValue("automationEnabled", settings.enabled ? "1" : "0");
        setValue("automationNotes", settings.notes || "");
    }

    function executorLabel(rule = {}) {
        const labels = {
            python_agent: "Agente Python Linux",
            n8n_webhook: "n8n Webhook",
            hybrid: "Hibrido"
        };
        const agentId = parseInt(rule.executor_agent_id || "0", 10);
        const agent = agentId > 0 ? agents.find((item) => Number(item.id) === agentId) : null;
        const parts = [labels[rule.executor_type] || labels.python_agent];
        if (agent) parts.push(agent.name);
        if (rule.n8n_webhook_type) parts.push("n8n: " + rule.n8n_webhook_type);
        if (rule.webhook_url) parts.push("webhook customizado");
        return parts.join(" / ");
    }

    function renderRules(rules = []) {
        const list = document.getElementById("automationRulesList");
        if (!list) return;

        if (!rules.length) {
            list.innerHTML = '<div class="automation-empty">Nenhuma automação cadastrada.</div>';
            return;
        }

        list.innerHTML = rules.map((rule) => {
            const statusInfo = [
                rule.ticket_status_on_create ? `Ao criar: ${escapeHtml(rule.ticket_status_on_create)}` : "",
                rule.ticket_status_on_success ? `Sucesso: ${escapeHtml(rule.ticket_status_on_success)}` : ""
            ].filter(Boolean).join(" - ");
            const custom = rule.custom_fields || {};
            const schedule = custom.schedule_start_time
                ? `Inicio ${escapeHtml(custom.schedule_start_time)} - Retorno ${escapeHtml(custom.schedule_return_time || "00:01")}`
                : "";
            const monitor = custom.interval_minutes
                ? `Monitor: a cada ${escapeHtml(custom.interval_minutes)} minuto(s) - usuarios: ${escapeHtml((custom.camg_user_logins || []).length || 0)}`
                : "";

            return `
                <article class="automation-rule-item ${rule.enabled ? "is-enabled" : "is-disabled"}">
                    <div class="automation-rule-main">
                        <span class="material-symbols-outlined">${rule.enabled ? "play_circle" : "pause_circle"}</span>
                        <div>
                            <strong>${escapeHtml(rule.name)}</strong>
                            <small>Automacao: ${escapeHtml(rule.automation_label || rule.automation_code || "RESET_SENHA")}</small>
                            <small>Executor: ${escapeHtml(executorLabel(rule))}</small>
                            <small>Tipo: ${escapeHtml(rule.ticket_type_name || rule.category_name)}${rule.ticket_motive_name ? " - Motivo: " + escapeHtml(rule.ticket_motive_name) : ""} - AD: ${escapeHtml(rule.ad_target || "auto")}</small>
                            ${statusInfo ? `<small>${statusInfo}</small>` : ""}
                            ${schedule ? `<small>${schedule}</small>` : ""}
                            ${monitor ? `<small>${monitor}</small>` : ""}
                            ${rule.response_template ? `<p>Resposta: ${escapeHtml(rule.response_template)}</p>` : ""}
                            ${rule.keywords ? `<p>Palavras-chave: ${escapeHtml(rule.keywords)}</p>` : ""}
                            ${rule.description ? `<p>${escapeHtml(rule.description)}</p>` : ""}
                        </div>
                    </div>
                    <div class="automation-rule-actions">
                        <button type="button" class="btn-secondary btn-toggle-state" data-automation-toggle="${escapeHtml(rule.id)}" data-enabled="${rule.enabled ? "0" : "1"}" data-state="${rule.enabled ? "active" : "inactive"}">
                            <span class="material-symbols-outlined">${rule.enabled ? "pause" : "play_arrow"}</span>
                            ${rule.enabled ? "Pausar" : "Ativar"}
                        </button>
                        ${rule.enabled ? `
                            <button type="button" class="btn-secondary automation-edit-locked" disabled title="Pause a automação para editar">
                                <span class="material-symbols-outlined">lock</span>
                                Pause para editar
                            </button>
                        ` : `
                            <button type="button" class="btn-secondary" data-automation-edit="${escapeHtml(rule.id)}">
                                <span class="material-symbols-outlined">edit</span>
                                Editar
                            </button>
                        `}
                        <button type="button" class="btn-secondary danger" data-automation-delete="${escapeHtml(rule.id)}">
                            <span class="material-symbols-outlined">delete</span>
                            Excluir
                        </button>
                    </div>
                </article>
            `;
        }).join("");
    }

    function renderAgents() {
        const list = document.getElementById("automationAgentsList");
        if (!list) return;

        if (!agents.length) {
            list.innerHTML = '<div class="automation-empty">Nenhuma conexao cadastrada.</div>';
            return;
        }

        list.innerHTML = agents.map((agent) => {
            const capabilities = Array.isArray(agent.capabilities) ? agent.capabilities : (agent.capabilities ? String(agent.capabilities).split(",").map(s => s.trim()) : []);
            const lastSeen = agent.last_seen_at
                ? new Date(agent.last_seen_at).toLocaleString("pt-BR")
                : "Ainda não conectado";
            const typeIcon = { python: "terminal", n8n: "account_tree", custom: "settings_ethernet" }[agent.agent_type] || "settings_ethernet";
            const typeColor = { python: "#3b82f6", n8n: "#f59e0b", custom: "#8b5cf6" }[agent.agent_type] || "#64748b";
            const isActive  = !!agent.is_active;
            return `
                <article class="agent-card ${isActive ? "is-enabled" : "is-disabled"}">
                    <div class="agent-card-header">
                        <span class="agent-card-icon" style="background:${typeColor}20;color:${typeColor}">
                            <span class="material-symbols-outlined">${typeIcon}</span>
                        </span>
                        <div class="agent-card-title">
                            <strong>${escapeHtml(agent.name)}</strong>
                            <span class="agent-type-badge" style="background:${typeColor}18;color:${typeColor}">${escapeHtml(agent.agent_type)} #${escapeHtml(agent.id)}</span>
                        </div>
                        <span class="agent-status-badge ${isActive ? "active" : "inactive"}">
                            <span class="material-symbols-outlined">${isActive ? "wifi" : "wifi_off"}</span>
                            ${isActive ? "Ativo" : "Inativo"}
                        </span>
                    </div>

                    <div class="agent-card-meta">
                        ${agent.base_url ? `<div class="agent-meta-row"><span class="agent-meta-label">URL</span><span class="agent-meta-val">${escapeHtml(agent.base_url)}</span></div>` : ""}
                        ${capabilities.length ? `<div class="agent-meta-row"><span class="agent-meta-label">Capacidades</span><span class="agent-meta-val agent-caps">${capabilities.map(c => `<span class="agent-cap">${escapeHtml(c)}</span>`).join("")}</span></div>` : ""}
                        <div class="agent-meta-row">
                            <span class="agent-meta-label">Último heartbeat</span>
                            <span class="agent-meta-val">${escapeHtml(lastSeen)}${agent.hostname ? ` <span class="agent-host">— ${escapeHtml(agent.hostname)}</span>` : ""}</span>
                        </div>
                        ${agent.api_key_mask ? `<div class="agent-meta-row"><span class="agent-meta-label">Chave</span><span class="agent-meta-val"><code class="agent-key-hint">${escapeHtml(agent.api_key_mask)}</code></span></div>` : ""}
                    </div>

                    <div class="agent-card-actions">
                        <button type="button" class="btn-secondary btn-sm btn-toggle-state" data-agent-toggle="${escapeHtml(agent.id)}" data-enabled="${isActive ? "0" : "1"}" data-state="${isActive ? "active" : "inactive"}">
                            <span class="material-symbols-outlined">${isActive ? "pause" : "play_arrow"}</span>
                            ${isActive ? "Desativar" : "Ativar"}
                        </button>
                        <button type="button" class="btn-secondary btn-sm" data-agent-edit="${escapeHtml(agent.id)}">
                            <span class="material-symbols-outlined">edit</span> Editar
                        </button>
                        <button type="button" class="btn-secondary btn-sm" data-agent-rotate="${escapeHtml(agent.id)}">
                            <span class="material-symbols-outlined">key</span> Nova chave
                        </button>
                        <button type="button" class="btn-secondary btn-sm danger" data-agent-delete="${escapeHtml(agent.id)}">
                            <span class="material-symbols-outlined">delete</span> Excluir
                        </button>
                    </div>
                </article>
            `;
        }).join("");
    }

    function renderExecutorAgentOptions(selectedId = "") {
        const select = document.getElementById("automationExecutorAgent");
        if (!select) return;

        const current = selectedId || select.value || "";
        select.innerHTML = [
            '<option value="">Qualquer conexao compativel</option>',
            ...agents.map((agent) => {
                const status = agent.is_active ? "ativo" : "pausado";
                return `<option value="${escapeHtml(agent.id)}">${escapeHtml(agent.name)} - ${escapeHtml(agent.agent_type || "python")} (${status})</option>`;
            })
        ].join("");
        select.value = current;
        if (select.value !== current) {
            select.value = "";
        }
    }

    function renderAgentQueues(queues = agentQueues) {
        const wrapper = document.getElementById("automationAgentQueues");
        if (!wrapper) return;

        const safeQueues = Array.isArray(queues) ? queues : [];
        if (!safeQueues.length) {
            wrapper.innerHTML = '<div class="automation-empty">Nenhuma fila de agente encontrada.</div>';
            return;
        }

        wrapper.innerHTML = safeQueues.map((queue) => {
            const stats = queue.stats || {};
            const jobs = Array.isArray(queue.jobs) ? queue.jobs : [];
            const heartbeat = queue.last_seen_at ? formatDateTime(queue.last_seen_at) : "sem heartbeat";
            const healthClass = queue.is_active ? "is-online" : "is-offline";
            const jobsHtml = jobs.length ? jobs.map((job) => `
                <li class="automation-agent-job">
                    <span class="automation-job-status automation-job-status-${escapeHtml(job.status || "pending")}">${escapeHtml(statusLabel(job.status))}</span>
                    <strong>#${escapeHtml(job.id)} ${escapeHtml(job.automation_code || "")}</strong>
                    <small>Ticket ${escapeHtml(job.ticket_id || "-")} - AD ${escapeHtml(job.domain_target || "auto")} - ${escapeHtml(job.target_login || "-")}</small>
                </li>
            `).join("") : '<li class="automation-agent-job is-empty">Nenhum job recente nesta fila.</li>';

            return `
                <article class="automation-agent-queue-card ${healthClass}">
                    <div class="automation-agent-queue-head">
                        <span class="material-symbols-outlined">${queue.agent_id ? "support_agent" : "hub"}</span>
                        <div>
                            <strong>${escapeHtml(queue.name)}</strong>
                            <small>${escapeHtml(queue.agent_type || "python")} ${queue.hostname ? "- " + escapeHtml(queue.hostname) : ""} - ${escapeHtml(heartbeat)}</small>
                        </div>
                    </div>
                    <div class="automation-agent-queue-stats">
                        <span><b>${escapeHtml(stats.open || 0)}</b> abertas</span>
                        <span><b>${escapeHtml(stats.pending || 0)}</b> pendentes</span>
                        <span><b>${escapeHtml(stats.running || 0)}</b> execucao</span>
                        <span><b>${escapeHtml(stats.failed || 0)}</b> falhas</span>
                    </div>
                    <ul class="automation-agent-jobs">${jobsHtml}</ul>
                </article>
            `;
        }).join("");
    }

    function resetAgentForm() {
        setValue("automationAgentId", "");
        setValue("automationAgentName", "");
        setValue("automationAgentType", "python");
        setValue("automationAgentBaseUrl", "");
        setValue("automationAgentCapabilities", "");
        setValue("automationAgentActive", "1");
        setValue("automationAgentKeyOutput", "");
        document.getElementById("automationAgentSubmitLabel").textContent = "Salvar conexao";
        document.getElementById("btnAutomationAgentCancel").hidden = true;
    }

    function editAgent(agentId) {
        const agent = agents.find((a) => String(a.id) === String(agentId));
        if (!agent) return;
        setValue("automationAgentId", agent.id);
        setValue("automationAgentName", agent.name);
        setValue("automationAgentType", agent.agent_type || "python");
        setValue("automationAgentBaseUrl", agent.base_url || "");
        setValue("automationAgentCapabilities", Array.isArray(agent.capabilities) ? agent.capabilities.join(", ") : "");
        setValue("automationAgentActive", agent.is_active ? "1" : "0");
        setValue("automationAgentKeyOutput", "");
        document.getElementById("automationAgentSubmitLabel").textContent = "Atualizar conexao";
        document.getElementById("btnAutomationAgentCancel").hidden = false;
    }

    async function saveAgent(event) {
        event.preventDefault();
        try {
            const capabilities = value("automationAgentCapabilities")
                .split(/[,;]+/)
                .map((c) => c.trim())
                .filter(Boolean);
            const payload = {
                action: "save_agent",
                agent: {
                    id: parseInt(value("automationAgentId") || "0", 10) || null,
                    name: value("automationAgentName"),
                    agent_type: value("automationAgentType") || "python",
                    base_url: value("automationAgentBaseUrl"),
                    capabilities: capabilities,
                    is_active: value("automationAgentActive") === "1"
                }
            };
            const data = await request(payload);
            agents = Array.isArray(data.agents) ? data.agents : agents;
            renderAgents();
            renderExecutorAgentOptions();
            loadJobs(true);
            resetAgentForm();
            if (data.api_key) {
                setValue("automationAgentKeyOutput", data.api_key);
                toast("Conexao salva. Copie a chave exibida.");
            } else {
                toast("Conexao salva.");
            }
        } catch (error) {
            toast(error.message, "error");
        }
    }

    async function handleAgentsClick(event) {
        const toggle = event.target.closest("[data-agent-toggle]");
        const edit = event.target.closest("[data-agent-edit]");
        const rotate = event.target.closest("[data-agent-rotate]");
        const remove = event.target.closest("[data-agent-delete]");

        try {
            if (toggle) {
                const data = await request({
                    action: "toggle_agent",
                    agent_id: parseInt(toggle.getAttribute("data-agent-toggle") || "0", 10),
                    enabled: toggle.getAttribute("data-enabled") === "1"
                });
                agents = Array.isArray(data.agents) ? data.agents : agents;
                renderAgents();
                renderExecutorAgentOptions();
                loadJobs(true);
                toast("Status da conexao atualizado.");
            }

            if (edit) {
                editAgent(edit.getAttribute("data-agent-edit"));
            }

            if (rotate) {
                const confirmed = window.adminConfirm
                    ? await window.adminConfirm({
                        title: "Nova chave",
                        message: "A chave anterior sera invalidada imediatamente.",
                        confirmText: "Gerar nova chave",
                        icon: "key"
                    })
                    : true;
                if (!confirmed) return;

                const data = await request({
                    action: "rotate_agent_key",
                    agent_id: parseInt(rotate.getAttribute("data-agent-rotate") || "0", 10)
                });
                agents = Array.isArray(data.agents) ? data.agents : agents;
                renderAgents();
                renderExecutorAgentOptions();
                loadJobs(true);
                if (data.api_key) {
                    setValue("automationAgentKeyOutput", data.api_key);
                    toast("Nova chave gerada. Copie-a agora.");
                }
            }

            if (remove) {
                const confirmed = window.adminConfirm
                    ? await window.adminConfirm({
                        title: "Excluir conexao",
                        message: "A chave deste agente sera invalidada.",
                        confirmText: "Excluir",
                        icon: "delete"
                    })
                    : true;
                if (!confirmed) return;

                const data = await request({
                    action: "delete_agent",
                    agent_id: parseInt(remove.getAttribute("data-agent-delete") || "0", 10)
                });
                agents = Array.isArray(data.agents) ? data.agents : agents;
                renderAgents();
                renderExecutorAgentOptions();
                loadJobs(true);
                resetAgentForm();
                toast("Conexao excluida.");
            }
        } catch (error) {
            toast(error.message, "error");
        }
    }

    function renderAutomationCatalogOptions(selectedCode = "RESET_SENHA") {
        const select = document.getElementById("automationRuleCode");
        if (!select) return;
        const list = automationCatalog.length ? automationCatalog : [{ code: "RESET_SENHA", label: "Reset de senha", domains: ["auto", "cohab", "camg"] }];
        select.innerHTML = list.map((item) => `<option value="${escapeHtml(item.code)}">${escapeHtml(item.label)}</option>`).join("");
        select.value = selectedCode || "RESET_SENHA";
    }

    function renderStatusOptions(selectedCreate = "", selectedSuccess = "") {
        const create = document.getElementById("automationTicketStatusOnCreate");
        const success = document.getElementById("automationTicketStatusOnSuccess");
        const options = [
            '<option value="">Nao alterar status</option>',
            ...statusCatalog.map((status) => `<option value="${escapeHtml(status.value)}">${escapeHtml(status.name)}</option>`)
        ].join("");

        if (create) {
            create.innerHTML = options;
            create.value = selectedCreate || "";
        }
        if (success) {
            success.innerHTML = options;
            success.value = selectedSuccess || "";
        }
    }

    function selectedAutomation() {
        const code = value("automationRuleCode") || "RESET_SENHA";
        return automationCatalog.find((item) => item.code === code) || { code, domains: ["auto", "cohab", "camg"], label: code };
    }

    function renderCustomFields() {
        const wrapper = document.getElementById("automationCustomFields");
        const body = document.getElementById("automationCustomFieldsBody");
        const intro = document.getElementById("automationCustomFieldsIntro");
        if (!wrapper || !body) return;

        const item = selectedAutomation();
        if (!isAbsenceCode(item.code) && !isCamgUnlockMonitor(item.code)) {
            wrapper.hidden = true;
            body.innerHTML = "";
            return;
        }

        wrapper.hidden = false;
        if (isCamgUnlockMonitor(item.code)) {
            if (intro) {
                intro.textContent = "Monitor agendado para uma lista controlada de usuarios CAMG.";
            }
            body.innerHTML = `
                <div class="automation-form-grid">
                    <label>
                        <span>Intervalo de verificacao</span>
                        <input type="number" id="automationCamgUnlockInterval" min="1" max="1440" value="15">
                        <small class="automation-help">O agente verificara a cada X minutos.</small>
                    </label>
                    <label>
                        <span>Acao permitida</span>
                        <input type="text" value="Desbloquear somente se estiver bloqueado" readonly>
                        <small class="automation-help">Não bloqueia, não altera senha e não mexe em usuários fora da lista.</small>
                    </label>
                </div>
                <label>
                    <span>Usuarios CAMG monitorados</span>
                    <textarea id="automationCamgUnlockUsers" rows="5" placeholder="um.usuario&#10;outro.usuario&#10;dominio\\usuario"></textarea>
                    <small class="automation-help">Informe um login por linha, ou separados por virgula.</small>
                </label>
            `;
            return;
        }

        if (intro) {
            intro.textContent = "Campos exibidos apenas para ferias, atestado ou afastamento.";
        }
        body.innerHTML = `
            <div class="automation-form-grid">
                <label>
                    <span>Horario de inicio</span>
                    <input type="time" id="automationScheduleStartTime" value="00:00">
                    <small class="automation-help">No inicio: bloqueia COHAB e troca senha CAMG aleatoria sem divulgar.</small>
                </label>
                <label>
                    <span>Horario de retorno</span>
                    <input type="time" id="automationScheduleReturnTime" value="00:01">
                    <small class="automation-help">No retorno: troca senha CAMG, responde chamado e desbloqueia COHAB.</small>
                </label>
            </div>
            <label>
                <span>Resposta do retorno</span>
                <select id="automationReturnReplyWithPassword">
                    <option value="1">Responder chamado com a nova senha provisória</option>
                    <option value="0">Nao responder senha automaticamente</option>
                </select>
            </label>
        `;
    }

    function applyAutomationPolicyHints() {
        const item = selectedAutomation();
        const target = document.getElementById("automationAdTarget");
        const ticketBinding = document.getElementById("automationTicketBindingSection");
        const ticketOutcome = document.getElementById("automationTicketOutcomeSection");
        const identitySource = document.getElementById("automationIdentitySourceSection");
        const isMonitor = isCamgUnlockMonitor(item.code);

        if (ticketBinding) ticketBinding.hidden = isMonitor;
        if (ticketOutcome) ticketOutcome.hidden = isMonitor;
        if (identitySource) identitySource.hidden = isMonitor;

        if (target && Array.isArray(item.domains)) {
            [...target.options].forEach((option) => {
                option.disabled = !item.domains.includes(option.value);
            });
            if (!item.domains.includes(target.value)) {
                target.value = item.domains[0] || "auto";
            }
        }

        renderCustomFields();

        if (isAbsenceCode(item.code)) {
            setValue("automationRuleAutoExecute", "1");
            setValue("automationRuleApprovalRequired", "0");
            setValue("automationRuleCloseTicket", "0");
            setValue("automationRuleReplyRequester", "1");
            setValue("automationTicketStatusOnCreate", "AGENDADO");
            setValue("automationTicketStatusOnSuccess", "RESOLVIDO");
            setValue("automationResponseTemplate", defaultResponseFor(item.code));
            setValue("automationRuleDescription", "No início: status AGENDADO, bloqueio AD COHAB e troca de senha aleatória CAMG. No retorno às 00:01: troca senha CAMG novamente, responde o chamado com a nova senha provisória e desbloqueia AD COHAB.");
        } else if (isCamgUnlockMonitor(item.code)) {
            setValue("automationRuleCategory", "Monitor CAMG");
            setValue("automationRuleTicketType", "");
            renderTicketMotiveOptions("", "");
            setValue("automationRuleBindingPreview", "Monitor independente, sem chamado");
            setValue("automationAdTarget", "camg");
            setValue("automationRuleAutoExecute", "1");
            setValue("automationRuleApprovalRequired", "0");
            setValue("automationRuleCloseTicket", "0");
            setValue("automationRuleReplyRequester", "0");
            setValue("automationTicketStatusOnCreate", "");
            setValue("automationTicketStatusOnSuccess", "");
            setValue("automationResponseTemplate", defaultResponseFor(item.code));
            setValue("automationRuleDescription", "Monitor agendado CAMG: verificar apenas usuarios autorizados em intervalo definido e desbloquear somente se a conta estiver bloqueada.");
        } else if (!value("automationResponseTemplate")) {
            setValue("automationResponseTemplate", defaultResponseFor(item.code));
        }
    }

    function collectCustomFields() {
        const code = value("automationRuleCode") || "RESET_SENHA";
        if (!isAbsenceCode(code)) {
            if (!isCamgUnlockMonitor(code)) {
                return {};
            }

            return {
                interval_minutes: parseInt(value("automationCamgUnlockInterval") || "15", 10),
                camg_user_logins: value("automationCamgUnlockUsers")
            };
        }

        return {
            schedule_start_time: value("automationScheduleStartTime") || "00:00",
            schedule_return_time: value("automationScheduleReturnTime") || "00:01",
            return_reply_with_password: value("automationReturnReplyWithPassword") !== "0"
        };
    }

    function validateRuleBeforeSend(rule) {
        if (!rule.ticket_type_id && !isCamgUnlockMonitor(rule.automation_code)) {
            throw new Error("Selecione o tipo de chamado para vincular a automação.");
        }
        if (["BLOQUEIO_AD", "DESBLOQUEIO_AD"].includes(rule.automation_code) && rule.ad_target === "camg") {
            throw new Error("CAMG não pode ser bloqueado ou desbloqueado. Use apenas COHAB para essa automação.");
        }
        if (isAbsenceCode(rule.automation_code) && rule.ad_target !== "auto") {
            throw new Error("Ferias, atestado e afastamento devem usar destino Automatico para aplicar COHAB + CAMG corretamente.");
        }
        if (rule.executor_type === "n8n_webhook" && !rule.n8n_webhook_type && !rule.webhook_url) {
            throw new Error("Para n8n, selecione uma acao de webhook ou informe uma URL customizada.");
        }
        if (rule.n8n_webhook_type === "custom" && !rule.webhook_url) {
            throw new Error("Informe a URL do webhook customizado.");
        }
        if (isAbsenceCode(rule.automation_code)) {
            const fields = rule.custom_fields || {};
            if (!fields.schedule_start_time || !fields.schedule_return_time) {
                throw new Error("Informe horário de início e horário de retorno para esta automação.");
            }
        }
        if (isCamgUnlockMonitor(rule.automation_code)) {
            const fields = rule.custom_fields || {};
            if (!fields.camg_user_logins) {
                throw new Error("Informe os usuarios CAMG que serao monitorados.");
            }
            if (!fields.interval_minutes || fields.interval_minutes < 1) {
                throw new Error("Informe um intervalo valido em minutos.");
            }
        }
    }

    function renderTicketTypeOptions(selectedTypeId = "") {
        const typeSelect = document.getElementById("automationRuleTicketType");
        if (!typeSelect) return;

        if (!ticketCatalog.length) {
            typeSelect.innerHTML = '<option value="">Nenhum tipo cadastrado</option>';
            renderTicketMotiveOptions("", "");
            return;
        }

        typeSelect.innerHTML = [
            '<option value="">Selecione o tipo</option>',
            ...ticketCatalog.map((type) => `<option value="${escapeHtml(type.id)}">${escapeHtml(type.name)}</option>`)
        ].join("");
        typeSelect.value = selectedTypeId || "";
        renderTicketMotiveOptions(typeSelect.value, "");
    }

    function renderTicketMotiveOptions(typeId, selectedMotiveId = "") {
        const motiveSelect = document.getElementById("automationRuleTicketMotive");
        if (!motiveSelect) return;

        const type = ticketCatalog.find((item) => String(item.id) === String(typeId));
        const motives = type && Array.isArray(type.motives) ? type.motives : [];
        if (!typeId) {
            motiveSelect.innerHTML = '<option value="">Selecione o tipo primeiro</option>';
            motiveSelect.value = "";
            updateBindingPreview();
            return;
        }
        if (!motives.length) {
            motiveSelect.innerHTML = '<option value="">Todos os motivos desse tipo</option>';
            motiveSelect.value = "";
            updateBindingPreview();
            return;
        }
        motiveSelect.innerHTML = [
            '<option value="">Todos os motivos desse tipo</option>',
            ...motives.map((motive) => `<option value="${escapeHtml(motive.id)}">${escapeHtml(motive.name)}</option>`)
        ].join("");
        motiveSelect.value = selectedMotiveId || "";
        updateBindingPreview();
    }

    function updateBindingPreview() {
        const preview = document.getElementById("automationRuleBindingPreview");
        const category = document.getElementById("automationRuleCategory");
        const typeName = selectedOptionText("automationRuleTicketType");
        const motiveName = selectedOptionText("automationRuleTicketMotive");

        if (category && typeName && typeName !== "Selecione o tipo") {
            category.value = typeName;
        }

        if (!preview) return;
        if (!typeName || typeName === "Selecione o tipo" || typeName === "Nenhum tipo cadastrado") {
            preview.value = "Selecione tipo e motivo";
            return;
        }
        if (!motiveName || motiveName.startsWith("Todos os motivos") || motiveName === "Selecione o tipo primeiro") {
            preview.value = typeName + " / Todos os motivos";
            return;
        }
        preview.value = typeName + " / " + motiveName;
    }

    function render(config) {
        currentConfig = config || {};
        fillSettings(currentConfig.settings || {});
        renderRules(currentConfig.automations || []);
    }

    function resetRuleForm() {
        setValue("automationRuleId", "");
        setValue("automationRuleName", "Reset de senha AD");
        renderAutomationCatalogOptions("RESET_SENHA");
        setValue("automationRuleCategory", value("automationCategoryName") || "Alteracao de Senha");
        renderTicketTypeOptions("");
        setValue("automationExecutorType", "python_agent");
        setValue("automationExecutorAgent", "");
        setValue("automationN8nWebhookType", "");
        setValue("automationWebhookUrl", "");
        setValue("automationRuleAutoExecute", "1");
        setValue("automationRuleApprovalRequired", "0");
        setValue("automationAdTarget", "auto");
        setValue("automationRuleMaxAttempts", "3");
        setValue("automationEmailSource", "requester_email");
        setValue("automationLoginSource", "requester_login");
        setValue("automationRuleReplyRequester", "1");
        setValue("automationRuleCloseTicket", "0");
        setValue("automationRuleEnabled", "1");
        setValue("automationKeywords", "rede, meu rh, email, vpn, correio");
        setValue("automationResponseTemplate", defaultResponseFor("RESET_SENHA"));
        setValue("automationRuleDescription", "Quando um chamado entrar nessa categoria, criar um job pendente para o agente Python executar com auditoria.");
        renderStatusOptions();
        applyAutomationPolicyHints();

        const enabled = document.getElementById("automationRuleEnabled");
        if (enabled) enabled.disabled = false;
        const submitLabel = document.getElementById("automationRuleSubmitLabel");
        if (submitLabel) submitLabel.textContent = "Criar automação";
        const cancel = document.getElementById("btnAutomationRuleCancel");
        if (cancel) cancel.hidden = true;
    }

    function editRule(ruleId) {
        const rules = currentConfig && Array.isArray(currentConfig.automations) ? currentConfig.automations : [];
        const rule = rules.find((item) => String(item.id) === String(ruleId));
        if (!rule) return;
        if (rule.enabled) {
            toast("Pause a automação antes de editar.", "error");
            return;
        }

        setValue("automationRuleId", rule.id);
        setValue("automationRuleName", rule.name || "");
        renderAutomationCatalogOptions(rule.automation_code || "RESET_SENHA");
        setValue("automationRuleCode", rule.automation_code || "RESET_SENHA");
        setValue("automationRuleCategory", rule.category_name || "");
        renderTicketTypeOptions(rule.ticket_type_id || "");
        renderTicketMotiveOptions(rule.ticket_type_id || "", rule.ticket_motive_id || "");
        updateBindingPreview();
        applyAutomationPolicyHints();

        setValue("automationExecutorType", rule.executor_type || "python_agent");
        renderExecutorAgentOptions(rule.executor_agent_id || "");
        setValue("automationN8nWebhookType", rule.n8n_webhook_type || "");
        setValue("automationWebhookUrl", rule.webhook_url || "");
        setValue("automationRuleAutoExecute", rule.auto_execute ? "1" : "0");
        setValue("automationRuleApprovalRequired", rule.approval_required ? "1" : "0");
        setValue("automationAdTarget", rule.ad_target || "auto");
        setValue("automationRuleMaxAttempts", rule.max_attempts || 3);
        setValue("automationEmailSource", rule.email_source || "requester_email");
        setValue("automationLoginSource", rule.login_source || "requester_login");
        setValue("automationTicketStatusOnCreate", rule.ticket_status_on_create || "");
        setValue("automationTicketStatusOnSuccess", rule.ticket_status_on_success || "");
        setValue("automationResponseTemplate", rule.response_template || defaultResponseFor(rule.automation_code || "RESET_SENHA"));
        setValue("automationRuleReplyRequester", rule.reply_requester ? "1" : "0");
        setValue("automationRuleCloseTicket", rule.close_ticket_on_success ? "1" : "0");
        setValue("automationRuleEnabled", "0");
        setValue("automationKeywords", rule.keywords || "");
        setValue("automationRuleDescription", rule.description || "");

        const fields = rule.custom_fields || {};
        if (isCamgUnlockMonitor(rule.automation_code)) {
            setValue("automationCamgUnlockInterval", fields.interval_minutes || 15);
            setValue("automationCamgUnlockUsers", Array.isArray(fields.camg_user_logins) ? fields.camg_user_logins.join("\n") : "");
        } else if (isAbsenceCode(rule.automation_code)) {
            setValue("automationScheduleStartTime", fields.schedule_start_time || "00:00");
            setValue("automationScheduleReturnTime", fields.schedule_return_time || "00:01");
            setValue("automationReturnReplyWithPassword", fields.return_reply_with_password === false ? "0" : "1");
        }

        const enabled = document.getElementById("automationRuleEnabled");
        if (enabled) enabled.disabled = true;
        const submitLabel = document.getElementById("automationRuleSubmitLabel");
        if (submitLabel) submitLabel.textContent = "Salvar automação pausada";
        const cancel = document.getElementById("btnAutomationRuleCancel");
        if (cancel) cancel.hidden = false;
        document.getElementById("automationRuleForm")?.scrollIntoView({ behavior: "smooth", block: "start" });
        toast("Automacao pausada carregada para edicao.");
    }

    async function load(silent = false) {
        if (loadingPromise) return loadingPromise;
        loadingPromise = (async () => {
        try {
            const data = await request();
            ticketCatalog = Array.isArray(data.catalog) ? data.catalog : [];
            statusCatalog = Array.isArray(data.status_catalog) ? data.status_catalog : [];
            automationCatalog = Array.isArray(data.automation_catalog) ? data.automation_catalog : [];
            agents = Array.isArray(data.agents) ? data.agents : [];
            agentQueues = Array.isArray(data.agent_queues) ? data.agent_queues : [];
            renderAutomationCatalogOptions();
            renderStatusOptions();
            applyAutomationPolicyHints();
            renderTicketTypeOptions();
            render(data.config);
            renderAgents();
            renderExecutorAgentOptions();
            renderAgentQueues(agentQueues);
            loadJobs(true);
            testHealth();
            startOpsPolling();
            loaded = true;
            if (!silent) toast("Configurações de automação carregadas.");
        } catch (error) {
            toast(error.message, "error");
        } finally {
            loadingPromise = null;
        }
        })();
        return loadingPromise;
    }

    async function saveSettings(event) {
        event.preventDefault();
        try {
            const settings = {
                enabled: value("automationEnabled") === "1",
                integration_mode: "agent_queue",
                api_base_url: value("automationApiBaseUrl"),
                api_key: value("automationApiKeyFallback"),
                category_name: value("automationCategoryName") || "Alteracao de Senha",
                default_ad_target: value("automationDefaultAdTarget") || "cohab",
                token_expiration_minutes: parseInt(value("automationTokenMinutes") || "30", 10),
                glpi_tech_id: value("automationTechId"),
                notes: value("automationNotes")
            };
            const data = await request({ action: "save_settings", settings });
            render(data.config);
            toast("Configurações globais salvas.");
        } catch (error) {
            toast(error.message, "error");
        }
    }

    async function saveRule(event) {
        event.preventDefault();
        try {
            const ruleId = value("automationRuleId");
            const rule = {
                id: ruleId || undefined,
                name: value("automationRuleName"),
                automation_code: value("automationRuleCode") || "RESET_SENHA",
                category_name: value("automationRuleCategory"),
                ticket_type_id: parseInt(value("automationRuleTicketType") || "0", 10),
                ticket_type_name: selectedOptionText("automationRuleTicketType"),
                ticket_motive_id: parseInt(value("automationRuleTicketMotive") || "0", 10),
                ticket_motive_name: value("automationRuleTicketMotive") ? selectedOptionText("automationRuleTicketMotive") : "",
                enabled: ruleId ? false : value("automationRuleEnabled") === "1",
                executor_type: value("automationExecutorType") || "python_agent",
                executor_agent_id: parseInt(value("automationExecutorAgent") || "0", 10),
                n8n_webhook_type: value("automationN8nWebhookType"),
                webhook_url: value("automationWebhookUrl"),
                email_source: value("automationEmailSource"),
                login_source: value("automationLoginSource"),
                ad_target: value("automationAdTarget") || "auto",
                auto_execute: value("automationRuleAutoExecute") === "1",
                approval_required: value("automationRuleApprovalRequired") === "1",
                reply_requester: value("automationRuleReplyRequester") === "1",
                close_ticket_on_success: value("automationRuleCloseTicket") === "1",
                ticket_status_on_create: value("automationTicketStatusOnCreate"),
                ticket_status_on_success: value("automationTicketStatusOnSuccess"),
                response_template: value("automationResponseTemplate"),
                custom_fields: collectCustomFields(),
                max_attempts: parseInt(value("automationRuleMaxAttempts") || "3", 10),
                keywords: value("automationKeywords"),
                description: value("automationRuleDescription")
            };
            validateRuleBeforeSend(rule);
            const data = await request({ action: ruleId ? "update_rule" : "create_rule", rule });
            render(data.config);
            resetRuleForm();
            toast(ruleId ? "Automacao pausada atualizada. Ative quando quiser executar novamente." : "Automacao criada.");
        } catch (error) {
            toast(error.message, "error");
        }
    }

    async function testHealth() {
        const label = document.getElementById("automationHealthText");

        if (label) label.textContent = "Verificando fila local...";
        try {
            const data = await request({ action: "health_check" });
            const stats = data.health?.queue || {};
            if (label) label.textContent = `Fila pronta: ${stats.pending || 0} pendente(s), ${stats.running || 0} em execucao`;
            updateOpsKpi(stats, agentQueues);
        } catch (error) {
            if (label) label.textContent = "Falha ao verificar fila";
        }
    }

    async function runCreateTest(event) {
        event.preventDefault();
        const resultBox = document.getElementById("automationTestResult");
        if (resultBox) {
            resultBox.hidden = false;
            resultBox.textContent = "Criando job de teste na fila local...";
        }

        try {
            const data = await request({
                action: "test_create",
                ticket_id: parseInt(value("automationTestTicketId") || "0", 10),
                user_email: value("automationTestUserEmail"),
                user_login: value("automationTestUserLogin"),
                ad_target: value("automationTestAdTarget") || "auto"
            });
            if (resultBox) {
                resultBox.innerHTML = `
                    <strong>Job criado com sucesso.</strong>
                    <span>Job #${escapeHtml(data.result?.job_id || "")} - Ticket #${escapeHtml(data.result?.ticket_id || "")} - status ${escapeHtml(data.result?.status || "pending")} - AD ${escapeHtml(value("automationTestAdTarget") || "auto")}</span>
                `;
            }
            toast("Job de teste criado para o agente Python.");
            loadJobs(true);
        } catch (error) {
            if (resultBox) {
                resultBox.innerHTML = `<strong>Falha no teste.</strong><span>${escapeHtml(error.message)}</span>`;
            }
            toast(error.message, "error");
        }
    }

    async function handleListClick(event) {
        const toggle = event.target.closest("[data-automation-toggle]");
        const edit = event.target.closest("[data-automation-edit]");
        const remove = event.target.closest("[data-automation-delete]");

        try {
            if (toggle) {
                const data = await request({
                    action: "toggle_rule",
                    id: toggle.getAttribute("data-automation-toggle"),
                    enabled: toggle.getAttribute("data-enabled") === "1"
                });
                render(data.config);
                toast("Status da automação atualizado.");
            }

            if (edit) {
                editRule(edit.getAttribute("data-automation-edit"));
            }

            if (remove) {
                const confirmed = window.adminConfirm
                    ? await window.adminConfirm({
                        title: "Excluir automação",
                        message: "Essa regra sera removida do painel.",
                        confirmText: "Excluir",
                        icon: "delete"
                    })
                    : (window.confirmDialog
                        ? await window.confirmDialog({
                              type: "danger",
                              title: "Excluir automação",
                              message: "Essa regra sera removida do painel."
                          })
                        : true);
                if (!confirmed) return;

                const data = await request({
                    action: "delete_rule",
                    id: remove.getAttribute("data-automation-delete")
                });
                render(data.config);
                toast("Automacao excluida.");
            }
        } catch (error) {
            toast(error.message, "error");
        }
    }

    function renderJobs(jobs = []) {
        const list = document.getElementById("automationJobsList");
        if (!list) return;
        if (!jobs.length) {
            list.innerHTML = '<div class="automation-empty">Nenhum job na fila.</div>';
            return;
        }
        list.innerHTML = jobs.map((job) => `
            <article class="automation-rule-item">
                <div class="automation-rule-main">
                    <span class="material-symbols-outlined">${job.status === "failed" ? "error" : job.status === "completed" ? "check_circle" : "pending_actions"}</span>
                    <div>
                        <strong>Job #${escapeHtml(job.id)} - ${escapeHtml(job.automation_code)}</strong>
                        <small>Ticket #${escapeHtml(job.ticket_id || "-")} - ${escapeHtml(job.status)} - etapa ${escapeHtml(job.stage || "aguardando_agente")}</small>
                        <small>Login: ${escapeHtml(job.target_login || "-")} - AD: ${escapeHtml(job.domain_target || "auto")} - tentativas ${escapeHtml(job.attempts || 0)}/${escapeHtml(job.max_attempts || 0)}</small>
                        ${job.error_message ? `<p>${escapeHtml(job.error_message)}</p>` : ""}
                    </div>
                </div>
                <div class="automation-rule-actions">
                    <button type="button" class="btn-secondary" data-job-retry="${escapeHtml(job.id)}">
                        <span class="material-symbols-outlined">replay</span>
                        Reprocessar
                    </button>
                    <button type="button" class="btn-secondary danger" data-job-cancel="${escapeHtml(job.id)}">
                        <span class="material-symbols-outlined">cancel</span>
                        Cancelar
                    </button>
                </div>
            </article>
        `).join("");
    }

    function updateOpsKpi(queue, agents) {
        const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val ?? "—"; };
        const pending = (queue?.pending ?? null);
        const running = (queue?.running ?? null);
        const failed  = (queue?.failed  ?? null);
        const onlineAgents = Array.isArray(agents)
            ? agents.filter((a) => a.is_active && a.last_seen_at && (Date.now() - new Date(a.last_seen_at).getTime()) < 120000).length
            : null;

        set("opsKpiPendingVal", pending);
        set("opsKpiRunningVal", running);
        set("opsKpiFailedVal",  failed);
        set("opsKpiAgentsVal",  onlineAgents);

        const runCard = document.getElementById("opsKpiRunning");
        const errCard = document.getElementById("opsKpiFailed");
        if (runCard) { runCard.classList.toggle("has-value", running !== null); }
        if (errCard) {
            errCard.classList.toggle("has-value", failed !== null);
            errCard.classList.toggle("is-nonzero", failed > 0);
        }

        const chip  = document.getElementById("opsHealthChip");
        const icon  = document.getElementById("opsHealthIcon");
        const label = document.getElementById("opsHealthLabel");
        const pulse = document.getElementById("opsHealthPulse");
        if (!chip || !icon || !label) return;

        chip.className = "ops-health-chip";
        if (queue === null) {
            chip.classList.add("ops-health-unknown");
            icon.textContent = "radio_button_unchecked";
            label.textContent = "Aguardando...";
            if (pulse) pulse.hidden = true;
        } else if (failed > 0) {
            chip.classList.add("ops-health-error");
            icon.textContent = "error";
            label.textContent = `${failed} erro(s) na fila`;
            if (pulse) { pulse.hidden = false; }
        } else if (running > 0) {
            chip.classList.add("ops-health-warn");
            icon.textContent = "sync";
            label.textContent = `${running} job(s) em execução`;
            if (pulse) { pulse.hidden = false; }
        } else {
            chip.classList.add("ops-health-ok");
            icon.textContent = "check_circle";
            label.textContent = "Fila saudável";
            if (pulse) pulse.hidden = true;
        }
    }

    let _opsPollingTimer = null;
    function startOpsPolling() {
        if (_opsPollingTimer) return;
        _opsPollingTimer = setInterval(() => { loadJobs(true); testHealth(); }, 15000);
    }
    function stopOpsPolling() {
        if (_opsPollingTimer) { clearInterval(_opsPollingTimer); _opsPollingTimer = null; }
    }

    async function loadJobs(silent = false) {
        try {
            const data = await request({ action: "list_jobs", limit: 30 });
            renderJobs(Array.isArray(data.jobs) ? data.jobs : []);
            agentQueues = Array.isArray(data.agent_queues) ? data.agent_queues : agentQueues;
            renderAgentQueues(agentQueues);
            updateOpsKpi(null, agentQueues);
            if (!silent) toast("Fila atualizada.");
        } catch (error) {
            toast(error.message, "error");
        }
    }

    async function handleJobsClick(event) {
        const retry = event.target.closest("[data-job-retry]");
        const cancel = event.target.closest("[data-job-cancel]");
        if (!retry && !cancel) return;

        try {
            if (retry) {
                await request({ action: "retry_job", job_id: parseInt(retry.getAttribute("data-job-retry") || "0", 10) });
                toast("Job reenfileirado.");
            }
            if (cancel) {
                await request({ action: "cancel_job", job_id: parseInt(cancel.getAttribute("data-job-cancel") || "0", 10) });
                toast("Job cancelado.");
            }
            loadJobs(true);
            testHealth();
        } catch (error) {
            toast(error.message, "error");
        }
    }

    async function ensureLoaded(silent = true) {
        if (loaded) return;
        await load(silent);
    }

    function updateTabHint(target) {
        const meta = TAB_META[target] || TAB_META.overview;
        const icon = document.getElementById("automationTabHintIcon");
        const title = document.getElementById("automationTabHintTitle");
        const text = document.getElementById("automationTabHintText");
        if (icon) icon.textContent = meta.icon;
        if (title) title.textContent = meta.title;
        if (text) text.textContent = meta.text;
    }

    function focusAutomationField(selector) {
        window.setTimeout(() => {
            const field = document.querySelector(selector);
            if (!field || field.disabled || field.readOnly) return;
            try {
                field.focus({ preventScroll: true });
            } catch (e) {
                field.focus();
            }
        }, 120);
    }

    function rememberAutomationTab(target) {
        try {
            window.sessionStorage.setItem("glpi-admin-automation-tab", target);
        } catch (e) {}
        const automationSection = document.getElementById("automacao");
        if (!automationSection || !automationSection.classList.contains("active")) return;
        if (!window.history || !window.location) return;
        const nextHash = "#automacao:" + target;
        if (window.location.hash !== nextHash) {
            window.history.replaceState(null, "", nextHash);
        }
    }

    function initialAutomationTab() {
        const allowed = Object.keys(TAB_META);
        const hash = String(window.location.hash || "");
        const hashMatch = hash.match(/^#automacao:([a-z_]+)$/);
        if (hashMatch && allowed.includes(hashMatch[1])) {
            return hashMatch[1];
        }
        try {
            const stored = window.sessionStorage.getItem("glpi-admin-automation-tab");
            if (stored && allowed.includes(stored)) {
                return stored;
            }
        } catch (e) {}
        const active = document.querySelector("[data-automation-tab].is-active")?.getAttribute("data-automation-tab");
        return allowed.includes(active) ? active : "overview";
    }

    async function runAutomationTabAction(target) {
        if (target === "overview") {
            await ensureLoaded(true);
            renderAgentQueues(agentQueues);
            return;
        }

        if (target === "builder") {
            await ensureLoaded(true);
            applyAutomationPolicyHints();
            updateBindingPreview();
            focusAutomationField("#automationRuleName");
            return;
        }

        if (target === "connectors") {
            await ensureLoaded(true);
            renderAgents();
            renderExecutorAgentOptions();
            renderAgentQueues(agentQueues);
            window.setTimeout(() => document.getElementById("btnReloadN8n")?.click(), 50);
            focusAutomationField("#automationAgentName");
            return;
        }

        if (target === "integrations") {
            await ensureLoaded(true);
            loadWebhookReceiverSettings();
            focusAutomationField("#automationBridgeEndpoint");
            return;
        }

        if (target === "ops") {
            await ensureLoaded(true);
            loadJobs(true);
            focusAutomationField("#automationTestTicketId");
        }
    }

    function switchAutomationTab(tabName) {
        const target = TAB_META[tabName] ? tabName : "overview";
        document.querySelectorAll("[data-automation-tab]").forEach((button) => {
            const active = button.getAttribute("data-automation-tab") === target;
            button.classList.toggle("is-active", active);
            button.setAttribute("aria-expanded", active ? "true" : "false");
            button.setAttribute("aria-selected", active ? "true" : "false");
            button.tabIndex = active ? 0 : -1;
        });
        document.querySelectorAll("[data-automation-panel]").forEach((panel) => {
            const active = panel.getAttribute("data-automation-panel") === target;
            panel.classList.toggle("is-active", active);
            panel.hidden = !active;
        });

        updateTabHint(target);
        rememberAutomationTab(target);
        runAutomationTabAction(target).catch((error) => toast(error.message, "error"));
    }

    function chooseTicketBinding(typeTerms = [], motiveTerms = []) {
        const type = ticketCatalog.find((item) => {
            const name = normalizeText(item.name);
            return typeTerms.some((term) => name.includes(normalizeText(term)));
        });
        if (!type) return;

        renderTicketTypeOptions(type.id);
        if (!motiveTerms.length || !Array.isArray(type.motives)) {
            updateBindingPreview();
            return;
        }

        const motive = type.motives.find((item) => {
            const name = normalizeText(item.name);
            return motiveTerms.some((term) => name.includes(normalizeText(term)));
        });
        if (motive) {
            renderTicketMotiveOptions(type.id, motive.id);
        }
        updateBindingPreview();
    }

    function applyTemplate(template) {
        resetRuleForm();
        switchAutomationTab("builder");

        if (template === "password") {
            setValue("automationRuleName", "Reset de senha AD por chamado");
            setValue("automationRuleCode", "RESET_SENHA");
            setValue("automationExecutorType", "python_agent");
            setValue("automationAdTarget", "auto");
            setValue("automationKeywords", "senha, rede, meu rh, email, vpn");
            setValue("automationResponseTemplate", "Solicitação de senha processada com segurança. Acompanhe as orientações recebidas pelo canal definido.");
            setValue("automationRuleDescription", "Detecta chamados de senha, cria job para o agente Linux validar o destino COHAB/CAMG, executar no AD e retornar o resultado ao GLPI.");
            chooseTicketBinding(["senha"], ["rede", "email", "vpn"]);
        } else if (template === "access") {
            setValue("automationRuleName", "Liberação de acesso por n8n");
            setValue("automationRuleCode", "CRIACAO_USUARIO");
            setValue("automationExecutorType", "n8n_webhook");
            setValue("automationN8nWebhookType", "group_access");
            setValue("automationAdTarget", "auto");
            setValue("automationKeywords", "acesso, grupo, vpn, email, sistema");
            setValue("automationResponseTemplate", "Solicitação encaminhada para automação de acesso. Resultado: {{resultado}}.");
            setValue("automationRuleDescription", "Usa n8n para orquestrar webhooks de grupo, VPN, e-mail e outras integrações HTTP, mantendo o retorno no chamado.");
            chooseTicketBinding(["usuario", "acesso", "novo"], ["acesso", "grupo", "vpn", "email"]);
        } else if (template === "absence") {
            setValue("automationRuleName", "Férias/atestado com retorno automático");
            setValue("automationRuleCode", "FERIAS");
            setValue("automationExecutorType", "python_agent");
            setValue("automationAdTarget", "auto");
            setValue("automationRuleCloseTicket", "0");
            setValue("automationKeywords", "ferias, atestado, afastamento, retorno");
            setValue("automationRuleDescription", "Agenda bloqueio/desbloqueio com agente Linux: COHAB, CAMG, status AGENDADO e retorno seguro no chamado.");
            chooseTicketBinding(["ferias", "atestado", "afastamento"], []);
        } else if (template === "mailticket") {
            setValue("automationRuleName", "E-mail → chamado via n8n");
            setValue("automationRuleCode", "ABERTURA_EMAIL");
            setValue("automationExecutorType", "n8n_webhook");
            setValue("automationN8nWebhookType", "email_create");
            setValue("automationAdTarget", "camg");
            setValue("automationKeywords", "email, imap, anexo, chamado");
            setValue("automationResponseTemplate", "Chamado criado ou atualizado a partir do fluxo de e-mail. Resultado: {{resultado}}.");
            setValue("automationRuleDescription", "Modelo para fluxos n8n que leem IMAP, interpretam assunto/corpo/anexos e retornam para o GLPI.");
            chooseTicketBinding(["email", "e-mail"], []);
        }

        applyAutomationPolicyHints();
        toast("Modelo aplicado. Revise os campos antes de salvar.");
    }

    function bindAutomationTabs() {
        switchAutomationTab(initialAutomationTab());
        const tabs = document.querySelector(".automation-tabs");
        if (tabs && tabs.dataset.bound !== "1") {
            tabs.dataset.bound = "1";
            tabs.addEventListener("click", (event) => {
                const button = event.target.closest("[data-automation-tab]");
                if (!button || !tabs.contains(button)) return;
                event.preventDefault();
                switchAutomationTab(button.getAttribute("data-automation-tab"));
            });
            tabs.addEventListener("keydown", (event) => {
                const keys = ["ArrowLeft", "ArrowRight", "Home", "End"];
                if (!keys.includes(event.key)) return;
                const buttons = Array.from(tabs.querySelectorAll("[data-automation-tab]"));
                const currentIndex = buttons.findIndex((button) => button.classList.contains("is-active"));
                if (!buttons.length) return;
                event.preventDefault();
                let nextIndex = currentIndex >= 0 ? currentIndex : 0;
                if (event.key === "ArrowRight") nextIndex = (nextIndex + 1) % buttons.length;
                if (event.key === "ArrowLeft") nextIndex = (nextIndex - 1 + buttons.length) % buttons.length;
                if (event.key === "Home") nextIndex = 0;
                if (event.key === "End") nextIndex = buttons.length - 1;
                buttons[nextIndex].focus();
                switchAutomationTab(buttons[nextIndex].getAttribute("data-automation-tab"));
            });
        }
        document.querySelectorAll("[data-automation-tab-jump]").forEach((button) => {
            if (button.dataset.bound === "1") return;
            button.dataset.bound = "1";
            button.addEventListener("click", () => switchAutomationTab(button.getAttribute("data-automation-tab-jump")));
        });
        document.querySelectorAll("[data-automation-template]").forEach((button) => {
            if (button.dataset.bound === "1") return;
            button.dataset.bound = "1";
            button.addEventListener("click", () => applyTemplate(button.getAttribute("data-automation-template")));
        });
    }

    async function webhookReceiverRequest(payload = null) {
        const options = payload
            ? {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": window.CSRF_TOKEN || ""
                },
                body: JSON.stringify({ ...payload, csrf_token: window.CSRF_TOKEN || "" })
            }
            : {
                method: "GET",
                credentials: "same-origin"
            };

        const response = await fetch(WEBHOOK_RECEIVER_API, options);
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.success !== true) {
            throw new Error(data.message || "Falha ao processar o webhook receptor.");
        }
        return data;
    }

    function setWebhookReceiverStatus(message, type = "info") {
        const status = document.getElementById("automationWebhookReceiverStatus");
        if (!status) return;
        status.hidden = false;
        status.className = `system-settings-status ${type}`;
        status.innerHTML = `
            <span class="material-symbols-outlined">${type === "error" ? "error" : type === "success" ? "check_circle" : "info"}</span>
            <p>${escapeHtml(message)}</p>
        `;
    }

    function renderWebhookSelect(id, items, selected, placeholder, labelFactory) {
        const select = document.getElementById(id);
        if (!select) return;
        const current = selected !== undefined && selected !== null ? String(selected) : String(select.value || "");
        select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>`;
        items.forEach((item) => {
            const option = document.createElement("option");
            option.value = String(item.id);
            option.textContent = labelFactory ? labelFactory(item) : (item.name || item.nome || item.id);
            if (String(item.id) === current) option.selected = true;
            select.appendChild(option);
        });
    }

    function renderWebhookMotiveOptions(selected = "") {
        const typeId = value("automationWebhookDefaultTicketType");
        const motives = webhookReceiverOptions.ticket_motives.filter((item) => String(item.ticket_type_id) === String(typeId));
        renderWebhookSelect(
            "automationWebhookDefaultMotive",
            motives,
            selected,
            typeId ? "Sem motivo padrão" : "Selecione um tipo primeiro",
            (item) => item.name
        );
    }

    function fillWebhookReceiverSettings(data = {}) {
        const settings = data.settings || {};
        webhookReceiverOptions = data.options || webhookReceiverOptions;

        setValue("automationWebhookReceiverEndpoint", settings.webhook_receiver_endpoint_url_custom || data.endpoint_url || value("automationWebhookReceiverEndpoint"));
        setValue("automationWebhookEnabled", settings.webhook_receiver_enabled || "0");
        setValue("automationWebhookToken", "");
        setValue("automationWebhookAllowedIps", settings.webhook_receiver_allowed_ips || "");
        setValue("automationWebhookDuplicateHours", settings.webhook_receiver_duplicate_hours || "24");
        setValue("automationWebhookDefaultPriority", settings.webhook_receiver_default_priority || "MEDIA");
        setValue("automationWebhookAutoTrigger", settings.webhook_receiver_auto_trigger_automation || "1");
        setValue("automationWebhookPayloadExample", settings.webhook_receiver_payload_example || DEFAULT_WEBHOOK_PAYLOAD_EXAMPLE);

        const tokenHint = document.getElementById("automationWebhookTokenHint");
        if (tokenHint) {
            tokenHint.textContent = settings.webhook_receiver_token_set
                ? `Token salvo: ${settings.webhook_receiver_token_hint}. Preencha apenas se quiser trocar.`
                : "Nenhum token salvo. Gere um token antes de ativar.";
        }

        renderWebhookSelect(
            "automationWebhookDefaultUser",
            webhookReceiverOptions.users || [],
            settings.webhook_receiver_default_user_id || "",
            "Fallback: primeiro admin ativo",
            (item) => `${item.nome || item.usuario || item.id}${item.email ? " - " + item.email : ""}`
        );
        renderWebhookSelect(
            "automationWebhookDefaultTicketType",
            webhookReceiverOptions.ticket_types || [],
            settings.webhook_receiver_default_ticket_type_id || "",
            "Fallback: primeiro tipo ativo",
            (item) => item.name
        );
        renderWebhookMotiveOptions(settings.webhook_receiver_default_ticket_motive_id || "");
    }

    async function loadWebhookReceiverSettings(force = false) {
        if (webhookReceiverLoaded && !force) return;
        try {
            setWebhookReceiverStatus("Carregando configuração do webhook receptor...");
            const data = await webhookReceiverRequest();
            fillWebhookReceiverSettings(data);
            webhookReceiverLoaded = true;
            setWebhookReceiverStatus("Configuração carregada. Revise e salve quando alterar.", "success");
        } catch (error) {
            setWebhookReceiverStatus(error.message, "error");
        }
    }

    function collectWebhookReceiverSettings() {
        return {
            webhook_receiver_endpoint_url_custom: value("automationWebhookReceiverEndpoint"),
            webhook_receiver_enabled: value("automationWebhookEnabled"),
            webhook_receiver_token: value("automationWebhookToken"),
            webhook_receiver_allowed_ips: value("automationWebhookAllowedIps"),
            webhook_receiver_default_user_id: value("automationWebhookDefaultUser"),
            webhook_receiver_default_ticket_type_id: value("automationWebhookDefaultTicketType"),
            webhook_receiver_default_ticket_motive_id: value("automationWebhookDefaultMotive"),
            webhook_receiver_duplicate_hours: value("automationWebhookDuplicateHours") || "24",
            webhook_receiver_default_priority: value("automationWebhookDefaultPriority") || "MEDIA",
            webhook_receiver_auto_trigger_automation: value("automationWebhookAutoTrigger"),
            webhook_receiver_payload_example: value("automationWebhookPayloadExample") || DEFAULT_WEBHOOK_PAYLOAD_EXAMPLE
        };
    }

    async function saveWebhookReceiverSettings(event) {
        event.preventDefault();
        try {
            setWebhookReceiverStatus("Salvando webhook receptor...");
            const payloadExample = value("automationWebhookPayloadExample");
            if (payloadExample) {
                try {
                    JSON.parse(payloadExample);
                } catch (parseError) {
                    throw new Error("Payload minimo precisa ser um JSON valido antes de salvar.");
                }
            }
            const data = await webhookReceiverRequest({
                action: "save",
                settings: collectWebhookReceiverSettings()
            });
            fillWebhookReceiverSettings(data);
            webhookReceiverLoaded = true;
            setWebhookReceiverStatus(data.message || "Webhook receptor salvo.", "success");
            toast("Webhook receptor salvo.");
        } catch (error) {
            setWebhookReceiverStatus(error.message, "error");
            toast(error.message, "error");
        }
    }

    async function rotateWebhookReceiverToken() {
        try {
            setWebhookReceiverStatus("Gerando token forte...");
            const data = await webhookReceiverRequest({ action: "rotate_token" });
            setValue("automationWebhookToken", data.token || "");
            const tokenHint = document.getElementById("automationWebhookTokenHint");
            if (tokenHint) tokenHint.textContent = "Token novo gerado e salvo. Guarde este valor no sistema externo.";
            setWebhookReceiverStatus("Token gerado e salvo. Copie para o n8n/Zabbix/agente que chamará o GLPI.", "success");
            toast("Token do webhook gerado.");
        } catch (error) {
            setWebhookReceiverStatus(error.message, "error");
            toast(error.message, "error");
        }
    }

    function toggleWebhookTokenVisibility() {
        const input = document.getElementById("automationWebhookToken");
        const button = document.getElementById("btnAutomationWebhookTokenToggle");
        if (!input || !button) return;
        const visible = input.type === "text";
        input.type = visible ? "password" : "text";
        const icon = button.querySelector(".material-symbols-outlined");
        if (icon) icon.textContent = visible ? "visibility" : "visibility_off";
    }

    async function testWebhookReceiver() {
        try {
            setWebhookReceiverStatus("Validando configuração do receptor...");
            const data = await webhookReceiverRequest({ action: "test" });
            setWebhookReceiverStatus(`${data.message} Endpoint: ${data.endpoint_url}`, "success");
            toast("Webhook receptor validado.");
        } catch (error) {
            setWebhookReceiverStatus(error.message, "error");
            toast(error.message, "error");
        }
    }

    function setN8nWebhookStatus(message, type = "info") {
        const status = document.getElementById("n8nWebhooksStatus");
        if (!status) return;
        status.hidden = false;
        status.className = `system-settings-status ${type}`;
        status.innerHTML = `
            <span class="material-symbols-outlined">${type === "error" ? "error" : type === "success" ? "check_circle" : "info"}</span>
            <p>${escapeHtml(message)}</p>
        `;
    }

    async function saveN8nWebhooks(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const payload = new FormData(form);
        payload.set("section", "n8n");
        payload.set("csrf_token", window.CSRF_TOKEN || "");
        try {
            setN8nWebhookStatus("Salvando webhooks n8n...");
            const response = await fetch("includes/api/admin/salvar_configuracoes.php", {
                method: "POST",
                credentials: "same-origin",
                body: payload
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.success === false) {
                throw new Error(data.message || data.error || "Falha ao salvar webhooks n8n.");
            }
            setN8nWebhookStatus("Webhooks n8n salvos com sucesso.", "success");
            toast("Webhooks n8n salvos.");
        } catch (error) {
            setN8nWebhookStatus(error.message, "error");
            toast(error.message, "error");
        }
    }

    async function testN8nWebhooks() {
        const baseUrl = value("n8wBaseUrl");
        try {
            setN8nWebhookStatus("Testando comunicacao com n8n...");
            const response = await fetch("includes/api/admin/testar_n8n.php", {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": window.CSRF_TOKEN || ""
                },
                body: JSON.stringify({
                    base_url: baseUrl,
                    csrf_token: window.CSRF_TOKEN || ""
                })
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.success === false) {
                throw new Error(data.message || data.error || "n8n não respondeu como esperado.");
            }
            setN8nWebhookStatus(data.message || "n8n respondeu com sucesso.", "success");
            toast("Teste n8n concluido.");
        } catch (error) {
            setN8nWebhookStatus(error.message, "error");
            toast(error.message, "error");
        }
    }

    function bind() {
        bindAutomationTabs();
        document.getElementById("automationSettingsForm")?.addEventListener("submit", saveSettings);
        document.getElementById("automationRuleForm")?.addEventListener("submit", saveRule);
        document.getElementById("automationAgentForm")?.addEventListener("submit", saveAgent);
        document.getElementById("n8nWebhooksForm")?.addEventListener("submit", saveN8nWebhooks);
        document.getElementById("btnTestN8nWebhooks")?.addEventListener("click", testN8nWebhooks);
        document.getElementById("automationWebhookReceiverForm")?.addEventListener("submit", saveWebhookReceiverSettings);
        document.getElementById("btnAutomationWebhookLoad")?.addEventListener("click", () => loadWebhookReceiverSettings(true));
        document.getElementById("btnAutomationWebhookRotate")?.addEventListener("click", rotateWebhookReceiverToken);
        document.getElementById("btnAutomationWebhookTest")?.addEventListener("click", testWebhookReceiver);
        document.getElementById("btnAutomationWebhookTokenToggle")?.addEventListener("click", toggleWebhookTokenVisibility);
        document.getElementById("automationWebhookDefaultTicketType")?.addEventListener("change", () => renderWebhookMotiveOptions(""));
        document.getElementById("automationCreateTestForm")?.addEventListener("submit", runCreateTest);
        document.getElementById("btnAutomationReload")?.addEventListener("click", () => load(false));
        document.getElementById("btnAutomationHealth")?.addEventListener("click", testHealth);
        document.getElementById("btnAutomationAgentCancel")?.addEventListener("click", resetAgentForm);
        document.getElementById("btnAutomationRuleCancel")?.addEventListener("click", resetRuleForm);
        document.getElementById("automationRulesList")?.addEventListener("click", handleListClick);
        document.getElementById("automationAgentsList")?.addEventListener("click", handleAgentsClick);
        document.getElementById("btnAutomationJobsReload")?.addEventListener("click", () => loadJobs(false));
        document.getElementById("automationJobsList")?.addEventListener("click", handleJobsClick);
        document.getElementById("automationRuleCode")?.addEventListener("change", applyAutomationPolicyHints);
        document.getElementById("automationAdTarget")?.addEventListener("change", applyAutomationPolicyHints);
        document.getElementById("automationRuleTicketType")?.addEventListener("change", (event) => {
            renderTicketMotiveOptions(event.target.value, "");
        });
        document.getElementById("automationRuleTicketMotive")?.addEventListener("change", updateBindingPreview);
    }

    document.addEventListener("DOMContentLoaded", () => {
        bind();
    });

    window.AdminAutomation = {
        load(force = false) {
            if (!loaded || force) load(true);
        }
    };
})();
