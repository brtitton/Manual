// ========== TOGGLE DE SENHA ==========
const togglePassword = document.getElementById('togglePassword');
const password = document.getElementById('password');

if (togglePassword && password) {
  togglePassword.addEventListener('click', function () {
    const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
    password.setAttribute('type', type);
    // Material Symbols: trocar o texto do ícone (visibility ↔ visibility_off)
    this.textContent = type === 'password' ? 'visibility' : 'visibility_off';
  });
}

// ========== FORMULÁRIO DE LOGIN ==========
// Mantem as labels dos campos alinhadas mesmo quando o navegador auto-preenche login/senha.
document.querySelectorAll('.input-wrapper input, .input-wrapper-modal input').forEach(function (input) {
  const wrapper = input.closest('.input-wrapper, .input-wrapper-modal');
  if (!wrapper) return;

  const syncFloatingLabel = function () {
    wrapper.classList.toggle('is-filled', input.value.trim() !== '');
  };

  input.addEventListener('input', syncFloatingLabel);
  input.addEventListener('change', syncFloatingLabel);
  input.addEventListener('blur', syncFloatingLabel);
  syncFloatingLabel();
  setTimeout(syncFloatingLabel, 150);
  setTimeout(syncFloatingLabel, 700);
});

const loginForm = document.getElementById('loginForm');
const loginFeedback = document.getElementById('loginFeedback');
const sessionTimeoutNotice = document.querySelector('[data-session-timeout-notice]');

function showLoginFeedback(type, title, message) {
  if (!loginFeedback) {
    // Fallback: usa showToast se disponível
    if (typeof showToast === 'function') {
      showToast((title ? title + ' — ' : '') + (message || 'Falha no login.'), type === 'error' ? 'error' : 'info');
    }
    return;
  }

  const safeTitle = title || (type === 'maintenance' ? 'Acesso temporariamente indisponível' : 'Não foi possível entrar');
  const safeMessage = message || 'Confira os dados informados e tente novamente.';
  const iconName = type === 'maintenance' ? 'shield' : 'error';
  loginFeedback.className = 'login-feedback login-feedback-' + (type || 'error');
  loginFeedback.innerHTML = '<span class="material-symbols-outlined">' + iconName + '</span>' +
    '<div><strong></strong><span></span></div>';
  loginFeedback.querySelector('strong').textContent = safeTitle;
  loginFeedback.querySelector('span').textContent = safeMessage;
  loginFeedback.hidden = false;
}

function clearLoginFeedback() {
  if (!loginFeedback) return;
  loginFeedback.hidden = true;
  loginFeedback.innerHTML = '';
  if (sessionTimeoutNotice) {
    sessionTimeoutNotice.remove();
  }
}

function clearAppCacheBeforeLogin() {
  const tasks = [];

  try {
    if (window.caches && typeof window.caches.keys === 'function') {
      tasks.push(
        window.caches.keys()
          .then(function (keys) {
            return Promise.all(keys.map(function (key) {
              return window.caches.delete(key);
            }));
          })
      );
    }
  } catch (error) {
    console.warn('[GLPI] Nao foi possivel limpar Cache Storage antes do login.', error);
  }

  try {
    sessionStorage.setItem('glpi-login-cache-refresh', String(Date.now()));
  } catch (error) {
    console.warn('[GLPI] Nao foi possivel atualizar marcador de cache da sessao.', error);
  }

  if (!tasks.length) {
    return Promise.resolve();
  }

  return Promise.race([
    Promise.allSettled(tasks),
    new Promise(function (resolve) {
      setTimeout(resolve, 700);
    })
  ]);
}

function refreshLoginCsrfToken() {
  const csrfInput = loginForm ? loginForm.querySelector('input[name="csrf_token"]') : null;

  return fetch('includes/api/auth/csrf.php?_=' + Date.now(), {
    method: 'GET',
    cache: 'no-store',
    credentials: 'same-origin',
    headers: {
      'Accept': 'application/json'
    }
  })
    .then(function (response) {
      if (!response.ok) {
        throw new Error('Nao foi possivel atualizar a sessao de login.');
      }
      return response.json();
    })
    .then(function (data) {
      if (!data || !data.success || !data.csrf_token) {
        throw new Error('Token de sessao invalido.');
      }
      if (csrfInput) {
        csrfInput.value = data.csrf_token;
      }
      return data.csrf_token;
    });
}

