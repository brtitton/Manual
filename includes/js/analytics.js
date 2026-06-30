document.addEventListener("DOMContentLoaded", () => {
    const sidebar = document.querySelector(".sidebar");
    const toggleBtn = document.getElementById("sidebar-toggle");
    const toggleIcon = document.getElementById("sidebar-toggle-icon");
    const submenuItems = document.querySelectorAll(".has-submenu");
    const submenuToggles = document.querySelectorAll(".submenu-toggle");
    const chartCanvas = document.getElementById("chartChamadosPorDia");
    const chartComparativoMensal = document.getElementById("chartComparativoMensal");
    const chartTiposRecorrentes = document.getElementById("chartTiposRecorrentes");
    const accordionItems = document.querySelectorAll("[data-analytics-accordion]");

    /* =========================
       HELPERS DE COR — lê CSS variables para os gráficos acompanharem o tema
    ========================== */
    function getCSSVar(varName, fallback) {
        var val = getComputedStyle(document.documentElement).getPropertyValue(varName).trim();
        return val || fallback;
    }
    function hexToRgba(hex, alpha) {
        hex = hex.replace('#', '');
        if (hex.length === 3) hex = hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
        var r = parseInt(hex.substring(0, 2), 16);
        var g = parseInt(hex.substring(2, 4), 16);
        var b = parseInt(hex.substring(4, 6), 16);
        return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
    }
    // Cor primária do tema atual
    var C_PRIMARY     = getCSSVar('--custom-primary', '#2f86d3');
    var C_PRIMARY_BG  = hexToRgba(C_PRIMARY, 0.12);
    var C_PRIMARY_SM  = hexToRgba(C_PRIMARY, 0.10);
    // Cores semânticas (fechado = verde, tempo = laranja) — mantém sentido visual
    var C_GREEN       = '#16a34a';
    var C_GREEN_BG    = 'rgba(22, 163, 74, .08)';
    var C_ORANGE      = '#f97316';
    var C_ORANGE_BG   = 'rgba(249, 115, 22, .08)';

    const SIDEBAR_STORAGE_KEY = "analytics_sidebar_fixa";
    const SUBMENU_STORAGE_KEY = "analytics_submenu_open";
    const ACCORDION_STORAGE_KEY = "analytics_accordion_state_v3";

    /* =========================
       ACCORDIONS
    ========================== */
    function readAccordionState() {
        try {
            const raw = localStorage.getItem(ACCORDION_STORAGE_KEY);
            const parsed = raw ? JSON.parse(raw) : null;
            return parsed && typeof parsed === "object" ? parsed : null;
        } catch {
            return null;
        }
    }

    function writeAccordionState() {
        const state = {};
        accordionItems.forEach((item, index) => {
            const id = item.dataset.accordionId || `accordion-${index}`;
            state[id] = !item.classList.contains("is-collapsed");
        });
        localStorage.setItem(ACCORDION_STORAGE_KEY, JSON.stringify(state));
    }

    function defaultOpenAccordionIds() {
        return [];
    }

    function setAccordionOpen(item, isOpen) {
        const trigger = item.querySelector(".analytics-accordion-trigger");
        const content = item.querySelector(".analytics-accordion-content");
        if (!trigger || !content) return;
        item.classList.toggle("is-collapsed", !isOpen);
        trigger.setAttribute("aria-expanded", String(isOpen));
        content.hidden = !isOpen;
    }

    const savedAccordionState = readAccordionState();
    const defaultOpenIds = defaultOpenAccordionIds();

    accordionItems.forEach((item) => {
        const trigger = item.querySelector(".analytics-accordion-trigger");
        const content = item.querySelector(".analytics-accordion-content");
        if (!trigger || !content) return;
        const id = item.dataset.accordionId || "";
        const shouldOpen = savedAccordionState
            ? savedAccordionState[id] === true
            : defaultOpenIds.includes(id);

        setAccordionOpen(item, shouldOpen);

        trigger.addEventListener("click", () => {
            const willOpen = item.classList.contains("is-collapsed");
            setAccordionOpen(item, willOpen);
            writeAccordionState();
        });
    });

    /* =========================
       SIDEBAR FIXA / EXPANDIDA
    ========================== */
    function updateToggleButton() {
        if (!sidebar || !toggleBtn) return;

        const expandedByHover = sidebar.matches(":hover");
        const expandedByFixed = sidebar.classList.contains("fixa");

        if (expandedByHover || expandedByFixed) {
            toggleBtn.classList.add("expanded");
        } else {
            toggleBtn.classList.remove("expanded");
        }

        if (toggleIcon) {
            toggleIcon.textContent = expandedByFixed ? "close" : "chevron_right";
        }
    }

    function applySavedSidebarState() {
        if (!sidebar) return;

        const isFixed = localStorage.getItem(SIDEBAR_STORAGE_KEY) === "true";

        if (isFixed) {
            sidebar.classList.add("fixa");
        } else {
            sidebar.classList.remove("fixa");
        }

        updateToggleButton();
    }

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener("click", () => {
            sidebar.classList.toggle("fixa");

            const isFixed = sidebar.classList.contains("fixa");
            localStorage.setItem(SIDEBAR_STORAGE_KEY, String(isFixed));

            updateToggleButton();
        });

        sidebar.addEventListener("mouseenter", updateToggleButton);
        sidebar.addEventListener("mouseleave", updateToggleButton);
    }

    applySavedSidebarState();

    /* =========================
       SUBMENU
    ========================== */
    function closeAllSubmenus() {
        submenuItems.forEach((item) => item.classList.remove("open"));
    }

    function saveOpenSubmenu(index) {
        localStorage.setItem(SUBMENU_STORAGE_KEY, String(index));
    }

    function clearOpenSubmenu() {
        localStorage.removeItem(SUBMENU_STORAGE_KEY);
    }

    function openSubmenuByIndex(index) {
        if (index === null || index === undefined || index === "") return;

        const numericIndex = Number(index);
        if (Number.isNaN(numericIndex) || !submenuItems[numericIndex]) return;

        submenuItems[numericIndex].classList.add("open");
    }

    submenuToggles.forEach((btn, index) => {
        btn.addEventListener("click", (e) => {
            e.preventDefault();

            const parent = btn.parentElement;
            const willOpen = !parent.classList.contains("open");

            closeAllSubmenus();

            if (willOpen) {
                parent.classList.add("open");
                saveOpenSubmenu(index);
            } else {
                clearOpenSubmenu();
            }
        });
    });

    const savedOpenSubmenu = localStorage.getItem(SUBMENU_STORAGE_KEY);
    openSubmenuByIndex(savedOpenSubmenu);

    /* =========================
       GRÁFICO: CHAMADOS POR DIA
    ========================== */
    if (
        chartCanvas &&
        typeof Chart !== "undefined" &&
        typeof chamadosPorDiaLabels !== "undefined" &&
        typeof chamadosPorDiaValores !== "undefined" &&
        Array.isArray(chamadosPorDiaLabels) &&
        Array.isArray(chamadosPorDiaValores) &&
        chamadosPorDiaLabels.length > 0 &&
        chamadosPorDiaValores.length > 0
    ) {
        new Chart(chartCanvas, {
            type: "line",
            data: {
                labels: chamadosPorDiaLabels,
                datasets: [
                    {
                        label: "Chamados por dia",
                        data: chamadosPorDiaValores,
                        borderColor: C_PRIMARY,
                        backgroundColor: C_PRIMARY_BG,
                        borderWidth: 3,
                        fill: true,
                        tension: 0.35,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: C_PRIMARY
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: "index",
                    intersect: false
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        backgroundColor: "#111827",
                        titleColor: "#ffffff",
                        bodyColor: "#ffffff",
                        padding: 10,
                        displayColors: false
                    }
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: "#6b7280"
                        }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            color: "#6b7280"
                        },
                        grid: {
                            color: "rgba(148, 163, 184, 0.15)"
                        }
                    }
                }
            }
        });
    }

    if (
        chartComparativoMensal &&
        typeof Chart !== "undefined" &&
        typeof comparativoMensalLabels !== "undefined" &&
        Array.isArray(comparativoMensalLabels) &&
        comparativoMensalLabels.length > 0
    ) {
        new Chart(chartComparativoMensal, {
            type: "line",
            data: {
                labels: comparativoMensalLabels,
                datasets: [
                    {
                        label: "Abertos",
                        data: comparativoMensalAbertos,
                        borderColor: C_PRIMARY,
                        backgroundColor: C_PRIMARY_SM,
                        borderWidth: 3,
                        tension: .35,
                        fill: true
                    },
                    {
                        label: "Fechados",
                        data: comparativoMensalFechados,
                        borderColor: C_GREEN,
                        backgroundColor: C_GREEN_BG,
                        borderWidth: 3,
                        tension: .35,
                        fill: true
                    },
                    {
                        label: "Tempo médio (h)",
                        data: comparativoMensalTempoMedio,
                        borderColor: C_ORANGE,
                        backgroundColor: C_ORANGE_BG,
                        borderWidth: 2,
                        tension: .35,
                        yAxisID: "y1"
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: "index", intersect: false },
                plugins: {
                    legend: { position: "bottom" },
                    tooltip: {
                        backgroundColor: "#111827",
                        titleColor: "#fff",
                        bodyColor: "#fff"
                    }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    y1: {
                        beginAtZero: true,
                        position: "right",
                        grid: { drawOnChartArea: false },
                        ticks: { callback: (value) => `${value}h` }
                    }
                }
            }
        });
    }

    if (
        chartTiposRecorrentes &&
        typeof Chart !== "undefined" &&
        typeof tiposRecorrentesLabels !== "undefined" &&
        typeof tiposRecorrentesValores !== "undefined" &&
        tiposRecorrentesLabels.length > 0
    ) {
        new Chart(chartTiposRecorrentes, {
            type: "bar",
            data: {
                labels: tiposRecorrentesLabels,
                datasets: [{
                    label: "Chamados",
                    data: tiposRecorrentesValores,
                    backgroundColor: C_PRIMARY,
                    borderRadius: 8
                }]
            },
            options: {
                indexAxis: "y",
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: "#111827",
                        titleColor: "#fff",
                        bodyColor: "#fff"
                    }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } },
                    y: { grid: { display: false } }
                }
            }
        });
    }

    /* =========================
       AJUSTE FINAL
    ========================== */
    window.addEventListener("resize", updateToggleButton);
    updateToggleButton();
});
