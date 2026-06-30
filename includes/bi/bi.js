(function () {
    "use strict";

    const el = {
        tabela: document.getElementById("biTabela"),
        busca: document.getElementById("biBusca"),
        dataInicio: document.getElementById("dataInicio"),
        dataFim: document.getElementById("dataFim"),
        status: document.getElementById("statusSelect"),
        tecnico: document.getElementById("tecnicoSelect"),
        resultado: document.getElementById("biResultado"),
        empty: document.getElementById("biEmptyState"),
        total: document.getElementById("biTotalRegistros"),
        periodo: document.getElementById("biPeriodoResumo"),
        ultimaConsulta: document.getElementById("biUltimaConsulta"),
        btnBuscar: document.getElementById("btnBiBuscar"),
        btnExcel: document.getElementById("btnBiExcel"),
        btnLimpar: document.getElementById("btnBiLimpar"),
        card: document.getElementById("extracaoDados")
    };

    if (!el.resultado) return;

    let datasets = [];
    let currentMeta = null;

    function escapeHtml(value) {
        return String(value ?? "").replace(/[&<>"']/g, (m) => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        }[m]));
    }

    async function fetchJson(url) {
        const response = await fetch(url, {
            credentials: "same-origin",
            cache: "no-store"
        });

        const text = await response.text();
        let data;

        try {
            data = JSON.parse(text);
        } catch {
            throw new Error("Resposta inválida do servidor.");
        }

        if (!response.ok || data.success === false) {
            throw new Error(data.message || "Erro ao consultar dados.");
        }

        return data;
    }

    function buildParams() {
        const params = new URLSearchParams();
        const tabela = el.tabela?.value || "chamados";
        const meta = getSelectedDataset()?.meta || currentMeta || {};

        params.append("tabela", tabela);
        params.append("busca", el.busca?.value.trim() || "");
        params.append("data_inicio", el.dataInicio?.value || "");
        params.append("data_fim", el.dataFim?.value || "");

        if (meta.default_date_column) {
            params.append("date_column", meta.default_date_column);
        }

        if (meta.supports_status) {
            params.append("status", el.status?.value || "");
        }

        if (meta.supports_tecnico) {
            params.append("tecnico", el.tecnico?.value || "");
        }

        return params;
    }

    function setLoading(isLoading) {
        el.card?.classList.toggle("bi-loading", isLoading);
        if (el.btnBuscar) el.btnBuscar.disabled = isLoading;
        if (el.btnExcel) el.btnExcel.disabled = isLoading;
    }

    function setEmpty(message, icon = "manage_search") {
        el.resultado.innerHTML = "";
        if (el.empty) {
            el.empty.style.display = "flex";
            el.empty.innerHTML = `
                <span class="material-icons">${escapeHtml(icon)}</span>
                <p>${escapeHtml(message)}</p>
            `;
        }
    }

    function updateSummary(total) {
        if (el.total) el.total.textContent = String(total);

        const inicio = el.dataInicio?.value || "";
        const fim = el.dataFim?.value || "";
        if (el.periodo) {
            el.periodo.textContent = inicio || fim
                ? `${inicio || "início"} até ${fim || "hoje"}`
                : "Todos";
        }

        if (el.ultimaConsulta) {
            el.ultimaConsulta.textContent = new Date().toLocaleString("pt-BR", {
                day: "2-digit",
                month: "2-digit",
                hour: "2-digit",
                minute: "2-digit"
            });
        }
    }

    function getSelectedDataset() {
        const selected = el.tabela?.value || "";
        return datasets.find((item) => item.value === selected) || null;
    }

    function setFieldVisible(field, isVisible) {
        const wrapper = field?.closest("label");
        if (!wrapper) return;

        wrapper.style.display = isVisible ? "" : "none";
        field.disabled = !isVisible;
        if (!isVisible) field.value = "";
    }

    function applyDatasetMeta() {
        const dataset = getSelectedDataset();
        currentMeta = dataset?.meta || null;

        const isChamados = dataset?.value === "chamados";
        const tableLabel = dataset?.label || "selecionada";

        if (el.busca) {
            el.busca.placeholder = isChamados
                ? "ID, assunto, solicitante, e-mail ou motivo"
                : `Buscar em ${tableLabel.toLowerCase()}`;
        }

        setFieldVisible(el.status, Boolean(currentMeta?.supports_status));
        setFieldVisible(el.tecnico, Boolean(currentMeta?.supports_tecnico));
    }

    function renderTable(rows) {
        if (!rows.length) {
            updateSummary(0);
            setEmpty("Nenhum resultado encontrado para os filtros informados.", "search_off");
            return;
        }

        if (el.empty) el.empty.style.display = "none";

        const keys = Object.keys(rows[0]);
        const thead = `
            <thead>
                <tr>${keys.map((key) => `<th>${escapeHtml(key)}</th>`).join("")}</tr>
            </thead>
        `;

        const tbody = `
            <tbody>
                ${rows.map((row) => `
                    <tr>
                        ${keys.map((key) => `<td>${escapeHtml(row[key])}</td>`).join("")}
                    </tr>
                `).join("")}
            </tbody>
        `;

        el.resultado.innerHTML = thead + tbody;
        updateSummary(rows.length);
    }

    async function carregarTabelas() {
        if (!el.tabela) return;

        const data = await fetchJson("includes/bi/tabelas.php");
        datasets = data.datasets || [];

        el.tabela.innerHTML = datasets.map((item) => (
            `<option value="${escapeHtml(item.value)}">${escapeHtml(item.label)}</option>`
        )).join("");

        if (datasets.some((item) => item.value === "chamados")) {
            el.tabela.value = "chamados";
        }

        applyDatasetMeta();
    }

    async function carregarFiltros() {
        const tabela = el.tabela?.value || "chamados";
        const data = await fetchJson(`includes/bi/filtros.php?tabela=${encodeURIComponent(tabela)}`);

        currentMeta = data.meta || getSelectedDataset()?.meta || currentMeta;

        if (el.status) {
            el.status.innerHTML = `<option value="">Todos os status</option>` +
                (data.status || []).map((status) => (
                    `<option value="${escapeHtml(status)}">${escapeHtml(status)}</option>`
                )).join("");
        }

        if (el.tecnico) {
            el.tecnico.innerHTML = `<option value="">Todos os técnicos</option>` +
                (data.tecnicos || []).map((tecnico) => (
                    `<option value="${escapeHtml(tecnico.id)}">${escapeHtml(tecnico.nome)}</option>`
                )).join("");
        }

        applyDatasetMeta();
    }

    async function biBuscar() {
        setLoading(true);
        setEmpty("Consultando dados...", "hourglass_top");

        try {
            const data = await fetchJson(`includes/bi/api.php?${buildParams().toString()}`);
            renderTable(data.data || []);
        } catch (error) {
            console.error(error);
            updateSummary(0);
            setEmpty(error.message || "Erro ao consultar dados.", "error");
        } finally {
            setLoading(false);
        }
    }

    function biExcel() {
        const params = buildParams();
        window.open(`includes/bi/export_excel.php?${params.toString()}`, "_blank", "noopener");
    }

    function limparFiltros(resetResult = true) {
        if (el.busca) el.busca.value = "";
        if (el.dataInicio) el.dataInicio.value = "";
        if (el.dataFim) el.dataFim.value = "";
        if (el.status) el.status.value = "";
        if (el.tecnico) el.tecnico.value = "";
        if (resetResult) {
            updateSummary(0);
            setEmpty("Use os filtros acima para consultar os dados.");
        }
    }

    el.btnBuscar?.addEventListener("click", biBuscar);
    el.btnExcel?.addEventListener("click", biExcel);
    el.btnLimpar?.addEventListener("click", limparFiltros);
    el.tabela?.addEventListener("change", async () => {
        applyDatasetMeta();
        limparFiltros(false);
        updateSummary(0);
        setEmpty("Use os filtros acima para consultar os dados.");

        try {
            await carregarFiltros();
        } catch (error) {
            console.error(error);
            setEmpty("Não foi possível carregar os filtros da tabela selecionada.", "error");
        }
    });

    [el.busca, el.dataInicio, el.dataFim].forEach((input) => {
        input?.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                biBuscar();
            }
        });
    });

    carregarTabelas()
        .then(carregarFiltros)
        .then(() => setEmpty("Use os filtros acima para consultar os dados."))
        .catch((error) => {
            console.error(error);
            setEmpty("Não foi possível carregar os filtros da extração.", "error");
        });

    window.biBuscar = biBuscar;
    window.biExcel = biExcel;
})();
