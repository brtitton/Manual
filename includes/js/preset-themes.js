/**
 * Temas Pré-definidos para GLPI
 * Conjuntos de configurações visuais prontos para aplicar
 */

window.GLPIPresetThemes = (function() {
    'use strict';

    // Definição dos temas pré-definidos
    const presetThemes = {
        default: {
            name: 'Padrão GLPI',
            description: 'Configuração padrão do sistema',
            icon: 'settings_suggest',
            color: 'blue',
            font: 'system',
            size: 'medium',
            icons: 'filled'
        },
        professional: {
            name: 'Profissional',
            description: 'Visual corporativo e elegante',
            icon: 'business_center',
            color: 'dark',
            font: 'roboto',
            size: 'medium',
            icons: 'outlined'
        },
        modern: {
            name: 'Moderno',
            description: 'Design contemporâneo e vibrante',
            icon: 'auto_awesome',
            color: 'purple',
            font: 'poppins',
            size: 'medium',
            icons: 'rounded'
        },
        accessible: {
            name: 'Alto Contraste',
            description: 'Otimizado para acessibilidade',
            icon: 'accessibility_new',
            color: 'dark',
            font: 'opensans',
            size: 'large',
            icons: 'filled'
        },
        comfort: {
            name: 'Conforto Visual',
            description: 'Suave para leitura prolongada',
            icon: 'visibility',
            color: 'teal',
            font: 'opensans',
            size: 'large',
            icons: 'rounded'
        },
        compact: {
            name: 'Compacto',
            description: 'Máximo de informação na tela',
            icon: 'compress',
            color: 'indigo',
            font: 'roboto',
            size: 'small',
            icons: 'sharp'
        },
        energetic: {
            name: 'Energético',
            description: 'Cores vibrantes e dinâmicas',
            icon: 'flash_on',
            color: 'orange',
            font: 'poppins',
            size: 'medium',
            icons: 'filled'
        },
        minimal: {
            name: 'Minimalista',
            description: 'Limpo e essencial',
            icon: 'remove',
            color: 'slate',
            font: 'poppins',
            size: 'medium',
            icons: 'outlined'
        },
        corporateSoft: {
            name: 'Corporativo Suave',
            description: 'Contraste equilibrado para uso diário',
            icon: 'domain',
            color: 'steel',
            font: 'poppins',
            size: 'medium',
            icons: 'rounded'
        },
        executiveSoft: {
            name: 'Executivo Neutro',
            description: 'Tons sóbrios com leitura confortável',
            icon: 'verified',
            color: 'graphite',
            font: 'poppins',
            size: 'medium',
            icons: 'outlined'
        },
        operationsSoft: {
            name: 'Operacional',
            description: 'Verde discreto para rotina de atendimento',
            icon: 'support_agent',
            color: 'sage',
            font: 'poppins',
            size: 'medium',
            icons: 'rounded'
        }
    };

    /**
     * Obtém todos os temas disponíveis
     */
    function getAllThemes() {
        return presetThemes;
    }

    /**
     * Obtém um tema específico
     */
    function getTheme(themeKey) {
        return presetThemes[themeKey] || null;
    }

    /**
     * Aplica um tema pré-definido
     */
    function applyTheme(themeKey, skipConfirmation) {
        const theme = presetThemes[themeKey];

        if (!theme) {
            console.error('[preset-themes] Tema inválido:', themeKey);
            return Promise.reject('Tema não encontrado');
        }

        return new Promise(function(resolve, reject) {
            const confirmApply = function() {
                // Aplicar cor
                if (theme.color && window.applyGLPIColorScheme) {
                    window.applyGLPIColorScheme(theme.color);
                    localStorage.setItem('glpi-banner-color', theme.color);
                }

                // Aplicar fonte
                if (theme.font && window.applyGLPIFontFamily) {
                    window.applyGLPIFontFamily(theme.font);
                    localStorage.setItem('glpi-font-family', theme.font);
                }

                // Aplicar tamanho
                if (theme.size && window.applyGLPIFontSize) {
                    window.applyGLPIFontSize(theme.size);
                    localStorage.setItem('glpi-font-size', theme.size);
                }

                // Aplicar ícones
                if (theme.icons) {
                    localStorage.setItem('glpi-icon-style', theme.icons);
                    // Trigger apply icons (se função existir)
                    if (typeof window.applyGLPIIconStyle === 'function') {
                        window.applyGLPIIconStyle(theme.icons);
                    }
                }

                // Sincronizar com banco
                if (typeof window.CSRF_TOKEN !== 'undefined') {
                    fetch('includes/api/preferences/save_preferences.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            csrf_token: window.CSRF_TOKEN,
                            preferences: {
                                color: theme.color,
                                font: theme.font,
                                size: theme.size,
                                icons: theme.icons
                            }
                        })
                    }).catch(function(err) {
                        console.warn('[preset-themes] Erro ao sincronizar:', err);
                    });
                }

                if (typeof showToast === 'function') {
                    showToast('Tema "' + theme.name + '" aplicado com sucesso!', 'success');
                }

                resolve(theme);
            };

            // Confirmar ou aplicar direto
            if (!skipConfirmation && typeof confirmDialog === 'function') {
                confirmDialog(
                    'Aplicar Tema "' + theme.name + '"?',
                    theme.description + '. Suas configurações atuais serão substituídas.',
                    'info'
                ).then(function(confirmed) {
                    if (confirmed) {
                        confirmApply();
                    } else {
                        reject('Cancelado pelo usuário');
                    }
                });
            } else {
                confirmApply();
            }
        });
    }

    /**
     * Detecta tema atual baseado nas configurações
     */
    function detectCurrentTheme() {
        const currentColor = localStorage.getItem('glpi-banner-color') || 'blue';
        const currentFont = localStorage.getItem('glpi-font-family') || 'system';
        const currentSize = localStorage.getItem('glpi-font-size') || 'medium';
        const currentIcons = localStorage.getItem('glpi-icon-style') || 'filled';

        // Verificar se combina com algum tema pré-definido
        for (const [key, theme] of Object.entries(presetThemes)) {
            if (theme.color === currentColor &&
                theme.font === currentFont &&
                theme.size === currentSize &&
                theme.icons === currentIcons) {
                return key;
            }
        }

        return 'custom'; // Tema personalizado
    }

    /**
     * Exporta configuração atual como tema customizado
     */
    function exportCurrentAsTheme() {
        return {
            name: 'Meu Tema Personalizado',
            description: 'Configuração personalizada',
            color: localStorage.getItem('glpi-banner-color') || 'blue',
            font: localStorage.getItem('glpi-font-family') || 'system',
            size: localStorage.getItem('glpi-font-size') || 'medium',
            icons: localStorage.getItem('glpi-icon-style') || 'filled'
        };
    }

    // API pública
    return {
        getAllThemes: getAllThemes,
        getTheme: getTheme,
        applyTheme: applyTheme,
        detectCurrentTheme: detectCurrentTheme,
        exportCurrentAsTheme: exportCurrentAsTheme
    };

})();
