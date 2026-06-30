// ===== users.js =====
console.log("users.js carregado!");

document.addEventListener("DOMContentLoaded", function () {
    console.log("✅ DOM pronto!");

    initSidebar();
    initModal();
    initFilters();
    initPasswordToggle();
    initPasswordStrength();
    initFieldMasksAndValidation();
    initTableActions();
    initSearch();
    initNotifyBadge();
});

// ===========================
// TOAST NOTIFICATION SYSTEM
// ===========================
// showToast de users.js — delega 100% para window.showToast (toast.js central, tema do usuário)
function showToast(message, type = 'success') {
    if (window.showToast && window.showToast !== showToast) {
        window.showToast(message, type);
    } else {
        console[type === 'error' ? 'error' : 'log']('[toast]', message);
    }
}

// ===========================
// MÁSCARAS E VALIDAÇÕES
// ===========================
function onlyDigits(value) {
    return String(value || '').replace(/\D/g, '');
}

function maskCpf(value) {
    return onlyDigits(value)
        .slice(0, 11)
        .replace(/(\d{3})(\d)/, '$1.$2')
        .replace(/(\d{3})(\d)/, '$1.$2')
        .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
}

function maskPhone(value) {
    const digits = onlyDigits(value).slice(0, 11);

    if (digits.length <= 10) {
        return digits
            .replace(/(\d{2})(\d)/, '($1) $2')
            .replace(/(\d{4})(\d)/, '$1-$2');
    }

    return digits
        .replace(/(\d{2})(\d)/, '($1) $2')
        .replace(/(\d{5})(\d)/, '$1-$2');
}

function isValidCpf(value) {
    const cpf = onlyDigits(value);

    if (cpf === '00000000000') return true;
    if (cpf.length !== 11 || /^(\d)\1+$/.test(cpf)) return false;

    let sum = 0;
    for (let i = 0; i < 9; i++) sum += Number(cpf[i]) * (10 - i);
    let digit = 11 - (sum % 11);
    if (digit >= 10) digit = 0;
    if (digit !== Number(cpf[9])) return false;

    sum = 0;
    for (let i = 0; i < 10; i++) sum += Number(cpf[i]) * (11 - i);
    digit = 11 - (sum % 11);
    if (digit >= 10) digit = 0;

    return digit === Number(cpf[10]);
}

function isValidEmail(value) {
    const email = String(value || '').trim();
    if (!email) return true;
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email);
}

function normalizeConsent(value) {
    const normalized = String(value || '')
        .trim()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

    return normalized === 'sim' ? 'sim' : 'nao';
}

function normalizeNivel(value) {
    const raw = String(value || '').trim().toLowerCase();
    const ascii = raw.normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    if (ascii === 'admin' || ascii === 'administrador') return 'admin';
    if (ascii === 'dev' || ascii === 'desenvolvedor' || ascii === 'developer') return 'dev';
    if (ascii === 'tecnico') return 'técnico';
    return 'usuário';
}

function setFieldValue(id, value) {
    const field = document.getElementById(id);
    if (field) field.value = value ?? '';
}

function setSelectValue(id, value, fallback = '') {
    const select = document.getElementById(id);
    if (!select) return;

    const finalValue = value || fallback;
    const exists = Array.from(select.options || []).some(option => option.value === finalValue);
    select.value = exists ? finalValue : fallback;
}

function setFieldState(input, message = '', state = 'neutral') {
    if (!input) return;

    const container = input.closest('.input-container');
    const feedback = document.querySelector(`[data-feedback-for="${input.id}"]`);

    container?.classList.remove('has-error', 'has-success');

    if (state === 'error') container?.classList.add('has-error');
    if (state === 'success') container?.classList.add('has-success');

    if (feedback) feedback.textContent = message;
}

