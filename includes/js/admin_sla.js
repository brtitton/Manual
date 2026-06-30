document.addEventListener("DOMContentLoaded", () => {
    const AdminShared = window.AdminShared || {};
    const { escapeHtml, fetchJson, showToast } = AdminShared;

    if (!fetchJson || !escapeHtml || !showToast) {
        console.error("Modulo SLA sem helpers compartilhados:", "includes/js/admin_sla.js");
        return;
    }

    const slaRulesTableBody = document.getElementById("slaRulesTableBody");
    const btnRefreshSlaRules = document.getElementById("btnRefreshSlaRules");
    const btnSaveSlaRules = document.getElementById("btnSaveSlaRules");
    const SLA_API_URL = "includes/api/admin/admin_sla_rules.php";
    const slaPriorities = [
        { key: "ALTA", label: "Alta", fallback: 24 },
        { key: "MEDIA", label: "Média", fallback: 48 },
        { key: "BAIXA", label: "Baixa", fallback: 72 },
    ];

    function buildSlaRuleMap(rules = []) {
        const map = {};
        rules.forEach((rule) => {
            const typeId = String(rule.ticket_type_id || "");
            const priority = String(rule.priority || "").toUpperCase();
            if (!typeId || !priority) return;
            if (!map[typeId]) map[typeId] = {};
            map[typeId][priority] = Number(rule.hours || 0);
        });
        return map;
    }

    function renderSlaRules(types = [], rules = []) {
        if (!slaRulesTableBody) return;

        if (!types.length) {
            slaRulesTableBody.innerHTML = `
                <tr>
                    <td colspan="4">
                        <div class="empty-state">
                            <span class="material-symbols-outlined">timer_off</span>
                            <p>Nenhum tipo de chamado ativo para configurar SLA.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        const ruleMap = buildSlaRuleMap(rules);
        slaRulesTableBody.innerHTML = types.map((type) => {
            const typeId = String(type.id);
            const icon = escapeHtml(type.icon || "category");
            const color = escapeHtml(type.color || "#2f86d3");

            const inputs = slaPriorities.map((priority) => {
                const value = ruleMap[typeId]?.[priority.key] || priority.fallback;
                return `
                    <td>
                        <label class="sla-priority-field">
                            <input
                                class="sla-hours-input"
                                type="number"
                                min="1"
                                max="8760"
                                value="${escapeHtml(value)}"
                                data-type-id="${escapeHtml(typeId)}"
                                data-priority="${escapeHtml(priority.key)}"
                                aria-label="SLA ${escapeHtml(priority.label)} para ${escapeHtml(type.name || `Tipo #${typeId}`)}"
                            >
                            <span class="sla-hours-hint">horas</span>
                        </label>
                    </td>
                `;
            }).join("");

            return `
                <tr>
                    <td>
                        <div class="sla-type-cell">
                            <span class="material-symbols-outlined sla-type-icon" style="color:${color};">${icon}</span>
                            <span>${escapeHtml(type.name || `Tipo #${typeId}`)}</span>
                        </div>
                    </td>
                    ${inputs}
                </tr>
            `;
        }).join("");
    }

    async function loadSlaRules() {
        if (!slaRulesTableBody) return;
        slaRulesTableBody.innerHTML = `<tr><td colspan="4">Carregando regras de SLA...</td></tr>`;

        try {
            const data = await fetchJson(SLA_API_URL);
            renderSlaRules(data.types || [], data.rules || []);
        } catch (error) {
            console.error(error);
            slaRulesTableBody.innerHTML = `<tr><td colspan="4">Erro ao carregar regras de SLA.</td></tr>`;
            showToast(error.message || "Erro ao carregar SLA.", "error");
        }
    }

    async function saveSlaRules() {
        if (!slaRulesTableBody || !btnSaveSlaRules) return;

        const rules = [...slaRulesTableBody.querySelectorAll(".sla-hours-input")].map((input) => ({
            ticket_type_id: Number(input.dataset.typeId || 0),
            priority: input.dataset.priority || "BAIXA",
            hours: Number(input.value || 0),
        })).filter((rule) => rule.ticket_type_id > 0 && rule.hours > 0);

        try {
            btnSaveSlaRules.disabled = true;
            await fetchJson(SLA_API_URL, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ rules }),
            });
            showToast("Regras de SLA salvas com sucesso.", "success");
            await loadSlaRules();
        } catch (error) {
            console.error(error);
            showToast(error.message || "Erro ao salvar SLA.", "error");
        } finally {
            btnSaveSlaRules.disabled = false;
        }
    }

    btnRefreshSlaRules?.addEventListener("click", loadSlaRules);
    btnSaveSlaRules?.addEventListener("click", saveSlaRules);

    window.AdminSla = {
        loadSlaRules,
    };
});
