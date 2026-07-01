document.addEventListener("DOMContentLoaded", function () {
  console.log("%c🟦 openticket.js carregado (SEM EMAIL)", "font-size:14px;font-weight:700;color:#1e88e5;");
  console.log("%c[openticket.js] userEmail: " + window.userEmail, "font-size:14px;font-weight:700;color:#1e88e5;");

  // Helper de validação: delega ao toast global (premissa: zero alert/confirm nativo)
  function _otAlert(msg) {
    if (window.showToast) window.showToast(msg, 'error');
    else console.error('[validation]', msg);
  }

  /* =========================
     SUBMENU FUNCIONAL
  ========================== */
  document.querySelectorAll(".submenu-toggle").forEach((btn) => {
    btn.addEventListener("click", (e) => {
      e.preventDefault();
      btn.parentElement.classList.toggle("open");
    });
  });

  /* =========================
     TOGGLE FIXAR MENU
  ========================== */
  const btnSidebar = document.getElementById("sidebar-toggle");
  const iconSidebar = document.getElementById("sidebar-toggle-icon");
  const sidebar = document.querySelector(".sidebar");

  function updateBtnPosition() {
    if (!btnSidebar || !sidebar) return;

    if (sidebar.classList.contains("fixa") || sidebar.matches(":hover")) {
      btnSidebar.classList.add("expanded");
    } else {
      btnSidebar.classList.remove("expanded");
    }
  }

  if (btnSidebar && sidebar && iconSidebar) {
    btnSidebar.addEventListener("click", function () {
      sidebar.classList.toggle("fixa");
      iconSidebar.textContent = sidebar.classList.contains("fixa") ? "close" : "chevron_right";
      updateBtnPosition();
    });

    sidebar.addEventListener("mouseenter", updateBtnPosition);
    sidebar.addEventListener("mouseleave", updateBtnPosition);
    updateBtnPosition();
  }

  /* =========================
     WIZARD - ELEMENTOS
  ========================== */
  const cards = document.querySelectorAll(".produto-card");
  const btnProximo = document.getElementById("btn-proximo");
  const btnVoltar = document.getElementById("btn-voltar");

  const etapa1 = document.getElementById("etapa-1");
  const etapa2 = document.getElementById("etapa-2");
  const etapa3 = document.getElementById("etapa-3");

  const textoEtapa1 = document.getElementById("texto-etapa1");
  const textoEtapa2 = document.getElementById("texto-etapa2");
  const textoEtapa3 = document.getElementById("texto-etapa3");

  const etapaLabel1 = document.getElementById("etapa1");
  const etapaLabel2 = document.getElementById("etapa2");
  const etapaLabel3 = document.getElementById("etapa3");

  if (!btnProximo || !btnVoltar || !etapa1 || !etapa2 || !etapa3) {
    console.error("❌ Elementos do wizard não encontrados. Verifique IDs no HTML.");
    return;
  }

  /* =========================
     ESTADO
  ========================== */
  let tipoSelecionado = null;
  let motivosCache = {};
  let etapaAtual = 1;
  let flowType = 'normal'; // 'normal' | 'novo_usuario'
  let dynamicFormContext = null;
  let dynamicFormLoadFailed = false;
  const dynamicFormsEnabled = window.DYNAMIC_FORMS_ENABLED === true;
  const dynamicFormSlot = document.getElementById("dynamicFormIntegrationSlot");
  let dynamicGridEventsBound = false;

  const etapa2b = document.getElementById("etapa-2b");
  const etapa3b = document.getElementById("etapa-3b");
  const etapa2Label = document.getElementById("etapa2-label");
  const etapa3Label = document.querySelector("#etapa3 .etapa-label");
  const step2Summary = document.getElementById("ticket-step2-summary");
  const step3Summary = document.getElementById("ticket-step3-summary");
  const standardSubjectRow = document.getElementById("standard-subject-row");
  const standardDescriptionRow = document.getElementById("standard-description-row");
  const standardAttachmentRow = document.getElementById("standard-attachment-row");

  function escapeHtml(value) {
    return String(value ?? "").replace(/[&<>"']/g, (char) => ({
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#039;"
    }[char]));
  }

  function resetDynamicFormIntegration() {
    dynamicFormContext = null;
    dynamicFormLoadFailed = false;
    setStandardDetailsVisible(true, true, true);
    if (!dynamicFormSlot) return;
    dynamicFormSlot.hidden = true;
    dynamicFormSlot.dataset.enabled = "0";
    dynamicFormSlot.innerHTML = `
      <div class="dynamic-form-integration-card">
        <span class="material-symbols-outlined">dynamic_form</span>
        <div>
          <strong>Formulário dinâmico preparado</strong>
          <p>Integração disponível para ativação futura, sem alterar a abertura atual.</p>
        </div>
      </div>
    `;
  }

  function setDynamicFormLoading(message) {
    dynamicFormContext = null;
    dynamicFormLoadFailed = false;
    if (!dynamicFormSlot) return;
    dynamicFormSlot.hidden = false;
    dynamicFormSlot.dataset.enabled = "0";
    dynamicFormSlot.innerHTML = `
      <div class="dynamic-form-integration-card is-loading">
        <span class="material-symbols-outlined">hourglass_top</span>
        <div>
          <strong>Carregando formulário específico</strong>
          <p>${escapeHtml(message || "Verificando campos vinculados ao tipo de solicitação selecionado.")}</p>
        </div>
      </div>
    `;
  }

  function setDynamicFormNotice(message, kind = "info") {
    dynamicFormContext = null;
    dynamicFormLoadFailed = kind === "error";
    if (!dynamicFormSlot) return;
    dynamicFormSlot.hidden = false;
    dynamicFormSlot.dataset.enabled = "0";
    dynamicFormSlot.innerHTML = `
      <div class="dynamic-form-integration-card is-${escapeHtml(kind)}">
        <span class="material-symbols-outlined">${kind === "error" ? "error" : "info"}</span>
        <div>
          <strong>Formulário específico</strong>
          <p>${escapeHtml(message)}</p>
        </div>
      </div>
    `;
  }

  function getSelectedMotiveId() {
    const motive = document.getElementById("motivo");
    const option = motive?.selectedOptions?.[0];
    const id = option?.dataset?.motiveId || "";
    return id && /^\d+$/.test(id) ? id : "";
  }

  function selectedOptionText(id) {
    const select = document.getElementById(id);
    const value = select?.value || "";
    if (!value) return "";
    const option = select?.selectedOptions?.[0];
    return option?.textContent?.trim() || value;
  }

  function labelQuem(value) {
    const normalized = String(value || "").toLowerCase();
    if (normalized === "eu") return "Para mim";
    if (normalized === "terceiros") return "Para terceiros";
    return value || "";
  }

  function labelUrgencia(value) {
    const normalized = String(value || "").toLowerCase();
    if (normalized === "baixa") return "Baixa";
    if (normalized === "media") return "Média";
    if (normalized === "alta") return "Alta";
    return value || "";
  }

  function updateStepSummaries() {
    const typeName = tipoSelecionado?.nome || "";
    if (step2Summary) {
      const value = step2Summary.querySelector("[data-summary-type]");
      if (value) value.textContent = typeName || "--";
      step2Summary.hidden = !typeName;
    }

    if (step3Summary) {
      const motivo = selectedOptionText("motivo");
      const quem = labelQuem(document.getElementById("quem")?.value || "");
      const urgencia = labelUrgencia(document.getElementById("urgencia")?.value || "");
      const parts = [
        typeName ? `Tipo: ${typeName}` : "",
        motivo ? `Motivo: ${motivo}` : "",
        quem ? `Quem: ${quem}` : "",
        urgencia ? `Urgência: ${urgencia}` : ""
      ].filter(Boolean);
      const value = step3Summary.querySelector("[data-summary-text]");
      if (value) value.textContent = parts.join(" · ") || "--";
      step3Summary.hidden = parts.length === 0;
    }
  }

  function dynamicFormUsesGrid(fields) {
    return (fields || []).some((field) => ["user_period_grid", "asset_network_grid"].includes(field.field_type));
  }

  function dynamicFormUsesMonthYear(fields) {
    return (fields || []).some((field) => field.field_type === "month_year");
  }

  function formWantsStandardSubject() {
    return Number(dynamicFormContext?.form?.show_standard_subject ?? 1) === 1;
  }

  function formWantsStandardDescription() {
    return Number(dynamicFormContext?.form?.show_standard_description ?? 1) === 1;
  }

  function formWantsStandardAttachment() {
    return Number(dynamicFormContext?.form?.show_standard_attachment ?? 1) === 1;
  }

  function setStandardDetailsVisible(subjectVisible, descriptionVisible = subjectVisible, attachmentVisible = true) {
    const assunto = document.getElementById("assunto");
    const descricao = document.getElementById("descricao");
    const anexo = document.getElementById("anexo");
    if (standardSubjectRow) standardSubjectRow.hidden = !subjectVisible;
    if (standardDescriptionRow) standardDescriptionRow.hidden = !descriptionVisible;
    if (standardAttachmentRow) standardAttachmentRow.hidden = !attachmentVisible;
    if (assunto) assunto.required = subjectVisible;
    if (descricao) descricao.required = descriptionVisible;
    if (!attachmentVisible && anexo) {
      anexo.value = "";
      const anexoName = document.getElementById("anexo-file-name");
      if (anexoName) anexoName.textContent = "Nenhum arquivo selecionado";
    }
  }

  function ensureStandardDetailsDefaults() {
    const assunto = document.getElementById("assunto");
    const descricao = document.getElementById("descricao");

    const motivo = selectedOptionText("motivo");
    const typeName = tipoSelecionado?.nome || "Solicitação";
    if (assunto && !assunto.value.trim()) {
      assunto.value = [typeName, motivo].filter(Boolean).join(" - ");
    }
    if (descricao && !descricao.value.trim()) {
      descricao.value = `Solicitação registrada por formulário dinâmico: ${dynamicFormContext?.form?.name || typeName}.`;
    }
  }

  function dynamicFieldInputName(field) {
    return `dynamic_field_${field.id}`;
  }

  function dynamicMaskValue(value, mask) {
    if (!mask || !mask.includes("0")) return value;
    const digits = String(value || "").replace(/\D/g, "");
    let index = 0;
    return mask.replace(/0/g, () => digits[index++] || "").replace(/[^\d]+$/g, "");
  }

  function dynamicAddDays(dateValue, daysValue) {
    if (!dateValue || !daysValue) return "";
    const date = new Date(`${dateValue}T00:00:00`);
    const days = Number(daysValue || 0);
    if (Number.isNaN(date.getTime()) || !Number.isFinite(days) || days <= 0) return "";
    date.setDate(date.getDate() + Math.max(days - 1, 0));
    return date.toISOString().slice(0, 10);
  }

  function dynamicNormalizeRegistro(value) {
    const normalized = String(value || "OUTRO").toUpperCase();
    return ["ATESTADO", "FERIAS", "LICENCA", "OUTRO"].includes(normalized) ? normalized : "OUTRO";
  }

  function dynamicDefaultRegistroFromMotive() {
    const motivo = normalizarTextoSenha(selectedOptionText("motivo"));
    if (motivo.includes("feria")) return "FERIAS";
    if (motivo.includes("atestado")) return "ATESTADO";
    if (motivo.includes("licenca")) return "LICENCA";
    return "OUTRO";
  }

  function dynamicGridRows(field) {
    if (!dynamicFormSlot) return [];
    const wrapper = dynamicFormSlot.querySelector(`[data-dynamic-field="${field.id}"]`);
    if (!wrapper) return [];
    return Array.from(wrapper.querySelectorAll(".dynamic-grid-row")).map((row) => ({
      usuario_id: Number(row.querySelector('[data-grid-input="usuario_id"]')?.value || 0),
      usuario_acesso: row.querySelector('[data-grid-input="usuario_acesso"]')?.value || "",
      usuario_nome: row.querySelector('[data-grid-input="usuario_nome"]')?.value || "",
      usuario_email: row.querySelector('[data-grid-input="usuario_email"]')?.value || "",
      usuario_matricula: row.querySelector('[data-grid-input="usuario_matricula"]')?.value || "",
      usuario_setor: row.querySelector('[data-grid-input="usuario_setor"]')?.value || "",
      tipo_registro: dynamicNormalizeRegistro(row.querySelector('[data-grid-input="tipo_registro"]')?.value || "OUTRO"),
      data_inicio: row.querySelector('[data-grid-input="data_inicio"]')?.value || "",
      quantidade_dias: Number(row.querySelector('[data-grid-input="quantidade_dias"]')?.value || 0),
      data_final: row.querySelector('[data-grid-input="data_final"]')?.value || "",
      observacao: row.querySelector('[data-grid-input="observacao"]')?.value || ""
    })).filter((row) => row.usuario_acesso || row.usuario_nome || row.data_inicio || row.quantidade_dias || row.data_final || row.observacao);
  }

  function dynamicAssetGridRows(field) {
    if (!dynamicFormSlot) return [];
    const wrapper = dynamicFormSlot.querySelector(`[data-dynamic-field="${field.id}"]`);
    if (!wrapper) return [];
    return Array.from(wrapper.querySelectorAll(".dynamic-asset-grid-row")).map((row) => ({
      usuario_id: Number(row.querySelector('[data-asset-input="usuario_id"]')?.value || 0),
      usuario_acesso: row.querySelector('[data-asset-input="usuario_acesso"]')?.value || "",
      usuario_nome: row.querySelector('[data-asset-input="usuario_nome"]')?.value || "",
      usuario_email: row.querySelector('[data-asset-input="usuario_email"]')?.value || "",
      patrimonio: row.querySelector('[data-asset-input="patrimonio"]')?.value || "",
      mac_address: row.querySelector('[data-asset-input="mac_address"]')?.value || "",
      estacao_origem: row.querySelector('[data-asset-input="estacao_origem"]')?.value || "",
      ponto_rede_origem: row.querySelector('[data-asset-input="ponto_rede_origem"]')?.value || "",
      estacao_destino: row.querySelector('[data-asset-input="estacao_destino"]')?.value || "",
      ponto_rede_destino: row.querySelector('[data-asset-input="ponto_rede_destino"]')?.value || "",
      telefone: row.querySelector('[data-asset-input="telefone"]')?.value || ""
    })).filter((row) => row.usuario_acesso || row.usuario_nome || row.patrimonio || row.mac_address || row.estacao_origem || row.estacao_destino || row.telefone);
  }

  function dynamicFieldValue(field) {
    const name = dynamicFieldInputName(field);
    if (field.field_type === "user_period_grid") {
      return dynamicGridRows(field);
    }
    if (field.field_type === "asset_network_grid") {
      return dynamicAssetGridRows(field);
    }
    if (field.field_type === "multiaccess") {
      return Array.from(dynamicFormSlot.querySelectorAll(`[name="${name}"]:checked`)).map((input) => input.value);
    }
    const input = dynamicFormSlot.querySelector(`[name="${name}"]`);
    if (!input) return "";
    if (field.field_type === "boolean") return input.checked ? "Sim" : "Não";
    return input.value || "";
  }

  function dynamicFieldIsVisible(field, fields) {
    if (!field.show_if_field_id) return true;
    const dependency = fields.find((item) => String(item.id) === String(field.show_if_field_id));
    if (!dependency) return true;
    const value = dynamicFieldValue(dependency);
    const normalizedValue = Array.isArray(value) ? value.join(", ") : String(value || "");
    return normalizedValue.trim() === String(field.show_if_value || "").trim();
  }

  function refreshDynamicConditions() {
    if (!dynamicFormContext?.fields || !dynamicFormSlot) return;
    const fields = dynamicFormContext.fields || [];
    fields.forEach((field) => {
      const wrapper = dynamicFormSlot.querySelector(`[data-dynamic-field="${field.id}"]`);
      if (!wrapper) return;
      const visible = dynamicFieldIsVisible(field, fields);
      wrapper.hidden = !visible;
      wrapper.querySelectorAll("input, select, textarea").forEach((input) => {
        input.disabled = !visible || input.dataset.unsupported === "1" || input.dataset.locked === "1";
      });
    });
  }

  function renderDynamicField(field) {
    const id = escapeHtml(field.id);
    const name = escapeHtml(dynamicFieldInputName(field));
    const label = escapeHtml(field.label || "Campo");
    const placeholder = escapeHtml(field.placeholder || "");
    const mask = field.field_type === "month_year" ? "" : escapeHtml(field.input_mask || "");
    const width = ["full", "half", "third"].includes(field.layout_width) ? field.layout_width : "half";
    const fieldClass = `dynamic-ticket-field dynamic-ticket-field-${width}`;
    const help = field.help_text ? `<small>${escapeHtml(field.help_text)}</small>` : "";
    const required = Number(field.is_required) ? `<span class="dynamic-required">*</span>` : "";
    const commonAttrs = `name="${name}" data-field-id="${id}" data-mask="${mask}" ${Number(field.is_required) ? "data-required=\"1\"" : ""}`;

    if (field.field_type === "textarea") {
      return `<label class="${fieldClass}" data-dynamic-field="${id}"><span>${label}${required}</span><textarea ${commonAttrs} placeholder="${placeholder}" rows="3"></textarea>${help}</label>`;
    }

    if (field.field_type === "select") {
      const options = (field.options || []).map((opt) => `<option value="${escapeHtml(opt.option_value)}">${escapeHtml(opt.option_label)}</option>`).join("");
      return `<label class="${fieldClass}" data-dynamic-field="${id}"><span>${label}${required}</span><select ${commonAttrs}><option value="">Selecione</option>${options}</select>${help}</label>`;
    }

    if (field.field_type === "multiaccess") {
      const options = (field.options || []).map((opt) => `
        <label class="dynamic-ticket-check">
          <input type="checkbox" ${commonAttrs} value="${escapeHtml(opt.option_value)}">
          <span>${escapeHtml(opt.option_label)}</span>
        </label>
      `).join("");
      return `<div class="${fieldClass}" data-dynamic-field="${id}"><span>${label}${required}</span><div class="dynamic-ticket-checks">${options || "<em>Nenhuma opção cadastrada.</em>"}</div>${help}</div>`;
    }

    if (field.field_type === "boolean") {
      return `<label class="${fieldClass} dynamic-ticket-toggle" data-dynamic-field="${id}"><span>${label}${required}</span><label class="dynamic-ticket-check"><input type="checkbox" ${commonAttrs} value="Sim"><span>Sim</span></label>${help}</label>`;
    }

    if (field.field_type === "file") {
      return `<div class="${fieldClass} is-disabled" data-dynamic-field="${id}"><span>${label}${required}</span><p>Anexo em formulário dinâmico será tratado em uma próxima etapa. Use o anexo padrão do chamado.</p>${help}</div>`;
    }

    if (field.field_type === "user_period_grid") {
      return `
        <div class="dynamic-ticket-field dynamic-ticket-field-full dynamic-user-period-grid" data-dynamic-field="${id}" data-grid-field-id="${id}">
          <div class="dynamic-grid-head">
            <div>
              <span>${label}${required}</span>
              ${help || "<small>Adicione usuários da tabela de usuários e informe o período para leitura posterior pelo n8n.</small>"}
            </div>
            <button type="button" class="dynamic-grid-add-row" data-grid-add="${id}">
              <span class="material-symbols-outlined">add</span>
              Adicionar usuário
            </button>
          </div>
          <div class="dynamic-grid-table" role="table" aria-label="${label}">
            <div class="dynamic-grid-header" role="row">
              <span>Nome</span>
              <span>Usuário de acesso</span>
              <span>Início</span>
              <span>Dias</span>
              <span>Final</span>
              <span></span>
            </div>
            <div class="dynamic-grid-rows" data-grid-rows="${id}"></div>
          </div>
        </div>
      `;
    }

    if (field.field_type === "asset_network_grid") {
      return `
        <div class="dynamic-ticket-field dynamic-ticket-field-full dynamic-asset-network-grid" data-dynamic-field="${id}" data-asset-field-id="${id}">
          <div class="dynamic-grid-head">
            <div>
              <span>${label}${required}</span>
              ${help || "<small>Adicione usuários, patrimônio do equipamento, origem, destino e telefone para leitura posterior pelo n8n.</small>"}
            </div>
            <button type="button" class="dynamic-grid-add-row" data-asset-grid-add="${id}">
              <span class="material-symbols-outlined">add</span>
              Adicionar linha
            </button>
          </div>
          <div class="dynamic-grid-table dynamic-asset-grid-table" role="table" aria-label="${label}">
            <div class="dynamic-grid-header dynamic-asset-grid-header" role="row">
              <span>Nome</span>
              <span>Acesso</span>
              <span>Patrimônio</span>
              <span>MAC</span>
              <span>Origem</span>
              <span>Ponto origem</span>
              <span>Destino</span>
              <span>Ponto destino</span>
              <span>Telefone</span>
              <span></span>
            </div>
            <div class="dynamic-grid-rows" data-asset-grid-rows="${id}"></div>
          </div>
        </div>
      `;
    }

    if (field.field_type === "month_year") {
      const curYear = new Date().getFullYear();
      const years = [];
      for (let y = curYear - 1; y <= curYear + 3; y++) years.push(y);
      const months = [
        ["01","Janeiro"],["02","Fevereiro"],["03","Março"],["04","Abril"],
        ["05","Maio"],["06","Junho"],["07","Julho"],["08","Agosto"],
        ["09","Setembro"],["10","Outubro"],["11","Novembro"],["12","Dezembro"]
      ];
      const mOpts = months.map(([v, l]) => `<option value="${v}">${l}</option>`).join("");
      const yOpts = years.map(y => `<option value="${y}">${y}</option>`).join("");
      const reqAttr = Number(field.is_required) ? ' data-required="1"' : "";
      return `<div class="${fieldClass} dynamic-ticket-field-month-year" data-dynamic-field="${id}">
        <span>${label}${required}</span>
        <div class="dynamic-my-wrap">
          <select class="dynamic-my-month" data-my-field="${id}">
            <option value="">Mês</option>${mOpts}
          </select>
          <select class="dynamic-my-year" data-my-field="${id}">
            <option value="">Ano</option>${yOpts}
          </select>
        </div>
        <input type="hidden" name="${name}" data-field-id="${id}"${reqAttr}>
        ${help}
      </div>`;
    }

    if (field.field_type === "emails_cc") {
      return `
        <div class="dynamic-ticket-field dynamic-ticket-field-full dynamic-emails-cc-field" data-dynamic-field="${id}">
          <span>${label || "E-mails extras para receber cópia (opcional):"}</span>
          <div class="emails-cc-container">
            <input type="hidden" id="emails-cc-hidden" name="emails_cc" value="">
            <button type="button" class="emails-cc-add-btn" id="emails-cc-add-btn">
              <span class="material-symbols-outlined">add</span>
              Adicionar e-mail para cópia
            </button>
            <div class="emails-cc-input-box" id="emails-cc-input-box" style="display:none;">
              <input type="email" id="emails-cc-input" placeholder="Digite o e-mail e pressione Enter">
              <button type="button" id="emails-cc-cancel" class="emails-cc-cancel">
                <span class="material-symbols-outlined">close</span>
              </button>
            </div>
            <div class="emails-cc-list" id="emails-cc-list"></div>
            <small class="emails-cc-help">Esses endereços receberão uma cópia do e-mail de confirmação quando o chamado for criado.</small>
          </div>
        </div>`;
    }

    const inputType = field.field_type === "email" ? "email" : field.field_type === "phone" ? "tel" : field.field_type === "number" ? "number" : field.field_type === "date" ? "date" : "text";
    return `<label class="${fieldClass}" data-dynamic-field="${id}"><span>${label}${required}</span><input type="${inputType}" ${commonAttrs} placeholder="${placeholder}">${help}</label>`;
  }

  function dynamicGridRowTemplate(fieldId) {
    return `
      <div class="dynamic-grid-row" role="row">
        <div class="dynamic-grid-user-cell">
          <input type="search" autocomplete="off" placeholder="Buscar por nome" data-grid-user-search>
          <div class="dynamic-grid-user-results" hidden></div>
          <input type="hidden" data-grid-input="usuario_id">
          <input type="hidden" data-grid-input="usuario_acesso">
          <input type="hidden" data-grid-input="usuario_nome">
          <input type="hidden" data-grid-input="usuario_email">
          <input type="hidden" data-grid-input="usuario_matricula">
          <input type="hidden" data-grid-input="usuario_setor">
          <input type="hidden" data-grid-input="tipo_registro" value="${dynamicDefaultRegistroFromMotive()}">
          <input type="hidden" data-grid-input="observacao" value="">
        </div>
        <input type="text" readonly disabled data-locked="1" data-grid-display="usuario_acesso" placeholder="Usuário de acesso">
        <input type="date" data-grid-input="data_inicio">
        <input type="number" min="1" max="366" step="1" data-grid-input="quantidade_dias" placeholder="0">
        <input type="date" readonly data-grid-input="data_final">
        <button type="button" class="dynamic-grid-remove-row" title="Remover linha" aria-label="Remover linha">
          <span class="material-symbols-outlined">close</span>
        </button>
      </div>
    `;
  }

  function dynamicAssetGridRowTemplate() {
    return `
      <div class="dynamic-grid-row dynamic-asset-grid-row" role="row">
        <div class="dynamic-grid-user-cell">
          <input type="search" autocomplete="off" placeholder="Buscar nome" data-asset-user-search>
          <div class="dynamic-grid-user-results" hidden></div>
          <input type="hidden" data-asset-input="usuario_id">
          <input type="hidden" data-asset-input="usuario_acesso">
          <input type="hidden" data-asset-input="usuario_nome">
          <input type="hidden" data-asset-input="usuario_email">
        </div>
        <input type="text" readonly disabled data-locked="1" data-asset-display="usuario_acesso" placeholder="Acesso">
        <div class="dynamic-grid-user-cell">
          <input type="search" autocomplete="off" placeholder="Patrimônio" data-asset-search data-asset-input="patrimonio">
          <div class="dynamic-grid-user-results" hidden></div>
        </div>
        <input type="text" readonly data-asset-input="mac_address" placeholder="MAC">
        <div class="dynamic-grid-user-cell">
          <input type="text" autocomplete="off" placeholder="G140000" maxlength="7" data-station-search="origem" data-asset-input="estacao_origem">
          <div class="dynamic-grid-user-results" hidden></div>
        </div>
        <input type="text" readonly data-asset-input="ponto_rede_origem" placeholder="Ponto">
        <div class="dynamic-grid-user-cell">
          <input type="text" autocomplete="off" placeholder="G140000" maxlength="7" data-station-search="destino" data-asset-input="estacao_destino">
          <div class="dynamic-grid-user-results" hidden></div>
        </div>
        <input type="text" readonly data-asset-input="ponto_rede_destino" placeholder="Ponto">
        <input type="tel" data-asset-input="telefone" placeholder="Telefone">
        <button type="button" class="dynamic-grid-remove-row" title="Remover linha" aria-label="Remover linha">
          <span class="material-symbols-outlined">close</span>
        </button>
      </div>
    `;
  }

  function dynamicGridUpdateFinal(row) {
    const start = row.querySelector('[data-grid-input="data_inicio"]')?.value || "";
    const days = row.querySelector('[data-grid-input="quantidade_dias"]')?.value || "";
    const finalInput = row.querySelector('[data-grid-input="data_final"]');
    if (finalInput) finalInput.value = dynamicAddDays(start, days);
  }

  function dynamicGridAddRow(fieldId) {
    const rows = dynamicFormSlot?.querySelector(`[data-grid-rows="${fieldId}"]`);
    if (!rows) return;
    rows.insertAdjacentHTML("beforeend", dynamicGridRowTemplate(fieldId));
    const row = rows.lastElementChild;
    row?.querySelector("[data-grid-user-search]")?.focus();
  }

  function dynamicAssetGridAddRow(fieldId) {
    const rows = dynamicFormSlot?.querySelector(`[data-asset-grid-rows="${fieldId}"]`);
    if (!rows) return;
    rows.insertAdjacentHTML("beforeend", dynamicAssetGridRowTemplate(fieldId));
    rows.lastElementChild?.querySelector("[data-asset-user-search]")?.focus();
  }

  async function dynamicSearchUsers(query) {
    const response = await fetch(`includes/api/formularios/dynamic_form_users.php?q=${encodeURIComponent(query)}`, {
      credentials: "same-origin",
      cache: "no-store"
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || !payload?.success) {
      throw new Error(payload?.message || "Erro ao buscar usuários.");
    }
    return Array.isArray(payload.items) ? payload.items : [];
  }

  async function dynamicSearchAssetGrid(action, query) {
    const response = await fetch(`includes/api/formularios/dynamic_form_asset_grid_lookup.php?action=${encodeURIComponent(action)}&q=${encodeURIComponent(query)}`, {
      credentials: "same-origin",
      cache: "no-store"
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || !payload?.success) {
      throw new Error(payload?.message || "Erro ao consultar dados.");
    }
    return payload;
  }

  function dynamicNormalizeStationClient(value) {
    const cleaned = String(value || "").trim().toUpperCase().replace(/[^A-Z0-9]/g, "");
    if (/^14\d{4}$/.test(cleaned)) return `G${cleaned}`;
    if (/^\d{1,4}$/.test(cleaned)) return `G14${cleaned.padStart(4, "0")}`;
    return cleaned;
  }

  function dynamicFillGridUser(row, user) {
    row.querySelector('[data-grid-input="usuario_id"]').value = user.id || "";
    row.querySelector('[data-grid-input="usuario_acesso"]').value = user.usuario || "";
    row.querySelector('[data-grid-input="usuario_nome"]').value = user.nome || "";
    row.querySelector('[data-grid-input="usuario_email"]').value = user.email || "";
    row.querySelector('[data-grid-input="usuario_matricula"]').value = user.matricula || "";
    row.querySelector('[data-grid-input="usuario_setor"]').value = user.setor || "";
    row.querySelector('[data-grid-user-search]').value = user.nome || "";
    row.querySelector('[data-grid-display="usuario_acesso"]').value = user.usuario || "";
  }

  function dynamicFillAssetGridUser(row, user) {
    row.querySelector('[data-asset-input="usuario_id"]').value = user.id || "";
    row.querySelector('[data-asset-input="usuario_acesso"]').value = user.usuario_acesso || user.usuario || "";
    row.querySelector('[data-asset-input="usuario_nome"]').value = user.nome || "";
    row.querySelector('[data-asset-input="usuario_email"]').value = user.email || "";
    row.querySelector("[data-asset-user-search]").value = user.nome || "";
    row.querySelector('[data-asset-display="usuario_acesso"]').value = user.usuario_acesso || user.usuario || "";
  }

  function dynamicFillAsset(row, asset) {
    row.querySelector('[data-asset-input="patrimonio"]').value = asset.patrimonio || "";
    row.querySelector('[data-asset-input="mac_address"]').value = asset.mac_address || "";
  }

  function dynamicFillStation(row, kind, station) {
    const suffix = kind === "destino" ? "destino" : "origem";
    row.querySelector(`[data-asset-input="estacao_${suffix}"]`).value = station.estacao || "";
    row.querySelector(`[data-asset-input="ponto_rede_${suffix}"]`).value = station.ponto_rede || "";
  }

  function setupDynamicGridEvents(fields) {
    if (!dynamicFormSlot) return;
    fields
      .filter((field) => field.field_type === "user_period_grid")
      .forEach((field) => dynamicGridAddRow(field.id));
    fields
      .filter((field) => field.field_type === "asset_network_grid")
      .forEach((field) => dynamicAssetGridAddRow(field.id));

    if (dynamicGridEventsBound) return;
    dynamicGridEventsBound = true;

    let searchTimer = null;
    dynamicFormSlot.addEventListener("click", (event) => {
      const add = event.target.closest("[data-grid-add]");
      if (add) {
        event.preventDefault();
        dynamicGridAddRow(add.dataset.gridAdd);
        return;
      }

      const addAsset = event.target.closest("[data-asset-grid-add]");
      if (addAsset) {
        event.preventDefault();
        dynamicAssetGridAddRow(addAsset.dataset.assetGridAdd);
        return;
      }

      const remove = event.target.closest(".dynamic-grid-remove-row");
      if (remove) {
        event.preventDefault();
        remove.closest(".dynamic-grid-row")?.remove();
        return;
      }

      const option = event.target.closest("[data-grid-user-option]");
      if (option) {
        event.preventDefault();
        const row = option.closest(".dynamic-grid-row");
        const data = JSON.parse(option.dataset.user || "{}");
        dynamicFillGridUser(row, data);
        const results = option.closest(".dynamic-grid-user-results");
        if (results) results.hidden = true;
        row?.classList.remove("is-searching");
      }

      const assetOption = event.target.closest("[data-asset-grid-option]");
      if (assetOption) {
        event.preventDefault();
        const row = assetOption.closest(".dynamic-asset-grid-row");
        const data = JSON.parse(assetOption.dataset.item || "{}");
        const optionType = assetOption.dataset.optionType || "";
        if (optionType === "user") {
          dynamicFillAssetGridUser(row, data);
        } else if (optionType === "asset") {
          dynamicFillAsset(row, data);
        } else if (optionType === "station") {
          dynamicFillStation(row, assetOption.dataset.stationKind || "origem", data);
        }
        const results = assetOption.closest(".dynamic-grid-user-results");
        if (results) results.hidden = true;
        row?.classList.remove("is-searching");
      }
    });

    dynamicFormSlot.addEventListener("input", (event) => {
      const row = event.target.closest(".dynamic-grid-row");
      if (!row) return;

      if (event.target.matches('[data-grid-input="data_inicio"], [data-grid-input="quantidade_dias"]')) {
        dynamicGridUpdateFinal(row);
        return;
      }

      if (event.target.matches("[data-grid-user-search]")) {
        const input = event.target;
        const results = row.querySelector(".dynamic-grid-user-results");
        row.querySelector('[data-grid-input="usuario_id"]').value = "";
        row.querySelector('[data-grid-input="usuario_acesso"]').value = "";
        row.querySelector('[data-grid-input="usuario_nome"]').value = "";
        row.querySelector('[data-grid-display="usuario_acesso"]').value = "";
        row.classList.remove("is-searching");
        clearTimeout(searchTimer);
        const query = input.value.trim();
        if (query.length < 2) {
          results.hidden = true;
          results.innerHTML = "";
          return;
        }
        searchTimer = setTimeout(async () => {
          try {
            const users = await dynamicSearchUsers(query);
            results.innerHTML = users.length ? users.map((user) => `
              <button type="button" data-grid-user-option data-user="${escapeHtml(JSON.stringify(user))}">
                <strong>${escapeHtml(user.nome || "")}</strong>
                <span>${escapeHtml(user.usuario || "")}${user.email ? " · " + escapeHtml(user.email) : ""}${user.setor ? " · " + escapeHtml(user.setor) : ""}</span>
              </button>
            `).join("") : '<em>Nenhum usuário encontrado.</em>';
            results.hidden = false;
            row.classList.add("is-searching");
          } catch (error) {
            results.innerHTML = `<em>${escapeHtml(error.message || "Erro ao buscar.")}</em>`;
            results.hidden = false;
            row.classList.add("is-searching");
          }
        }, 260);
      }

      if (event.target.matches("[data-asset-user-search]")) {
        const input = event.target;
        const results = row.querySelector(".dynamic-grid-user-results");
        row.querySelector('[data-asset-input="usuario_id"]').value = "";
        row.querySelector('[data-asset-input="usuario_acesso"]').value = "";
        row.querySelector('[data-asset-input="usuario_nome"]').value = "";
        row.querySelector('[data-asset-display="usuario_acesso"]').value = "";
        row.classList.remove("is-searching");
        clearTimeout(searchTimer);
        const query = input.value.trim();
        if (query.length < 2) {
          results.hidden = true;
          results.innerHTML = "";
          return;
        }
        searchTimer = setTimeout(async () => {
          try {
            const payload = await dynamicSearchAssetGrid("user", query);
            const users = Array.isArray(payload.items) ? payload.items : [];
            results.innerHTML = users.length ? users.map((user) => `
              <button type="button" data-asset-grid-option data-option-type="user" data-item="${escapeHtml(JSON.stringify(user))}">
                <strong>${escapeHtml(user.nome || "")}</strong>
                <span>${escapeHtml(user.usuario_acesso || "")}${user.email ? " · " + escapeHtml(user.email) : ""}${user.setor ? " · " + escapeHtml(user.setor) : ""}</span>
              </button>
            `).join("") : '<em>Nenhum usuário encontrado.</em>';
            results.hidden = false;
            row.classList.add("is-searching");
          } catch (error) {
            results.innerHTML = `<em>${escapeHtml(error.message || "Erro ao buscar.")}</em>`;
            results.hidden = false;
            row.classList.add("is-searching");
          }
        }, 260);
      }

      if (event.target.matches("[data-asset-search]")) {
        const input = event.target;
        const results = input.parentElement.querySelector(".dynamic-grid-user-results");
        row.querySelector('[data-asset-input="mac_address"]').value = "";
        clearTimeout(searchTimer);
        const query = input.value.trim();
        if (query.length < 2) {
          results.hidden = true;
          results.innerHTML = "";
          return;
        }
        searchTimer = setTimeout(async () => {
          try {
            const payload = await dynamicSearchAssetGrid("asset", query);
            const assets = Array.isArray(payload.items) ? payload.items : [];
            const exact = assets.find((asset) => String(asset.patrimonio || "").toLowerCase() === query.toLowerCase());
            if (assets.length === 1 || exact) {
              dynamicFillAsset(row, exact || assets[0]);
              results.hidden = true;
              row.classList.remove("is-searching");
              return;
            }
            results.innerHTML = assets.length ? assets.map((asset) => `
              <button type="button" data-asset-grid-option data-option-type="asset" data-item="${escapeHtml(JSON.stringify(asset))}">
                <strong>${escapeHtml(asset.patrimonio || "")}</strong>
                <span>${escapeHtml(asset.mac_address || "")}${asset.descricao ? " · " + escapeHtml(asset.descricao) : ""}</span>
              </button>
            `).join("") : '<em>Nenhum patrimônio encontrado.</em>';
            results.hidden = false;
            row.classList.add("is-searching");
          } catch (error) {
            results.innerHTML = `<em>${escapeHtml(error.message || "Erro ao buscar.")}</em>`;
            results.hidden = false;
          }
        }, 260);
      }

      if (event.target.matches("[data-station-search]")) {
        const input = event.target;
        const stationKind = input.dataset.stationSearch || "origem";
        const targetPoint = row.querySelector(`[data-asset-input="ponto_rede_${stationKind}"]`);
        const results = input.parentElement.querySelector(".dynamic-grid-user-results");
        if (targetPoint) targetPoint.value = "";
        clearTimeout(searchTimer);
        const query = dynamicNormalizeStationClient(input.value);
        if (query && query !== input.value.trim().toUpperCase()) {
          input.value = query;
        }
        if (query.length < 1) {
          results.hidden = true;
          results.innerHTML = "";
          return;
        }
        searchTimer = setTimeout(async () => {
          try {
            const payload = await dynamicSearchAssetGrid("station", query);
            const stations = Array.isArray(payload.items) ? payload.items : [];
            if (payload.normalized_station && !input.value.toUpperCase().startsWith("G14")) {
              input.value = payload.normalized_station;
            }
            if (stations.length === 1 && stations[0].match_exato) {
              dynamicFillStation(row, stationKind, stations[0]);
              results.hidden = true;
              row.classList.remove("is-searching");
              return;
            }
            results.innerHTML = stations.length ? stations.map((station) => `
              <button type="button" data-asset-grid-option data-option-type="station" data-station-kind="${escapeHtml(stationKind)}" data-item="${escapeHtml(JSON.stringify(station))}">
                <strong>${escapeHtml(station.estacao || "")}</strong>
                <span>${escapeHtml(station.ponto_rede || "")}${station.descricao ? " · " + escapeHtml(station.descricao) : ""}</span>
              </button>
            `).join("") : '<em>Nenhum ponto encontrado para esta estação.</em>';
            results.hidden = false;
            row.classList.add("is-searching");
          } catch (error) {
            results.innerHTML = `<em>${escapeHtml(error.message || "Erro ao buscar.")}</em>`;
            results.hidden = false;
            row.classList.add("is-searching");
          }
        }, 260);
      }
    });

    dynamicFormSlot.addEventListener("focusout", (event) => {
      const row = event.target.closest(".dynamic-grid-row");
      if (!row) return;
      setTimeout(() => {
        if (row.contains(document.activeElement)) return;
        const results = row.querySelector(".dynamic-grid-user-results");
        if (results) results.hidden = true;
        row.classList.remove("is-searching");
      }, 180);
    });
  }

  function renderDynamicFormPreview(payload) {
    if (!dynamicFormsEnabled || !dynamicFormSlot || !payload?.form) {
      resetDynamicFormIntegration();
      return;
    }

    dynamicFormContext = payload;
    dynamicFormLoadFailed = false;
    dynamicFormSlot.hidden = false;
    dynamicFormSlot.dataset.enabled = "1";
    const fields = payload.fields || [];

    if (payload.html) {
      dynamicFormSlot.innerHTML = payload.html;
    } else {
      const fieldContainerClasses = [
        "dynamic-ticket-fields",
        dynamicFormUsesGrid(fields) ? "has-dynamic-grid" : "",
        fields.some((field) => field.field_type === "asset_network_grid") ? "has-asset-network-grid" : ""
      ].filter(Boolean).join(" ");

      dynamicFormSlot.innerHTML = `
        <div class="dynamic-form-integration-card">
          <span class="material-symbols-outlined">dynamic_form</span>
          <div>
            <strong>${escapeHtml(payload.form.name || "Formulário dinâmico")}</strong>
            <p>Preencha os campos específicos desta solicitação.</p>
          </div>
        </div>
        <div class="${fieldContainerClasses}">
          ${fields.length ? fields.map(renderDynamicField).join("") : '<p class="dynamic-ticket-empty">Este formulário ainda não possui campos ativos.</p>'}
        </div>
      `;
    }

    dynamicFormSlot.querySelectorAll("[data-mask]").forEach((input) => {
      input.addEventListener("input", () => {
        input.value = dynamicMaskValue(input.value, input.dataset.mask || "");
        refreshDynamicConditions();
      });
      input.addEventListener("change", refreshDynamicConditions);
    });
    setupDynamicGridEvents(fields);

    // Sincroniza selects de mês/ano no input hidden
    dynamicFormSlot.querySelectorAll("[data-my-field]").forEach((sel) => {
      sel.addEventListener("change", () => {
        const fieldId = sel.dataset.myField;
        const wrapper = dynamicFormSlot.querySelector(`[data-dynamic-field="${fieldId}"]`);
        if (!wrapper) return;
        const month = wrapper.querySelector(".dynamic-my-month")?.value || "";
        const year  = wrapper.querySelector(".dynamic-my-year")?.value  || "";
        const hidden = wrapper.querySelector('input[type="hidden"]');
        if (hidden) hidden.value = (month && year) ? `${month}/${year}` : "";
        refreshDynamicConditions();
      });
    });

    refreshDynamicConditions();
    setStandardDetailsVisible(formWantsStandardSubject(), formWantsStandardDescription(), formWantsStandardAttachment());
    if (fields.some(function(f) { return f.field_type === "emails_cc"; })) initEmailsCC();
    validarEtapa3();
  }

  function prepareDynamicFormAnswers() {
    const formIdInput = document.getElementById("dynamic_form_id");
    const answersInput = document.getElementById("dynamic_form_answers");
    if (formIdInput) formIdInput.value = "";
    if (answersInput) answersInput.value = "[]";

    if (!dynamicFormsEnabled || !dynamicFormContext?.form?.id || !dynamicFormSlot || dynamicFormSlot.hidden) {
      if (dynamicFormLoadFailed) {
        _otAlert("O formulário específico desta solicitação não foi carregado. Volte uma etapa e avance novamente antes de enviar.");
        dynamicFormSlot?.scrollIntoView({ behavior: "smooth", block: "center" });
        return false;
      }
      return true;
    }

    if (!formWantsStandardSubject() || !formWantsStandardDescription()) {
      ensureStandardDetailsDefaults();
    }

    const fields = dynamicFormContext.fields || [];
    const answers = [];
    for (const field of fields) {
      const wrapper = dynamicFormSlot.querySelector(`[data-dynamic-field="${field.id}"]`);
      if (!wrapper || wrapper.hidden) continue;
      if (field.field_type === "emails_cc") continue;
      if (field.field_type === "file" && Number(field.is_required)) {
        _otAlert(`O campo de anexo dinâmico "${field.label}" ainda não está disponível. Remova a obrigatoriedade ou use o anexo padrão do chamado.`);
        return false;
      }
      if (field.field_type === "file") continue;
      if (field.field_type === "user_period_grid") {
        const rows = dynamicGridRows(field);
        const invalid = rows.find((row) => !row.usuario_acesso || !row.data_inicio || !row.quantidade_dias || row.quantidade_dias <= 0 || !row.data_final);
        if (isFeriasTxtUploadSelected() && rows.length === 0) {
          continue;
        }
        if (Number(field.is_required) && !rows.length) {
          _otAlert(isFeriasMotive()
            ? `Informe ao menos um usuário na grid ou anexe o TXT de férias: ${field.label}`
            : `Informe ao menos um usuário na grid: ${field.label}`);
          wrapper.scrollIntoView({ behavior: "smooth", block: "center" });
          return false;
        }
        if (invalid) {
          _otAlert(`Complete usuário, data inicial e quantidade de dias na grid: ${field.label}. A data final será calculada automaticamente.`);
          wrapper.scrollIntoView({ behavior: "smooth", block: "center" });
          return false;
        }
        if (!rows.length) continue;
        answers.push({
          field_id: Number(field.id),
          field_key: field.field_key || "",
          label: field.label || "",
          value: rows,
          rows
        });
        continue;
      }
      if (field.field_type === "asset_network_grid") {
        const rows = dynamicAssetGridRows(field);
        const invalid = rows.find((row) => !row.usuario_acesso || !row.patrimonio || !row.mac_address || !row.estacao_origem || !row.estacao_destino);
        if (Number(field.is_required) && !rows.length) {
          _otAlert(`Informe ao menos uma linha na grid: ${field.label}`);
          wrapper.scrollIntoView({ behavior: "smooth", block: "center" });
          return false;
        }
        if (invalid) {
          _otAlert(`Complete usuário, patrimônio, MAC, origem e destino na grid: ${field.label}.`);
          wrapper.scrollIntoView({ behavior: "smooth", block: "center" });
          return false;
        }
        if (!rows.length) continue;
        answers.push({
          field_id: Number(field.id),
          field_key: field.field_key || "",
          label: field.label || "",
          value: rows,
          rows
        });
        continue;
      }
      const value = dynamicFieldValue(field);
      const empty = Array.isArray(value) ? value.length === 0 : String(value || "").trim() === "";
      if (Number(field.is_required) && empty) {
        _otAlert(`Preencha o campo obrigatório: ${field.label}`);
        wrapper.scrollIntoView({ behavior: "smooth", block: "center" });
        return false;
      }
      answers.push({
        field_id: Number(field.id),
        field_key: field.field_key || "",
        label: field.label || "",
        value
      });
    }

    if (isFeriasMotive() && dynamicFormUsesMonthYear(fields) && !isFeriasTxtUploadSelected()) {
      _otAlert("Para solicitação de férias com competência Mês/Ano, anexe o arquivo TXT de férias do DATASUL.");
      anexoDropzone?.scrollIntoView({ behavior: "smooth", block: "center" });
      return false;
    }

    if (formIdInput) formIdInput.value = String(dynamicFormContext.form.id);
    if (answersInput) answersInput.value = JSON.stringify(answers);
    return true;
  }

  // Mensagens predefinidas de ABERTURA: chips que ajudam o usuário a preencher
  // a Descrição. Globais (sem tipo) + as do tipo selecionado. Clicar insere/anexa.
  async function loadAberturaChips(tipoId) {
    const box = document.getElementById("aberturaChips");
    if (!box) return;
    box.style.display = "none";
    box.innerHTML = "";
    try {
      const url = "includes/api/chamados/v2_templates.php?action=abertura&tipo_id=" + encodeURIComponent(tipoId || "");
      const r = await fetch(url, { credentials: "same-origin", cache: "no-store" });
      const j = await r.json();
      if (!j || !j.success || !Array.isArray(j.data) || !j.data.length) return;
      const desc = document.getElementById("descricao");
      j.data.forEach(function (t) {
        const chip = document.createElement("button");
        chip.type = "button";
        chip.className = "abertura-chip";
        chip.textContent = t.titulo;
        chip.title = t.conteudo;
        chip.style.cssText = "border:1px solid var(--custom-primary-border,#cbd5e1);background:var(--custom-primary-soft,#eef4fb);color:var(--custom-primary,#2f6b9e);border-radius:16px;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer;";
        chip.addEventListener("click", function () {
          if (!desc) return;
          const cur = (desc.value || "").trim();
          desc.value = cur ? (cur + "\n" + t.conteudo) : t.conteudo;
          desc.focus();
        });
        box.appendChild(chip);
      });
      box.style.display = "flex";
    } catch (e) { /* silencioso — chips são auxiliares */ }
  }

  async function maybeLoadDynamicFormIntegration() {
    resetDynamicFormIntegration();
    if (!dynamicFormsEnabled || !tipoSelecionado?.id) return;
    setDynamicFormLoading();

    const params = new URLSearchParams({ ticket_type_id: String(tipoSelecionado.id) });
    const motiveId = getSelectedMotiveId();
    if (motiveId) params.set("ticket_motive_id", motiveId);

    try {
      const response = await fetch(`includes/api/formularios/render_step3_html.php?${params.toString()}`, {
        credentials: "same-origin",
        cache: "no-store"
      });
      const payload = await response.json();
      if (!payload?.success) throw new Error(payload?.message || "Erro ao carregar formulário dinâmico.");
      if (!payload?.form) {
        resetDynamicFormIntegration();
        return;
      }
      renderDynamicFormPreview(payload);
    } catch (err) {
      console.warn("Integração de formulário dinâmico indisponível:", err);
      setDynamicFormNotice("Não foi possível carregar os campos específicos desta solicitação. Tente voltar e avançar novamente ou acione o suporte.", "error");
    }
  }

  /* =========================
     MOTIVOS (AJAX)
  ========================== */
  async function carregarMotivos(tipoId) {
    if (motivosCache[tipoId]) return motivosCache[tipoId];

    try {
      const response = await fetch(`get_motivos.php?tipo_id=${encodeURIComponent(tipoId)}`, {
        cache: "no-store"
      });

      const data = await response.json();
      motivosCache[tipoId] = Array.isArray(data) ? data : [];
      return motivosCache[tipoId];
    } catch (err) {
      console.error("Erro ao carregar motivos:", err);
      return [];
    }
  }

  function atualizarSelectMotivos(motivos) {
    const select = document.getElementById("motivo");
    if (!select) return;

    select.innerHTML = '<option value="">Selecione um motivo</option>';

    motivos.forEach((m) => {
      const name = m && m.name ? String(m.name).trim() : "";
      if (!name) return;

      const opt = document.createElement("option");
      opt.value = name;
      opt.textContent = name;
      if (m.id) opt.dataset.motiveId = String(m.id);
      select.appendChild(opt);
    });
  }

  function normalizarTextoSenha(value) {
    return String(value || "")
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, "");
  }

  function isFluxoSenhaParaMim() {
    const motivo = document.getElementById("motivo")?.value || "";
    const quem = document.getElementById("quem")?.value || "";
    const tipoNome = tipoSelecionado?.nome || "";
    const tipoNorm = normalizarTextoSenha(tipoNome);
    const motivoNorm = normalizarTextoSenha(motivo);
    const quemNorm = normalizarTextoSenha(quem);
    return tipoNorm.includes("senha")
      && motivoNorm.includes("alterarsenha")
      && ["eu", "paramim"].includes(quemNorm);
  }

  function isFeriasMotive() {
    return normalizarTextoSenha(document.getElementById("motivo")?.value || "").includes("ferias");
  }

  function atualizarCampoEmailSenha() {
    const accessRow = document.getElementById("password-email-access-row");
    const row = document.getElementById("password-email-row");
    const accessHidden = document.getElementById("password_email_access");
    const hidden = document.getElementById("password_email_destino");
    if (!row || !hidden || !accessHidden) return;

    const show = isFluxoSenhaParaMim();
    if (accessRow) accessRow.style.display = show ? "block" : "none";

    if (!show) {
      accessHidden.value = "sim";
      hidden.value = "corporativo";
      row.style.display = "none";
      const accessYes = document.querySelector('[name="password_email_access_ui"][value="sim"]');
      if (accessYes) accessYes.checked = true;
      const corporativo = document.querySelector('[name="password_email_destino_ui"][value="corporativo"]');
      if (corporativo) corporativo.checked = true;
      return;
    }

    const accessChecked = document.querySelector('[name="password_email_access_ui"]:checked');
    accessHidden.value = accessChecked?.value || "sim";

    if (accessHidden.value === "nao") {
      hidden.value = "corporativo";
      row.style.display = "none";
      return;
    }

    row.style.display = "block";
    const checked = document.querySelector('[name="password_email_destino_ui"]:checked');
    hidden.value = checked?.value || "corporativo";
  }

  /* =========================
     UI: mostrar etapa
  ========================== */
  function hideAllSteps() {
    etapa1.style.display  = "none";
    etapa2.style.display  = "none";
    etapa3.style.display  = "none";
    if (etapa2b) etapa2b.style.display = "none";
    if (etapa3b) etapa3b.style.display = "none";
    if (textoEtapa1) textoEtapa1.style.display = "none";
    if (textoEtapa2) textoEtapa2.style.display = "none";
    if (textoEtapa3) textoEtapa3.style.display = "none";
    etapaLabel1?.classList.remove("active");
    etapaLabel2?.classList.remove("active");
    etapaLabel3?.classList.remove("active");
  }

  function setActiveStep(step) {
    hideAllSteps();

    if (step === 1) {
      etapa1.style.display = "block";
      if (textoEtapa1) textoEtapa1.style.display = "block";
      etapaLabel1?.classList.add("active");
      btnProximo.textContent = "Próximo";
      btnProximo.disabled = !tipoSelecionado;
    }

    // Normal flow: step 2 = motivo/quem/urgência
    if (step === 2 && flowType === 'normal') {
      etapa2.style.display = "block";
      if (textoEtapa2) textoEtapa2.style.display = "block";
      etapaLabel1?.classList.add("active");
      etapaLabel2?.classList.add("active");
      if (etapa2Label) etapa2Label.textContent = "Informações da Solicitação";
      btnProximo.textContent = "Avançar para descrição";
      updateStepSummaries();
      atualizarCampoEmailSenha();
      validarEtapa2();
    }

    // Novo Usuário flow: step 2 = dados cadastrais
    if (step === 2 && flowType === 'novo_usuario') {
      if (etapa2b) etapa2b.style.display = "block";
      if (textoEtapa2) { textoEtapa2.style.display = "block"; textoEtapa2.querySelector('b').textContent = "Preencha os dados do novo usuário:"; }
      etapaLabel1?.classList.add("active");
      etapaLabel2?.classList.add("active");
      if (etapa2Label) etapa2Label.textContent = "Dados do Usuário";
      btnProximo.textContent = "Próximo";
      btnProximo.disabled = false;
    }

    // Normal flow: step 3 = assunto/descrição/anexo
    if (step === 3 && flowType === 'normal') {
      etapa3.style.display = "block";
      if (textoEtapa3) { textoEtapa3.style.display = "block"; textoEtapa3.querySelector('b').textContent = "Descreva agora, detalhadamente o ocorrido:"; }
      etapaLabel1?.classList.add("active");
      etapaLabel2?.classList.add("active");
      etapaLabel3?.classList.add("active");
      btnProximo.textContent = "Enviar Chamado";
      updateStepSummaries();
      validarEtapa3();
      if (typeof window.carregarSugestoesKB === "function") {
        try { window.carregarSugestoesKB(); } catch (e) {}
      }
    }

    // Novo Usuário flow: step 3 = acessos + termo
    if (step === 3 && flowType === 'novo_usuario') {
      if (etapa3b) etapa3b.style.display = "block";
      if (textoEtapa3) { textoEtapa3.style.display = "block"; textoEtapa3.querySelector('b').textContent = "Selecione os acessos e aceite o termo:"; }
      etapaLabel1?.classList.add("active");
      etapaLabel2?.classList.add("active");
      etapaLabel3?.classList.add("active");
      if (etapa2Label) {} // etapa3 label
      btnProximo.textContent = "Enviar Chamado";
      validarEtapa3b();
    }

    etapaAtual = step;
  }

  /* =========================
     ETAPA 1: selecionar tipo
  ========================== */
  cards.forEach((card) => {
    card.addEventListener("click", async function (e) {
      if (
        e.target.closest(".motivos-info-wrap") ||
        e.target.closest(".motivos-info-btn") ||
        e.target.closest(".motivos-tooltip")
      ) {
        return;
      }

      cards.forEach((c) => c.classList.remove("selected"));
      this.classList.add("selected");

      tipoSelecionado = {
        id: this.dataset.tipoId,
        nome: this.dataset.tipoNome,
        especial: this.dataset.tipoEspecial || ''
      };

      flowType = tipoSelecionado.especial === 'novo_usuario' ? 'novo_usuario' : 'normal';
      updateStepSummaries();

      if (flowType === 'normal') {
        const motivos = await carregarMotivos(tipoSelecionado.id);
        atualizarSelectMotivos(motivos);
        atualizarCampoEmailSenha();
        atualizarAceiteAnexoPorMotivo();
      }

      btnProximo.disabled = false;
    });
  });

  /* =========================
     ETAPA 2: validação (normal)
  ========================== */
  function validarEtapa2() {
    if (flowType !== 'normal') return;
    const motivo = document.getElementById("motivo");
    const quem = document.getElementById("quem");
    const urgencia = document.getElementById("urgencia");
    if (!motivo || !quem || !urgencia) return;
    atualizarCampoEmailSenha();
    btnProximo.disabled = !(motivo.value && quem.value && urgencia.value);
  }

  document.getElementById("motivo")?.addEventListener("change", validarEtapa2);
  document.getElementById("motivo")?.addEventListener("change", updateStepSummaries);
  document.getElementById("motivo")?.addEventListener("change", atualizarAceiteAnexoPorMotivo);
  document.getElementById("quem")?.addEventListener("change", validarEtapa2);
  document.getElementById("quem")?.addEventListener("change", updateStepSummaries);
  document.getElementById("urgencia")?.addEventListener("change", validarEtapa2);
  document.getElementById("urgencia")?.addEventListener("change", updateStepSummaries);
  document.querySelectorAll('[name="password_email_destino_ui"]').forEach((radio) => {
    radio.addEventListener("change", atualizarCampoEmailSenha);
  });
  document.querySelectorAll('[name="password_email_access_ui"]').forEach((radio) => {
    radio.addEventListener("change", atualizarCampoEmailSenha);
  });

  /* =========================
     ETAPA 2B: validação (novo_usuario)
  ========================== */
  function setFieldError(wrapId, errId, msg) {
    const wrap = document.getElementById(wrapId);
    const err  = document.getElementById(errId);
    if (wrap) wrap.classList.toggle("nu-error", !!msg);
    if (err)  err.textContent = msg || "";
  }

  function cpfValido(cpf) {
    const n = cpf.replace(/\D/g, "");
    if (n.length !== 11 || /^(\d)\1+$/.test(n)) return false;
    let s = 0;
    for (let i = 0; i < 9; i++) s += parseInt(n[i]) * (10 - i);
    let r = (s * 10) % 11;
    if (r === 10 || r === 11) r = 0;
    if (r !== parseInt(n[9])) return false;
    s = 0;
    for (let i = 0; i < 10; i++) s += parseInt(n[i]) * (11 - i);
    r = (s * 10) % 11;
    if (r === 10 || r === 11) r = 0;
    return r === parseInt(n[10]);
  }

  function validarEtapa2b(mostrarErros) {
    if (flowType !== 'novo_usuario') return true;

    const nome      = document.getElementById("nu-nome")?.value.trim()   || "";
    const cargo     = document.getElementById("nu-cargo")?.value.trim()  || "";
    const cpf       = document.getElementById("nu-cpf")?.value.trim()    || "";
    const setor     = document.getElementById("nu-setor")?.value.trim()  || "";
    const tipoFunc  = document.getElementById("nu-tipo-func")?.value     || "";
    const camgR     = document.querySelector('[name="nu_camg_r"]:checked');
    const maspR     = document.querySelector('[name="nu_masp_r"]:checked');
    const camgUser  = document.getElementById("nu-usuario-camg")?.value.trim() || "";
    const maspNum   = document.getElementById("nu-numero-masp")?.value.trim()  || "";

    let valido = true;

    // Nome
    const erroNome = !nome ? "Campo obrigatório." : "";
    if (mostrarErros) setFieldError("nu-nome-wrap", "nu-nome-err", erroNome);
    if (erroNome) valido = false;

    // Cargo
    const erroCargo = !cargo ? "Campo obrigatório." : "";
    if (mostrarErros) setFieldError("nu-cargo-wrap", "nu-cargo-err", erroCargo);
    if (erroCargo) valido = false;

    // CPF
    let erroCpf = "";
    if (!cpf) erroCpf = "Campo obrigatório.";
    else if (!cpfValido(cpf)) erroCpf = "CPF inválido.";
    if (mostrarErros) setFieldError("nu-cpf-wrap", "nu-cpf-err", erroCpf);
    if (erroCpf) valido = false;

    // Setor
    const erroSetor = !setor ? "Campo obrigatório." : "";
    if (mostrarErros) setFieldError("nu-setor-wrap", "nu-setor-err", erroSetor);
    if (erroSetor) valido = false;

    // Tipo de funcionário
    const erroTipo = !tipoFunc ? "Selecione o tipo." : "";
    if (mostrarErros) setFieldError(null, "nu-tipo-func-err", erroTipo);
    if (erroTipo) valido = false;

    // Trabalhou na CAMG (obrigatório escolher)
    const erroCamg = !camgR ? "Resposta obrigatória." : "";
    if (mostrarErros) setFieldError(null, "nu-camg-err", erroCamg);
    if (erroCamg) valido = false;

    // Se CAMG = Sim → usuário CAMG obrigatório
    if (camgR?.value === "1") {
      const erroUsuarioCamg = !camgUser ? "Informe o login CAMG." : "";
      if (mostrarErros) setFieldError("nu-usuario-camg-wrap", "nu-usuario-camg-err", erroUsuarioCamg);
      if (erroUsuarioCamg) valido = false;
    } else if (mostrarErros) {
      setFieldError("nu-usuario-camg-wrap", "nu-usuario-camg-err", "");
    }

    // Possui MASP (obrigatório escolher)
    const erroMaspR = !maspR ? "Resposta obrigatória." : "";
    if (mostrarErros) setFieldError(null, "nu-masp-err", erroMaspR);
    if (erroMaspR) valido = false;

    // Se MASP = Sim → número obrigatório
    if (maspR?.value === "1") {
      const erroMaspNum = !maspNum ? "Informe o número do MASP." : "";
      if (mostrarErros) setFieldError("nu-numero-masp-wrap", "nu-numero-masp-err", erroMaspNum);
      if (erroMaspNum) valido = false;
    } else if (mostrarErros) {
      setFieldError("nu-numero-masp-wrap", "nu-numero-masp-err", "");
    }

    return valido;
  }

  // CAMG / MASP conditional fields
  document.querySelectorAll('[name="nu_camg_r"]').forEach(r => {
    r.addEventListener("change", function() {
      const wrap = document.getElementById("nu-camg-wrap");
      if (wrap) wrap.style.display = this.value === "1" ? "block" : "none";
    });
  });

  document.querySelectorAll('[name="nu_masp_r"]').forEach(r => {
    r.addEventListener("change", function() {
      const wrap = document.getElementById("nu-masp-wrap");
      if (wrap) wrap.style.display = this.value === "1" ? "block" : "none";
    });
  });

  // Limpa erro ao corrigir o campo
  ["nu-nome","nu-cargo","nu-cpf","nu-setor","nu-tipo-func","nu-usuario-camg","nu-numero-masp"].forEach(function(id) {
    const wrapMap = { "nu-nome": "nu-nome-wrap", "nu-cargo": "nu-cargo-wrap", "nu-cpf": "nu-cpf-wrap",
                      "nu-setor": "nu-setor-wrap", "nu-usuario-camg": "nu-usuario-camg-wrap", "nu-numero-masp": "nu-numero-masp-wrap" };
    const errMap  = { "nu-nome": "nu-nome-err",  "nu-cargo": "nu-cargo-err",  "nu-cpf": "nu-cpf-err",
                      "nu-setor": "nu-setor-err", "nu-tipo-func": "nu-tipo-func-err",
                      "nu-usuario-camg": "nu-usuario-camg-err", "nu-numero-masp": "nu-numero-masp-err" };
    document.getElementById(id)?.addEventListener("input",  function() { setFieldError(wrapMap[id] || null, errMap[id], ""); });
    document.getElementById(id)?.addEventListener("change", function() { setFieldError(wrapMap[id] || null, errMap[id], ""); });
  });

  // CPF mask
  document.getElementById("nu-cpf")?.addEventListener("input", function() {
    let v = this.value.replace(/\D/g,'').slice(0,11);
    if (v.length > 9) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{0,2})/,'$1.$2.$3-$4');
    else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{0,3})/,'$1.$2.$3');
    else if (v.length > 3) v = v.replace(/(\d{3})(\d{0,3})/,'$1.$2');
    this.value = v;
  });

  // Phone mask
  document.getElementById("nu-telefone")?.addEventListener("input", function() {
    let v = this.value.replace(/\D/g,'').slice(0,11);
    if (v.length > 6) v = v.replace(/(\d{2})(\d{5})(\d{0,4})/,'($1) $2-$3');
    else if (v.length > 2) v = v.replace(/(\d{2})(\d{0,5})/,'($1) $2');
    this.value = v;
  });

  /* =========================
     ETAPA 3B: validação (novo_usuario)
  ========================== */
  function validarEtapa3b() {
    if (flowType !== 'novo_usuario') return;
    const termo = document.getElementById("nu_termo_aceito");
    btnProximo.disabled = !termo?.checked;
  }

  const nuTermoCheck = document.getElementById("nu_termo_aceito");
  const nuAcceptCard = document.getElementById("nu-accept-card");
  const nuTermsScroll = document.getElementById("nu-terms-scroll");
  const nuTermsFade   = document.getElementById("nu-terms-fade");

  nuTermoCheck?.addEventListener("change", function() {
    validarEtapa3b();
    if (nuAcceptCard) nuAcceptCard.classList.toggle("accepted", this.checked);
  });

  if (nuTermsScroll && nuTermsFade) {
    function updateTermsFade() {
      const atBottom = nuTermsScroll.scrollTop + nuTermsScroll.clientHeight >= nuTermsScroll.scrollHeight - 8;
      nuTermsFade.classList.toggle("hidden", atBottom);
    }
    nuTermsScroll.addEventListener("scroll", updateTermsFade);
    updateTermsFade();
  }

  // Access checkboxes: show/hide profile field + highlight card
  document.querySelectorAll(".nu-acesso-check").forEach(chk => {
    chk.addEventListener("change", function() {
      const item = this.closest(".nu-acesso-item");
      const perfil = item?.querySelector(".nu-acesso-perfil");
      if (item) item.classList.toggle("checked", this.checked);
      if (perfil) perfil.style.display = this.checked ? "block" : "none";
      if (flowType === 'novo_usuario') validarEtapa3b();
    });
  });

  /* =========================
     ETAPA 3: validação
  ========================== */
  function validarEtapa3() {
    const assunto = document.getElementById("assunto");
    const descricao = document.getElementById("descricao");

    console.log("[openticket.js]-validarEtapa3:", assunto);

    if (!assunto || !descricao) return;
    const subjectRequired = !standardSubjectRow?.hidden;
    const descriptionRequired = !standardDescriptionRow?.hidden;
    const valido = (!subjectRequired || assunto.value.trim() !== "") && (!descriptionRequired || descricao.value.trim() !== "");
    btnProximo.disabled = !valido;
  }

  document.getElementById("assunto")?.addEventListener("input", validarEtapa3);
  document.getElementById("descricao")?.addEventListener("input", validarEtapa3);

  const anexoInput = document.getElementById("anexo");
  const anexoFileName = document.getElementById("anexo-file-name");
  const anexoDropzone = document.querySelector('[data-dropzone="anexo"]');
  const anexosPermitidos = ["pdf", "jpg", "jpeg", "png", "bmp", "webp"];
  const maxAnexoBytes = 10 * 1024 * 1024;

  function isFeriasTxtUploadSelected() {
    const file = anexoInput?.files && anexoInput.files[0];
    return Boolean(file && isFeriasMotive() && (file.name.split(".").pop() || "").toLowerCase() === "txt");
  }

  function atualizarAceiteAnexoPorMotivo() {
    if (!anexoInput) return;
    const baseAccept = ".pdf,.jpg,.jpeg,.png,.bmp,.webp,application/pdf,image/jpeg,image/png,image/bmp,image/webp";
    anexoInput.setAttribute("accept", isFeriasMotive() ? `${baseAccept},.txt,text/plain` : baseAccept);
  }

  function formatBytes(bytes) {
    if (!bytes) return "0 KB";
    const units = ["B", "KB", "MB", "GB"];
    let size = bytes;
    let unit = 0;

    while (size >= 1024 && unit < units.length - 1) {
      size /= 1024;
      unit++;
    }

    return `${size.toFixed(unit === 0 ? 0 : 1)} ${units[unit]}`;
  }

  function updateAnexoLabel(input) {
    if (!anexoFileName) return;

    const file = input.files && input.files[0];
    anexoFileName.textContent = file
      ? `${file.name} (${formatBytes(file.size)})`
      : "Nenhum arquivo selecionado";
  }

  function validarArquivoAnexo(input) {
    const file = input.files && input.files[0];
    if (!file) {
      updateAnexoLabel(input);
      return true;
    }

    const ext = (file.name.split(".").pop() || "").toLowerCase();
    const permitidos = isFeriasMotive() ? [...anexosPermitidos, "txt"] : anexosPermitidos;
    if (!permitidos.includes(ext)) {
      _otAlert(isFeriasMotive()
        ? "Formato de anexo inválido. Use TXT de férias, PDF, JPG, PNG, BMP ou WEBP."
        : "Formato de anexo inválido. Use PDF, JPG, PNG, BMP ou WEBP.");
      input.value = "";
      updateAnexoLabel(input);
      return false;
    }

    if (file.size > maxAnexoBytes) {
      _otAlert("O anexo deve ter no máximo 10MB.");
      input.value = "";
      updateAnexoLabel(input);
      return false;
    }

    updateAnexoLabel(input);
    return true;
  }

  function setupUploadDropzone(zone, input) {
    if (!zone || !input) return;

    ["dragenter", "dragover"].forEach((eventName) => {
      zone.addEventListener(eventName, function (event) {
        event.preventDefault();
        zone.classList.add("is-dragover");
      });
    });

    ["dragleave", "drop"].forEach((eventName) => {
      zone.addEventListener(eventName, function (event) {
        event.preventDefault();
        zone.classList.remove("is-dragover");
      });
    });

    zone.addEventListener("drop", function (event) {
      const files = event.dataTransfer && event.dataTransfer.files;
      if (!files || !files.length) return;

      input.files = files;
      input.dispatchEvent(new Event("change", { bubbles: true }));
    });

    zone.addEventListener("keydown", function (event) {
      if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        input.click();
      }
    });
  }

  anexoInput?.addEventListener("change", function () {
    validarArquivoAnexo(this);
  });

  setupUploadDropzone(anexoDropzone, anexoInput);
  atualizarAceiteAnexoPorMotivo();

  /* =========================
     BOTÕES
  ========================== */
  btnProximo.addEventListener("click", async function () {
    console.log("Próximo - etapa:", etapaAtual, "flow:", flowType);

    if (etapaAtual === 1) {
      if (!tipoSelecionado) { _otAlert("Selecione um tipo de solicitação"); return; }
      setActiveStep(2);
      return;
    }

    // Normal flow: etapa 2 → 3
    if (etapaAtual === 2 && flowType === 'normal') {
      const motivo = document.getElementById("motivo");
      const quem = document.getElementById("quem");
      const urgencia = document.getElementById("urgencia");
      if (!motivo?.value || !quem?.value || !urgencia?.value) { _otAlert("Preencha todos os campos"); return; }
      atualizarCampoEmailSenha();

      document.getElementById("hidden_motivo").value = motivo.value;
      document.getElementById("hidden_quem").value = quem.value;
      document.getElementById("hidden_urgencia").value = urgencia.value;
      document.getElementById("tipo_solicitacao_hidden").value = tipoSelecionado.id;

      // Fluxo direto Senha + Alterar Senha: auto-fill e submit sem mostrar etapa 3
      const tipoNome = (tipoSelecionado?.nome || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g,'');
      const motivoNorm = motivo.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g,'');
      if (tipoNome.includes('senha') && motivoNorm.includes('alterar')) {
        const nomeMotivo = motivo.options[motivo.selectedIndex]?.text || motivo.value;
        const assuntoVal = 'Solicitação de Senha - ' + nomeMotivo;
        const descricaoVal = assuntoVal + ' - ' + (window.OT_USER_NOME || '');
        document.getElementById("assunto").value = assuntoVal;
        document.getElementById("descricao").value = descricaoVal;
        const pfEl = document.getElementById("password_flow");
        if (pfEl) pfEl.value = 'direct';
        document.getElementById("form-etapa3").submit();
        return;
      }

      updateStepSummaries();
      await maybeLoadDynamicFormIntegration();
      loadAberturaChips(tipoSelecionado.id);
      setActiveStep(3);
      return;
    }

    // Novo Usuário flow: etapa 2b → 3b
    if (etapaAtual === 2 && flowType === 'novo_usuario') {
      if (!validarEtapa2b(true)) { return; }

      // Carry over values to hidden fields in form-novo-usuario
      document.getElementById("nu-tipo-hidden").value = tipoSelecionado.id;
      document.getElementById("nu-nome-h").value = document.getElementById("nu-nome")?.value.trim() || '';
      document.getElementById("nu-cargo-h").value = document.getElementById("nu-cargo")?.value.trim() || '';
      document.getElementById("nu-cpf-h").value = document.getElementById("nu-cpf")?.value.trim() || '';
      document.getElementById("nu-matricula-h").value = document.getElementById("nu-matricula")?.value.trim() || '';
      document.getElementById("nu-email-h").value = document.getElementById("nu-email")?.value.trim() || '';
      document.getElementById("nu-telefone-h").value = document.getElementById("nu-telefone")?.value.trim() || '';
      document.getElementById("nu-setor-h").value = document.getElementById("nu-setor")?.value.trim() || '';
      document.getElementById("nu-tipo-func-h").value = document.getElementById("nu-tipo-func")?.value || 'empregado';

      const camgR = document.querySelector('[name="nu_camg_r"]:checked');
      document.getElementById("nu-trabalhou-camg-h").value = camgR?.value || '0';
      document.getElementById("nu-usuario-camg-h").value = document.getElementById("nu-usuario-camg")?.value.trim() || '';

      const maspR = document.querySelector('[name="nu_masp_r"]:checked');
      document.getElementById("nu-possui-masp-h").value = maspR?.value || '0';
      document.getElementById("nu-numero-masp-h").value = document.getElementById("nu-numero-masp")?.value.trim() || '';

      document.getElementById("nu-concorda-email-h").value = document.getElementById("nu-concorda-email")?.value || 'nao';
      document.getElementById("nu-concorda-tel-h").value   = document.getElementById("nu-concorda-tel")?.value   || 'nao';

      setActiveStep(3);
      return;
    }

    // Normal flow: etapa 3 → submit
    if (etapaAtual === 3 && flowType === 'normal') {
      const assunto = document.getElementById("assunto");
      const descricao = document.getElementById("descricao");
      const subjectRequired = !standardSubjectRow?.hidden;
      const descriptionRequired = !standardDescriptionRow?.hidden;
      if ((subjectRequired && !assunto?.value.trim()) || (descriptionRequired && !descricao?.value.trim())) { _otAlert("Preencha assunto e descrição"); return; }
      if (!prepareDynamicFormAnswers()) return;
      const form = document.getElementById("form-etapa3");
      if (!form) { _otAlert("Erro: formulário não encontrado."); return; }
      form.submit();
      return;
    }

    // Novo Usuário flow: etapa 3b → submit
    if (etapaAtual === 3 && flowType === 'novo_usuario') {
      const termo = document.getElementById("nu_termo_aceito");
      if (!termo?.checked) { _otAlert("Você precisa aceitar o Termo de Uso para continuar."); return; }
      const form = document.getElementById("form-novo-usuario");
      if (!form) { _otAlert("Erro: formulário não encontrado."); return; }
      form.submit();
      return;
    }
  });

  btnVoltar.addEventListener("click", function () {
    if (etapaAtual === 1) { window.location.href = "home.php"; return; }
    if (etapaAtual === 2 || etapaAtual === 3) { setActiveStep(etapaAtual - 1); }
  });

  setActiveStep(1);
});