function validateUserFormFields({ showEmpty = false } = {}) {
    const cpf = document.getElementById('user-cpf');
    const telefone = document.getElementById('user-telefone');
    const email = document.getElementById('user-email');
    const emailParticular = document.getElementById('user-email_particular');

    let valid = true;

    if (cpf) {
        const digits = onlyDigits(cpf.value);
        if (digits && !isValidCpf(digits)) {
            setFieldState(cpf, 'CPF inválido.', 'error');
            valid = false;
        } else if (digits) {
            setFieldState(cpf, '', 'success');
        } else {
            setFieldState(cpf);
        }
    }

    if (telefone) {
        const digits = onlyDigits(telefone.value);
        if (digits && (digits.length < 10 || digits.length > 11)) {
            setFieldState(telefone, 'Telefone deve ter DDD e 8 ou 9 dígitos.', 'error');
            valid = false;
        } else if (digits) {
            setFieldState(telefone, '', 'success');
        } else {
            setFieldState(telefone);
        }
    }

    if (email) {
        if (!email.value.trim() && showEmpty) {
            setFieldState(email, 'E-mail institucional é obrigatório.', 'error');
            valid = false;
        } else if (!isValidEmail(email.value)) {
            setFieldState(email, 'E-mail inválido.', 'error');
            valid = false;
        } else if (email.value.trim()) {
            setFieldState(email, '', 'success');
        } else {
            setFieldState(email);
        }
    }

    if (emailParticular) {
        if (!isValidEmail(emailParticular.value)) {
            setFieldState(emailParticular, 'E-mail pessoal inválido.', 'error');
            valid = false;
        } else if (emailParticular.value.trim()) {
            setFieldState(emailParticular, '', 'success');
        } else {
            setFieldState(emailParticular);
        }
    }

    return valid;
}

function initFieldMasksAndValidation() {
    const cpf = document.getElementById('user-cpf');
    const telefone = document.getElementById('user-telefone');
    const email = document.getElementById('user-email');
    const emailParticular = document.getElementById('user-email_particular');

    cpf?.addEventListener('input', function () {
        this.value = maskCpf(this.value);
        validateUserFormFields();
    });

    telefone?.addEventListener('input', function () {
        this.value = maskPhone(this.value);
        validateUserFormFields();
    });

    email?.addEventListener('blur', () => validateUserFormFields());
    emailParticular?.addEventListener('blur', () => validateUserFormFields());
}

// ===========================
// CONFIRM DIALOG
// ===========================
(function injectConfirmStyles() {
    const style = document.createElement("style");
    style.textContent = `
        .confirm-overlay {
            position: fixed; top: 0; left: 0;
            width: 100%; height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex; align-items: center; justify-content: center;
            z-index: 10001;
            opacity: 0; transition: opacity 0.3s ease;
        }
        .confirm-overlay.show { opacity: 1; }
        .confirm-dialog {
            background: white; border-radius: 12px;
            padding: 30px; max-width: 400px; width: 90%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            transform: scale(0.9); transition: transform 0.3s ease;
        }
        .confirm-overlay.show .confirm-dialog { transform: scale(1); }
        .confirm-dialog h3  { margin-bottom: 15px; color: #333; }
        .confirm-dialog p   { margin-bottom: 25px; color: #666; line-height: 1.5; white-space: pre-line; }
        .confirm-input-group { margin-bottom: 20px; }
        .confirm-input-group input {
            width: 100%; padding: 10px; border: 1px solid #ddd;
            border-radius: 6px; font-size: 14px; box-sizing: border-box;
        }
        .confirm-buttons { display: flex; justify-content: flex-end; gap: 10px; }
        .confirm-buttons button {
            padding: 10px 20px; border-radius: 6px; border: none;
            cursor: pointer; font-weight: 500; transition: all 0.2s;
        }
        .confirm-cancel { background: #f8f9fa; color: #666; }
        .confirm-cancel:hover { background: #e9ecef; }
        .confirm-ok { background: #dc3545; color: white; }
        .confirm-ok:hover:not(:disabled) {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(220,53,69,0.3);
        }
        .confirm-ok:disabled { opacity: 0.5; cursor: not-allowed; }
        html[data-theme="dark"] .confirm-dialog {
            background: #172033;
            box-shadow: 0 20px 60px rgba(0,0,0,0.6);
            border: 1px solid #2b3a52;
        }
        html[data-theme="dark"] .confirm-dialog h3 { color: #f8fbff; }
        html[data-theme="dark"] .confirm-dialog p  { color: #b8c7da; }
        html[data-theme="dark"] .confirm-input-group input {
            background: #101827; color: #f8fbff; border-color: #33445f;
        }
        html[data-theme="dark"] .confirm-cancel {
            background: #101827; color: #dce8f5; border: 1px solid #33445f;
        }
        html[data-theme="dark"] .confirm-cancel:hover { background: #1d2b42; }
    `;
    document.head.appendChild(style);
})();

