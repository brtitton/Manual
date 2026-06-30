/**
 * Modais de Personalização Reutilizáveis
 * Cria modais dinamicamente para cores, fontes e tamanhos
 */

window.PersonalizacaoModals = (function() {
    'use strict';

    const STORAGE_KEYS = {
        color: 'glpi-banner-color',
        font: 'glpi-font-family',
        size: 'glpi-font-size'
    };

    /**
     * Cria e abre modal de cores (design compacto com swatches circulares)
     */
    function openColorModal(onApply) {
        var currentColor = localStorage.getItem(STORAGE_KEYS.color) || 'green';

        var modalHTML = '<div class="color-modal-overlay active" id="tempColorModal">' +
            '<div class="color-modal">' +
                '<div class="color-modal-header">' +
                    '<div class="color-modal-title">' +
                        '<span class="material-icons">palette</span>' +
                        '<h3>Tema de Cores</h3>' +
                    '</div>' +
                    '<button class="color-modal-close" onclick="PersonalizacaoModals.closeModal(\'tempColorModal\')">' +
                        '<span class="material-icons">close</span>' +
                    '</button>' +
                '</div>' +
                '<div class="color-modal-body">' +
                    '<div class="color-preview-bar" id="tempColorPreview">' +
                        '<span class="material-icons" style="font-size:16px">palette</span>' +
                        '<span>Preview do tema selecionado</span>' +
                        '<span class="color-preview-badge">Cabeçalho</span>' +
                    '</div>' +
                    '<div class="color-palette">' +
                        generateColorPalette() +
                    '</div>' +
                '</div>' +
                '<div class="color-modal-footer">' +
                    '<button class="color-modal-btn secondary" onclick="PersonalizacaoModals.closeModal(\'tempColorModal\')">' +
                        '<span class="material-icons">close</span> Cancelar' +
                    '</button>' +
                    '<button class="color-modal-btn primary" id="tempColorApply">' +
                        '<span class="material-icons">check</span> Aplicar Cor' +
                    '</button>' +
                '</div>' +
            '</div>' +
        '</div>';

        document.body.insertAdjacentHTML('beforeend', modalHTML);
        document.body.style.overflow = 'hidden';

        initColorModalEvents(currentColor, onApply);
    }

    /**
     * Gera HTML da paleta compacta de swatches circulares
     */
    function generateColorPalette() {
        var groups = [
            {
                label: 'Principais',
                colors: [
                    { key: 'blue',   name: 'Azul',     gradient: 'linear-gradient(135deg,#2f86d3,#5ba4e8)' },
                    { key: 'green',  name: 'Verde',    gradient: 'linear-gradient(135deg,#10b981,#059669)' },
                    { key: 'purple', name: 'Roxo',     gradient: 'linear-gradient(135deg,#8b5cf6,#7c3aed)' },
                    { key: 'red',    name: 'Vermelho', gradient: 'linear-gradient(135deg,#ef4444,#dc2626)' },
                    { key: 'orange', name: 'Laranja',  gradient: 'linear-gradient(135deg,#f97316,#ea580c)' },
                    { key: 'pink',   name: 'Rosa',     gradient: 'linear-gradient(135deg,#ec4899,#db2777)' },
                    { key: 'amber',  name: 'Âmbar',    gradient: 'linear-gradient(135deg,#f59e0b,#d97706)' }
                ]
            },
            {
                label: 'Tons Frios',
                colors: [
                    { key: 'lime',    name: 'Lima',     gradient: 'linear-gradient(135deg,#84cc16,#65a30d)' },
                    { key: 'cyan',    name: 'Ciano',    gradient: 'linear-gradient(135deg,#06b6d4,#0891b2)' },
                    { key: 'teal',    name: 'Água',     gradient: 'linear-gradient(135deg,#14b8a6,#0d9488)' },
                    { key: 'sky',     name: 'Céu',      gradient: 'linear-gradient(135deg,#0ea5e9,#0284c7)' },
                    { key: 'indigo',  name: 'Índigo',   gradient: 'linear-gradient(135deg,#6366f1,#4f46e5)' },
                    { key: 'emerald', name: 'Esmeralda',gradient: 'linear-gradient(135deg,#059669,#047857)' },
                    { key: 'rose',    name: 'Rosê',     gradient: 'linear-gradient(135deg,#f43f5e,#e11d48)' }
                ]
            },
            {
                label: 'Profissionais',
                colors: [
                    { key: 'steel',    name: 'Aço',      gradient: 'linear-gradient(135deg,#3b82a0,#25637a)' },
                    { key: 'sage',     name: 'Sálvia',   gradient: 'linear-gradient(135deg,#4f8a6d,#2f6b55)' },
                    { key: 'graphite', name: 'Grafite',  gradient: 'linear-gradient(135deg,#53606f,#334155)' },
                    { key: 'gold',     name: 'Dourado',  gradient: 'linear-gradient(135deg,#d59b2d,#b7791f)' },
                    { key: 'petrol',   name: 'Petróleo', gradient: 'linear-gradient(135deg,#16786f,#115e59)' },
                    { key: 'wine',     name: 'Vinho',    gradient: 'linear-gradient(135deg,#a83f5f,#842043)' },
                    { key: 'dark',     name: 'Escuro',   gradient: 'linear-gradient(135deg,#374151,#1f2937)' }
                ]
            }
        ];

        var html = '';
        for (var g = 0; g < groups.length; g++) {
            var group = groups[g];
            html += '<div class="color-palette-group">' +
                '<span class="color-palette-label">' + group.label + '</span>' +
                '<div class="color-swatches">';
            for (var c = 0; c < group.colors.length; c++) {
                var color = group.colors[c];
                html += '<button class="color-swatch" data-color="' + color.key + '" title="' + color.name + '">' +
                    '<span class="cs-dot" style="background:' + color.gradient + '"></span>' +
                    '<span class="cs-name">' + color.name + '</span>' +
                '</button>';
            }
            html += '</div></div>';
        }
        return html;
    }

    /**
     * Inicializa eventos do modal de cores
     */
    function initColorModalEvents(initialColor, onApply) {
        var tempColor = initialColor;
        var swatches = document.querySelectorAll('#tempColorModal .color-swatch');
        var preview = document.getElementById('tempColorPreview');
        var applyBtn = document.getElementById('tempColorApply');

        // Aplicar gradiente no preview bar
        function updatePreviewBar(colorKey) {
            var scheme = getColorScheme(colorKey);
            if (scheme && preview) {
                preview.style.background = scheme.gradient;
            }
        }

        // Marcar swatch inicial
        for (var i = 0; i < swatches.length; i++) {
            (function(swatch) {
                if (swatch.dataset.color === initialColor) {
                    swatch.classList.add('active');
                }
                swatch.addEventListener('click', function() {
                    tempColor = this.dataset.color;
                    for (var j = 0; j < swatches.length; j++) {
                        swatches[j].classList.remove('active');
                    }
                    this.classList.add('active');
                    updatePreviewBar(tempColor);
                });
            })(swatches[i]);
        }

        // Preview inicial
        updatePreviewBar(initialColor);

        // Botão aplicar — salva localStorage + banco + atualiza hero inline style
        if (applyBtn) {
            applyBtn.addEventListener('click', function() {
                // Salva localStorage + CSS vars + banco de dados
                if (window.saveGLPICustomization) {
                    window.saveGLPICustomization('color', tempColor);
                } else {
                    localStorage.setItem(STORAGE_KEYS.color, tempColor);
                    if (window.applyGLPIColorScheme) {
                        window.applyGLPIColorScheme(tempColor);
                    }
                }

                // Atualizar hero do perfil (tem inline style que sobrescreve CSS vars)
                var hero = document.getElementById('profileHero');
                if (hero) {
                    var scheme = getColorScheme(tempColor);
                    if (scheme) {
                        hero.style.setProperty('background', scheme.gradient, 'important');
                    }
                }

                closeModal('tempColorModal');
                if (typeof showToast === 'function') {
                    showToast('Cor aplicada com sucesso!', 'success');
                }
                if (onApply) onApply(tempColor);
            });
        }
    }

    /**
     * Obtém esquema de cores
     */
    function getColorScheme(key) {
        const schemes = {
            blue: { primary: '#2f86d3', primaryDark: '#236db0', gradient: 'linear-gradient(135deg, #2f86d3 0%, #5ba4e8 100%)' },
            green: { primary: '#10b981', primaryDark: '#059669', gradient: 'linear-gradient(135deg, #10b981 0%, #059669 100%)' },
            purple: { primary: '#8b5cf6', primaryDark: '#7c3aed', gradient: 'linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)' },
            red: { primary: '#ef4444', primaryDark: '#dc2626', gradient: 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' },
            orange: { primary: '#f97316', primaryDark: '#ea580c', gradient: 'linear-gradient(135deg, #f97316 0%, #ea580c 100%)' },
            pink: { primary: '#ec4899', primaryDark: '#db2777', gradient: 'linear-gradient(135deg, #ec4899 0%, #db2777 100%)' },
            amber: { primary: '#f59e0b', primaryDark: '#d97706', gradient: 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' },
            lime: { primary: '#84cc16', primaryDark: '#65a30d', gradient: 'linear-gradient(135deg, #84cc16 0%, #65a30d 100%)' },
            cyan: { primary: '#06b6d4', primaryDark: '#0891b2', gradient: 'linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)' },
            teal: { primary: '#14b8a6', primaryDark: '#0d9488', gradient: 'linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)' },
            indigo: { primary: '#6366f1', primaryDark: '#4f46e5', gradient: 'linear-gradient(135deg, #6366f1 0%, #4f46e5 100%)' },
            sky: { primary: '#0ea5e9', primaryDark: '#0284c7', gradient: 'linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%)' },
            dark: { primary: '#374151', primaryDark: '#1f2937', gradient: 'linear-gradient(135deg, #374151 0%, #1f2937 100%)' },
            slate: { primary: '#64748b', primaryDark: '#475569', gradient: 'linear-gradient(135deg, #64748b 0%, #475569 100%)' },
            emerald: { primary: '#059669', primaryDark: '#047857', gradient: 'linear-gradient(135deg, #059669 0%, #047857 100%)' },
            rose: { primary: '#f43f5e', primaryDark: '#e11d48', gradient: 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)' },
            steel: { primary: '#3b82a0', primaryDark: '#25637a', gradient: 'linear-gradient(135deg, #3b82a0 0%, #25637a 100%)' },
            sage: { primary: '#4f8a6d', primaryDark: '#2f6b55', gradient: 'linear-gradient(135deg, #4f8a6d 0%, #2f6b55 100%)' },
            graphite: { primary: '#53606f', primaryDark: '#334155', gradient: 'linear-gradient(135deg, #53606f 0%, #334155 100%)' },
            gold: { primary: '#d59b2d', primaryDark: '#9a5f12', gradient: 'linear-gradient(135deg, #d59b2d 0%, #b7791f 100%)' },
            petrol: { primary: '#16786f', primaryDark: '#115e59', gradient: 'linear-gradient(135deg, #16786f 0%, #115e59 100%)' },
            wine: { primary: '#a83f5f', primaryDark: '#842043', gradient: 'linear-gradient(135deg, #a83f5f 0%, #842043 100%)' }
        };
        return schemes[key];
    }

    /**
     * Fecha e remove modal
     */
    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
            setTimeout(() => modal.remove(), 300);
        }
    }

    /**
     * Cria e abre modal de fontes
     */
    function openFontModal(onApply) {
        const currentFont = localStorage.getItem(STORAGE_KEYS.font) || 'system';

        const modalHTML = `
            <div class="font-modal-overlay active" id="tempFontModal">
                <div class="font-modal">
                    <div class="font-modal-header">
                        <div class="font-modal-title">
                            <span class="material-icons">text_fields</span>
                            <h3>Personalizar Fonte do Sistema</h3>
                        </div>
                        <button class="font-modal-close" onclick="PersonalizacaoModals.closeModal('tempFontModal')">
                            <span class="material-icons">close</span>
                        </button>
                    </div>
                    <div class="font-modal-body">
                        <div class="font-preview-section">
                            <div class="font-preview-label">Preview da fonte selecionada:</div>
                            <div class="font-preview-demo" id="tempFontPreview">
                                <p class="font-preview-sample">Exemplo de texto com esta fonte</p>
                                <p class="font-preview-numbers">0123456789</p>
                                <p class="font-preview-special">!@#$%&*()</p>
                            </div>
                        </div>
                        <div class="font-grid-section">
                            ${generateFontGrid()}
                        </div>
                    </div>
                    <div class="font-modal-footer">
                        <button class="font-modal-btn secondary" onclick="PersonalizacaoModals.closeModal('tempFontModal')">
                            <span class="material-icons">close</span>
                            Cancelar
                        </button>
                        <button class="font-modal-btn primary" id="tempFontApply">
                            <span class="material-icons">check</span>
                            Aplicar Fonte
                        </button>
                    </div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', modalHTML);
        document.body.style.overflow = 'hidden';

        initFontModalEvents(currentFont, onApply);
    }

    /**
     * Gera HTML do grid de fontes
     */
    function generateFontGrid() {
        const fonts = [
            // System stack
            { key: 'system',     name: 'System',           family: '-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif' },
            // Baixadas em includes/webfonts/
            { key: 'roboto',     name: 'Roboto',           family: '"Roboto", sans-serif' },
            { key: 'opensans',   name: 'Open Sans',        family: '"Open Sans", sans-serif' },
            { key: 'montserrat', name: 'Montserrat',       family: '"Montserrat", sans-serif' },
            { key: 'poppins',    name: 'Poppins',          family: '"Poppins", sans-serif' },
            { key: 'nunito',     name: 'Nunito',           family: '"Nunito", sans-serif' },
            // Web-safe (já no SO do usuário)
            { key: 'arial',      name: 'Arial',            family: 'Arial, "Helvetica Neue", Helvetica, sans-serif' },
            { key: 'calibri',    name: 'Calibri',          family: 'Calibri, "Segoe UI", Tahoma, sans-serif' },
            { key: 'verdana',    name: 'Verdana',          family: 'Verdana, Geneva, Tahoma, sans-serif' },
            { key: 'georgia',    name: 'Georgia',          family: 'Georgia, "Times New Roman", serif' },
            { key: 'times',      name: 'Times New Roman',  family: '"Times New Roman", Times, Georgia, serif' },
            { key: 'lucida',     name: 'Lucida Sans',      family: '"Lucida Sans Unicode", "Lucida Grande", sans-serif' }
        ];

        return fonts.map(font => `
            <button class="font-card" data-font="${font.key}">
                <div class="font-card-sample" style="font-family: ${font.family}">
                    <span class="font-card-name">${font.name}</span>
                    <span class="font-card-text">The quick brown fox jumps</span>
                </div>
                <span class="material-icons font-card-check">check_circle</span>
            </button>
        `).join('');
    }

    /**
     * Inicializa eventos do modal de fontes
     */
    function initFontModalEvents(initialFont, onApply) {
        let tempFont = initialFont;
        const cards = document.querySelectorAll('#tempFontModal .font-card');
        const preview = document.getElementById('tempFontPreview');
        const applyBtn = document.getElementById('tempFontApply');

        const fontFamilies = {
            system:     "-apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            roboto:     "'Roboto', sans-serif",
            opensans:   "'Open Sans', sans-serif",
            montserrat: "'Montserrat', sans-serif",
            poppins:    "'Poppins', sans-serif",
            nunito:     "'Nunito', sans-serif",
            arial:      "Arial, 'Helvetica Neue', Helvetica, sans-serif",
            calibri:    "Calibri, 'Segoe UI', Tahoma, sans-serif",
            verdana:    "Verdana, Geneva, Tahoma, sans-serif",
            georgia:    "Georgia, 'Times New Roman', serif",
            times:      "'Times New Roman', Times, Georgia, serif",
            lucida:     "'Lucida Sans Unicode', 'Lucida Grande', sans-serif"
        };

        // Marcar fonte inicial
        cards.forEach(card => {
            if (card.dataset.font === initialFont) {
                card.classList.add('active');
            }

            card.addEventListener('click', function() {
                tempFont = this.dataset.font;
                cards.forEach(c => c.classList.remove('active'));
                this.classList.add('active');

                // Atualizar preview
                if (preview) {
                    preview.style.fontFamily = fontFamilies[tempFont];
                }
            });
        });

        // Aplicar fonte inicial no preview
        if (preview) {
            preview.style.fontFamily = fontFamilies[initialFont];
        }

        // Botão aplicar
        if (applyBtn) {
            applyBtn.addEventListener('click', function() {
                if (window.saveGLPICustomization) {
                    window.saveGLPICustomization('font', tempFont);
                } else {
                    localStorage.setItem(STORAGE_KEYS.font, tempFont);
                    if (window.applyGLPIFontFamily) window.applyGLPIFontFamily(tempFont);
                }
                closeModal('tempFontModal');
                if (typeof showToast === 'function') {
                    showToast('Fonte aplicada com sucesso!', 'success');
                }
                if (onApply) onApply(tempFont);
            });
        }
    }

    /**
     * Cria e abre modal de tamanhos
     */
    function openSizeModal(onApply) {
        const currentSize = localStorage.getItem(STORAGE_KEYS.size) || 'medium';

        const modalHTML = `
            <div class="size-modal-overlay active" id="tempSizeModal">
                <div class="size-modal">
                    <div class="size-modal-header">
                        <div class="size-modal-title">
                            <span class="material-icons">format_size</span>
                            <h3>Personalizar Tamanho do Texto</h3>
                        </div>
                        <button class="size-modal-close" onclick="PersonalizacaoModals.closeModal('tempSizeModal')">
                            <span class="material-icons">close</span>
                        </button>
                    </div>
                    <div class="size-modal-body">
                        <div class="size-preview-section">
                            <div class="size-preview-label">Preview do tamanho selecionado:</div>
                            <div class="size-preview-demo" id="tempSizePreview">
                                <h3>Título de exemplo</h3>
                                <p>Este é um parágrafo de exemplo para demonstrar o tamanho da fonte selecionada.</p>
                                <button class="size-preview-btn">Botão de Exemplo</button>
                            </div>
                        </div>
                        <div class="size-grid-section">
                            ${generateSizeGrid()}
                        </div>
                    </div>
                    <div class="size-modal-footer">
                        <button class="size-modal-btn secondary" onclick="PersonalizacaoModals.closeModal('tempSizeModal')">
                            <span class="material-icons">close</span>
                            Cancelar
                        </button>
                        <button class="size-modal-btn primary" id="tempSizeApply">
                            <span class="material-icons">check</span>
                            Aplicar Tamanho
                        </button>
                    </div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', modalHTML);
        document.body.style.overflow = 'hidden';

        initSizeModalEvents(currentSize, onApply);
    }

    /**
     * Gera HTML do grid de tamanhos
     */
    function generateSizeGrid() {
        const sizes = [
            { key: 'small', name: 'Pequeno', desc: '12px base', icon: 'text_decrease' },
            { key: 'medium', name: 'Médio', desc: '14px base', icon: 'text_fields' },
            { key: 'large', name: 'Grande', desc: '16px base', icon: 'text_increase' },
            { key: 'xlarge', name: 'Extra Grande', desc: '18px base', icon: 'format_size' }
        ];

        return '<div class="size-grid">' + sizes.map(size => `
            <button class="size-card" data-size="${size.key}">
                <div class="size-card-icon">
                    <span class="material-icons">${size.icon}</span>
                </div>
                <div class="size-card-info">
                    <span class="size-card-name">${size.name}</span>
                    <span class="size-card-desc">${size.desc}</span>
                </div>
                <span class="material-icons size-card-check">check_circle</span>
            </button>
        `).join('') + '</div>';
    }

    /**
     * Inicializa eventos do modal de tamanhos
     */
    function initSizeModalEvents(initialSize, onApply) {
        let tempSize = initialSize;
        const cards = document.querySelectorAll('#tempSizeModal .size-card');
        const preview = document.getElementById('tempSizePreview');
        const applyBtn = document.getElementById('tempSizeApply');

        const fontSizes = {
            small: { base: '12px', heading: '20px', lineHeight: '1.4' },
            medium: { base: '14px', heading: '24px', lineHeight: '1.5' },
            large: { base: '16px', heading: '28px', lineHeight: '1.6' },
            xlarge: { base: '18px', heading: '32px', lineHeight: '1.7' }
        };

        // Marcar tamanho inicial
        cards.forEach(card => {
            if (card.dataset.size === initialSize) {
                card.classList.add('active');
            }

            card.addEventListener('click', function() {
                tempSize = this.dataset.size;
                cards.forEach(c => c.classList.remove('active'));
                this.classList.add('active');

                // Atualizar preview
                if (preview) {
                    const sizes = fontSizes[tempSize];
                    preview.style.fontSize = sizes.base;
                    preview.style.lineHeight = sizes.lineHeight;
                    const h3 = preview.querySelector('h3');
                    if (h3) h3.style.fontSize = sizes.heading;
                }
            });
        });

        // Aplicar tamanho inicial no preview
        if (preview) {
            const sizes = fontSizes[initialSize];
            preview.style.fontSize = sizes.base;
            preview.style.lineHeight = sizes.lineHeight;
            const h3 = preview.querySelector('h3');
            if (h3) h3.style.fontSize = sizes.heading;
        }

        // Botão aplicar
        if (applyBtn) {
            applyBtn.addEventListener('click', function() {
                if (window.saveGLPICustomization) {
                    window.saveGLPICustomization('size', tempSize);
                } else {
                    localStorage.setItem(STORAGE_KEYS.size, tempSize);
                    if (window.applyGLPIFontSize) window.applyGLPIFontSize(tempSize);
                }
                closeModal('tempSizeModal');
                if (typeof showToast === 'function') {
                    showToast('Tamanho aplicado com sucesso!', 'success');
                }
                if (onApply) onApply(tempSize);
            });
        }
    }

    // API pública
    return {
        openColorModal: openColorModal,
        openFontModal: openFontModal,
        openSizeModal: openSizeModal,
        closeModal: closeModal
    };

})();