/* =========================
   BADGE DE NOTIFICAÇÕES
========================= */
document.addEventListener("DOMContentLoaded", () => {
  const badge = document.getElementById("navNotifyBadge");
  const isNotifyPage = window.location.pathname.toLowerCase().includes("notify.php");

  console.log("Badge encontrada?", !!badge);

  async function loadUnreadCount() {
    if (!badge) return;

    try {
      const res = await fetch("includes/api/notificacoes/notifications_unread_count.php", {
        credentials: "same-origin",
        cache: "no-store"
      });

      const data = await res.json();
      console.log("Contador notify:", data);

      if (!res.ok || !data.ok) return;

      const count = Number(data.unread || 0);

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
    } catch (err) {
      console.error("Erro ao carregar contador de notificações:", err);
    }
  }

  loadUnreadCount();
  setInterval(loadUnreadCount, window.NOTIFY_POLL_INTERVAL || 10000);
    // Poll imediato ao voltar para a aba (tempo real sem aumentar carga em 2o plano)
    document.addEventListener("visibilitychange", function () { if (!document.hidden) loadUnreadCount(); });
    // Hook global: ações relevantes podem forcar atualizacao imediata do contador
    window.glpiRefreshNotify = loadUnreadCount;
});

function abrirBaseConhecimento() {
  const tipo = document.getElementById("tipo_solicitacao_hidden")?.value;
  const motivo = document.getElementById("hidden_motivo")?.value;

  let url = "kb_v2.php";

  if (tipo || motivo) {
    url += `?q=${encodeURIComponent((tipo + " " + motivo).trim())}`;
  }

  window.open(url, "_blank");
}