/**
 * @param {string}   title
 * @param {string}   message
 * @param {Function} onConfirm
 * @param {string|null} confirmWord  - se informado, usuário precisa digitar a palavra para confirmar
 */
function showConfirmDialog(title, message, onConfirm, confirmWord = null) {
    const existing = document.querySelector('.confirm-overlay');
    if (existing) existing.remove();

    const overlay = document.createElement('div');
    overlay.className = 'confirm-overlay';

    overlay.innerHTML = `
        <div class="confirm-dialog">
            <h3>${title}</h3>
            <p>${message}</p>
            ${confirmWord ? `
                <div class="confirm-input-group">
                    <input type="text" id="confirmWord" placeholder="Digite '${confirmWord}' para confirmar">
                </div>` : ''}
            <div class="confirm-buttons">
                <button class="confirm-cancel">Cancelar</button>
                <button class="confirm-ok" ${confirmWord ? 'disabled' : ''}>Confirmar</button>
            </div>
        </div>
    `;
    document.body.appendChild(overlay);
    setTimeout(() => overlay.classList.add('show'), 10);

    const okBtn     = overlay.querySelector('.confirm-ok');
    const cancelBtn = overlay.querySelector('.confirm-cancel');
    const wordInput = overlay.querySelector('#confirmWord');

    if (wordInput && confirmWord) {
        wordInput.addEventListener('input', function () {
            okBtn.disabled = this.value !== confirmWord;
        });
    }

    function close() {
        overlay.classList.remove('show');
        setTimeout(() => overlay.remove(), 300);
    }

    cancelBtn.addEventListener('click', close);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
    okBtn.addEventListener('click', () => {
        if (okBtn.disabled) return;
        close();
        setTimeout(onConfirm, 300);
    });

    return overlay;
}

// ===========================
// SIDEBAR
// ===========================
function initSidebar() {
    document.querySelectorAll('.submenu-toggle').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            this.parentElement.classList.toggle('open');
        });
    });

    const btn     = document.getElementById('sidebar-toggle');
    const icon    = document.getElementById('sidebar-toggle-icon');
    const sidebar = document.querySelector('.sidebar');

    function updateBtnPosition() {
        if (!btn || !sidebar) return;
        if (sidebar.classList.contains('fixa') || sidebar.matches(':hover')) {
            btn.classList.add('expanded');
        } else {
            btn.classList.remove('expanded');
        }
    }

    if (btn && sidebar && icon) {
        btn.addEventListener('click', function () {
            sidebar.classList.toggle('fixa');
            icon.textContent = sidebar.classList.contains('fixa') ? 'close' : 'chevron_right';
            updateBtnPosition();
        });
        sidebar.addEventListener('mouseenter', updateBtnPosition);
        sidebar.addEventListener('mouseleave', updateBtnPosition);
        updateBtnPosition();
    }
}

// ===========================
// MODAL (ADICIONAR / EDITAR)
// ===========================
function initModal() {
    const modal  = document.getElementById('addUserModal');
    const btnAdd = document.querySelector('.add-user-button');
    const btnClose = document.getElementById('closeAddModal');
    const btnBack = document.getElementById('backUsersBtn');
    const form   = document.getElementById('addUserForm');

    if (btnAdd && modal) {
        btnAdd.addEventListener('click', function () {
            resetModalParaAdicionar();
            modal.classList.add('is-open');
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        });
    }

    function fecharModal() {
        if (!modal) return;
        modal.classList.remove('is-open');
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
        resetModalParaAdicionar();
    }

    if (btnClose) btnClose.addEventListener('click', fecharModal);
    if (btnBack) btnBack.addEventListener('click', fecharModal);

    // Fechamento apenas pelo botão X e Voltar — clique fora não fecha o formulário.

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const editId = document.getElementById('edit-id');
            editId ? atualizarUsuario() : salvarUsuario();
        });
    }
}

