<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/config/app_version.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/classes/AppSettings.php';
security_start_session();

header('Content-Type: text/html; charset=UTF-8');
// Impede que o navegador sirva uma página de login cacheada após timeout de sessão.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

$qrChamadoPath = 'includes/logos/qr-chamado.jpeg';
$qrChamadoExiste = file_exists(__DIR__ . '/' . $qrChamadoPath);
// Aviso de timeout é lido de um cookie de curta duração, não da URL.
// Assim a mensagem só aparece uma vez e não fica presa em favoritos/back.
$sessionTimeoutNotice = isset($_COOKIE[security_timeout_notice_cookie_name()])
    && (string)$_COOKIE[security_timeout_notice_cookie_name()] === '1';
if ($sessionTimeoutNotice) {
    security_clear_timeout_notice_cookie();
    // Garante que o HTML nunca imprima um token antigo apos timeout.
    unset($_SESSION['csrf_token']);
}
$csrfToken = security_csrf_token();
$maintenanceEnabled = false;
$defaultMaintenanceMessage = 'Estamos aplicando uma atualização programada. O acesso será liberado assim que a manutenção for concluída.';
$maintenanceMessage = $defaultMaintenanceMessage;
try {
    $db = new Database();
    $conn = $db->getConnection();
    if ($conn instanceof PDO) {
        $maintenanceEnabled = AppSettings::getBool($conn, 'system_maintenance_enabled', false);
        $storedMaintenanceMessage = trim((string)AppSettings::get($conn, 'system_maintenance_message', $maintenanceMessage));
        if ($storedMaintenanceMessage !== '') {
            $maintenanceMessage = $storedMaintenanceMessage;
        }
        if ($maintenanceMessage === 'Sistema em atualização. Tente novamente em alguns minutos.') {
            $maintenanceMessage = $defaultMaintenanceMessage;
        }
    }
} catch (Throwable $e) {
    error_log('[MAINTENANCE] Falha ao consultar modo manutenção: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>AUTO — Central de Automação</title>

  <!-- CSS -->
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>">
  <link rel="stylesheet" href="includes/css/login.css?v=<?= ver('includes/css/login.css') ?>">
  <link rel="stylesheet" href="includes/css/material-icons-local.css">
  <link rel="stylesheet" href="includes/css/material-symbols-local.css">

    <script>
      (function() {
        // [gradiente, primary, primary-dark, hue-rotate do ícone (base azul ~213°)]
        var schemes = {
          blue:    ['linear-gradient(135deg, #2f86d3 0%, #5ba4e8 100%)', '#2f86d3', '#236db0', '0deg'],
          green:   ['linear-gradient(135deg, #10b981 0%, #059669 100%)', '#10b981', '#059669', '-53deg'],
          purple:  ['linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)', '#8b5cf6', '#7c3aed', '45deg'],
          red:     ['linear-gradient(135deg, #ef4444 0%, #dc2626 100%)', '#ef4444', '#dc2626', '147deg'],
          orange:  ['linear-gradient(135deg, #f97316 0%, #ea580c 100%)', '#f97316', '#ea580c', '172deg'],
          pink:    ['linear-gradient(135deg, #ec4899 0%, #db2777 100%)', '#ec4899', '#db2777', '117deg'],
          amber:   ['linear-gradient(135deg, #f59e0b 0%, #d97706 100%)', '#f59e0b', '#d97706', '185deg'],
          lime:    ['linear-gradient(135deg, #84cc16 0%, #65a30d 100%)', '#84cc16', '#65a30d', '-130deg'],
          cyan:    ['linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)', '#06b6d4', '#0891b2', '-22deg'],
          teal:    ['linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)', '#14b8a6', '#0d9488', '-39deg'],
          indigo:  ['linear-gradient(135deg, #6366f1 0%, #4f46e5 100%)', '#6366f1', '#4f46e5', '26deg'],
          sky:     ['linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%)', '#0ea5e9', '#0284c7', '-14deg'],
          dark:    ['linear-gradient(135deg, #374151 0%, #1f2937 100%)', '#374151', '#1f2937', '4deg'],
          slate:   ['linear-gradient(135deg, #64748b 0%, #475569 100%)', '#64748b', '#475569', '2deg'],
          emerald: ['linear-gradient(135deg, #059669 0%, #047857 100%)', '#059669', '#047857', '-52deg'],
          rose:    ['linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)', '#f43f5e', '#e11d48', '135deg']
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
          return { r: (value >> 16) & 255, g: (value >> 8) & 255, b: value & 255 };
        }
        function rgbaFromHex(hex, alpha) {
          var rgb = hexToRgb(hex);
          return 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', ' + alpha + ')';
        }
        try {
          var selected = localStorage.getItem('AUTO-banner-color') || 'blue';
          var scheme = schemes[selected] || schemes.blue;
          var primaryRgb = hexToRgb(scheme[1]);
          document.documentElement.style.setProperty('--custom-gradient', scheme[0]);
          document.documentElement.style.setProperty('--custom-primary', scheme[1]);
          document.documentElement.style.setProperty('--custom-primary-rgb', primaryRgb.r + ', ' + primaryRgb.g + ', ' + primaryRgb.b);
          document.documentElement.style.setProperty('--custom-primary-dark', scheme[2]);
          document.documentElement.style.setProperty('--custom-primary-soft', rgbaFromHex(scheme[1], '0.10'));
          document.documentElement.style.setProperty('--custom-primary-soft-2', rgbaFromHex(scheme[1], '0.16'));
          document.documentElement.style.setProperty('--custom-primary-soft-3', rgbaFromHex(scheme[1], '0.22'));
          document.documentElement.style.setProperty('--custom-primary-border', rgbaFromHex(scheme[1], '0.24'));
          document.documentElement.style.setProperty('--custom-primary-hover', rgbaFromHex(scheme[1], '0.12'));
          document.documentElement.style.setProperty('--custom-primary-shadow', rgbaFromHex(scheme[1], '0.18'));
          document.documentElement.style.setProperty('--custom-primary-text', scheme[2]);
          document.documentElement.style.setProperty('--icon-hue-rotate', scheme[3] || '0deg');
        } catch (e) {}
      })();
    </script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script>
      (function() {
        // A tela de login usa visual "full dark glass" por padrão.
        // Respeita a escolha do usuário se ele já tiver alternado o tema.
        var temaSalvo = 'dark';
        try { temaSalvo = localStorage.getItem('AUTO-theme') || 'dark'; } catch (e) {}
        var acessibilidadeSalva = '';
        try { acessibilidadeSalva = localStorage.getItem('AUTO-a11y-mode') || ''; } catch (e) {}
        document.documentElement.setAttribute('data-theme', temaSalvo);
        document.documentElement.setAttribute('data-a11y', acessibilidadeSalva);
      })();
    </script>
</head>

<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">
  <button type="button" class="theme-toggle theme-toggle-login" data-theme-toggle aria-label="Alternar tema">
    <span class="material-symbols-outlined" data-theme-icon>dark_mode</span>
    <span data-theme-label>Escuro</span>
  </button>

  <div class="login-bg" aria-hidden="true"></div>
  <div class="login-aurora" aria-hidden="true">
    <span class="login-orb login-orb-1"></span>
    <span class="login-orb login-orb-2"></span>
    <span class="login-orb login-orb-3"></span>
  </div>

  <main class="login-stage">
    <section class="login-glass" aria-labelledby="loginTitle">
      <header class="login-glass-brand">
        <span class="login-glass-logo">
          <span class="material-symbols-outlined">auto_awesome</span>
        </span>
        <h1 id="loginTitle">AUTO</h1>
        <p>Central de Automação</p>
      </header>

      <?php if ($maintenanceEnabled): ?>
        <div class="login-maintenance-alert" role="status">
          <span class="material-symbols-outlined">shield</span>
          <div>
            <strong>Atualização programada em andamento</strong>
            <span><?= htmlspecialchars($maintenanceMessage, ENT_QUOTES, 'UTF-8') ?></span>
            <button type="button" class="login-maintenance-refresh" onclick="window.location.reload()">
              Verificar novamente
            </button>
          </div>
        </div>
      <?php endif; ?>

      <div id="loginFeedback" class="login-feedback" role="alert" aria-live="polite" hidden></div>

      <form id="loginForm" action="#" method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <div class="login-field">
          <span class="material-symbols-outlined login-field-icon">person</span>
          <input type="text" id="username" name="username" placeholder="Usuário" autocomplete="username" required>
        </div>

        <div class="login-field">
          <span class="material-symbols-outlined login-field-icon">lock</span>
          <input type="password" id="password" name="password" placeholder="Senha" autocomplete="current-password" required>
          <span class="material-symbols-outlined login-field-toggle" id="togglePassword" title="Mostrar/Ocultar senha">visibility</span>
        </div>

        <div class="login-glass-actions">
          <button type="button" class="login-glass-ghost" id="openQrLogin" aria-label="Abrir chamado pelo celular">
            <span class="material-symbols-outlined">qr_code</span>
          </button>
          <a href="#" class="login-glass-link" id="openModal">Esqueceu a senha?</a>
        </div>

        <button type="submit" class="login-glass-submit">Entrar</button>

        <p class="login-secure" aria-hidden="true">
          <span class="login-secure-dot"></span>
          <span class="material-symbols-outlined">lock</span>
          Conexão segura · acesso criptografado
        </p>
      </form>
    </section>
  </main>

  <div id="qrLoginModal" class="qr-login-modal" aria-hidden="true">
    <div class="qr-login-backdrop" data-close-qr-login></div>

    <section class="qr-login-card" role="dialog" aria-modal="true" aria-labelledby="qrLoginTitle">
      <button type="button" class="qr-login-close" data-close-qr-login aria-label="Fechar QR Code">
        <span class="material-symbols-outlined">close</span>
      </button>

      <div class="qr-login-header">
        <span class="qr-login-icon"><span class="material-symbols-outlined">qr_code</span></span>
        <div>
          <h2 id="qrLoginTitle">Abrir chamado pelo celular</h2>
          <p>Use esta opção quando alguém estiver sem acesso ao computador ou precisar receber o AUTO no celular.</p>
        </div>
      </div>

      <div class="qr-login-image">
        <?php if ($qrChamadoExiste): ?>
          <img src="<?= htmlspecialchars($qrChamadoPath) ?>?v=20260509" alt="QR Code para abrir chamado pelo celular">
        <?php else: ?>
          <div class="qr-login-placeholder">
            <span class="material-symbols-outlined">image</span>
            <strong>QR Code não encontrado</strong>
            <small>Salve a imagem em includes/logos/qr-chamado.jpeg.</small>
          </div>
        <?php endif; ?>
      </div>

      <a href="openticket.php" class="qr-login-link">
        <span class="material-symbols-outlined">open_in_new</span>
        Abrir nesta tela
      </a>
    </section>
  </div>

  <!-- Modal de Recuperação de Senha -->
  <div id="forgotPasswordModal" class="modal" aria-hidden="true">
    <div class="modal-content" role="dialog" aria-modal="true" aria-labelledby="recoverTitle">

      <div class="modal-header">
        <h2 id="recoverTitle"><span class="material-symbols-outlined" style="vertical-align:middle;margin-right:8px">lock_reset</span>Recuperar Senha</h2>
        <button class="close" id="closeModal" aria-label="Fechar">
          <span class="material-symbols-outlined">close</span>
        </button>
      </div>

      <div class="modal-body">
        <p>Digite seu e-mail corporativo para receber as instruções de recuperação.</p>

        <form id="forgotPasswordForm" action="#" method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

          <div class="input-wrapper-modal">
            <span class="material-symbols-outlined input-icon">mail</span>
            <input type="email" id="recoveryEmail" name="recoveryEmail"
                   placeholder="seuemail@cohab.mg.gov.br"
                   autocomplete="email" required>
            <label for="recoveryEmail">E-mail corporativo</label>
          </div>

          <div class="modal-buttons">
            <button type="submit" class="modal-btn">
              <span class="material-symbols-outlined">send</span>
              Enviar
            </button>
            <button type="button" class="modal-btn-cancel" id="cancelModal">
              <span class="material-symbols-outlined">close</span>
              Cancelar
            </button>
          </div>
        </form>
      </div>

    </div>
  </div>

  <!-- Footer -->
<footer class="app-footer">
  <div class="footer-container">
    <div class="footer-left">
      <span class="footer-brand">AUTO 2026 — Central de Automação</span>

      <span class="footer-muted">
        © <span id="year"></span>
        • <span class="footer-version"><?= htmlspecialchars(APP_VERSION_LABEL, ENT_QUOTES, 'UTF-8') ?></span>
        • Desenvolvido por
        <span class="footer-dev">xxxxxx xxxxx</span>
      </span>

    </div>

      <div class="footer-actions">
        <nav class="footer-links" aria-label="Links do rodapé">
          <a href="#">Privacidade</a>
          <a href="#">Termos</a>
          <a href="#">Suporte</a>
        </nav>
      </div>
    </div>
  </footer>

  <script>
    document.getElementById("year").textContent = new Date().getFullYear();

    (function clearOneTimeSessionNotice() {
      if (!window.history || !window.URLSearchParams) return;
      var params = new URLSearchParams(window.location.search || '');
      if (!params.has('timeout')) return;
      params.delete('timeout');
      var nextUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
      window.history.replaceState({}, document.title, nextUrl);
    })();

    const qrLoginModal = document.getElementById('qrLoginModal');
    const openQrLogin = document.getElementById('openQrLogin');

    function showQrLoginModal() {
      if (!qrLoginModal) return;
      qrLoginModal.classList.add('is-open');
      qrLoginModal.setAttribute('aria-hidden', 'false');
      document.body.classList.add('qr-login-open');
    }

    function hideQrLoginModal() {
      if (!qrLoginModal) return;
      qrLoginModal.classList.remove('is-open');
      qrLoginModal.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('qr-login-open');
    }

    if (openQrLogin) {
      openQrLogin.addEventListener('click', showQrLoginModal);
    }

    document.querySelectorAll('[data-close-qr-login]').forEach(function(button) {
      button.addEventListener('click', hideQrLoginModal);
    });

    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') {
        hideQrLoginModal();
      }
    });
  </script>

  <!-- JS -->
  <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>
  <script src="includes/js/toast.js?v=<?= ver('includes/js/toast.js') ?>"></script>
  <script src="includes/js/script.js?v=<?= ver('includes/js/script.js') ?>"></script>


</body>
</html>














