document.addEventListener("DOMContentLoaded", () => {
    console.log("SIDEBAR JS CARREGADO");

    /* =========================
       SUBMENU SIDEBAR
    ========================== */
    document.querySelectorAll(".submenu-toggle").forEach((btn) => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();
            btn.parentElement.classList.toggle("open");
        });
    });

    /* =========================
       BOTÃO FIXAR / EXPANDIR SIDEBAR
    ========================== */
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
            toggleIcon.textContent = sidebar.classList.contains("fixa")
                ? "close"
                : "chevron_right";

            updateBtnPosition();
        });

        sidebar.addEventListener("mouseenter", updateBtnPosition);
        sidebar.addEventListener("mouseleave", updateBtnPosition);

        updateBtnPosition();
    }
});

document.addEventListener("DOMContentLoaded", () => {
    const modal = document.getElementById("notifyModal");
    const backdrop = document.getElementById("notifyModalBackdrop");
    const closeBtn = document.getElementById("notifyModalClose");

    const modalTitle = document.getElementById("notifyModalTitle");
    const modalMeta = document.getElementById("notifyModalMeta");
    const modalTipo = document.getElementById("notifyModalTipo");
    const modalStatus = document.getElementById("notifyModalStatus");
    const modalPrioridade = document.getElementById("notifyModalPrioridade");
    const modalMessage = document.getElementById("notifyModalMessage");
    const modalImageWrap = document.getElementById("notifyModalImageWrap");
    const modalImage = document.getElementById("notifyModalImage");

    const btnMarkRead = document.getElementById("notifyModalMarkRead");
    const btnGoTicket = document.getElementById("notifyModalGoTicket");
    const btnConfirm = document.getElementById("notifyModalConfirm");

    function openModal() {
        modal?.classList.add("is-open");
        backdrop?.classList.add("is-open");
        document.body.classList.add("modal-open");
        modal?.setAttribute("aria-hidden", "false");
    }

    function closeModal() {
        modal?.classList.remove("is-open");
        backdrop?.classList.remove("is-open");
        document.body.classList.remove("modal-open");
        modal?.setAttribute("aria-hidden", "true");
    }

    function escapeHtml(str) {
        return String(str ?? "")
            .replaceAll("&", "&amp;")
            .replaceAll("<", "&lt;")
            .replaceAll(">", "&gt;")
            .replaceAll('"', "&quot;")
            .replaceAll("'", "&#039;");
    }

    function getTipoClass(tipo) {
        const t = String(tipo || "").toLowerCase();

        if (t === "chamado") return "chamado";
        if (t === "usuário" || t === "usuario") return "usuario";
        if (t === "acesso") return "acesso";
        return "sistema";
    }

    function getStatusConfig(status) {
        const s = String(status || "").toLowerCase();

        if (s === "nao_lida") {
            return { text: "Não lida", className: "nao-lida" };
        }

        return { text: "Lida", className: "lida" };
    }

    function getPrioridadeClass(prioridade) {
        const p = String(prioridade || "").toLowerCase();

        if (p === "alta") return "alta";
        if (p === "baixa") return "baixa";
        return "media";
    }

    function formatarDataHistorico(data) {
        if (!data) return "";

        const raw = String(data).trim();

        if (/^\d{2}\/\d{2}\/\d{4}/.test(raw)) {
            return raw;
        }

        const dt = new Date(raw.replace(" ", "T"));
        if (isNaN(dt.getTime())) {
            return raw;
        }

        const dia = String(dt.getDate()).padStart(2, "0");
        const mes = String(dt.getMonth() + 1).padStart(2, "0");
        const ano = dt.getFullYear();
        const hora = String(dt.getHours()).padStart(2, "0");
        const min = String(dt.getMinutes()).padStart(2, "0");

        return `${dia}/${mes}/${ano} ${hora}:${min}`;
    }

    async function carregarHistoricoTicket(ticketId, mensagemFallback) {
        if (!modalMessage) return;

        if (!ticketId) {
            modalMessage.innerHTML = `<p>${escapeHtml(mensagemFallback || "-")}</p>`;
            return;
        }

        modalMessage.innerHTML = `<p>Carregando histórico...</p>`;

        try {
            const response = await fetch(
                `includes/api/chamados/get_ticket_history.php?ticket_id=${encodeURIComponent(ticketId)}`,
                {
                    method: "GET",
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            const data = await response.json();

            if (!Array.isArray(data) || data.length === 0) {
                modalMessage.innerHTML = `<p>${escapeHtml(mensagemFallback || "-")}</p>`;
                return;
            }

            let html = `<div class="notify-chat-history">`;

            data.forEach((item) => {

                const autorOriginal = item.autor || "Sistema";
                const isSystem = String(autorOriginal).toLowerCase() === "sistema";

                // 🚫 ignora mensagens de técnico/usuário
                if (!isSystem) return;

                const autor = "Sistema";

                const mensagem = escapeHtml(item.mensagem || "");
                const dataFmt = escapeHtml(formatarDataHistorico(item.data || item.created_at || ""));
                const autorClass = "system";

                html += `
                    <div class="notify-chat-msg ${autorClass}">
                        <div class="notify-chat-msg-header">
                            <strong>${autor}</strong>
                            <span class="notify-chat-msg-date">${dataFmt}</span>
                        </div>
                        <div class="notify-chat-msg-body">
                            ${mensagem.replace(/\n/g, "<br>")}
                        </div>
                    </div>
                `;
            });

            html += `</div>`;
            modalMessage.innerHTML = html;

        } catch (error) {
            console.error("Erro ao carregar histórico do ticket:", error);
            modalMessage.innerHTML = `<p>${escapeHtml(mensagemFallback || "-")}</p>`;
        }
    }

    document.querySelectorAll(".btn-open-notify").forEach((btn) => {
        btn.addEventListener("click", async (e) => {
            e.preventDefault();

            const id = btn.dataset.id || "";
            const tipo = btn.dataset.tipo || "Sistema";
            const titulo = btn.dataset.titulo || "Notificação";
            const mensagem = btn.dataset.mensagem || "";
            const data = btn.dataset.data || "-";
            const status = btn.dataset.status || "lida";
            const prioridade = btn.dataset.prioridade || "media";
            const ticketId = btn.dataset.ticketId || "";
            const image = btn.dataset.image || "";

            modalTitle.textContent = titulo;
            modalMeta.textContent = `Tipo: ${tipo} • Data: ${data} • ID: #${id}`;

            modalTipo.textContent = tipo;
            modalTipo.className = `badge-tipo ${getTipoClass(tipo)}`;

            const statusCfg = getStatusConfig(status);
            modalStatus.textContent = statusCfg.text;
            modalStatus.className = `badge-status ${statusCfg.className}`;

            modalPrioridade.textContent = prioridade.charAt(0).toUpperCase() + prioridade.slice(1);
            modalPrioridade.className = `badge-prioridade ${getPrioridadeClass(prioridade)}`;

            if (image) {
                modalImage.src = image;
                modalImageWrap.style.display = "block";
            } else {
                modalImage.src = "";
                modalImageWrap.style.display = "none";
            }

            if (ticketId && ticketId !== "null" && ticketId !== "") {
                btnGoTicket.style.display = "inline-flex";
                btnGoTicket.onclick = () => {
                    window.location.href = `chamados.php?ticket=${encodeURIComponent(ticketId)}`;
                };
            } else {
                btnGoTicket.style.display = "none";
                btnGoTicket.onclick = null;
            }

            if (String(status).toLowerCase() === "nao_lida") {
                btnMarkRead.style.display = "inline-flex";
            } else {
                btnMarkRead.style.display = "none";
            }

            if (String(status).toLowerCase() === "aguardando_confirmacao") {
                btnConfirm.style.display = "inline-flex";
            } else {
                btnConfirm.style.display = "none";
            }

            btnMarkRead.onclick = () => {
                if (window.showToast) window.showToast(`Notificação #${id} marcada como lida`, 'success');
            };

            btnConfirm.onclick = () => {
                if (window.showToast) window.showToast(`Abrindo ação da notificação #${id}`, 'info');
            };

            openModal();
            await carregarHistoricoTicket(ticketId, mensagem);
        });
    });

    closeBtn?.addEventListener("click", closeModal);
    backdrop?.addEventListener("click", closeModal);

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && modal?.classList.contains("is-open")) {
            closeModal();
        }
    });
});

