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
        console.error("Modulo administrativo sem helpers compartilhados:", "includes/js/admin_dynamic_forms.js");
        return;
    }

    /* =========================
       FORMULÁRIOS DINÂMICOS
    ========================== */
    const dynamicFormsApi = "includes/api/formularios/admin_dynamic_forms.php";
    const dynamicFormsList = document.getElementById("dynamicFormsList");
    const btnNewDynamicForm = document.getElementById("btnNewDynamicForm");
    const btnReloadDynamicForms = document.getElementById("btnReloadDynamicForms");
    const dynamicFormEditor = document.getElementById("dynamicFormEditor");
    const dynamicFormId = document.getElementById("dynamicFormId");
    const dynamicFormName = document.getElementById("dynamicFormName");
    const dynamicFormDescription = document.getElementById("dynamicFormDescription");
    const dynamicFormType = document.getElementById("dynamicFormType");
    const dynamicFormMotive = document.getElementById("dynamicFormMotive");
    const dynamicFormActive = document.getElementById("dynamicFormActive");
    const dynamicFormShowSubject = document.getElementById("dynamicFormShowSubject");
    const dynamicFormShowDescription = document.getElementById("dynamicFormShowDescription");
    const dynamicFormShowAttachment = document.getElementById("dynamicFormShowAttachment");
    const btnDeleteDynamicForm = document.getElementById("btnDeleteDynamicForm");
    const dynamicFieldsList = document.getElementById("dynamicFieldsList");
    const btnNewDynamicField = document.getElementById("btnNewDynamicField");
    const dynamicFieldEditor = document.getElementById("dynamicFieldEditor");
    const dynamicFieldId = document.getElementById("dynamicFieldId");
    const dynamicFieldLabel = document.getElementById("dynamicFieldLabel");
    const dynamicFieldKey = document.getElementById("dynamicFieldKey");
    const dynamicFieldType = document.getElementById("dynamicFieldType");
    const dynamicFieldRequired = document.getElementById("dynamicFieldRequired");
    const dynamicFieldOrder = document.getElementById("dynamicFieldOrder");
    const dynamicFieldWidth = document.getElementById("dynamicFieldWidth");
    const dynamicFieldActive = document.getElementById("dynamicFieldActive");
    const dynamicFieldPlaceholder = document.getElementById("dynamicFieldPlaceholder");
    const dynamicFieldMask = document.getElementById("dynamicFieldMask");
    const dynamicFieldMaskPreset = document.getElementById("dynamicFieldMaskPreset");
    const dynamicFieldHelp = document.getElementById("dynamicFieldHelp");
    const dynamicFieldShowIf = document.getElementById("dynamicFieldShowIf");
    const dynamicFieldShowValue = document.getElementById("dynamicFieldShowValue");
    const dynamicFieldOptions = document.getElementById("dynamicFieldOptions");
    const dynamicFieldTypeHint = document.getElementById("dynamicFieldTypeHint");
    const dynamicFieldOptionsBlock = document.getElementById("dynamicFieldOptionsBlock");
    const btnCancelDynamicField = document.getElementById("btnCancelDynamicField");
    const btnDeleteDynamicField = document.getElementById("btnDeleteDynamicField");
    const dynamicFormsOpenTicketEnabled = document.getElementById("dynamicFormsOpenTicketEnabled");
    const dynamicFormsMigrationEnabled = document.getElementById("dynamicFormsMigrationEnabled");
    const dynamicFormsMigrationAccordion = document.getElementById("dynamicFormsMigrationAccordion");
    const dynamicMigrationApi = "includes/api/formularios/admin_dynamic_form_migrations.php";
    const btnSimulateDynamicMigration = document.getElementById("btnSimulateDynamicMigration");
    const btnRunDynamicMigration = document.getElementById("btnRunDynamicMigration");
    const dynamicMigrationResult = document.getElementById("dynamicMigrationResult");
    const btnGenerateStandardDynamicForms = document.getElementById("btnGenerateStandardDynamicForms");
    const dynamicStandardResult = document.getElementById("dynamicStandardResult");

    let dynamicFormsLoaded = false;
    let dynamicBootstrap = { types: [], motives: [], field_types: [] };
    let dynamicForms = [];
    let dynamicCurrent = null;
    let dynamicSettingsLoaded = false;
    const dynamicFieldTypeHints = {
        text: "Texto livre para nomes, cargos, setores e observações curtas.",
        number: "Aceita apenas valores numéricos.",
        cpf: "Validação visual para CPF. Use a máscara 000.000.000-00 quando necessário.",
        email: "Campo indicado para e-mails pessoais ou institucionais.",
        phone: "Campo indicado para telefone fixo ou celular.",
        boolean: "Campo Sim/Não. Use opções apenas quando quiser rótulos personalizados.",
        month_year: "Campo específico para competência no formato mês/ano, como 05/2026.",
        select: "Lista de seleção. Preencha as opções abaixo, uma por linha.",
        multiaccess: "Lista de múltiplos acessos. Use uma opção por linha.",
        user_period_grid: "Tabela repetível para usuário de acesso, período e tipo de registro. Indicada para férias, atestado e licenças.",
        asset_network_grid: "Tabela repetível para usuário, patrimônio, MAC, estação de origem, estação de destino e telefone.",
        emails_cc: "Campo para adicionar e-mails extras que receberão cópia do e-mail de confirmação do chamado.",
        textarea: "Texto longo para descrições e justificativas.",
        date: "Campo de data com seletor nativo do navegador.",
        file: "Campo para anexar documento ao formulário."
    };
    const dynamicFieldWidthLabels = {
        full: "Linha inteira",
        half: "Metade",
        third: "Um terço"
    };

    function dynamicFieldTypeLabel(value) {
        const item = (dynamicBootstrap.field_types || []).find((type) => String(type.value) === String(value));
        return item?.label || value || "Campo";
    }

    function dynamicPost(payload) {
        return fetchJson(dynamicFormsApi, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ ...payload, csrf_token: window.CSRF_TOKEN || "" })
        });
    }

    function dynamicMigrationPost(payload) {
        return fetchJson(dynamicMigrationApi, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ ...payload, csrf_token: window.CSRF_TOKEN || "" })
        });
    }

    function applyDynamicSettings(settings = {}) {
        if (dynamicFormsOpenTicketEnabled) {
            dynamicFormsOpenTicketEnabled.checked = !!settings.open_ticket_enabled;
        }
        if (dynamicFormsMigrationEnabled) {
            dynamicFormsMigrationEnabled.checked = settings.migration_enabled !== false;
        }
        if (dynamicFormsMigrationAccordion) {
            const migrationEnabled = settings.migration_enabled !== false;
            dynamicFormsMigrationAccordion.hidden = !migrationEnabled;
            if (!migrationEnabled) {
                dynamicFormsMigrationAccordion.open = false;
            }
        }
    }

    async function saveDynamicSettings(changedInput = null) {
        if (!dynamicSettingsLoaded) return;
        const inputs = [dynamicFormsOpenTicketEnabled, dynamicFormsMigrationEnabled].filter(Boolean);
        const previous = inputs.map((input) => [input, input.checked]);
        inputs.forEach((input) => { input.disabled = true; });

        try {
            const data = await dynamicPost({
                action: "save_settings",
                open_ticket_enabled: dynamicFormsOpenTicketEnabled?.checked ? 1 : 0,
                migration_enabled: dynamicFormsMigrationEnabled?.checked ? 1 : 0
            });
            applyDynamicSettings(data.settings || {});
            showToast(data.message || "Configuração salva.", "success");
        } catch (error) {
            previous.forEach(([input, checked]) => { input.checked = checked; });
            if (changedInput) {
                changedInput.checked = !changedInput.checked;
            }
            showToast(error.message || "Erro ao salvar configuração.", "error");
        } finally {
            inputs.forEach((input) => { input.disabled = false; });
        }
    }

    function renderDynamicStandardResult(data, isError = false) {
        if (!dynamicStandardResult) return;
        const created = data?.created || [];
        const skipped = data?.skipped || [];
        dynamicStandardResult.className = `dynamic-standard-result ${isError ? "is-error" : "is-success"}`;
        dynamicStandardResult.innerHTML = `
            <span class="material-symbols-outlined">${isError ? "error" : "check_circle"}</span>
            <div>
                <p>${escapeHtml(data?.message || (isError ? "Erro ao gerar modelos padrão." : "Operação concluída."))}</p>
                ${created.length || skipped.length ? `
                    <div class="dynamic-standard-metrics">
                        <span><b>${escapeHtml(created.length)}</b> criados</span>
                        <span><b>${escapeHtml(skipped.length)}</b> ignorados</span>
                    </div>
                ` : ""}
            </div>
        `;
    }

    async function generateStandardDynamicForms() {
        if (!btnGenerateStandardDynamicForms) return;
        const confirmed = await adminConfirm({
            icon: "auto_fix_high",
            title: "Gerar modelos padrão",
            message: "O sistema criará formulários inativos para os tipos de solicitação que ainda não possuem modelo dinâmico.",
            detail: "Nada será ativado automaticamente. Depois da geração, revise campos, máscaras, obrigatoriedade e vínculo antes de liberar para os usuários.",
            confirmText: "Gerar modelos",
            cancelText: "Cancelar"
        });
        if (!confirmed) {
            return;
        }

        const originalHtml = btnGenerateStandardDynamicForms.innerHTML;
        btnGenerateStandardDynamicForms.disabled = true;
        btnGenerateStandardDynamicForms.innerHTML = `<span class="material-symbols-outlined">hourglass_top</span>Gerando...`;
        if (dynamicStandardResult) {
            dynamicStandardResult.className = "dynamic-standard-result";
            dynamicStandardResult.innerHTML = `<span class="material-symbols-outlined">hourglass_top</span><p>Gerando modelos padrão sem ativar automaticamente...</p>`;
        }

        try {
            const data = await dynamicPost({ action: "generate_standard_forms" });
            renderDynamicStandardResult(data, false);
            showToast(data.message || "Modelos padrão gerados.", "success");
            dynamicFormsLoaded = false;
            await loadDynamicForms(true);
        } catch (error) {
            renderDynamicStandardResult({ message: error.message || "Erro ao gerar modelos padrão." }, true);
            showToast(error.message || "Erro ao gerar modelos padrão.", "error");
        } finally {
            btnGenerateStandardDynamicForms.disabled = false;
            btnGenerateStandardDynamicForms.innerHTML = originalHtml;
        }
    }

    function resetDynamicMigrationResult(message = "Selecione um formulário e clique em Simular para ver quais chamados antigos podem ser convertidos para este formulário dinâmico.") {
        if (!dynamicMigrationResult) return;
        dynamicMigrationResult.className = "dynamic-migration-result";
        dynamicMigrationResult.innerHTML = `
            <span class="material-symbols-outlined">info</span>
            <p>${escapeHtml(message)}</p>
        `;
    }

    function renderDynamicMigrationResult(data, mode = "simulate") {
        if (!dynamicMigrationResult) return;
        const summary = data?.summary || {};
        const mapped = data?.mapped_fields || [];
        const ignored = data?.ignored_fields || [];
        const samples = data?.sample_tickets || [];
        const executed = mode === "execute";
        const title = executed ? "Migração executada" : "Simulação da migração";
        const icon = executed ? "check_circle" : "fact_check";
        const lead = executed
            ? "Os chamados pendentes foram convertidos para respostas do formulário dinâmico. A rotina evita gravar o mesmo chamado duas vezes."
            : "Nenhum dado foi alterado. Esta tela mostra o que será convertido se você clicar em Executar migração.";
        dynamicMigrationResult.className = `dynamic-migration-result ${executed ? "is-success" : "is-ready"}`;
        dynamicMigrationResult.innerHTML = `
            <div class="dynamic-migration-summary">
                <span class="material-symbols-outlined">${icon}</span>
                <div>
                    <strong>${title}</strong>
                    <p>${escapeHtml(lead)}</p>
                </div>
            </div>
            <div class="dynamic-migration-metrics">
                <span><b>${escapeHtml(summary.matching_tickets ?? 0)}</b><strong>Chamados do tipo</strong><small>Total de chamados antigos encontrados para o tipo/motivo deste formulário.</small></span>
                <span><b>${escapeHtml(summary.already_migrated ?? 0)}</b><strong>Já convertidos</strong><small>Chamados que já passaram por esta migração e não serão repetidos.</small></span>
                <span><b>${escapeHtml(summary.to_migrate ?? 0)}</b><strong>Serão migrados</strong><small>Chamados pendentes que receberão respostas dinâmicas ao executar.</small></span>
                <span><b>${escapeHtml(summary.mapped_fields ?? 0)}</b><strong>Campos preenchidos</strong><small>Campos do formulário que têm origem equivalente no chamado antigo.</small></span>
                <span><b>${escapeHtml(summary.ignored_fields ?? 0)}</b><strong>Sem origem automática</strong><small>Campos que precisam continuar manuais ou não têm coluna equivalente no chamado antigo.</small></span>
                ${executed ? `<span><b>${escapeHtml(summary.answers_inserted ?? 0)}</b><strong>Respostas gravadas</strong><small>Valores inseridos na tabela de respostas dinâmicas.</small></span>` : ""}
            </div>
            <div class="dynamic-migration-columns">
                <div>
                    <h4>Campos que serão preenchidos</h4>
                    ${mapped.length ? `<ul>${mapped.map((field) => `<li>${escapeHtml(field.label)} <small>Será preenchido com a coluna antiga: ${escapeHtml(field.source)}</small></li>`).join("")}</ul>` : "<p>Nenhum campo tem origem automática no chamado antigo.</p>"}
                </div>
                <div>
                    <h4>Campos sem preenchimento automático</h4>
                    ${ignored.length ? `<ul>${ignored.map((field) => `<li>${escapeHtml(field.label)} <small>Não existe uma coluna antiga equivalente para este campo.</small></li>`).join("")}</ul>` : "<p>Todos os campos têm origem automática.</p>"}
                </div>
                <div>
                    <h4>Exemplos de chamados encontrados</h4>
                    ${samples.length ? `<ul>${samples.map((ticket) => `<li>Chamado #${escapeHtml(ticket.id)} <small>${escapeHtml(ticket.assunto || "Sem assunto")}</small></li>`).join("")}</ul>` : "<p>Nenhum chamado antigo foi encontrado para este tipo/motivo.</p>"}
                </div>
            </div>
        `;
    }

    async function runDynamicMigration(mode) {
        if (!dynamicCurrent?.form?.id) {
            showToast("Selecione um formulário antes de migrar chamados.", "info");
            resetDynamicMigrationResult("Selecione um formulário antes de migrar chamados.");
            return;
        }

        if (mode === "execute") {
            const confirmed = await adminConfirm({
                icon: "sync_alt",
                title: "Executar migração",
                message: "Os chamados antigos pendentes serão convertidos para respostas deste formulário dinâmico.",
                detail: "A rotina evita duplicidade e não altera o chamado original. Ela apenas grava respostas dinâmicas usando os campos antigos já existentes, incluindo o caminho do anexo quando houver.",
                confirmText: "Executar migração",
                cancelText: "Cancelar"
            });
            if (!confirmed) {
                return;
            }
        }

        const button = mode === "execute" ? btnRunDynamicMigration : btnSimulateDynamicMigration;
        const originalHtml = button?.innerHTML || "";
        if (button) {
            button.disabled = true;
            button.innerHTML = `<span class="material-symbols-outlined">hourglass_top</span>${mode === "execute" ? "Migrando..." : "Simulando..."}`;
        }
        if (dynamicMigrationResult) {
            dynamicMigrationResult.className = "dynamic-migration-result is-loading";
            dynamicMigrationResult.innerHTML = `<span class="material-symbols-outlined">hourglass_top</span><p>${mode === "execute" ? "Migrando chamados anteriores..." : "Simulando migração..."}</p>`;
        }

        try {
            const data = await dynamicMigrationPost({
                action: mode,
                form_id: dynamicCurrent.form.id
            });
            renderDynamicMigrationResult(data, mode);
            showToast(data.message || (mode === "execute" ? "Migração concluída." : "Simulação concluída."), "success");
        } catch (error) {
            if (dynamicMigrationResult) {
                dynamicMigrationResult.className = "dynamic-migration-result is-error";
                dynamicMigrationResult.innerHTML = `<span class="material-symbols-outlined">error</span><p>${escapeHtml(error.message || "Erro na migração.")}</p>`;
            }
            showToast(error.message || "Erro na migração.", "error");
        } finally {
            if (button) {
                button.disabled = false;
                button.innerHTML = originalHtml;
            }
        }
    }

    function dynamicOptionsText(field) {
        return (field.options || []).map((opt) => {
            const label = opt.option_label || "";
            const value = opt.option_value || "";
            return value && value !== label ? `${label}|${value}` : label;
        }).join("\n");
    }

    function dynamicSlug(value) {
        return String(value || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, "_")
            .replace(/^_+|_+$/g, "")
            .slice(0, 80);
    }

    function populateDynamicSelects() {
        if (dynamicFormType) {
            dynamicFormType.innerHTML = '<option value="">Sem vínculo</option>' +
                (dynamicBootstrap.types || []).map((type) => `<option value="${escapeHtml(type.id)}">${escapeHtml(type.name)}</option>`).join("");
        }

        if (dynamicFieldType) {
            dynamicFieldType.innerHTML = (dynamicBootstrap.field_types || [])
                .map((type) => `<option value="${escapeHtml(type.value)}">${escapeHtml(type.label)}</option>`)
                .join("");
        }

        refreshDynamicMotiveOptions();
    }

    function refreshDynamicMotiveOptions(selectedValue = "") {
        if (!dynamicFormMotive) return;
        const typeId = String(dynamicFormType?.value || "");
        const motives = (dynamicBootstrap.motives || []).filter((motive) => !typeId || String(motive.ticket_type_id) === typeId);
        const selectedValues = Array.isArray(selectedValue)
            ? selectedValue.map(String)
            : String(selectedValue || "").split(",").map((item) => item.trim()).filter(Boolean);
        dynamicFormMotive.innerHTML = motives.map((motive) => `
            <option value="${escapeHtml(motive.id)}" ${selectedValues.includes(String(motive.id)) ? "selected" : ""}>
                ${escapeHtml(motive.name)}
            </option>
        `).join("");
    }

    function selectedDynamicMotiveIds() {
        if (!dynamicFormMotive) return [];
        return Array.from(dynamicFormMotive.selectedOptions || [])
            .map((option) => String(option.value || "").trim())
            .filter(Boolean);
    }

    function resetDynamicFormEditor() {
        dynamicCurrent = null;
        if (dynamicFormId) dynamicFormId.value = "";
        if (dynamicFormName) dynamicFormName.value = "";
        if (dynamicFormDescription) dynamicFormDescription.value = "";
        if (dynamicFormType) dynamicFormType.value = "";
        refreshDynamicMotiveOptions("");
        if (dynamicFormActive) dynamicFormActive.value = "1";
        if (dynamicFormShowSubject) dynamicFormShowSubject.value = "1";
        if (dynamicFormShowDescription) dynamicFormShowDescription.value = "1";
        if (dynamicFormShowAttachment) dynamicFormShowAttachment.value = "1";
        renderDynamicFields([]);
        hideDynamicFieldEditor();
        resetDynamicMigrationResult();
    }

    function renderDynamicFormsList() {
        if (!dynamicFormsList) return;
        if (!dynamicForms.length) {
            dynamicFormsList.innerHTML = `
                <div class="empty-state">
                    <span class="material-symbols-outlined">dynamic_form</span>
                    <p>Nenhum formulário cadastrado.</p>
                </div>
            `;
            return;
        }

        const activeId = dynamicFormId?.value || "";
        dynamicFormsList.innerHTML = dynamicForms.map((form, index) => `
            <button type="button" class="dynamic-form-list-item ${String(form.id) === String(activeId) ? "active" : ""}" data-id="${escapeHtml(form.id)}">
                <em class="dynamic-form-list-number">${escapeHtml(String(index + 1).padStart(2, "0"))}</em>
                <span class="dynamic-form-list-content">
                    <strong>${escapeHtml(form.name)}</strong>
                    <span>${escapeHtml(form.ticket_type_name || "Sem tipo")} ${form.ticket_motive_names ? "· " + escapeHtml(form.ticket_motive_names) : (form.ticket_motive_name ? "· " + escapeHtml(form.ticket_motive_name) : "")}</span>
                    <small>${escapeHtml(form.fields_count || 0)} campo(s) · ${Number(form.is_active) ? "Ativo" : "Inativo"}</small>
                </span>
            </button>
        `).join("");
    }

    function renderDynamicFields(fields) {
        if (!dynamicFieldsList) return;
        if (!dynamicCurrent?.form?.id) {
            dynamicFieldsList.innerHTML = `
                <div class="empty-state">
                    <span class="material-symbols-outlined">fact_check</span>
                    <p>Salve ou selecione um formulário para cadastrar campos.</p>
                </div>
            `;
            return;
        }

        populateDynamicConditionFields(fields);

        if (!fields.length) {
            dynamicFieldsList.innerHTML = `
                <div class="empty-state">
                    <span class="material-symbols-outlined">add_task</span>
                    <p>Nenhum campo cadastrado para este formulário.</p>
                </div>
            `;
            return;
        }

        dynamicFieldsList.innerHTML = fields.map((field, index) => `
            <article class="dynamic-field-item" data-id="${escapeHtml(field.id)}">
                <div class="dynamic-field-order">${index + 1}</div>
                <div class="dynamic-field-info">
                    <strong>${escapeHtml(field.label)}</strong>
                    <span>${escapeHtml(field.field_key)}</span>
                    ${field.show_if_field_id ? `<small>Condicional: campo #${escapeHtml(field.show_if_field_id)} = ${escapeHtml(field.show_if_value || "")}</small>` : ""}
                </div>
                <div class="dynamic-field-tags">
                    <span>${escapeHtml(dynamicFieldTypeLabel(field.field_type))}</span>
                    <span>${escapeHtml(dynamicFieldWidthLabels[field.layout_width || "half"] || "Metade")}</span>
                    ${field.input_mask ? `<span>Máscara ${escapeHtml(field.input_mask)}</span>` : ""}
                    ${Number(field.is_required) ? "<span>Obrigatório</span>" : ""}
                    ${Number(field.is_active) ? "<span>Ativo</span>" : "<span>Inativo</span>"}
                </div>
                <div class="dynamic-field-actions">
                    <button type="button" class="btn-secondary dynamic-move-field" data-id="${escapeHtml(field.id)}" data-direction="up" title="Mover para cima" ${index === 0 ? "disabled" : ""}>
                        <span class="material-symbols-outlined">keyboard_arrow_up</span>
                    </button>
                    <button type="button" class="btn-secondary dynamic-move-field" data-id="${escapeHtml(field.id)}" data-direction="down" title="Mover para baixo" ${index === fields.length - 1 ? "disabled" : ""}>
                        <span class="material-symbols-outlined">keyboard_arrow_down</span>
                    </button>
                    <button type="button" class="btn-secondary dynamic-edit-field" data-id="${escapeHtml(field.id)}" title="Editar campo">
                        <span class="material-symbols-outlined">edit</span>
                    </button>
                </div>
            </article>
        `).join("");
    }

    function populateDynamicConditionFields(fields) {
        if (!dynamicFieldShowIf) return;
        const currentFieldId = dynamicFieldId?.value || "";
        dynamicFieldShowIf.innerHTML = '<option value="">Sempre mostrar</option>' +
            (fields || [])
                .filter((field) => String(field.id) !== String(currentFieldId))
                .map((field) => `<option value="${escapeHtml(field.id)}">${escapeHtml(field.label)}</option>`)
                .join("");
    }

    function updateDynamicFieldHelperState() {
        const type = dynamicFieldType?.value || "text";
        if (dynamicFieldTypeHint) {
            dynamicFieldTypeHint.textContent = dynamicFieldTypeHints[type] || "Escolha o tipo de dado que será preenchido.";
        }

        if (dynamicFieldOptionsBlock) {
            const usesOptions = ["select", "multiaccess", "boolean"].includes(type);
            dynamicFieldOptionsBlock.classList.toggle("dynamic-field-options-muted", !usesOptions);
            const textarea = dynamicFieldOptionsBlock.querySelector("textarea");
            if (textarea && type === "user_period_grid") {
                textarea.placeholder = "Este tipo usa colunas fixas: usuário de acesso, datas, dias, tipo e observação.";
            } else if (textarea && type === "asset_network_grid") {
                textarea.placeholder = "Este tipo usa colunas fixas: usuário, patrimônio, MAC, origem, destino e telefone.";
            } else if (textarea && type === "emails_cc") {
                textarea.placeholder = "Este tipo não usa opções — o usuário digita os e-mails ao abrir o chamado.";
            } else if (textarea) {
                textarea.placeholder = "Uma opção por linha. Use Texto|valor quando precisar.";
            }
        }

        if (dynamicFieldMaskPreset && dynamicFieldMask) {
            const currentMask = dynamicFieldMask.value.trim();
            const matchingPreset = Array.from(dynamicFieldMaskPreset.options).find((option) => option.value && option.value === currentMask);
            dynamicFieldMaskPreset.value = matchingPreset ? matchingPreset.value : "";
        }
    }

    async function loadDynamicForms(force = true) {
        if (!dynamicFormsList) return;
        if (!force && dynamicFormsLoaded) return;
        dynamicFormsList.innerHTML = `<div class="empty-state"><span class="material-symbols-outlined">hourglass_top</span><p>Carregando formulários...</p></div>`;
        try {
            const data = await fetchJson(dynamicFormsApi);
            dynamicBootstrap = data.bootstrap || dynamicBootstrap;
            dynamicForms = data.forms || [];
            dynamicSettingsLoaded = true;
            applyDynamicSettings(data.settings || {});
            populateDynamicSelects();
            renderDynamicFormsList();
            dynamicFormsLoaded = true;
        } catch (error) {
            dynamicFormsList.innerHTML = `<div class="empty-state"><span class="material-symbols-outlined">error</span><p>${escapeHtml(error.message || "Erro ao carregar.")}</p></div>`;
        }
    }

    async function loadDynamicFormDetail(id) {
        const data = await fetchJson(`${dynamicFormsApi}?id=${encodeURIComponent(id)}`);
        dynamicBootstrap = data.bootstrap || dynamicBootstrap;
        dynamicCurrent = data.data || null;
        populateDynamicSelects();
        const form = dynamicCurrent?.form || {};
        dynamicFormId.value = form.id || "";
        dynamicFormName.value = form.name || "";
        dynamicFormDescription.value = form.description || "";
        dynamicFormType.value = form.ticket_type_id || "";
        refreshDynamicMotiveOptions(form.ticket_motive_ids || form.ticket_motive_id || "");
        dynamicFormActive.value = Number(form.is_active) ? "1" : "0";
        if (dynamicFormShowSubject) dynamicFormShowSubject.value = Number(form.show_standard_subject ?? 1) ? "1" : "0";
        if (dynamicFormShowDescription) dynamicFormShowDescription.value = Number(form.show_standard_description ?? 1) ? "1" : "0";
        if (dynamicFormShowAttachment) dynamicFormShowAttachment.value = Number(form.show_standard_attachment ?? 1) ? "1" : "0";
        renderDynamicFormsList();
        renderDynamicFields(dynamicCurrent?.fields || []);
        hideDynamicFieldEditor();
        resetDynamicMigrationResult("Formulário selecionado. Clique em Simular para ver quantos chamados antigos podem ser convertidos para este modelo.");
    }

    function showDynamicFieldEditor(field = null) {
        if (!dynamicCurrent?.form?.id) {
            showToast("Salve ou selecione um formulário antes de criar campos.", "info");
            return;
        }
        const fields = dynamicCurrent?.fields || [];
        if (dynamicFieldEditor) dynamicFieldEditor.style.display = "block";
        dynamicFieldId.value = field?.id || "";
        dynamicFieldLabel.value = field?.label || "";
        dynamicFieldKey.value = field?.field_key || "";
        if (dynamicFieldKey) dynamicFieldKey.dataset.touched = field?.field_key ? "1" : "0";
        dynamicFieldType.value = field?.field_type || "text";
        dynamicFieldRequired.value = Number(field?.is_required || 0) ? "1" : "0";
        dynamicFieldOrder.value = field?.sort_order || (fields.length + 1);
        if (dynamicFieldWidth) dynamicFieldWidth.value = field?.layout_width || "half";
        dynamicFieldActive.value = Number(field?.is_active ?? 1) ? "1" : "0";
        dynamicFieldPlaceholder.value = field?.placeholder || "";
        dynamicFieldMask.value = field?.input_mask || "";
        dynamicFieldHelp.value = field?.help_text || "";
        populateDynamicConditionFields(fields);
        dynamicFieldShowIf.value = field?.show_if_field_id || "";
        dynamicFieldShowValue.value = field?.show_if_value || "";
        dynamicFieldOptions.value = field ? dynamicOptionsText(field) : "";
        updateDynamicFieldHelperState();
        dynamicFieldLabel.focus();
    }

    function hideDynamicFieldEditor() {
        if (dynamicFieldEditor) dynamicFieldEditor.style.display = "none";
    }

    btnNewDynamicForm?.addEventListener("click", resetDynamicFormEditor);
    btnReloadDynamicForms?.addEventListener("click", () => loadDynamicForms(true));
    dynamicFormType?.addEventListener("change", () => refreshDynamicMotiveOptions(""));
    btnGenerateStandardDynamicForms?.addEventListener("click", generateStandardDynamicForms);
    btnSimulateDynamicMigration?.addEventListener("click", () => runDynamicMigration("simulate"));
    btnRunDynamicMigration?.addEventListener("click", () => runDynamicMigration("execute"));

    dynamicFormsOpenTicketEnabled?.addEventListener("change", () => saveDynamicSettings(dynamicFormsOpenTicketEnabled));
    dynamicFormsMigrationEnabled?.addEventListener("change", () => saveDynamicSettings(dynamicFormsMigrationEnabled));

    dynamicFormsList?.addEventListener("click", async (event) => {
        const item = event.target.closest(".dynamic-form-list-item");
        if (!item) return;
        try {
            await loadDynamicFormDetail(item.dataset.id);
        } catch (error) {
            showToast(error.message || "Erro ao carregar formulário.", "error");
        }
    });

    dynamicFormEditor?.addEventListener("submit", async (event) => {
        event.preventDefault();
        try {
            const data = await dynamicPost({
                action: "save_form",
                id: dynamicFormId.value,
                name: dynamicFormName.value,
                description: dynamicFormDescription.value,
                ticket_type_id: dynamicFormType.value,
                ticket_motive_ids: selectedDynamicMotiveIds(),
                is_active: dynamicFormActive.value,
                show_standard_subject: dynamicFormShowSubject?.value || "1",
                show_standard_description: dynamicFormShowDescription?.value || "1",
                show_standard_attachment: dynamicFormShowAttachment?.value || "1"
            });
            showToast(data.message || "Formulário salvo.", "success");
            dynamicFormsLoaded = false;
            await loadDynamicForms(true);
            await loadDynamicFormDetail(data.id);
        } catch (error) {
            showToast(error.message || "Erro ao salvar formulário.", "error");
        }
    });

    btnDeleteDynamicForm?.addEventListener("click", async () => {
        if (!dynamicFormId?.value) return;
        const confirmed = await adminConfirm({
            icon: "delete",
            title: "Excluir formulário",
            message: "Excluir este formulário e todos os campos vinculados?",
            detail: "A exclusão remove a estrutura configurada para este formulário dinâmico.",
            confirmText: "Excluir"
        });
        if (!confirmed) return;
        try {
            const data = await dynamicPost({ action: "delete_form", id: dynamicFormId.value });
            showToast(data.message || "Formulário excluído.", "success");
            resetDynamicFormEditor();
            dynamicFormsLoaded = false;
            await loadDynamicForms(true);
        } catch (error) {
            showToast(error.message || "Erro ao excluir formulário.", "error");
        }
    });

    btnNewDynamicField?.addEventListener("click", () => showDynamicFieldEditor());
    btnCancelDynamicField?.addEventListener("click", hideDynamicFieldEditor);
    dynamicFieldLabel?.addEventListener("input", () => {
        if (!dynamicFieldKey || dynamicFieldKey.dataset.touched === "1") return;
        dynamicFieldKey.value = dynamicSlug(dynamicFieldLabel.value);
    });
    dynamicFieldKey?.addEventListener("input", () => {
        dynamicFieldKey.dataset.touched = "1";
        dynamicFieldKey.value = dynamicSlug(dynamicFieldKey.value);
    });
    dynamicFieldType?.addEventListener("change", updateDynamicFieldHelperState);
    dynamicFieldMaskPreset?.addEventListener("change", () => {
        if (dynamicFieldMaskPreset.value && dynamicFieldMask) {
            dynamicFieldMask.value = dynamicFieldMaskPreset.value;
        }
        updateDynamicFieldHelperState();
    });
    dynamicFieldMask?.addEventListener("input", updateDynamicFieldHelperState);

    dynamicFieldsList?.addEventListener("click", (event) => {
        const button = event.target.closest(".dynamic-edit-field");
        const moveButton = event.target.closest(".dynamic-move-field");
        if (moveButton) {
            if (!dynamicCurrent?.form?.id || moveButton.disabled) return;
            moveButton.disabled = true;
            dynamicPost({
                action: "move_field",
                id: moveButton.dataset.id,
                direction: moveButton.dataset.direction
            })
                .then((data) => {
                    showToast(data.message || "Ordem atualizada.", "success");
                    return loadDynamicFormDetail(dynamicCurrent.form.id);
                })
                .catch((error) => showToast(error.message || "Erro ao mover campo.", "error"))
                .finally(() => {
                    moveButton.disabled = false;
                });
            return;
        }

        if (!button) return;
        const field = (dynamicCurrent?.fields || []).find((item) => String(item.id) === String(button.dataset.id));
        if (field) showDynamicFieldEditor(field);
    });

    dynamicFieldEditor?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!dynamicCurrent?.form?.id) return;
        try {
            const data = await dynamicPost({
                action: "save_field",
                id: dynamicFieldId.value,
                form_id: dynamicCurrent.form.id,
                label: dynamicFieldLabel.value,
                field_key: dynamicFieldKey.value,
                field_type: dynamicFieldType.value,
                is_required: dynamicFieldRequired.value,
                sort_order: dynamicFieldOrder.value,
                layout_width: dynamicFieldWidth?.value || "half",
                is_active: dynamicFieldActive.value,
                placeholder: dynamicFieldPlaceholder.value,
                input_mask: dynamicFieldMask.value,
                help_text: dynamicFieldHelp.value,
                show_if_field_id: dynamicFieldShowIf.value,
                show_if_value: dynamicFieldShowValue.value,
                options_text: dynamicFieldOptions.value
            });
            showToast(data.message || "Campo salvo.", "success");
            await loadDynamicFormDetail(dynamicCurrent.form.id);
        } catch (error) {
            showToast(error.message || "Erro ao salvar campo.", "error");
        }
    });

    btnDeleteDynamicField?.addEventListener("click", async () => {
        if (!dynamicFieldId?.value || !dynamicCurrent?.form?.id) return;
        const confirmed = await adminConfirm({
            icon: "delete",
            title: "Excluir campo",
            message: "Excluir este campo do formulário?",
            detail: "A estrutura do formulário será atualizada após a confirmação.",
            confirmText: "Excluir"
        });
        if (!confirmed) return;
        try {
            const data = await dynamicPost({ action: "delete_field", id: dynamicFieldId.value });
            showToast(data.message || "Campo excluído.", "success");
            await loadDynamicFormDetail(dynamicCurrent.form.id);
        } catch (error) {
            showToast(error.message || "Erro ao excluir campo.", "error");
        }
    });



    window.AdminDynamicForms = { load: loadDynamicForms };
});
