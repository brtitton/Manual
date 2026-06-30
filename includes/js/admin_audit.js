document.addEventListener("DOMContentLoaded", () => {
    const AdminShared = window.AdminShared || {};
    const { escapeHtml, fetchJson, showToast } = AdminShared;

    if (!fetchJson || !escapeHtml || !showToast) {
        console.error("Modulo Auditoria sem helpers compartilhados:", "includes/js/admin_audit.js");
        return;
    }

    const auditTableBody = document.getElementById("auditTableBody");
    const auditSearch = document.getElementById("auditSearch");
    const auditAction = document.getElementById("auditAction");
    const auditEntity = document.getElementById("auditEntity");
    const auditUser = document.getElementById("auditUser");
    const auditCritical = document.getElementById("auditCritical");
    const auditIp = document.getElementById("auditIp");
    const auditDateFrom = document.getElementById("auditDateFrom");
    const auditDateTo = document.getElementById("auditDateTo");
    const btnRefreshAudit = document.getElementById("btnRefreshAudit");
    const btnClearAudit = document.getElementById("btnClearAudit");
    const btnLoadMoreAudit = document.getElementById("btnLoadMoreAudit");
    const btnExportAuditCsv = document.getElementById("btnExportAuditCsv");
    const btnExportAuditTxt = document.getElementById("btnExportAuditTxt");
    const auditPaginationInfo = document.getElementById("auditPaginationInfo");
    let auditLoadedOnce = false;
    let auditSearchTimer = null;
    let auditOffset = 0;
    const auditLimit = 80;
    let auditCurrentLogs = [];
    let auditTotal = 0;

    function formatAuditDate(value) {
        if (!value) return "-";
        const normalized = String(value).replace(" ", "T");
        const date = new Date(normalized);
        if (Number.isNaN(date.getTime())) return value;
        const dateText = date.toLocaleDateString("pt-BR", {
            day: "2-digit",
            month: "2-digit",
            year: "numeric"
        });
        const timeText = date.toLocaleTimeString("pt-BR", {
            hour: "2-digit",
            minute: "2-digit"
        });
        return { dateText, timeText };
    }

    function entityLabel(value) {
        const labels = {
            auth: "Acesso",
            ticket: "Chamado",
            user: "Usuário",
            scheduled_task: "Tarefa",
            system: "Sistema"
        };
        return labels[value] || value || "-";
    }

    function isCriticalAudit(action) {
        return ["ticket_delete", "user_delete", "login_failed"].includes(String(action || ""));
    }

    function renderAuditEmpty(message) {
        if (!auditTableBody) return;
        auditTableBody.innerHTML = `
            <tr>
                <td colspan="6">
                    <div class="empty-state">
                        <span class="material-symbols-outlined">manage_search</span>
                        <p>${escapeHtml(message)}</p>
                    </div>
                </td>
            </tr>
        `;
    }

    function updateAuditStats(stats = {}) {
        const map = {
            auditStatTotal: stats.total ?? 0,
            auditStatToday: stats.today ?? 0,
            auditStatUsers: stats.users ?? 0,
            auditStatCritical: stats.critical ?? 0
        };

        Object.entries(map).forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(value);
        });
    }

    function populateAuditActions(actions = []) {
        if (!auditAction) return;
        const current = auditAction.value;
        const options = ['<option value="">Todas as ações</option>'];

        actions.forEach(item => {
            options.push(`<option value="${escapeHtml(item.action)}">${escapeHtml(item.label)} (${Number(item.total || 0)})</option>`);
        });

        auditAction.innerHTML = options.join("");
        auditAction.value = current;
    }

    function populateAuditUsers(users = []) {
        if (!auditUser) return;
        const current = auditUser.value;
        const options = ['<option value="">Todos os usuários</option>'];

        users.forEach(item => {
            options.push(`<option value="${escapeHtml(item.user_id)}">${escapeHtml(item.user_name || "Sistema")} (${Number(item.total || 0)})</option>`);
        });

        auditUser.innerHTML = options.join("");
        auditUser.value = current;
    }

    function updateAuditPagination(hasMore) {
        if (auditPaginationInfo) {
            const suffix = auditTotal === 1 ? "registro" : "registros";
            auditPaginationInfo.textContent = `Exibindo ${auditCurrentLogs.length} de ${auditTotal} ${suffix}`;
        }

        if (btnLoadMoreAudit) {
            btnLoadMoreAudit.style.display = hasMore ? "inline-flex" : "none";
            btnLoadMoreAudit.disabled = false;
        }
    }

    function renderAuditRows(logs = [], append = false) {
        if (!auditTableBody) return;

        if (!logs.length && !append) {
            renderAuditEmpty("Nenhum registro de auditoria encontrado.");
            return;
        }

        if (!logs.length) return;

        const html = logs.map(log => {
            const critical = isCriticalAudit(log.action);
            const userName = log.user_name || "Sistema";
            const userId = log.user_id ? `#${log.user_id}` : "sem ID";
            const entity = entityLabel(log.entity_type);
            const entityId = log.entity_id ? `#${escapeHtml(log.entity_id)}` : "";
            const description = log.description || "Sem descrição registrada.";
            const ip = log.ip_address || "-";
            const agent = log.user_agent || "";
            const when = formatAuditDate(log.created_at);
            const metadata = log.metadata && Object.keys(log.metadata).length
                ? `<details class="audit-details"><summary>Detalhes técnicos</summary><pre>${escapeHtml(JSON.stringify(log.metadata, null, 2))}</pre></details>`
                : "";

            return `
                <tr>
                    <td>
                        <div class="audit-date-main">
                            <strong>${escapeHtml(when.dateText || when)}</strong>
                            <small>${escapeHtml(when.timeText || "")}</small>
                        </div>
                    </td>
                    <td>
                        <div class="audit-user-main">
                            <strong>${escapeHtml(userName)}</strong>
                            <small>${escapeHtml(userId)}${log.user_level ? `<span class="audit-level-badge">${escapeHtml(log.user_level)}</span>` : ""}</small>
                        </div>
                    </td>
                    <td><span class="audit-action-badge ${critical ? "critical" : ""}">${escapeHtml(log.action_label || log.action)}</span></td>
                    <td><span class="audit-entity-badge">${escapeHtml(entity)} ${entityId}</span></td>
                    <td><div class="audit-description"><p>${escapeHtml(description)}</p>${metadata}</div></td>
                    <td>
                        <div class="audit-origin">
                            <strong>${escapeHtml(ip)}</strong>
                            <small title="${escapeHtml(agent)}">${escapeHtml(agent ? agent.slice(0, 54) : "-")}</small>
                        </div>
                    </td>
                </tr>
            `;
        }).join("");

        if (append) {
            auditTableBody.insertAdjacentHTML("beforeend", html);
        } else {
            auditTableBody.innerHTML = html;
        }
    }

    function buildAuditParams(includePagination = true) {
        const params = new URLSearchParams();
        if (includePagination) {
            params.set("limit", String(auditLimit));
            params.set("offset", String(auditOffset));
        }
        if (auditSearch?.value.trim()) params.set("q", auditSearch.value.trim());
        if (auditAction?.value) params.set("action", auditAction.value);
        if (auditEntity?.value) params.set("entity", auditEntity.value);
        if (auditUser?.value) params.set("user_id", auditUser.value);
        if (auditCritical?.value) params.set("critical", auditCritical.value);
        if (auditIp?.value.trim()) params.set("ip", auditIp.value.trim());
        if (auditDateFrom?.value) params.set("date_from", auditDateFrom.value);
        if (auditDateTo?.value) params.set("date_to", auditDateTo.value);
        return params;
    }

    async function loadAuditLogs(options = {}) {
        if (!auditTableBody) return;
        const append = options.append === true;

        if (!append) {
            auditOffset = 0;
            auditCurrentLogs = [];
            renderAuditEmpty("Carregando auditoria...");
        } else if (btnLoadMoreAudit) {
            btnLoadMoreAudit.disabled = true;
        }

        const params = buildAuditParams(true);

        try {
            const data = await fetchJson(`includes/api/admin/admin_audit_logs.php?${params.toString()}`);
            updateAuditStats(data.stats || { total: data.total || 0 });
            populateAuditActions(data.actions || []);
            populateAuditUsers(data.users || []);
            auditTotal = Number(data.total || 0);
            const logs = data.logs || [];
            auditCurrentLogs = append ? auditCurrentLogs.concat(logs) : logs;
            renderAuditRows(logs, append);
            auditOffset = auditCurrentLogs.length;
            updateAuditPagination(Boolean(data.has_more));
            auditLoadedOnce = true;
        } catch (error) {
            renderAuditEmpty(error.message || "Erro ao carregar auditoria.");
            showToast(error.message || "Erro ao carregar auditoria.", "error");
            updateAuditPagination(false);
        }
    }

    function exportAudit(format) {
        const params = buildAuditParams(false);
        params.set("export", format);
        window.location.href = `includes/api/admin/admin_audit_logs.php?${params.toString()}`;
    }

    function scheduleAuditLoad() {
        clearTimeout(auditSearchTimer);
        auditSearchTimer = setTimeout(loadAuditLogs, 280);
    }

    auditSearch?.addEventListener("input", scheduleAuditLoad);
    auditAction?.addEventListener("change", loadAuditLogs);
    auditEntity?.addEventListener("change", loadAuditLogs);
    auditUser?.addEventListener("change", loadAuditLogs);
    auditCritical?.addEventListener("change", loadAuditLogs);
    auditIp?.addEventListener("input", scheduleAuditLoad);
    auditDateFrom?.addEventListener("change", loadAuditLogs);
    auditDateTo?.addEventListener("change", loadAuditLogs);
    btnRefreshAudit?.addEventListener("click", loadAuditLogs);
    btnLoadMoreAudit?.addEventListener("click", () => loadAuditLogs({ append: true }));
    btnExportAuditCsv?.addEventListener("click", () => exportAudit("csv"));
    btnExportAuditTxt?.addEventListener("click", () => exportAudit("txt"));
    btnClearAudit?.addEventListener("click", () => {
        if (auditSearch) auditSearch.value = "";
        if (auditAction) auditAction.value = "";
        if (auditEntity) auditEntity.value = "";
        if (auditUser) auditUser.value = "";
        if (auditCritical) auditCritical.value = "";
        if (auditIp) auditIp.value = "";
        if (auditDateFrom) auditDateFrom.value = "";
        if (auditDateTo) auditDateTo.value = "";
        loadAuditLogs();
    });

    window.AdminAudit = {
        load: loadAuditLogs,
        isLoaded: () => auditLoadedOnce,
    };
});