// ===========================
// PREENCHER MODAL DE EDIÇÃO
// ===========================
function preencherModalEdicao(userData) {
    const modal  = document.getElementById('addUserModal');
    const titulo = modal.querySelector('h2');
    const form   = document.getElementById('addUserForm');
    const saveBtn = document.getElementById('saveUserBtn');
    const backBtn = document.getElementById('backUsersBtn');

    titulo.textContent = 'Editar Usuário';

    // Remover campo hidden de ID anterior e adicionar novo
    const oldId = document.getElementById('edit-id');
    if (oldId) oldId.remove();

    const idField = document.createElement('input');
    idField.type  = 'hidden';
    idField.id    = 'edit-id';
    idField.name  = 'id';
    idField.value = userData.id;
    form.prepend(idField);

    // ── Campos de texto ──────────────────────────────────────────
    setFieldValue('user-name', userData.nome);
    setFieldValue('user-email', userData.email);
    setFieldValue('user-usuario', userData.usuario);
    setFieldValue('user-cpf', maskCpf(userData.cpf || ''));
    setSelectValue('user-nivel', normalizeNivel(userData.nivel), 'usuário');
    setFieldValue('user-grupo', userData.grupo);
	setFieldValue('user-matricula', userData.matricula);
    setFieldValue('user-cargo', userData.cargo);
    setFieldValue('user-setor', userData.setor);
    setFieldValue('user-telefone', maskPhone(userData.telefone || ''));

    // ── E-mail particular ─────────────────────────────────────────
    const emailPartInput = document.getElementById('user-email_particular');
    if (emailPartInput) emailPartInput.value = userData.email_particular || '';

    // ── Selects de consentimento (IDs sem prefixo "user-") ────────
    const selEmailPart = document.getElementById('concorda_email_particular');
    if (selEmailPart) selEmailPart.value = normalizeConsent(userData.concorda_email_particular);

    const selTelPart = document.getElementById('concorda_tel_particular');
    if (selTelPart) selTelPart.value = normalizeConsent(userData.concorda_tel_particular);

    validateUserFormFields();

    // ── Senha – limpar ────────────────────────────────────────────
    document.getElementById('user-password').value    = '';
    document.getElementById('confirm-password').value = '';
    document.getElementById('password-strength').textContent = '';

    if (saveBtn) saveBtn.textContent = 'Atualizar';
    if (backBtn) backBtn.classList.remove('is-hidden');

    setModalPasswordMode(false);

    modal.classList.add('is-open');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

// ===========================
// RESETAR MODAL PARA ADICIONAR
// ===========================
function resetModalParaAdicionar() {
    const modal   = document.getElementById('addUserModal');
    if (!modal) return;
    const titulo  = modal.querySelector('h2');
    const form    = document.getElementById('addUserForm');
    const saveBtn = document.getElementById('saveUserBtn');
    const backBtn = document.getElementById('backUsersBtn');

    if (titulo)  titulo.textContent = 'Adicionar Novo Usuário';
    if (saveBtn) saveBtn.textContent = 'Cadastrar';
    if (backBtn) backBtn.classList.remove('is-hidden');

    const idField = document.getElementById('edit-id');
    if (idField) idField.remove();

    if (form) {
        form.reset();
        const strengthEl = document.getElementById('password-strength');
        if (strengthEl) strengthEl.textContent = '';
    }

    const selEmailPart = document.getElementById('concorda_email_particular');
    if (selEmailPart) selEmailPart.value = 'nao';

    const selTelPart = document.getElementById('concorda_tel_particular');
    if (selTelPart) selTelPart.value = 'nao';

    setModalPasswordMode(true);
}

function setModalPasswordMode(isRequired) {
    const password = document.getElementById('user-password');
    const confirm = document.getElementById('confirm-password');
    const terms = document.getElementById('terms');

    if (password) {
        password.required = isRequired;
        password.placeholder = isRequired ? '' : 'Preencha apenas se desejar alterar';
    }

    if (confirm) {
        confirm.required = isRequired;
        confirm.placeholder = isRequired ? '' : 'Repita a nova senha';
    }

    if (terms) {
        terms.required = isRequired;
        terms.closest('.checkbox-label')?.classList.toggle('is-hidden', !isRequired);
    }
}

// ===========================
// SALVAR USUÁRIO (NOVO)
// ===========================
function salvarUsuario() {
    const form  = document.getElementById('addUserForm');
    const senha = document.getElementById('user-password').value;
    const conf  = document.getElementById('confirm-password').value;

    if (!senha || !conf) {
        showToast('Preencha a senha e a confirmação', 'error');
        return;
    }
    if (senha !== conf) {
        showToast('As senhas não conferem!', 'error');
        return;
    }
    if (checkPasswordStrength(senha).strength < 3) {
        showToast('A senha não atende aos critérios de segurança mínimos', 'error');
        return;
    }

    if (!validateUserFormFields({ showEmpty: true })) {
        showToast('Revise os campos destacados antes de cadastrar', 'error');
        return;
    }

    const submitBtn = document.getElementById('saveUserBtn');
    submitBtn.textContent = 'Salvando...';
    submitBtn.disabled = true;

    fetch('includes/api/usuarios/salvar_usuario.php', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.text())
    .then(text => {
        console.log("📄 Resposta salvar:", text);
        try {
            const data = JSON.parse(text);
            if (data.success) {
                showToast(data.message, 'success');
                document.getElementById('addUserModal').style.display = 'none';
                document.body.style.overflow = 'auto';
                resetModalParaAdicionar();
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast('Erro: ' + data.message, 'error');
            }
        } catch (e) {
            console.error('Parse error:', e);
            showToast('Resposta inválida do servidor', 'error');
        }
    })
    .catch(err => showToast('Erro de conexão: ' + err.message, 'error'))
    .finally(() => {
        submitBtn.textContent = 'Cadastrar';
        submitBtn.disabled = false;
    });
}

// ===========================
// ATUALIZAR USUÁRIO (EDIÇÃO)
// ===========================
function atualizarUsuario() {
    const form  = document.getElementById('addUserForm');
    const senha = document.getElementById('user-password').value;
    const conf  = document.getElementById('confirm-password').value;

    if (senha || conf) {
        if (senha !== conf) {
            showToast('As senhas não conferem!', 'error');
            return;
        }
        if (checkPasswordStrength(senha).strength < 3) {
            showToast('A senha não atende aos critérios de segurança mínimos', 'error');
            return;
        }
    }

    if (!validateUserFormFields({ showEmpty: true })) {
        showToast('Revise os campos destacados antes de atualizar', 'error');
        return;
    }

    const submitBtn = document.getElementById('saveUserBtn');
    submitBtn.textContent = 'Atualizando...';
    submitBtn.disabled = true;

    fetch('includes/api/usuarios/atualizar_usuario.php', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.text())
    .then(text => {
        console.log("📄 Resposta atualizar:", text);
        try {
            const data = JSON.parse(text);
            if (data.success) {
                showToast(data.message, 'success');
                document.getElementById('addUserModal').style.display = 'none';
                document.body.style.overflow = 'auto';
                resetModalParaAdicionar();
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast('Erro: ' + data.message, 'error');
            }
        } catch (e) {
            console.error('Parse error:', e);
            showToast('Resposta inválida do servidor', 'error');
        }
    })
    .catch(err => showToast('Erro de conexão: ' + err.message, 'error'))
    .finally(() => {
        submitBtn.textContent = 'Atualizar';
        submitBtn.disabled = false;
    });
}

// ===========================
// FORÇA DE SENHA
// ===========================
function checkPasswordStrength(password) {
    if (!password) return { strength: 0, text: '' };

    const checks = [
        password.length >= 10,
        /[A-Z]/.test(password),
        /[a-z]/.test(password),
        /[0-9]/.test(password),
        /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(password)
    ];
    const strength = checks.filter(Boolean).length;

    if (strength === 5) return { strength: 5, text: 'Senha forte!',  color: 'green'  };
    if (strength >= 3)  return { strength: 3, text: 'Senha média',   color: 'orange' };
    return {
        strength: 0,
        text: 'Senha fraca - deve ter ao menos 10 caracteres, maiúscula, minúscula, número e caractere especial',
        color: 'red'
    };
}

function initPasswordStrength() {
    const input  = document.getElementById('user-password');
    const output = document.getElementById('password-strength');
    if (input && output) {
        input.addEventListener('input', function () {
            const r = checkPasswordStrength(this.value);
            output.textContent = r.text;
            output.style.color = r.color;
        });
    }
}

// ===========================
// TOGGLE SENHA (VISIBILIDADE)
// ===========================
function initPasswordToggle() {
    document.querySelectorAll('.toggle-password').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            const input = document.getElementById(this.getAttribute('data-target'));
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
            this.textContent = input.type === 'password' ? 'visibility_off' : 'visibility';
        });
    });
}