// ── Check IP blacklist em tempo real (avisa antes do submit) ──
(function setupIpBlacklistCheck() {
  const usernameInput = document.getElementById('username');
  const submitBtn = loginForm ? loginForm.querySelector('button[type="submit"]') : null;
  if (!usernameInput || !loginForm) return;

  let checked = false;
  let checking = false;

  function applyBlock(data) {
    showLoginFeedback('error',
      'Acesso bloqueado',
      (data && data.message) || 'Seu acesso está temporariamente bloqueado. Procure o suporte.');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.style.opacity = '0.6';
      submitBtn.style.cursor = 'not-allowed';
      submitBtn.title = 'Acesso bloqueado — contate o suporte';
    }
    usernameInput.setAttribute('aria-invalid', 'true');
    const pwd = document.getElementById('password');
    if (pwd) pwd.disabled = true;
  }

  function runCheck() {
    if (checked || checking) return;
    checking = true;
    fetch('includes/api/auth/check_ip.php', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        checked = true;
        if (d && d.blocked) applyBlock(d);
      })
      .catch(function () { /* silencioso — backend bloqueia no submit de qualquer forma */ })
      .finally(function () { checking = false; });
  }

  // Dispara no foco (primeira interação) e como fallback no input (caso autofill)
  usernameInput.addEventListener('focus', runCheck, { once: true });
  usernameInput.addEventListener('input', runCheck, { once: true });
})();

if (loginForm) {
  loginForm.addEventListener('submit', function(e) {
    e.preventDefault();
    clearLoginFeedback();
    
    const formData = new FormData(this);
    formData.append('cache_bust', String(Date.now()));
    const submitButton = this.querySelector('button[type="submit"]');
    const originalText = submitButton.textContent;
    
    // Mostrar loading
    submitButton.textContent = 'Entrando...';
    submitButton.disabled = true;

    clearAppCacheBeforeLogin()
      .then(function () {
        return refreshLoginCsrfToken();
      })
      .then(function (csrfToken) {
        formData.set('csrf_token', csrfToken);
        formData.set('cache_bust', String(Date.now()));
      })
      .then(function () {
        return fetch('includes/api/auth/processar_login.php', {
          method: 'POST',
          body: formData,
          cache: 'no-store',
          credentials: 'same-origin'
        });
      })
     .then(response => {
       return response.json().then(function (data) {
         if (!response.ok) {
           var error = new Error((data && data.message) || `HTTP error! status: ${response.status}`);
           error.status = response.status;
           error.payload = data;
           throw error;
         }
         return data;
       });
     })
    .then(data => {
      if (data.success) {
        //alert('Login realizado com sucesso!');
        const separator = String(data.redirect || '').indexOf('?') === -1 ? '?' : '&';
        window.location.replace((data.redirect || 'home.php') + separator + '_refresh=' + Date.now());
      } else {
        showLoginFeedback(data.type || 'error', data.title || 'Não foi possível entrar', data.message || 'Falha no login.');
      }
    })
    .catch(error => {
       console.error('Erro detalhado:', error);
       if (error && error.payload && error.payload.code === 'csrf_expired') {
         showLoginFeedback('session', error.payload.title || 'Sessão expirada', error.payload.message || 'Atualize a página e tente novamente.');
         setTimeout(function () {
           window.location.replace('Index.php?_refresh=' + Date.now());
         }, 900);
         return;
       }
       showLoginFeedback('error', 'Falha de comunicação', 'Não foi possível conectar ao servidor. Verifique sua conexão e tente novamente.');
    })
    .finally(() => {
      submitButton.textContent = originalText;
      submitButton.disabled = false;
    });
  });
}

// ========== MODAL FUNCTIONALITY ==========
const modal = document.getElementById('forgotPasswordModal');
const openModalBtn = document.getElementById('openModal');
const closeModalBtn = document.getElementById('closeModal');
const cancelModalBtn = document.getElementById('cancelModal');

function openModal() {
  if (modal) {
    // Combo necessário pelos 2 CSS coexistindo:
    //  • login.css tem .modal { display:none } — precisa do inline style:'block'
    //  • app.css tem .modal { opacity:0; pointer-events:none }
    //    e .modal.is-open { opacity:1; pointer-events:auto }
    //    — precisa da classe is-open
    // SEM os DOIS o modal abre invisível OU não permite digitar.
    modal.style.display = 'block';
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    // Foca no input logo após a transição (acessibilidade)
    setTimeout(function () {
      var input = document.getElementById('recoveryEmail');
      if (input) input.focus();
    }, 200);
  }
}