document.addEventListener("click", async function (e) {
    const deleteBtn = e.target.closest(".btn-delete-notify");
    if (!deleteBtn) return;

    e.preventDefault();

    const notificationId = deleteBtn.dataset.id;
    if (!notificationId) return;

    const row = deleteBtn.closest("tr");
    if (!row) return;

    const confirmed = await confirmDialog({
        type: 'warning',
        title: 'Excluir notificação',
        message: 'Deseja realmente excluir esta notificação?',
        details: 'Esta ação não poderá ser desfeita.',
        confirmText: 'Sim, excluir',
        cancelText: 'Cancelar'
    });

    if (!confirmed) return;

    deleteBtn.style.pointerEvents = "none";
    deleteBtn.style.opacity = "0.6";

    try {
        const formData = new URLSearchParams();
        formData.append("id", notificationId);

        const response = await fetch("includes/api/notificacoes/notification_delete.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
                "X-CSRF-Token": window.CSRF_TOKEN || ""
            },
            body: formData.toString(),
            credentials: "same-origin"
        });

        const data = await response.json();

        if (!data.success) {
            if (window.showToast) window.showToast(data.message || "Não foi possível excluir a notificação.", 'error');
            deleteBtn.style.pointerEvents = "";
            deleteBtn.style.opacity = "";
            return;
        }

        row.remove();
        updateNotificationSummaryAfterDelete(row);

        const tbody = document.querySelector(".notifications-table tbody");
        if (tbody && !tbody.querySelector("tr")) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="empty-state">
                            <span class="material-icons">notifications_off</span>
                            <p>Nenhuma notificação encontrada.</p>
                        </div>
                    </td>
                </tr>
            `;
        }

    } catch (error) {
        console.error("Erro ao excluir notificação:", error);
        if (window.showToast) window.showToast("Erro ao excluir notificação.", 'error');
        deleteBtn.style.pointerEvents = "";
        deleteBtn.style.opacity = "";
    }
});

function updateNotificationSummaryAfterDelete(row) {
    const status = row.dataset.status || "";

    const totalEl = document.querySelectorAll(".summary-card strong")[0];
    const naoLidasEl = document.querySelectorAll(".summary-card strong")[1];
    const lidasEl = document.querySelectorAll(".summary-card strong")[2];

    if (totalEl) {
        const total = parseInt(totalEl.textContent, 10) || 0;
        totalEl.textContent = Math.max(0, total - 1);
    }

    if (status === "nao_lida" && naoLidasEl) {
        const naoLidas = parseInt(naoLidasEl.textContent, 10) || 0;
        naoLidasEl.textContent = Math.max(0, naoLidas - 1);
    }

    if (status === "lida" && lidasEl) {
        const lidas = parseInt(lidasEl.textContent, 10) || 0;
        lidasEl.textContent = Math.max(0, lidas - 1);
    }
}
