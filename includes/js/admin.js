document.addEventListener("DOMContentLoaded", () => {
    console.log("ADMIN JS NOVO CARREGADO");

    /* =========================
       TOAST
    ========================== */
    // showToast() local apenas delega para window.showToast (toast.js central, com tema do usuário).
    // Fallback simples só registra no console — sem CSS hardcoded duplicado.
    function showToast(message, type = "success") {
        if (window.showToast && window.showToast !== showToast) {
            window.showToast(message, type);
        } else {
            console[type === "error" ? "error" : "log"]("[toast]", message);
        }
    }

    const toastCss = `
        .admin-confirm-backdrop {
            position: fixed;
            inset: 0;
            z-index: 29990;
            display: grid;
            place-items: center;
            padding: 20px;
            background: rgba(15, 23, 42, .46);
            backdrop-filter: blur(4px);
        }
        .admin-confirm-dialog {
            width: min(560px, 100%);
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 24px 60px rgba(15, 23, 42, .24);
            border: 1px solid #dbe8f7;
            overflow: hidden;
        }
        .admin-confirm-head {
            display: grid;
            grid-template-columns: 42px minmax(0, 1fr);
            gap: 12px;
            align-items: start;
            padding: 20px 20px 12px;
        }
        .admin-confirm-head .material-symbols-outlined {
            width: 42px;
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            background: #fff7ed;
            color: #d97706;
            font-size: 22px;
            line-height: 1;
        }
        .admin-confirm-head strong {
            display: block;
            margin: 0 0 5px;
            color: #0f172a;
            font-size: 17px;
            font-weight: 900;
        }
        .admin-confirm-head p {
            margin: 0;
            color: #475569;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.5;
        }
        .admin-confirm-body {
            margin: 0 20px 18px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #f8fafc;
            color: #334155;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.45;
        }
        .admin-confirm-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 14px 20px 20px;
            border-top: 1px solid #edf2f7;
            background: #fbfdff;
        }
        .admin-confirm-actions button {
            min-height: 40px;
            border: 0;
            border-radius: 10px;
            padding: 0 16px;
            cursor: pointer;
            font-weight: 900;
        }
        .admin-confirm-cancel {
            background: #eef2f7;
            color: #334155;
        }
        .admin-confirm-ok {
            background: var(--custom-primary);
            color: #fff;
            box-shadow: 0 10px 22px rgba(var(--custom-primary-rgb, 47, 134, 211), .22);
        }
    `;

    if (!document.getElementById("admin-toast-style")) {
        const toastStyle = document.createElement("style");
        toastStyle.id = "admin-toast-style";
        toastStyle.textContent = toastCss;
        document.head.appendChild(toastStyle);
    }

    /* =========================
       HELPERS
    ========================== */
    function escapeHtml(str) {
        return String(str ?? "").replace(/[&<>"']/g, (m) => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        }[m]));
    }

    function adminConfirm(options = {}) {
        return new Promise((resolve) => {
            const backdrop = document.createElement("div");
            backdrop.className = "admin-confirm-backdrop";
            backdrop.innerHTML = `
                <div class="admin-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="adminConfirmTitle">
                    <div class="admin-confirm-head">
                        <span class="material-symbols-outlined">${escapeHtml(options.icon || "warning")}</span>
                        <div>
                            <strong id="adminConfirmTitle">${escapeHtml(options.title || "Confirmar ação")}</strong>
                            <p>${escapeHtml(options.message || "Confirme para continuar.")}</p>
                        </div>
                    </div>
                    ${options.detail ? `<div class="admin-confirm-body">${escapeHtml(options.detail)}</div>` : ""}
                    <div class="admin-confirm-actions">
                        <button type="button" class="admin-confirm-cancel">${escapeHtml(options.cancelText || "Cancelar")}</button>
                        <button type="button" class="admin-confirm-ok">${escapeHtml(options.confirmText || "Confirmar")}</button>
                    </div>
                </div>
            `;

            const finish = (value) => {
                backdrop.remove();
                document.removeEventListener("keydown", onKeyDown);
                resolve(value);
            };
            const onKeyDown = (event) => {
                if (event.key === "Escape") finish(false);
            };

            backdrop.addEventListener("click", (event) => {
                if (event.target === backdrop || event.target.closest(".admin-confirm-cancel")) finish(false);
                if (event.target.closest(".admin-confirm-ok")) finish(true);
            });
            document.addEventListener("keydown", onKeyDown);
            document.body.appendChild(backdrop);
            backdrop.querySelector(".admin-confirm-ok")?.focus();
        });
    }

    window.adminConfirm = adminConfirm;
    window.adminToast = showToast;

    function normalizeIcon(v) {
        return String(v || "").trim().replace(/\s+/g, "_");
    }

    function normalizeColor(value) {
        const color = String(value || "").trim();
        return /^#[0-9A-Fa-f]{6}$/.test(color) ? color : "#6c757d";
    }

    function uid() {
        return "m_" + Math.random().toString(16).slice(2) + Date.now().toString(16);
    }

    function isOkResponse(resOk, data) {
        return resOk && (data?.ok === true || data?.success === true);
    }

    function getErrMsg(data, fallback = "Erro inesperado.") {
        return data?.message || data?.error || fallback;
    }

    function ensureVisible(el) {
        if (!el) return;
        el.style.setProperty("display", "block", "important");
        el.style.setProperty("opacity", "1", "important");
        el.style.setProperty("visibility", "visible", "important");
        el.style.setProperty("height", "auto", "important");
        el.style.setProperty("max-height", "none", "important");
        el.style.setProperty("overflow", "visible", "important");
    }

    function setSelectLoading(selectEl, text = "Carregando...") {
        if (!selectEl) return;
        selectEl.innerHTML = `<option value="">${escapeHtml(text)}</option>`;
    }

    function populateSelect(selectEl, items, placeholder, mapFn) {
        if (!selectEl) return;

        const options = [`<option value="">${escapeHtml(placeholder)}</option>`];

        items.forEach(item => {
            const mapped = mapFn(item);
            options.push(
                `<option value="${escapeHtml(mapped.value)}">${escapeHtml(mapped.label)}</option>`
            );
        });

        selectEl.innerHTML = options.join("");
    }

    function confirmSystemUpdateKeyword(options) {
        const keyword = String(options.keyword || "").toUpperCase();
        const danger = !!options.danger;
        return new Promise((resolve) => {
            const old = document.querySelector(".system-confirm-backdrop");
            if (old) old.remove();

            const backdrop = document.createElement("div");
            backdrop.className = "system-confirm-backdrop";
            backdrop.innerHTML = `
                <section class="system-confirm-card ${danger ? "danger" : ""}" role="dialog" aria-modal="true" aria-labelledby="systemConfirmTitle">
                    <div class="system-confirm-head">
                        <span class="material-symbols-outlined">${danger ? "warning" : "published_with_changes"}</span>
                        <div>
                            <small>${escapeHtml(options.eyebrow || "Confirmação necessária")}</small>
                            <h3 id="systemConfirmTitle">${escapeHtml(options.title || "Confirmar ação")}</h3>
                        </div>
                    </div>
                    <div class="system-confirm-body">
                        <p>${escapeHtml(options.message || "")}</p>
                        <div class="system-confirm-keyword">
                            <span>Digite</span>
                            <code>${escapeHtml(keyword)}</code>
                            <span>para continuar</span>
                        </div>
                        <input type="text" autocomplete="off" spellcheck="false" aria-label="Palavra de confirmação">
                        <div class="system-confirm-error" aria-live="polite"></div>
                    </div>
                    <div class="system-confirm-actions">
                        <button type="button" class="btn-secondary" data-confirm-cancel>Cancelar</button>
                        <button type="button" class="${danger ? "btn-danger" : "btn-add-type"}" data-confirm-ok disabled>
                            <span class="material-symbols-outlined">${danger ? "settings_backup_restore" : "check_circle"}</span>
                            ${escapeHtml(options.confirmLabel || "Confirmar")}
                        </button>
                    </div>
                </section>
            `;

            document.body.appendChild(backdrop);
            document.body.classList.add("modal-open");

            const input = backdrop.querySelector("input");
            const ok = backdrop.querySelector("[data-confirm-ok]");
            const cancel = backdrop.querySelector("[data-confirm-cancel]");
            const error = backdrop.querySelector(".system-confirm-error");

            function close(value) {
                backdrop.remove();
                document.body.classList.remove("modal-open");
                resolve(value);
            }

            input?.addEventListener("input", () => {
                const valid = input.value.trim().toUpperCase() === keyword;
                ok.disabled = !valid;
                if (error) error.textContent = valid || input.value.trim() === "" ? "" : `Digite exatamente ${keyword}.`;
            });

            ok?.addEventListener("click", () => close(keyword));
            cancel?.addEventListener("click", () => close(null));
            backdrop.addEventListener("click", (event) => {
                if (event.target === backdrop) close(null);
            });
            backdrop.addEventListener("keydown", (event) => {
                if (event.key === "Escape") close(null);
                if (event.key === "Enter" && !ok.disabled) close(keyword);
            });

            setTimeout(() => input?.focus(), 50);
        });
    }

    async function fetchJson(url, options = {}) {
        const method = String(options.method || "GET").toUpperCase();
        const headers = new Headers(options.headers || {});
        if (method !== "GET" && method !== "HEAD" && window.CSRF_TOKEN && !headers.has("X-CSRF-Token")) {
            headers.set("X-CSRF-Token", window.CSRF_TOKEN);
        }

        const res = await fetch(url, {
            credentials: "same-origin",
            cache: "no-store",
            ...options,
            headers
        });

        const text = await res.text();
        let data = {};

        try {
            data = JSON.parse(text);
        } catch {
            const detail = text ? ` Detalhe: ${text.replace(/\s+/g, " ").slice(0, 260)}` : "";
            throw new Error("Resposta inválida do servidor." + detail);
        }

        if (!res.ok) {
            if (data?.code === "session_timeout") {
                window.location.href = "logout.php?timeout=1";
                return {};
            }
            throw new Error(getErrMsg(data, "Erro na requisição."));
        }

        return data;
    }

    window.AdminShared = {
        escapeHtml,
        adminConfirm,
        showToast,
        fetchJson,
        getErrMsg,
        ensureVisible,
        setSelectLoading,
        populateSelect,
        confirmSystemUpdateKeyword
    };

    /* =========================
       SIDEBAR
    ========================== */
    document.querySelectorAll(".submenu-toggle").forEach((btn) => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();
            btn.parentElement.classList.toggle("open");
        });
    });

    const toggleBtn = document.getElementById("sidebar-toggle");
    const toggleIcon = document.getElementById("sidebar-toggle-icon");
    const sidebar = document.querySelector(".sidebar");

    function updateBtnPosition() {
        if (!toggleBtn || !sidebar) return;
        if (sidebar.classList.contains("fixa") || sidebar.matches(":hover")) {
            toggleBtn.classList.add("expanded");
        } else {
            toggleBtn.classList.remove("expanded");
        }
    }

    if (toggleBtn && toggleIcon && sidebar) {
        toggleBtn.addEventListener("click", () => {
            sidebar.classList.toggle("fixa");
            toggleIcon.textContent = sidebar.classList.contains("fixa") ? "close" : "chevron_right";
            updateBtnPosition();
        });

        sidebar.addEventListener("mouseenter", updateBtnPosition);
        sidebar.addEventListener("mouseleave", updateBtnPosition);
        updateBtnPosition();
    }

/* =========================
   BADGE DE NOTIFICAÇÕES
========================= */
    const badge = document.getElementById("navNotifyBadge");
    const isNotifyPage = window.location.pathname.toLowerCase().includes("notify.php");

    function updateBadge(count) {
        if (!badge) return;
        if (isNotifyPage) {
            badge.style.display = "none";
            return;
        }
        if (count > 0) {
            badge.textContent = count > 9 ? "9+" : String(count);
            badge.style.display = "inline-block";
        } else {
            badge.style.display = "none";
        }
    }

    // Ouvir evento global do notify-badge.js (único polling)
    document.addEventListener('glpi:notify:count', function(e) {
        updateBadge(e.detail.count);
    });

    /* =========================
       TABS ADMIN
    ========================== */
    const adminCards = document.querySelectorAll(".admin-grid .card[data-target]");
    const adminSections = document.querySelectorAll(".content-section");
    const adminPage = document.querySelector(".admin-page");
    const adminGrid = document.querySelector(".admin-grid");
    let currentTarget = null;

    const sectionMeta = {
        chamados: {
            icon: "confirmation_number",
            title: "Chamados",
            description: "Configure tipos, SLA, atribuições e rotinas administrativas de chamados."
        },
        avisos: {
            icon: "campaign",
            title: "Avisos",
            description: "Gerencie notificações, avisos globais e mensagens direcionadas aos usuários."
        },
        tarefas: {
            icon: "event_repeat",
            title: "Agendamento de Tarefas",
            description: "Programe rotinas administrativas e acompanhe execuções, arquivos gerados e falhas."
        },
        auditoria: {
            icon: "manage_search",
            title: "Auditoria",
            description: "Acompanhe acessos, alterações administrativas e eventos críticos do ambiente."
        },
        checkServidor: {
            icon: "health_and_safety",
            title: "Check servidor",
            description: "Valide ambiente, permissões, exportações, integrações e preparação para Linux."
        },
        automacao: {
            icon: "settings_ethernet",
            title: "Automação",
            description: "Configure a API Linux e regras de automação para chamados do GLPI."
        },
        configuracoesSistema: {
            icon: "tune",
            title: "Configurações do Sistema",
            description: "Ajuste sessão, ambiente, calendário operacional e parâmetros técnicos."
        },
        formulariosDinamicos: {
            icon: "dynamic_form",
            title: "Formulários Dinâmicos",
            description: "Configure formulários por tipo e motivo de chamado, campos condicionais e máscaras."
        },
        usuarios: {
            icon: "groups",
            title: "Usuários",
            description: "Acesse a gestão de usuários, perfis, grupos e dados cadastrais."
        },
        informacoes: {
            icon: "info",
            title: "Informações",
            description: "Consulte informações administrativas do sistema."
        },
        exportacaoModulos: {
            icon: "package_2",
            title: "Exportação por Módulo",
            description: "Visualize status git de cada módulo e baixe um ZIP com apenas os arquivos alterados ou novos."
        }
    };

    function buildSectionShell(section) {
        if (!section || section.dataset.shellReady === "1" || section.id === "tarefas") return;

        const meta = sectionMeta[section.id] || {
            icon: "dashboard",
            title: section.id,
            description: "Funcionalidade administrativa."
        };

        const shell = document.createElement("details");
        shell.className = "admin-module-accordion";
        shell.open = true;
        shell.innerHTML = `
            <summary>
                <span class="material-symbols-outlined">${escapeHtml(meta.icon)}</span>
                <div>
                    <strong>${escapeHtml(meta.title)}</strong>
                    <small>${escapeHtml(meta.description)}</small>
                </div>
                <button type="button" class="btn-add-type admin-section-back" data-admin-back>
                    <span class="material-symbols-outlined">arrow_back</span>
                    Voltar
                </button>
            </summary>
            <div class="admin-module-body"></div>
        `;

        const body = shell.querySelector(".admin-module-body");
        while (section.firstChild) {
            body.appendChild(section.firstChild);
        }
        section.appendChild(shell);
        shell.querySelector("[data-admin-back]")?.addEventListener("click", (event) => {
            event.preventDefault();
            event.stopPropagation();
            hideAllSections();
            document.querySelector(".admin-grid")?.scrollIntoView({ behavior: "smooth", block: "start" });
        });
        section.dataset.shellReady = "1";
    }

    adminSections.forEach(buildSectionShell);

    function fadeIn(section) {
        section.classList.add("active");
        section.classList.remove("is-hiding");
        void section.offsetWidth;
        section.classList.add("is-visible");
    }

    function fadeOut(section) {
        section.classList.remove("is-visible");
        section.classList.add("is-hiding");
        setTimeout(() => {
            section.classList.remove("active");
            section.classList.remove("is-hiding");
        }, 200);
    }

    function hideAllSections() {
        adminSections.forEach((sec) => {
            if (sec.classList.contains("active")) fadeOut(sec);
        });
        adminCards.forEach((c) => c.classList.remove("selected"));
        adminPage?.classList.remove("section-open");
        adminGrid?.setAttribute("aria-hidden", "false");
        currentTarget = null;
    }

    window.AdminShared.hideAllSections = hideAllSections;

    function openSectionAccordions(section) {
        if (!section) return;

        const shell = section.querySelector(":scope > details.admin-module-accordion");
        if (shell) shell.open = true;

        const accordionSelector = [
            ".server-accordion",
            ".automation-accordion",
            ".admin-module-accordion",
            ".admin-standard-accordion",
            ".task-page-accordion",
            ".dynamic-forms-accordion",
            ".num-accordion"
        ].join(", ");

        // Abre apenas accordions de primeiro nível (principais), ignorando sub-accordions
        // aninhados dentro de outros <details>.
        section.querySelectorAll(accordionSelector).forEach((acc) => {
            const parent = acc.parentElement;
            if (!parent) return;
            const isInsideAnotherAccordion = parent.closest("details") !== null;
            if (!isInsideAnotherAccordion) {
                acc.open = true;
            }
        });
    }

    function toggleSection(targetId) {
        if (!targetId) return;

        if (currentTarget === targetId) {
            hideAllSections();
            return;
        }

        adminSections.forEach((sec) => {
            if (sec.classList.contains("active")) fadeOut(sec);
        });

        const targetSection = document.getElementById(targetId);
        if (targetSection) {
            fadeIn(targetSection);
            openSectionAccordions(targetSection);
        }

        adminCards.forEach((c) => c.classList.remove("selected"));
        const selected = document.querySelector(`.admin-grid .card[data-target="${targetId}"]`);
        if (selected) selected.classList.add("selected");

        adminPage?.classList.add("section-open");
        adminGrid?.setAttribute("aria-hidden", "true");
        currentTarget = targetId;

        if (targetId === "chamados") {
            loadTypes();
            loadAssignedTickets();

            const firstSubtab = document.querySelector('.chamados-subtab[data-subtab="tiposChamado"]');
            const firstSubcontent = document.getElementById("tiposChamado");
            document.querySelectorAll(".chamados-subtab").forEach(t => t.classList.remove("active"));
            document.querySelectorAll(".chamados-subcontent").forEach(s => s.classList.remove("active"));
            firstSubtab?.classList.add("active");
            firstSubcontent?.classList.add("active");
        }

        if (targetId === "avisos") {
            loadAdminNotifications();
        }

        if (targetId === "tarefas") {
            window.AdminScheduledTasks?.load?.();
            // Ativar botão Voltar do painel de tarefas
            const btnTarefasVoltar = document.getElementById("btnTarefasVoltar");
            if (btnTarefasVoltar && !btnTarefasVoltar._backBound) {
                btnTarefasVoltar._backBound = true;
                btnTarefasVoltar.addEventListener("click", (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    hideAllSections();
                    document.querySelector(".admin-grid")?.scrollIntoView({ behavior: "smooth", block: "start" });
                });
            }
        }

        if (targetId === "auditoria") {
            window.AdminAudit?.load?.();
        }

        if (targetId === "checkServidor") {
            window.AdminServerCheck?.load?.(false);
        }

        if (targetId === "automacao") {
            window.AdminAutomation?.load?.(false);
        }

        if (targetId === "configuracoesSistema") {
            window.AdminServerCheck?.loadSystemSettings?.(false);
            window.AdminServerCheck?.loadCalendarDays?.(false);
            window.AdminServerCheck?.loadTechnicalCatalogs?.(false);
        }

        if (targetId === "formulariosDinamicos") {
            window.AdminDynamicForms?.load?.(false);
        }
    }

    adminCards.forEach((card) => {
        card.addEventListener("click", () => toggleSection(card.getAttribute("data-target")));
    });

    document.addEventListener("click", (event) => {
        const backButton = event.target.closest("[data-admin-back]");
        if (!backButton) return;
        event.preventDefault();
        event.stopPropagation();
        hideAllSections();
        document.querySelector(".admin-grid")?.scrollIntoView({ behavior: "smooth", block: "start" });
    });

    /* =========================
       SUBTABS CHAMADOS
    ========================== */
    const chamadosTabs = document.querySelectorAll(".chamados-subtab");
    const chamadosSections = document.querySelectorAll(".chamados-subcontent");

    chamadosTabs.forEach(tab => {
        tab.addEventListener("click", () => {
            const target = tab.dataset.subtab;

            chamadosTabs.forEach(t => t.classList.remove("active"));
            chamadosSections.forEach(s => s.classList.remove("active"));

            tab.classList.add("active");

            const el = document.getElementById(target);
            if (el) el.classList.add("active");

            if (target === "atribuirChamado") {
                loadAssignedTickets();
            }

            if (target === "slaChamado") {
                window.AdminSla?.loadSlaRules?.();
            }
        });
    });

    /* =========================
       API TIPOS
    ========================== */
    const API_URL = "includes/api/tipos_chamado/ticket_types_api.php";

    async function apiFetch(method, body) {
        const res = await fetch(API_URL, {
            method,
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": window.CSRF_TOKEN || ""
            },
            body: body ? JSON.stringify(body) : undefined,
        });

        const text = await res.text();
        let data = {};

        try {
            data = JSON.parse(text);
        } catch {
            throw new Error("API não retornou JSON. Trecho: " + text.slice(0, 150));
        }

        if (!res.ok || data.ok === false) {
            throw new Error(getErrMsg(data, "Erro na API."));
        }

        return data;
    }

    /* =========================
       GRID TIPOS
    ========================== */
    const tiposGrid = document.getElementById("tiposGrid");

    function cardTemplate(type) {
        const id = escapeHtml(type.id);
        const name = escapeHtml(type.name);
        const icon = escapeHtml(type.icon || "help");
        const color = escapeHtml(type.color || "#6c757d");
        const visibilityMode = escapeHtml(type.visibility_mode || "all");
        const visibilityGroups = escapeHtml(type.visibility_groups || "");
        const visibilityUsers = escapeHtml(type.visibility_users || "");
        const description = escapeHtml(type.description || "");
        const responsibleGroup = escapeHtml(type.responsible_group || "");
        const formType = escapeHtml(type.form_type || "standard");
        const dynamicFormId = String(type.dynamic_form_id || "");
        const allowConfidential = String(type.allow_confidential ?? "1");
        const rawVisibilityMode = String(type.visibility_mode || "all");
        const rawFormType = String(type.form_type || "standard");

        const visibilityLabel = rawVisibilityMode === "groups"
            ? `Grupos: ${escapeHtml(type.visibility_groups || "-")}`
            : (rawVisibilityMode === "users"
                ? `Usuários: ${escapeHtml(type.visibility_users || "-")}`
                : (rawVisibilityMode === "groups_users"
                    ? `Grupos ou usuários: ${escapeHtml(type.visibility_groups || "-")} | ${escapeHtml(type.visibility_users || "-")}`
                    : "Todos os usuários"));

        const formTypeLabel = rawFormType === "dynamic" ? "Formulário dinâmico"
            : (rawFormType === "novo_usuario" ? "Usuário Novo" : "Padrão");

        return `
            <div
                class="produto-card"
                data-id="${id}"
                data-label="${name}"
                data-icon="${icon}"
                data-color="${color}"
                data-visibility-mode="${visibilityMode}"
                data-visibility-groups="${visibilityGroups}"
                data-visibility-users="${visibilityUsers}"
                data-description="${description}"
                data-responsible-group="${responsibleGroup}"
                data-form-type="${formType}"
                data-dynamic-form-id="${dynamicFormId}"
                data-allow-confidential="${allowConfidential}"
                draggable="true"
            >
                <div class="admin-actions">
                    <button class="action-btn edit" title="Editar" data-action="edit" type="button">
                        <span class="material-symbols-outlined">edit</span>
                    </button>
                    <button class="action-btn motivos" title="Motivos" data-action="motivos" type="button">
                        <span class="material-symbols-outlined">format_list_bulleted</span>
                    </button>
                    <button class="action-btn delete" title="Excluir" data-action="delete" type="button">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>
                <span class="material-symbols-outlined icon-large" style="color:${color};">${icon}</span>
                <div class="produto-label">${name}</div>
                <div class="ticket-type-visibility-badge">${visibilityLabel}</div>
                <div class="ticket-type-flow-badge">${formTypeLabel}${responsibleGroup ? ' · ' + responsibleGroup : ''}</div>
            </div>
        `;
    }

    async function loadTypes() {
        if (!tiposGrid) return;

        tiposGrid.innerHTML = `<div style="padding:12px;color:#666;font-weight:600;">Carregando tipos...</div>`;

        try {
            const data = await apiFetch("GET");
            const list = Array.isArray(data.data) ? data.data : [];

            if (list.length === 0) {
                tiposGrid.innerHTML = `
                    <div style="padding:12px;color:#b00;font-weight:600;">
                        Nenhum tipo cadastrado/ativo no banco. Clique em <b>Novo tipo</b>.
                    </div>
                `;
                return;
            }

            tiposGrid.innerHTML = list.map(cardTemplate).join("");
            enableDnD();
        } catch (e) {
            console.error(e);
            tiposGrid.innerHTML = `
                <div style="padding:12px;color:#b00;font-weight:600;">
                    Falha ao carregar tipos: ${escapeHtml(e.message)}
                </div>
            `;
        }
    }

    async function loadTypesForNewTicket() {
        const select = document.getElementById("novoChamadoTipo");
        if (!select) return;

        setSelectLoading(select, "Carregando tipos...");

        try {
            const data = await apiFetch("GET");
            const list = Array.isArray(data.data) ? data.data : [];

            populateSelect(
                select,
                list,
                "Selecione o tipo",
                (item) => ({
                    value: item.id,
                    label: item.name || `Tipo #${item.id}`
                })
            );
        } catch (err) {
            console.error(err);
            setSelectLoading(select, "Erro ao carregar tipos");
        }
    }

    async function loadMotivosForNewTicket(typeId) {
        const select = document.getElementById("novoChamadoMotivo");
        if (!select) return;

        if (!typeId) {
            select.innerHTML = `<option value="">Selecione o motivo</option>`;
            return;
        }

        setSelectLoading(select, "Carregando motivos...");

        try {
            const data = await fetchJson(`includes/api/tipos_chamado/ticket_types_motivos_get.php?id=${encodeURIComponent(typeId)}`);
            const list = Array.isArray(data.motivos)
                ? data.motivos
                : (Array.isArray(data.data) ? data.data : []);

            populateSelect(
                select,
                list,
                "Selecione o motivo",
                (item) => ({
                    value: item.id,
                    label: item.label || item.name || `Motivo #${item.id}`
                })
            );
        } catch (err) {
            console.error(err);
            setSelectLoading(select, "Erro ao carregar motivos");
        }
    }

    async function saveOrder() {
        if (!tiposGrid) return;
        const order = [...tiposGrid.querySelectorAll(".produto-card[data-id]")]
            .map((card) => card.getAttribute("data-id"));

        try {
            await apiFetch("POST", { action: "reorder", order });
        } catch (e) {
            console.error("Falha ao salvar ordem:", e);
        }
    }

    /* =========================
       MODAL TIPO
    ========================== */
    const modal = document.getElementById("modalTipo");
    const backdrop = document.getElementById("modalTipoBackdrop");
    const btnClose = document.getElementById("modalTipoClose");
    const btnCancel = document.getElementById("modalTipoCancel");
    const btnSave = document.getElementById("modalTipoSave");
    const btnAddTipo = document.getElementById("btnAddTipo");

    const inputNome = document.getElementById("tipoNome");
    const inputIcon = document.getElementById("tipoIcon");
    const inputColor = document.getElementById("tipoColor");
    const inputColorText = document.getElementById("tipoColorText");
    const tipoVisibilityMode = document.getElementById("tipoVisibilityMode");
    const tipoVisibilityGroups = document.getElementById("tipoVisibilityGroups");
    const tipoVisibilityGroupsRow = document.getElementById("tipoVisibilityGroupsRow");
    const tipoVisibilityUsers = document.getElementById("tipoVisibilityUsers");
    const tipoVisibilityUsersRow = document.getElementById("tipoVisibilityUsersRow");
    const iconPreview = document.getElementById("tipoIconPreview");
    const modalError = document.getElementById("modalTipoError");
    const iconSuggestions = document.getElementById("iconSuggestions");

    const tipoDescription      = document.getElementById("tipoDescription");
    const tipoResponsibleGroup = document.getElementById("tipoResponsibleGroup");
    const tipoFormType         = document.getElementById("tipoFormType");
    const tipoDynamicFormRow   = document.getElementById("tipoDynamicFormRow");
    const tipoDynamicForm      = document.getElementById("tipoDynamicForm");
    const tipoAllowConfidential = document.getElementById("tipoAllowConfidential");

    const btnAddMotivoTipo = document.getElementById("btnAddMotivoTipo");
    const motivosTipoList = document.getElementById("motivosTipoList");
    const motivosSection = document.getElementById("motivosSection");
    const modalTipoTitle = document.getElementById("modalTipoTitle");

    let editingTypeId = null;

    function setError(msg) {
        if (!modalError) return;
        modalError.textContent = msg;
        modalError.style.display = "block";
    }

    function clearError() {
        if (!modalError) return;
        modalError.textContent = "";
        modalError.style.display = "none";
    }

    function updateTipoPreview() {
        const icon = normalizeIcon(inputIcon?.value || "help") || "help";
        const color = normalizeColor(inputColor?.value || inputColorText?.value || "#6c757d");

        if (inputIcon) inputIcon.value = icon;
        if (inputColor) inputColor.value = color;
        if (inputColorText) inputColorText.value = color;

        if (iconPreview) {
            iconPreview.textContent = icon;
            iconPreview.style.color = color;
        }
    }

    function resetModalFields() {
        clearError();

        if (inputNome) inputNome.value = "";
        if (inputIcon) inputIcon.value = "help";
        if (inputColor) inputColor.value = "#6c757d";
        if (inputColorText) inputColorText.value = "#6c757d";
        if (tipoVisibilityMode) tipoVisibilityMode.value = "all";
        if (tipoVisibilityGroups) tipoVisibilityGroups.value = "";
        if (tipoVisibilityUsers) tipoVisibilityUsers.value = "";
        if (tipoDescription) tipoDescription.value = "";
        if (tipoResponsibleGroup) tipoResponsibleGroup.value = "";
        if (tipoFormType) tipoFormType.value = "standard";
        if (tipoDynamicFormRow) tipoDynamicFormRow.style.display = "none";
        if (tipoDynamicForm) tipoDynamicForm.innerHTML = '<option value="">Selecione o formulário...</option>';
        if (tipoAllowConfidential) tipoAllowConfidential.checked = true;
        if (motivosTipoList) motivosTipoList.innerHTML = "";

        updateTipoPreview();
        updateTipoVisibilityState();
        ensureVisible(motivosSection);
    }

    function updateTipoVisibilityState() {
        const groupsOnly = tipoVisibilityMode?.value === "groups";
        const usersOnly = tipoVisibilityMode?.value === "users";
        const mixed = tipoVisibilityMode?.value === "groups_users";
        const showGroups = groupsOnly || mixed;
        const showUsers = usersOnly || mixed;
        if (tipoVisibilityGroupsRow) tipoVisibilityGroupsRow.style.display = showGroups ? "block" : "none";
        if (tipoVisibilityGroups) tipoVisibilityGroups.disabled = !showGroups;
        if (tipoVisibilityUsersRow) tipoVisibilityUsersRow.style.display = showUsers ? "block" : "none";
        if (tipoVisibilityUsers) tipoVisibilityUsers.disabled = !showUsers;
    }

    function openModalBase(titleText) {
        if (modalTipoTitle) modalTipoTitle.textContent = titleText;

        ensureVisible(motivosSection);

        modal?.classList.add("is-open");
        backdrop?.classList.add("is-open");
        modal?.setAttribute("aria-hidden", "false");
        backdrop?.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");

        setTimeout(() => inputNome?.focus({ preventScroll: true }), 0);
    }

    function closeModal() {
        modal?.classList.remove("is-open");
        backdrop?.classList.remove("is-open");
        modal?.setAttribute("aria-hidden", "true");
        backdrop?.setAttribute("aria-hidden", "true");
        document.body.classList.remove("modal-open");
        editingTypeId = null;
    }

    function addMotivoRowTipo(value = "", id = null) {
        if (!motivosTipoList) return;

        ensureVisible(motivosSection);

        const motivoId = id || uid();
        const row = document.createElement("div");
        row.className = "motivo-row";
        row.innerHTML = `
            <input type="text" placeholder="Ex: Reset de senha" data-motivo-id="${motivoId}" value="${escapeHtml(value)}" />
            <button type="button" class="btn-danger" data-del>Excluir</button>
        `;

        row.querySelector("[data-del]")?.addEventListener("click", () => row.remove());
        motivosTipoList.appendChild(row);

        const input = row.querySelector("input");
        requestAnimationFrame(() => {
            input?.focus({ preventScroll: true });
            const scroller = modal?.querySelector(".modal-body") || modal;
            if (scroller) scroller.scrollTop = scroller.scrollHeight;
        });
    }

    function collectMotivosTipo() {
        if (!motivosTipoList) return [];

        return [...motivosTipoList.querySelectorAll("input[data-motivo-id]")]
            .map((input) => ({
                id: input.dataset.motivoId,
                label: (input.value || "").trim()
            }))
            .filter((item) => item.label.length > 0);
    }

    function openModalCreate() {
        editingTypeId = null;
        resetModalFields();
        openModalBase("Novo tipo");
        addMotivoRowTipo();
    }

    async function openModalEdit(typeId, currentName = "", currentIcon = "help", currentColor = "#6c757d", visibilityMode = "all", visibilityGroups = "", visibilityUsers = "", description = "", responsibleGroup = "", formType = "standard", dynamicFormId = 0, allowConfidential = true) {
        editingTypeId = Number(typeId) || null;
        resetModalFields();

        if (inputNome) inputNome.value = String(currentName || "");

        const iconNorm = normalizeIcon(currentIcon || "help") || "help";
        const colorNorm = normalizeColor(currentColor || "#6c757d");

        if (inputIcon) inputIcon.value = iconNorm;
        if (inputColor) inputColor.value = colorNorm;
        if (inputColorText) inputColorText.value = colorNorm;
        if (tipoVisibilityMode) tipoVisibilityMode.value = ["groups", "users", "groups_users"].includes(visibilityMode) ? visibilityMode : "all";
        if (tipoVisibilityGroups) tipoVisibilityGroups.value = visibilityGroups || "";
        if (tipoVisibilityUsers) tipoVisibilityUsers.value = visibilityUsers || "";
        if (tipoDescription) tipoDescription.value = String(description || "");
        if (tipoResponsibleGroup) tipoResponsibleGroup.value = String(responsibleGroup || "");
        const validFormType = ["standard", "dynamic", "novo_usuario"].includes(formType) ? formType : "standard";
        if (tipoFormType) tipoFormType.value = validFormType;
        if (tipoAllowConfidential) tipoAllowConfidential.checked = allowConfidential !== false && String(allowConfidential) !== "0";

        updateTipoPreview();
        updateTipoVisibilityState();
        updateTipoFormTypeState();
        if (validFormType === "dynamic") {
            await loadDynamicFormsList(Number(dynamicFormId) || 0);
        }
        openModalBase("Editar tipo");

        try {
            const res = await fetch(`includes/api/tipos_chamado/ticket_types_motivos_get.php?id=${encodeURIComponent(editingTypeId)}`, {
                credentials: "same-origin",
                cache: "no-store",
            });

            const data = await res.json().catch(() => ({}));

            if (!isOkResponse(res.ok, data)) {
                throw new Error(getErrMsg(data, "Falha ao carregar motivos."));
            }

            const motivos = Array.isArray(data.motivos)
                ? data.motivos
                : Array.isArray(data.data)
                    ? data.data
                    : [];

            if (motivos.length === 0) {
                addMotivoRowTipo();
            } else {
                motivos.forEach((m) => addMotivoRowTipo(m.label ?? m.name ?? "", m.id ?? null));
            }
        } catch (err) {
            console.error(err);
            setError(err.message || "Não consegui carregar os motivos desse tipo.");
            addMotivoRowTipo();
        }
    }

    inputIcon?.addEventListener("input", () => {
        updateTipoPreview();
        clearError();
    });

    inputNome?.addEventListener("input", clearError);

    inputColor?.addEventListener("input", () => {
        if (inputColorText) inputColorText.value = inputColor.value;
        updateTipoPreview();
        clearError();
    });

    inputColorText?.addEventListener("input", () => {
        const color = normalizeColor(inputColorText.value);
        if (inputColor) inputColor.value = color;
        updateTipoPreview();
        clearError();
    });

    tipoVisibilityMode?.addEventListener("change", updateTipoVisibilityState);

    function updateTipoFormTypeState() {
        const isDynamic = tipoFormType?.value === "dynamic";
        if (tipoDynamicFormRow) tipoDynamicFormRow.style.display = isDynamic ? "block" : "none";
        if (tipoDynamicForm) tipoDynamicForm.disabled = !isDynamic;
        if (isDynamic && tipoDynamicForm?.options.length <= 1) {
            loadDynamicFormsList(0);
        }
    }

    async function loadDynamicFormsList(selectedId = 0) {
        if (!tipoDynamicForm) return;
        try {
            const res = await fetch("includes/api/tipos_chamado/ticket_types_forms_list.php", {
                credentials: "same-origin",
                cache: "no-store"
            });
            const data = await res.json().catch(() => ({}));
            const forms = Array.isArray(data.data) ? data.data : [];
            tipoDynamicForm.innerHTML = '<option value="">Selecione o formulário...</option>'
                + forms.map(f => `<option value="${escapeHtml(String(f.id))}"${parseInt(f.id) === selectedId ? ' selected' : ''}>${escapeHtml(f.name)}</option>`).join('');
        } catch (err) {
            console.error("Erro ao carregar formulários:", err);
            tipoDynamicForm.innerHTML = '<option value="">Erro ao carregar formulários</option>';
        }
    }

    tipoFormType?.addEventListener("change", updateTipoFormTypeState);

    iconSuggestions?.addEventListener("click", (e) => {
        const chip = e.target.closest(".chip[data-icon]");
        if (!chip) return;

        const icon = chip.getAttribute("data-icon");
        if (inputIcon) inputIcon.value = icon;
        updateTipoPreview();
        clearError();
    });

    btnAddMotivoTipo?.addEventListener("click", () => addMotivoRowTipo());

    // Usa delegação de evento para garantir funcionamento independente de reordenação do DOM
    document.addEventListener("click", (e) => {
        if (e.target.closest("#btnAddTipo")) openModalCreate();
    });
    btnClose?.addEventListener("click", closeModal);
    btnCancel?.addEventListener("click", closeModal);
    // Fechamento do modal de tipos apenas pelo botão X e Cancelar — clique fora não fecha.

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && modal?.classList.contains("is-open")) {
            closeModal();
        }
    });

    modal?.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && modal.classList.contains("is-open")) {
            e.preventDefault();
            btnSave?.click();
        }
    });

    btnSave?.addEventListener("click", async () => {
        clearError();

        const name = String(inputNome?.value || "").trim();
        const icon = normalizeIcon(inputIcon?.value || "help") || "help";
        const color = normalizeColor(inputColor?.value || inputColorText?.value || "#6c757d");
        const motivos = collectMotivosTipo().map((m) => m.label);
        const visibilityModeRaw = tipoVisibilityMode?.value || "all";
        const normalizedVisibilityMode = ["groups", "users", "groups_users"].includes(visibilityModeRaw) ? visibilityModeRaw : "all";
        const visibilityGroups = String(tipoVisibilityGroups?.value || "").trim();
        const visibilityUsers = String(tipoVisibilityUsers?.value || "").trim();

        if (!name) return setError("Informe o nome do tipo.");
        if (name.length < 2) return setError("Nome muito curto.");
        if (name.length > 60) return setError("Nome muito longo (máx. 60).");
        if (normalizedVisibilityMode === "groups" && !visibilityGroups) return setError("Informe ao menos um grupo autorizado.");
        if (normalizedVisibilityMode === "users" && !visibilityUsers) return setError("Informe ao menos um usuário autorizado.");
        if (normalizedVisibilityMode === "groups_users" && !visibilityGroups && !visibilityUsers) return setError("Informe ao menos um grupo ou um usuário autorizado.");

        try {
            btnSave.disabled = true;

            const description = String(tipoDescription?.value || "").trim();
        const responsibleGroup = String(tipoResponsibleGroup?.value || "").trim();
        const formTypeValue = tipoFormType?.value || "standard";
        const normalizedFormType = ["standard", "dynamic", "novo_usuario"].includes(formTypeValue) ? formTypeValue : "standard";
        const dynamicFormIdValue = normalizedFormType === "dynamic" ? (parseInt(tipoDynamicForm?.value) || 0) : 0;
        const allowConfidentialValue = tipoAllowConfidential?.checked !== false ? 1 : 0;

        const payload = {
                name,
                icon,
                color,
                description,
                responsible_group: responsibleGroup,
                form_type: normalizedFormType,
                dynamic_form_id: dynamicFormIdValue || null,
                allow_confidential: allowConfidentialValue,
                visibility_mode: normalizedVisibilityMode,
                visibility_groups: visibilityGroups,
                visibility_users: visibilityUsers,
                motivos
            };

            let method = "POST";

            if (editingTypeId) {
                method = "PUT";
                payload.id = Number(editingTypeId);
            }

            const res = await fetch(API_URL, {
                method,
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": window.CSRF_TOKEN || ""
                },
                body: JSON.stringify(payload)
            });

            const text = await res.text();
            console.log("SAVE TIPO RESPONSE RAW:", text);

            let data = {};
            try {
                data = JSON.parse(text);
                console.log("SAVE TIPO RESPONSE JSON:", data);
            } catch {
                throw new Error("Resposta inválida do servidor: " + text);
            }

            if (!isOkResponse(res.ok, data)) {
                throw new Error(
                    data?.detail
                        ? `${getErrMsg(data, "Falha ao salvar tipo.")} | ${data.detail}`
                        : getErrMsg(data, "Falha ao salvar tipo.")
                );
            }

            showToast(`Tipo ${editingTypeId ? "atualizado" : "criado"} com sucesso!`, "success");
            closeModal();
            await loadTypes();
            await loadTypesForNewTicket();
        } catch (err) {
            console.error(err);
            setError(err.message || "Erro ao salvar.");
        } finally {
            btnSave.disabled = false;
        }
    });

    /* =========================
       MODAL MOTIVOS SEPARADO
    ========================== */
    const modalMotivos = document.getElementById("modalMotivos");
    const modalMotivosBackdrop = document.getElementById("modalMotivosBackdrop");
    const modalMotivosClose = document.getElementById("modalMotivosClose");
    const modalMotivosCancel = document.getElementById("modalMotivosCancel");
    const modalMotivosSave = document.getElementById("modalMotivosSave");
    const modalMotivosTitle = document.getElementById("modalMotivosTitle");
    const btnAddMotivo = document.getElementById("btnAddMotivo");
    const motivosList = document.getElementById("motivosList");
    const modalMotivosError = document.getElementById("modalMotivosError");

    let currentTicketTypeId = null;

    function showMotivosError(msg) {
        if (!modalMotivosError) return;
        modalMotivosError.textContent = msg;
        modalMotivosError.style.display = "block";
    }

    function hideMotivosError() {
        if (!modalMotivosError) return;
        modalMotivosError.textContent = "";
        modalMotivosError.style.display = "none";
    }

    function openModalMotivos() {
        hideMotivosError();
        modalMotivos?.classList.add("is-open");
        modalMotivosBackdrop?.classList.add("is-open");
        modalMotivos?.setAttribute("aria-hidden", "false");
        modalMotivosBackdrop?.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");
    }

    function closeModalMotivos() {
        modalMotivos?.classList.remove("is-open");
        modalMotivosBackdrop?.classList.remove("is-open");
        modalMotivos?.setAttribute("aria-hidden", "true");
        modalMotivosBackdrop?.setAttribute("aria-hidden", "true");
        document.body.classList.remove("modal-open");
        currentTicketTypeId = null;
        if (motivosList) motivosList.innerHTML = "";
        hideMotivosError();
    }

    function addMotivoRow(value = "", id = null) {
        if (!motivosList) return;

        const motivoId = id || uid();
        const row = document.createElement("div");
        row.className = "motivo-row";
        row.innerHTML = `
            <input type="text" placeholder="Ex: Reset de senha" data-motivo-id="${motivoId}" value="${escapeHtml(value)}" />
            <button type="button" class="btn-danger" data-del>Excluir</button>
        `;

        row.querySelector("[data-del]")?.addEventListener("click", () => row.remove());
        motivosList.appendChild(row);

        const input = row.querySelector("input");
        requestAnimationFrame(() => {
            input?.focus({ preventScroll: true });
            const scroller = modalMotivos?.querySelector(".modal-body") || modalMotivos;
            if (scroller) scroller.scrollTop = scroller.scrollHeight;
        });
    }

    function collectMotivos() {
        if (!motivosList) return [];

        return [...motivosList.querySelectorAll("input[data-motivo-id]")]
            .map((input) => ({
                id: input.dataset.motivoId,
                label: (input.value || "").trim()
            }))
            .filter((item) => item.label.length > 0);
    }

    btnAddMotivo?.addEventListener("click", () => addMotivoRow());
    modalMotivosClose?.addEventListener("click", closeModalMotivos);
    modalMotivosCancel?.addEventListener("click", closeModalMotivos);
    modalMotivosBackdrop?.addEventListener("click", closeModalMotivos);

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && modalMotivos?.classList.contains("is-open")) {
            closeModalMotivos();
        }
    });

    document.addEventListener("click", async (e) => {
        const btn = e.target.closest('.action-btn[data-action="motivos"]');
        if (!btn) return;

        const card = btn.closest(".produto-card");
        if (!card) return;

        currentTicketTypeId = card.getAttribute("data-id") || card.dataset.id;
        const label = card.getAttribute("data-label") || card.dataset.label || "Tipo";

        if (modalMotivosTitle) {
            modalMotivosTitle.textContent = `Motivos do tipo: ${label}`;
        }

        if (motivosList) motivosList.innerHTML = "";
        openModalMotivos();

        try {
            const res = await fetch(`includes/api/tipos_chamado/ticket_types_motivos_get.php?id=${encodeURIComponent(currentTicketTypeId)}`, {
                credentials: "same-origin",
                cache: "no-store"
            });

            const data = await res.json().catch(() => ({}));

            if (!isOkResponse(res.ok, data)) {
                throw new Error(getErrMsg(data, "Falha ao carregar motivos."));
            }

            const motivos = Array.isArray(data.motivos)
                ? data.motivos
                : Array.isArray(data.data)
                    ? data.data
                    : [];

            if (motivos.length === 0) {
                addMotivoRow();
            } else {
                motivos.forEach((m) => addMotivoRow(m.label ?? m.name ?? "", m.id ?? null));
            }
        } catch (err) {
            showMotivosError(err.message || "Erro ao carregar motivos.");
            addMotivoRow();
        }
    });

    modalMotivosSave?.addEventListener("click", async () => {
        const motivos = collectMotivos().map((m) => m.label);

        if (!currentTicketTypeId) {
            return showMotivosError("Tipo inválido.");
        }

        try {
            modalMotivosSave.disabled = true;

            const res = await fetch("includes/api/tipos_chamado/ticket_types_motivos_save.php", {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    ticket_type_id: Number(currentTicketTypeId),
                    motivos
                })
            });

            const text = await res.text();
            let data = {};

            try {
                data = JSON.parse(text);
            } catch {
                throw new Error("Resposta inválida do servidor.");
            }

            if (!isOkResponse(res.ok, data)) {
                throw new Error(getErrMsg(data, "Erro ao salvar motivos."));
            }

            showToast("Motivos salvos com sucesso!", "success");
            closeModalMotivos();
            await loadTypes();
        } catch (err) {
            console.error(err);
            showMotivosError(err.message || "Erro ao salvar motivos.");
        } finally {
            modalMotivosSave.disabled = false;
        }
    });

    /* =========================
       EDITAR / EXCLUIR TIPOS
    ========================== */
    tiposGrid?.addEventListener("click", async (e) => {
        const actionBtn = e.target.closest("[data-action]");
        const card = e.target.closest(".produto-card");
        if (!card || !actionBtn) return;

        const id = Number(card.getAttribute("data-id"));
        const nomeAtual = card.querySelector(".produto-label")?.textContent?.trim() || "";
        const action = actionBtn.getAttribute("data-action");

        e.preventDefault();
        e.stopPropagation();

        if (action === "edit") {
            const currentName = card.getAttribute("data-label") || nomeAtual;
            const currentIcon = card.getAttribute("data-icon") || card.querySelector(".icon-large")?.textContent?.trim() || "help";
            const currentColor = card.getAttribute("data-color") || "#6c757d";
            const visibilityMode = card.getAttribute("data-visibility-mode") || "all";
            const visibilityGroups = card.getAttribute("data-visibility-groups") || "";
            const visibilityUsers = card.getAttribute("data-visibility-users") || "";
            const description = card.getAttribute("data-description") || "";
            const responsibleGroup = card.getAttribute("data-responsible-group") || "";
            const formType = card.getAttribute("data-form-type") || "standard";
            const dynamicFormId = parseInt(card.getAttribute("data-dynamic-form-id")) || 0;
            const allowConfidential = card.getAttribute("data-allow-confidential") !== "0";
            await openModalEdit(id, currentName, currentIcon, currentColor, visibilityMode, visibilityGroups, visibilityUsers, description, responsibleGroup, formType, dynamicFormId, allowConfidential);
            return;
        }

        if (action === "delete") {
            const soft = await adminConfirm({
                icon: "visibility_off",
                title: "Desativar tipo",
                message: `Deseja desativar "${nomeAtual}"?`,
                detail: "O tipo deixa de aparecer para novas solicitações, mas o histórico permanece preservado.",
                confirmText: "Desativar",
                cancelText: "Apagar permanente"
            });
            if (soft) {
                try {
                    const resp = await apiFetch("DELETE", { id });
                    showToast(resp.message || "Tipo desativado.", "success");
                    await loadTypes();
                    await loadTypesForNewTicket();
                } catch (e2) {
                    showToast("Erro: " + e2.message, "error");
                }
                return;
            }

            const hard = await adminConfirm({
                icon: "delete_forever",
                title: "Apagar permanentemente",
                message: `Apagar permanentemente "${nomeAtual}"?`,
                detail: "Ação irreversível. Use apenas quando tiver certeza de que o tipo não deve permanecer nem como inativo.",
                confirmText: "Apagar",
                cancelText: "Cancelar"
            });
            if (!hard) return;

            try {
                const resp = await apiFetch("DELETE", { id, hard: true });
                showToast(resp.message || "Tipo apagado.", "success");
                await loadTypes();
                await loadTypesForNewTicket();
            } catch (e2) {
                showToast("Erro: " + e2.message, "error");
            }
        }
    });

    /* =========================
       MODAL NOVO CHAMADO PELA T.I
    ========================== */
    const modalNovoChamado = document.getElementById("modalNovoChamado");
    const modalNovoChamadoBackdrop = document.getElementById("modalNovoChamadoBackdrop");
    const modalNovoChamadoClose = document.getElementById("modalNovoChamadoClose");
    const modalNovoChamadoCancel = document.getElementById("modalNovoChamadoCancel");
    const modalNovoChamadoSave = document.getElementById("modalNovoChamadoSave");

    const btnNovoChamadoTI = document.getElementById("btnNovoChamadoTI");
    const btnNovoChamadoTIEmpty = document.getElementById("btnNovoChamadoTIEmpty");

    const novoChamadoSolicitante = document.getElementById("novoChamadoSolicitante");
    const novoChamadoSolicitanteBusca = document.getElementById("novoChamadoSolicitanteBusca");
    const novoChamadoSolicitanteResultados = document.getElementById("novoChamadoSolicitanteResultados");

    const novoChamadoTipo = document.getElementById("novoChamadoTipo");
    const novoChamadoMotivo = document.getElementById("novoChamadoMotivo");
    const novoChamadoTitulo = document.getElementById("novoChamadoTitulo");
    const novoChamadoDescricao = document.getElementById("novoChamadoDescricao");
    const novoChamadoPrioridade = document.getElementById("novoChamadoPrioridade");
    const novoChamadoTecnico = document.getElementById("novoChamadoTecnico");
    const modalNovoChamadoError = document.getElementById("modalNovoChamadoError");

    let solicitanteBuscaTimeout = null;

    function showNovoChamadoError(msg) {
        if (!modalNovoChamadoError) return;
        modalNovoChamadoError.textContent = msg;
        modalNovoChamadoError.style.display = "block";
    }

    function hideNovoChamadoError() {
        if (!modalNovoChamadoError) return;
        modalNovoChamadoError.textContent = "";
        modalNovoChamadoError.style.display = "none";
    }

    function limparResultadosSolicitante() {
        if (!novoChamadoSolicitanteResultados) return;
        novoChamadoSolicitanteResultados.innerHTML = "";
        novoChamadoSolicitanteResultados.style.display = "none";
    }

    function renderResultadosSolicitante(items) {
        if (!novoChamadoSolicitanteResultados) return;

        if (!Array.isArray(items) || items.length === 0) {
            novoChamadoSolicitanteResultados.innerHTML = `
                <div class="autocomplete-empty">Nenhum usuário encontrado.</div>
            `;
            novoChamadoSolicitanteResultados.style.display = "block";
            return;
        }

        novoChamadoSolicitanteResultados.innerHTML = items.map(item => `
            <div class="autocomplete-item"
                 data-id="${escapeHtml(item.id)}"
                 data-nome="${escapeHtml(item.nome || '')}"
                 data-email="${escapeHtml(item.email || '')}"
                 data-usuario="${escapeHtml(item.usuario || '')}">
                <div class="autocomplete-name">${escapeHtml(item.nome || 'Sem nome')}</div>
                <div class="autocomplete-meta">
                    ${escapeHtml(item.usuario || '-')} • ${escapeHtml(item.email || '-')}
                </div>
            </div>
        `).join("");

        novoChamadoSolicitanteResultados.style.display = "block";
    }

    async function buscarSolicitantes(query) {
        try {
            const response = await fetch(`includes/api/usuarios/admin_search_users.php?q=${encodeURIComponent(query)}`, {
                credentials: "same-origin",
                cache: "no-store"
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                throw new Error(data.message || "Erro ao buscar usuários.");
            }

            renderResultadosSolicitante(data.items || []);
        } catch (error) {
            console.error(error);
            if (novoChamadoSolicitanteResultados) {
                novoChamadoSolicitanteResultados.innerHTML = `
                    <div class="autocomplete-empty">Erro ao buscar usuários.</div>
                `;
                novoChamadoSolicitanteResultados.style.display = "block";
            }
        }
    }

    function resetNovoChamadoForm() {
        hideNovoChamadoError();

        if (novoChamadoSolicitante) novoChamadoSolicitante.value = "";
        if (novoChamadoSolicitanteBusca) novoChamadoSolicitanteBusca.value = "";
        limparResultadosSolicitante();

        if (novoChamadoTipo) novoChamadoTipo.value = "";
        if (novoChamadoMotivo) novoChamadoMotivo.innerHTML = `<option value="">Selecione o motivo</option>`;
        if (novoChamadoTitulo) novoChamadoTitulo.value = "";
        if (novoChamadoDescricao) novoChamadoDescricao.value = "";
        if (novoChamadoPrioridade) novoChamadoPrioridade.value = "media";
        if (novoChamadoTecnico) novoChamadoTecnico.value = "";
    }

    async function loadTecnicos() {
        if (!novoChamadoTecnico) return;

        setSelectLoading(novoChamadoTecnico, "Carregando técnicos...");

        try {
            const data = await fetchJson("includes/api/chamados/admin_list_technicians.php");
            const list = Array.isArray(data.items)
                ? data.items
                : (Array.isArray(data.data) ? data.data : []);

            populateSelect(
                novoChamadoTecnico,
                list,
                "Selecionar depois",
                (item) => ({
                    value: item.id,
                    label: item.nome || item.name || item.usuario || `Técnico #${item.id}`
                })
            );
        } catch (err) {
            console.error(err);
            if (novoChamadoTecnico) {
                novoChamadoTecnico.innerHTML = `<option value="">Selecionar depois</option>`;
            }
        }
    }

    async function openNovoChamadoModal() {
        resetNovoChamadoForm();

        modalNovoChamado?.classList.add("is-open");
        modalNovoChamadoBackdrop?.classList.add("is-open");
        modalNovoChamado?.setAttribute("aria-hidden", "false");
        modalNovoChamadoBackdrop?.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");

        await Promise.all([
            loadTypesForNewTicket(),
            loadTecnicos()
        ]);

        setTimeout(() => novoChamadoSolicitanteBusca?.focus({ preventScroll: true }), 0);
    }

    function closeNovoChamadoModal() {
        modalNovoChamado?.classList.remove("is-open");
        modalNovoChamadoBackdrop?.classList.remove("is-open");
        modalNovoChamado?.setAttribute("aria-hidden", "true");
        modalNovoChamadoBackdrop?.setAttribute("aria-hidden", "true");
        document.body.classList.remove("modal-open");
        resetNovoChamadoForm();
    }

    btnNovoChamadoTI?.addEventListener("click", openNovoChamadoModal);
    btnNovoChamadoTIEmpty?.addEventListener("click", openNovoChamadoModal);
    modalNovoChamadoClose?.addEventListener("click", closeNovoChamadoModal);
    modalNovoChamadoCancel?.addEventListener("click", closeNovoChamadoModal);
    modalNovoChamadoBackdrop?.addEventListener("click", closeNovoChamadoModal);

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && modalNovoChamado?.classList.contains("is-open")) {
            closeNovoChamadoModal();
        }
    });

    novoChamadoSolicitanteBusca?.addEventListener("input", () => {
        const query = novoChamadoSolicitanteBusca.value.trim();

        if (novoChamadoSolicitante) {
            novoChamadoSolicitante.value = "";
        }

        clearTimeout(solicitanteBuscaTimeout);

        if (query.length < 2) {
            limparResultadosSolicitante();
            return;
        }

        solicitanteBuscaTimeout = setTimeout(() => {
            buscarSolicitantes(query);
        }, 250);
    });

    novoChamadoSolicitanteResultados?.addEventListener("click", (e) => {
        const item = e.target.closest(".autocomplete-item");
        if (!item) return;

        const id = item.dataset.id || "";
        const nome = item.dataset.nome || "";
        const usuario = item.dataset.usuario || "";

        if (novoChamadoSolicitante) {
            novoChamadoSolicitante.value = id;
        }

        if (novoChamadoSolicitanteBusca) {
            novoChamadoSolicitanteBusca.value = `${nome} (${usuario})`;
        }

        limparResultadosSolicitante();
    });

    document.addEventListener("click", (e) => {
        const inside = e.target.closest(".autocomplete-wrap");
        if (!inside) {
            limparResultadosSolicitante();
        }
    });

    novoChamadoTipo?.addEventListener("change", async () => {
        const typeId = String(novoChamadoTipo.value || "").trim();
        await loadMotivosForNewTicket(typeId);
    });

    modalNovoChamadoSave?.addEventListener("click", async () => {
        hideNovoChamadoError();

        const payload = {
            solicitante_id: String(novoChamadoSolicitante?.value || "").trim(),
            ticket_type_id: String(novoChamadoTipo?.value || "").trim(),
            ticket_motive_id: String(novoChamadoMotivo?.value || "").trim(),
            assunto: String(novoChamadoTitulo?.value || "").trim(),
            descricao: String(novoChamadoDescricao?.value || "").trim(),
            prioridade: String(novoChamadoPrioridade?.value || "media").trim(),
            atendente_id: String(novoChamadoTecnico?.value || "").trim()
        };

        if (!payload.solicitante_id) {
            return showNovoChamadoError("Selecione o solicitante.");
        }

        if (!payload.ticket_type_id) {
            return showNovoChamadoError("Selecione o tipo do chamado.");
        }

        if (!payload.assunto) {
            return showNovoChamadoError("Informe o título do chamado.");
        }

        if (!payload.descricao) {
            return showNovoChamadoError("Informe a descrição do chamado.");
        }

        try {
            modalNovoChamadoSave.disabled = true;

            const response = await fetch("includes/api/chamados/admin_create_ticket.php", {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": window.CSRF_TOKEN || ""
                },
                body: JSON.stringify(payload)
            });

            const text = await response.text();
            let data = {};

            try {
                data = JSON.parse(text);
            } catch {
                throw new Error("Resposta inválida do servidor.");
            }

            if (!response.ok || (!data.ok && !data.success)) {
                throw new Error(getErrMsg(data, "Erro ao criar chamado."));
            }

            showToast(data.message || "Chamado criado com sucesso!", "success");
            closeNovoChamadoModal();
            await loadAssignedTickets();
        } catch (error) {
            console.error(error);
            showNovoChamadoError(error.message || "Erro ao criar chamado.");
        } finally {
            modalNovoChamadoSave.disabled = false;
        }
    });

    /* =========================
       LISTA - ATRIBUIR CHAMADO
    ========================== */
    const assignTotal = document.getElementById("assignTotal");
    const assignPendentes = document.getElementById("assignPendentes");
    const assignConcluidos = document.getElementById("assignConcluidos");
    const assignTecnicos = document.getElementById("assignTecnicos");
    const assignTableCount = document.getElementById("assignTableCount");
    const atribuirChamadoTableBody = document.getElementById("atribuirChamadoTableBody");
    const assignSearch = document.getElementById("assignSearch");
    const assignStatusFilter = document.getElementById("assignStatusFilter");

    let allAssignedTickets = [];

    function badgeStatusClass(status) {
        const s = String(status || "").toLowerCase();

        if (s === "concluido") return "lida";
        if (s === "em_andamento") return "em-andamento";
        return "nao-lida";
    }

    function renderAssignedTicketsTable(items) {
        if (!atribuirChamadoTableBody) return;

        if (!Array.isArray(items) || items.length === 0) {
            atribuirChamadoTableBody.innerHTML = `
                <tr>
                    <td colspan="8">
                        <div class="assign-empty-state">
                            <span class="material-symbols-outlined">assignment_late</span>
                            <h4>Nenhum chamado encontrado</h4>
                            <p>
                                Não há chamados para exibir com os filtros atuais.
                            </p>
                            <button class="btn-add-type" id="btnNovoChamadoTIEmptyRender" type="button">
                                <span class="material-symbols-outlined">add_task</span>
                                Criar primeiro chamado
                            </button>
                        </div>
                    </td>
                </tr>
            `;

            const btnDynamic = document.getElementById("btnNovoChamadoTIEmptyRender");
            btnDynamic?.addEventListener("click", openNovoChamadoModal);
            return;
        }

        atribuirChamadoTableBody.innerHTML = items.map(item => {
            const restrito = !!item.restrito;
            const sigiloso = !!item.sigiloso;
            const titulo = sigiloso
                ? `<span class="assign-confidential-title"><span class="material-symbols-outlined">lock</span>${escapeHtml(item.titulo)}</span>`
                : escapeHtml(item.titulo);
            const actionButtons = restrito
                ? `<span class="assign-restricted-note">Restrito</span>`
                : `
                    <button class="action-btn view" title="Abrir chamado" type="button" data-id="${escapeHtml(item.id)}">
                        <span class="material-symbols-outlined">visibility</span>
                    </button>

                    <button class="action-btn transfer" title="Transferir técnico" type="button" data-id="${escapeHtml(item.id)}">
                        <span class="material-symbols-outlined">swap_horiz</span>
                    </button>

                    <button class="action-btn delete" title="Excluir chamado" type="button" data-id="${escapeHtml(item.id)}">
                        <span class="material-symbols-outlined">delete</span>
                    </button>
                `;

            return `
            <tr data-id="${escapeHtml(item.id)}" class="${restrito ? "assign-row-restricted" : ""}">
                <td>${escapeHtml(item.id)}</td>
                <td>${escapeHtml(item.solicitante)}</td>
                <td>${escapeHtml(item.tipo)}</td>
                <td>${titulo}</td>
                <td>${escapeHtml(item.tecnico)}</td>
                <td>
                    <span class="badge-status ${badgeStatusClass(item.status)}">
                        ${escapeHtml(item.status_label)}
                    </span>
                </td>
                <td>${escapeHtml(item.data)}</td>
                <td class="td-actions">
                    ${actionButtons}
                </td>
            </tr>
        `;
        }).join("");
    }

    function applyAssignedTicketsFilters() {
        const term = String(assignSearch?.value || "").trim().toLowerCase();
        const status = String(assignStatusFilter?.value || "").trim().toLowerCase();

        let filtered = [...allAssignedTickets];

        if (term) {
            filtered = filtered.filter(item =>
                String(item.id).includes(term) ||
                String(item.solicitante || "").toLowerCase().includes(term) ||
                String(item.tipo || "").toLowerCase().includes(term) ||
                String(item.titulo || "").toLowerCase().includes(term) ||
                String(item.tecnico || "").toLowerCase().includes(term)
            );
        }

        if (status) {
            filtered = filtered.filter(item => String(item.status || "").toLowerCase() === status);
        }

        if (assignTableCount) {
            assignTableCount.textContent = `${filtered.length} registro${filtered.length === 1 ? "" : "s"}`;
        }

        renderAssignedTicketsTable(filtered);
    }

    async function loadAssignedTickets() {
        try {
            const response = await fetch("includes/api/chamados/admin_assigned_tickets_list.php", {
                credentials: "same-origin",
                cache: "no-store"
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                throw new Error(data.message || "Erro ao carregar chamados.");
            }

            allAssignedTickets = Array.isArray(data.items) ? data.items : [];

            if (assignTotal) assignTotal.textContent = String(data.summary?.total ?? 0);
            if (assignPendentes) assignPendentes.textContent = String(data.summary?.pendentes ?? 0);
            if (assignConcluidos) assignConcluidos.textContent = String(data.summary?.concluidos ?? 0);
            if (assignTecnicos) assignTecnicos.textContent = String(data.summary?.tecnicos ?? 0);

            applyAssignedTicketsFilters();
        } catch (error) {
            console.error("Erro ao carregar lista de chamados:", error);

            if (atribuirChamadoTableBody) {
                atribuirChamadoTableBody.innerHTML = `
                    <tr>
                        <td colspan="8">
                            <div class="assign-empty-state">
                                <span class="material-symbols-outlined">error</span>
                                <h4>Erro ao carregar chamados</h4>
                                <p>${escapeHtml(error.message || "Não foi possível carregar a lista.")}</p>
                            </div>
                        </td>
                    </tr>
                `;
            }
        }
    }

    assignSearch?.addEventListener("input", applyAssignedTicketsFilters);
    assignStatusFilter?.addEventListener("change", applyAssignedTicketsFilters);

    /* =========================
       TRANSFERIR CHAMADO
    ========================== */
    document.addEventListener("click", async function (e) {
        const btn = e.target.closest(".action-btn.transfer");
        if (!btn) return;

        const id = btn.dataset.id;
        if (!id) return;

        const tecnico = prompt("ID do técnico para transferir:");
        if (!tecnico) return;

        try {
            const formData = new URLSearchParams();
            formData.append("ticket_id", id);
            formData.append("tecnico_id", tecnico);
            formData.append("csrf_token", window.CSRF_TOKEN || "");

            const response = await fetch("includes/api/chamados/admin_transfer_ticket.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: formData.toString(),
                credentials: "same-origin"
            });

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.message || "Erro ao transferir chamado.");
            }

            showToast("Chamado transferido!", "success");
            loadAssignedTickets();
        } catch (err) {
            showToast(err.message || "Erro ao transferir chamado.", "error");
        }
    });

    /* =========================
       MODAL EXCLUIR CHAMADO
    ========================== */
    let deleteChamadoId = null;

    const modalDelete = document.getElementById("modalDelete");
    const modalDeleteBackdrop = document.getElementById("modalDeleteBackdrop");
    const modalDeleteClose = document.getElementById("modalDeleteClose");
    const modalDeleteCancel = document.getElementById("modalDeleteCancel");
    const modalDeleteConfirm = document.getElementById("modalDeleteConfirm");
    const modalDeleteText = document.getElementById("modalDeleteText");

    function openDeleteModal(chamadoId, texto = "Tem certeza que deseja excluir este chamado?") {
        deleteChamadoId = chamadoId;

        if (modalDeleteText) {
            modalDeleteText.textContent = texto;
        }

        modalDelete?.classList.add("is-open");
        modalDeleteBackdrop?.classList.add("is-open");
        document.body.classList.add("modal-open");
    }

    function closeDeleteModal() {
        deleteChamadoId = null;

        modalDelete?.classList.remove("is-open");
        modalDeleteBackdrop?.classList.remove("is-open");
        document.body.classList.remove("modal-open");

        if (modalDeleteConfirm) {
            modalDeleteConfirm.disabled = false;
        }
    }

    document.addEventListener("click", function (e) {
        const btn = e.target.closest(".action-btn.delete");
        if (!btn) return;

        if (btn.classList.contains("btn-delete-admin-notify")) return;
        if (btn.getAttribute("data-action") === "delete") return;

        const id = btn.dataset.id;
        if (!id) return;

        openDeleteModal(id, `Tem certeza que deseja excluir o chamado #${id}?`);
    });

    modalDeleteClose?.addEventListener("click", closeDeleteModal);
    modalDeleteCancel?.addEventListener("click", closeDeleteModal);
    modalDeleteBackdrop?.addEventListener("click", closeDeleteModal);

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && modalDelete?.classList.contains("is-open")) {
            closeDeleteModal();
        }
    });

    modalDeleteConfirm?.addEventListener("click", async function () {
        if (!deleteChamadoId) return;

        modalDeleteConfirm.disabled = true;

        try {
            const formData = new URLSearchParams();
            formData.append("id", deleteChamadoId);
            formData.append("csrf_token", window.CSRF_TOKEN || "");

            const response = await fetch("includes/api/chamados/admin_delete_ticket.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: formData.toString(),
                credentials: "same-origin"
            });

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.message || "Erro ao excluir chamado.");
            }

            closeDeleteModal();
            showToast("Chamado excluído!", "success");
            loadAssignedTickets();
        } catch (err) {
            modalDeleteConfirm.disabled = false;
            showToast(err.message || "Erro ao excluir chamado.", "error");
        }
    });