// =============================================================================
// E-MAILS EXTRAS PARA CÓPIA — padrão reutilizável
// =============================================================================
function initEmailsCC() {
  var addBtn   = document.getElementById('emails-cc-add-btn');
  var inputBox = document.getElementById('emails-cc-input-box');
  var input    = document.getElementById('emails-cc-input');
  var cancelBtn= document.getElementById('emails-cc-cancel');
  var list     = document.getElementById('emails-cc-list');
  var hidden   = document.getElementById('emails-cc-hidden');
  if (!addBtn || !input || !list || !hidden) return;

  var emails = [];
  var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  function render() {
    if (!emails.length) { list.innerHTML = ''; hidden.value = ''; return; }
    hidden.value = emails.join(',');
    list.innerHTML = emails.map(function (e, i) {
      return '<span class="emails-cc-chip">' +
             '<span class="material-symbols-outlined">mail</span>' +
             '<span class="emails-cc-chip-mail">' + escapeHtml(e) + '</span>' +
             '<button type="button" class="emails-cc-chip-rm" data-i="' + i + '" title="Remover">' +
             '<span class="material-symbols-outlined">close</span></button>' +
             '</span>';
    }).join('');
  }

  function escapeHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  function add() {
    var email = (input.value || '').trim().toLowerCase();
    if (!emailRegex.test(email)) {
      if (window.showToast) window.showToast('E-mail inválido.', 'error');
      input.focus();
      return;
    }
    if (emails.indexOf(email) !== -1) {
      if (window.showToast) window.showToast('Este e-mail já foi adicionado.', 'info');
      return;
    }
    if (emails.length >= 10) {
      if (window.showToast) window.showToast('Máximo de 10 e-mails extras.', 'error');
      return;
    }
    emails.push(email);
    render();
    input.value = '';
    inputBox.style.display = 'none';
    addBtn.style.display = 'inline-flex';
    if (window.showToast) window.showToast('E-mail adicionado.', 'success');
  }

  addBtn.addEventListener('click', function () {
    inputBox.style.display = 'flex';
    addBtn.style.display = 'none';
    input.focus();
  });

  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); add(); }
    if (e.key === 'Escape') {
      inputBox.style.display = 'none'; addBtn.style.display = 'inline-flex'; input.value = '';
    }
  });

  cancelBtn.addEventListener('click', function () {
    inputBox.style.display = 'none'; addBtn.style.display = 'inline-flex'; input.value = '';
  });

  list.addEventListener('click', function (e) {
    var btn = e.target.closest('.emails-cc-chip-rm');
    if (!btn) return;
    var idx = parseInt(btn.getAttribute('data-i'), 10);
    if (!isNaN(idx)) { emails.splice(idx, 1); render(); }
  });
}
initEmailsCC();