// ===========================
// FILTROS
// ===========================
function initFilters() {
    const filterBtn     = document.getElementById('filterBtn');
    const filterSection = document.getElementById('filter-section');
    const applyBtn      = document.getElementById('applyFilter');

    if (filterBtn && filterSection) {
        filterBtn.addEventListener('click', function () {
            filterSection.style.display = filterSection.style.display === 'none' ? 'block' : 'none';
        });
    }

    if (applyBtn) {
        applyBtn.addEventListener('click', function () {
            const statusFilter = document.getElementById('status-filter').value;
            const nivelFilter  = document.getElementById('nivel-filter').value;

            document.querySelectorAll('#usersTableBody tr').forEach(row => {
                let show = true;

                if (statusFilter !== 'all') {
                    const statusSpan = row.querySelector('td:first-child span');
                    const isActive   = statusSpan && statusSpan.classList.contains('status-active');
                    if (statusFilter === 'active'   && !isActive) show = false;
                    if (statusFilter === 'inactive' &&  isActive) show = false;
                }

                if (show && nivelFilter !== 'all') {
                    const badge = row.querySelector('.nivel-badge');
                    const text  = badge ? badge.textContent.toLowerCase().trim() : '';
                    if (!text.includes(nivelFilter.toLowerCase())) show = false;
                }

                row.style.display = show ? '' : 'none';
            });

            showToast('Filtros aplicados', 'info');
        });
    }
}