function closeModal() {
  if (modal) {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = 'auto';
    // Aguarda transição de saída antes de remover do layout
    setTimeout(function () {
      // Só esconde se ainda não foi reaberto
      if (!modal.classList.contains('is-open')) {
        modal.style.display = 'none';
      }
    }, 200);
  }
}

if (openModalBtn) {
  openModalBtn.addEventListener('click', function(e) {
    e.preventDefault();
    openModal();
  });
}

if (closeModalBtn) {
  closeModalBtn.addEventListener('click', closeModal);
}

if (cancelModalBtn) {
  cancelModalBtn.addEventListener('click', closeModal);
}

// Fechar modal clicando fora
window.addEventListener('click', function(e) {
  if (e.target === modal) {
    closeModal();
  }
});

// Fechar modal com ESC
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape' && modal && modal.classList.contains('is-open')) {
    closeModal();
  }
});

// ========== RECUPERAÇAO DE SENHA ==========
// const forgotForm = document.getElementById('forgotPasswordForm');
// if (forgotForm) {
//  forgotForm.addEventListener('submit', function(e) {
//    e.preventDefault();
//    const email = document.getElementById('recoveryEmail').value;
    
//    if (email) {
//      // Aqui você implementará o envio AJAX para o backend
//      alert('Instruções de recuperação enviadas para: ' + email);
//      closeModal();
//      document.getElementById('recoveryEmail').value = '';
//    } else {
//      alert('Por favor, digite um e-mail válido.');
//    }
//  });
//}

const forgotForm = document.getElementById('forgotPasswordForm');
if (forgotForm) {
  forgotForm.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const email = document.getElementById('recoveryEmail').value;
    const csrfToken = forgotForm.querySelector('input[name="csrf_token"]')?.value || '';
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.textContent;
    
    if (!email) {
      showToast('Por favor, digite um e-mail válido.', 'error');
      return;
    }

    // Validar formato do e-mail
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
      showToast('Por favor, digite um e-mail válido.', 'error');
      return;
    }

    // Mostrar loading
    submitBtn.innerHTML = '<span class="material-symbols-outlined ms-spin">progress_activity</span> Enviando...';
    submitBtn.disabled = true;

    // Enviar requisição AJAX
    fetch('includes/api/email/enviar_recuperacao.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
      },
      body: 'email=' + encodeURIComponent(email) + '&csrf_token=' + encodeURIComponent(csrfToken)
    })
    .then(async (response) => {
      // Lê o body como texto primeiro — assim conseguimos capturar erros PHP
      // que quebrariam o response.json() (HTML/warning antes do JSON).
      const text = await response.text();
      let data = null;
      try { data = JSON.parse(text); } catch (_) {}
      console.log('[Esqueci a senha] Resposta do servidor:', data);
      if (!response.ok || !data) {
        const detail = (data && data.message) || (text ? text.slice(0, 240) : '(resposta vazia)');
        const err = new Error('HTTP ' + response.status + ' — ' + detail);
        err.httpStatus = response.status;
        err.rawBody = text;
        throw err;
      }
      // Mensagem genérica por segurança (não revela se e-mail existe).
      // Duração de 6s para não ficar muito tempo na tela.
      // Pequeno delay antes de fechar o modal para permitir identificar
      // qualquer mensagem rápida que possa aparecer no processo.
      setTimeout(function () {
          closeModal();
          document.getElementById('recoveryEmail').value = '';
          showToast('Se o e-mail existir em nossa base, você receberá as instruções em breve. Verifique também sua caixa de spam.', 'info', 6000);
      }, 1500);
    })
    .catch(error => {
      console.error('[Esqueci a senha] Erro detalhado:', error, error.rawBody || '');
      // Erro PERSISTENTE com motivo real — antes era "mensagem rápida" indecifrável
      const msg = (error && error.message) ? error.message : 'Erro de conexão com o servidor.';
      showToast('Falha ao solicitar recuperação: ' + msg + ' — Consulte o log no Painel Admin → Configurações de Envio de E-mail.', 'error');
    })
    .finally(() => {
      // Restaurar botão
      submitBtn.innerHTML = '<span class="material-symbols-outlined">send</span> Enviar';
      submitBtn.disabled = false;
    });
  });
}
