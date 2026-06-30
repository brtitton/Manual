// Color Picker Profissional
// Inicializa um color picker para um input

function initColorPicker(inputId, initialColor = '#6b7280') {
    const input = document.getElementById(inputId);
    if (!input) return;

    // Cores sugeridas
    const suggestedColors = [
        '#3b82f6', '#10b981', '#ef4444', '#f59e0b',
        '#8b5cf6', '#ec4899', '#6366f1', '#06b6d4',
        '#14b8a6', '#f97316', '#84cc16', '#6b7280',
        '#64748b', '#059669', '#f43f5e', '#7c3aed'
    ];

    // Criar estrutura HTML
    const wrapper = document.createElement('div');
    wrapper.className = 'color-picker-wrapper';
    wrapper.innerHTML = `
        <div class="color-picker-preview" id="${inputId}-preview" style="background: ${initialColor};"></div>
        <div class="color-picker-controls">
            <div class="color-picker-input-group">
                <input type="text"
                       class="color-picker-hex-input"
                       id="${inputId}-hex"
                       placeholder="#000000"
                       maxlength="7"
                       value="${initialColor}">
                <input type="color"
                       class="color-picker-native"
                       id="${inputId}-native"
                       value="${initialColor}">
            </div>
            <span class="color-picker-palette-label">Cores sugeridas:</span>
            <div class="color-picker-palette" id="${inputId}-palette"></div>
        </div>
    `;

    // Substituir input original
    input.style.display = 'none';
    input.parentNode.insertBefore(wrapper, input);

    // Elementos
    const preview = document.getElementById(`${inputId}-preview`);
    const hexInput = document.getElementById(`${inputId}-hex`);
    const nativeInput = document.getElementById(`${inputId}-native`);
    const palette = document.getElementById(`${inputId}-palette`);

    // Criar swatches da paleta
    suggestedColors.forEach(color => {
        const swatch = document.createElement('div');
        swatch.className = 'color-picker-swatch';
        swatch.style.background = color;
        swatch.dataset.color = color;
        swatch.addEventListener('click', () => updateColor(color));
        palette.appendChild(swatch);
    });

    // Função para atualizar cor
    function updateColor(color) {
        color = color.toUpperCase();

        // Validar formato hex
        if (!/^#[0-9A-F]{6}$/i.test(color)) {
            return;
        }

        // Atualizar todos os elementos
        input.value = color;
        preview.style.background = color;
        hexInput.value = color;
        nativeInput.value = color;

        // Destacar swatch ativo
        document.querySelectorAll(`#${inputId}-palette .color-picker-swatch`).forEach(s => {
            s.classList.toggle('active', s.dataset.color.toUpperCase() === color);
        });

        // Disparar evento de mudança no input original
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Event listeners
    hexInput.addEventListener('input', (e) => {
        let value = e.target.value;

        // Adicionar # se não tiver
        if (value && !value.startsWith('#')) {
            value = '#' + value;
            e.target.value = value;
        }

        // Validar e atualizar
        if (/^#[0-9A-F]{6}$/i.test(value)) {
            updateColor(value);
        }
    });

    hexInput.addEventListener('blur', (e) => {
        // Se inválido, restaurar valor anterior
        if (!/^#[0-9A-F]{6}$/i.test(e.target.value)) {
            e.target.value = input.value;
        }
    });

    nativeInput.addEventListener('input', (e) => {
        updateColor(e.target.value);
    });

    preview.addEventListener('click', () => {
        nativeInput.click();
    });

    // Definir cor inicial
    updateColor(initialColor);
}

// Auto-inicializar color pickers ao carregar a página
document.addEventListener('DOMContentLoaded', function() {
    // Buscar inputs type="color" com classe .color-picker-auto
    document.querySelectorAll('input[type="color"].color-picker-auto').forEach(input => {
        initColorPicker(input.id, input.value || input.getAttribute('data-default') || '#6b7280');
    });
});