/* =========================
   AVISOS / NOTIFICAÇÕES ADMIN
========================== */
const btnNovoAviso = document.getElementById("btnNovoAviso");
const modalAviso = document.getElementById("modalAviso");
const modalAvisoBackdrop = document.getElementById("modalAvisoBackdrop");
const modalAvisoClose = document.getElementById("modalAvisoClose");
const modalAvisoCancel = document.getElementById("modalAvisoCancel");
const modalAvisoSave = document.getElementById("modalAvisoSave");

const avisoTipo = document.getElementById("avisoTipo");
const avisoDestino = document.getElementById("avisoDestino");
const avisoUsuarioRow = document.getElementById("avisoUsuarioRow");
const avisoUsuarioId = document.getElementById("avisoUsuarioId");
const avisoTitulo = document.getElementById("avisoTitulo");
const avisoMensagem = document.getElementById("avisoMensagem");
const modalAvisoError = document.getElementById("modalAvisoError");

const avisoImagemInput = document.getElementById("avisoImagem");
const avisoImagemPreview = document.getElementById("avisoImagemPreview");
const avisoImagemPreviewWrap = document.getElementById("avisoImagemPreviewWrap");

function showAvisoError(msg) {
    if (!modalAvisoError) return;
    modalAvisoError.textContent = msg;
    modalAvisoError.style.display = "block";
}

