/**
 * Sistema de Personalização Visual GLPI
 * Carrega e aplica cores, fontes e tamanhos escolhidos pelo usuário no perfil
 */

(function() {
    'use strict';

    var STORAGE_KEYS = {
        color: 'glpi-banner-color',
        font: 'glpi-font-family',
        size: 'glpi-font-size'
    };

    // Definições completas de cores (gradiente + primária + escura)
    var colorSchemes = {
        blue: {
            gradient: 'linear-gradient(135deg, #2f86d3 0%, #5ba4e8 100%)',
            primary: '#2f86d3',
            primaryDark: '#236db0'
        },
        green: {
            gradient: 'linear-gradient(135deg, #10b981 0%, #059669 100%)',
            primary: '#10b981',
            primaryDark: '#059669'
        },
        purple: {
            gradient: 'linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)',
            primary: '#8b5cf6',
            primaryDark: '#7c3aed'
        },
        red: {
            gradient: 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)',
            primary: '#ef4444',
            primaryDark: '#dc2626'
        },
        orange: {
            gradient: 'linear-gradient(135deg, #f97316 0%, #ea580c 100%)',
            primary: '#f97316',
            primaryDark: '#ea580c'
        },
        pink: {
            gradient: 'linear-gradient(135deg, #ec4899 0%, #db2777 100%)',
            primary: '#ec4899',
            primaryDark: '#db2777'
        },
        amber: {
            gradient: 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)',
            primary: '#f59e0b',
            primaryDark: '#d97706'
        },
        lime: {
            gradient: 'linear-gradient(135deg, #84cc16 0%, #65a30d 100%)',
            primary: '#84cc16',
            primaryDark: '#65a30d'
        },
        cyan: {
            gradient: 'linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)',
            primary: '#06b6d4',
            primaryDark: '#0891b2'
        },
        teal: {
            gradient: 'linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)',
            primary: '#14b8a6',
            primaryDark: '#0d9488'
        },
        indigo: {
            gradient: 'linear-gradient(135deg, #6366f1 0%, #4f46e5 100%)',
            primary: '#6366f1',
            primaryDark: '#4f46e5'
        },
        sky: {
            gradient: 'linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%)',
            primary: '#0ea5e9',
            primaryDark: '#0284c7'
        },
        dark: {
            gradient: 'linear-gradient(135deg, #374151 0%, #1f2937 100%)',
            primary: '#374151',
            primaryDark: '#1f2937'
        },
        slate: {
            gradient: 'linear-gradient(135deg, #64748b 0%, #475569 100%)',
            primary: '#64748b',
            primaryDark: '#475569'
        },
        emerald: {
            gradient: 'linear-gradient(135deg, #059669 0%, #047857 100%)',
            primary: '#059669',
            primaryDark: '#047857'
        },
        rose: {
            gradient: 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)',
            primary: '#f43f5e',
            primaryDark: '#e11d48'
        },
        steel: {
            gradient: 'linear-gradient(135deg, #3b82a0 0%, #25637a 100%)',
            primary: '#3b82a0',
            primaryDark: '#25637a'
        },
        sage: {
            gradient: 'linear-gradient(135deg, #4f8a6d 0%, #2f6b55 100%)',
            primary: '#4f8a6d',
            primaryDark: '#2f6b55'
        },
        graphite: {
            gradient: 'linear-gradient(135deg, #53606f 0%, #334155 100%)',
            primary: '#53606f',
            primaryDark: '#334155'
        },
        gold: {
            gradient: 'linear-gradient(135deg, #d59b2d 0%, #b7791f 100%)',
            primary: '#d59b2d',
            primaryDark: '#9a5f12'
        },
        petrol: {
            gradient: 'linear-gradient(135deg, #16786f 0%, #115e59 100%)',
            primary: '#16786f',
            primaryDark: '#115e59'
        },
        wine: {
            gradient: 'linear-gradient(135deg, #a83f5f 0%, #842043 100%)',
            primary: '#a83f5f',
            primaryDark: '#842043'
        },

        // ── Tons claros / pastel — leveza e arejamento ────────────────────────
        mint:     { gradient: 'linear-gradient(135deg, #6ee7b7 0%, #34d399 100%)', primary: '#34d399', primaryDark: '#10b981' },
        lavender: { gradient: 'linear-gradient(135deg, #c4b5fd 0%, #a78bfa 100%)', primary: '#a78bfa', primaryDark: '#8b5cf6' },
        peach:    { gradient: 'linear-gradient(135deg, #fdba74 0%, #fb923c 100%)', primary: '#fb923c', primaryDark: '#f97316' },
        coral:    { gradient: 'linear-gradient(135deg, #fda4af 0%, #fb7185 100%)', primary: '#fb7185', primaryDark: '#f43f5e' },
        powder:   { gradient: 'linear-gradient(135deg, #93c5fd 0%, #60a5fa 100%)', primary: '#60a5fa', primaryDark: '#3b82f6' },
        butter:   { gradient: 'linear-gradient(135deg, #fde68a 0%, #fcd34d 100%)', primary: '#eab308', primaryDark: '#ca8a04' },
        cloud:    { gradient: 'linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%)', primary: '#38bdf8', primaryDark: '#0ea5e9' },
        snow:     { gradient: 'linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%)', primary: '#94a3b8', primaryDark: '#64748b' },
        vanilla:  { gradient: 'linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%)', primary: '#fb923c', primaryDark: '#ea580c' },
        blush:    { gradient: 'linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%)', primary: '#fb7185', primaryDark: '#e11d48' },
        seafoam:  { gradient: 'linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 100%)', primary: '#2dd4bf', primaryDark: '#0d9488' },
        skyblue:  { gradient: 'linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%)', primary: '#38bdf8', primaryDark: '#0284c7' },
        lilac:    { gradient: 'linear-gradient(135deg, #faf5ff 0%, #f3e8ff 100%)', primary: '#c084fc', primaryDark: '#9333ea' },
        cream:    { gradient: 'linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%)', primary: '#fbbf24', primaryDark: '#d97706' },
        pearl:    { gradient: 'linear-gradient(135deg, #fafaf9 0%, #f5f5f4 100%)', primary: '#a8a29e', primaryDark: '#78716c' },
        morning:  { gradient: 'linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%)', primary: '#4ade80', primaryDark: '#16a34a' },
        breeze:   { gradient: 'linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%)', primary: '#a78bfa', primaryDark: '#7c3aed' },
        mist:     { gradient: 'linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%)', primary: '#cbd5e1', primaryDark: '#64748b' },
        dawn:     { gradient: 'linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%)', primary: '#fdba74', primaryDark: '#f97316' },
        honey:    { gradient: 'linear-gradient(135deg, #fefce8 0%, #fef9c3 100%)', primary: '#facc15', primaryDark: '#ca8a04' },
        fern:     { gradient: 'linear-gradient(135deg, #f7fee7 0%, #ecfccb 100%)', primary: '#84cc16', primaryDark: '#65a30d' },
        aqua:     { gradient: 'linear-gradient(135deg, #ecfeff 0%, #cffafe 100%)', primary: '#22d3ee', primaryDark: '#0891b2' },
        petal:    { gradient: 'linear-gradient(135deg, #fdf2f8 0%, #fce7f3 100%)', primary: '#f472b6', primaryDark: '#db2777' },

        // ── Alto contraste — máxima legibilidade (WCAG AA/AAA) ────────────────
        contrast: { gradient: 'linear-gradient(135deg, #000000 0%, #1a1a1a 100%)', primary: '#000000', primaryDark: '#000000' },
        ocean:    { gradient: 'linear-gradient(135deg, #0c4a6e 0%, #082f49 100%)', primary: '#0c4a6e', primaryDark: '#082f49' },
        forest:   { gradient: 'linear-gradient(135deg, #14532d 0%, #0a3a1f 100%)', primary: '#14532d', primaryDark: '#0a3a1f' },
        crimson:  { gradient: 'linear-gradient(135deg, #7f1d1d 0%, #5c1414 100%)', primary: '#7f1d1d', primaryDark: '#5c1414' },
        midnight: { gradient: 'linear-gradient(135deg, #1e1b4b 0%, #0f0c2e 100%)', primary: '#1e1b4b', primaryDark: '#0f0c2e' },
        royal:    { gradient: 'linear-gradient(135deg, #1e3a8a 0%, #1e2a6b 100%)', primary: '#1e3a8a', primaryDark: '#1e2a6b' }
    };

    // Definições de fontes disponíveis
    var fontFamilies = {
        // ── System stack (padrão de cada SO) ──
        system: "-apple-system, BlinkMacSystemFont, 'Segoe UI', 'Roboto', 'Oxygen', 'Ubuntu', sans-serif",

        // ── Fontes baixadas em includes/webfonts/ ──
        roboto:     "'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
        opensans:   "'Open Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
        montserrat: "'Montserrat', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
        poppins:    "'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
        nunito:     "'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",

        // ── Fontes web-safe (já no SO do usuário, sem download) ──
        arial:      "Arial, 'Helvetica Neue', Helvetica, sans-serif",
        calibri:    "Calibri, 'Segoe UI', Tahoma, sans-serif",
        verdana:    "Verdana, Geneva, Tahoma, sans-serif",
        georgia:    "Georgia, 'Times New Roman', Times, serif",
        times:      "'Times New Roman', Times, Georgia, serif",
        lucida:     "'Lucida Sans Unicode', 'Lucida Grande', 'Lucida Sans', sans-serif"
        // Lato e Inter removidas em 2026-06-10 — sem .ttf local disponível
    };

    // Definições de tamanhos de fonte
    var fontSizes = {
        small: { base: '12px', small: '10px', large: '14px', heading: '20px', lineHeight: '1.4' },
        medium: { base: '14px', small: '12px', large: '16px', heading: '24px', lineHeight: '1.5' },
        large: { base: '16px', small: '14px', large: '18px', heading: '28px', lineHeight: '1.6' },
        xlarge: { base: '18px', small: '16px', large: '20px', heading: '32px', lineHeight: '1.7' }
    };

    function hexToRgb(hex) {
        var normalized = String(hex || '').replace('#', '').trim();

        if (normalized.length === 3) {
            normalized = normalized.split('').map(function(part) { return part + part; }).join('');
        }

        var value = parseInt(normalized, 16);
        if (Number.isNaN(value)) {
            return { r: 47, g: 134, b: 211 };
        }

        return {
            r: (value >> 16) & 255,
            g: (value >> 8) & 255,
            b: value & 255
        };
    }

    function rgbaFromHex(hex, alpha) {
        var rgb = hexToRgb(hex);
        return 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', ' + alpha + ')';
    }

    function withDerivedColorTokens(scheme) {
        var primary = scheme.primary || '#2f86d3';
        var primaryDark = scheme.primaryDark || primary;

        return Object.assign({
            soft: rgbaFromHex(primary, '0.10'),
            soft2: rgbaFromHex(primary, '0.16'),
            soft3: rgbaFromHex(primary, '0.22'),
            border: rgbaFromHex(primary, '0.24'),
            hover: rgbaFromHex(primary, '0.12'),
            shadow: rgbaFromHex(primary, '0.18'),
            text: primaryDark
        }, scheme);
    }

    /**
     * Aplica o esquema de cores nas variáveis CSS globais
     */
    function applyColorScheme(schemeName) {
        var scheme = colorSchemes[schemeName];

        if (!scheme) {
            console.warn('[custom-visual] Esquema de cor inválido:', schemeName);
            scheme = colorSchemes.blue; // fallback
        }

        scheme = withDerivedColorTokens(scheme);

        // Aplicar nas variáveis CSS globais do :root
        var root = document.documentElement;
        root.style.setProperty('--custom-gradient', scheme.gradient);
        root.style.setProperty('--custom-primary', scheme.primary);
        var _rgb = hexToRgb(scheme.primary || '#2f86d3');
        root.style.setProperty('--custom-primary-rgb', _rgb.r + ', ' + _rgb.g + ', ' + _rgb.b);
        root.style.setProperty('--custom-primary-dark', scheme.primaryDark);
        root.style.setProperty('--custom-primary-soft', scheme.soft);
        root.style.setProperty('--custom-primary-soft-2', scheme.soft2);
        root.style.setProperty('--custom-primary-soft-3', scheme.soft3);
        root.style.setProperty('--custom-primary-border', scheme.border);
        root.style.setProperty('--custom-primary-hover', scheme.hover);
        root.style.setProperty('--custom-primary-shadow', scheme.shadow);
        root.style.setProperty('--custom-primary-text', scheme.text);
    }

    /**
     * Aplica a fonte escolhida
     */
    function applyFontFamily(fontName) {
        var fontFamily = fontFamilies[fontName];

        if (!fontFamily) {
            console.warn('[custom-visual] Fonte inválida:', fontName);
            fontFamily = fontFamilies.system; // fallback
        }

        var root = document.documentElement;
        root.style.setProperty('--custom-font-family', fontFamily);
    }

    /**
     * Aplica o tamanho de fonte escolhido
     */
    function applyFontSize(sizeName) {
        var sizes = fontSizes[sizeName];

        if (!sizes) {
            console.warn('[custom-visual] Tamanho inválido:', sizeName);
            sizes = fontSizes.medium; // fallback
        }

        var root = document.documentElement;
        root.style.setProperty('--custom-font-size-base', sizes.base);
        root.style.setProperty('--custom-font-size-small', sizes.small);
        root.style.setProperty('--custom-font-size-large', sizes.large);
        root.style.setProperty('--custom-font-size-heading', sizes.heading);
        root.style.setProperty('--custom-line-height', sizes.lineHeight);
    }

    /**
     * Carrega todas as personalizações salvas e aplica
     */
    function loadAndApplyAllCustomizations() {
        try {
            var savedColor = localStorage.getItem(STORAGE_KEYS.color) || 'green';
            var savedFont = localStorage.getItem(STORAGE_KEYS.font) || 'system';
            var savedSize = localStorage.getItem(STORAGE_KEYS.size) || 'medium';

            applyColorScheme(savedColor);
            applyFontFamily(savedFont);
            applyFontSize(savedSize);
        } catch (e) {
            console.warn('[custom-visual] Erro ao carregar personalizações:', e);
        }
    }

    /**
     * Salva e aplica uma personalização específica
     */
    function saveAndApplyCustomization(type, value) {
        try {
            switch (type) {
                case 'color':
                    localStorage.setItem(STORAGE_KEYS.color, value);
                    applyColorScheme(value);
                    break;
                case 'font':
                    localStorage.setItem(STORAGE_KEYS.font, value);
                    applyFontFamily(value);
                    break;
                case 'size':
                    localStorage.setItem(STORAGE_KEYS.size, value);
                    applyFontSize(value);
                    break;
            }

            // Marcar timestamp de alteração local (protege contra override do banco por 60s)
            localStorage.setItem('glpi-prefs-saved-at', String(Date.now()));

            // Sincronizar com banco de dados
            syncPreferenceToDatabase(type, value);
        } catch (e) {
            console.warn('[custom-visual] Erro ao salvar personalização:', e);
        }
    }

    /**
     * Sincroniza preferência com banco de dados
     */
    function syncPreferenceToDatabase(key, value) {
        var csrfToken = window.GLPI_CSRF_TOKEN || window.CSRF_TOKEN;
        if (typeof csrfToken === 'undefined') {
            console.warn('[custom-visual] CSRF token não disponível');
            return;
        }

        var preferences = {};
        preferences[key] = value;

        var glpiBase = (typeof window.GLPI_BASE !== 'undefined') ? window.GLPI_BASE : '';
        fetch(glpiBase + 'includes/api/preferences/save_preferences.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                csrf_token: csrfToken,
                preferences: preferences
            })
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error('Erro ao salvar no banco: ' + response.status);
            }
            return response.json();
        })
        .then(function(data) {
            if (data.success) {
                console.log('[custom-visual] Preferência sincronizada com banco:', key);
            } else {
                console.warn('[custom-visual] Erro ao sincronizar:', data.message);
            }
        })
        .catch(function(error) {
            console.warn('[custom-visual] Erro ao sincronizar preferência:', error);
        });
    }

    /**
     * Carrega preferências do banco de dados
     */
    function loadPreferencesFromDatabase() {
        var glpiBase = (typeof window.GLPI_BASE !== 'undefined') ? window.GLPI_BASE : '';
        fetch(glpiBase + 'includes/api/preferences/get_preferences.php')
            .then(function(response) {
                return response.text().then(function(raw) {
                    var data = {};
                    try {
                        data = raw ? JSON.parse(raw) : {};
                    } catch (error) {
                        var parseError = new Error('Resposta inválida ao carregar preferências: HTTP ' + response.status);
                        parseError.raw = raw ? raw.replace(/\s+/g, ' ').slice(0, 220) : '';
                        throw parseError;
                    }

                    if (!response.ok || data.success === false) {
                        var apiError = new Error((data && data.message) || 'Erro ao carregar do banco: ' + response.status);
                        apiError.status = response.status;
                        apiError.payload = data;
                        apiError.diagnosticCode = data.diagnostic_code || null;
                        throw apiError;
                    }

                    return data;
                });
            })
            .then(function(data) {
                if (data.warning) {
                    console.warn('[custom-visual] Preferências usando fallback local:', {
                        warning: data.warning,
                        diagnosticCode: data.diagnostic_code || null
                    });
                }

                if (data.success && data.preferences) {
                    // Banco tem prioridade, EXCETO se houve alteração local nos últimos 60s
                    // (evita que carregamento async do banco reverta mudança recente do usuário)
                    var lastSaved = parseInt(localStorage.getItem('glpi-prefs-saved-at') || '0', 10);
                    var age = Date.now() - lastSaved;
                    var recentChange = age < 60000; // 60 segundos

                    if (recentChange) {
                        console.log('[custom-visual] Alteração local recente (' + Math.round(age/1000) + 's atrás) — banco ignorado neste carregamento.');
                    } else {
                        if (data.preferences.color) {
                            localStorage.setItem(STORAGE_KEYS.color, data.preferences.color);
                        }
                        if (data.preferences.font) {
                            localStorage.setItem(STORAGE_KEYS.font, data.preferences.font);
                        }
                        if (data.preferences.size) {
                            localStorage.setItem(STORAGE_KEYS.size, data.preferences.size);
                        }
                        if (data.preferences.icons) {
                            localStorage.setItem('glpi-icon-style', data.preferences.icons);
                        }
                    }

                    // Aplicar todas (localStorage pode ter sido atualizado ou mantido)
                    loadAndApplyAllCustomizations();
                }
            })
            .catch(function(error) {
                if (error && (error.payload || error.diagnosticCode || error.raw)) {
                    console.groupCollapsed('[custom-visual] Erro ao carregar preferências do banco');
                    console.warn('Mensagem:', error.message);
                    if (error.status) console.info('HTTP:', error.status);
                    if (error.diagnosticCode) console.info('Código diagnóstico:', error.diagnosticCode);
                    if (error.payload) console.info('Resposta:', error.payload);
                    if (error.raw) console.info('Trecho bruto:', error.raw);
                    console.groupEnd();
                } else {
                    console.warn('[custom-visual] Erro ao carregar preferências do banco:', error);
                }
                // Fallback: usa localStorage
                loadAndApplyAllCustomizations();
            });
    }

    // Aplicar localStorage imediatamente (cobre a página de login que não tem sidebar/PHP session)
    // NOTA: nas páginas autenticadas o user_theme.php (via sidebar.php) já injetou as variáveis
    // corretas via PHP Session — esse loadAndApply apenas confirma o localStorage local.
    // NÃO chamamos loadPreferencesFromDatabase() — o PHP Session é a fonte de verdade.
    loadAndApplyAllCustomizations();

    // Expor funções globais para serem usadas em outras páginas
    window.applyGLPIColorScheme = applyColorScheme;
    window.applyGLPIFontFamily = applyFontFamily;
    window.applyGLPIFontSize = applyFontSize;
    window.saveGLPICustomization = saveAndApplyCustomization;
    window.loadGLPICustomizations = loadAndApplyAllCustomizations;

    // Listener para mudanças no localStorage (sincronizar entre abas)
    window.addEventListener('storage', function(e) {
        if (e.key === STORAGE_KEYS.color && e.newValue) {
            applyColorScheme(e.newValue);
        } else if (e.key === STORAGE_KEYS.font && e.newValue) {
            applyFontFamily(e.newValue);
        } else if (e.key === STORAGE_KEYS.size && e.newValue) {
            applyFontSize(e.newValue);
        }
    });

})();