// ===========================
// AÇÕES DA TABELA
// ===========================
function initTableActions() {
    // ── Editar ────────────────────────────────────────────────────
    document.querySelectorAll('.edit-user').forEach(btn => {
        btn.addEventListener('click', function () {
            const row = this.closest('tr');
            const getRowData = (name) => row.getAttribute(`data-${name}`) || '';

            const userData = {
                id: getRowData('id'),
                nome: getRowData('nome'),
                email: getRowData('email'),
                email_particular: getRowData('email_particular'),
                concorda_email_particular: getRowData('concorda_email_particular'),
                usuario: getRowData('usuario'),
                cpf: getRowData('cpf'),
                nivel: getRowData('nivel'),
                grupo: getRowData('grupo'),
                matricula: getRowData('matricula'),				
                cargo: getRowData('cargo'),
                setor: getRowData('setor'),
                telefone: getRowData('telefone'),
                concorda_tel_particular: getRowData('concorda-tel-particular')
            };

            preencherModalEdicao(userData);
        });
    });

    // ── Ativar / Desativar ─────────────────────────────────────────
    document.querySelectorAll('.toggle-status').forEach(btn => {
        btn.addEventListener('click', function () {
            const id          = this.dataset.id;
            const nome        = this.dataset.nome;
            const statusAtual = this.dataset.status;  // 'ativo' | 'inativo'
            const acao        = statusAtual === 'ativo' ? 'desativar' : 'ativar';
            const novoStatus  = statusAtual === 'ativo' ? 0 : 1;

            showConfirmDialog(
                `${novoStatus ? 'Ativar' : 'Desativar'} Usuário`,
                `Deseja ${acao} o usuário "${nome}"?`,
                () => toggleUserStatus(id, novoStatus)
            );
        });
    });

    // ── Excluir ────────────────────────────────────────────────────
    document.querySelectorAll('.delete-user').forEach(btn => {
        btn.addEventListener('click', function () {
            excluirUsuario(this.dataset.id, this.dataset.nome);
        });
    });
}

