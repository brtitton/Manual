document.addEventListener("DOMContentLoaded", () => {
    const AdminShared = window.AdminShared || {};
    const {
        escapeHtml,
        adminConfirm,
        showToast,
        fetchJson,
        getErrMsg,
        ensureVisible,
        setSelectLoading,
        populateSelect,
        confirmSystemUpdateKeyword,
        hideAllSections
    } = AdminShared;

    if (!fetchJson || !escapeHtml || !showToast) {
        console.error("Modulo administrativo sem helpers compartilhados:", "includes/js/admin_server_check.js");
        return;
    }

    /* =========================
       CHECK SERVIDOR
    ========================== */
    const btnRunServerCheck = document.getElementById("btnRunServerCheck");
    const btnExportDatabase = document.getElementById("btnExportDatabase");
    const btnExportDatabaseUpdate = document.getElementById("btnExportDatabaseUpdate");
    const btnExportProjectTechnical = document.getElementById("btnExportProjectTechnical");
    const btnExportProjectUpdate = document.getElementById("btnExportProjectUpdate");
    const btnExportDataTechnical = document.getElementById("btnExportDataTechnical");
    const btnAnalyzeDatabaseDiff = document.getElementById("btnAnalyzeDatabaseDiff");
    const databaseDiffProduction = document.getElementById("databaseDiffProduction");
    const databaseDiffDevelopment = document.getElementById("databaseDiffDevelopment");
    const databaseDiffResult = document.getElementById("databaseDiffResult");
    const databaseDiffProductionName = document.getElementById("databaseDiffProductionName");
    const databaseDiffDevelopmentName = document.getElementById("databaseDiffDevelopmentName");
    const technicalExportsGate = document.getElementById("technicalExportsGate");
    const technicalExportsContent = document.getElementById("technicalExportsContent");
    const technicalExportsPassword = document.getElementById("technicalExportsPassword");
    const btnUnlockTechnicalExports = document.getElementById("btnUnlockTechnicalExports");
    const btnRunDatabaseInventory = document.getElementById("btnRunDatabaseInventory");
    const databaseInventoryResult = document.getElementById("databaseInventoryResult");
    const btnGenerateSystemManifest = document.getElementById("btnGenerateSystemManifest");
    const btnLoadSystemManifest = document.getElementById("btnLoadSystemManifest");
    const btnOpenSystemUpdate = document.getElementById("btnOpenSystemUpdate");
    const btnCloseSystemUpdate = document.getElementById("btnCloseSystemUpdate");
    const btnExportDatabaseSchema = document.getElementById("btnExportDatabaseSchema");
    const btnExportUpdatePackage = document.getElementById("btnExportUpdatePackage");
    const systemUpdateCurrentSchemaStatus = document.getElementById("systemUpdateCurrentSchemaStatus");
    const systemUpdateAdvanced = document.getElementById("systemUpdateAdvanced");
    const systemUpdatePanel = document.getElementById("serverUpdatePanel");
    const systemUpdateForm = document.getElementById("systemUpdateForm");
    const systemUpdatePackageExport = document.getElementById("systemUpdatePackageExport");
    const systemUpdateResult = document.getElementById("systemUpdateResult");
    const systemUpdateDbStep = document.getElementById("systemUpdateDbStep");
    const systemUpdateDbResult = document.getElementById("systemUpdateDbResult");
    const systemUpdateSafeCycleStep = document.getElementById("systemUpdateSafeCycleStep");
    const systemUpdateSafeCycleResult = document.getElementById("systemUpdateSafeCycleResult");
    let latestDatabaseSchemaExport = null;
    const serverCheckList = document.getElementById("serverCheckList");
    const serverCheckMeta = document.getElementById("serverCheckMeta");
    const serverCheckRisks = document.getElementById("serverCheckRisks");
    const serverCheckCron = document.getElementById("serverCheckCron");
    const serverCheckExport = document.getElementById("serverCheckExport");
    const serverTechnicalProjectExport = document.getElementById("serverTechnicalProjectExport");
    const serverTechnicalDataExport = document.getElementById("serverTechnicalDataExport");
    const serverUpdateDatabaseExport = document.getElementById("serverUpdateDatabaseExport");
    const serverProjectExport = document.getElementById("serverProjectExport");
    const serverManifestExport = document.getElementById("serverManifestExport");
    const serverCheckOk = document.getElementById("serverCheckOk");
    const serverCheckWarning = document.getElementById("serverCheckWarning");
    const serverCheckError = document.getElementById("serverCheckError");
    let serverCheckLoaded = false;

    function setTechnicalExportsUnlocked(unlocked) {
        if (technicalExportsGate) {
            technicalExportsGate.hidden = Boolean(unlocked);
        }
        if (technicalExportsContent) {
            technicalExportsContent.hidden = !unlocked;
        }
        if (technicalExportsPassword && unlocked) {
            technicalExportsPassword.value = "";
        }
    }

    async function loadTechnicalExportsAccess() {
        if (!technicalExportsGate || !technicalExportsContent) return;
        try {
            const data = await fetchJson("includes/api/admin/technical_exports_access.php?action=status");
            setTechnicalExportsUnlocked(Boolean(data.unlocked));
        } catch (err) {
            setTechnicalExportsUnlocked(false);
        }
    }

    async function unlockTechnicalExports() {
        if (!technicalExportsPassword || !btnUnlockTechnicalExports) return;
        const password = technicalExportsPassword.value.trim();
        if (!password) {
            showToast("Informe a senha para liberar as exportações técnicas.", "warning");
            technicalExportsPassword.focus();
            return;
        }

        const originalHtml = btnUnlockTechnicalExports.innerHTML;
        btnUnlockTechnicalExports.disabled = true;
        btnUnlockTechnicalExports.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Validando...';

        try {
            const formData = new FormData();
            formData.append("action", "unlock");
            formData.append("password", password);
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            const data = await fetchJson("includes/api/admin/technical_exports_access.php", {
                method: "POST",
                body: formData
            });
            if (!data.success) {
                throw new Error(data.message || "Não foi possível liberar o acesso.");
            }
            setTechnicalExportsUnlocked(true);
            showToast("Exportações técnicas liberadas por 15 minutos.", "success");
        } catch (err) {
            showToast(getErrMsg(err) || "Erro ao validar senha.", "error");
            setTechnicalExportsUnlocked(false);
        } finally {
            btnUnlockTechnicalExports.disabled = false;
            btnUnlockTechnicalExports.innerHTML = originalHtml;
        }
    }

    btnUnlockTechnicalExports?.addEventListener("click", unlockTechnicalExports);
    technicalExportsPassword?.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
            unlockTechnicalExports();
        }
    });
    loadTechnicalExportsAccess();

    const systemSettingsApi = "includes/api/admin/admin_app_settings.php";
    const systemSettingsForm = document.getElementById("systemSettingsForm");
    const btnReloadSystemSettings = document.getElementById("btnReloadSystemSettings");
    const settingSessionTimeoutMinutes = document.getElementById("settingSessionTimeoutMinutes");
    const settingAppTimezone = document.getElementById("settingAppTimezone");
    const settingAppEnvironment = document.getElementById("settingAppEnvironment");
    const settingDebugConsoleMode = document.getElementById("settingDebugConsoleMode");
    const systemSettingsStatus = document.getElementById("systemSettingsStatus");
    let systemSettingsLoaded = false;

    const calendarApi = "includes/api/admin/admin_calendar_days.php";
    const calendarDayForm = document.getElementById("calendarDayForm");
    const calendarDayId = document.getElementById("calendarDayId");
    const calendarDayDate = document.getElementById("calendarDayDate");
    const calendarDayType = document.getElementById("calendarDayType");
    const calendarDayTitle = document.getElementById("calendarDayTitle");
    const calendarDayDescription = document.getElementById("calendarDayDescription");
    const calendarDayActive = document.getElementById("calendarDayActive");
    const calendarYearFilter = document.getElementById("calendarYearFilter");
    const calendarDaysTableBody = document.getElementById("calendarDaysTableBody");
    const calendarDaysCount = document.getElementById("calendarDaysCount");
    const calendarSummaryMetrics = document.getElementById("calendarSummaryMetrics");
    const calendarNextEvent = document.getElementById("calendarNextEvent");
    const btnClearCalendarDay = document.getElementById("btnClearCalendarDay");
    const btnCancelCalendarDay = document.getElementById("btnCancelCalendarDay");
    const btnCloseCalendarForm = document.getElementById("btnCloseCalendarForm");
    const btnNewCalendarDay = document.getElementById("btnNewCalendarDay");
    const calendarFormOverlay = document.getElementById("calendarFormOverlay");
    const calendarFormTitle = document.getElementById("calendarFormTitle");
    const btnRefreshCalendarDays = document.getElementById("btnRefreshCalendarDays");
    const btnSeedCalendarHolidays = document.getElementById("btnSeedCalendarHolidays");
    let calendarDaysCache = [];
    let calendarLoaded = false;

    const technicalCatalogApi = "includes/api/admin/admin_technical_catalogs.php";
    const technicalAssetForm = document.getElementById("technicalAssetForm");
    const technicalAssetId = document.getElementById("technicalAssetId");
    const technicalAssetPatrimonio = document.getElementById("technicalAssetPatrimonio");
    const technicalAssetMac = document.getElementById("technicalAssetMac");
    const technicalAssetTipo = document.getElementById("technicalAssetTipo");
    const technicalAssetDescricao = document.getElementById("technicalAssetDescricao");
    const technicalAssetAtivo = document.getElementById("technicalAssetAtivo");
    const technicalAssetCsv = document.getElementById("technicalAssetCsv");
    const technicalPointForm = document.getElementById("technicalPointForm");
    const technicalPointId = document.getElementById("technicalPointId");
    const technicalPointEstacao = document.getElementById("technicalPointEstacao");
    const technicalPointRede = document.getElementById("technicalPointRede");
    const technicalPointDescricao = document.getElementById("technicalPointDescricao");
    const technicalPointAtivo = document.getElementById("technicalPointAtivo");
    const technicalPointCsv = document.getElementById("technicalPointCsv");
    const technicalCatalogSearch = document.getElementById("technicalCatalogSearch");
    const technicalCatalogCount = document.getElementById("technicalCatalogCount");
    const technicalAssetsTableBody = document.getElementById("technicalAssetsTableBody");
    const technicalPointsTableBody = document.getElementById("technicalPointsTableBody");
    const btnClearTechnicalAsset = document.getElementById("btnClearTechnicalAsset");
    const btnClearTechnicalPoint = document.getElementById("btnClearTechnicalPoint");
    const btnCancelTechnicalAsset = document.getElementById("btnCancelTechnicalAsset");
    const btnCancelTechnicalPoint = document.getElementById("btnCancelTechnicalPoint");
    const btnCloseTechnicalAssetForm = document.getElementById("btnCloseTechnicalAssetForm");
    const btnCloseTechnicalPointForm = document.getElementById("btnCloseTechnicalPointForm");
    const btnNewTechnicalAsset = document.getElementById("btnNewTechnicalAsset");
    const btnNewTechnicalPoint = document.getElementById("btnNewTechnicalPoint");
    const btnImportTechnicalAssetCsv = document.getElementById("btnImportTechnicalAssetCsv");
    const btnImportTechnicalPointCsv = document.getElementById("btnImportTechnicalPointCsv");
    const technicalFormOverlay = document.getElementById("technicalFormOverlay");
    const technicalAssetFormTitle = document.getElementById("technicalAssetFormTitle");
    const technicalPointFormTitle = document.getElementById("technicalPointFormTitle");
    const btnRefreshTechnicalCatalogs = document.getElementById("btnRefreshTechnicalCatalogs");
    let technicalCatalogsLoaded = false;
    let technicalAssetsCache = [];
    let technicalPointsCache = [];
    let technicalCatalogSearchTimer = null;

    function fillSettingsSelect(select, options, value) {
        if (!select) return;
        select.innerHTML = (options || []).map((option) => {
            const optionValue = typeof option === "string" ? option : option.value;
            const optionLabel = typeof option === "string" ? option : option.label;
            return `<option value="${escapeHtml(optionValue)}">${escapeHtml(optionLabel)}</option>`;
        }).join("");
        select.value = value || "";
    }

    function renderSystemSettingsStatus(data, type = "info") {
        if (!systemSettingsStatus) return;
        const settings = data?.settings || {};
        const server = data?.server || {};
        const icon = type === "success" ? "check_circle" : (type === "error" ? "error" : "info");
        systemSettingsStatus.className = `system-settings-status ${type}`;
        systemSettingsStatus.innerHTML = `
            <span class="material-symbols-outlined">${icon}</span>
            <div>
                <strong>Configuração atual</strong>
                <p>
                    Sessão: <b>${escapeHtml(settings.session_idle_timeout_minutes || "-")} min</b> ·
                    Timezone: <b>${escapeHtml(settings.app_timezone || server.php_timezone || "-")}</b> ·
                    Ambiente: <b>${escapeHtml(settings.app_environment || "-")}</b> ·
                    Debug: <b>${escapeHtml(settings.debug_console_mode || "-")}</b>
                </p>
                <small>PHP: ${escapeHtml(server.php_version || "-")} · Hora do servidor: ${escapeHtml(server.php_time || "-")}</small>
            </div>
        `;
    }

    async function loadSystemSettings(force = true) {
        if (!systemSettingsForm) return;
        if (!force && systemSettingsLoaded) return;

        if (systemSettingsStatus) {
            systemSettingsStatus.className = "system-settings-status";
            systemSettingsStatus.innerHTML = `
                <span class="material-symbols-outlined">hourglass_top</span>
                <p>Carregando configurações técnicas...</p>
            `;
        }

        try {
            const data = await fetchJson(systemSettingsApi);
            const settings = data.settings || {};
            const options = data.options || {};

            if (settingSessionTimeoutMinutes) {
                settingSessionTimeoutMinutes.value = settings.session_idle_timeout_minutes || 15;
            }
            fillSettingsSelect(settingAppTimezone, options.timezones || [], settings.app_timezone || "America/Sao_Paulo");
            fillSettingsSelect(settingAppEnvironment, options.environments || [], settings.app_environment || "local");
            fillSettingsSelect(settingDebugConsoleMode, options.debug_modes || [], settings.debug_console_mode || "auto");
            renderSystemSettingsStatus(data, "success");
            systemSettingsLoaded = true;
        } catch (error) {
            if (systemSettingsStatus) {
                systemSettingsStatus.className = "system-settings-status error";
                systemSettingsStatus.innerHTML = `
                    <span class="material-symbols-outlined">error</span>
                    <p>${escapeHtml(error.message || "Erro ao carregar configurações.")}</p>
                `;
            }
            showToast(error.message || "Erro ao carregar configurações.", "error");
        }
    }

    async function saveSystemSettings(event) {
        event.preventDefault();
        if (!systemSettingsForm) return;

        const submit = systemSettingsForm.querySelector('button[type="submit"]');
        const originalHtml = submit?.innerHTML || "";
        if (submit) {
            submit.disabled = true;
            submit.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Salvando...';
        }

        try {
            const data = await fetchJson(systemSettingsApi, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN || "",
                    session_idle_timeout_minutes: settingSessionTimeoutMinutes?.value || 15,
                    app_timezone: settingAppTimezone?.value || "America/Sao_Paulo",
                    app_environment: settingAppEnvironment?.value || "local",
                    debug_console_mode: settingDebugConsoleMode?.value || "auto"
                })
            });
            renderSystemSettingsStatus(data, "success");
            systemSettingsLoaded = true;
            showToast(data.message || "Configurações salvas.", "success");
        } catch (error) {
            if (systemSettingsStatus) {
                systemSettingsStatus.className = "system-settings-status error";
                systemSettingsStatus.innerHTML = `
                    <span class="material-symbols-outlined">error</span>
                    <p>${escapeHtml(error.message || "Erro ao salvar configurações.")}</p>
                `;
            }
            showToast(error.message || "Erro ao salvar configurações.", "error");
        } finally {
            if (submit) {
                submit.disabled = false;
                submit.innerHTML = originalHtml;
            }
        }
    }

    btnReloadSystemSettings?.addEventListener("click", () => loadSystemSettings(true));
    systemSettingsForm?.addEventListener("submit", saveSystemSettings);

    // ── SMTP ────────────────────────────────────────────────────────────────

    async function loadSmtpSettings(force = false) {
        const form = document.getElementById("smtpSettingsForm");
        if (!form) return;
        try {
            const data = await fetchJson(systemSettingsApi + "?group=smtp");
            const s = data.settings || {};
            const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ""; };
            setVal("smtpHost",      s.smtp_host       || "");
            setVal("smtpPort",      s.smtp_port       || "587");
            setVal("smtpSecure",    s.smtp_secure     || "");
            setVal("smtpAuth",      s.smtp_auth       !== undefined ? (s.smtp_auth === "1" || s.smtp_auth === true ? "1" : "0") : "1");
            setVal("smtpUser",      s.smtp_user       || "");
            setVal("smtpFromEmail", s.smtp_from_email || "");
            setVal("smtpFromName",  s.smtp_from_name  || "Sistema GLPI");
            const passEl = document.getElementById("smtpPass");
            if (passEl) passEl.placeholder = s.smtp_pass === "__SET__" ? "••••••••••• (configurada)" : "Digite a senha";
            setStatusBox("smtpSettingsStatus", "success", "Configurações SMTP carregadas.");
        } catch (e) {
            setStatusBox("smtpSettingsStatus", "error", e.message || "Erro ao carregar SMTP.");
        }
    }

    async function saveSmtpSettings(e) {
        e.preventDefault();
        const getVal = (id) => document.getElementById(id)?.value || "";
        const settings = {
            smtp_host:       getVal("smtpHost"),
            smtp_port:       getVal("smtpPort"),
            smtp_secure:     getVal("smtpSecure"),
            smtp_auth:       getVal("smtpAuth"),
            smtp_user:       getVal("smtpUser"),
            smtp_pass:       getVal("smtpPass"),
            smtp_from_email: getVal("smtpFromEmail"),
            smtp_from_name:  getVal("smtpFromName"),
        };
        try {
            const data = await fetchJson(systemSettingsApi, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ action: "save", group: "smtp", settings, csrf_token: window.CSRF_TOKEN || "" }),
            });
            setStatusBox("smtpSettingsStatus", "success", data.message || "Salvo.");
            showToast(data.message || "SMTP salvo.", "success");
            document.getElementById("smtpPass").value = "";
        } catch (e) {
            setStatusBox("smtpSettingsStatus", "error", e.message);
            showToast(e.message, "error");
        }
    }

    document.getElementById("btnReloadSmtp")?.addEventListener("click", () => loadSmtpSettings(true));
    document.getElementById("smtpSettingsForm")?.addEventListener("submit", saveSmtpSettings);
    document.getElementById("btnTestSmtp")?.addEventListener("click", async () => {
        const to = document.getElementById("smtpTestTo")?.value?.trim();
        if (!to) { showToast("Informe um e-mail de destino.", "error"); return; }
        showToast("Enviando teste…", "info");
        try {
            const data = await fetchJson(systemSettingsApi, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ action: "test_smtp", test_to: to, csrf_token: window.CSRF_TOKEN || "" }),
            });
            showToast(data.message, data.success !== false ? "success" : "error");
        } catch (e) { showToast(e.message, "error"); }
    });
    document.getElementById("accordionSmtp")?.addEventListener("toggle", function() {
        if (this.open) loadSmtpSettings();
    });

    // ── n8n ─────────────────────────────────────────────────────────────────

    async function loadN8nSettings() {
        const form = document.getElementById("n8nSettingsForm");
        if (!form) return;
        try {
            const data = await fetchJson(systemSettingsApi + "?group=n8n");
            const s = data.settings || {};
            const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ""; };
            setVal("n8nEnabled",          s.n8n_enabled                     !== undefined ? (s.n8n_enabled === "1" || s.n8n_enabled === true ? "1" : "0") : "1");
            setVal("n8nApiUrl",           s.n8n_api_url                     || "");
            setVal("n8nPasswordLinkTtl",  s.n8n_password_link_ttl_minutes   || "30");
            const tokenEl = document.getElementById("n8nApiToken");
            if (tokenEl) tokenEl.placeholder = s.n8n_api_token === "__SET__" ? "••••••••••• (configurado)" : "Cole o token aqui";
            setStatusBox("n8nSettingsStatus", "success", "Configurações n8n carregadas.");
        } catch (e) {
            setStatusBox("n8nSettingsStatus", "error", e.message || "Erro ao carregar n8n.");
        }
    }

    async function saveN8nSettings(e) {
        e.preventDefault();
        const getVal = (id) => document.getElementById(id)?.value || "";
        const settings = {
            n8n_enabled:                    getVal("n8nEnabled"),
            n8n_api_url:                    getVal("n8nApiUrl"),
            n8n_api_token:                  getVal("n8nApiToken"),
            n8n_password_link_ttl_minutes:  getVal("n8nPasswordLinkTtl"),
        };
        try {
            const data = await fetchJson(systemSettingsApi, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ action: "save", group: "n8n", settings, csrf_token: window.CSRF_TOKEN || "" }),
            });
            setStatusBox("n8nSettingsStatus", "success", data.message || "Salvo.");
            showToast(data.message || "n8n salvo.", "success");
            document.getElementById("n8nApiToken").value = "";
        } catch (e) {
            setStatusBox("n8nSettingsStatus", "error", e.message);
            showToast(e.message, "error");
        }
    }

    document.getElementById("btnReloadN8n")?.addEventListener("click", loadN8nSettings);
    document.getElementById("n8nSettingsForm")?.addEventListener("submit", saveN8nSettings);
    document.getElementById("accordionN8n")?.addEventListener("toggle", function() {
        if (this.open) loadN8nSettings();
    });

    // ── Segurança ────────────────────────────────────────────────────────────

    async function loadSecuritySettings() {
        const form = document.getElementById("securitySettingsForm");
        if (!form) return;
        try {
            const data = await fetchJson(systemSettingsApi + "?group=security");
            const s = data.settings || {};
            const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ""; };
            setVal("secLoginMaxAttempts",         s.login_max_attempts           || "5");
            setVal("secLoginLockoutMinutes",       s.login_lockout_minutes        || "15");
            setVal("secPasswordMinLength",         s.password_min_length          || "8");
            setVal("secPasswordRequireUppercase",  s.password_require_uppercase   || "0");
            setVal("secPasswordRequireNumber",     s.password_require_number      || "0");
            setVal("secPasswordRequireSpecial",    s.password_require_special     || "0");
            setVal("secEmailUserOnLock",           s.email_user_on_lock           || "1");
            setVal("secPasswordLinkMinSeconds",    s.password_link_min_seconds    || "300");
            setVal("secPasswordLinkMaxSeconds",    s.password_link_max_seconds    || "3600");
            setStatusBox("securitySettingsStatus", "success", "Configurações de segurança carregadas.");
        } catch (e) {
            setStatusBox("securitySettingsStatus", "error", e.message || "Erro ao carregar segurança.");
        }
    }

    async function saveSecuritySettings(e) {
        e.preventDefault();
        const getVal = (id) => document.getElementById(id)?.value || "";
        const settings = {
            login_max_attempts:         getVal("secLoginMaxAttempts"),
            login_lockout_minutes:      getVal("secLoginLockoutMinutes"),
            password_min_length:        getVal("secPasswordMinLength"),
            password_require_uppercase: getVal("secPasswordRequireUppercase"),
            password_require_number:    getVal("secPasswordRequireNumber"),
            password_require_special:   getVal("secPasswordRequireSpecial"),
            email_user_on_lock:         getVal("secEmailUserOnLock"),
            password_link_min_seconds:  getVal("secPasswordLinkMinSeconds"),
            password_link_max_seconds:  getVal("secPasswordLinkMaxSeconds"),
        };
        try {
            const data = await fetchJson(systemSettingsApi, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ action: "save", group: "security", settings, csrf_token: window.CSRF_TOKEN || "" }),
            });
            setStatusBox("securitySettingsStatus", "success", data.message || "Salvo.");
            showToast(data.message || "Segurança salva.", "success");
        } catch (e) {
            setStatusBox("securitySettingsStatus", "error", e.message);
            showToast(e.message, "error");
        }
    }

    document.getElementById("btnReloadSecurity")?.addEventListener("click", loadSecuritySettings);
    document.getElementById("securitySettingsForm")?.addEventListener("submit", saveSecuritySettings);
    document.getElementById("accordionSecurity")?.addEventListener("toggle", function() {
        if (this.open) loadSecuritySettings();
    });

    // ── Helper: atualizar status box de qualquer accordion ───────────────────

    function setStatusBox(id, type, message) {
        const el = document.getElementById(id);
        if (!el) return;
        const icon = type === "success" ? "check_circle" : (type === "error" ? "error" : "info");
        el.className = "system-settings-status" + (type !== "info" ? " " + type : "");
        el.innerHTML = `<span class="material-symbols-outlined">${icon}</span><p>${escapeHtml(message)}</p>`;
    }

    function toggleAdminPassVis(inputId, btn) {
        const inp = document.getElementById(inputId);
        if (!inp) return;
        const show = inp.type === "password";
        inp.type = show ? "text" : "password";
        btn.querySelector(".material-symbols-outlined").textContent = show ? "visibility_off" : "visibility";
    }
    window.toggleAdminPassVis = toggleAdminPassVis;

    function setupCalendarYearFilter() {
        if (!calendarYearFilter || calendarYearFilter.options.length) return;
        const current = new Date().getFullYear();
        const years = [];
        for (let year = current - 1; year <= current + 3; year++) {
            years.push(year);
        }
        calendarYearFilter.innerHTML = years.map(year => `<option value="${year}">${year}</option>`).join("");
        calendarYearFilter.value = String(current);
    }

    function calendarTypeLabel(type) {
        const labels = {
            holiday: "Feriado",
            recess: "Recesso",
            working_override: "Dia útil excepcional"
        };
        return labels[type] || type || "-";
    }

    function formatDateBr(value) {
        if (!value || !/^\d{4}-\d{2}-\d{2}/.test(String(value))) return "-";
        const [year, month, day] = String(value).slice(0, 10).split("-");
        return `${day}/${month}/${year}`;
    }

    function formatCalendarWeekday(value) {
        if (!value || !/^\d{4}-\d{2}-\d{2}/.test(String(value))) return "";
        const date = new Date(`${String(value).slice(0, 10)}T00:00:00`);
        const days = ["Domingo", "Segunda-feira", "Terça-feira", "Quarta-feira", "Quinta-feira", "Sexta-feira", "Sábado"];
        return days[date.getDay()] || "";
    }

    function renderCalendarSummary(days) {
        const activeDays = (days || []).filter(day => Number(day.active) === 1);
        const totals = activeDays.reduce((acc, day) => {
            const type = day.day_type || "holiday";
            acc[type] = (acc[type] || 0) + 1;
            return acc;
        }, {});

        if (calendarSummaryMetrics) {
            const items = calendarSummaryMetrics.querySelectorAll(".calendar-summary-item strong");
            if (items[0]) items[0].textContent = String(totals.holiday || 0);
            if (items[1]) items[1].textContent = String(totals.recess || 0);
            if (items[2]) items[2].textContent = String(totals.working_override || 0);
        }

        if (!calendarNextEvent) return;

        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const next = activeDays
            .map(day => ({ ...day, dateObject: new Date(`${String(day.calendar_date).slice(0, 10)}T00:00:00`) }))
            .filter(day => day.dateObject >= today)
            .sort((a, b) => a.dateObject - b.dateObject)[0];

        const nextStrong = calendarNextEvent.querySelector("strong");
        const nextSmall = calendarNextEvent.querySelector("small");
        if (nextStrong) {
            nextStrong.textContent = next ? `${formatDateBr(next.calendar_date)} · ${next.title || "-"}` : "Nenhum";
        }
        if (nextSmall) {
            nextSmall.textContent = next ? calendarTypeLabel(next.day_type) : "Próximo evento";
        }
    }

    function resetCalendarForm() {
        if (!calendarDayForm) return;
        calendarDayForm.reset();
        if (calendarDayId) calendarDayId.value = "";
        if (calendarDayType) calendarDayType.value = "holiday";
        if (calendarDayActive) calendarDayActive.checked = true;
        if (calendarFormTitle) calendarFormTitle.textContent = "Novo dia operacional";
    }

    function openCalendarForm() {
        if (!calendarDayForm) return;
        if (calendarFormOverlay) {
            calendarFormOverlay.hidden = false;
            requestAnimationFrame(() => calendarFormOverlay.classList.add("is-open"));
        }
        calendarDayForm.classList.add("is-open");
        document.body.classList.add("task-form-open");
        setTimeout(() => calendarDayDate?.focus(), 80);
    }

    function closeCalendarForm() {
        calendarDayForm?.classList.remove("is-open");
        calendarFormOverlay?.classList.remove("is-open");
        document.body.classList.remove("task-form-open");
        if (calendarFormOverlay) {
            setTimeout(() => {
                if (!calendarFormOverlay.classList.contains("is-open")) {
                    calendarFormOverlay.hidden = true;
                }
            }, 180);
        }
    }

    function fillCalendarForm(day) {
        if (!day) return;
        if (calendarDayId) calendarDayId.value = day.id || "";
        if (calendarDayDate) calendarDayDate.value = day.calendar_date || "";
        if (calendarDayType) calendarDayType.value = day.day_type || "holiday";
        if (calendarDayTitle) calendarDayTitle.value = day.title || "";
        if (calendarDayDescription) calendarDayDescription.value = day.description || "";
        if (calendarDayActive) calendarDayActive.checked = Number(day.active) === 1;
        if (calendarFormTitle) calendarFormTitle.textContent = "Editar dia operacional";
        openCalendarForm();
    }

    function renderCalendarDays(days) {
        if (!calendarDaysTableBody) return;
        calendarDaysCache = Array.isArray(days) ? days : [];
        if (calendarDaysCount) {
            calendarDaysCount.textContent = `${calendarDaysCache.length} registro${calendarDaysCache.length === 1 ? "" : "s"}`;
        }
        renderCalendarSummary(calendarDaysCache);

        if (!calendarDaysCache.length) {
            calendarDaysTableBody.innerHTML = `
                <tr>
                    <td colspan="5">
                        <div class="empty-state">
                            <span class="material-symbols-outlined">event_busy</span>
                            <p>Nenhum dia cadastrado para o ano selecionado.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        calendarDaysTableBody.innerHTML = calendarDaysCache.map(day => `
            <tr>
                <td>
                    <div class="calendar-date-cell">
                        <strong>${escapeHtml(formatDateBr(day.calendar_date))}</strong>
                        <small>${escapeHtml(formatCalendarWeekday(day.calendar_date))}</small>
                    </div>
                </td>
                <td>
                    <span class="calendar-type-pill ${escapeHtml(day.day_type || "")}">
                        ${escapeHtml(calendarTypeLabel(day.day_type))}
                    </span>
                </td>
                <td>
                    <div class="calendar-title-cell">
                        <strong>${escapeHtml(day.title || "")}</strong>
                        ${day.description ? `<small>${escapeHtml(day.description)}</small>` : ""}
                    </div>
                </td>
                <td>
                    <span class="task-status ${Number(day.active) === 1 ? "success" : "never"}">
                        ${Number(day.active) === 1 ? "Ativo" : "Inativo"}
                    </span>
                </td>
                <td>
                    <div class="calendar-row-actions">
                        <button class="action-btn edit btn-calendar-edit" type="button" title="Editar" data-id="${escapeHtml(day.id)}">
                            <span class="material-symbols-outlined">edit</span>
                        </button>
                        <button class="action-btn delete btn-calendar-delete" type="button" title="Excluir" data-id="${escapeHtml(day.id)}">
                            <span class="material-symbols-outlined">delete</span>
                        </button>
                    </div>
                </td>
            </tr>
        `).join("");
    }

    async function loadCalendarDays(force = true) {
        if (!calendarDaysTableBody) return;
        if (!force && calendarLoaded) return;
        setupCalendarYearFilter();
        calendarDaysTableBody.innerHTML = `<tr><td colspan="5">Carregando calendário...</td></tr>`;

        try {
            const year = calendarYearFilter?.value || new Date().getFullYear();
            const data = await fetchJson(`${calendarApi}?year=${encodeURIComponent(year)}`);
            renderCalendarDays(data.days || []);
            calendarLoaded = true;
        } catch (error) {
            calendarDaysTableBody.innerHTML = `<tr><td colspan="5">Erro ao carregar calendário.</td></tr>`;
            showToast(error.message || "Erro ao carregar calendário.", "error");
        }
    }

    async function postCalendarDay(formData) {
        formData.append("csrf_token", window.CSRF_TOKEN || "");
        return fetchJson(calendarApi, {
            method: "POST",
            body: formData
        });
    }

    calendarDayForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const formData = new FormData(calendarDayForm);
        formData.append("action", "save");
        formData.set("active", calendarDayActive?.checked ? "1" : "0");

        try {
            await postCalendarDay(formData);
            showToast("Dia salvo no calendário.", "success");
            resetCalendarForm();
            closeCalendarForm();
            calendarLoaded = false;
            await loadCalendarDays(true);
        } catch (error) {
            showToast(error.message || "Erro ao salvar calendário.", "error");
        }
    });

    btnClearCalendarDay?.addEventListener("click", resetCalendarForm);
    btnNewCalendarDay?.addEventListener("click", () => {
        resetCalendarForm();
        openCalendarForm();
    });
    btnCancelCalendarDay?.addEventListener("click", () => {
        resetCalendarForm();
        closeCalendarForm();
    });
    btnCloseCalendarForm?.addEventListener("click", closeCalendarForm);
    // Fechamento do calendário apenas pelo botão X e Cancelar — clique fora não fecha.
    btnRefreshCalendarDays?.addEventListener("click", () => {
        calendarLoaded = false;
        loadCalendarDays(true);
    });
    calendarYearFilter?.addEventListener("change", () => {
        calendarLoaded = false;
        loadCalendarDays(true);
    });
    btnSeedCalendarHolidays?.addEventListener("click", async () => {
        setupCalendarYearFilter();
        const year = calendarYearFilter?.value || new Date().getFullYear();
        const confirmed = await adminConfirm({
            icon: "event",
            title: "Carregar feriados fixos",
            message: `Deseja carregar os feriados nacionais fixos de ${year}? Registros já existentes serão preservados.`,
            confirmText: "Carregar",
            cancelText: "Cancelar"
        });
        if (!confirmed) return;

        const formData = new FormData();
        formData.append("action", "seed_fixed_holidays");
        formData.append("year", year);
        try {
            const data = await postCalendarDay(formData);
            showToast(`${data.created || 0} feriado(s) carregado(s).`, "success");
            renderCalendarDays(data.days || []);
            calendarLoaded = true;
        } catch (error) {
            showToast(error.message || "Erro ao carregar feriados.", "error");
        }
    });

    document.addEventListener("click", async (event) => {
        const editBtn = event.target.closest(".btn-calendar-edit");
        const deleteBtn = event.target.closest(".btn-calendar-delete");

        if (editBtn) {
            const day = calendarDaysCache.find(item => String(item.id) === String(editBtn.dataset.id));
            fillCalendarForm(day);
            return;
        }

        if (deleteBtn) {
            const confirmed = await adminConfirm({
                icon: "event_busy",
                title: "Excluir dia do calendário",
                message: "Deseja remover este feriado/recesso do calendário operacional?",
                confirmText: "Excluir",
                cancelText: "Cancelar",
                danger: true
            });
            if (!confirmed) return;

            const formData = new FormData();
            formData.append("action", "delete");
            formData.append("id", deleteBtn.dataset.id);
            try {
                await postCalendarDay(formData);
                showToast("Registro removido do calendário.", "success");
                calendarLoaded = false;
                await loadCalendarDays(true);
            } catch (error) {
                showToast(error.message || "Erro ao excluir registro.", "error");
            }
        }
    });

    function normalizeTechnicalStationClient(value) {
        const cleaned = String(value || "").trim().toUpperCase().replace(/[^A-Z0-9]/g, "");
        if (/^14\d{4}$/.test(cleaned)) {
            return `G${cleaned}`;
        }
        if (/^\d{1,4}$/.test(cleaned)) {
            return `G14${cleaned.padStart(4, "0")}`;
        }
        return cleaned;
    }

    function technicalStatusPill(active) {
        return Number(active) === 1
            ? '<span class="task-status success">Ativo</span>'
            : '<span class="task-status never">Inativo</span>';
    }

    function renderTechnicalCatalogs(data = {}) {
        technicalAssetsCache = Array.isArray(data.assets) ? data.assets : [];
        technicalPointsCache = Array.isArray(data.points) ? data.points : [];
        const total = technicalAssetsCache.length + technicalPointsCache.length;
        if (technicalCatalogCount) {
            technicalCatalogCount.textContent = `${total} registro${total === 1 ? "" : "s"} encontrados`;
        }

        if (technicalAssetsTableBody) {
            technicalAssetsTableBody.innerHTML = technicalAssetsCache.length
                ? technicalAssetsCache.map((asset) => `
                    <tr>
                        <td>
                            <div class="technical-catalog-main">
                                <strong>${escapeHtml(asset.patrimonio || "-")}</strong>
                                ${asset.descricao ? `<small>${escapeHtml(asset.descricao)}</small>` : ""}
                            </div>
                        </td>
                        <td><code>${escapeHtml(asset.mac_address || "-")}</code></td>
                        <td>${escapeHtml(asset.tipo_equipamento || "-")}</td>
                        <td>${technicalStatusPill(asset.ativo)}</td>
                        <td>
                            <div class="calendar-row-actions">
                                <button type="button" class="action-btn edit btn-technical-asset-edit" title="Editar patrimônio" data-id="${escapeHtml(asset.id)}">
                                    <span class="material-symbols-outlined">edit</span>
                                </button>
                                <button type="button" class="action-btn delete btn-technical-asset-delete" title="Desativar patrimônio" data-id="${escapeHtml(asset.id)}">
                                    <span class="material-symbols-outlined">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                `).join("")
                : `
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <span class="material-symbols-outlined">devices</span>
                                <p>Nenhum patrimônio cadastrado.</p>
                            </div>
                        </td>
                    </tr>
                `;
        }

        if (technicalPointsTableBody) {
            technicalPointsTableBody.innerHTML = technicalPointsCache.length
                ? technicalPointsCache.map((point) => `
                    <tr>
                        <td><strong>${escapeHtml(point.estacao || "-")}</strong></td>
                        <td><code>${escapeHtml(point.ponto_rede || "-")}</code></td>
                        <td>${escapeHtml(point.descricao || "-")}</td>
                        <td>${technicalStatusPill(point.ativo)}</td>
                        <td>
                            <div class="calendar-row-actions">
                                <button type="button" class="action-btn edit btn-technical-point-edit" title="Editar ponto" data-id="${escapeHtml(point.id)}">
                                    <span class="material-symbols-outlined">edit</span>
                                </button>
                                <button type="button" class="action-btn delete btn-technical-point-delete" title="Desativar ponto" data-id="${escapeHtml(point.id)}">
                                    <span class="material-symbols-outlined">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                `).join("")
                : `
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <span class="material-symbols-outlined">settings_ethernet</span>
                                <p>Nenhum ponto cadastrado.</p>
                            </div>
                        </td>
                    </tr>
                `;
        }
    }

    async function loadTechnicalCatalogs(force = true) {
        if (!technicalAssetsTableBody && !technicalPointsTableBody) return;
        if (!force && technicalCatalogsLoaded) return;
        const query = technicalCatalogSearch?.value || "";
        if (technicalAssetsTableBody) {
            technicalAssetsTableBody.innerHTML = '<tr><td colspan="5">Carregando patrimônios...</td></tr>';
        }
        if (technicalPointsTableBody) {
            technicalPointsTableBody.innerHTML = '<tr><td colspan="5">Carregando pontos de rede...</td></tr>';
        }
        try {
            const data = await fetchJson(`${technicalCatalogApi}?q=${encodeURIComponent(query)}`);
            renderTechnicalCatalogs(data);
            technicalCatalogsLoaded = true;
        } catch (error) {
            if (technicalAssetsTableBody) technicalAssetsTableBody.innerHTML = '<tr><td colspan="5">Erro ao carregar patrimônios.</td></tr>';
            if (technicalPointsTableBody) technicalPointsTableBody.innerHTML = '<tr><td colspan="5">Erro ao carregar pontos de rede.</td></tr>';
            showToast(error.message || "Erro ao carregar cadastros técnicos.", "error");
        }
    }

    function clearTechnicalAssetForm() {
        technicalAssetForm?.reset();
        if (technicalAssetId) technicalAssetId.value = "";
        if (technicalAssetAtivo) technicalAssetAtivo.checked = true;
        if (technicalAssetFormTitle) technicalAssetFormTitle.textContent = "Novo patrimônio";
        technicalAssetPatrimonio?.focus();
    }

    function clearTechnicalPointForm() {
        technicalPointForm?.reset();
        if (technicalPointId) technicalPointId.value = "";
        if (technicalPointAtivo) technicalPointAtivo.checked = true;
        if (technicalPointFormTitle) technicalPointFormTitle.textContent = "Novo ponto de rede";
        technicalPointEstacao?.focus();
    }

    function showTechnicalOverlay() {
        if (technicalFormOverlay) {
            technicalFormOverlay.hidden = false;
            requestAnimationFrame(() => technicalFormOverlay.classList.add("is-open"));
        }
        document.body.classList.add("task-form-open");
    }

    function hideTechnicalForms() {
        technicalAssetForm?.classList.remove("is-open");
        technicalPointForm?.classList.remove("is-open");
        technicalFormOverlay?.classList.remove("is-open");
        document.body.classList.remove("task-form-open");
        if (technicalFormOverlay) {
            setTimeout(() => {
                if (!technicalFormOverlay.classList.contains("is-open")) {
                    technicalFormOverlay.hidden = true;
                }
            }, 180);
        }
    }

    function openTechnicalAssetForm() {
        if (!technicalAssetForm) return;
        technicalPointForm?.classList.remove("is-open");
        showTechnicalOverlay();
        technicalAssetForm.classList.add("is-open");
        setTimeout(() => technicalAssetPatrimonio?.focus(), 80);
    }

    function openTechnicalPointForm() {
        if (!technicalPointForm) return;
        technicalAssetForm?.classList.remove("is-open");
        showTechnicalOverlay();
        technicalPointForm.classList.add("is-open");
        setTimeout(() => technicalPointEstacao?.focus(), 80);
    }

    function fillTechnicalAssetForm(asset) {
        if (!asset) return;
        if (technicalAssetId) technicalAssetId.value = asset.id || "";
        if (technicalAssetPatrimonio) technicalAssetPatrimonio.value = asset.patrimonio || "";
        if (technicalAssetMac) technicalAssetMac.value = asset.mac_address || "";
        if (technicalAssetTipo) technicalAssetTipo.value = asset.tipo_equipamento || "";
        if (technicalAssetDescricao) technicalAssetDescricao.value = asset.descricao || "";
        if (technicalAssetAtivo) technicalAssetAtivo.checked = Number(asset.ativo) === 1;
        if (technicalAssetFormTitle) technicalAssetFormTitle.textContent = "Editar patrimônio";
        openTechnicalAssetForm();
    }

    function fillTechnicalPointForm(point) {
        if (!point) return;
        if (technicalPointId) technicalPointId.value = point.id || "";
        if (technicalPointEstacao) technicalPointEstacao.value = point.estacao || "";
        if (technicalPointRede) technicalPointRede.value = point.ponto_rede || "";
        if (technicalPointDescricao) technicalPointDescricao.value = point.descricao || "";
        if (technicalPointAtivo) technicalPointAtivo.checked = Number(point.ativo) === 1;
        if (technicalPointFormTitle) technicalPointFormTitle.textContent = "Editar ponto de rede";
        openTechnicalPointForm();
    }

    async function postTechnicalCatalog(payload) {
        return fetchJson(technicalCatalogApi, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": window.CSRF_TOKEN || ""
            },
            body: JSON.stringify({
                csrf_token: window.CSRF_TOKEN || "",
                ...payload
            })
        });
    }

    technicalAssetForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        try {
            const data = await postTechnicalCatalog({
                action: "save_asset",
                id: technicalAssetId?.value || "",
                patrimonio: technicalAssetPatrimonio?.value || "",
                mac_address: technicalAssetMac?.value || "",
                tipo_equipamento: technicalAssetTipo?.value || "",
                descricao: technicalAssetDescricao?.value || "",
                ativo: technicalAssetAtivo?.checked ? 1 : 0
            });
            showToast(data.message || "Patrimônio salvo.", "success");
            clearTechnicalAssetForm();
            hideTechnicalForms();
            technicalCatalogsLoaded = false;
            await loadTechnicalCatalogs(true);
        } catch (error) {
            showToast(error.message || "Erro ao salvar patrimônio.", "error");
        }
    });

    technicalPointForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (technicalPointEstacao) {
            technicalPointEstacao.value = normalizeTechnicalStationClient(technicalPointEstacao.value);
        }
        try {
            const data = await postTechnicalCatalog({
                action: "save_point",
                id: technicalPointId?.value || "",
                estacao: technicalPointEstacao?.value || "",
                ponto_rede: technicalPointRede?.value || "",
                descricao: technicalPointDescricao?.value || "",
                ativo: technicalPointAtivo?.checked ? 1 : 0
            });
            showToast(data.message || "Ponto de rede salvo.", "success");
            clearTechnicalPointForm();
            hideTechnicalForms();
            technicalCatalogsLoaded = false;
            await loadTechnicalCatalogs(true);
        } catch (error) {
            showToast(error.message || "Erro ao salvar ponto de rede.", "error");
        }
    });

    btnClearTechnicalAsset?.addEventListener("click", clearTechnicalAssetForm);
    btnClearTechnicalPoint?.addEventListener("click", clearTechnicalPointForm);
    btnNewTechnicalAsset?.addEventListener("click", (event) => {
        event.preventDefault();
        event.stopPropagation();
        clearTechnicalAssetForm();
        openTechnicalAssetForm();
    });
    btnNewTechnicalPoint?.addEventListener("click", (event) => {
        event.preventDefault();
        event.stopPropagation();
        clearTechnicalPointForm();
        openTechnicalPointForm();
    });
    btnImportTechnicalAssetCsv?.addEventListener("click", (event) => {
        event.preventDefault();
        technicalAssetCsv?.click();
    });
    btnImportTechnicalPointCsv?.addEventListener("click", (event) => {
        event.preventDefault();
        technicalPointCsv?.click();
    });
    btnCancelTechnicalAsset?.addEventListener("click", () => {
        clearTechnicalAssetForm();
        hideTechnicalForms();
    });
    btnCancelTechnicalPoint?.addEventListener("click", () => {
        clearTechnicalPointForm();
        hideTechnicalForms();
    });
    btnCloseTechnicalAssetForm?.addEventListener("click", hideTechnicalForms);
    btnCloseTechnicalPointForm?.addEventListener("click", hideTechnicalForms);
    // Fechamento do catálogo técnico apenas pelo botão X — clique fora não fecha.
    btnRefreshTechnicalCatalogs?.addEventListener("click", () => {
        technicalCatalogsLoaded = false;
        loadTechnicalCatalogs(true);
    });
    technicalCatalogSearch?.addEventListener("input", () => {
        window.clearTimeout(technicalCatalogSearchTimer);
        technicalCatalogSearchTimer = window.setTimeout(() => {
            technicalCatalogsLoaded = false;
            loadTechnicalCatalogs(true);
        }, 300);
    });

    async function importTechnicalCatalogCsv(action, fileInput) {
        const file = fileInput?.files?.[0];
        if (!file) return;
        const formData = new FormData();
        formData.append("csrf_token", window.CSRF_TOKEN || "");
        formData.append("action", action);
        formData.append("arquivo", file);
        try {
            const data = await fetchJson(technicalCatalogApi, {
                method: "POST",
                body: formData
            });
            const result = data.result || {};
            showToast(`${data.message || "Importação concluída"} ${result.processed || 0} processado(s), ${result.ignored || 0} ignorado(s).`, "success");
            fileInput.value = "";
            technicalCatalogsLoaded = false;
            await loadTechnicalCatalogs(true);
        } catch (error) {
            fileInput.value = "";
            showToast(error.message || "Erro ao importar CSV.", "error");
        }
    }

    technicalAssetCsv?.addEventListener("change", () => importTechnicalCatalogCsv("import_assets", technicalAssetCsv));
    technicalPointCsv?.addEventListener("change", () => importTechnicalCatalogCsv("import_points", technicalPointCsv));

    document.addEventListener("click", async (event) => {
        const assetEdit = event.target.closest(".btn-technical-asset-edit");
        const assetDelete = event.target.closest(".btn-technical-asset-delete");
        const pointEdit = event.target.closest(".btn-technical-point-edit");
        const pointDelete = event.target.closest(".btn-technical-point-delete");

        if (assetEdit) {
            fillTechnicalAssetForm(technicalAssetsCache.find((item) => String(item.id) === String(assetEdit.dataset.id)));
            return;
        }
        if (pointEdit) {
            fillTechnicalPointForm(technicalPointsCache.find((item) => String(item.id) === String(pointEdit.dataset.id)));
            return;
        }

        const deleteButton = assetDelete || pointDelete;
        if (!deleteButton) return;
        const isAsset = Boolean(assetDelete);
        const confirmed = await adminConfirm({
            icon: isAsset ? "devices" : "settings_ethernet",
            title: isAsset ? "Desativar patrimônio" : "Desativar ponto de rede",
            message: "O registro ficará inativo para novas buscas, preservando o histórico dos chamados já abertos.",
            confirmText: "Desativar",
            cancelText: "Cancelar",
            danger: true
        });
        if (!confirmed) return;

        try {
            const data = await postTechnicalCatalog({
                action: isAsset ? "delete_asset" : "delete_point",
                id: deleteButton.dataset.id || ""
            });
            showToast(data.message || "Registro desativado.", "success");
            technicalCatalogsLoaded = false;
            await loadTechnicalCatalogs(true);
        } catch (error) {
            showToast(error.message || "Erro ao desativar registro.", "error");
        }
    });

    function serverCheckStatusLabel(status) {
        if (status === "ok") return "OK";
        if (status === "warning") return "Aviso";
        return "Erro";
    }

    function renderServerCheck(data) {
        const summary = data.summary || {};
        if (serverCheckOk) serverCheckOk.textContent = String(summary.ok || 0);
        if (serverCheckWarning) serverCheckWarning.textContent = String(summary.warning || 0);
        if (serverCheckError) serverCheckError.textContent = String(summary.error || 0);

        if (serverCheckMeta) {
            const usageScan = data.usage_scan || {};
            const missingRefs = Number(usageScan.missing_references || 0);
            const unreadable = Number(usageScan.unreadable_files || 0);
            serverCheckMeta.innerHTML = `
                <div class="server-check-meta-head">
                    <span class="material-symbols-outlined">info</span>
                    <div>
                        <strong>Ambiente analisado</strong>
                        <small>Gerado em ${escapeHtml(data.generated_at || "-")}</small>
                    </div>
                </div>
                <div class="server-check-meta-grid">
                    <span><strong>PHP</strong><em>${escapeHtml(data.php_version || "-")} (${escapeHtml(data.php_sapi || "-")})</em></span>
                    <span><strong>Sistema</strong><em>${escapeHtml(data.os || "-")}</em></span>
                    <span><strong>Códigos analisados</strong><em>${escapeHtml(String(usageScan.source_files || 0))}</em></span>
                    <span><strong>Referências internas</strong><em>${escapeHtml(String(usageScan.internal_references || 0))}</em></span>
                    <span class="${missingRefs ? "is-warning" : "is-ok"}"><strong>Referências ausentes</strong><em>${escapeHtml(String(missingRefs))}</em></span>
                    <span class="${unreadable ? "is-warning" : "is-ok"}"><strong>Sem leitura</strong><em>${escapeHtml(String(unreadable))}</em></span>
                    <span class="is-wide"><strong>Projeto</strong><em>${escapeHtml(data.project_root || "-")}</em></span>
                    <span class="is-wide"><strong>php.ini</strong><em>${escapeHtml(data.php_ini || "-")}</em></span>
                </div>
            `;
        }

        renderProjectRisks(data.project_risks || null);

        const items = Array.isArray(data.items) ? data.items : [];
        if (!serverCheckList) return;

        if (!items.length) {
            serverCheckList.innerHTML = `
                <div class="empty-state">
                    <span class="material-symbols-outlined">info</span>
                    <p>Nenhum item retornado pelo check.</p>
                </div>
            `;
        } else {
            serverCheckList.innerHTML = items.map((item) => `
                <article class="server-check-item ${escapeHtml(item.status || "warning")}">
                    <span class="material-symbols-outlined">${item.status === "ok" ? "check_circle" : (item.status === "warning" ? "warning" : "error")}</span>
                    <div>
                        <div class="server-check-item-top">
                            <strong>${escapeHtml(item.label || "-")}</strong>
                            <small>${escapeHtml(item.group || "-")} · ${escapeHtml(serverCheckStatusLabel(item.status || "error"))}</small>
                        </div>
                        <p>${escapeHtml(item.message || "")}</p>
                        ${item.detail ? `<code>${escapeHtml(item.detail)}</code>` : ""}
                    </div>
                </article>
            `).join("");
        }

        if (serverCheckCron) {
            serverCheckCron.style.display = data.cron ? "block" : "none";
            const code = serverCheckCron.querySelector("code");
            if (code) code.textContent = data.cron || "";
        }
    }

    function renderProjectRisks(projectRisks) {
        if (!serverCheckRisks) return;

        const groups = Array.isArray(projectRisks?.groups) ? projectRisks.groups : [];
        if (!groups.length) {
            renderProjectRisksState("info", "Riscos do Projeto", "O check foi executado, mas o servidor não retornou o bloco de riscos do projeto.");
            return;
        }

        serverCheckRisks.style.display = "block";
        serverCheckRisks.innerHTML = `
            <div class="server-risk-board-head">
                <span class="material-symbols-outlined">gpp_maybe</span>
                <div>
                    <strong>Riscos do Projeto</strong>
                    <small>Arquivos expostos, backups, quarentena, regras Nginx, proteções .htaccess e permissões principais.</small>
                </div>
            </div>
            <div class="server-risk-board">
                ${groups.map((group) => renderProjectRiskCard(group)).join("")}
            </div>
        `;
    }

    function renderProjectRisksState(icon, title, message) {
        if (!serverCheckRisks) return;
        serverCheckRisks.style.display = "block";
        serverCheckRisks.innerHTML = `
            <div class="server-risk-board-head">
                <span class="material-symbols-outlined">${escapeHtml(icon || "info")}</span>
                <div>
                    <strong>${escapeHtml(title || "Riscos do Projeto")}</strong>
                    <small>${escapeHtml(message || "")}</small>
                </div>
            </div>
            <div class="server-risk-empty">
                <span class="material-symbols-outlined">info</span>
                <small>${escapeHtml(message || "Aguardando análise do ambiente.")}</small>
            </div>
        `;
    }

    function renderProjectRiskCard(group) {
        const status = group.status || "warning";
        const icon = status === "ok" ? "check_circle" : (status === "error" ? "error" : "warning");
        const items = Array.isArray(group.items) ? group.items : [];
        const count = Number(group.count || 0);
        const truncated = Boolean(group.truncated);

        return `
            <article class="server-risk-card ${escapeHtml(status)}">
                <header>
                    <span class="material-symbols-outlined">${icon}</span>
                    <div>
                        <strong>${escapeHtml(group.title || "-")}</strong>
                        <small>${escapeHtml(String(count))} ocorrência(s)</small>
                    </div>
                </header>
                <p>${escapeHtml(group.description || "")}</p>
                ${items.length ? `
                    <div class="server-risk-list">
                        ${items.map((item) => `
                            <div class="server-risk-item">
                                <code>${escapeHtml(item.path || "-")}</code>
                                ${item.detail ? `<small>${escapeHtml(item.detail)}</small>` : ""}
                            </div>
                        `).join("")}
                        ${truncated ? '<div class="server-risk-item muted"><small>Lista limitada para manter a tela legível. Consulte o JSON da API para conferir o restante.</small></div>' : ""}
                    </div>
                ` : `
                    <div class="server-risk-empty">
                        <span class="material-symbols-outlined">verified</span>
                        <small>Nenhum risco encontrado neste grupo.</small>
                    </div>
                `}
            </article>
        `;
    }

    async function loadServerCheck(force = true) {
        if (!btnRunServerCheck || !serverCheckList) return;
        if (!force && serverCheckLoaded) return;

        btnRunServerCheck.disabled = true;
        btnRunServerCheck.innerHTML = '<span class="material-icons">hourglass_top</span>Executando...';
        renderProjectRisksState("hourglass_top", "Riscos do Projeto", "Verificando arquivos expostos, backups, quarentena, regras Nginx, proteções .htaccess e permissões principais...");
        serverCheckList.innerHTML = `
            <div class="empty-state">
                <span class="material-symbols-outlined">hourglass_top</span>
                <p>Executando check do servidor...</p>
            </div>
        `;

        try {
            const data = await fetchJson("includes/api/admin/admin_server_check.php");
            renderServerCheck(data);
            serverCheckLoaded = true;
            const errors = Number(data.summary?.error || 0);
            showToast(errors > 0 ? "Check concluído com pendências." : "Check concluído sem erros.", errors > 0 ? "info" : "success");
        } catch (error) {
            renderProjectRisksState("error", "Riscos do Projeto", "Não foi possível carregar a análise de riscos nesta execução.");
            serverCheckList.innerHTML = `
                <div class="empty-state">
                    <span class="material-symbols-outlined">error</span>
                    <p>${escapeHtml(error.message || "Erro ao executar check.")}</p>
                </div>
            `;
            showToast(error.message || "Erro ao executar check.", "error");
        } finally {
            btnRunServerCheck.disabled = false;
            btnRunServerCheck.innerHTML = '<span class="material-icons">play_arrow</span>Executar check';
        }
    }

    btnRunServerCheck?.addEventListener("click", () => loadServerCheck(true));

    async function saveServerExportWithPicker(url, filename, mimeType) {
        if (!url || url === "#") {
            throw new Error("Arquivo de exportação indisponível.");
        }

        const suggestedName = filename || "exportacao";

        if (window.showSaveFilePicker) {
            const extension = suggestedName.includes(".") ? suggestedName.split(".").pop().toLowerCase() : "";
            const pickerOptions = {
                suggestedName,
                types: [{
                    description: extension === "sql" ? "Arquivo SQL" : "Arquivo compactado",
                    accept: {
                        [mimeType || "application/octet-stream"]: extension ? [`.${extension}`] : []
                    }
                }]
            };

            const handle = await window.showSaveFilePicker(pickerOptions);
            const response = await fetch(url, { credentials: "same-origin" });
            if (!response.ok) {
                throw new Error("Não foi possível baixar o arquivo gerado.");
            }

            const blob = await response.blob();
            const writable = await handle.createWritable();
            await writable.write(blob);
            await writable.close();
            return true;
        }

        const response = await fetch(url, { credentials: "same-origin" });
        if (!response.ok) {
            throw new Error("Não foi possível baixar o arquivo gerado.");
        }

        const blob = await response.blob();
        const objectUrl = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = objectUrl;
        link.download = suggestedName;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(objectUrl);

        showToast("Seu navegador não permite escolher a pasta pelo sistema. Verifique a configuração de downloads do navegador.", "info");
        return false;
    }

    async function handleServerExportDownload(button) {
        if (!button) return;
        const originalHtml = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Preparando...';

        try {
            await saveServerExportWithPicker(button.dataset.url, button.dataset.filename, button.dataset.mime);
            showToast("Arquivo salvo com sucesso.", "success");
        } catch (error) {
            if (error && error.name === "AbortError") {
                showToast("Salvamento cancelado.", "info");
            } else {
                showToast(error.message || "Erro ao salvar arquivo.", "error");
            }
        } finally {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    }

    async function exportDatabaseDump(triggerButton = btnExportDatabase, targetOutput = serverCheckExport) {
        if (!triggerButton) return;

        const confirmed = await adminConfirm({
            icon: "database",
            title: "Exportar base de dados",
            message: "Será gerado um arquivo SQL completo da base atual.",
            detail: "Essa operação pode demorar alguns instantes. O nome do arquivo incluirá o ambiente identificado, como localhost, teste ou produção.",
            confirmText: "Gerar exportação"
        });
        if (!confirmed) {
            return;
        }

        const originalHtml = triggerButton.innerHTML;
        triggerButton.disabled = true;
        triggerButton.innerHTML = '<span class="material-icons">hourglass_top</span>Exportando...';

        if (targetOutput) {
            targetOutput.style.display = "block";
            targetOutput.innerHTML = `
                <div class="server-export-status loading">
                    <span class="material-symbols-outlined">hourglass_top</span>
                    <div>
                        <strong>Exportando base de dados...</strong>
                        <p>O arquivo SQL completo será gerado em <code>includes/exports/database_dumps</code>.</p>
                    </div>
                </div>
            `;
        }

        try {
            const formData = new FormData();
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            if (triggerButton === btnExportDatabaseUpdate) {
                formData.append("context", "system_update");
            }

            const data = await fetchJson("includes/api/admin/admin_database_export.php", {
                method: "POST",
                body: formData
            });

            if (targetOutput) {
                const expectedMissing = Array.isArray(data.expected_missing_tables) ? data.expected_missing_tables : [];
                const warnings = Array.isArray(data.warnings) ? data.warnings : [];
                targetOutput.innerHTML = `
                    <div class="server-export-status ${expectedMissing.length ? "warning" : "success"}">
                        <span class="material-symbols-outlined">${expectedMissing.length ? "warning" : "download_done"}</span>
                        <div>
                            <strong>${expectedMissing.length ? "Exportação concluída com alerta crítico" : "Exportação concluída"}</strong>
                            <p>
                                Banco <b>${escapeHtml(data.database || "-")}</b> exportado em
                                <b>${escapeHtml(data.generated_at || "-")}</b>.
                                Ambiente: <b>${escapeHtml(data.environment || "-")}</b>.
                                Arquivo: <code>${escapeHtml(data.filename || "-")}</code>
                                (${escapeHtml(data.size_label || "-")}).
                            </p>
                            ${expectedMissing.length ? `
                                <div class="database-export-warning">
                                    <strong>Tabelas esperadas pelo projeto ausentes no banco exportado</strong>
                                    <p>O arquivo foi gerado, mas o banco atual não possui estrutura(s) que o código já utiliza. Regularize antes de usar este dump como base de atualização ou comparação.</p>
                                    <ul>
                                        ${expectedMissing.map((item) => `
                                            <li>
                                                <b>${escapeHtml(item.table || "-")}</b>
                                                <span>origem: <code>${escapeHtml(item.source || "includes/sql")}</code></span>
                                            </li>
                                        `).join("")}
                                    </ul>
                                </div>
                            ` : warnings.length ? `
                                <ul class="database-export-warning-list">
                                    ${warnings.map((warning) => `<li>${escapeHtml(warning)}</li>`).join("")}
                                </ul>
                            ` : ""}
                            <button type="button"
                                class="server-export-download"
                                data-url="${escapeHtml(data.download_url || "#")}"
                                data-filename="${escapeHtml(data.filename || "base.sql")}"
                                data-mime="application/sql">
                                <span class="material-symbols-outlined">download</span>
                                Salvar arquivo SQL
                            </button>
                        </div>
                    </div>
                `;
            }

            showToast("Base de dados exportada com sucesso.", "success");
        } catch (error) {
            if (targetOutput) {
                targetOutput.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao exportar a base</strong>
                            <p>${escapeHtml(error.message || "Erro ao exportar base de dados.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao exportar base de dados.", "error");
        } finally {
            triggerButton.disabled = false;
            triggerButton.innerHTML = originalHtml;
        }
    }

    btnExportDatabase?.addEventListener("click", () => exportDatabaseDump(btnExportDatabase, serverCheckExport));
    btnExportDatabaseUpdate?.addEventListener("click", () => exportDatabaseDump(btnExportDatabaseUpdate, serverUpdateDatabaseExport));

    async function exportProjectArchive(triggerButton = btnExportProjectUpdate, targetOutput = serverProjectExport) {
        if (!triggerButton) return;

        const confirmed = await adminConfirm({
            icon: "inventory_2",
            title: "Exportar projeto",
            message: "Gerar exportação completa do diretório do GLPI?",
            detail: "Esta ação pode demorar e consumir espaço em disco. Pastas internas de exportação, logs e backups temporários são ignoradas.",
            confirmText: "Exportar projeto"
        });
        if (!confirmed) {
            return;
        }

        const originalHtml = triggerButton.innerHTML;
        triggerButton.disabled = true;
        triggerButton.innerHTML = '<span class="material-icons">hourglass_top</span>Compactando...';

        if (targetOutput) {
            targetOutput.style.display = "block";
            targetOutput.innerHTML = `
                <div class="server-export-status loading">
                    <span class="material-symbols-outlined">hourglass_top</span>
                    <div>
                        <strong>Compactando diretório do projeto...</strong>
                        <p>O arquivo será gerado em <code>includes/exports/project_archives</code>. Exportações técnicas, logs, backups internos e dependências temporárias são ignorados para evitar recursão e arquivos gigantes.</p>
                    </div>
                </div>
            `;
        }

        try {
            const formData = new FormData();
            formData.append("csrf_token", window.CSRF_TOKEN || "");

            const data = await fetchJson("includes/api/admin/admin_project_export.php", {
                method: "POST",
                body: formData
            });

            if (targetOutput) {
                const excludedPaths = (data.excluded_paths || []).length
                    ? data.excluded_paths
                    : ["includes/exports/"];
                targetOutput.innerHTML = `
                    <div class="server-export-status success">
                        <span class="material-symbols-outlined">inventory_2</span>
                        <div>
                            <strong>Projeto compactado com sucesso</strong>
                            <div class="exp-res-meta">
                                <div class="exp-res-meta-row">
                                    <span>Arquivo</span>
                                    <code>${escapeHtml(data.filename || "-")}</code>
                                </div>
                                <div class="exp-res-meta-row">
                                    <span>Gerado em</span>
                                    <span>${escapeHtml(data.generated_at || "-")}</span>
                                </div>
                                <div class="exp-res-meta-row">
                                    <span>Tamanho</span>
                                    <span>${escapeHtml(data.size_label || "-")} (${escapeHtml(data.format || "-")}) &middot; ${escapeHtml(String(data.files || 0))} arquivo(s) &middot; ${escapeHtml(String(data.skipped || 0))} ignorado(s)</span>
                                </div>
                                <div class="exp-res-meta-row">
                                    <span>Descompactado</span>
                                    <span>${escapeHtml(data.source_label || "-")}</span>
                                </div>
                            </div>
                            <details class="exp-res-details">
                                <summary>O que NÃO é incluído (${escapeHtml(String(excludedPaths.length))} pasta(s))</summary>
                                <div class="exp-res-details-body">
                                    <ul>${excludedPaths.map((p) => `<li><code>${escapeHtml(p)}</code></li>`).join("")}</ul>
                                </div>
                            </details>
                            <p class="exp-res-note">
                                Preserva diretórios vazios operacionais e inclui permissões em
                                <code>${escapeHtml(data.metadata_file || "docs/project_structure_permissions.json")}</code>.
                            </p>
                            <button type="button"
                                class="server-export-download"
                                data-url="${escapeHtml(data.download_url || "#")}"
                                data-filename="${escapeHtml(data.filename || "glpi_project.zip")}"
                                data-mime="${data.format === "tar.gz" ? "application/gzip" : "application/zip"}">
                                <span class="material-symbols-outlined">download</span>
                                Salvar projeto
                            </button>
                        </div>
                    </div>
                `;
            }

            showToast("Diretório do projeto exportado com sucesso.", "success");
        } catch (error) {
            if (targetOutput) {
                targetOutput.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao compactar o projeto</strong>
                            <p>${escapeHtml(error.message || "Erro ao exportar diretório do projeto.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao exportar diretório do projeto.", "error");
        } finally {
            triggerButton.disabled = false;
            triggerButton.innerHTML = originalHtml;
        }
    }

    btnExportProjectTechnical?.addEventListener("click", () => exportProjectArchive(btnExportProjectTechnical, serverTechnicalProjectExport));
    btnExportProjectUpdate?.addEventListener("click", async () => {
        await exportProjectArchive(btnExportProjectUpdate, serverProjectExport);
        const chk = document.getElementById("chkIncludeDataExport");
        const serverUpdateDataExport = document.getElementById("serverUpdateDataExport");
        if (chk && chk.checked && serverUpdateDataExport) {
            showToast("Exportando dados de usuário...", "info");
            await exportDataArchive(null, serverUpdateDataExport);
        }
    });

    function renderDirUsageRows(entries) {
        if (!entries.length) {
            return `<p class="exp-res-note">Nenhum diretório encontrado.</p>`;
        }
        return entries.map((entry) => `
            <div class="dir-usage-row">
                <span class="material-symbols-outlined">${entry.type === "dir" ? "folder" : "description"}</span>
                <span class="dir-usage-name">${escapeHtml(entry.path)}</span>
                <span class="dir-usage-size">${escapeHtml(entry.size_label)}</span>
                <span class="dir-usage-badge ${entry.included ? "included" : "excluded"}">${entry.included ? "Incluído" : "Excluído"}</span>
            </div>
        `).join("");
    }

    const btnCheckProjectDirs = document.getElementById("btnCheckProjectDirs");
    const serverProjectDirsPreview = document.getElementById("serverProjectDirsPreview");
    const serverProjectDirsExcludedWrap = document.getElementById("serverProjectDirsExcludedWrap");
    const serverProjectDirsExcluded = document.getElementById("serverProjectDirsExcluded");

    btnCheckProjectDirs?.addEventListener("click", async () => {
        const originalHtml = btnCheckProjectDirs.innerHTML;
        btnCheckProjectDirs.disabled = true;
        btnCheckProjectDirs.innerHTML = '<span class="material-icons">hourglass_top</span>Verificando...';

        if (serverProjectDirsPreview) {
            serverProjectDirsPreview.style.display = "block";
            serverProjectDirsPreview.innerHTML = `<p class="exp-res-note">Calculando tamanho dos diretórios...</p>`;
        }

        try {
            const data = await fetchJson("includes/api/admin/admin_project_export_preview.php", { method: "GET" });
            const entries = data.entries || [];
            const included = entries.filter((e) => e.included);
            const excluded = entries.filter((e) => !e.included);

            if (serverProjectDirsPreview) {
                serverProjectDirsPreview.innerHTML = `
                    <div class="dir-usage-summary">
                        <span>Incluído: <strong>${escapeHtml(formatMb(data.included_bytes))}</strong></span>
                        <span>Excluído: <strong>${escapeHtml(formatMb(data.excluded_bytes))}</strong></span>
                    </div>
                    ${renderDirUsageRows(included)}
                `;
            }

            if (serverProjectDirsExcluded && serverProjectDirsExcludedWrap) {
                serverProjectDirsExcludedWrap.style.display = excluded.length ? "block" : "none";
                serverProjectDirsExcluded.innerHTML = renderDirUsageRows(excluded);
            }
        } catch (error) {
            if (serverProjectDirsPreview) {
                serverProjectDirsPreview.innerHTML = `<p class="exp-res-note">Erro ao verificar diretórios: ${escapeHtml(error.message || "falha desconhecida")}</p>`;
            }
            showToast(error.message || "Erro ao verificar diretórios.", "error");
        } finally {
            btnCheckProjectDirs.disabled = false;
            btnCheckProjectDirs.innerHTML = originalHtml;
        }
    });

    function formatMb(bytes) {
        return `${((bytes || 0) / 1024 / 1024).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 })} MB`;
    }

    async function exportDataArchive(triggerButton, targetOutput) {
        if (!triggerButton) return;

        const confirmed = await adminConfirm({
            icon: "folder_zip",
            title: "Exportar dados",
            message: "Gerar backup dos diretórios de dados (anexos, KB, logos)?",
            detail: "Inclui uploads/, base_conhecimento/ e includes/logos/ preservando a estrutura. Use junto com o Projeto + Banco para uma restauração completa.",
            confirmText: "Exportar dados"
        });
        if (!confirmed) return;

        const originalHtml = triggerButton.innerHTML;
        triggerButton.disabled = true;
        triggerButton.innerHTML = '<span class="material-icons">hourglass_top</span>Compactando...';

        if (targetOutput) {
            targetOutput.style.display = "block";
            targetOutput.innerHTML = `
                <div class="server-export-status loading">
                    <span class="material-symbols-outlined">hourglass_top</span>
                    <div>
                        <strong>Compactando dados...</strong>
                        <p>O arquivo será gerado em <code>includes/exports/data_archives</code>.</p>
                    </div>
                </div>
            `;
        }

        try {
            const formData = new FormData();
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            const data = await fetchJson("includes/api/admin/admin_data_export.php", { method: "POST", body: formData });

            if (targetOutput) {
                const dirRows = (data.data_dirs || []).map((d) => `
                    <li>
                        <code>${escapeHtml(d.path)}</code> —
                        ${d.exists ? `<b>${escapeHtml(String(d.files))}</b> arquivo(s), ${escapeHtml(d.size_label || "-")}` : `<em>não existe (vazio no manifesto)</em>`}
                    </li>
                `).join("");

                targetOutput.innerHTML = `
                    <div class="server-export-status success">
                        <span class="material-symbols-outlined">folder_zip</span>
                        <div>
                            <strong>Dados compactados com sucesso</strong>
                            <p>
                                Arquivo: <code>${escapeHtml(data.filename || "-")}</code>
                                (${escapeHtml(data.size_label || "-")}).
                                Conteúdo (descompactado): <b>${escapeHtml(data.source_label || "-")}</b>.
                                Total: <b>${escapeHtml(String(data.files || 0))}</b> arquivo(s) · Ignorados: <b>${escapeHtml(String(data.skipped || 0))}</b>.
                            </p>
                            <details class="server-export-muted" style="margin:4px 0;" open>
                                <summary style="cursor:pointer;font-weight:600;">Diretórios incluídos (${escapeHtml(String((data.data_dirs || []).length))})</summary>
                                <ul style="margin:6px 0 0 18px;">${dirRows}</ul>
                            </details>
                            <p class="server-export-muted">
                                Manifesto: <code>${escapeHtml(data.metadata_file || "docs/data_manifest.json")}</code>.
                            </p>
                            <button type="button"
                                class="server-export-download"
                                data-url="${escapeHtml(data.download_url || "#")}"
                                data-filename="${escapeHtml(data.filename || "glpi_data.zip")}"
                                data-mime="application/zip">
                                <span class="material-symbols-outlined">download</span>
                                Salvar dados
                            </button>
                        </div>
                    </div>
                `;
            }
            showToast("Dados exportados com sucesso.", "success");
        } catch (error) {
            if (targetOutput) {
                targetOutput.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao compactar os dados</strong>
                            <p>${escapeHtml(error.message || "Erro ao exportar dados.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao exportar dados.", "error");
        } finally {
            triggerButton.disabled = false;
            triggerButton.innerHTML = originalHtml;
        }
    }

    btnExportDataTechnical?.addEventListener("click", () => exportDataArchive(btnExportDataTechnical, serverTechnicalDataExport));

    function bindDatabaseDiffFileLabel(input, nameEl, iconEl, cardEl) {
        if (!input || !nameEl) return;
        const update = () => {
            const f = input.files?.[0];
            nameEl.textContent = f ? `${f.name} (${formatFileSize(f.size || 0)})` : "Selecionar arquivo";
            if (iconEl) iconEl.textContent = f ? "description" : "upload_file";
            if (cardEl) cardEl.classList.toggle("has-file", !!f);
        };
        input.addEventListener("change", update);
        update();
    }

    function formatFileSize(bytes) {
        const units = ["B", "KB", "MB", "GB"];
        let size = Number(bytes || 0);
        let unit = 0;
        while (size >= 1024 && unit < units.length - 1) {
            size /= 1024;
            unit++;
        }
        return `${size.toFixed(unit === 0 ? 0 : 1)} ${units[unit]}`;
    }

    function renderDatabaseDiffResult(data) {
        if (!databaseDiffResult) return;
        const summary = data.summary || {};
        const details = Array.isArray(data.details) ? data.details : [];
        const groups = [
            { type: "table_missing", title: "Tabelas novas no desenvolvimento", icon: "table_chart" },
            { type: "table_expected_absent_in_source", title: "Tabelas esperadas ausentes no banco exportado", icon: "report" },
            { type: "table_expected_missing_current", title: "Tabelas esperadas ausentes no banco atual", icon: "report" },
            { type: "table_expected_missing_development", title: "Tabelas esperadas ausentes no desenvolvimento", icon: "warning" },
            { type: "table_extra_production", title: "Tabelas existentes somente na produção", icon: "warning" },
            { type: "column_missing", title: "Colunas novas no desenvolvimento", icon: "view_column" },
            { type: "column_changed", title: "Colunas com definição diferente", icon: "compare_arrows" },
            { type: "column_extra_production", title: "Colunas existentes somente na produção", icon: "report" },
            { type: "index_missing", title: "Índices novos no desenvolvimento", icon: "speed" }
        ];
        const riskLabel = {
            low: "Baixo",
            medium: "Médio",
            high: "Alto",
            critical: "Crítico"
        };
        const detailTypeLabel = {
            table_missing: "Tabela nova",
            table_expected_absent_in_source: "Tabela esperada ausente",
            table_expected_missing_current: "Tabela esperada ausente",
            table_expected_missing_development: "Tabela esperada ausente no desenvolvimento",
            table_extra_production: "Tabela extra na produção",
            column_missing: "Coluna nova",
            column_changed: "Coluna alterada",
            column_extra_production: "Coluna extra na produção",
            index_missing: "Índice novo"
        };
        const renderDetail = (detail) => {
            const columns = Array.isArray(detail.columns) ? detail.columns : [];
            return `
                <article class="database-diff-detail risk-${escapeHtml(detail.risk || "medium")}">
                    <header>
                        <span>${escapeHtml(detail.object || "-")}</span>
                        <div>
                            <small>${escapeHtml(detailTypeLabel[detail.type] || "Diferença")}</small>
                            <small>Risco ${escapeHtml(riskLabel[detail.risk] || "Médio")}</small>
                        </div>
                    </header>
                    ${columns.length ? `
                        <div class="database-diff-table-summary">
                            <strong>${escapeHtml(detail.table || "-")}</strong>
                            <span>${escapeHtml(detail.column_count || columns.length)} coluna(s) no desenvolvimento</span>
                            <ul>
                                ${columns.map((column) => `<li><b>${escapeHtml(column.name || "-")}</b><code>${escapeHtml(column.definition || "-")}</code></li>`).join("")}
                            </ul>
                        </div>
                    ` : ""}
                    <dl>
                        <div>
                            <dt>Produção</dt>
                            <dd><code>${escapeHtml(detail.production || "-")}</code></dd>
                        </div>
                        <div>
                            <dt>Desenvolvimento</dt>
                            <dd><code>${escapeHtml(detail.development || "-")}</code></dd>
                        </div>
                        <div>
                            <dt>Ajuste sugerido</dt>
                            <dd><code>${escapeHtml(detail.suggested_sql || "-")}</code></dd>
                        </div>
                        <div>
                            <dt>Impacto na produção</dt>
                            <dd>${escapeHtml(detail.impact || "Revisar tecnicamente antes da aplicação.")}</dd>
                        </div>
                    </dl>
                </article>
            `;
        };
        databaseDiffResult.style.display = "block";
        databaseDiffResult.innerHTML = `
            <div class="server-export-status ${Number(summary.critical || 0) ? "warning" : "success"}">
                <span class="material-symbols-outlined">${Number(summary.critical || 0) ? "warning" : "difference"}</span>
                <div>
                    <strong>Comparação de bancos concluída</strong>
                    <p>
                        Produção: <code>${escapeHtml(data.production_file || "-")}</code> ·
                        Desenvolvimento: <code>${escapeHtml(data.development_file || "-")}</code>
                    </p>
                    <div class="database-diff-metrics">
                        <span><b>${escapeHtml(summary.tables_missing || 0)}</b><small>Tabelas novas</small></span>
                        <span><b>${escapeHtml(summary.columns_added || 0)}</b><small>Colunas novas</small></span>
                        <span><b>${escapeHtml(summary.columns_changed || 0)}</b><small>Colunas alteradas</small></span>
                        <span><b>${escapeHtml(summary.indexes_added || 0)}</b><small>Índices novos</small></span>
                        <span><b>${escapeHtml(summary.review || 0)}</b><small>Revisar</small></span>
                    </div>
                    ${details.length ? `
                        <div class="database-diff-details">
                            <div class="database-diff-details-head">
                                <strong>Relatório completo de diferenças</strong>
                                <span>${escapeHtml(details.length)} consideração(ões) técnica(s)</span>
                            </div>
                            <div class="database-diff-scroll">
                                ${groups.map((group) => {
                                    const items = details.filter((detail) => detail.type === group.type);
                                    if (!items.length) return "";
                                    return `
                                        <section class="database-diff-group">
                                            <header>
                                                <span class="material-symbols-outlined">${escapeHtml(group.icon)}</span>
                                                <div>
                                                    <strong>${escapeHtml(group.title)}</strong>
                                                    <small>${escapeHtml(items.length)} item(ns)</small>
                                                </div>
                                            </header>
                                            <div class="database-diff-group-items">
                                                ${items.map(renderDetail).join("")}
                                            </div>
                                        </section>
                                    `;
                                }).join("")}
                            </div>
                        </div>
                    ` : (data.notes || []).length ? `
                        <ul class="database-diff-notes">
                            ${data.notes.slice(0, 8).map((note) => `<li>${escapeHtml(note)}</li>`).join("")}
                        </ul>
                    ` : ""}
                    <div class="database-diff-actions">
                        <button type="button"
                            class="server-export-download"
                            data-url="${escapeHtml(data.download_url || "#")}"
                            data-filename="${escapeHtml(data.filename || "ajuste_banco.sql")}"
                            data-mime="application/sql">
                            <span class="material-symbols-outlined">download</span>
                            Salvar ajuste SQL
                        </button>
                    </div>
                </div>
            </div>
        `;
    }

    async function analyzeDatabaseDiff() {
        if (!btnAnalyzeDatabaseDiff || !databaseDiffProduction || !databaseDiffDevelopment) return;
        if (!databaseDiffProduction.files?.[0] || !databaseDiffDevelopment.files?.[0]) {
            showToast("Informe os arquivos de produção e desenvolvimento.", "info");
            return;
        }

        const originalHtml = btnAnalyzeDatabaseDiff.innerHTML;
        btnAnalyzeDatabaseDiff.disabled = true;
        btnAnalyzeDatabaseDiff.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Analisando...';
        if (databaseDiffResult) {
            databaseDiffResult.style.display = "block";
            databaseDiffResult.innerHTML = `
                <div class="server-export-status loading">
                    <span class="material-symbols-outlined">hourglass_top</span>
                    <div>
                        <strong>Analisando diferenças entre os bancos...</strong>
                        <p>${escapeHtml(databaseDiffFileLabel(databaseDiffProduction))} comparado com ${escapeHtml(databaseDiffFileLabel(databaseDiffDevelopment))}</p>
                    </div>
                </div>
            `;
        }

        try {
            const formData = new FormData();
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            formData.append("production_sql", databaseDiffProduction.files[0]);
            formData.append("development_sql", databaseDiffDevelopment.files[0]);

            const data = await fetchJson("includes/api/admin/admin_database_diff.php", {
                method: "POST",
                body: formData
            });
            renderDatabaseDiffResult(data);
            showToast(data.message || "Comparação concluída.", "success");
        } catch (error) {
            if (databaseDiffResult) {
                databaseDiffResult.style.display = "block";
                databaseDiffResult.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao comparar os bancos</strong>
                            <p>${escapeHtml(error.message || "Erro ao analisar os arquivos.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao comparar bancos.", "error");
        } finally {
            btnAnalyzeDatabaseDiff.disabled = false;
            btnAnalyzeDatabaseDiff.innerHTML = originalHtml;
        }
    }

    btnAnalyzeDatabaseDiff?.addEventListener("click", analyzeDatabaseDiff);
    bindDatabaseDiffFileLabel(
        databaseDiffProduction, databaseDiffProductionName,
        document.getElementById("databaseDiffProductionIcon"),
        document.getElementById("fuCardDbProd")
    );
    bindDatabaseDiffFileLabel(
        databaseDiffDevelopment, databaseDiffDevelopmentName,
        document.getElementById("databaseDiffDevelopmentIcon"),
        document.getElementById("fuCardDbDev")
    );
    bindDatabaseDiffFileLabel(
        document.getElementById("systemUpdatePackage"),
        document.getElementById("systemUpdatePackageName"),
        document.getElementById("systemUpdatePackageIcon"),
        document.getElementById("fuCardUpdatePkg")
    );

    function renderDatabaseInventory(data) {
        if (!databaseInventoryResult) return;
        const summary = data.summary || {};
        const tables = Array.isArray(data.tables) ? data.tables : [];
        const statusIcon = {
            used: "check_circle",
            possible: "help",
            unused: "warning"
        };
        databaseInventoryResult.style.display = "block";
        databaseInventoryResult.innerHTML = `
            <div class="server-export-status success">
                <span class="material-symbols-outlined">schema</span>
                <div>
                    <strong>Inventário de uso do banco concluído</strong>
                    <p>
                        Banco <code>${escapeHtml(summary.database || "-")}</code> analisado em
                        <b>${escapeHtml(summary.generated_at || "-")}</b>.
                        Arquivos varridos: <b>${escapeHtml(summary.files_scanned || 0)}</b>.
                    </p>
                    <div class="database-inventory-metrics">
                        <span><b>${escapeHtml(summary.tables_total || 0)}</b><small>Tabelas</small></span>
                        <span><b>${escapeHtml(summary.tables_used || 0)}</b><small>Usadas</small></span>
                        <span><b>${escapeHtml(summary.tables_possible || 0)}</b><small>Possível uso</small></span>
                        <span><b>${escapeHtml(summary.tables_no_reference || 0)}</b><small>Sem referência</small></span>
                    </div>
                    <div class="database-inventory-warning">
                        <span class="material-symbols-outlined">info</span>
                        <p>Sem referência aparente não significa seguro para excluir. Pode haver uso por SQL dinâmico, n8n, triggers, procedures, integrações ou relatórios externos.</p>
                    </div>
                    <div class="database-inventory-list">
                        ${tables.map((table) => {
                            const columns = Array.isArray(table.columns) ? table.columns : [];
                            const files = Array.isArray(table.files) ? table.files : [];
                            const referenced = columns.filter((column) => column.status === "used");
                            const possible = columns.filter((column) => column.status === "possible");
                            const unused = columns.filter((column) => column.status === "unused");
                            return `
                                <details class="database-inventory-table status-${escapeHtml(table.status || "unused")}">
                                    <summary>
                                        <span class="material-symbols-outlined">${escapeHtml(statusIcon[table.status] || "help")}</span>
                                        <div>
                                            <strong>${escapeHtml(table.name || "-")}</strong>
                                            <small>${escapeHtml(table.status_label || "-")} · ${escapeHtml(table.columns_total || 0)} coluna(s) · ${escapeHtml(table.files_total || 0)} arquivo(s)</small>
                                        </div>
                                    </summary>
                                    <div class="database-inventory-table-body">
                                        <div class="database-inventory-table-meta">
                                            <span><b>Engine</b>${escapeHtml(table.engine || "-")}</span>
                                            <span><b>Collation</b>${escapeHtml(table.collation || "-")}</span>
                                            <span><b>Linhas estimadas</b>${escapeHtml(table.rows_estimated ?? "-")}</span>
                                            <span><b>Observação</b>${escapeHtml(table.observation || "-")}</span>
                                        </div>
                                        ${files.length ? `
                                            <div class="database-inventory-files">
                                                <strong>Arquivos onde a tabela aparece</strong>
                                                <ul>${files.map((file) => `<li>${escapeHtml(file)}</li>`).join("")}</ul>
                                            </div>
                                        ` : ""}
                                        <div class="database-inventory-columns">
                                            ${[
                                                ["Campos referenciados", referenced],
                                                ["Campos com possível uso", possible],
                                                ["Campos sem referência aparente", unused]
                                            ].map(([title, items]) => `
                                                <section>
                                                    <strong>${escapeHtml(title)} <small>${escapeHtml(items.length)}</small></strong>
                                                    ${items.length ? `<ul>${items.map((column) => `
                                                        <li>
                                                            <b>${escapeHtml(column.name || "-")}</b>
                                                            <span>${escapeHtml(column.type || "-")}${column.key ? " · " + escapeHtml(column.key) : ""}${column.extra ? " · " + escapeHtml(column.extra) : ""}</span>
                                                            <em>${escapeHtml(column.reason || "-")}</em>
                                                            ${(column.files || []).length ? `<small>${column.files.map((file) => escapeHtml(file)).join(", ")}</small>` : ""}
                                                        </li>
                                                    `).join("")}</ul>` : `<p>Nenhum item neste grupo.</p>`}
                                                </section>
                                            `).join("")}
                                        </div>
                                    </div>
                                </details>
                            `;
                        }).join("")}
                    </div>
                </div>
            </div>
        `;
    }

    async function runDatabaseInventory() {
        if (!btnRunDatabaseInventory || !databaseInventoryResult) return;
        const confirmed = await adminConfirm({
            icon: "schema",
            title: "Executar inventário do banco",
            message: "Varrer o projeto completo em busca de uso de tabelas e campos?",
            detail: "A rotina é apenas diagnóstica e não altera banco, arquivos ou dados.",
            confirmText: "Executar inventário"
        });
        if (!confirmed) return;

        const originalHtml = btnRunDatabaseInventory.innerHTML;
        btnRunDatabaseInventory.disabled = true;
        btnRunDatabaseInventory.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Analisando...';
        databaseInventoryResult.style.display = "block";
        databaseInventoryResult.innerHTML = `
            <div class="server-export-status loading">
                <span class="material-symbols-outlined">hourglass_top</span>
                <div>
                    <strong>Executando inventário de uso do banco...</strong>
                    <p>Estamos cruzando tabelas, campos e arquivos do projeto. Esta etapa pode demorar alguns instantes.</p>
                </div>
            </div>
        `;

        try {
            const formData = new FormData();
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            const data = await fetchJson("includes/api/admin/admin_database_usage_inventory.php", {
                method: "POST",
                body: formData
            });
            renderDatabaseInventory(data);
            showToast(data.message || "Inventário concluído.", "success");
        } catch (error) {
            databaseInventoryResult.innerHTML = `
                <div class="server-export-status error">
                    <span class="material-symbols-outlined">error</span>
                    <div>
                        <strong>Falha ao executar inventário</strong>
                        <p>${escapeHtml(error.message || "Erro ao analisar uso do banco.")}</p>
                    </div>
                </div>
            `;
            showToast(error.message || "Erro ao executar inventário.", "error");
        } finally {
            btnRunDatabaseInventory.disabled = false;
            btnRunDatabaseInventory.innerHTML = originalHtml;
        }
    }

    btnRunDatabaseInventory?.addEventListener("click", runDatabaseInventory);

    function renderSystemManifestResult(result) {
        if (!serverManifestExport) return;
        const manifest = result?.manifest || {};
        const summary = manifest.summary || {};
        const inventory = manifest.code_inventory?.summary || {};
        serverManifestExport.style.display = "block";
        serverManifestExport.innerHTML = `
            <div class="server-export-status success">
                <span class="material-symbols-outlined">fact_check</span>
                <div>
                    <strong>Extrato de versão gerado</strong>
                    <p>
                        Gerado em <b>${escapeHtml(manifest.app?.generated_at || "-")}</b>.
                        Versão: <b>${escapeHtml(manifest.app?.version_label || manifest.app?.version || "-")}</b>.
                        Arquivos: <b>${escapeHtml(String(summary.files || 0))}</b>.
                        Rotas: <b>${escapeHtml(String(summary.routes || 0))}</b>.
                        Tabelas: <b>${escapeHtml(String(summary.tables || 0))}</b>.
                        Funções: <b>${escapeHtml(String(inventory.php_functions || 0))}</b>.
                        Fetch: <b>${escapeHtml(String(inventory.fetch_calls || 0))}</b>.
                        Arquivo: <code>${escapeHtml(result?.filename || "system_manifest.json")}</code>
                        (${escapeHtml(result?.size_label || "-")}).
                    </p>
                    <button type="button"
                        class="server-export-download"
                        data-url="${escapeHtml(result?.download_url || "#")}"
                        data-filename="${escapeHtml(result?.filename || "system_manifest.json")}"
                        data-mime="application/json">
                        <span class="material-symbols-outlined">download</span>
                        Salvar extrato JSON
                    </button>
                </div>
            </div>
        `;
    }

    async function generateSystemManifest() {
        if (!btnGenerateSystemManifest) return;

        const originalHtml = btnGenerateSystemManifest.innerHTML;
        btnGenerateSystemManifest.disabled = true;
        btnGenerateSystemManifest.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Gerando...';

        if (serverManifestExport) {
            serverManifestExport.style.display = "block";
            serverManifestExport.innerHTML = `
                <div class="server-export-status loading">
                    <span class="material-symbols-outlined">hourglass_top</span>
                    <div>
                        <strong>Gerando extrato de versão...</strong>
                        <p>Mapeando arquivos, rotas, funcionalidades administrativas, banco de dados e requisitos do ambiente.</p>
                    </div>
                </div>
            `;
        }

        try {
            const formData = new FormData();
            formData.append("action", "generate");
            formData.append("csrf_token", window.CSRF_TOKEN || "");

            const data = await fetchJson("includes/api/admin/admin_system_manifest.php", {
                method: "POST",
                body: formData
            });

            renderSystemManifestResult(data.result || {});
            showToast("Extrato de versão gerado com sucesso.", "success");
        } catch (error) {
            if (serverManifestExport) {
                serverManifestExport.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao gerar extrato</strong>
                            <p>${escapeHtml(error.message || "Erro ao gerar extrato de versão.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao gerar extrato de versão.", "error");
        } finally {
            btnGenerateSystemManifest.disabled = false;
            btnGenerateSystemManifest.innerHTML = originalHtml;
        }
    }

    btnGenerateSystemManifest?.addEventListener("click", generateSystemManifest);

    async function loadLatestSystemManifest() {
        if (!btnLoadSystemManifest) return;
        const originalHtml = btnLoadSystemManifest.innerHTML;
        btnLoadSystemManifest.disabled = true;
        btnLoadSystemManifest.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Carregando...';

        try {
            const data = await fetchJson("includes/api/admin/admin_system_manifest.php?action=latest");
            if (!data.latest) {
                if (serverManifestExport) {
                    serverManifestExport.style.display = "block";
                    serverManifestExport.innerHTML = `
                        <div class="server-export-status warning">
                            <span class="material-symbols-outlined">info</span>
                            <div>
                                <strong>Nenhum extrato gerado</strong>
                                <p>Clique em <b>Gerar extrato</b> para criar o primeiro mapeamento técnico do sistema.</p>
                            </div>
                        </div>
                    `;
                }
                return;
            }

            renderSystemManifestResult(data.latest);
            showToast("Último extrato carregado.", "success");
        } catch (error) {
            showToast(error.message || "Erro ao carregar último extrato.", "error");
        } finally {
            btnLoadSystemManifest.disabled = false;
            btnLoadSystemManifest.innerHTML = originalHtml;
        }
    }

    btnLoadSystemManifest?.addEventListener("click", loadLatestSystemManifest);

    function systemUpdateRiskStatus(report) {
        const score = Number(report?.confidence?.score || 0);
        const checks = Array.isArray(report?.checks) ? report.checks : [];
        const schema = report?.schema_analysis || {};
        const comparison = report?.comparison || {};
        const sql = report?.sql_analysis || {};
        const manifest = report?.manifest_analysis || {};
        const hasError = checks.some((check) => check.status === "error") || (schema.status === "error");
        const hasStructuralRisk = Number(schema.risky_changes_count || 0) > 0
            || Number(schema.tables_removed_count || 0) > 0
            || Number(schema.columns_removed_count || 0) > 0;
        const hasUpdateRisk = Number(comparison.critical_changed_count || 0) > 0
            || Number(comparison.removed_count || 0) > 0
            || !!sql.has_destructive_sql
            || Number(manifest.routes_removed_count || 0) > 0
            || Number(manifest.features_removed_count || 0) > 0
            || Number(manifest.sensitive_usages_delta || 0) > 0
            || hasStructuralRisk;

        if (hasError || score < 50) {
            return {
                key: "danger",
                icon: "block",
                title: "Não aplicar ainda",
                text: "Existem riscos relevantes. Revise os erros, a estrutura do banco e os arquivos críticos antes de avançar."
            };
        }
        if (hasUpdateRisk || score < 85) {
            return {
                key: "warning",
                icon: "warning",
                title: "Avançar com atenção",
                text: "A atualização parece possível, mas há pontos que precisam de revisão técnica antes da troca de versão."
            };
        }
        return {
            key: "success",
            icon: "verified",
            title: "Pode avançar para preparação",
            text: "O pacote oficial foi analisado sem riscos relevantes. Observações técnicas, quando existirem, ficam no relatório para conferência."
        };
    }

    function renderSystemUpdateCodes(items, emptyText = "Nenhum item encontrado.", limit = 40) {
        const list = Array.isArray(items) ? items.filter(Boolean) : [];
        if (!list.length) {
            return `<p class="system-update-empty">${escapeHtml(emptyText)}</p>`;
        }
        const visible = list.slice(0, limit);
        const remaining = list.length - visible.length;
        return `
            <div class="system-update-code-list">
                ${visible.map((item) => `<code>${escapeHtml(typeof item === "string" ? item : JSON.stringify(item))}</code>`).join("")}
                ${remaining > 0 ? `<small>+ ${escapeHtml(String(remaining))} item(ns) oculto(s) no resumo.</small>` : ""}
            </div>
        `;
    }

    function renderSystemUpdateSection(title, icon, status, body, open = false) {
        return `
            <details class="system-update-report-section ${escapeHtml(status || "ok")}" ${open ? "open" : ""}>
                <summary>
                    <span class="material-symbols-outlined">${escapeHtml(icon || "fact_check")}</span>
                    <strong>${escapeHtml(title)}</strong>
                </summary>
                <div class="system-update-report-body">${body}</div>
            </details>
        `;
    }

    function renderSystemUpdateProgress(activeIndex = 0) {
        const steps = [
            ["inventory_2", "Validando pacote"],
            ["upload_file", "Enviando arquivo"],
            ["unarchive", "Extraindo em staging"],
            ["verified", "Validando checksums"],
            ["difference", "Comparando projeto"],
            ["database", "Analisando banco"],
            ["fact_check", "Gerando relatório"]
        ];

        return `
            <div class="system-update-progress">
                <div>
                    <strong>Analisando pacote de atualização...</strong>
                    <p>O processo pode demorar em pacotes grandes. Acompanhe a etapa atual abaixo.</p>
                </div>
                <ol>
                    ${steps.map((step, index) => `
                        <li class="${index < activeIndex ? "done" : (index === activeIndex ? "active" : "")}">
                            <span class="material-symbols-outlined">${step[0]}</span>
                            <small>${step[1]}</small>
                        </li>
                    `).join("")}
                </ol>
            </div>
        `;
    }

    function renderSystemUpdateReport(report) {
        if (!systemUpdateResult) return;
        const comparison = report.comparison || {};
        const sql = report.sql_analysis || {};
        const schema = report.schema_analysis || {};
        const manifestAnalysis = report.manifest_analysis || {};
        const officialPackage = !!report.package?.official_package;
        const confidence = report.confidence || {};
        const checks = Array.isArray(report.checks) ? report.checks : [];
        const critical = Array.isArray(comparison.critical_changed) ? comparison.critical_changed : [];
        const schemaRisk = Array.isArray(schema.risky_changes) ? schema.risky_changes : [];
        const schemaChanged = Array.isArray(schema.columns_changed) ? schema.columns_changed : [];
        const expectedMissingCurrent = Array.isArray(schema.expected_missing_current) ? schema.expected_missing_current : [];
        const expectedMissingNew = Array.isArray(schema.expected_missing_new) ? schema.expected_missing_new : [];
        const preinstall = report.preinstall_plan || {};
        const preinstallStatus = preinstall.status === "blocked" ? "error" : (preinstall.status === "caution" ? "warning" : "ok");
        const preinstallSteps = Array.isArray(preinstall.process_steps) ? preinstall.process_steps : [];
        const preinstallWarnings = Array.isArray(preinstall.warnings) ? preinstall.warnings : [];
        const preinstallBlockers = Array.isArray(preinstall.blockers) ? preinstall.blockers : [];
        const preinstallPermissions = Array.isArray(preinstall.permission_targets) ? preinstall.permission_targets : [];
        const changedDetails = Array.isArray(comparison.changed_details) ? comparison.changed_details : [];
        const internalSymbols = manifestAnalysis.internal_symbols || {};
        const databaseObjects = manifestAnalysis.database_objects || {};
        const recommendation = systemUpdateRiskStatus(report);
        const errorChecks = checks.filter((check) => check.status === "error");
        const warningChecks = checks.filter((check) => check.status === "warning");
        const packageManifest = report.package?.package_manifest || {};
        // Ativa o passo 3 (banco) após análise bem-sucedida
        if (report.analysis_id && systemUpdateDbStep) {
            systemUpdateDbStep.open = true;
            if (systemUpdateDbResult) {
                systemUpdateDbResult.innerHTML = `
                    <div class="system-update-next-step">
                        <div>
                            <small>Passo 3 — Banco de dados</small>
                            <strong>Comparar schema do pacote com o banco atual</strong>
                            <p>Exporta o schema atual, compara com o schema do pacote e lista os ajustes necessários. Nenhuma alteração é feita nesta etapa.</p>
                        </div>
                        <div class="system-update-cycle-actions">
                            <button type="button" class="btn-add-type system-update-db-diff-btn"
                                data-analysis-id="${escapeHtml(String(report.analysis_id))}">
                                <span class="material-symbols-outlined">difference</span>
                                Analisar banco de dados
                            </button>
                        </div>
                    </div>`;
            }
        }

        const safeCycleHtml = report.analysis_id ? `
            <div class="system-update-next-step">
                <div>
                    <small>Próximo passo seguro</small>
                    <strong>Preparar ciclo em modo simulação</strong>
                    <p>Gera backup do projeto, backup da base e um plano de aplicação, sem trocar arquivos e sem executar SQL.</p>
                </div>
                <div class="system-update-cycle-actions">
                    <button type="button" class="btn-add-type system-update-prepare-btn" data-analysis-id="${escapeHtml(String(report.analysis_id))}">
                        <span class="material-symbols-outlined">play_lesson</span>
                        Preparar ciclo seguro
                    </button>
                </div>
            </div>
        ` : `
            <div class="server-export-status warning">
                <span class="material-symbols-outlined">info</span>
                <div>
                    <strong>Análise sem identificador</strong>
                    <p>Não foi possível habilitar a preparação do ciclo seguro para esta análise.</p>
                </div>
            </div>
        `;
        if (systemUpdateSafeCycleResult) {
            systemUpdateSafeCycleResult.innerHTML = safeCycleHtml;
        }
        if (systemUpdateSafeCycleStep) {
            systemUpdateSafeCycleStep.open = !!report.analysis_id;
        }

        const summaryStatus = recommendation.key === "danger" ? "error" : recommendation.key;
        const summaryBody = `
            <div class="system-update-executive ${escapeHtml(recommendation.key)}">
                <span class="material-symbols-outlined">${escapeHtml(recommendation.icon)}</span>
                <div>
                    <small>Recomendação final</small>
                    <strong>${escapeHtml(recommendation.title)}</strong>
                    <p>${escapeHtml(recommendation.text)}</p>
                </div>
            </div>

            <div class="system-update-score">
                <span>${escapeHtml(String(confidence.score ?? 0))}%</span>
                <div>
                    <strong>${escapeHtml(confidence.label || "Análise concluída")}</strong>
                    <p>
                        ${officialPackage ? "<b>Pacote oficial validado com checksums.</b> " : "<b>Pacote não oficial.</b> "}
                        Versão atual: <b>${escapeHtml(manifestAnalysis.current_version || "-")}</b>.
                        Versão do pacote: <b>${escapeHtml(manifestAnalysis.package_version || packageManifest.app?.version_label || "-")}</b>.
                    </p>
                    <p>
                        Staging: <code>${escapeHtml(report.staging?.path || "-")}</code>.
                        Relatório: <code>${escapeHtml(report.report_path || "-")}</code>.
                    </p>
                    ${report.report_download_url ? `
                        <button type="button"
                            class="server-export-download system-update-report-download"
                            data-url="${escapeHtml(report.report_download_url)}"
                            data-filename="${escapeHtml((report.report_path || "analysis_report.json").split("/").pop() || "analysis_report.json")}"
                            data-mime="application/json">
                            <span class="material-symbols-outlined">download</span>
                            Salvar relatório JSON
                        </button>
                    ` : ""}
                </div>
            </div>

            <div class="system-update-metrics">
                <span><strong>${escapeHtml(String(comparison.added_count || 0))}</strong><small>Novos</small></span>
                <span><strong>${escapeHtml(String(comparison.changed_count || 0))}</strong><small>Alterados</small></span>
                <span><strong>${escapeHtml(String(comparison.removed_count || 0))}</strong><small>Removidos</small></span>
                <span><strong>${escapeHtml(String(comparison.critical_changed_count || 0))}</strong><small>Críticos</small></span>
                <span><strong>${escapeHtml(String(sql.scripts_count || 0))}</strong><small>Scripts SQL</small></span>
            </div>

            <div class="system-update-alerts">
                <article class="${errorChecks.length ? "error" : "ok"}">
                    <span class="material-symbols-outlined">${errorChecks.length ? "error" : "check_circle"}</span>
                    <div>
                        <strong>Erros bloqueantes</strong>
                        <p>${errorChecks.length ? `${escapeHtml(String(errorChecks.length))} ocorrência(s) exigem correção antes de avançar.` : "Nenhum erro bloqueante detectado."}</p>
                    </div>
                </article>
                <article class="${warningChecks.length ? "warning" : "ok"}">
                    <span class="material-symbols-outlined">${warningChecks.length ? "warning" : "check_circle"}</span>
                    <div>
                        <strong>Avisos técnicos</strong>
                        <p>${warningChecks.length ? `${escapeHtml(String(warningChecks.length))} ponto(s) precisam de revisão.` : "Nenhum aviso técnico relevante."}</p>
                    </div>
                </article>
            </div>
        `;

        const moduleBreakdownHtml = renderModuleBreakdown(report.module_breakdown, report.analysis_id);

        systemUpdateResult.innerHTML = `
            <div class="system-update-report">
                ${moduleBreakdownHtml ? `
                <div style="padding:14px 16px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-bottom:10px">
                    ${moduleBreakdownHtml}
                </div>` : ""}
                ${renderSystemUpdateSection("Resumo da análise", recommendation.icon, summaryStatus, summaryBody, false)}
                ${renderSystemUpdateSection("Pré-instalação controlada", "rule_settings", preinstallStatus, `
                    <div class="system-update-preinstall ${escapeHtml(preinstall.status || "ready")}">
                        <div class="system-update-preinstall-head">
                            <span>${escapeHtml(String(preinstall.confidence_score ?? confidence.score ?? 0))}%</span>
                            <div>
                                <strong>${escapeHtml(preinstall.label || "Plano de pré-instalação")}</strong>
                                <p>${escapeHtml(preinstall.message || "Plano gerado para validar o pacote em ambiente separado.")}</p>
                                <p>
                                    Staging: <code>${escapeHtml(preinstall.staging_path || report.staging?.path || "-")}</code>.
                                    Plano: <code>${escapeHtml(preinstall.plan_path || "-")}</code>.
                                </p>
                                ${preinstall.plan_download_url ? `
                                    <button type="button"
                                        class="server-export-download system-update-report-download"
                                        data-url="${escapeHtml(preinstall.plan_download_url)}"
                                        data-filename="${escapeHtml((preinstall.plan_path || "preinstall_plan.json").split("/").pop() || "preinstall_plan.json")}"
                                        data-mime="application/json">
                                        <span class="material-symbols-outlined">download</span>
                                        Salvar plano JSON
                                    </button>
                                ` : ""}
                            </div>
                        </div>
                        <div class="system-update-step-grid">
                            ${preinstallSteps.map((step) => `
                                <article class="${escapeHtml(step.status || "done")}">
                                    <span class="material-symbols-outlined">${step.status === "error" ? "error" : (step.status === "warning" ? "warning" : "check_circle")}</span>
                                    <div>
                                        <strong>${escapeHtml(step.title || "-")}</strong>
                                        <p>${escapeHtml(step.description || "")}</p>
                                    </div>
                                </article>
                            `).join("")}
                        </div>
                        <div class="system-update-metrics compact">
                            <span><strong>${escapeHtml(String(preinstall.file_operations?.added_count || 0))}</strong><small>Novos</small></span>
                            <span><strong>${escapeHtml(String(preinstall.file_operations?.changed_count || 0))}</strong><small>Alterados</small></span>
                            <span><strong>${escapeHtml(String(preinstall.file_operations?.removed_count || 0))}</strong><small>Removidos</small></span>
                            <span><strong>${escapeHtml(String(preinstall.database_operations?.migration_scripts_count || 0))}</strong><small>Migrações SQL</small></span>
                            <span><strong>${escapeHtml(String(preinstall.database_operations?.risky_changes_count || 0))}</strong><small>Riscos DB</small></span>
                        </div>
                        <h4>Bloqueios</h4>
                        ${renderSystemUpdateCodes(preinstallBlockers, "Nenhum bloqueio detectado.")}
                        <h4>Avisos para revisar</h4>
                        ${renderSystemUpdateCodes(preinstallWarnings, "Nenhum aviso pendente.")}
                        <h4>Permissões que serão conferidas no Linux</h4>
                        ${renderSystemUpdateCodes(preinstallPermissions.map((item) => `${item.path}: ${item.expected}`), "Nenhuma permissão adicional listada.")}
                        <p><b>Próxima ação:</b> ${escapeHtml(preinstall.next_action || "Executar primeiro com pacote idêntico e conferir o relatório.")}</p>
                    </div>
                `, true)}

                ${renderSystemUpdateSection("Validações gerais", "rule", errorChecks.length ? "error" : (warningChecks.length ? "warning" : "ok"), `
                    <div class="system-update-checks">
                        ${checks.map((check) => `
                            <article class="${escapeHtml(check.status || "warning")}">
                                <span class="material-symbols-outlined">${check.status === "ok" ? "check_circle" : (check.status === "error" ? "error" : "warning")}</span>
                                <div>
                                    <strong>${escapeHtml(check.label || "-")}</strong>
                                    <p>${escapeHtml(check.message || "")}</p>
                                </div>
                            </article>
                        `).join("")}
                    </div>
                `, true)}

                ${renderSystemUpdateSection("Arquivos do projeto", "difference", critical.length ? "warning" : "ok", `
                    <div class="system-update-metrics compact">
                        <span><strong>${escapeHtml(String(comparison.added_count || 0))}</strong><small>Novos</small></span>
                        <span><strong>${escapeHtml(String(comparison.changed_count || 0))}</strong><small>Alterados</small></span>
                        <span><strong>${escapeHtml(String(comparison.removed_count || 0))}</strong><small>Removidos</small></span>
                        <span><strong>${escapeHtml(String(comparison.critical_changed_count || 0))}</strong><small>Críticos</small></span>
                    </div>
                    <h4>Arquivos críticos</h4>
                    ${renderSystemUpdateCodes(critical, "Nenhum arquivo crítico alterado ou removido.")}
                    <h4>Arquivos novos</h4>
                    ${renderSystemUpdateCodes(comparison.added || [], "Nenhum arquivo novo listado.", 25)}
                    <h4>Arquivos alterados detalhados</h4>
                    ${renderSystemUpdateCodes(changedDetails.map((item) => {
                        const delta = Number(item.size_delta || 0);
                        const deltaLabel = delta === 0 ? "mesmo tamanho" : `${delta > 0 ? "+" : ""}${delta} bytes`;
                        const signals = Array.isArray(item.signals) && item.signals.length ? ` | ${item.signals.join(", ")}` : "";
                        const beforeHash = String(item.current_sha256 || "").slice(0, 12);
                        const afterHash = String(item.package_sha256 || "").slice(0, 12);
                        return `${item.path} | ${deltaLabel} | ${beforeHash} -> ${afterHash}${signals}`;
                    }), "Nenhum arquivo alterado listado.", 35)}
                    <h4>Arquivos removidos</h4>
                    ${renderSystemUpdateCodes(comparison.removed || [], "Nenhum arquivo removido listado.", 25)}
                `)}

                ${renderSystemUpdateSection("Banco de dados", "database", schema.status === "error" ? "error" : (schema.status === "warning" || !schema.provided ? "warning" : "ok"), `
                    <p>${escapeHtml(schema.message || "Estrutura SQL da nova versão não enviada.")}</p>
                    ${schema.ignored_data_statements_count ? `<p><b>Dados ignorados:</b> ${escapeHtml(schema.ignored_data_message || "")}</p>` : ""}
                    <div class="system-update-metrics compact">
                        <span><strong>${escapeHtml(String(schema.tables_added_count || 0))}</strong><small>Tabelas novas</small></span>
                        <span><strong>${escapeHtml(String(schema.tables_removed_count || 0))}</strong><small>Tabelas removidas</small></span>
                        <span><strong>${escapeHtml(String(schema.columns_added_count || 0))}</strong><small>Colunas novas</small></span>
                        <span><strong>${escapeHtml(String(schema.columns_removed_count || 0))}</strong><small>Colunas removidas</small></span>
                        <span><strong>${escapeHtml(String(schema.risky_changes_count || 0))}</strong><small>Riscos</small></span>
                        <span><strong>${escapeHtml(String(schema.expected_missing_current_count || 0))}</strong><small>Esperadas ausentes</small></span>
                    </div>
                    <h4>Tabelas esperadas ausentes no banco atual</h4>
                    ${renderSystemUpdateCodes(expectedMissingCurrent.map((item) => `${item.table || "-"} | origem: ${item.source || "includes/sql"}`), "Nenhuma tabela esperada ausente no banco atual.")}
                    <h4>Tabelas esperadas ausentes na nova estrutura</h4>
                    ${renderSystemUpdateCodes(expectedMissingNew.map((item) => `${item.table || "-"} | origem: ${item.source || "includes/sql"}`), "Nenhuma tabela esperada ausente na nova estrutura.")}
                    <h4>Riscos na estrutura</h4>
                    ${renderSystemUpdateCodes(schemaRisk, "Nenhum risco de estrutura identificado.")}
                    <h4>Colunas alteradas</h4>
                    ${renderSystemUpdateCodes(schemaChanged, "Nenhuma coluna alterada listada.", 30)}
                `)}

                ${renderSystemUpdateSection("Scripts SQL", "terminal", sql.has_destructive_sql ? "error" : "ok", `
                    <p>${sql.has_destructive_sql ? "Há script de migração com comando destrutivo." : ((sql.destructive_reference_count || 0) > 0 ? "Comandos DROP/TRUNCATE aparecem apenas em scripts de instalação ou referência." : "Nenhum comando destrutivo encontrado.")}</p>
                    ${renderSystemUpdateCodes((sql.scripts || []).map((script) => `${script.path} | ${script.category || "referência"} | CREATE ${script.creates} · ALTER ${script.alters} · DROP ${script.drops} · TRUNCATE ${script.truncates}`), "Nenhum script SQL encontrado.")}
                `)}

                ${renderSystemUpdateSection("Extrato técnico", "fact_check", manifestAnalysis.status || "limited", `
                    <p>${escapeHtml(manifestAnalysis.message || "Pacote sem extrato técnico oficial.")}</p>
                    <div class="system-update-metrics compact">
                        <span><strong>${escapeHtml(String(manifestAnalysis.routes_added_count || 0))}</strong><small>Rotas novas</small></span>
                        <span><strong>${escapeHtml(String(manifestAnalysis.routes_removed_count || 0))}</strong><small>Rotas removidas</small></span>
                        <span><strong>${escapeHtml(String(manifestAnalysis.features_added_count || 0))}</strong><small>Funções novas</small></span>
                        <span><strong>${escapeHtml(String(manifestAnalysis.features_removed_count || 0))}</strong><small>Funções removidas</small></span>
                        <span><strong>${escapeHtml(String(manifestAnalysis.sensitive_usages_delta || 0))}</strong><small>Delta sensível</small></span>
                    </div>
                    <div class="system-update-metrics compact">
                        <span><strong>${escapeHtml(String(internalSymbols.added_total || 0))}</strong><small>Símbolos novos</small></span>
                        <span><strong>${escapeHtml(String(internalSymbols.removed_total || 0))}</strong><small>Símbolos removidos</small></span>
                        <span><strong>${escapeHtml(String(databaseObjects.added_total || 0))}</strong><small>Objetos DB novos</small></span>
                        <span><strong>${escapeHtml(String(databaseObjects.changed_total || 0))}</strong><small>Objetos DB alterados</small></span>
                        <span><strong>${escapeHtml(String(databaseObjects.removed_total || 0))}</strong><small>Objetos DB removidos</small></span>
                    </div>
                    <h4>Rotas novas</h4>
                    ${renderSystemUpdateCodes(manifestAnalysis.routes_added || [], "Nenhuma rota nova listada.", 25)}
                    <h4>Rotas removidas</h4>
                    ${renderSystemUpdateCodes(manifestAnalysis.routes_removed || [], "Nenhuma rota removida listada.", 25)}
                    <h4>Funções, métodos, classes e variáveis removidas</h4>
                    ${renderSystemUpdateCodes([
                        ...(internalSymbols.php_functions?.removed || []),
                        ...(internalSymbols.php_methods?.removed || []),
                        ...(internalSymbols.php_classes?.removed || []),
                        ...(internalSymbols.php_variables?.removed || []),
                        ...(internalSymbols.js_functions?.removed || []),
                        ...(internalSymbols.js_variables?.removed || [])
                    ], "Nenhum símbolo interno removido.", 35)}
                    <h4>Objetos de banco alterados ou removidos</h4>
                    ${renderSystemUpdateCodes([
                        ...(databaseObjects.views?.changed || []).map((item) => `VIEW alterada: ${item}`),
                        ...(databaseObjects.views?.removed || []).map((item) => `VIEW removida: ${item}`),
                        ...(databaseObjects.routines?.changed || []).map((item) => `ROUTINE alterada: ${item}`),
                        ...(databaseObjects.routines?.removed || []).map((item) => `ROUTINE removida: ${item}`),
                        ...(databaseObjects.triggers?.changed || []).map((item) => `TRIGGER alterado: ${item}`),
                        ...(databaseObjects.triggers?.removed || []).map((item) => `TRIGGER removido: ${item}`),
                        ...(databaseObjects.events?.changed || []).map((item) => `EVENT alterado: ${item}`),
                        ...(databaseObjects.events?.removed || []).map((item) => `EVENT removido: ${item}`)
                    ], "Nenhuma view, procedure, function, trigger ou event alterado/removido.", 35)}
                `)}
            </div>
        `;
    }

    async function exportDatabaseSchema() {
        if (!btnExportDatabaseSchema) return;
        const originalHtml = btnExportDatabaseSchema.innerHTML;
        btnExportDatabaseSchema.disabled = true;
        btnExportDatabaseSchema.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Preparando...';

        try {
            const data = latestDatabaseSchemaExport || await generateCurrentDatabaseSchema(false);
            await saveServerExportWithPicker(data.download_url, data.filename || "estrutura.sql", "application/sql");
            showToast("Estrutura atual exportada com sucesso.", "success");
        } catch (error) {
            if (error && error.name === "AbortError") {
                showToast("Salvamento cancelado.", "info");
            } else {
                showToast(error.message || "Erro ao exportar estrutura atual.", "error");
            }
        } finally {
            btnExportDatabaseSchema.disabled = false;
            btnExportDatabaseSchema.innerHTML = originalHtml;
        }
    }

    btnExportDatabaseSchema?.addEventListener("click", exportDatabaseSchema);

    async function exportUpdatePackage() {
        if (!btnExportUpdatePackage) return;
        const originalHtml = btnExportUpdatePackage.innerHTML;
        btnExportUpdatePackage.disabled = true;
        btnExportUpdatePackage.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Gerando...';

        try {
            const formData = new FormData();
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            const data = await fetchJson("includes/api/admin/admin_update_package_export.php", {
                method: "POST",
                body: formData
            });
            if (systemUpdatePackageExport) {
                systemUpdatePackageExport.innerHTML = `
                    <div class="server-export-status success">
                        <span class="material-symbols-outlined">verified</span>
                        <div>
                            <strong>Pacote oficial gerado com checksums</strong>
                            <p>
                                Arquivo: <code>${escapeHtml(data.filename || "-")}</code>
                                (${escapeHtml(data.size_label || "-")}).
                                Versão: <b>${escapeHtml(data.app_version_label || data.app_version || "-")}</b>.
                                Projeto: <b>${escapeHtml(String(data.project_files || 0))}</b> arquivo(s).
                                Banco: <b>${escapeHtml(String(data.schema_tables || 0))}</b> tabela(s).
                            </p>
                            <p>
                                Caminho interno no servidor:
                                <code>${escapeHtml(data.relative_path || "includes/exports/update_packages/" + (data.filename || ""))}</code>
                            </p>
                            <p>SHA-256 do pacote: <code>${escapeHtml(data.sha256 || "-")}</code></p>
                            <button type="button"
                                class="server-export-download"
                                data-url="${escapeHtml(data.download_url || "#")}"
                                data-filename="${escapeHtml(data.filename || "glpi_pacote_oficial_atualizacao.zip")}"
                                data-mime="application/zip">
                                <span class="material-symbols-outlined">download</span>
                                Salvar pacote oficial
                            </button>
                        </div>
                    </div>
                `;
                systemUpdatePackageExport.scrollIntoView({ behavior: "smooth", block: "nearest" });
            } else if (systemUpdateResult) {
                systemUpdateResult.innerHTML = `
                    <div class="server-export-status success">
                        <span class="material-symbols-outlined">verified</span>
                        <div>
                            <strong>Pacote oficial gerado com checksums</strong>
                            <p>Arquivo: <code>${escapeHtml(data.filename || "-")}</code> (${escapeHtml(data.size_label || "-")}).</p>
                        </div>
                    </div>
                `;
            }
            showToast("Pacote oficial gerado. Use Salvar pacote oficial para escolher onde guardar.", "success");
        } catch (error) {
            if (error && error.name === "AbortError") {
                showToast("Salvamento cancelado.", "info");
            } else {
                showToast(error.message || "Erro ao gerar pacote oficial.", "error");
            }
        } finally {
            btnExportUpdatePackage.disabled = false;
            btnExportUpdatePackage.innerHTML = originalHtml;
        }
    }

    btnExportUpdatePackage?.addEventListener("click", exportUpdatePackage);

    async function postSystemUpdatePrepare(payload, url) {
        const formData = new FormData();
        Object.entries(payload).forEach(([key, value]) => {
            if (Array.isArray(value)) {
                value.forEach((v) => formData.append(key + "[]", v));
            } else {
                formData.append(key, value);
            }
        });
        formData.append("csrf_token", window.CSRF_TOKEN || "");
        return fetchJson(url || "includes/api/admin/admin_system_update_prepare.php", {
            method: "POST",
            body: formData
        });
    }

    function renderSystemUpdatePreparationResult(data) {
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        if (!target) return;
        target.innerHTML = `
            <div class="server-export-status success system-update-prepared">
                <span class="material-symbols-outlined">verified</span>
                <div>
                    <small>Etapa 3 concluída</small>
                    <strong>Ciclo seguro preparado em modo simulação</strong>
                    <p>${escapeHtml(data.message || "Backups gerados e plano de simulação criado.")}</p>
                    <p>
                        Backup do projeto:
                        <code>${escapeHtml(data.backup?.project?.path || "-")}</code>
                        (${escapeHtml(data.backup?.project?.size_label || "-")}).
                    </p>
                    <p>
                        Backup do banco:
                        <code>${escapeHtml(data.backup?.database?.path || "-")}</code>
                        (${escapeHtml(data.backup?.database?.size_label || "-")}).
                    </p>
                    <p>
                        Plano de simulação:
                        <code>${escapeHtml(data.simulation?.path || "-")}</code>.
                        Arquivos para copiar: <b>${escapeHtml(String(data.simulation?.copy_files_count || 0))}</b>.
                        Remoções para revisar: <b>${escapeHtml(String(data.simulation?.review_removals_count || 0))}</b>.
                        SQL para revisar: <b>${escapeHtml(String(data.simulation?.sql_review_count || 0))}</b>.
                    </p>
                </div>
            </div>
            <div class="system-update-next-step">
                <div>
                    <small>Próximo passo seguro</small>
                    <strong>Etapa 4 - Criar ambiente controlado</strong>
                    <p>Monta uma cópia separada para validar a atualização, sem mexer no projeto ativo.</p>
                </div>
                <div class="system-update-cycle-actions">
                    <button type="button" class="btn-add-type system-update-controlled-env-btn" data-analysis-id="${escapeHtml(String(data.analysis_id || ""))}">
                        <span class="material-symbols-outlined">domain_verification</span>
                        Criar ambiente controlado
                    </button>
                </div>
            </div>
        `;
    }

    function renderSystemUpdateControlledEnvironmentResult(data) {
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        if (!target) return;
        const env = data.controlled_environment || {};
        target.innerHTML = `
            <div class="server-export-status success system-update-controlled-ready">
                <span class="material-symbols-outlined">domain_verification</span>
                <div>
                    <small>Etapa 4 concluída</small>
                    <strong>Ambiente controlado criado</strong>
                    <p>${escapeHtml(data.message || "Ambiente separado montado para validação.")}</p>
                    <p>
                        Projeto controlado: <code>${escapeHtml(env.path || "-")}</code>.
                        Arquivos da versão atual: <b>${escapeHtml(String(env.current_files_copied || 0))}</b>.
                        Arquivos do pacote sobrepostos: <b>${escapeHtml(String(env.package_files_overlaid || 0))}</b>.
                    </p>
                    <p>
                        Manifesto: <code>${escapeHtml(env.manifest_path || "-")}</code>.
                        Instruções: <code>${escapeHtml(env.readme_path || "-")}</code>.
                    </p>
                </div>
            </div>
            <div class="system-update-next-step">
                <div>
                    <small>Próximo passo seguro</small>
                    <strong>Etapa 5 - Ativar manutenção e aplicar controlado</strong>
                    <p>Somente avance depois de validar o ambiente controlado. A aplicação exige modo manutenção ativo e confirmação digitando APLICAR.</p>
                </div>
                <div class="system-update-cycle-actions">
                    <button type="button" class="btn-secondary system-maintenance-btn" data-maintenance-action="maintenance_on">
                        <span class="material-symbols-outlined">lock</span>
                        Ativar manutenção
                    </button>
                    <button type="button" class="btn-add-type system-update-apply-btn" data-analysis-id="${escapeHtml(String(data.analysis_id || ""))}">
                        <span class="material-symbols-outlined">published_with_changes</span>
                        Aplicar controlado
                    </button>
                </div>
            </div>
        `;
    }

    function renderSystemUpdateApplyResult(data) {
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        if (!target) return;
        const applied = data.applied || {};
        target.innerHTML = `
            <div class="server-export-status warning system-update-applied">
                <span class="material-symbols-outlined">published_with_changes</span>
                <div>
                    <small>Etapa 5 concluída</small>
                    <strong>Aplicação controlada concluída</strong>
                    <p>${escapeHtml(data.message || "Arquivos atualizados com plano de retorno disponível.")}</p>
                    <p>
                        Arquivos aplicados: <b>${escapeHtml(String(applied.files_count || 0))}</b>.
                        Plano de retorno: <code>${escapeHtml(applied.rollback_plan_path || "-")}</code>.
                    </p>
                    <p>
                        Backup do projeto: <code>${escapeHtml(applied.project_backup || "-")}</code>.
                        Backup SQL: <code>${escapeHtml(applied.database_backup || "-")}</code>.
                    </p>
                    <div class="system-update-cycle-actions">
                        <button type="button" class="btn-danger system-update-rollback-btn" data-analysis-id="${escapeHtml(String(data.analysis_id || ""))}">
                            <span class="material-symbols-outlined">settings_backup_restore</span>
                            Restaurar versão anterior
                        </button>
                        <button type="button" class="btn-secondary system-maintenance-btn maintenance-active" data-maintenance-action="maintenance_off" title="Clique para desativar a manutenção quando finalizar a conferência">
                            <span class="material-symbols-outlined">lock</span>
                            Manutenção ativa
                        </button>
                    </div>
                    <small>O retorno automático desfaz arquivos aplicados. Caso você execute SQL manualmente, use o backup SQL indicado para restaurar a base.</small>
                </div>
            </div>
        `;
    }

    function renderSystemUpdateRollbackResult(data) {
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        if (!target) return;
        const rollback = data.rollback || {};
        target.innerHTML = `
            <div class="server-export-status success">
                <span class="material-symbols-outlined">settings_backup_restore</span>
                <div>
                    <small>Retorno concluído</small>
                    <strong>Retorno executado</strong>
                    <p>${escapeHtml(data.message || "Arquivos restaurados.")}</p>
                    <p>
                        Restaurados: <b>${escapeHtml(String(rollback.restored_files || 0))}</b>.
                        Removidos: <b>${escapeHtml(String(rollback.removed_files || 0))}</b>.
                        Plano: <code>${escapeHtml(rollback.rollback_plan_path || "-")}</code>.
                    </p>
                    <p>Backup SQL disponível para retorno manual da base: <code>${escapeHtml(rollback.database_backup || "-")}</code>.</p>
                </div>
            </div>
        `;
    }

    function formatElapsed(seconds) {
        const safe = Math.max(0, Number(seconds || 0));
        const minutes = Math.floor(safe / 60);
        const rest = safe % 60;
        return minutes > 0 ? `${minutes}m ${String(rest).padStart(2, "0")}s` : `${rest}s`;
    }

    function systemUpdateOperationConfig(type) {
        if (type === "apply") {
            return {
                className: "system-update-apply-progress",
                eyebrow: "Etapa 5 em execução",
                title: "Aplicando atualização controlada",
                description: "O sistema está copiando os arquivos aprovados para o projeto ativo e mantendo o plano de retorno disponível.",
                caution: "Mantenha a manutenção ativa até validar a aplicação. O SQL da atualização não é executado automaticamente.",
                steps: [
                    {
                        icon: "lock",
                        label: "Conferindo manutenção",
                        detail: "Confirma que o modo manutenção está ativo antes de tocar no projeto em uso."
                    },
                    {
                        icon: "inventory_2",
                        label: "Preparando retorno",
                        detail: "Registra o plano de restauração e preserva os backups gerados no ciclo seguro."
                    },
                    {
                        icon: "published_with_changes",
                        label: "Copiando arquivos",
                        detail: "Aplica no projeto ativo apenas os arquivos previstos pelo pacote analisado."
                    },
                    {
                        icon: "rule",
                        label: "Conferindo resultado",
                        detail: "Atualiza o histórico da análise e registra quantos arquivos foram aplicados."
                    },
                    {
                        icon: "verified",
                        label: "Concluindo",
                        detail: "Libera a etapa de validação final, com opção de restaurar a versão anterior."
                    }
                ],
                technical: [
                    "Origem: staging validado pelo pacote oficial.",
                    "Destino: diretório ativo do GLPI.",
                    "Retorno: plano e backups permanecem disponíveis após a aplicação."
                ]
            };
        }

        if (type === "controlled") {
            return {
                className: "system-update-controlled-progress",
                eyebrow: "Etapa 4 em execução",
                title: "Criando ambiente controlado",
                description: "O sistema está montando uma área separada para teste. Nenhum arquivo do projeto ativo será alterado.",
                caution: "Aguarde a conclusão antes de ativar manutenção ou aplicar a atualização.",
                steps: [
                    {
                        icon: "fact_check",
                        label: "Validando análise",
                        detail: "Confere o relatório, a análise selecionada e o staging gerado pelo pacote."
                    },
                    {
                        icon: "folder_copy",
                        label: "Copiando versão atual",
                        detail: "Copia a estrutura funcional do GLPI atual para uma pasta isolada da análise."
                    },
                    {
                        icon: "unarchive",
                        label: "Sobrepondo pacote",
                        detail: "Aplica os arquivos do pacote dentro da cópia isolada, sem tocar na produção."
                    },
                    {
                        icon: "description",
                        label: "Gerando manifesto",
                        detail: "Registra caminhos, contagem de arquivos e instruções do ambiente controlado."
                    },
                    {
                        icon: "verified",
                        label: "Concluindo",
                        detail: "Atualiza o histórico da análise e libera o próximo passo do fluxo seguro."
                    }
                ],
                technical: [
                    "Origem: staging extraído do pacote oficial.",
                    "Destino: includes/exports/system_updates/.../controlled_environment/project.",
                    "Produção: nenhum arquivo ativo é alterado nesta etapa."
                ]
            };
        }

        return {
            className: "system-update-prepare-progress",
            eyebrow: "Etapa 3 em execução",
            title: "Preparando ciclo seguro",
            description: "O sistema está criando os backups e o plano de simulação antes de qualquer aplicação real.",
            caution: "Esta etapa pode demorar porque compacta o projeto e exporta a base SQL completa.",
            steps: [
                {
                    icon: "fact_check",
                    label: "Validando análise",
                    detail: "Confere se o pacote analisado não possui bloqueios no plano de pré-instalação."
                },
                {
                    icon: "inventory_2",
                    label: "Backup do projeto",
                    detail: "Compacta o diretório atual do GLPI para permitir retorno seguro dos arquivos."
                },
                {
                    icon: "database",
                    label: "Backup da base",
                    detail: "Gera exportação SQL completa da base antes de qualquer avanço técnico."
                },
                {
                    icon: "description",
                    label: "Gerando extrato",
                    detail: "Cria um manifesto técnico da versão atual para comparação e auditoria."
                },
                {
                    icon: "rule",
                    label: "Plano de simulação",
                    detail: "Monta a lista do que seria copiado, revisado ou tratado manualmente."
                },
                {
                    icon: "verified",
                    label: "Concluindo",
                    detail: "Grava o plano da etapa e libera a criação do ambiente controlado."
                }
            ],
            technical: [
                "Backups são gravados dentro da pasta da análise.",
                "Nenhum SQL da atualização é executado automaticamente.",
                "Nenhum arquivo de produção é trocado nesta etapa."
            ]
        };
    }

    function renderSystemUpdateOperationProgress(type, activeIndex = 0, elapsedSeconds = 0) {
        const config = systemUpdateOperationConfig(type);
        const activeStep = config.steps[Math.min(activeIndex, config.steps.length - 1)] || config.steps[0];
        const percent = Math.round(((Math.min(activeIndex, config.steps.length - 1) + 1) / config.steps.length) * 100);

        return `
            <div class="system-update-progress system-update-progress-pro ${config.className}">
                <div class="system-update-progress-hero">
                    <span class="material-symbols-outlined">sync</span>
                    <div>
                        <small>${escapeHtml(config.eyebrow)}</small>
                        <strong>${escapeHtml(config.title)}</strong>
                        <p>${escapeHtml(config.description)}</p>
                    </div>
                    <div class="system-update-progress-meter" aria-label="Progresso estimado">
                        <b>${escapeHtml(String(percent))}%</b>
                        <span>${escapeHtml(formatElapsed(elapsedSeconds))}</span>
                    </div>
                </div>

                <div class="system-update-progress-bar">
                    <span style="width:${escapeHtml(String(percent))}%"></span>
                </div>

                <ol>
                    ${config.steps.map((step, index) => `
                        <li class="${index < activeIndex ? "done" : (index === activeIndex ? "active" : "")}">
                            <span class="material-symbols-outlined">${step.icon}</span>
                            <small>${escapeHtml(step.label)}</small>
                        </li>
                    `).join("")}
                </ol>

                <div class="system-update-progress-detail">
                    <article>
                        <small>Processo atual</small>
                        <strong>${escapeHtml(activeStep.label)}</strong>
                        <p>${escapeHtml(activeStep.detail)}</p>
                    </article>
                    <article>
                        <small>Observação</small>
                        <strong>Operação em andamento</strong>
                        <p>${escapeHtml(config.caution)}</p>
                    </article>
                    <article>
                        <small>Detalhes técnicos</small>
                        <ul>
                            ${config.technical.map((item) => `<li>${escapeHtml(item)}</li>`).join("")}
                        </ul>
                    </article>
                </div>
            </div>
        `;
    }

    // ── Banco de dados: diff, backup e aplicação ────────────────────────────

    async function runUpdateDatabaseDiff(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) return;
        const target = systemUpdateDbResult || systemUpdateResult;
        if (!target) return;

        button.disabled = true;
        target.innerHTML = `
            <div class="server-export-status warning">
                <span class="material-symbols-outlined">hourglass_top</span>
                <div>
                    <strong>Analisando banco de dados...</strong>
                    <p>Exportando schema atual e comparando com o schema do pacote. Aguarde.</p>
                </div>
            </div>`;

        try {
            const data = await postSystemUpdatePrepare(
                { action: "diff", analysis_id: analysisId },
                "includes/api/admin/admin_system_update_db.php"
            );
            renderUpdateDatabaseDiffResult(data, analysisId, target);
        } catch (err) {
            target.innerHTML = `<div class="server-export-status error">
                <span class="material-symbols-outlined">error</span>
                <div><strong>Erro na análise de banco</strong><p>${escapeHtml(err.message)}</p></div>
            </div>`;
        } finally {
            button.disabled = false;
        }
    }

    function renderUpdateDatabaseDiffResult(data, analysisId, target) {
        const summary = data.summary || {};
        const details = Array.isArray(data.details) ? data.details : [];
        const notes   = Array.isArray(data.notes)   ? data.notes   : [];
        const hasChanges = Object.values(summary).some((v) => v > 0);

        const riskColor = (risk) => ({ low: "#22c55e", medium: "#f59e0b", high: "#ef4444", critical: "#dc2626" }[risk] || "#6b7280");
        const riskLabel = (risk) => ({ low: "Baixo", medium: "Médio", high: "Alto", critical: "Crítico" }[risk] || risk);

        const detailRows = details.map((d) => `
            <tr>
                <td><code style="font-size:11px">${escapeHtml(d.object || d.table || "")}</code></td>
                <td><span style="font-size:11px;padding:2px 7px;border-radius:4px;background:#f1f5f9;color:#334155">${escapeHtml(d.type || "")}</span></td>
                <td style="max-width:280px;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${escapeHtml(d.suggested_sql || "")}">
                    <code>${escapeHtml((d.suggested_sql || "").substring(0, 90))}${(d.suggested_sql || "").length > 90 ? "…" : ""}</code>
                </td>
                <td><span style="font-size:11px;color:${riskColor(d.risk)};font-weight:600">${riskLabel(d.risk)}</span></td>
            </tr>
        `).join("");

        const statusHtml = !hasChanges
            ? `<div class="server-export-status success">
                <span class="material-symbols-outlined">check_circle</span>
                <div><strong>Banco compatível</strong><p>Nenhuma diferença estrutural encontrada entre o banco atual e o pacote.</p></div>
               </div>`
            : `<div class="server-export-status warning">
                <span class="material-symbols-outlined">difference</span>
                <div>
                    <strong>Diferenças encontradas</strong>
                    <p>
                        ${summary.tables_missing  ? `<span>${summary.tables_missing} tabela(s) nova(s) &nbsp;</span>` : ""}
                        ${summary.columns_added   ? `<span>${summary.columns_added} coluna(s) a adicionar &nbsp;</span>` : ""}
                        ${summary.columns_changed ? `<span>${summary.columns_changed} coluna(s) a modificar &nbsp;</span>` : ""}
                        ${summary.indexes_added   ? `<span>${summary.indexes_added} índice(s) a adicionar &nbsp;</span>` : ""}
                        ${summary.review          ? `<span style="color:#dc2626">${summary.review} item(ns) para revisão manual</span>` : ""}
                    </p>
                </div>
               </div>`;

        const tableHtml = hasChanges ? `
            <div style="overflow-x:auto;margin-top:14px">
                <table style="width:100%;border-collapse:collapse;font-size:12px">
                    <thead>
                        <tr style="background:#f8fafd;border-bottom:2px solid #e5e7eb">
                            <th style="padding:8px 10px;text-align:left">Objeto</th>
                            <th style="padding:8px 10px;text-align:left">Tipo</th>
                            <th style="padding:8px 10px;text-align:left">SQL sugerido</th>
                            <th style="padding:8px 10px;text-align:left">Risco</th>
                        </tr>
                    </thead>
                    <tbody>${detailRows}</tbody>
                </table>
            </div>` : "";

        const downloadFilename = data.filename || data.diff_filename || "ajuste_banco.sql";
        const downloadBtn = data.download_url ? `
            <button type="button"
                class="server-export-download"
                data-url="${escapeHtml(data.download_url)}"
                data-filename="${escapeHtml(downloadFilename)}"
                data-mime="application/sql">
                <span class="material-symbols-outlined">download</span>
                Salvar SQL de ajuste
            </button>` : "";

        const backupBtn = hasChanges ? `
            <div class="system-update-next-step" style="margin-top:16px">
                <div>
                    <small>Passo obrigatório antes de aplicar</small>
                    <strong>Fazer backup do banco</strong>
                    <p>Gera um dump SQL completo do banco atual. Obrigatório antes de executar qualquer ajuste de schema.</p>
                </div>
                <div class="system-update-cycle-actions">
                    <button type="button" class="btn-secondary system-update-db-backup-btn"
                        data-analysis-id="${escapeHtml(String(analysisId))}">
                        <span class="material-symbols-outlined">backup</span>
                        Fazer backup do banco
                    </button>
                </div>
            </div>` : "";

        target.innerHTML = statusHtml + tableHtml + `<div style="margin-top:10px;display:flex;gap:10px;align-items:center">${downloadBtn}</div>` + backupBtn;
    }

    async function backupDatabaseForUpdate(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) return;
        const target = systemUpdateDbResult || systemUpdateResult;
        if (!target) return;

        // Mantém o conteúdo existente, apenas desabilita o botão durante o backup
        button.disabled = true;
        button.innerHTML = `<span class="material-symbols-outlined">hourglass_top</span> Fazendo backup...`;

        try {
            const data = await postSystemUpdatePrepare(
                { action: "backup", analysis_id: analysisId },
                "includes/api/admin/admin_system_update_db.php"
            );

            // Substitui o card de backup pelo resultado + botão de aplicação
            const backupSection = button.closest(".system-update-next-step");
            if (backupSection) {
                backupSection.outerHTML = `
                    <div class="server-export-status success" style="margin-top:16px">
                        <span class="material-symbols-outlined">check_circle</span>
                        <div>
                            <strong>Backup concluído</strong>
                            <p>Arquivo: <code>${escapeHtml(data.backup_file || "")}</code>
                               &nbsp;·&nbsp; ${escapeHtml(data.size_label || "")}
                               &nbsp;·&nbsp; ${escapeHtml(data.generated_at || "")}</p>
                        </div>
                    </div>
                    <div class="system-update-next-step" style="margin-top:12px">
                        <div>
                            <small>Passo 3b — Separado e com validação</small>
                            <strong>Aplicar ajustes de banco</strong>
                            <p>Revise cada comando abaixo, desmarque o que não deseja executar e confirme com a palavra <strong>APLICAR</strong>.
                               Operações destrutivas (DROP) nunca são executadas automaticamente.</p>
                        </div>
                        <div class="system-update-cycle-actions">
                            <button type="button" class="btn-add-type system-update-db-apply-open-btn"
                                data-analysis-id="${escapeHtml(String(analysisId))}">
                                <span class="material-symbols-outlined">edit_note</span>
                                Revisar e aplicar ajustes
                            </button>
                        </div>
                    </div>`;
            }
        } catch (err) {
            button.disabled = false;
            button.innerHTML = `<span class="material-symbols-outlined">backup</span> Fazer backup do banco`;
            showToast("Erro ao fazer backup: " + err.message, "error");
        }
    }

    async function openApplyDatabaseAdjustments(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) return;

        // Coleta os detalhes do diff já renderizado na tabela
        const rows = (systemUpdateDbResult || systemUpdateResult)
            ?.querySelectorAll("tbody tr") || [];

        if (!rows.length) {
            showToast("Nenhum ajuste disponível para aplicar.", "info");
            return;
        }

        // Monta formulário de revisão com checkboxes
        const items = [];
        (systemUpdateDbResult || systemUpdateResult)
            ?.querySelectorAll("tbody tr")
            .forEach((row) => {
                const sqlCell = row.querySelector("td:nth-child(3)");
                const riskCell = row.querySelector("td:nth-child(4)");
                const sql  = sqlCell?.querySelector("code")?.title || sqlCell?.querySelector("code")?.textContent || "";
                const risk = riskCell?.textContent?.trim() || "";
                if (sql && !sql.startsWith("-- REVISAR")) {
                    items.push({ sql: sql.trim(), risk });
                }
            });

        if (!items.length) {
            showToast("Nenhum comando seguro disponível (apenas revisões manuais encontradas).", "info");
            return;
        }

        const checkboxRows = items.map((item, i) => `
            <label style="display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:12px">
                <input type="checkbox" class="db-apply-check" data-index="${i}" checked style="margin-top:2px">
                <span>
                    <code style="display:block;font-size:11px;color:#1e3a5f;margin-bottom:2px">${escapeHtml(item.sql)}</code>
                    <span style="font-size:10px;color:#6b7280">Risco: ${escapeHtml(item.risk)}</span>
                </span>
            </label>`).join("");

        const applySection = button.closest(".system-update-next-step");
        if (applySection) {
            applySection.outerHTML = `
                <div class="system-update-next-step" style="margin-top:12px" id="dbApplyForm_${analysisId}">
                    <div style="width:100%">
                        <small>Revisão dos ajustes</small>
                        <strong style="display:block;margin-bottom:8px">Selecione os comandos a executar</strong>
                        <div style="max-height:280px;overflow-y:auto;border:1px solid #e5e7eb;border-radius:8px;padding:8px 12px;background:#fafafa">
                            ${checkboxRows}
                        </div>
                        <div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                            <input type="text" id="dbApplyConfirm_${analysisId}"
                                placeholder="Digite APLICAR para confirmar"
                                style="flex:1;min-width:200px;border:1.5px solid #d1d5db;border-radius:8px;padding:8px 12px;font-size:13px">
                            <button type="button" class="btn-add-type system-update-db-apply-btn"
                                data-analysis-id="${escapeHtml(String(analysisId))}">
                                <span class="material-symbols-outlined">play_circle</span>
                                Executar selecionados
                            </button>
                            <button type="button" class="btn-secondary system-update-db-apply-cancel-btn">
                                Cancelar
                            </button>
                        </div>
                    </div>
                </div>`;
        }

        // Guarda os items para uso posterior
        window._dbApplyItems = window._dbApplyItems || {};
        window._dbApplyItems[analysisId] = items;
    }

    async function applyDatabaseAdjustments(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) return;

        const confirmation = document.getElementById("dbApplyConfirm_" + analysisId)?.value?.trim();
        if (confirmation !== "APLICAR") {
            showToast("Digite APLICAR no campo de confirmação para prosseguir.", "error");
            return;
        }

        const items  = window._dbApplyItems?.[analysisId] || [];
        const checks = document.querySelectorAll(".db-apply-check:checked");
        const selected = Array.from(checks).map((cb) => {
            const idx = parseInt(cb.dataset.index, 10);
            return items[idx]?.sql || "";
        }).filter(Boolean);

        if (!selected.length) {
            showToast("Nenhum comando selecionado.", "error");
            return;
        }

        button.disabled = true;
        button.innerHTML = `<span class="material-symbols-outlined">hourglass_top</span> Aplicando...`;

        try {
            const data = await postSystemUpdatePrepare(
                { action: "apply", analysis_id: analysisId, statements: selected, confirmation },
                "includes/api/admin/admin_system_update_db.php"
            );

            const form = document.getElementById("dbApplyForm_" + analysisId);
            const statusClass = data.success ? "success" : "error";
            const icon = data.success ? "check_circle" : "error";

            const errorRows = (data.errors || []).map((e) =>
                `<li style="font-size:11px;color:#dc2626"><code>${escapeHtml(e.sql)}</code>: ${escapeHtml(e.error)}</li>`
            ).join("");

            const skippedRows = (data.skipped || []).map((s) =>
                `<li style="font-size:11px;color:#6b7280"><code>${escapeHtml(s.sql?.substring(0, 60) || "")}</code>: ${escapeHtml(s.reason)}</li>`
            ).join("");

            if (form) {
                form.outerHTML = `
                    <div class="server-export-status ${statusClass}" style="margin-top:12px">
                        <span class="material-symbols-outlined">${icon}</span>
                        <div>
                            <strong>${escapeHtml(data.message || "")}</strong>
                            <p>${data.applied_count || 0} aplicado(s) · ${data.error_count || 0} erro(s) · ${data.skipped_count || 0} ignorado(s)</p>
                            ${errorRows ? `<ul style="margin-top:6px;padding-left:16px">${errorRows}</ul>` : ""}
                            ${skippedRows ? `<details style="margin-top:6px"><summary style="font-size:11px;cursor:pointer">Ignorados</summary><ul style="padding-left:16px">${skippedRows}</ul></details>` : ""}
                        </div>
                    </div>`;
            }
        } catch (err) {
            button.disabled = false;
            button.innerHTML = `<span class="material-symbols-outlined">play_circle</span> Executar selecionados`;
            showToast("Erro ao aplicar ajustes: " + err.message, "error");
        }
    }

    // ── Fim: banco de dados ──────────────────────────────────────────────────

    async function prepareSystemUpdateCycle(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) {
            showToast("Análise inválida para preparação.", "error");
            return;
        }
        const originalHtml = button.innerHTML;
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        let progressStep = 0;
        let progressTimer = null;
        const startedAt = Date.now();
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Preparando...';
        if (target) {
            target.innerHTML = renderSystemUpdateOperationProgress("prepare", progressStep, 0);
            target.scrollIntoView({ behavior: "smooth", block: "nearest" });
            progressTimer = setInterval(() => {
                progressStep = Math.min(progressStep + 1, 5);
                const elapsed = Math.round((Date.now() - startedAt) / 1000);
                target.innerHTML = renderSystemUpdateOperationProgress("prepare", progressStep, elapsed);
            }, 2200);
        }
        try {
            const data = await postSystemUpdatePrepare({ action: "prepare", analysis_id: analysisId });
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            renderSystemUpdatePreparationResult(data);
            showToast("Primeiro ciclo preparado com sucesso.", "success");
        } catch (error) {
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            if (target) {
                target.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao preparar ciclo seguro</strong>
                            <p>${escapeHtml(error.message || "Erro ao preparar ciclo seguro.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao preparar ciclo seguro.", "error");
        } finally {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    }

    async function createControlledUpdateEnvironment(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) {
            showToast("Análise inválida para ambiente controlado.", "error");
            return;
        }
        const originalHtml = button.innerHTML;
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        let progressStep = 0;
        let progressTimer = null;
        const startedAt = Date.now();
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Criando...';
        if (target) {
            target.innerHTML = renderSystemUpdateOperationProgress("controlled", progressStep, 0);
            target.scrollIntoView({ behavior: "smooth", block: "nearest" });
            progressTimer = setInterval(() => {
                progressStep = Math.min(progressStep + 1, 4);
                const elapsed = Math.round((Date.now() - startedAt) / 1000);
                target.innerHTML = renderSystemUpdateOperationProgress("controlled", progressStep, elapsed);
            }, 1600);
        }
        try {
            const data = await postSystemUpdatePrepare({ action: "controlled_environment", analysis_id: analysisId });
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            renderSystemUpdateControlledEnvironmentResult(data);
            showToast("Ambiente controlado criado.", "success");
        } catch (error) {
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            if (target) {
                target.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao criar ambiente controlado</strong>
                            <p>${escapeHtml(error.message || "Erro ao criar ambiente controlado.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao criar ambiente controlado.", "error");
        } finally {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    }

    async function applyControlledUpdate(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) {
            showToast("Análise inválida para aplicação.", "error");
            return;
        }
        const confirmation = await confirmSystemUpdateKeyword({
            keyword: "APLICAR",
            eyebrow: "Aplicação controlada",
            title: "Aplicar atualização no projeto ativo",
            message: "Esta etapa copia arquivos do pacote para o GLPI ativo. Confirme apenas com modo manutenção ativo, ambiente controlado validado e backup conferido.",
            confirmLabel: "Aplicar atualização"
        });
        if (confirmation === null) {
            showToast("Aplicação cancelada.", "info");
            return;
        }
        const originalHtml = button.innerHTML;
        const target = systemUpdateSafeCycleResult || systemUpdateResult;
        let progressStep = 0;
        let progressTimer = null;
        const startedAt = Date.now();
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Aplicando...';
        if (target) {
            target.innerHTML = renderSystemUpdateOperationProgress("apply", progressStep, 0);
            target.scrollIntoView({ behavior: "smooth", block: "nearest" });
            progressTimer = setInterval(() => {
                progressStep = Math.min(progressStep + 1, 4);
                const elapsed = Math.round((Date.now() - startedAt) / 1000);
                target.innerHTML = renderSystemUpdateOperationProgress("apply", progressStep, elapsed);
            }, 1400);
        }
        try {
            const data = await postSystemUpdatePrepare({
                action: "apply_controlled",
                analysis_id: analysisId,
                confirmation
            });
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            renderSystemUpdateApplyResult(data);
            showToast("Aplicação controlada concluída.", "success");
        } catch (error) {
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            if (target) {
                target.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha ao aplicar atualização controlada</strong>
                            <p>${escapeHtml(error.message || "Erro ao aplicar atualização.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao aplicar atualização.", "error");
        } finally {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    }

    async function rollbackControlledUpdate(button) {
        const analysisId = button?.dataset?.analysisId;
        if (!analysisId) {
            showToast("Análise inválida para retorno.", "error");
            return;
        }
        const confirmation = await confirmSystemUpdateKeyword({
            keyword: "VOLTAR",
            eyebrow: "Plano de retorno",
            title: "Restaurar versão anterior",
            message: "Esta etapa restaura arquivos anteriores e remove arquivos criados pela atualização. O retorno de banco, se necessário, deve ser feito pelo backup SQL indicado.",
            confirmLabel: "Restaurar versão anterior",
            danger: true
        });
        if (confirmation === null) {
            showToast("Retorno cancelado.", "info");
            return;
        }
        const originalHtml = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Retornando...';
        try {
            const data = await postSystemUpdatePrepare({
                action: "rollback_controlled",
                analysis_id: analysisId,
                confirmation
            });
            renderSystemUpdateRollbackResult(data);
            showToast("Retorno executado.", "success");
        } catch (error) {
            showToast(error.message || "Erro ao executar retorno.", "error");
        } finally {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    }

    async function toggleSystemMaintenance(button) {
        const action = button?.dataset?.maintenanceAction || "";
        if (!["maintenance_on", "maintenance_off"].includes(action)) return;
        const originalHtml = button.innerHTML;
        let stateUpdated = false;
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Aguarde...';
        try {
            const data = await postSystemUpdatePrepare({ action });
            setSystemMaintenanceButtonsState(!!data.maintenance_enabled);
            stateUpdated = true;
            showToast(data.message || "Modo manutenção atualizado.", "success");
        } catch (error) {
            showToast(error.message || "Erro ao atualizar modo manutenção.", "error");
        } finally {
            button.disabled = false;
            if (!stateUpdated) {
                button.innerHTML = originalHtml;
            }
        }
    }

    function setSystemMaintenanceButtonsState(enabled) {
        document.querySelectorAll(".system-maintenance-btn").forEach((btn) => {
            const action = btn.dataset.maintenanceAction || "";
            btn.classList.toggle("maintenance-active", enabled && (action === "maintenance_on" || action === "maintenance_off"));
            btn.classList.toggle("maintenance-off", !enabled && action === "maintenance_off");
            if (action === "maintenance_on") {
                btn.innerHTML = enabled
                    ? '<span class="material-symbols-outlined">lock</span>Manutenção ativa'
                    : '<span class="material-symbols-outlined">lock</span>Ativar manutenção';
            }
            if (action === "maintenance_off") {
                btn.innerHTML = enabled
                    ? '<span class="material-symbols-outlined">lock</span>Manutenção ativa'
                    : '<span class="material-symbols-outlined">lock_open</span>Manutenção desativada';
            }
        });
    }

    async function generateCurrentDatabaseSchema(showToastOnSuccess = false) {
        const formData = new FormData();
        formData.append("csrf_token", window.CSRF_TOKEN || "");

        if (systemUpdateCurrentSchemaStatus) {
            systemUpdateCurrentSchemaStatus.innerHTML = 'Gerando estrutura atual sem dados...';
        }

        const data = await fetchJson("includes/api/admin/admin_database_schema_export.php", {
            method: "POST",
            body: formData
        });
        latestDatabaseSchemaExport = data;

        if (systemUpdateCurrentSchemaStatus) {
            systemUpdateCurrentSchemaStatus.innerHTML = `
                Estrutura atual gerada em <b>${escapeHtml(data.generated_at || "-")}</b>:
                <code>${escapeHtml(data.filename || "-")}</code>
                (${escapeHtml(data.size_label || "-")}, ${escapeHtml(String(data.tables || 0))} tabelas).
            `;
        }
        if (showToastOnSuccess) {
            showToast("Estrutura atual gerada.", "success");
        }
        return data;
    }

    function ensureCurrentSchemaForUpdate() {
        if (!systemUpdatePanel || latestDatabaseSchemaExport) return;
        if (systemUpdateCurrentSchemaStatus) {
            systemUpdateCurrentSchemaStatus.innerHTML = '<small style="color:#6b7280">Carregando estrutura atual...</small>';
        }
        generateCurrentDatabaseSchema(false).catch((error) => {
            if (systemUpdateCurrentSchemaStatus) {
                systemUpdateCurrentSchemaStatus.innerHTML = `<small style="color:#dc2626">Não foi possível gerar automaticamente: ${escapeHtml(error.message || "erro desconhecido")}. Use o botão "Exportar estrutura atual" se precisar do arquivo.</small>`;
            }
        });
    }

    btnOpenSystemUpdate?.addEventListener("click", () => {
        if (!systemUpdatePanel) return;
        systemUpdatePanel.style.display = "grid";
        systemUpdatePanel.scrollIntoView({ behavior: "smooth", block: "start" });
    });

    btnCloseSystemUpdate?.addEventListener("click", () => {
        if (systemUpdatePanel) systemUpdatePanel.style.display = "none";
    });

    systemUpdateAdvanced?.addEventListener("toggle", () => {
        if (systemUpdateAdvanced.open) {
            ensureCurrentSchemaForUpdate();
        }
    });

    systemUpdateForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const fileInput = document.getElementById("systemUpdatePackage");
        if (!fileInput?.files?.length) {
            showToast("Selecione um arquivo .zip para análise.", "info");
            return;
        }
        const selectedFile = fileInput.files[0];
        const maxAnalyzeSize = 500 * 1024 * 1024;
        if (selectedFile.size > maxAnalyzeSize) {
            showToast("Pacote acima de 500 MB. Gere novamente o pacote oficial atualizado antes de analisar.", "error");
            if (systemUpdateResult) {
                systemUpdateResult.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Pacote muito grande para análise</strong>
                            <p>
                                O arquivo selecionado tem ${(selectedFile.size / 1048576).toFixed(2).replace(".", ",")} MB.
                                O limite da análise é 500 MB. Gere novamente o pacote oficial para que exports, logs, backups e uploads sejam ignorados.
                            </p>
                        </div>
                    </div>
                `;
            }
            return;
        }

        const submit = systemUpdateForm.querySelector('button[type="submit"]');
        const originalHtml = submit?.innerHTML || "";
        let progressTimer = null;
        if (submit) {
            submit.disabled = true;
            submit.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Analisando...';
        }
        if (systemUpdateResult) {
            let progressStep = 0;
            systemUpdateResult.innerHTML = renderSystemUpdateProgress(progressStep);
            progressTimer = setInterval(() => {
                progressStep = Math.min(progressStep + 1, 6);
                systemUpdateResult.innerHTML = renderSystemUpdateProgress(progressStep);
                if (progressStep >= 6 && progressTimer) {
                    clearInterval(progressTimer);
                    progressTimer = null;
                }
            }, 1800);
        }

        try {
            const formData = new FormData(systemUpdateForm);
            formData.append("csrf_token", window.CSRF_TOKEN || "");
            const data = await fetchJson("includes/api/admin/admin_system_update.php", {
                method: "POST",
                body: formData
            });
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            renderSystemUpdateReport(data);
            showToast("Análise da atualização concluída.", "success");
        } catch (error) {
            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }
            if (systemUpdateResult) {
                systemUpdateResult.innerHTML = `
                    <div class="server-export-status error">
                        <span class="material-symbols-outlined">error</span>
                        <div>
                            <strong>Falha na análise da atualização</strong>
                            <p>${escapeHtml(error.message || "Erro ao analisar pacote.")}</p>
                        </div>
                    </div>
                `;
            }
            showToast(error.message || "Erro ao analisar pacote.", "error");
        } finally {
            if (submit) {
                submit.disabled = false;
                submit.innerHTML = originalHtml;
            }
        }
    });

    // ── Module breakdown ────────────────────────────────────────────────

    const SENSITIVITY_CONFIG = {
        critical: { label: "CRÍTICO", color: "#dc2626", bg: "#fef2f2", border: "#fecaca" },
        high:     { label: "ALTO",    color: "#d97706", bg: "#fffbeb", border: "#fde68a" },
        medium:   { label: "MÉDIO",   color: "#2563eb", bg: "#eff6ff", border: "#bfdbfe" },
        low:      { label: "BAIXO",   color: "#16a34a", bg: "#f0fdf4", border: "#bbf7d0" },
    };

    function renderModuleBreakdown(moduleBreakdown, analysisId) {
        if (!moduleBreakdown || !Array.isArray(moduleBreakdown.modules) || !moduleBreakdown.modules.length) {
            return "";
        }
        const summary = moduleBreakdown.summary || {};
        const total   = summary.total_files || 0;
        const mods    = moduleBreakdown.modules;

        const rows = mods.map((mod) => {
            const sid  = escapeHtml(String(mod.module_id || ""));
            const sens = SENSITIVITY_CONFIG[mod.sensitivity] || SENSITIVITY_CONFIG.low;
            const counts = [
                mod.changed > 0 ? `${mod.changed} alterado${mod.changed > 1 ? "s" : ""}` : "",
                mod.added   > 0 ? `${mod.added} novo${mod.added > 1 ? "s" : ""}`          : "",
                mod.removed > 0 ? `${mod.removed} removido${mod.removed > 1 ? "s" : ""}`  : "",
            ].filter(Boolean).join(" · ") || "sem alterações";

            const fileRows = (mod.files || []).slice(0, 50).map((f) => {
                const st = f.status || "changed";
                const stColor = st === "added" ? "#16a34a" : st === "removed" ? "#dc2626" : "#6b7280";
                const stLabel = st === "added" ? "novo" : st === "removed" ? "removido" : "alterado";
                return `<div style="display:flex;align-items:center;gap:8px;padding:3px 0;font-size:11px;color:#374151">
                    <span style="width:60px;flex-shrink:0;color:${stColor};font-weight:600">${stLabel}</span>
                    <code style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${escapeHtml(f.path || "")}</code>
                </div>`;
            }).join("");

            const moreCount = (mod.files || []).length - 50;
            const moreHtml  = moreCount > 0 ? `<p style="font-size:11px;color:#9ca3af;margin-top:4px">… e mais ${moreCount} arquivo(s)</p>` : "";

            return `
            <div class="sumb-item" style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;margin-bottom:8px">
                <div class="sumb-item-head" style="display:flex;align-items:center;gap:10px;padding:12px 14px;background:#fafafa;cursor:pointer"
                     onclick="this.closest('.sumb-item').querySelector('.sumb-files').hidden=!this.closest('.sumb-item').querySelector('.sumb-files').hidden">
                    <span style="padding:2px 8px;border-radius:4px;font-size:10px;font-weight:700;letter-spacing:.5px;
                                 color:${sens.color};background:${sens.bg};border:1px solid ${sens.border};flex-shrink:0">${sens.label}</span>
                    <span class="material-symbols-outlined" style="font-size:18px;color:#6b7280;flex-shrink:0">${escapeHtml(mod.icon || "folder")}</span>
                    <div style="flex:1;min-width:0">
                        <strong style="font-size:13px;color:#111827">${escapeHtml(mod.label || sid)}</strong>
                        <small style="display:block;color:#6b7280;font-size:11px">${escapeHtml(counts)}</small>
                    </div>
                    <button type="button"
                        class="system-update-module-apply-btn btn-add-type"
                        data-analysis-id="${escapeHtml(String(analysisId))}"
                        data-module-id="${sid}"
                        data-module-label="${escapeHtml(mod.label || sid)}"
                        data-sensitivity="${escapeHtml(mod.sensitivity || "low")}"
                        onclick="event.stopPropagation()"
                        style="font-size:12px;padding:6px 12px;white-space:nowrap;flex-shrink:0">
                        <span class="material-symbols-outlined">upload</span>
                        Aplicar módulo
                    </button>
                </div>
                <div class="sumb-files" hidden style="padding:10px 14px;border-top:1px solid #e5e7eb;background:#fff;max-height:240px;overflow-y:auto">
                    ${fileRows || '<p style="font-size:12px;color:#9ca3af">Nenhum arquivo listado.</p>'}
                    ${moreHtml}
                </div>
            </div>`;
        }).join("");

        return `
        <div class="system-update-module-breakdown" style="margin-bottom:16px">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
                <div>
                    <strong style="font-size:14px;color:#111827">Módulos afetados</strong>
                    <small style="display:block;color:#6b7280;font-size:12px">${escapeHtml(String(mods.length))} módulo(s) · ${escapeHtml(String(total))} arquivo(s) no total</small>
                </div>
                <small style="color:#9ca3af;font-size:11px">Clique no módulo para ver os arquivos</small>
            </div>
            ${rows}
        </div>`;
    }

    async function applyModule(button) {
        const analysisId  = button.dataset.analysisId;
        const moduleId    = button.dataset.moduleId;
        const moduleLabel = button.dataset.moduleLabel || moduleId;
        const sensitivity = button.dataset.sensitivity || "low";

        if (!analysisId || !moduleId) return;

        const extraWarning = (sensitivity === "critical" || sensitivity === "high")
            ? `\n\n⚠️ Este módulo é classificado como ${sensitivity.toUpperCase()} — requer atenção redobrada.`
            : "";

        const confirmed = await (window.adminConfirm ? window.adminConfirm({
            icon: "upload",
            title: `Aplicar módulo: ${moduleLabel}`,
            message: `Confirme digitando APLICAR para substituir os arquivos do módulo "${moduleLabel}" na produção.${extraWarning}`,
            detail: "Um backup do banco será feito antes. Os arquivos originais serão preservados para rollback.",
            confirmText: "Aplicar módulo",
            requireTyped: "APLICAR",
        }) : Promise.resolve(false));

        if (!confirmed) return;

        const originalHtml = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Aplicando...';

        try {
            const data = await postSystemUpdatePrepare({
                action:       "apply_module",
                analysis_id:  analysisId,
                module_id:    moduleId,
                confirmation: "APLICAR",
            });

            const statusClass = data.success ? "success" : "error";
            const statusIcon  = data.success ? "check_circle" : "error";

            button.closest(".sumb-item").insertAdjacentHTML("afterend", `
                <div class="server-export-status ${statusClass}" style="margin-bottom:8px">
                    <span class="material-symbols-outlined">${statusIcon}</span>
                    <div>
                        <strong>${escapeHtml(data.message || "")}</strong>
                        <p>Aplicados: ${data.applied_count ?? 0} · Ignorados: ${data.skipped_count ?? 0} · Erros: ${data.error_count ?? 0}</p>
                        ${data.rollback_plan ? `<p>Plano de rollback: <code>${escapeHtml(data.rollback_plan)}</code></p>` : ""}
                    </div>
                </div>`);

            if (data.success) {
                showToast(`Módulo "${moduleLabel}" aplicado com sucesso.`, "success");
                button.closest(".sumb-item").style.opacity = "0.5";
                button.disabled = true;
                button.innerHTML = '<span class="material-symbols-outlined">check</span>Aplicado';
            } else {
                showToast(`Erros ao aplicar módulo "${moduleLabel}".`, "error");
                button.disabled = false;
                button.innerHTML = originalHtml;
            }
        } catch (err) {
            showToast(err.message || `Erro ao aplicar módulo "${moduleLabel}".`, "error");
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    }

    document.addEventListener("click", (event) => {
        // ── Módulos ──────────────────────────────────────────────────────
        const moduleApplyBtn = event.target.closest(".system-update-module-apply-btn");
        if (moduleApplyBtn) { event.preventDefault(); applyModule(moduleApplyBtn); return; }

        // ── Banco de dados ───────────────────────────────────────────────
        const dbDiffBtn = event.target.closest(".system-update-db-diff-btn");
        if (dbDiffBtn) { event.preventDefault(); runUpdateDatabaseDiff(dbDiffBtn); return; }

        const dbBackupBtn = event.target.closest(".system-update-db-backup-btn");
        if (dbBackupBtn) { event.preventDefault(); backupDatabaseForUpdate(dbBackupBtn); return; }

        const dbApplyOpenBtn = event.target.closest(".system-update-db-apply-open-btn");
        if (dbApplyOpenBtn) { event.preventDefault(); openApplyDatabaseAdjustments(dbApplyOpenBtn); return; }

        const dbApplyBtn = event.target.closest(".system-update-db-apply-btn");
        if (dbApplyBtn) { event.preventDefault(); applyDatabaseAdjustments(dbApplyBtn); return; }

        const dbApplyCancelBtn = event.target.closest(".system-update-db-apply-cancel-btn");
        if (dbApplyCancelBtn) {
            event.preventDefault();
            const form = dbApplyCancelBtn.closest(".system-update-next-step");
            if (form) form.remove();
            return;
        }

        // ── Ciclo seguro (arquivos) ───────────────────────────────────────
        const prepareButton = event.target.closest(".system-update-prepare-btn");
        if (prepareButton) {
            event.preventDefault();
            prepareSystemUpdateCycle(prepareButton);
            return;
        }

        const controlledEnvironmentButton = event.target.closest(".system-update-controlled-env-btn");
        if (controlledEnvironmentButton) {
            event.preventDefault();
            createControlledUpdateEnvironment(controlledEnvironmentButton);
            return;
        }

        const applyButton = event.target.closest(".system-update-apply-btn");
        if (applyButton) {
            event.preventDefault();
            applyControlledUpdate(applyButton);
            return;
        }

        const rollbackButton = event.target.closest(".system-update-rollback-btn");
        if (rollbackButton) {
            event.preventDefault();
            rollbackControlledUpdate(rollbackButton);
            return;
        }

        const maintenanceButton = event.target.closest(".system-maintenance-btn");
        if (maintenanceButton) {
            event.preventDefault();
            toggleSystemMaintenance(maintenanceButton);
            return;
        }

        const button = event.target.closest(".server-export-download");
        if (!button) return;
        event.preventDefault();
        handleServerExportDownload(button);
    });


    // =========================================================================
    // DETALHAMENTO MÓDULO — BANCO DE DADOS E ARQUIVOS (versão completa)
    // =========================================================================

    const mdSensLabel  = { critical:'Crítico', high:'Alto', medium:'Médio', low:'Baixo' };
    const mdFileIcon   = { php:'code', js:'javascript', css:'style', sql:'storage', json:'data_object' };
    const mdOpColor    = {
        SELECT:'#2563eb', INSERT:'#059669', UPDATE:'#d97706',
        DELETE:'#dc2626', JOIN:'#7c3aed', CREATE:'#0891b2',
        ALTER:'#ea580c',  DROP:'#991b1b'
    };

    // ---- helpers ----
    function mdOpsHtml(ops) {
        if (!ops?.length) return '<span class="md-op-badge" style="background:#e5e7eb;color:#6b7280">—</span>';
        return ops.map(op => {
            const color = mdOpColor[op] || '#6b7280';
            return `<span class="md-op-badge" style="background:${color}20;color:${color};border:1px solid ${color}40">${op}</span>`;
        }).join('');
    }

    function mdSharedHtml(sharedWith, modules) {
        if (!sharedWith?.length) return '';
        const labels = sharedWith.map(id => {
            const m = modules.find(x => x.id === id);
            return m ? escapeHtml(m.label) : escapeHtml(id);
        });
        return `<span class="md-shared-badge" title="Compartilhada com: ${labels.join(', ')}">
            <span class="material-symbols-outlined">share</span> ${sharedWith.length} módulo${sharedWith.length > 1 ? 's' : ''}
        </span>`;
    }

    // ---- Tabelas accordion ----
    function mdTablesSection(tables, modules) {
        if (!tables.length) return `<div class="module-detail-empty">Nenhuma tabela identificada</div>`;

        return tables.map(t => {
            const colUsedPct = t.col_total ? Math.round((t.col_used / t.col_total) * 100) : 0;
            const colsDetected = t.columns.filter(c => c.detected);
            const colsNotDetected = t.columns.filter(c => !c.detected);

            const colsHtml = `
                <div class="md-cols-wrap">
                    ${colsDetected.map(c => `
                        <span class="md-col-chip detected" title="${escapeHtml(c.type)}${c.key ? ' · ' + escapeHtml(c.key) : ''}">
                            <span class="material-symbols-outlined">key</span>
                            ${escapeHtml(c.name)}
                            <small>${escapeHtml(c.type)}${c.key === 'PRI' ? ' 🔑' : ''}</small>
                        </span>`).join('')}
                    ${colsNotDetected.slice(0, 8).map(c => `
                        <span class="md-col-chip" title="${escapeHtml(c.type)}">
                            ${escapeHtml(c.name)}
                        </span>`).join('')}
                    ${colsNotDetected.length > 8 ? `<span class="md-col-chip faded">+${colsNotDetected.length - 8} colunas</span>` : ''}
                </div>`;

            const refFilesHtml = t.ref_files?.length
                ? t.ref_files.map(f => `<span class="md-ref-file">${escapeHtml(f.split('/').pop())}</span>`).join('')
                : '';

            return `
                <details class="md-table-row">
                    <summary>
                        <span class="material-symbols-outlined" style="font-size:16px;color:var(--custom-primary,#2563eb);flex-shrink:0">table_rows</span>
                        <code class="md-table-name">${escapeHtml(t.name)}</code>
                        <div class="md-table-ops">${mdOpsHtml(t.ops)}</div>
                        <div class="md-table-coverage" title="${t.col_used}/${t.col_total} colunas detectadas">
                            <div class="md-coverage-bar">
                                <div class="md-coverage-fill" style="width:${colUsedPct}%"></div>
                            </div>
                            <span>${colUsedPct}%</span>
                        </div>
                        ${mdSharedHtml(t.shared_with, modules)}
                        <span class="material-symbols-outlined md-row-caret">expand_more</span>
                    </summary>
                    <div class="md-table-detail">
                        <div class="md-table-detail-row">
                            <div>
                                <div class="md-detail-label">Colunas detectadas (${t.col_used}/${t.col_total})</div>
                                ${colsHtml}
                            </div>
                            ${refFilesHtml ? `<div>
                                <div class="md-detail-label">Arquivos que referenciam</div>
                                <div class="md-ref-files-wrap">${refFilesHtml}</div>
                            </div>` : ''}
                        </div>
                    </div>
                </details>`;
        }).join('');
    }

    // ---- Arquivos accordion ----
    function mdFilesSection(files, fileTableMap) {
        if (!files.length) return `<div class="module-detail-empty">Nenhum arquivo mapeado</div>`;

        // Mapa rápido: arquivo → tabelas
        const ftMap = {};
        (fileTableMap || []).forEach(entry => { ftMap[entry.file] = entry.tables; });

        return files.map(group => {
            const icon = mdFileIcon[group.type] || 'insert_drive_file';
            const items = group.files.map(f => {
                const tables = ftMap[f.path] || [];
                const tablesPill = tables.length
                    ? `<span class="md-file-tables-pill">${tables.length} tabela${tables.length > 1 ? 's' : ''}</span>`
                    : '';
                return `
                    <div class="md-file-row" title="${escapeHtml(f.path)}">
                        <span class="material-symbols-outlined" style="font-size:14px;color:#059669">${icon}</span>
                        <span class="md-file-name">${escapeHtml(f.name)}</span>
                        <span class="md-file-size">${escapeHtml(f.size_fmt)}</span>
                        ${tablesPill}
                    </div>`;
            }).join('');

            return `
                <details class="md-file-group">
                    <summary>
                        <span class="material-symbols-outlined" style="font-size:15px">${icon}</span>
                        <strong>.${group.type}</strong>
                        <span class="md-file-count">${group.count} arquivo${group.count > 1 ? 's' : ''}</span>
                        <span class="md-file-total-size">${group.total_size}</span>
                        <span class="material-symbols-outlined md-row-caret">expand_more</span>
                    </summary>
                    <div class="md-file-list">${items}</div>
                </details>`;
        }).join('');
    }

    // ---- Mapa Arquivo → Tabelas ----
    function mdFileTableMapSection(fileTableMap) {
        if (!fileTableMap?.length) return `<div class="module-detail-empty">Nenhum mapeamento disponível</div>`;

        const top = fileTableMap.slice(0, 10);
        return `
            <div class="md-file-table-map">
                ${top.map(entry => `
                    <div class="md-ftm-row">
                        <span class="md-ftm-file">${escapeHtml(entry.name)}</span>
                        <div class="md-ftm-tables">
                            ${entry.tables.map(t => `<code class="md-ftm-table">${escapeHtml(t)}</code>`).join('')}
                        </div>
                    </div>`).join('')}
                ${fileTableMap.length > 10 ? `<div class="module-detail-empty">+${fileTableMap.length - 10} arquivos adicionais</div>` : ''}
            </div>`;
    }

    // ---- Card principal do módulo ----
    function mdModuleCard(mod, modules) {
        const sens = mod.sensitivity || 'low';
        const sensLabel = mdSensLabel[sens] || sens;

        const sharedCount = mod.tables.filter(t => t.shared_with?.length).length;

        return `
            <details class="module-detail-card">
                <summary class="module-detail-card-header">
                    <div class="module-icon-badge sensitivity-${sens}">
                        <span class="material-symbols-outlined">${escapeHtml(mod.icon)}</span>
                    </div>
                    <div class="module-detail-card-meta">
                        <strong>${escapeHtml(mod.label)}</strong>
                        <p>${escapeHtml(mod.description)}</p>
                        <div class="module-detail-pills">
                            <span class="module-detail-pill db-pill">
                                <span class="material-symbols-outlined">storage</span>
                                ${mod.table_count} tabela${mod.table_count !== 1 ? 's' : ''}
                            </span>
                            <span class="module-detail-pill file-pill">
                                <span class="material-symbols-outlined">folder_open</span>
                                ${mod.file_count} arquivo${mod.file_count !== 1 ? 's' : ''}
                            </span>
                            ${sharedCount ? `<span class="module-detail-pill" style="background:#fef3c7;color:#92400e">
                                <span class="material-symbols-outlined">share</span>
                                ${sharedCount} compartilhada${sharedCount > 1 ? 's' : ''}
                            </span>` : ''}
                            <span class="sensitivity-badge ${sens}">${sensLabel}</span>
                        </div>
                    </div>
                    <span class="material-symbols-outlined module-detail-caret">expand_more</span>
                </summary>

                <div class="md-card-body">
                    <!-- Abas internas -->
                    <div class="md-tabs">
                        <button class="md-tab active" data-tab="tables">
                            <span class="material-symbols-outlined">storage</span>
                            Banco de Dados (${mod.table_count})
                        </button>
                        <button class="md-tab" data-tab="files">
                            <span class="material-symbols-outlined">folder_open</span>
                            Arquivos (${mod.file_count})
                        </button>
                        <button class="md-tab" data-tab="filemap">
                            <span class="material-symbols-outlined">account_tree</span>
                            Arquivo→Tabela
                        </button>
                    </div>

                    <div class="md-tab-content active" data-panel="tables">
                        <div class="md-tables-list">
                            ${mdTablesSection(mod.tables, modules)}
                        </div>
                    </div>
                    <div class="md-tab-content" data-panel="files">
                        ${mdFilesSection(mod.files, mod.file_table_map)}
                    </div>
                    <div class="md-tab-content" data-panel="filemap">
                        ${mdFileTableMapSection(mod.file_table_map)}
                    </div>
                </div>
            </details>`;
    }

    // ---- Renderer principal ----
    function renderModuleDetailResult(data) {
        const container = document.getElementById('moduleDetailResult');
        if (!container) return;

        if (!data.success || !data.modules?.length) {
            container.innerHTML = `<div class="empty-state"><span class="material-symbols-outlined">error_outline</span><p>${data.message || 'Nenhum módulo encontrado.'}</p></div>`;
            return;
        }

        const covPct = data.table_total ? Math.round((data.table_covered / data.table_total) * 100) : 0;

        const summaryHtml = `
            <div class="module-detail-summary">
                <div class="module-detail-summary-item">
                    <span class="material-symbols-outlined">hub</span>
                    <strong>${data.module_count}</strong>&nbsp;módulos
                </div>
                <div class="module-detail-summary-item">
                    <span class="material-symbols-outlined">storage</span>
                    <strong>${data.table_covered}/${data.table_total}</strong>&nbsp;tabelas cobertas (${covPct}%)
                </div>
                <div class="module-detail-summary-item">
                    <span class="material-symbols-outlined">insert_drive_file</span>
                    <strong>${data.file_total}</strong>&nbsp;arquivos
                </div>
                <div class="module-detail-summary-item" style="color:#d97706">
                    <span class="material-symbols-outlined">share</span>
                    <strong>${data.shared_count}</strong>&nbsp;tabelas compartilhadas
                </div>
                <button class="md-export-btn" id="btnExportModuleDetail" title="Exportar JSON">
                    <span class="material-symbols-outlined">download</span>
                    Exportar JSON
                </button>
            </div>`;

        const cardsHtml = data.modules
            .map(mod => mdModuleCard(mod, data.modules))
            .join('');

        container.innerHTML = summaryHtml + `<div class="module-detail-grid">${cardsHtml}</div>`;

        // Ativar abas internas
        container.querySelectorAll('.md-tabs').forEach(tabBar => {
            tabBar.addEventListener('click', e => {
                const btn = e.target.closest('.md-tab');
                if (!btn) return;
                const tabId = btn.dataset.tab;
                const card = btn.closest('.module-detail-card');
                card.querySelectorAll('.md-tab').forEach(t => t.classList.toggle('active', t === btn));
                card.querySelectorAll('.md-tab-content').forEach(p => {
                    p.classList.toggle('active', p.dataset.panel === tabId);
                });
            });
        });

        // Exportar JSON
        document.getElementById('btnExportModuleDetail')?.addEventListener('click', () => {
            const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
            const url  = URL.createObjectURL(blob);
            const a    = document.createElement('a');
            a.href = url;
            a.download = `module_inventory_${new Date().toISOString().slice(0,10)}.json`;
            a.click();
            URL.revokeObjectURL(url);
            showToast('JSON exportado!', 'success');
        });
    }

    async function runModuleDetailInventory() {
        const btn = document.getElementById('btnRunModuleDetailInventory');
        const container = document.getElementById('moduleDetailResult');
        if (!btn || !container) return;

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Analisando…';
        container.innerHTML = `
            <div class="empty-state">
                <span class="material-symbols-outlined" style="animation:spin 1s linear infinite;font-size:40px">settings</span>
                <p>Varrendo módulos, tabelas, colunas e arquivos… Aguarde.</p>
            </div>`;

        try {
            const formData = new FormData();
            formData.append('csrf_token', window.CSRF_TOKEN || '');

            const resp = await fetch('includes/api/admin/admin_module_detail_inventory.php', {
                method: 'POST',
                body: formData,
            });

            const data = await resp.json();
            renderModuleDetailResult(data);

            if (data.success) {
                showToast(
                    `${data.module_count} módulos · ${data.table_covered}/${data.table_total} tabelas · ${data.file_total} arquivos`,
                    'success'
                );
            } else {
                showToast(data.message || 'Erro ao analisar módulos', 'error');
            }
        } catch (err) {
            console.error('Erro no detalhamento de módulos:', err);
            showToast('Erro de comunicação ao analisar módulos', 'error');
            container.innerHTML = `<div class="empty-state"><span class="material-symbols-outlined">error_outline</span><p>Erro de comunicação.</p></div>`;
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }

    document.getElementById('btnRunModuleDetailInventory')?.addEventListener('click', runModuleDetailInventory);

    window.AdminServerCheck = { load: loadServerCheck, loadSystemSettings, loadCalendarDays, loadTechnicalCatalogs };
});