function hideAvisoError() {
    if (!modalAvisoError) return;
    modalAvisoError.textContent = "";
    modalAvisoError.style.display = "none";
}

function limparPreviewAvisoImagem() {
    if (avisoImagemInput) avisoImagemInput.value = "";
    if (avisoImagemPreview) avisoImagemPreview.src = "";
    if (avisoImagemPreviewWrap) avisoImagemPreviewWrap.style.display = "none";
}

function openAvisoModal() {
    hideAvisoError();

    if (modalAviso) {
        modalAviso.classList.add("is-open");
        modalAviso.setAttribute("aria-hidden", "false");
    }

    if (modalAvisoBackdrop) {
        modalAvisoBackdrop.classList.add("is-open");
        modalAvisoBackdrop.setAttribute("aria-hidden", "false");
    }

    document.body.classList.add("modal-open");

    setTimeout(() => {
        avisoTitulo?.focus({ preventScroll: true });
    }, 0);
}

function closeAvisoModal() {
    if (modalAviso) {
        modalAviso.classList.remove("is-open");
        modalAviso.setAttribute("aria-hidden", "true");
    }

    if (modalAvisoBackdrop) {
        modalAvisoBackdrop.classList.remove("is-open");
        modalAvisoBackdrop.setAttribute("aria-hidden", "true");
    }

    document.body.classList.remove("modal-open");

    if (avisoTipo) avisoTipo.value = "global";
    if (avisoDestino) avisoDestino.value = "all";
    if (avisoUsuarioId) avisoUsuarioId.value = "";
    if (avisoTitulo) avisoTitulo.value = "";
    if (avisoMensagem) avisoMensagem.value = "";
    if (avisoUsuarioRow) avisoUsuarioRow.style.display = "none";

    limparPreviewAvisoImagem();
    hideAvisoError();
}

