/**
 * Profile Customization Preview
 * Atualiza previews dos cards de personalização no perfil
 */

(function() {
    'use strict';

    const colorLabels = {
        blue: 'Azul', green: 'Verde', purple: 'Roxo', red: 'Vermelho',
        orange: 'Laranja', pink: 'Rosa', amber: 'Âmbar', lime: 'Lima',
        cyan: 'Ciano', teal: 'Verde-Água', indigo: 'Índigo', sky: 'Céu',
        dark: 'Escuro', slate: 'Ardósia', emerald: 'Esmeralda', rose: 'Rosa Escuro',
        steel: 'Azul Aço', sage: 'Verde Sálvia', graphite: 'Grafite',
        gold: 'Dourado Suave', petrol: 'Petróleo', wine: 'Vinho Suave'
    };

    const fontLabels = {
        system: 'System', roboto: 'Roboto', opensans: 'Open Sans',
        montserrat: 'Montserrat', poppins: 'Poppins', nunito: 'Nunito',
        arial: 'Arial', calibri: 'Calibri', verdana: 'Verdana',
        georgia: 'Georgia', times: 'Times New Roman', lucida: 'Lucida Sans'
    };

    const sizeLabels = {
        small: 'Pequeno', medium: 'Médio', large: 'Grande', xlarge: 'Extra Grande'
    };

    /**
     * Atualiza preview de cor
     */
    function updateColorPreview() {
        const currentColor = localStorage.getItem('glpi-banner-color') || 'green';
        const previewDot = document.getElementById('currentColorPreview');
        const nameLabel = document.getElementById('currentColorName');

        if (previewDot) {
            const gradient = getComputedStyle(document.documentElement).getPropertyValue('--custom-gradient').trim();
            previewDot.style.background = gradient || 'linear-gradient(135deg,#10b981,#059669)';
        }

        if (nameLabel) {
            nameLabel.textContent = colorLabels[currentColor] || 'Verde';
        }
    }

    /**
     * Atualiza preview de fonte
     */
    function updateFontPreview() {
        const currentFont = localStorage.getItem('glpi-font-family') || 'system';
        const nameLabel = document.getElementById('currentFontName');

        if (nameLabel) {
            nameLabel.textContent = fontLabels[currentFont] || 'System';
            nameLabel.style.fontFamily = getComputedStyle(document.documentElement).getPropertyValue('--custom-font-family');
        }
    }

    /**
     * Atualiza preview de tamanho
     */
    function updateSizePreview() {
        const currentSize = localStorage.getItem('glpi-font-size') || 'medium';
        const nameLabel = document.getElementById('currentSizeName');

        if (nameLabel) {
            nameLabel.textContent = sizeLabels[currentSize] || 'Médio';
        }
    }

    /**
     * Inicializa botões dos modais
     */
    function initButtons() {
        // Botão Cores
        const btnColor = document.getElementById('colorPickerBtn');
        if (btnColor && window.PersonalizacaoModals) {
            btnColor.addEventListener('click', function(e) {
                e.preventDefault();
                window.PersonalizacaoModals.openColorModal(function() {
                    updateColorPreview();
                });
            });
        }

        // Botão Fonte
        const btnFont = document.getElementById('fontPickerBtn');
        if (btnFont && window.PersonalizacaoModals) {
            btnFont.addEventListener('click', function(e) {
                e.preventDefault();
                window.PersonalizacaoModals.openFontModal(function() {
                    updateFontPreview();
                });
            });
        }

        // Botão Tamanho
        const btnSize = document.getElementById('sizePickerBtn');
        if (btnSize && window.PersonalizacaoModals) {
            btnSize.addEventListener('click', function(e) {
                e.preventDefault();
                window.PersonalizacaoModals.openSizeModal(function() {
                    updateSizePreview();
                });
            });
        }
    }

    /**
     * Inicialização
     */
    function init() {
        // Atualizar previews iniciais
        updateColorPreview();
        updateFontPreview();
        updateSizePreview();

        // Inicializar botões
        initButtons();

        // Listener para mudanças no localStorage (sincronização entre abas)
        window.addEventListener('storage', function(e) {
            if (e.key === 'glpi-banner-color') {
                updateColorPreview();
            } else if (e.key === 'glpi-font-family') {
                updateFontPreview();
            } else if (e.key === 'glpi-font-size') {
                updateSizePreview();
            }
        });
    }

    // Iniciar quando DOM estiver pronto
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
