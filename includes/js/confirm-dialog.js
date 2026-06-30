// Sistema de diálogo de confirmação profissional
// Uso: confirmDialog(options).then(confirmed => { if (confirmed) { ... } })

function confirmDialog(options) {
    return new Promise((resolve) => {
        // Criar backdrop
        const backdrop = document.createElement('div');
        backdrop.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.2s ease-out;
        `;

        // Criar modal
        const modal = document.createElement('div');
        modal.style.cssText = `
            background: var(--card, #ffffff);
            border-radius: 12px;
            padding: 0;
            max-width: 480px;
            width: 90%;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            animation: slideIn 0.3s ease-out;
        `;

        const iconColors = {
            warning: '#f59e0b',
            danger: '#ef4444',
            info: '#3b82f6',
            success: '#10b981'
        };

        const iconMap = {
            warning: 'warning',
            danger: 'error_outline',
            info: 'info',
            success: 'check_circle'
        };

        const type = options.type || 'warning';
        const iconColor = iconColors[type];
        const iconName = iconMap[type];

        modal.innerHTML = `
            <div style="padding: 24px;">
                <div style="display: flex; align-items: flex-start; gap: 16px;">
                    <div style="
                        width: 48px;
                        height: 48px;
                        border-radius: 12px;
                        background: ${iconColor}15;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        flex-shrink: 0;
                    ">
                        <span class="material-icons" style="color: ${iconColor}; font-size: 28px;">${iconName}</span>
                    </div>
                    <div style="flex: 1; padding-top: 4px;">
                        <h3 style="
                            margin: 0 0 8px 0;
                            font-size: 18px;
                            font-weight: 600;
                            color: var(--text, #1f2937);
                        ">${options.title || 'Confirmar ação'}</h3>
                        <p style="
                            margin: 0;
                            font-size: 14px;
                            line-height: 1.6;
                            color: var(--muted, #6b7280);
                        ">${options.message}</p>
                        ${options.details ? `
                            <div style="
                                margin-top: 12px;
                                padding: 12px;
                                background: var(--bg, #f9fafb);
                                border-radius: 8px;
                                font-size: 13px;
                                color: var(--muted, #6b7280);
                            ">${options.details}</div>
                        ` : ''}
                    </div>
                </div>
            </div>
            <div style="
                display: flex;
                gap: 12px;
                padding: 16px 24px;
                background: var(--bg, #f9fafb);
                border-top: 1px solid var(--line, #e5e7eb);
                border-radius: 0 0 12px 12px;
                justify-content: flex-end;
            ">
                <button id="confirm-cancel" style="
                    padding: 10px 20px;
                    border: 1px solid var(--line, #e5e7eb);
                    border-radius: 8px;
                    background: var(--card, #ffffff);
                    color: var(--text, #1f2937);
                    font-size: 14px;
                    font-weight: 500;
                    cursor: pointer;
                    transition: all 0.2s;
                ">${options.cancelText || 'Cancelar'}</button>
                <button id="confirm-ok" style="
                    padding: 10px 20px;
                    border: none;
                    border-radius: 8px;
                    background: ${iconColor};
                    color: white;
                    font-size: 14px;
                    font-weight: 500;
                    cursor: pointer;
                    transition: all 0.2s;
                ">${options.confirmText || 'Confirmar'}</button>
            </div>
        `;

        backdrop.appendChild(modal);
        document.body.appendChild(backdrop);

        // Adicionar animações
        const style = document.createElement('style');
        style.textContent = `
            @keyframes fadeIn {
                from { opacity: 0; }
                to { opacity: 1; }
            }
            @keyframes slideIn {
                from { transform: translateY(-20px); opacity: 0; }
                to { transform: translateY(0); opacity: 1; }
            }
            #confirm-cancel:hover {
                background: var(--bg, #f9fafb) !important;
            }
            #confirm-ok:hover {
                filter: brightness(0.9);
            }
        `;
        document.head.appendChild(style);

        // Eventos
        function close(result) {
            backdrop.style.animation = 'fadeIn 0.2s ease-out reverse';
            setTimeout(() => {
                backdrop.remove();
                style.remove();
                resolve(result);
            }, 200);
        }

        modal.querySelector('#confirm-ok').addEventListener('click', () => close(true));
        modal.querySelector('#confirm-cancel').addEventListener('click', () => close(false));
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) close(false);
        });

        // ESC para fechar
        const escHandler = (e) => {
            if (e.key === 'Escape') {
                close(false);
                document.removeEventListener('keydown', escHandler);
            }
        };
        document.addEventListener('keydown', escHandler);
    });
}