btnNovoAviso?.addEventListener("click", openAvisoModal);
modalAvisoClose?.addEventListener("click", closeAvisoModal);
modalAvisoCancel?.addEventListener("click", closeAvisoModal);
modalAvisoBackdrop?.addEventListener("click", closeAvisoModal);

document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && modalAviso?.classList.contains("is-open")) {
        closeAvisoModal();
    }
});

avisoDestino?.addEventListener("change", function () {
    if (!avisoUsuarioRow) return;
    avisoUsuarioRow.style.display = this.value === "user" ? "block" : "none";
});

avisoImagemInput?.addEventListener("change", () => {
    const file = avisoImagemInput.files?.[0] || null;

    if (!file) {
        limparPreviewAvisoImagem();
        return;
    }

    const tiposPermitidos = ["image/jpeg", "image/png", "image/webp"];
    if (!tiposPermitidos.includes(file.type)) {
        limparPreviewAvisoImagem();
        showToast("Formato inválido. Use JPG, PNG ou WEBP.", "error");
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        limparPreviewAvisoImagem();
        showToast("A imagem deve ter no máximo 5MB.", "error");
        return;
    }

    const url = URL.createObjectURL(file);
    if (avisoImagemPreview) avisoImagemPreview.src = url;
    if (avisoImagemPreviewWrap) avisoImagemPreviewWrap.style.display = "block";

    console.log("[AVISO] imagem selecionada:", {
        name: file.name,
        type: file.type,
        size: file.size
    });
});

