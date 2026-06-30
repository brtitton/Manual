(function () {
  "use strict";

  let chamadoPendenteAssumir = null;
  let ticketFecharAtual = null;

  // =========================
  // Utils
  // =========================
  function escapeHtml(str) {
    return String(str ?? "")
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  // Delega para o toast global (centralizado, usa tema do usuário).
  // Mantemos a função local apenas para compatibilidade interna deste módulo.
  function showToast(message, type = "success") {
    if (window.showToast && window.showToast !== showToast) {
      window.showToast(message, type);
      return;
    }
    // Fallback raro: toast.js não carregou
    console.warn("[toast] global window.showToast indisponível:", message);
  }

  async function fetchJsonOrThrow(url, options = {}) {
    options = withCsrfHeader(options);
    const resp = await fetch(url, options);
    const text = await resp.text();

    console.log("[fetch]", url, "HTTP", resp.status);
    console.log("[fetch] resposta crua:", text);

    if (!resp.ok) {
      throw new Error(`HTTP ${resp.status}`);
    }

	// incluido
	if (text.trim().startsWith("<")) {
	  throw new Error("Sessão expirada ou resposta inválida do servidor.");
	}

    try {
      return JSON.parse(text);
    } catch (e) {
      throw new Error("Resposta não é JSON (provável erro/redirect no PHP). Veja o console.");
    }
  }

  async function fetchTextOrThrow(url, options = {}) {
    options = withCsrfHeader(options);
    const resp = await fetch(url, options);
    const text = await resp.text();

    console.log("[fetch1] chamados.js: ", url, "HTTP", resp.status);
    console.log("[fetch2] chamados.js ->resposta:", text);

	if (text.trim().startsWith("<")) {
	  throw new Error("Sessão expirada ou resposta inválida do servidor.");
	}

    if (!resp.ok) {
      throw new Error(`HTTP ${resp.status}`);
    }

    return text;
  }

  function formatarDataAbertura(createdAt) {
    if (!createdAt) return "";

    const created = new Date(String(createdAt).replace(" ", "T"));
    if (isNaN(created.getTime())) return "";

    return created.toLocaleDateString("pt-BR", {
      day: "2-digit",
      month: "2-digit",
      year: "2-digit",
    });
  }

  function withCsrfHeader(options = {}) {
    const method = String(options.method || "GET").toUpperCase();
    if (method === "GET" || method === "HEAD" || !window.CSRF_TOKEN) {
      return options;
    }

    const headers = new Headers(options.headers || {});
    if (!headers.has("X-CSRF-Token")) {
      headers.set("X-CSRF-Token", window.CSRF_TOKEN);
    }

    return {
      ...options,
      headers,
    };
  }

  function statusEhFinalizado(status) {
    const s = String(status || "").trim().toLowerCase();
    return s === "fechado" || s === "resolvido";
  }

  function classeUrgencia(valor) {
    const raw = String(valor || "").trim().toLowerCase();

    if (raw === "alta" || raw === "alto" || raw === "urgente") return "alta";
    if (raw === "baixa" || raw === "baixo") return "baixa";
    return "media";
  }

  function ehAdminElemento(el) {
    return el && el.dataset && el.dataset.admin === "1";
  }

  // =========================
  // STATUS MENU
  // =========================
  window.abrirMenuStatus = function (id) {
    const badge = document.getElementById("detalheStatus-" + id);
    if (!ehAdminElemento(badge)) return;

    document.querySelectorAll(".submenu-status").forEach((e) => {
      e.style.display = "none";
    });

    const menu = document.getElementById("submenu-status-" + id);
    if (menu) {
      menu.style.display = "block";
    }
  };

  window.mudarStatus = async function (novoStatus, id) {
    const badgeAtual = document.getElementById("detalheStatus-" + id);
    if (!ehAdminElemento(badgeAtual)) {
      showToast("Apenas administradores podem alterar o status.", "error");
      return;
    }

    try {
      await fetchTextOrThrow("includes/api/chamados/atualizar_status.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body:
          "id_chamado=" +
          encodeURIComponent(id) +
          "&id_status=" +
          encodeURIComponent(novoStatus),
      });

      // badge do detalhe
      const badge = document.getElementById("detalheStatus-" + id);
      if (badge) {
        const sufixo = ehAdminElemento(badge) ? " ▼" : "";
        badge.innerText = novoStatus.toUpperCase() + sufixo;
        badge.className = badge.className.replace(/status-\S+/g, "").trim();
        badge.classList.add("status-badge", "detalheStatus", "status-" + novoStatus);
      }

      // timer
      const timerCell = document.querySelector(`.ticket-changed-cell[data-id="${id}"]`);
      if (timerCell) {
        timerCell.setAttribute("data-status", novoStatus);
      }

      // linha da lista
      const row = document.querySelector(`.ticket-row[data-ticket-id="${id}"]`);
      if (row) {
        row.setAttribute("data-status", novoStatus.toUpperCase());

        const statusBadgeLista = row.querySelector(".ticket-status");
        if (statusBadgeLista) {
          statusBadgeLista.textContent = novoStatus.toUpperCase();
          statusBadgeLista.className = "ticket-status status-" + novoStatus;
        }
      }

      const menu = document.getElementById("submenu-status-" + id);
      if (menu) {
        menu.style.display = "none";
      }

      updateAllTimers();

      if (typeof window.aplicarFiltrosChamados === "function") {
        window.aplicarFiltrosChamados();
      }

      showToast("Status do chamado atualizado com sucesso.", "success");
    } catch (err) {
      console.error(err);
      showToast("Erro ao mudar status: " + err.message, "error");
    }
  };

  // =========================
  // URGÊNCIA MENU
  // =========================
  window.abrirMenuUrgencia = function (id) {
    const badge = document.getElementById("detalheUrgencia-" + id);
    if (!ehAdminElemento(badge)) return;

    document.querySelectorAll(".submenu-urgencia").forEach((e) => {
      e.style.display = "none";
    });

    const menu = document.getElementById("submenu-urgencia-" + id);
    if (menu) {
      menu.style.display = "block";
    }
  };

  window.mudarUrgencia = async function (novaUrgencia, id) {
    const badgeAtual = document.getElementById("detalheUrgencia-" + id);
    if (!ehAdminElemento(badgeAtual)) {
      showToast("Apenas administradores podem alterar a urgência.", "error");
      return;
    }

    try {
      const data = await fetchJsonOrThrow("includes/api/chamados/atualizar_urgencia.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body:
          "id_chamado=" +
          encodeURIComponent(id) +
          "&urgencia=" +
          encodeURIComponent(novaUrgencia),
      });

      if (!data || !data.success) {
        showToast(data?.message || "Erro ao alterar urgência.", "error");
        return;
      }

      // badge do detalhe
      const badgeDetalhe = document.getElementById("detalheUrgencia-" + id);
      if (badgeDetalhe) {
        const sufixo = ehAdminElemento(badgeDetalhe) ? " ▼" : "";
        badgeDetalhe.textContent = novaUrgencia.toUpperCase() + sufixo;
        badgeDetalhe.className = "badge-urgencia detalheUrgencia " + classeUrgencia(novaUrgencia);
        if (ehAdminElemento(badgeAtual)) {
          badgeDetalhe.dataset.admin = "1";
        }
      }

      // linha da lista
      const row = document.querySelector(`.ticket-row[data-ticket-id="${id}"]`);
      if (row) {
        row.setAttribute("data-urgencia", novaUrgencia);

        const badgeLista = row.querySelector(".ticket-priority");
        if (badgeLista) {
          badgeLista.textContent = novaUrgencia.toUpperCase();
          badgeLista.className = "ticket-priority priority-" + classeUrgencia(novaUrgencia);
        }
      }

      const menu = document.getElementById("submenu-urgencia-" + id);
      if (menu) {
        menu.style.display = "none";
      }

      if (typeof window.aplicarFiltrosChamados === "function") {
        window.aplicarFiltrosChamados();
      }

      showToast("Urgência do chamado atualizada com sucesso.", "success");
    } catch (err) {
      console.error(err);
      showToast("Erro ao mudar urgência: " + err.message, "error");
    }
  };

  // =========================
  // MODAL ASSUMIR CHAMADO
  // =========================
  window.popupAssumirChamado = function (idChamado) {
    chamadoPendenteAssumir = idChamado;

    const overlay = document.getElementById("modalAssumirOverlay");
    if (overlay) {
      overlay.classList.add("show");
      overlay.style.display = "flex";
    }
  };

  window.fecharModalAssumir = function () {
    chamadoPendenteAssumir = null;

    const overlay = document.getElementById("modalAssumirOverlay");
    if (overlay) {
      overlay.classList.remove("show");
      overlay.style.display = "none";
    }
  };

  // =========================
  // MODAL FECHAR CHAMADO
  // =========================
  window.confirmarFechamento = function (ticketId, atendenteId) {
    const badgeAtual = document.getElementById("detalheStatus-" + ticketId);
    if (!ehAdminElemento(badgeAtual)) {
      showToast("Apenas administradores podem finalizar chamados.", "error");
      return;
    }

    if (!atendenteId || Number(atendenteId) <= 0) {
      showToast("Você precisa assumir o chamado antes de finalizá-lo.", "error");
      return;
    }

    ticketFecharAtual = ticketId;

    const overlay = document.getElementById("modalFecharOverlay");
    if (overlay) {
      overlay.classList.add("show");
      overlay.style.display = "flex";
    }
  };

  window.fecharModalFechamento = function () {
    ticketFecharAtual = null;

    const overlay = document.getElementById("modalFecharOverlay");
    if (overlay) {
      overlay.classList.remove("show");
      overlay.style.display = "none";
    }
  };

  // ===========================
  // EMAIL - 
  // ===========================
  const emailStore = {};

	window.abrirInputEmail = function (ticketId) {
		const box = document.getElementById("email-box-" + ticketId);
		const input = document.getElementById("email-input-" + ticketId);

		if (!box || !input) return;

		box.style.display = "block";
		input.focus();

		input.onkeydown = function (e) {
			if (e.key === "Enter") {
				e.preventDefault();
				adicionarEmailInline(ticketId);
			}
		};
	};

	function adicionarEmailInline(ticketId) {
		const input = document.getElementById("email-input-" + ticketId);
		const hidden = document.getElementById("emails-adicionais-" + ticketId);
		const lista = document.getElementById("lista-emails-" + ticketId);

		if (!input || !hidden || !lista) return;

		const email = input.value.trim();
		const emailValido = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

		if (!emailValido.test(email)) {
			showToast("E-mail inválido.", "error");
			return;
		}

		if (!emailStore[ticketId]) {
			emailStore[ticketId] = [];
		}

		if (emailStore[ticketId].includes(email)) {
			showToast("E-mail já adicionado.", "info");
			return;
		}

		emailStore[ticketId].push(email);
		hidden.value = emailStore[ticketId].join(",");
		renderEmails(ticketId);

		input.value = "";
		document.getElementById("email-box-" + ticketId).style.display = "none";

		showToast("E-mail adicionado.", "success");
	}

	function renderEmails(ticketId) {
		const lista = document.getElementById("lista-emails-" + ticketId);
		const emails = emailStore[ticketId] || [];

		if (!lista) return;
		lista.textContent = "";

		if (!emails.length) {
			lista.textContent = "Nenhum e-mail adicionado";
			return;
		}

		const fragment = document.createDocumentFragment();
		emails.forEach((e, i) => {
			const wrapper = document.createElement("span");
			wrapper.style.marginRight = "5px";

			const icon = document.createElement("span");
			icon.textContent = "📧 ";
			wrapper.appendChild(icon);

			const emailText = document.createElement("span");
			emailText.textContent = e;
			wrapper.appendChild(emailText);

			const remove = document.createElement("span");
			remove.textContent = " ✖";
			remove.style.cursor = "pointer";
			remove.style.color = "red";
			remove.setAttribute("role", "button");
			remove.setAttribute("tabindex", "0");
			remove.addEventListener("click", () => removerEmail(ticketId, i));
			remove.addEventListener("keydown", (event) => {
				if (event.key === "Enter" || event.key === " ") {
					event.preventDefault();
					removerEmail(ticketId, i);
				}
			});
			wrapper.appendChild(remove);

			fragment.appendChild(wrapper);
		});
		lista.appendChild(fragment);
	}

	window.removerEmail = function (ticketId, index) {
		if (!emailStore[ticketId]) return;
		emailStore[ticketId].splice(index, 1);

		document.getElementById("emails-adicionais-" + ticketId).value =
		emailStore[ticketId].join(",");
		renderEmails(ticketId);
	};

// ===========================
// Enviar email avulso
// ===========================
	window.adicionarEmail = function (ticketId) {
		const email = prompt("Digite o e-mail:");

		const emailValido = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
		if (!emailValido.test(email)) {
			showToast("E-mail inválido.", "error");
			return;
		}

		const inputHidden = document.getElementById("emails-adicionais-" + ticketId);
		const listaDiv = document.getElementById("lista-emails-" + ticketId);

		let emails = inputHidden.value ? inputHidden.value.split(",") : [];

		if (emails.includes(email)) {
			showToast("E-mail já adicionado.", "info");
			return;
		}

		emails.push(email);
		inputHidden.value = emails.join(",");
		listaDiv.textContent = "";
		emails.forEach((e, idx) => {
			if (idx > 0) {
				listaDiv.appendChild(document.createElement("br"));
			}
			const span = document.createElement("span");
			span.textContent = "📧 " + e;
			listaDiv.appendChild(span);
		});
		showToast("E-mail adicionado.", "success");
	};

 // =========================
 // ASSUMIR CHAMADO
 // =========================
  window.assumirChamado = async function (id) {
    try {
      const data = await fetchJsonOrThrow("includes/api/chamados/assumir-chamado.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: "id=" + encodeURIComponent(id),
      });

      if (!data || !data.success) {
        showToast(data?.message || "Erro ao assumir chamado.", "error");
        return false;
      }

      const ticketId = data.ticketId || id;
      const resp = data.responsavel || {};
		if (!data.responsavel) {
		  showToast("Resposta inválida do servidor.", "error");
		  return false;
		}	  
	  

      const container = document.getElementById("assumir-container-" + ticketId);
      if (container) {
        const foto = resp.foto ? resp.foto : "includes/logos/profile-img.png";
        const nome = resp.nome ? resp.nome : "Atendente";
        const email = resp.email ? resp.email : "";

        container.innerHTML = `
          <div class="card-atendente" id="responsavel-box-${ticketId}">
            <img src="${escapeHtml(foto)}" class="avatar-grande" alt="Foto do atendente">
            <div class="usuario-info">
              <strong>${escapeHtml(nome)}</strong>
              <span>${escapeHtml(email)}</span>
            </div>
          </div>
        `;
      }

      // badge detalhe
      const badge = document.getElementById("detalheStatus-" + ticketId);
      if (badge) {
        const novoStatus = "atendimento";
        const sufixo = ehAdminElemento(badge) ? " ▼" : "";
        badge.innerText = "ATENDIMENTO" + sufixo;
        badge.className = badge.className.replace(/status-\S+/g, "").trim();
        badge.classList.add("status-badge", "detalheStatus", "status-" + novoStatus);
      }

      // lista
      const row = document.querySelector(`.ticket-row[data-ticket-id="${ticketId}"]`);
      if (row) {
        row.setAttribute("data-status", "ATENDIMENTO");

        const statusBadgeLista = row.querySelector(".ticket-status");
        if (statusBadgeLista) {
          statusBadgeLista.textContent = "ATENDIMENTO";
          statusBadgeLista.className = "ticket-status status-atendimento";
        }
      }

      // timer
      const timerCell = document.querySelector(`.ticket-changed-cell[data-id="${ticketId}"]`);
      if (timerCell) {
        timerCell.setAttribute("data-status", "atendimento");
      }

      updateAllTimers();

      if (typeof window.aplicarFiltrosChamados === "function") {
        window.aplicarFiltrosChamados();
      }

      showToast("Chamado assumido com sucesso.", "success");
      return true;
    } catch (err) {
      console.error(err);
      showToast("Erro ao assumir chamado: " + err.message, "error");
      return false;
    }
  };

  // =========================
  // TIMER / SLA
  // =========================

  function formatCountdown(remainSecs) {
    if (remainSecs <= 0) {
      return "Vencido";
    }
    const h = Math.floor(remainSecs / 3600);
    const m = Math.floor((remainSecs % 3600) / 60);
    if (h >= 1) return `${h}h ${m}m`;
    if (m >= 1) return `${m}m`;
    return "< 1 min";
  }

  function aplicarEstadoSla(id, estado, label, textoSla, progresso, icone) {
    const card     = document.getElementById("timer-card-"     + id);
    const labelEl  = document.getElementById("timer-label-"    + id);
    const txt      = document.getElementById("timer-text-"     + id);
    const progress = document.getElementById("timer-progress-" + id);
    const icon     = document.getElementById("timer-icon-"     + id);

    if (card) {
      card.classList.remove("sla-ok", "sla-warning", "sla-danger", "sla-done", "sla-neutral");
      card.classList.add("sla-" + estado);
    }
    if (labelEl)  labelEl.textContent = label;
    if (txt)      txt.textContent = textoSla;
    if (progress) progress.style.width = `${Math.min(Math.max(progresso, 0), 100)}%`;
    if (icon)     icon.textContent = icone;
  }

  function updateTimerSla(id, createdAt, slaHours = 24) {
    if (!createdAt) return;

    const created = new Date(String(createdAt).replace(" ", "T"));
    if (isNaN(created.getTime())) return;

    const now     = new Date();
    const hours   = Math.max(1, Number(slaHours || 24));
    const deadline = new Date(created.getTime() + hours * 3600 * 1000);

    const totalSecs   = hours * 3600;
    const elapsedSecs = (now - created) / 1000;
    const pct         = Math.min(Math.max((elapsedSecs / totalSecs) * 100, 0), 105);
    const remainSecs  = (deadline - now) / 1000;

    let estado, icon;
    if (remainSecs <= 0) {
      estado = "danger"; icon = "priority_high";
    } else if (pct >= 80) {
      estado = "danger"; icon = "warning";
    } else if (pct >= 60) {
      estado = "warning"; icon = "schedule";
    } else {
      estado = "ok"; icon = "verified";
    }

    const barPct   = Math.min(pct, 100);
    const label    = `SLA ${hours}h`;
    const textoSla = formatCountdown(remainSecs);

    aplicarEstadoSla(id, estado, label, textoSla, barPct, icon);

    const dateEl = document.getElementById("timer-date-" + id);
    if (dateEl) {
      const dd  = String(deadline.getDate()).padStart(2, "0");
      const mo  = String(deadline.getMonth() + 1).padStart(2, "0");
      const hh  = String(deadline.getHours()).padStart(2, "0");
      const mi  = String(deadline.getMinutes()).padStart(2, "0");
      dateEl.textContent = `Prazo: ${dd}/${mo} ${hh}:${mi}`;
      dateEl.title       = `Prazo SLA: ${dd}/${mo} ${hh}:${mi}`;
    }
  }

  function updateAllTimers() {
    document.querySelectorAll(".ticket-changed-cell").forEach((elem) => {
      const id        = elem.getAttribute("data-id");
      const createdAt = elem.getAttribute("data-criacao");
      const slaHours  = elem.getAttribute("data-sla-hours") || "24";
      const status    = (elem.getAttribute("data-status") || "").toLowerCase();

      if (statusEhFinalizado(status)) {
        aplicarEstadoSla(id, "done", `SLA ${slaHours}h`, "Concluído", 100, "check_circle");
        const dateEl = document.getElementById("timer-date-" + id);
        if (dateEl) dateEl.textContent = "";
        return;
      }

      updateTimerSla(id, createdAt, slaHours);
    });
  }

  function aplicarDensidadeChamados(density) {
    const lista = document.getElementById("listaChamados");
    const modo = density === "comfortable" ? "comfortable" : "compact";

    if (lista) {
      lista.classList.toggle("tickets-comfortable", modo === "comfortable");
      lista.classList.toggle("tickets-compact", modo === "compact");
    }

    document.querySelectorAll(".density-option").forEach((btn) => {
      btn.classList.toggle("active", btn.dataset.density === modo);
    });

    try {
      localStorage.setItem("chamadosGridDensity", modo);
    } catch (e) {
      // Preferência visual opcional.
    }
  }

  // =========================
  // Helper anexo / drag-and-drop
  // =========================
  const anexosPermitidos = ["pdf", "jpg", "jpeg", "png", "bmp", "webp"];
  const maxAnexoBytes = 10 * 1024 * 1024;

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

  function notifyAttachmentError(message) {
    if (typeof showToast === "function") {
      showToast(message, "error");
      return;
    }

    // fallback se showToast ainda não estiver disponível
    if (window.showToast) window.showToast(message, "error");
    else console.error("[validation]", message);
  }

  function validateAttachmentInput(input) {
    const file = input && input.files && input.files[0];
    if (!file) return true;

    const ext = (file.name.split(".").pop() || "").toLowerCase();
    if (!anexosPermitidos.includes(ext)) {
      notifyAttachmentError("Formato de anexo inválido. Use PDF, JPG, PNG, BMP ou WEBP.");
      input.value = "";
      return false;
    }

    if (file.size > maxAnexoBytes) {
      notifyAttachmentError("O anexo deve ter no máximo 10MB.");
      input.value = "";
      return false;
    }

    return true;
  }

  function setupAttachmentDropzone(zone) {
    const inputId = zone && zone.getAttribute("for");
    const input = inputId ? document.getElementById(inputId) : zone?.querySelector('input[type="file"]');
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

  window.updateFileName = function (input, ticketId) {
    const label = document.getElementById("chat-file-name-" + ticketId);
    if (!label) return;

    const file = input.files && input.files[0];
    label.textContent = file
      ? `${file.name} (${formatBytes(file.size)})`
      : "Nenhum arquivo selecionado";
  };

  // =========================
  // DOM READY
  // =========================
  document.addEventListener("DOMContentLoaded", function () {
    let density = "compact";
    try {
      density = localStorage.getItem("chamadosGridDensity") || "compact";
    } catch (e) {
      density = "compact";
    }

    aplicarDensidadeChamados(density);

    document.querySelectorAll(".density-option").forEach((btn) => {
      btn.addEventListener("click", function (event) {
        event.preventDefault();
        aplicarDensidadeChamados(this.dataset.density);
      });
    });

    document.querySelectorAll(".chat-dropzone").forEach(setupAttachmentDropzone);

    document.querySelectorAll('input[name="anexo_atualizacao"]').forEach(function (input) {
      input.addEventListener("change", function () {
        const form = input.closest(".form-chat-atualizacao");
        const ticketId = form ? form.dataset.ticket : null;

        validateAttachmentInput(input);
        if (ticketId) {
          window.updateFileName(input, ticketId);
        }
      });
    });
    document.querySelectorAll(".submenu-toggle").forEach(function (btn) {
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        btn.parentElement.classList.toggle("open");
      });
    });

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
        iconSidebar.textContent = sidebar.classList.contains("fixa")
          ? "close"
          : "chevron_right";
        updateBtnPosition();
      });

      sidebar.addEventListener("mouseenter", updateBtnPosition);
      sidebar.addEventListener("mouseleave", updateBtnPosition);
    }

    document.querySelectorAll(".ticket-row").forEach(function (row) {
      row.addEventListener("click", function (event) {
        if (event.target && event.target.type === "checkbox") return;

        if (
          event.target &&
          (
            event.target.closest(".submenu-status") ||
            event.target.closest(".detalheStatus") ||
            event.target.closest(".menu-status-item") ||
            event.target.closest(".submenu-urgencia") ||
            event.target.closest(".detalheUrgencia") ||
            event.target.closest(".menu-urgencia-item")
          )
        ) {
          return;
        }

        document.querySelectorAll(".card-detalhes-chamado").forEach(function (card) {
          card.style.display = "none";
        });

        const ticketId = row.getAttribute("data-ticket-id");
        const card = document.getElementById("detalhe-ticket-" + ticketId);

        if (card) {
          card.style.display = "block";
          const chatBox = card.querySelector(".historico-chat");
          if (chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
          }
        }

        const lista = document.getElementById("listaChamados");
        if (lista) {
          lista.style.display = "none";
        }
      });
    });

    window.fecharDetalhes = function (id) {
      const card = document.getElementById("detalhe-ticket-" + id);
      if (card) {
        card.style.display = "none";
      }

      const lista = document.getElementById("listaChamados");
      if (lista) {
        lista.style.display = "block";
      }
    };

    document.querySelectorAll(".btn-assumir-chamado[data-chamado-id]").forEach((card) => {
      card.addEventListener("click", (e) => {
        e.stopPropagation();

        const id = card.dataset.chamadoId;
        if (!id || id === "0") {
          showToast("ID do chamado não encontrado.", "error");
          return;
        }

        popupAssumirChamado(id);
      });
    });

    const modalOverlay = document.getElementById("modalAssumirOverlay");
    const modalClose = document.getElementById("modalAssumirClose");
    const modalCancelar = document.getElementById("modalAssumirCancelar");
    const modalConfirmar = document.getElementById("modalAssumirConfirmar");

    if (modalClose) {
      modalClose.addEventListener("click", fecharModalAssumir);
    }

    if (modalCancelar) {
      modalCancelar.addEventListener("click", fecharModalAssumir);
    }

    // Fechamento apenas pelo botão X e Cancelar — clique fora não fecha o modal.

    if (modalConfirmar) {
      modalConfirmar.addEventListener("click", async function () {
        if (!chamadoPendenteAssumir) return;

        modalConfirmar.disabled = true;
        modalConfirmar.textContent = "Assumindo...";

        try {
          const ok = await window.assumirChamado(chamadoPendenteAssumir);
          if (ok) {
            fecharModalAssumir();
          }
        } finally {
          modalConfirmar.disabled = false;
          modalConfirmar.textContent = "Sim, assumir";
        }
      });
    }

    const modalFecharOverlay = document.getElementById("modalFecharOverlay");
    const modalFecharClose = document.getElementById("modalFecharClose");
    const modalFecharCancelar = document.getElementById("modalFecharCancelar");
    const modalFecharConfirmar = document.getElementById("modalFecharConfirmar");

    if (modalFecharClose) {
      modalFecharClose.addEventListener("click", fecharModalFechamento);
    }

    if (modalFecharCancelar) {
      modalFecharCancelar.addEventListener("click", fecharModalFechamento);
    }

    // Fechamento apenas pelo botão X e Cancelar — clique fora não fecha o modal.

    if (modalFecharConfirmar) {
      modalFecharConfirmar.addEventListener("click", async function () {
        if (!ticketFecharAtual) return;

        modalFecharConfirmar.disabled = true;
        modalFecharConfirmar.textContent = "Finalizando...";

        try {
          await window.mudarStatus("fechado", ticketFecharAtual);
          fecharModalFechamento();
        } finally {
          modalFecharConfirmar.disabled = false;
          modalFecharConfirmar.textContent = "Sim, finalizar";
        }
      });
    }

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") {
        fecharModalAssumir();
        fecharModalFechamento();
      }
    });

    document.querySelectorAll(".form-chat-atualizacao").forEach(function (form) {
      form.addEventListener("submit", function (e) {
        const textarea = form.querySelector('textarea[name="mensagematualizacao"]');
        const fileInput = form.querySelector('input[name="anexo_atualizacao"]');
        const scheduleInput = form.querySelector('input[name="data_reagendamento"]');

        const mensagem = textarea ? textarea.value.trim() : "";
        const temArquivo = !!(fileInput && fileInput.files && fileInput.files.length > 0);
        const temAgendamento = !!(scheduleInput && scheduleInput.value.trim());

        if (fileInput && fileInput.files && fileInput.files.length > 0 && !validateAttachmentInput(fileInput)) {
          e.preventDefault();
          return;
        }

        if (!mensagem && !temArquivo && !temAgendamento) {
          e.preventDefault();
          showToast("Digite uma mensagem, selecione um arquivo ou defina um agendamento.", "error");
        }
      });
    });

    document.addEventListener("click", function (event) {
      if (!event.target.closest(".detalheStatus") && !event.target.closest(".submenu-status")) {
        document.querySelectorAll(".submenu-status").forEach((e) => {
          e.style.display = "none";
        });
      }

      if (!event.target.closest(".detalheUrgencia") && !event.target.closest(".submenu-urgencia")) {
        document.querySelectorAll(".submenu-urgencia").forEach((e) => {
          e.style.display = "none";
        });
      }
    });

    const params = new URLSearchParams(window.location.search);
    const ticketFromUrl = params.get("ticket");

    if (ticketFromUrl) {
      const card = document.getElementById(`detalhe-ticket-${ticketFromUrl}`);
      const lista = document.getElementById("listaChamados");

      if (card && lista) {
        document.querySelectorAll(".card-detalhes-chamado").forEach(function (c) {
          c.style.display = "none";
        });

        lista.style.display = "none";
        card.style.display = "block";

        const chatBox = card.querySelector(".historico-chat");
        if (chatBox) {
          chatBox.scrollTop = chatBox.scrollHeight;
        }
      }
    }

    updateAllTimers();
    setInterval(updateAllTimers, 60000);
  });
})();

