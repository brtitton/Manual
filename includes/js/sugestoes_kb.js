(function () {

    "use strict";

    let debounceTimer = null;
    let sugestoesAtuais = [];
    let gridAberta = false;

    /*
    ==========================================
    HELPERS
    ==========================================
    */

    function escapeHtml(str) {

        return String(str ?? "")
            .replaceAll("&", "&amp;")
            .replaceAll("<", "&lt;")
            .replaceAll(">", "&gt;")
            .replaceAll('"', "&quot;")
            .replaceAll("'", "&#039;");
    }

    async function fetchJsonOrThrow(url) {

        const resp = await fetch(url, {
            credentials: "same-origin",
            cache: "no-store"
        });

        const text = await resp.text();

        console.log("[KB sugestões]", url, resp.status);

        if (!resp.ok) {
            throw new Error("HTTP " + resp.status);
        }

        if (text.trim().startsWith("<")) {
            throw new Error("Resposta inválida do servidor");
        }

        return JSON.parse(text);
    }

    /*
    ==========================================
    DRAWER KB
    ==========================================
    */

    function abrirDrawerKB() {

        const overlay = document.getElementById("kbOverlay");
        const drawer  = document.getElementById("kbDrawer");

        if (overlay) {
            overlay.classList.add("active");
        }

        if (drawer) {
            aplicarLarguraDrawerKB();
            drawer.classList.add("active");
        }
    }

    function fecharDrawerKB() {

        const overlay = document.getElementById("kbOverlay");
        const drawer  = document.getElementById("kbDrawer");
        const content = document.getElementById("kbDrawerContent");

        if (overlay) {
            overlay.classList.remove("active");
        }

        if (drawer) {
            drawer.classList.remove("active");
        }

        setTimeout(() => {

            if (content) {
                content.innerHTML = "";
            }

        }, 200);
    }

    function limitesDrawerKB() {
        const viewport = window.innerWidth || document.documentElement.clientWidth || 1024;
        return {
            min: Math.min(420, Math.max(320, viewport - 24)),
            max: Math.max(420, Math.floor(viewport * 0.92)),
            defaultWidth: Math.min(820, Math.floor(viewport * 0.95))
        };
    }

    function larguraDrawerSalvaKB() {
        try {
            return parseInt(localStorage.getItem("kbDrawerWidth") || "", 10);
        } catch (e) {
            return NaN;
        }
    }

    function aplicarLarguraDrawerKB(width) {
        const drawer = document.getElementById("kbDrawer");
        if (!drawer) return;

        const limits = limitesDrawerKB();
        let nextWidth = Number.isFinite(width) ? width : larguraDrawerSalvaKB();
        if (!Number.isFinite(nextWidth)) {
            nextWidth = limits.defaultWidth;
        }
        nextWidth = Math.max(limits.min, Math.min(limits.max, nextWidth));

        drawer.style.width = `${nextWidth}px`;
        drawer.style.maxWidth = "95vw";
    }

    function configurarResizeDrawerKB() {
        const drawer = document.getElementById("kbDrawer");
        const resizer = document.getElementById("kbDrawerResizer");
        if (!drawer || !resizer) return;

        let resizing = false;

        function onPointerMove(event) {
            if (!resizing) return;
            const limits = limitesDrawerKB();
            const width = Math.max(limits.min, Math.min(limits.max, window.innerWidth - event.clientX));
            aplicarLarguraDrawerKB(width);
        }

        function onPointerUp() {
            if (!resizing) return;
            resizing = false;
            drawer.classList.remove("is-resizing");
            document.body.style.cursor = "";
            const width = Math.round(drawer.getBoundingClientRect().width);
            try {
                localStorage.setItem("kbDrawerWidth", String(width));
            } catch (e) {}
            window.removeEventListener("pointermove", onPointerMove);
            window.removeEventListener("pointerup", onPointerUp);
        }

        resizer.addEventListener("pointerdown", function (event) {
            if (window.innerWidth <= 720) return;
            event.preventDefault();
            resizing = true;
            drawer.classList.add("is-resizing");
            document.body.style.cursor = "ew-resize";
            window.addEventListener("pointermove", onPointerMove);
            window.addEventListener("pointerup", onPointerUp);
        });

        window.addEventListener("resize", function () {
            aplicarLarguraDrawerKB();
        });

        aplicarLarguraDrawerKB();
    }

    async function abrirArtigoKB(id) {

        try {

            abrirDrawerKB();

            const content = document.getElementById("kbDrawerContent");

            if (content) {

                content.innerHTML = `
                    <div class="kb-loading">
                        <span class="material-symbols-outlined spin">
                            progress_activity
                        </span>

                        <p>Carregando artigo...</p>
                    </div>
                `;
            }

            const response = await fetch(
                "includes/api/kb/sugestoes_chamado.php?artigo_id=" + id,
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            if (!response.ok) {
                throw new Error("Erro HTTP " + response.status);
            }

            const html = await response.text();

            if (content) {
                content.innerHTML = html;
            }

        } catch (err) {

            console.error(err);

            const content = document.getElementById("kbDrawerContent");

            if (content) {

                content.innerHTML = `
                    <div class="kb-box kb-erro">

                        <span class="material-symbols-outlined">
                            error
                        </span>

                        <div>

                            <strong>
                                Erro ao carregar artigo
                            </strong>

                            <p>
                                ${escapeHtml(err.message)}
                            </p>

                        </div>

                    </div>
                `;
            }
        }
    }

    /*
    ==========================================
    RENDER GRID
    ==========================================
    */

    function renderGridArtigos(lista) {
        if (!Array.isArray(lista) || !lista.length) {
            return "";
        }

        let html = `
            <div class="kb-openticket-grid">
                <div class="kb-openticket-grid-header">
                    <span>Artigo</span>
                    <span>Título</span>
                    <span>Status</span>
                </div>

                <div class="kb-openticket-grid-list">
        `;

        lista.forEach(item => {
            html += `
                <button
                    type="button"
                    class="kb-openticket-row"
                    data-kb-artigo-id="${escapeHtml(item.id)}"
                >
                    <span class="kb-openticket-article">
                        <strong>${escapeHtml(item.categoria || "Gestão do Conhecimento")}</strong>
                        <small>${escapeHtml((item.descricao || "").substring(0, 80))}</small>
                    </span>

                    <span class="kb-openticket-title">
                        ${escapeHtml(item.titulo || "")}
                    </span>

                    <span class="kb-openticket-status">
                        <span>ATIVO</span>
                    </span>
                </button>
            `;
        });

        html += `
                </div>
            </div>
            `;

        return html;
    }

    function renderSugestoes(lista) {

        const container = document.getElementById("kbSugestoes");

        if (!container) return;

        sugestoesAtuais = Array.isArray(lista) ? lista : [];

        const total = sugestoesAtuais.length;
        const temArtigos = total > 0;

        if (!temArtigos) {
            gridAberta = false;
        }

        container.innerHTML = `
            <div class="kb-openticket-panel">
                <button
                    type="button"
                    id="btnKbSugestoes"
                    class="kb-openticket-button ${temArtigos ? "has-results" : "is-disabled"}"
                    ${temArtigos ? "" : "disabled"}
                >
                    <span class="material-symbols-outlined">school</span>
                    <span>Gestão do Conhecimento</span>
                    <strong>${temArtigos ? total : "0"}</strong>
                </button>

                <div class="kb-openticket-hint">
                    ${
                        temArtigos
                            ? "Artigos encontrados para esta solicitação. Clique no botão para consultar."
                            : "Nenhum artigo encontrado para esta solicitação."
                    }
                </div>

                <div id="kbSugestoesGrid" class="${gridAberta && temArtigos ? "" : "is-hidden"}">
                    ${gridAberta && temArtigos ? renderGridArtigos(sugestoesAtuais) : ""}
                </div>
            </div>
        `;
    }

    function toggleGridSugestoes() {
        if (!sugestoesAtuais.length) return;

        gridAberta = !gridAberta;
        renderSugestoes(sugestoesAtuais);
    }

    /*
    ==========================================
    BUSCAR SUGESTÕES
    ==========================================
    */

    async function carregarSugestoesKB() {

        const motivo = document.getElementById("motivo");
        const tipo   = document.getElementById("tipo_solicitacao_hidden");

        if (!motivo || !tipo) return;

        const motivoTexto = motivo.value.trim();
        const tipoId      = tipo.value.trim();

        const container = document.getElementById("kbSugestoes");

        /*
        ==========================================
        SEM DADOS
        ==========================================
        */

        if (!tipoId || !motivoTexto) {

            renderSugestoes([]);

            return;
        }

        try {
            gridAberta = false;

            const url =
                "includes/api/kb/sugestoes_chamado.php" +
                "?tipo_id=" + encodeURIComponent(tipoId) +
                "&motivo=" + encodeURIComponent(motivoTexto);

            const response = await fetchJsonOrThrow(url);

            console.log("[KB retorno]", response);

            if (!response.success) {
                throw new Error(response.message || "Erro ao buscar artigos");
            }

            renderSugestoes(response.data);

        } catch (err) {

            console.error(err);

            renderSugestoes([]);
        }
    }

    /*
    ==========================================
    GLOBAL
    ==========================================
    */

    window.abrirArtigoKB = abrirArtigoKB;
    window.fecharDrawerKB = fecharDrawerKB;
    window.carregarSugestoesKB = carregarSugestoesKB;

    /*
    ==========================================
    EVENTOS
    ==========================================
    */

    document.addEventListener("DOMContentLoaded", function () {

        const motivo = document.getElementById("motivo");

        if (!motivo) return;

        const overlay = document.getElementById("kbOverlay");
        const closeBtn = document.getElementById("kbCloseDrawer");

        configurarResizeDrawerKB();

        if (overlay) {

            overlay.addEventListener(
                "click",
                fecharDrawerKB
            );
        }

        if (closeBtn) {

            closeBtn.addEventListener(
                "click",
                fecharDrawerKB
            );
        }

        document.addEventListener("click", function (event) {
            const btnKb = event.target.closest("#btnKbSugestoes");
            const rowKb = event.target.closest("[data-kb-artigo-id]");

            if (btnKb) {
                toggleGridSugestoes();
                return;
            }

            if (rowKb) {
                abrirArtigoKB(rowKb.dataset.kbArtigoId);
            }
        });

        motivo.addEventListener("change", function () {

            clearTimeout(debounceTimer);

            debounceTimer = setTimeout(() => {
                carregarSugestoesKB();
            }, 400);
        });
    });

})();