modalAvisoSave?.addEventListener("click", async () => {
    const tipo = String(avisoTipo?.value || "").trim();
    const destino = String(avisoDestino?.value || "").trim();
    const userId = String(avisoUsuarioId?.value || "").trim();
    const titulo = String(avisoTitulo?.value || "").trim();
    const mensagem = String(avisoMensagem?.value || "").trim();
    const imagem = avisoImagemInput?.files?.[0] || null;

    hideAvisoError();

    if (!titulo || !mensagem) {
        return showAvisoError("Preencha o título e a mensagem.");
    }

    if (destino === "user" && !userId) {
        return showAvisoError("Informe o ID do usuário.");
    }

    try {
        modalAvisoSave.disabled = true;

        const formData = new FormData();
        formData.append("tipo", tipo);
        formData.append("destino", destino);
        formData.append("titulo", titulo);
        formData.append("mensagem", mensagem);

        if (userId) {
            formData.append("user_id", userId);
        }

        if (imagem) {
            formData.append("imagem", imagem);
        }

        console.log("[AVISO] enviando...", {
            tipo,
            destino,
            userId,
            titulo,
            mensagem,
            imagem: imagem ? {
                name: imagem.name,
                type: imagem.type,
                size: imagem.size
            } : null
        });

        const response = await fetch("includes/api/notificacoes/admin_announcements_create.php", {
            method: "POST",
            headers: {
                "X-CSRF-Token": window.CSRF_TOKEN || ""
            },
            body: formData,
            credentials: "same-origin"
        });

        const text = await response.text();
        console.log("[AVISO] resposta raw:", text);

        let data = {};
        try {
            data = JSON.parse(text);
        } catch {
            throw new Error("Resposta inválida do servidor.");
        }

        if (!response.ok || !data.success) {
            throw new Error(data.message || "Erro ao enviar aviso.");
        }

        showToast("Aviso enviado com sucesso!", "success");
        closeAvisoModal();
        await loadAdminNotifications();

        if (typeof window.glpiRefreshNotify === "function") {
            window.glpiRefreshNotify();
        }
    } catch (error) {
        console.error("[AVISO] erro ao salvar:", error);
        showAvisoError(error.message || "Erro ao enviar aviso.");
    } finally {
        modalAvisoSave.disabled = false;
    }
});