// ===========================
// TOGGLE STATUS
// ===========================
function toggleUserStatus(id, novoStatus) {
    showToast(`⏳ ${novoStatus ? 'Ativando' : 'Desativando'} usuário...`, 'info');

    const formData = new FormData();
    formData.append('id',         id);
    formData.append('ativo',      novoStatus);
    formData.append('csrf_token', CSRF_TOKEN);

    fetch('includes/api/usuarios/toggle_status.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast('Erro: ' + data.message, 'error');
            }
        })
        .catch(err => showToast('Erro de conexão: ' + err.message, 'error'));
}

// ===========================
// EXCLUIR USUÁRIO (PERMANENTE)
// ===========================
function excluirUsuario(id, nome) {
    showConfirmDialog(
        '⚠️ Excluir Permanentemente',
        `Tem certeza que deseja EXCLUIR PERMANENTEMENTE o usuário "${nome}"?\n\nEsta ação NÃO pode ser desfeita!`,
        () => {
            const formData = new FormData();
            formData.append('id',         id);
            formData.append('hard',       'true');
            formData.append('csrf_token', CSRF_TOKEN);

            showToast('⏳ Excluindo usuário...', 'info');

            fetch('includes/api/usuarios/excluir_usuario.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        showToast(data.message, 'success');
                        setTimeout(() => location.reload(), 1000);
                    } else {
                        showToast('Erro: ' + data.message, 'error');
                    }
                })
                .catch(err => showToast('Erro de conexão: ' + err.message, 'error'));
        }
    );
}

// ===========================
// BUSCA
// ===========================
function initSearch() {
    const searchInput  = document.getElementById('searchInput');
    const searchButton = document.getElementById('searchButton');

    function filterTable() {
        const term = searchInput.value.toLowerCase();
        const rows = document.querySelectorAll('#usersTableBody tr');

        if (!term) {
            rows.forEach(r => r.style.display = '');
            return;
        }

        let count = 0;
        rows.forEach(row => {
            const nome    = row.querySelector('td:nth-child(3)')?.textContent.toLowerCase() || '';
            const email   = row.querySelector('td:nth-child(4)')?.textContent.toLowerCase() || '';
            const usuario = row.querySelector('td:nth-child(2)')?.textContent.toLowerCase() || '';
            const cargo   = row.querySelector('td:nth-child(6)')?.textContent.toLowerCase() || '';
            const setor   = row.querySelector('td:nth-child(7)')?.textContent.toLowerCase() || '';

            const visible = nome.includes(term) || email.includes(term) ||
                            usuario.includes(term) || cargo.includes(term) || setor.includes(term);
            row.style.display = visible ? '' : 'none';
            if (visible) count++;
        });

        if (count === 0) showToast('Nenhum usuário encontrado', 'info');
    }

    if (searchInput)  searchInput.addEventListener('input', filterTable);
    if (searchButton) searchButton.addEventListener('click', filterTable);
}

// ===========================
// BADGE DE NOTIFICAÇÕES
// ===========================
function initNotifyBadge() {
    const badge        = document.getElementById("navNotifyBadge");
    const isNotifyPage = window.location.pathname.toLowerCase().includes("notify.php");

    console.log("Badge encontrada?", !!badge);

    async function loadUnreadCount() {
        if (!badge) return;
        try {
            const res  = await fetch("includes/api/notificacoes/notifications_unread_count.php", {
                credentials: "same-origin",
                cache: "no-store"
            });
            const data = await res.json();
            console.log("Contador notify:", data);
            if (!res.ok || !data.ok) return;

            const count = Number(data.unread || 0);

            if (isNotifyPage || count === 0) {
                badge.style.display = "none";
            } else {
                badge.textContent   = count > 9 ? "9+" : String(count);
                badge.style.display = "inline-block";
            }
        } catch (err) {
            console.error("Erro ao carregar contador de notificações:", err);
        }
    }

    loadUnreadCount();
    setInterval(loadUnreadCount, window.NOTIFY_POLL_INTERVAL || 10000);
    // Poll imediato ao voltar para a aba (tempo real sem aumentar carga em 2o plano)
    document.addEventListener("visibilitychange", function () { if (!document.hidden) loadUnreadCount(); });
    // Hook global: ações relevantes podem forcar atualizacao imediata do contador
    window.glpiRefreshNotify = loadUnreadCount;
}
