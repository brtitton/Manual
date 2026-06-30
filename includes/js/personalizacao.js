/**
 * Sistema de Personalização Visual GLPI
 * Módulo dedicado para gerenciar todas as personalizações visuais
 */

(function() {
    'use strict';

    // Storage keys
    const STORAGE_KEYS = {
        color: 'glpi-banner-color',
        font: 'glpi-font-family',
        size: 'glpi-font-size',
        icons: 'glpi-icon-style'
    };

    // Definições de ícones disponíveis
    const iconStyles = {
        filled: {
            name: 'Material Icons',
            desc: 'Preenchido (padrão)',
            class: 'material-icons',
            samples: ['home', 'favorite', 'settings']
        },
        outlined: {
            name: 'Material Outlined',
            desc: 'Contorno',
            class: 'material-symbols-outlined',
            samples: ['home', 'favorite', 'settings']
        },
        rounded: {
            name: 'Material Rounded',
            desc: 'Arredondado',
            class: 'material-symbols-rounded',
            samples: ['home', 'favorite', 'settings']
        },
        sharp: {
            name: 'Material Sharp',
            desc: 'Angular',
            class: 'material-symbols-sharp',
            samples: ['home', 'favorite', 'settings']
        }
    };

    // Labels amigáveis
    const colorLabels = {
        blue: 'Azul', green: 'Verde', purple: 'Roxo', red: 'Vermelho',
        orange: 'Laranja', pink: 'Rosa', amber: 'Âmbar', lime: 'Lima',
        cyan: 'Ciano', teal: 'Verde-Água', indigo: 'Índigo', sky: 'Céu',
        dark: 'Escuro', slate: 'Ardósia', emerald: 'Esmeralda', rose: 'Rosa Escuro',
        steel: 'Azul Aço', sage: 'Verde Sálvia', graphite: 'Grafite',
        gold: 'Dourado Suave', petrol: 'Petróleo', wine: 'Vinho Suave',
        // Tons claros
        mint: 'Menta', lavender: 'Lavanda', peach: 'Pêssego', coral: 'Coral',
        powder: 'Azul Pó', butter: 'Manteiga',
        // Alto contraste
        contrast: 'Preto (Alto Contraste)', ocean: 'Azul Profundo', forest: 'Verde Floresta',
        crimson: 'Vermelho Profundo', midnight: 'Meia-noite', royal: 'Azul Real'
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
     * Atualiza preview da cor atual
     */
    function updateColorPreview() {
        const currentColor = localStorage.getItem(STORAGE_KEYS.color) || 'blue';
        const swatch = document.getElementById('currentColorSwatch');
        const label = document.getElementById('currentColorLabel');

        if (swatch && window.applyGLPIColorScheme) {
            // Pega o gradiente atual da variável CSS
            const gradient = getComputedStyle(document.documentElement).getPropertyValue('--custom-gradient');
            swatch.style.background = gradient;
        }

        if (label) {
            label.textContent = colorLabels[currentColor] || 'Azul';
        }
    }

    /**
     * Atualiza preview da fonte atual
     */
    function updateFontPreview() {
        const currentFont = localStorage.getItem(STORAGE_KEYS.font) || 'system';
        const preview = document.getElementById('currentFontPreview');
        const label = document.getElementById('currentFontLabel');

        if (preview) {
            preview.style.fontFamily = getComputedStyle(document.documentElement).getPropertyValue('--custom-font-family');
        }

        if (label) {
            label.textContent = fontLabels[currentFont] || 'System';
        }
    }

    /**
     * Atualiza preview do tamanho atual
     */
    function updateSizePreview() {
        const currentSize = localStorage.getItem(STORAGE_KEYS.size) || 'medium';
        const label = document.getElementById('currentSizeLabel');

        if (label) {
            label.textContent = sizeLabels[currentSize] || 'Médio';
        }
    }

    /**
     * Atualiza preview dos ícones atuais
     */
    function updateIconsPreview() {
        const currentIconStyle = localStorage.getItem(STORAGE_KEYS.icons) || 'filled';
        const preview = document.getElementById('currentIconsPreview');
        const label = document.getElementById('currentIconsLabel');
        const style = iconStyles[currentIconStyle];

        if (preview && style) {
            preview.innerHTML = style.samples.map(icon =>
                `<span class="${style.class}">${icon}</span>`
            ).join('');
        }

        if (label && style) {
            label.textContent = `${style.name} (${style.desc})`;
        }
    }

    /**
     * Abre modal de ícones
     */
    function openIconsModal() {
        const container = document.getElementById('modalsContainer');
        if (!container) return;

        const currentIconStyle = localStorage.getItem(STORAGE_KEYS.icons) || 'filled';

        // Criar HTML do modal
        const modalHTML = `
            <div class="icons-modal-overlay" id="iconsModalOverlay">
                <div class="icons-modal">
                    <div class="icons-modal-header">
                        <div class="icons-modal-title">
                            <span class="material-icons">interests</span>
                            <h3>Personalizar Estilo de Ícones</h3>
                        </div>
                        <button class="icons-modal-close" id="iconsModalClose">
                            <span class="material-icons">close</span>
                        </button>
                    </div>

                    <div class="icons-modal-body">
                        <div class="icons-preview-section">
                            <div class="icons-preview-label">Preview do estilo selecionado:</div>
                            <div class="icons-preview-demo" id="iconsPreviewDemo">
                                ${iconStyles[currentIconStyle].samples.map(icon =>
                                    `<span class="${iconStyles[currentIconStyle].class}">${icon}</span>`
                                ).join('')}
                            </div>
                        </div>

                        <div class="icons-grid-section">
                            <div class="icons-grid">
                                ${Object.keys(iconStyles).map(key => {
                                    const style = iconStyles[key];
                                    const isActive = key === currentIconStyle ? 'active' : '';
                                    return `
                                        <button class="icon-style-card ${isActive}" data-style="${key}">
                                            <div class="icon-style-sample">
                                                ${style.samples.map(icon =>
                                                    `<span class="${style.class}">${icon}</span>`
                                                ).join('')}
                                            </div>
                                            <div class="icon-style-info">
                                                <span class="icon-style-name">${style.name}</span>
                                                <span class="icon-style-desc">${style.desc}</span>
                                            </div>
                                            <span class="material-icons icon-style-check">check_circle</span>
                                        </button>
                                    `;
                                }).join('')}
                            </div>
                        </div>
                    </div>

                    <div class="icons-modal-footer">
                        <button class="icons-modal-btn secondary" id="iconsModalCancel">
                            <span class="material-icons">close</span>
                            Cancelar
                        </button>
                        <button class="icons-modal-btn primary" id="iconsModalApply">
                            <span class="material-icons">check</span>
                            Aplicar Estilo
                        </button>
                    </div>
                </div>
            </div>
        `;

        container.innerHTML = modalHTML;

        // Inicializar modal
        initIconsModal();
    }

    /**
     * Inicializa eventos do modal de ícones
     */
    function initIconsModal() {
        const modal = document.getElementById('iconsModalOverlay');
        const closeBtn = document.getElementById('iconsModalClose');
        const cancelBtn = document.getElementById('iconsModalCancel');
        const applyBtn = document.getElementById('iconsModalApply');
        const cards = document.querySelectorAll('.icon-style-card');
        const previewDemo = document.getElementById('iconsPreviewDemo');

        let tempStyle = localStorage.getItem(STORAGE_KEYS.icons) || 'filled';

        // Abrir modal
        setTimeout(() => {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }, 10);

        // Fechar modal
        function closeModal() {
            modal.classList.remove('active');
            document.body.style.overflow = '';
            setTimeout(() => {
                modal.remove();
            }, 300);
        }

        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
        });

        // Selecionar estilo
        cards.forEach(card => {
            card.addEventListener('click', function() {
                tempStyle = this.dataset.style;

                // Atualizar visual dos cards
                cards.forEach(c => c.classList.remove('active'));
                this.classList.add('active');

                // Atualizar preview
                const style = iconStyles[tempStyle];
                if (previewDemo && style) {
                    previewDemo.innerHTML = style.samples.map(icon =>
                        `<span class="${style.class}">${icon}</span>`
                    ).join('');
                }
            });
        });

        // Aplicar estilo
        if (applyBtn) {
            applyBtn.addEventListener('click', function() {
                localStorage.setItem(STORAGE_KEYS.icons, tempStyle);
                applyIconStyle(tempStyle);
                updateIconsPreview();
                closeModal();

                if (typeof showToast === 'function') {
                    showToast('Estilo de ícones aplicado com sucesso!', 'success');
                }
            });
        }
    }

    /**
     * Aplica o estilo de ícones globalmente
     */
    function applyIconStyle(styleName) {
        const style = iconStyles[styleName];
        if (!style) return;

        // Atualizar todos os ícones na página
        const allIcons = document.querySelectorAll('[class*="material-"]');
        allIcons.forEach(icon => {
            // Remover classes antigas
            Object.values(iconStyles).forEach(s => {
                icon.classList.remove(s.class);
            });

            // Adicionar nova classe
            icon.classList.add(style.class);
        });

        // Salvar no documento para novos elementos
        document.documentElement.setAttribute('data-icon-style', styleName);
    }

    /**
     * Exporta tema atual como JSON
     */
    function exportTheme() {
        const theme = {
            name: 'Meu Tema GLPI',
            version: '1.0',
            exported: new Date().toISOString(),
            preferences: {
                color: localStorage.getItem(STORAGE_KEYS.color) || 'blue',
                font: localStorage.getItem(STORAGE_KEYS.font) || 'system',
                size: localStorage.getItem(STORAGE_KEYS.size) || 'medium',
                icons: localStorage.getItem(STORAGE_KEYS.icons) || 'filled'
            }
        };

        // Converter para JSON
        const json = JSON.stringify(theme, null, 2);
        const blob = new Blob([json], { type: 'application/json' });
        const url = URL.createObjectURL(blob);

        // Criar link temporário e download
        const a = document.createElement('a');
        a.href = url;
        a.download = 'glpi-theme-' + Date.now() + '.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);

        if (typeof showToast === 'function') {
            showToast('Tema exportado com sucesso!', 'success');
        }
    }

    /**
     * Importa tema de arquivo JSON
     */
    function importTheme(file) {
        if (!file || file.type !== 'application/json') {
            if (typeof showToast === 'function') {
                showToast('Arquivo inválido. Use um arquivo .json', 'error');
            }
            return;
        }

        const reader = new FileReader();

        reader.onload = function(e) {
            try {
                const theme = JSON.parse(e.target.result);

                // Validar estrutura
                if (!theme.preferences || typeof theme.preferences !== 'object') {
                    throw new Error('Estrutura de tema inválida');
                }

                // Confirmar antes de aplicar
                confirmDialog({
                    type: 'warning',
                    title: 'Importar Tema "' + (theme.name || 'Sem Nome') + '"?',
                    message: 'Suas configurações atuais serão substituídas pelas configurações do arquivo.',
                    confirmText: 'Importar',
                    cancelText: 'Cancelar'
                }).then(function(confirmed) {
                    if (confirmed) {
                        applyImportedTheme(theme.preferences);
                    }
                });
            } catch (err) {
                console.error('[personalizacao] Erro ao importar tema:', err);
                if (typeof showToast === 'function') {
                    showToast('Erro ao importar tema: arquivo inválido', 'error');
                }
            }
        };

        reader.onerror = function() {
            if (typeof showToast === 'function') {
                showToast('Erro ao ler arquivo', 'error');
            }
        };

        reader.readAsText(file);
    }

    /**
     * Aplica tema importado
     */
    function applyImportedTheme(preferences) {
        // Aplicar cor
        if (preferences.color && window.applyGLPIColorScheme) {
            localStorage.setItem(STORAGE_KEYS.color, preferences.color);
            window.applyGLPIColorScheme(preferences.color);
        }

        // Aplicar fonte
        if (preferences.font && window.applyGLPIFontFamily) {
            localStorage.setItem(STORAGE_KEYS.font, preferences.font);
            window.applyGLPIFontFamily(preferences.font);
        }

        // Aplicar tamanho
        if (preferences.size && window.applyGLPIFontSize) {
            localStorage.setItem(STORAGE_KEYS.size, preferences.size);
            window.applyGLPIFontSize(preferences.size);
        }

        // Aplicar ícones
        if (preferences.icons) {
            localStorage.setItem(STORAGE_KEYS.icons, preferences.icons);
            applyIconStyle(preferences.icons);
        }

        // Atualizar previews
        updateColorPreview();
        updateFontPreview();
        updateSizePreview();
        updateIconsPreview();
        renderThemesGrid();

        // Sincronizar com banco
        if (typeof window.CSRF_TOKEN !== 'undefined') {
            fetch('includes/api/preferences/save_preferences.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: window.CSRF_TOKEN,
                    preferences: preferences
                })
            }).catch(function(err) {
                console.warn('[personalizacao] Erro ao sincronizar:', err);
            });
        }

        if (typeof showToast === 'function') {
            showToast('Tema importado e aplicado com sucesso!', 'success');
        }

        // Limpar input file
        const fileInput = document.getElementById('importThemeFile');
        if (fileInput) fileInput.value = '';
    }

    /**
     * Restaurar todas as configurações para o padrão
     */
    function resetAllSettings() {
        confirmDialog({
            type: 'warning',
            title: 'Restaurar Configurações Padrão?',
            message: 'Todas as suas personalizações visuais (cores, fontes, tamanhos e ícones) serão restauradas para o padrão do sistema.',
            confirmText: 'Restaurar',
            cancelText: 'Cancelar'
        }).then(confirmed => {
            if (confirmed) {
                // Resetar para padrões
                localStorage.setItem(STORAGE_KEYS.color, 'blue');
                localStorage.setItem(STORAGE_KEYS.font, 'system');
                localStorage.setItem(STORAGE_KEYS.size, 'medium');
                localStorage.setItem(STORAGE_KEYS.icons, 'filled');

                // Aplicar padrões
                if (typeof window.applyGLPIColorScheme === 'function') {
                    window.applyGLPIColorScheme('blue');
                }
                if (typeof window.applyGLPIFontFamily === 'function') {
                    window.applyGLPIFontFamily('system');
                }
                if (typeof window.applyGLPIFontSize === 'function') {
                    window.applyGLPIFontSize('medium');
                }
                applyIconStyle('filled');

                // Atualizar previews
                updateColorPreview();
                updateFontPreview();
                updateSizePreview();
                updateIconsPreview();

                if (typeof showToast === 'function') {
                    showToast('Configurações restauradas para o padrão!', 'success');
                }
            }
        });
    }

    /**
     * Renderiza grade de temas pré-definidos
     */
    function renderThemesGrid() {
        const container = document.getElementById('themesGrid');
        if (!container || !window.GLPIPresetThemes) return;

        const themes = window.GLPIPresetThemes.getAllThemes();
        const currentTheme = window.GLPIPresetThemes.detectCurrentTheme();

        const colorSchemes = {
            blue: '#2f86d3', green: '#10b981', purple: '#8b5cf6', red: '#ef4444',
            orange: '#f97316', pink: '#ec4899', amber: '#f59e0b', lime: '#84cc16',
            cyan: '#06b6d4', teal: '#14b8a6', indigo: '#6366f1', sky: '#0ea5e9',
            dark: '#374151', slate: '#64748b', emerald: '#059669', rose: '#f43f5e',
            steel: '#3b82a0', sage: '#4f8a6d', graphite: '#53606f',
            gold: '#d59b2d', petrol: '#16786f', wine: '#a83f5f',
            mint: '#34d399', lavender: '#a78bfa', peach: '#fb923c', coral: '#fb7185',
            powder: '#60a5fa', butter: '#eab308',
            contrast: '#000000', ocean: '#0c4a6e', forest: '#14532d',
            crimson: '#7f1d1d', midnight: '#1e1b4b', royal: '#1e3a8a'
        };

        let html = '';
        for (const [key, theme] of Object.entries(themes)) {
            const isActive = currentTheme === key;
            const swatchColor = colorSchemes[theme.color] || '#6366f1';

            html += `
                <div class="theme-card ${isActive ? 'active' : ''}" data-theme="${key}" style="position: relative;">
                    ${isActive ? '<div class="theme-card-badge">Ativo</div>' : ''}
                    <div class="theme-card-header">
                        <div class="theme-card-icon">
                            <span class="material-icons">${theme.icon}</span>
                        </div>
                        <div class="theme-card-info">
                            <h3 class="theme-card-name">${theme.name}</h3>
                            <p class="theme-card-desc">${theme.description}</p>
                        </div>
                    </div>
                    <div class="theme-card-preview">
                        <div class="theme-preview-swatch" style="background: ${swatchColor}"></div>
                        <span class="theme-preview-text">${theme.font} · ${theme.size} · ${theme.icons}</span>
                    </div>
                </div>
            `;
        }

        container.innerHTML = html;

        // Event listeners
        const themeCards = container.querySelectorAll('.theme-card');
        themeCards.forEach(card => {
            card.addEventListener('click', function() {
                const themeKey = this.dataset.theme;
                applyPresetTheme(themeKey);
            });
        });
    }

    /**
     * Aplica tema pré-definido
     */
    function applyPresetTheme(themeKey) {
        if (window.GLPIPresetThemes) {
            window.GLPIPresetThemes.applyTheme(themeKey).then(function() {
                // Atualizar todos os previews
                updateColorPreview();
                updateFontPreview();
                updateSizePreview();
                updateIconsPreview();
                renderThemesGrid(); // Re-render para atualizar badge ativo
            }).catch(function(err) {
                console.log('[personalizacao] Aplicação de tema cancelada:', err);
            });
        }
    }

    /**
     * Inicialização
     */
    function init() {
        // Renderizar temas pré-definidos
        renderThemesGrid();

        // Atualizar todos os previews
        updateColorPreview();
        updateFontPreview();
        updateSizePreview();
        updateIconsPreview();

        // Aplicar estilo de ícones salvo
        const savedIconStyle = localStorage.getItem(STORAGE_KEYS.icons) || 'filled';
        applyIconStyle(savedIconStyle);

        // Botão Cores - usar modal do profile.php
        const btnColor = document.getElementById('btnCustomizeColor');
        if (btnColor) {
            btnColor.addEventListener('click', function() {
                // Importar modal de cores do profile.php
                loadColorModal();
            });
        }

        // Botão Fonte - usar modal do profile.php
        const btnFont = document.getElementById('btnCustomizeFont');
        if (btnFont) {
            btnFont.addEventListener('click', function() {
                loadFontModal();
            });
        }

        // Botão Tamanho - usar modal do profile.php
        const btnSize = document.getElementById('btnCustomizeSize');
        if (btnSize) {
            btnSize.addEventListener('click', function() {
                loadSizeModal();
            });
        }

        // Botão Ícones - modal local
        const btnIcons = document.getElementById('btnCustomizeIcons');
        if (btnIcons) {
            btnIcons.addEventListener('click', openIconsModal);
        }

        // Botão Reset
        const btnReset = document.getElementById('btnResetAll');
        if (btnReset) {
            btnReset.addEventListener('click', resetAllSettings);
        }

        // Botão Exportar
        const btnExport = document.getElementById('btnExportTheme');
        if (btnExport) {
            btnExport.addEventListener('click', exportTheme);
        }

        // Botão Importar
        const btnImport = document.getElementById('btnImportTheme');
        const fileInput = document.getElementById('importThemeFile');
        if (btnImport && fileInput) {
            btnImport.addEventListener('click', function() {
                fileInput.click();
            });

            fileInput.addEventListener('change', function(e) {
                if (e.target.files.length > 0) {
                    importTheme(e.target.files[0]);
                }
            });
        }

        // Listener para mudanças no localStorage (sincronizar entre abas)
        window.addEventListener('storage', function(e) {
            if (e.key === STORAGE_KEYS.color) {
                updateColorPreview();
            } else if (e.key === STORAGE_KEYS.font) {
                updateFontPreview();
            } else if (e.key === STORAGE_KEYS.size) {
                updateSizePreview();
            } else if (e.key === STORAGE_KEYS.icons) {
                const newStyle = e.newValue || 'filled';
                applyIconStyle(newStyle);
                updateIconsPreview();
            }
        });
    }

    /**
     * Carrega modal de cores
     */
    function loadColorModal() {
        if (window.PersonalizacaoModals) {
            window.PersonalizacaoModals.openColorModal(function(color) {
                updateColorPreview();
            });
        } else {
            console.error('PersonalizacaoModals não carregado');
        }
    }

    /**
     * Carrega modal de fontes
     */
    function loadFontModal() {
        if (window.PersonalizacaoModals) {
            window.PersonalizacaoModals.openFontModal(function(font) {
                updateFontPreview();
            });
        } else {
            console.error('PersonalizacaoModals não carregado');
        }
    }

    /**
     * Carrega modal de tamanhos
     */
    function loadSizeModal() {
        if (window.PersonalizacaoModals) {
            window.PersonalizacaoModals.openSizeModal(function(size) {
                updateSizePreview();
            });
        } else {
            console.error('PersonalizacaoModals não carregado');
        }
    }

    // Iniciar quando DOM estiver pronto
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