async function loadAdminNotifications() {
    try {
        const response = await fetch("includes/api/notificacoes/admin_notifications_list.php", {
            credentials: "same-origin",
            cache: "no-store"
        });

        const data = await response.json();
        const tbody = document.getElementById("avisosTableBody");

        if (!tbody) return;

        if (!response.ok || !data.success || !Array.isArray(data.items) || data.items.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="empty-state">
                            <span class="material-symbols-outlined">notifications_off</span>
                            <p>Nenhum aviso cadastrado.</p>
                        </div>
                    </td>
                </tr>
            `;

            const totalEl = document.getElementById("avisosTotal");
            const naoLidosEl = document.getElementById("avisosNaoLidos");
            const lidosEl = document.getElementById("avisosLidos");
            const globaisEl = document.getElementById("avisosGlobais");

            if (totalEl) totalEl.textContent = "0";
            if (naoLidosEl) naoLidosEl.textContent = "0";
            if (lidosEl) lidosEl.textContent = "0";
            if (globaisEl) globaisEl.textContent = "0";
            return;
        }

        tbody.innerHTML = data.items.map(item => `
            <tr data-id="${item.id}">
                <td><span class="badge-tipo sistema">${escapeHtml(item.tipo_label || "-")}</span></td>
                <td class="td-title">${escapeHtml(item.titulo || "-")}</td>
                <td class="td-message">
                    ${escapeHtml(item.mensagem || "-")}
                    ${item.image ? `<div style="margin-top:6px;"><small style="color:#10b981;font-weight:600;">Com imagem</small></div>` : ""}
                </td>
                <td>${escapeHtml(item.destino_label || "-")}</td>
                <td>${escapeHtml(item.data || "-")}</td>
                <td>
                    <span class="badge-status ${item.is_read ? "lida" : "nao-lida"}">
                        ${item.is_read ? "Lida" : "Não lida"}
                    </span>
                </td>
                <td>
                    <div class="table-actions">
                        <a href="#"
                           class="action-btn view btn-view-admin-notify"
                           title="Visualizar"
                           data-id="${item.id}"
                           data-tipo="${escapeHtml(item.tipo_label || "-")}"
                           data-titulo="${escapeHtml(item.titulo || "-")}"
                           data-mensagem="${escapeHtml(item.mensagem || "-")}"
                           data-destino="${escapeHtml(item.destino_label || "-")}"
                           data-data="${escapeHtml(item.data || "-")}"
                           data-status="${item.is_read ? "Lida" : "Não lida"}"
                           data-image="${escapeHtml(item.image || "")}">
                            <span class="material-icons">visibility</span>
                        </a>

                        <a href="#"
                           class="action-btn delete btn-delete-admin-notify"
                           title="Excluir"
                           data-id="${item.id}">
                            <span class="material-icons">delete</span>
                        </a>
                    </div>
                </td>
            </tr>
        `).join("");

        const totalEl = document.getElementById("avisosTotal");
        const naoLidosEl = document.getElementById("avisosNaoLidos");
        const lidosEl = document.getElementById("avisosLidos");
        const globaisEl = document.getElementById("avisosGlobais");

        if (totalEl) totalEl.textContent = String(data.summary?.total ?? 0);
        if (naoLidosEl) naoLidosEl.textContent = String(data.summary?.nao_lidos ?? 0);
        if (lidosEl) lidosEl.textContent = String(data.summary?.lidos ?? 0);
        if (globaisEl) globaisEl.textContent = String(data.summary?.globais ?? 0);
    } catch (error) {
        console.error("Erro ao carregar avisos:", error);
        showToast("Erro ao carregar avisos.", "error");
    }
}

document.addEventListener("click", async function (e) {
    const btnDelete = e.target.closest(".btn-delete-admin-notify");
    if (!btnDelete) return;

    e.preventDefault();

    const id = btnDelete.dataset.id;
    if (!id) return;

    const confirmed = await adminConfirm({
        icon: "campaign",
        title: "Excluir aviso",
        message: "Deseja excluir este aviso?",
        detail: "O aviso será removido da central de avisos para os usuários.",
        confirmText: "Excluir"
    });
    if (!confirmed) return;

    try {
        const formData = new URLSearchParams();
        formData.append("id", id);

        const response = await fetch("includes/api/notificacoes/admin_notifications_delete.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
                "X-CSRF-Token": window.CSRF_TOKEN || ""
            },
            body: formData.toString(),
            credentials: "same-origin"
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.message || "Erro ao excluir aviso.");
        }

        showToast("Aviso excluído com sucesso!", "success");
        await loadAdminNotifications();

        if (typeof window.glpiRefreshNotify === "function") {
            window.glpiRefreshNotify();
        }
    } catch (error) {
        console.error(error);
        showToast(error.message || "Erro ao excluir aviso.", "error");
    }
});

document.addEventListener("click", function (e) {
    const btnView = e.target.closest(".btn-view-admin-notify");
    if (!btnView) return;

    e.preventDefault();

    const titulo = btnView.dataset.titulo || "Aviso";
    const mensagem = btnView.dataset.mensagem || "";
    const tipo = btnView.dataset.tipo || "-";
    const destino = btnView.dataset.destino || "-";
    const data = btnView.dataset.data || "-";
    const status = btnView.dataset.status || "-";
    const image = btnView.dataset.image || "";

    console.log("[AVISO] visualizar:", { titulo, mensagem, tipo, destino, data, status, image });

    if (image) {
        window.open(image, "_blank");
        return;
    }

    showToast(`${titulo} • ${tipo} • ${destino} • ${status} • ${data}`, "info");
});

    /* =========================
       DRAG AND DROP
    ========================== */
    let draggedEl = null;

    function enableDnD() {
        if (!tiposGrid) return;

        const cards = [...tiposGrid.querySelectorAll(".produto-card")];

        cards.forEach((card) => {
            card.setAttribute("draggable", "true");

            card.addEventListener("dragstart", (e) => {
                if (e.target.closest(".admin-actions")) {
                    e.preventDefault();
                    return;
                }

                draggedEl = card;
                card.classList.add("dragging");
                e.dataTransfer.effectAllowed = "move";
            });

            card.addEventListener("dragend", async () => {
                card.classList.remove("dragging");
                draggedEl = null;
                [...tiposGrid.querySelectorAll(".drag-over")].forEach((el) => el.classList.remove("drag-over"));
                await saveOrder();
            });
        });

        tiposGrid.addEventListener("dragover", (e) => {
            e.preventDefault();
            if (!draggedEl) return;

            const afterEl = getDropAfterElement(tiposGrid, e.clientX, e.clientY);

            [...tiposGrid.querySelectorAll(".produto-card")].forEach((el) => el.classList.remove("drag-over"));

            if (afterEl) afterEl.classList.add("drag-over");

            if (!afterEl) tiposGrid.appendChild(draggedEl);
            else tiposGrid.insertBefore(draggedEl, afterEl);
        });

        tiposGrid.addEventListener("drop", (e) => {
            e.preventDefault();
            [...tiposGrid.querySelectorAll(".drag-over")].forEach((el) => el.classList.remove("drag-over"));
        });
    }

    function getDropAfterElement(container, x, y) {
        const draggableElements = [...container.querySelectorAll(".produto-card:not(.dragging)")];

        return draggableElements.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = Math.hypot(
                x - (box.left + box.width / 2),
                y - (box.top + box.height / 2)
            );

            return offset < closest.offset
                ? { offset, element: child }
                : closest;
        }, { offset: Number.POSITIVE_INFINITY, element: null }).element;
    }

    /* =========================
       INIT
    ========================== */
    if (typeof window.glpiRefreshNotify === "function") {
        window.glpiRefreshNotify();
    }
});
