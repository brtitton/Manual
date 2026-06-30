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
        console.error("Modulo administrativo sem helpers compartilhados:", "includes/js/admin_scheduled_tasks.js");
        return;
    }

    /* =========================
       AGENDAMENTO DE TAREFAS
    ========================== */
    const tasksApiUrl = "includes/api/admin/admin_scheduled_tasks.php";
    const taskForm = document.getElementById("taskForm");
    const taskId = document.getElementById("taskId");
    const taskName = document.getElementById("taskName");
    const taskKey = document.getElementById("taskKey");
    const taskFrequency = document.getElementById("taskFrequency");
    const taskDayOfWeek = document.getElementById("taskDayOfWeek");
    const taskDayOfMonth = document.getElementById("taskDayOfMonth");
    const taskRunTime = document.getElementById("taskRunTime");
    const taskEmailTo = document.getElementById("taskEmailTo");
    const taskDescription = document.getElementById("taskDescription");
    const taskActive = document.getElementById("taskActive");
    const taskFormTitle = document.getElementById("taskFormTitle");
    const taskFormOverlay = document.getElementById("taskFormOverlay");
    const btnNewTask = document.getElementById("btnNewTask");
    const btnClearTask = document.getElementById("btnClearTask");
    const btnCancelTask = document.getElementById("btnCancelTask");
    const btnCloseTaskForm = document.getElementById("btnCloseTaskForm");
    const btnRefreshTasks = document.getElementById("btnRefreshTasks");
    const btnBackTasks = document.getElementById("btnBackTasks");
    const tasksTableBody = document.getElementById("tasksTableBody");
    const tasksTableCount = document.getElementById("tasksTableCount");

    if (taskForm && taskForm.parentElement !== document.body) {
        if (taskFormOverlay) {
            document.body.appendChild(taskFormOverlay);
        }
        document.body.appendChild(taskForm);
    }

    let scheduledTasksCache = [];

    function taskTypeLabel(key) {
        const labels = {
            weekly_ticket_summary: "Relatório semanal de chamados",
            weekly_database_backup: "Backup semanal dos dados",
            daily_open_tickets_summary: "Resumo diário de chamados abertos",
            monthly_knowledge_base_summary: "Relatório mensal da base de conhecimento",
            weekly_audit_summary: "Relatório semanal de auditoria",
            weekly_kb_opportunities_summary: "Oportunidades semanais para KB",
            system_version_manifest: "Extrato de versão do sistema",
            access_peak_report: "Relatório de horários de acesso",
            logs_retention_cleanup: "Expurgo de logs antigos (manutenção)"
        };
        return labels[key] || key || "-";
    }

    function frequencyLabel(task) {
        const freq = task.frequency || "weekly";
        if (freq === "daily") return "Diária";
        if (freq === "monthly") return `Mensal, dia ${task.day_of_month || 1}`;

        const days = ["Domingo", "Segunda", "Terça", "Quarta", "Quinta", "Sexta", "Sábado"];
        return `Semanal, ${days[Number(task.day_of_week || 0)]}`;
    }

    function statusLabel(status) {
        if (status === "success") return "Sucesso";
        if (status === "error") return "Erro";
        return "Nunca executada";
    }

    function formatDateTime(value) {
        if (!value) return "-";
        return String(value).replace("T", " ").slice(0, 16);
    }

    function normalizeTimeForInput(value) {
        return value ? String(value).slice(0, 5) : "08:00";
    }

    function updateTaskFrequencyFields() {
        const freq = taskFrequency?.value || "weekly";
        if (taskDayOfWeek) taskDayOfWeek.disabled = freq !== "weekly";
        if (taskDayOfMonth) taskDayOfMonth.disabled = freq !== "monthly";
    }

    function openTaskForm(mode = "new") {
        if (!taskForm) return;
        taskForm.classList.add("is-open");
        if (taskFormOverlay) {
            taskFormOverlay.hidden = false;
            requestAnimationFrame(() => taskFormOverlay.classList.add("is-open"));
        }
        document.body.classList.add("task-form-open");
        taskFormTitle.textContent = mode === "edit" ? "Editar tarefa agendada" : "Nova tarefa agendada";
        setTimeout(() => taskName?.focus(), 80);
    }

    function closeTaskForm() {
        if (!taskForm) return;
        taskForm.classList.remove("is-open");
        if (taskFormOverlay) {
            taskFormOverlay.classList.remove("is-open");
            setTimeout(() => {
                if (!taskForm.classList.contains("is-open")) {
                    taskFormOverlay.hidden = true;
                }
            }, 180);
        }
        document.body.classList.remove("task-form-open");
    }

    function resetTaskForm() {
        if (!taskForm) return;
        taskForm.reset();
        taskId.value = "";
        taskKey.value = "weekly_ticket_summary";
        taskFrequency.value = "weekly";
        taskDayOfWeek.value = "1";
        taskDayOfMonth.value = "";
        taskRunTime.value = "08:00";
        if (taskEmailTo) taskEmailTo.value = "";
        taskActive.checked = true;
        taskFormTitle.textContent = "Nova tarefa agendada";
        updateTaskFrequencyFields();
    }

    function fillTaskForm(task) {
        if (!taskForm || !task) return;
        taskId.value = task.id || "";
        taskName.value = task.name || "";
        taskKey.value = task.task_key || "weekly_ticket_summary";
        taskFrequency.value = task.frequency || "weekly";
        taskDayOfWeek.value = task.day_of_week ?? "1";
        taskDayOfMonth.value = task.day_of_month || "";
        taskRunTime.value = normalizeTimeForInput(task.run_time);
        if (taskEmailTo) taskEmailTo.value = task.email_to || "";
        taskDescription.value = task.description || "";
        taskActive.checked = Number(task.active) === 1;
        taskFormTitle.textContent = "Editar tarefa agendada";
        updateTaskFrequencyFields();
        openTaskForm("edit");
    }

    function renderScheduledTasks(tasks) {
        if (!tasksTableBody) return;

        scheduledTasksCache = Array.isArray(tasks) ? tasks : [];
        if (tasksTableCount) {
            tasksTableCount.textContent = `${scheduledTasksCache.length} registro${scheduledTasksCache.length === 1 ? "" : "s"}`;
        }

        if (!scheduledTasksCache.length) {
            tasksTableBody.innerHTML = `
                <tr>
                    <td colspan="5">
                        <div class="empty-state">
                            <span class="material-symbols-outlined">event_busy</span>
                            <p>Nenhuma tarefa cadastrada.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        tasksTableBody.innerHTML = scheduledTasksCache.map(task => {
            const activeText = Number(task.active) === 1 ? "Pausar" : "Ativar";
            const activeIcon = Number(task.active) === 1 ? "pause_circle" : "play_circle";
            const lastMessage = task.last_message
                ? `<span class="task-last-message ${escapeHtml(task.last_status || "never")}">${escapeHtml(task.last_message)}</span>`
                : `<span class="task-last-message never">Sem mensagem de execução.</span>`;
            const output = task.last_output_path
                ? `<a href="includes/api/admin/admin_task_output.php?id=${encodeURIComponent(task.id)}" class="task-output-link" title="Baixar arquivo gerado">${escapeHtml(task.last_output_path.split("/").pop())}</a>`
                : "";
            const emailInfo = task.email_to
                ? `<div class="task-email-line" title="${escapeHtml(task.email_to)}"><span class="material-symbols-outlined">outgoing_mail</span>${escapeHtml(task.email_to)}</div>`
                : "";

            return `
                <tr>
                    <td>
                        <div class="task-name-cell">
                            <strong title="${escapeHtml(task.name)}">${escapeHtml(task.name)}</strong>
                            <div class="task-description-line" title="${escapeHtml(task.description || taskTypeLabel(task.task_key))}">
                                ${escapeHtml(task.description || taskTypeLabel(task.task_key))}
                            </div>
                        </div>
                        ${emailInfo}
                        ${output ? `<div class="task-output-line">${output}</div>` : ""}
                    </td>
                    <td>${escapeHtml(frequencyLabel(task))}<br><small>${escapeHtml(normalizeTimeForInput(task.run_time))}</small></td>
                    <td>${escapeHtml(formatDateTime(task.next_run_at))}</td>
                    <td>${escapeHtml(formatDateTime(task.last_run_at))}</td>
                    <td>
                        <span class="task-status ${escapeHtml(task.last_status || "never")}">
                            ${escapeHtml(statusLabel(task.last_status))}
                        </span>
                    </td>
                </tr>
                <tr class="task-actions-row">
                    <td colspan="5">
                        <div class="task-row-footer">
                            <div class="task-run-feedback">
                                <span class="material-symbols-outlined">info</span>
                                ${lastMessage}
                            </div>
                            <div class="task-actions">
                                <button class="task-action-pill edit btn-task-edit" type="button" title="Editar" data-id="${escapeHtml(task.id)}">
                                    <span class="material-symbols-outlined">edit</span>
                                    Editar
                                </button>
                                <button class="task-action-pill run btn-task-run" type="button" title="Executar agora" data-id="${escapeHtml(task.id)}">
                                    <span class="material-symbols-outlined">play_arrow</span>
                                    Executar
                                </button>
                                <button class="task-action-pill toggle btn-task-toggle btn-toggle-state" type="button" title="${activeText}" data-id="${escapeHtml(task.id)}" data-state="${Number(task.active) === 1 ? "active" : "inactive"}">
                                    <span class="material-symbols-outlined">${activeIcon}</span>
                                    ${activeText}
                                </button>
                                <button class="task-action-pill delete btn-task-delete" type="button" title="Excluir" data-id="${escapeHtml(task.id)}">
                                    <span class="material-symbols-outlined">delete</span>
                                    Excluir
                                </button>
                            </div>
                        </div>
                    </td>
                </tr>
            `;
        }).join("");
    }

    async function loadScheduledTasks() {
        if (!tasksTableBody) return;

        tasksTableBody.innerHTML = `<tr><td colspan="5">Carregando tarefas...</td></tr>`;

        try {
            const data = await fetchJson(tasksApiUrl);
            renderScheduledTasks(data.tasks || []);
        } catch (error) {
            console.error(error);
            tasksTableBody.innerHTML = `<tr><td colspan="5">Erro ao carregar tarefas.</td></tr>`;
            showToast("Erro ao carregar tarefas agendadas.", "error");
        }
    }

    async function postScheduledTask(formData) {
        formData.append("csrf_token", window.CSRF_TOKEN || "");
        return fetchJson(tasksApiUrl, {
            method: "POST",
            body: formData
        });
    }

    taskFrequency?.addEventListener("change", updateTaskFrequencyFields);
    btnClearTask?.addEventListener("click", resetTaskForm);
    btnNewTask?.addEventListener("click", () => {
        resetTaskForm();
        openTaskForm("new");
    });
    btnCancelTask?.addEventListener("click", closeTaskForm);
    btnCloseTaskForm?.addEventListener("click", closeTaskForm);
    taskFormOverlay?.addEventListener("click", closeTaskForm);
    btnRefreshTasks?.addEventListener("click", loadScheduledTasks);
    btnBackTasks?.addEventListener("click", () => {
        hideAllSections();
        document.querySelector(".admin-grid")?.scrollIntoView({ behavior: "smooth", block: "start" });
    });

    taskKey?.addEventListener("change", () => {
        if (!taskName || taskName.value.trim()) return;
        taskName.value = taskTypeLabel(taskKey.value);
    });

    taskForm?.addEventListener("submit", async (event) => {
        event.preventDefault();

        const formData = new FormData(taskForm);
        formData.append("action", "save");
        formData.set("active", taskActive?.checked ? "1" : "0");

        try {
            await postScheduledTask(formData);
            showToast("Tarefa salva com sucesso.", "success");
            resetTaskForm();
            closeTaskForm();
            await loadScheduledTasks();
        } catch (error) {
            showToast(error.message || "Erro ao salvar tarefa.", "error");
        }
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && taskForm?.classList.contains("is-open")) {
            closeTaskForm();
        }
    });

    document.addEventListener("click", async (event) => {
        const editBtn = event.target.closest(".btn-task-edit");
        const runBtn = event.target.closest(".btn-task-run");
        const toggleBtnTask = event.target.closest(".btn-task-toggle");
        const deleteBtn = event.target.closest(".btn-task-delete");

        if (editBtn) {
            const task = scheduledTasksCache.find(item => String(item.id) === String(editBtn.dataset.id));
            fillTaskForm(task);
            return;
        }

        if (runBtn) {
            const formData = new FormData();
            formData.append("action", "run");
            formData.append("id", runBtn.dataset.id);
            runBtn.disabled = true;
            const originalHtml = runBtn.innerHTML;
            runBtn.innerHTML = '<span class="material-symbols-outlined">hourglass_top</span>Executando';
            try {
                const data = await postScheduledTask(formData);
                showToast(data.result?.message || "Tarefa executada.", data.success ? "success" : "error");
                await loadScheduledTasks();
            } catch (error) {
                console.error("Falha ao executar tarefa agendada:", error);
                showToast(error.message || "Erro ao executar tarefa.", "error");
                await loadScheduledTasks();
            } finally {
                runBtn.disabled = false;
                runBtn.innerHTML = originalHtml;
            }
            return;
        }

        if (toggleBtnTask) {
            const formData = new FormData();
            formData.append("action", "toggle");
            formData.append("id", toggleBtnTask.dataset.id);
            try {
                await postScheduledTask(formData);
                await loadScheduledTasks();
            } catch (error) {
                showToast(error.message || "Erro ao alterar status da tarefa.", "error");
            }
            return;
        }

        if (deleteBtn) {
            const confirmed = await adminConfirm({
                icon: "event_busy",
                title: "Excluir tarefa agendada",
                message: "Deseja excluir esta tarefa agendada?",
                detail: "A tarefa deixará de aparecer na agenda e não será executada novamente.",
                confirmText: "Excluir"
            });
            if (!confirmed) return;
            const formData = new FormData();
            formData.append("action", "delete");
            formData.append("id", deleteBtn.dataset.id);
            try {
                await postScheduledTask(formData);
                showToast("Tarefa excluída.", "success");
                await loadScheduledTasks();
            } catch (error) {
                showToast(error.message || "Erro ao excluir tarefa.", "error");
            }
        }
    });

    resetTaskForm();


    window.AdminScheduledTasks = { load: loadScheduledTasks };
});