/* =========================
   BADGE DE NOTIFICAÇÕES
========================= */
document.addEventListener("DOMContentLoaded", () => {
  const badge = document.getElementById("navNotifyBadge");
  const isNotifyPage = window.location.pathname.toLowerCase().includes("notify.php");

  async function loadUnreadCount() {
    if (!badge) return;

    try {
      const res = await fetch("includes/api/notificacoes/notifications_unread_count.php", {
        credentials: "same-origin",
        cache: "no-store",
      });

      const data = await res.json();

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

/* =========================
   FILTROS
========================= */
document.addEventListener("DOMContentLoaded", () => {
  const filtroBusca = document.getElementById("filtroBuscaChamado");
  const filtroStatus = document.getElementById("filtroStatusChamado");
  const filtroUrgencia = document.getElementById("filtroUrgenciaChamado");
  const filtroTipo = document.getElementById("filtroTipoChamado");
  const btnLimparFiltros = document.getElementById("btnLimparFiltrosChamados");

  // Navega para nova URL ao mudar filtros server-side (status).
  // Urgência e tipo continuam filtrando o DOM instantaneamente (dentro da página).
  function navegarComFiltro(paramName, valor) {
    const url = new URL(window.location.href);
    if (valor) {
      url.searchParams.set(paramName, valor);
    } else {
      url.searchParams.delete(paramName);
    }
    url.searchParams.set("page", "1"); // volta para página 1 ao mudar filtro
    window.location.href = url.toString();
  }

  function aplicarFiltrosChamados() {
    const busca = (filtroBusca?.value || "").trim().toLowerCase();
    const urgencia = (filtroUrgencia?.value || "").trim().toLowerCase();
    const tipo = (filtroTipo?.value || "").trim().toLowerCase();

    const rows = document.querySelectorAll(".ticket-row");

    rows.forEach((row) => {
      const assunto = (row.dataset.assunto || "").toLowerCase();
      const descricao = (row.dataset.descricao || "").toLowerCase();
      const motivo = (row.dataset.motivo || "").toLowerCase();
      const solicitante = (row.dataset.solicitante || "").toLowerCase();
      const email = (row.dataset.email || "").toLowerCase();
      const rowUrgencia = (row.dataset.urgencia || "").toLowerCase();
      const rowTipo = (row.dataset.tipo || "").toLowerCase();

      const bateBusca =
        !busca ||
        assunto.includes(busca) ||
        descricao.includes(busca) ||
        motivo.includes(busca) ||
        solicitante.includes(busca) ||
        email.includes(busca);

      const bateUrgencia = !urgencia || rowUrgencia === urgencia;
      const bateTipo = !tipo || rowTipo === tipo;

      row.style.display =
        bateBusca && bateUrgencia && bateTipo ? "flex" : "none";
    });
  }

  window.aplicarFiltrosChamados = aplicarFiltrosChamados;

  if (filtroBusca) {
    filtroBusca.addEventListener("input", aplicarFiltrosChamados);
  }

  // Status: filtro server-side → navega para nova URL
  if (filtroStatus) {
    filtroStatus.addEventListener("change", () => {
      navegarComFiltro("status", filtroStatus.value);
    });
  }

  if (filtroUrgencia) {
    filtroUrgencia.addEventListener("change", aplicarFiltrosChamados);
  }

  if (filtroTipo) {
    filtroTipo.addEventListener("change", aplicarFiltrosChamados);
  }

  if (btnLimparFiltros) {
    btnLimparFiltros.addEventListener("click", () => {
      if (filtroBusca) filtroBusca.value = "";
      if (filtroUrgencia) filtroUrgencia.value = "";
      if (filtroTipo) filtroTipo.value = "";
      // Status limpa via navegação (remove param da URL)
      navegarComFiltro("status", "");
    });
  }

  aplicarFiltrosChamados();
});

/* =========================
   ORDENAÇÃO
========================= */
document.addEventListener("DOMContentLoaded", () => {
  const urgenciaOrder = { urgente: 4, alta: 3, media: 2, normal: 2, baixa: 1 };
  const statusOrder   = { aberto: 4, atendimento: 3, aguardando: 2, agendado: 2, fechado: 1, resolvido: 1 };

  let sortField = null;
  let sortDir   = "desc";

  function getSortValue(row, field) {
    if (field === "nivel") {
      const v = (row.getAttribute("data-urgencia") || "").toLowerCase();
      return urgenciaOrder[v] ?? 0;
    }
    if (field === "status") {
      const v = (row.getAttribute("data-status") || "").toLowerCase();
      return statusOrder[v] ?? 0;
    }
    if (field === "tempo") {
      const cell = row.querySelector(".ticket-changed-cell");
      if (!cell) return 0;
      const d = cell.getAttribute("data-criacao");
      return d ? new Date(d.replace(" ", "T")).getTime() : 0;
    }
    return 0;
  }

  function aplicarOrdenacao(field) {
    const list = document.querySelector(".tickets-list");
    if (!list) return;

    if (sortField === field) {
      sortDir = sortDir === "asc" ? "desc" : "asc";
    } else {
      sortField = field;
      sortDir   = "desc";
    }

    document.querySelectorAll(".sort-header").forEach((h) => {
      h.classList.remove("sort-asc", "sort-desc");
      const arrow = h.querySelector(".sort-arrow");
      if (arrow) arrow.textContent = "unfold_more";
    });

    const activeHeader = document.querySelector(`.sort-header[data-sort="${field}"]`);
    if (activeHeader) {
      activeHeader.classList.add("sort-" + sortDir);
      const arrow = activeHeader.querySelector(".sort-arrow");
      if (arrow) arrow.textContent = sortDir === "asc" ? "arrow_upward" : "arrow_downward";
    }

    const rows = Array.from(list.querySelectorAll(".ticket-row"));
    rows.sort((a, b) => {
      const av = getSortValue(a, field);
      const bv = getSortValue(b, field);
      return sortDir === "asc" ? av - bv : bv - av;
    });

    rows.forEach((r) => list.appendChild(r));
  }

  document.querySelectorAll(".sort-header").forEach((h) => {
    h.addEventListener("click", () => aplicarOrdenacao(h.getAttribute("data-sort")));
  });
});

// ===========================
// REAGENDAMENTO
// ===========================
window.abrirReagendamento = function (ticketId) {
  const input = document.getElementById("reagendamento-input-" + ticketId);
  if (!input) return;

  document.querySelectorAll(".submenu-status").forEach((menu) => {
    menu.style.display = "none";
  });

  input.style.display = "block";
  input.focus();

  input.addEventListener("change", function () {
    confirmarReagendamento(ticketId);
  }, { once: true });
};

window.confirmarReagendamento = function (ticketId) {
  const input = document.getElementById("reagendamento-input-" + ticketId);
  const hidden = document.getElementById("data-reagendamento-" + ticketId);
  const label = document.getElementById("reagendamento-label-" + ticketId);

  if (!input || !input.value) return;

  const data = new Date(input.value);

  if (isNaN(data.getTime())) {
    showToast("Data inválida.", "error");
    return;
  }

  // salva no hidden (envio para backend)
  hidden.value = input.value;

  // formata para exibição
  const formatado = data.toLocaleString("pt-BR", {
    day: "2-digit",
    month: "2-digit",
    year: "2-digit",
    hour: "2-digit",
    minute: "2-digit"
  });
  console.log("[Agendamento] chamados.js: ", formatado);
  label.textContent = "📅 " + formatado;

  showToast("Reagendamento definido. Clique em Enviar para salvar.", "success");
};
