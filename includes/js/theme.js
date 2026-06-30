(function () {
  const THEME_KEY = "glpi-theme";
  const A11Y_KEY = "glpi-a11y-mode";
  const root = document.documentElement;

  function safeGet(key, fallback) {
    try {
      return localStorage.getItem(key) || fallback;
    } catch (error) {
      return fallback;
    }
  }

  function safeSet(key, value) {
    try {
      localStorage.setItem(key, value);
    } catch (error) {
      // O estado continua aplicado na tela atual se o navegador bloquear localStorage.
    }
  }

  function normalizeTheme(theme) {
    return theme === "dark" ? "dark" : "light";
  }

  function getTheme() {
    return normalizeTheme(safeGet(THEME_KEY, root.getAttribute("data-theme") || "light"));
  }

  function setTheme(theme) {
    const nextTheme = normalizeTheme(theme);
    root.setAttribute("data-theme", nextTheme);
    safeSet(THEME_KEY, nextTheme);

    document.querySelectorAll("[data-theme-toggle]").forEach(function (toggle) {
      const label = toggle.querySelector("[data-theme-label]");
      const icon =
        toggle.querySelector("[data-theme-icon]") ||
        toggle.querySelector(".material-symbols-outlined") ||
        toggle.querySelector(".material-icons") ||
        toggle.querySelector("i");

      toggle.setAttribute("aria-pressed", nextTheme === "dark" ? "true" : "false");
      toggle.setAttribute("title", nextTheme === "dark" ? "Ativar tema claro" : "Ativar tema escuro");

      if (label) {
        label.textContent = nextTheme === "dark" ? "Claro" : "Escuro";
      }

      if (icon) {
        icon.textContent = nextTheme === "dark" ? "light_mode" : "dark_mode";
      }
    });
  }

  function ensureThemeToggle() {
    if (document.querySelector("[data-theme-toggle]")) return;
    if (!document.body) return;

    const button = document.createElement("button");
    button.type = "button";
    button.className = "theme-toggle theme-toggle-global";
    button.setAttribute("data-theme-toggle", "");
    button.setAttribute("aria-label", "Alternar tema");
    button.innerHTML =
      '<span class="material-symbols-outlined" data-theme-icon>dark_mode</span>' +
      '<span data-theme-label>Escuro</span>';
    document.body.appendChild(button);
  }

  function a11yIcon(mode, active) {
    if (active) return "check";
    if (mode === "high-contrast") return "contrast";
    if (mode === "") return "radio_button_unchecked";
    return "visibility";
  }

  function getA11yMode() {
    return safeGet(A11Y_KEY, root.getAttribute("data-a11y") || "");
  }

  function setA11yMode(mode) {
    const nextMode = ["", "high-contrast", "protanopia", "deuteranopia", "tritanopia"].includes(mode) ? mode : "";
    root.setAttribute("data-a11y", nextMode);
    if (document.body) {
      document.body.setAttribute("data-a11y", nextMode);
    }
    safeSet(A11Y_KEY, nextMode);

    document.querySelectorAll("[data-a11y-mode], .a11y-option[data-mode]").forEach(function (option) {
      const optionMode = option.getAttribute("data-a11y-mode") ?? option.getAttribute("data-mode") ?? "";
      const active = optionMode === nextMode;
      const icon = option.querySelector("[data-a11y-icon]") || option.querySelector(".a11y-option-icon i") || option.querySelector(".a11y-option-icon span");

      option.classList.toggle("active", active);
      option.setAttribute("aria-pressed", active ? "true" : "false");

      if (icon) {
        icon.textContent = a11yIcon(optionMode, active);
      }
    });
  }

  function ensureA11yWidget() {
    document.querySelectorAll("body > .a11y-widget, #glpiA11yWidget").forEach(function (widget) {
      widget.remove();
    });
  }

  function normalizeA11yWidget() {
    const widget = document.querySelector(".a11y-widget");
    if (!widget) return;

    widget.classList.add("a11y-widget-theme-side");

    if (widget.parentElement && widget.parentElement !== document.body) {
      document.body.appendChild(widget);
    }

    widget.style.left = "";
    widget.style.top = "";
    widget.style.right = "";
    widget.style.bottom = "";

    const toggle = widget.querySelector("[data-a11y-toggle], #a11yToggle");
    if (toggle && !toggle.querySelector(".a11y-toggle-text")) {
      const label = document.createElement("span");
      label.className = "a11y-toggle-text";
      label.textContent = "Acessibilidade";
      toggle.appendChild(label);
    }
  }

  function bindControls() {
    if (window.__glpiThemeControlsBound) return;
    window.__glpiThemeControlsBound = true;

    document.querySelectorAll("[data-a11y-mode], .a11y-option[data-mode]").forEach(function (option) {
      option.addEventListener("click", function (event) {
        event.preventDefault();
        event.stopPropagation();
        const mode = option.getAttribute("data-a11y-mode") ?? option.getAttribute("data-mode") ?? "";
        setA11yMode(mode);
      });
    });

    document.addEventListener("click", function (event) {
      const themeToggle = event.target.closest("[data-theme-toggle]");
      if (themeToggle) {
        event.preventDefault();
        setTheme(getTheme() === "dark" ? "light" : "dark");
        return;
      }

      const a11yToggle = event.target.closest("[data-a11y-toggle], #a11yToggle");
      if (a11yToggle) {
        event.preventDefault();
        event.stopPropagation();
        const widget = a11yToggle.closest(".a11y-widget");
        const panel = widget ? widget.querySelector(".a11y-panel, [data-a11y-panel]") : document.querySelector(".a11y-panel, [data-a11y-panel]");
        if (panel) {
          panel.classList.toggle("open");
          if (widget) widget.classList.toggle("panel-open", panel.classList.contains("open"));
        }
        return;
      }

      const a11yOption = event.target.closest("[data-a11y-mode], .a11y-option[data-mode]");
      if (a11yOption) {
        event.preventDefault();
        const mode = a11yOption.getAttribute("data-a11y-mode") ?? a11yOption.getAttribute("data-mode") ?? "";
        setA11yMode(mode);
        return;
      }

      if (!event.target.closest(".a11y-widget")) {
        document.querySelectorAll(".a11y-panel.open, [data-a11y-panel].open").forEach(function (panel) {
          panel.classList.remove("open");
          const widget = panel.closest(".a11y-widget");
          if (widget) widget.classList.remove("panel-open");
        });
      }
    });
  }

  function resolveAppBaseUrl() {
    const scripts = Array.from(document.scripts || []);
    const themeScript = scripts.find(function (script) {
      return (script.src || "").indexOf("/includes/js/theme.js") !== -1;
    });

    if (themeScript && themeScript.src) {
      return themeScript.src.split("/includes/js/theme.js")[0] + "/";
    }

    const path = window.location.pathname || "/";
    const marker = "/base_conhecimento/";
    if (path.indexOf(marker) !== -1) {
      return path.substring(0, path.indexOf(marker) + 1);
    }

    return "./";
  }

  function initSessionTimeout() {
    if (window.__glpiSessionTimeoutBound) return;
    if (window.GLPI_DISABLE_SESSION_TIMEOUT) return;
    if (document.querySelector("#loginForm")) return;

    const publicPages = [
      "Index.php",
      "redefinir_senha.php",
      "gerar_senha.php",
      "verifica_senha.php",
      "senha_chamado.php"
    ];
    const currentPage = (window.location.pathname || "").split("/").pop();
    if (publicPages.includes(currentPage)) return;

    window.__glpiSessionTimeoutBound = true;

    const timeoutSeconds = Number(window.GLPI_SESSION_TIMEOUT_SECONDS || 900);
    let timeoutMs = Math.max(60, timeoutSeconds) * 1000;
    const touchIntervalMs = 60000;
    const baseUrl = resolveAppBaseUrl();
    const touchUrl = baseUrl + "includes/api/session/session_touch.php";
    const logoutUrl = baseUrl + "logout.php?timeout=1";
    let idleTimer = null;
    let lastTouch = 0;
    let lastClientActivity = Date.now();

    function logoutByInactivity() {
      window.location.href = logoutUrl;
    }

    function touchServer() {
      const now = Date.now();
      if ((now - lastTouch) < touchIntervalMs) return;
      lastTouch = now;

      fetch(touchUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "X-Requested-With": "XMLHttpRequest"
        }
      }).then(function (response) {
        if (response.status === 401 || response.status === 403) {
          logoutByInactivity();
        }
        return response.ok ? response.json() : null;
      }).then(function (data) {
        if (data && data.timeout_seconds) {
          timeoutMs = Math.max(60, Number(data.timeout_seconds || 900)) * 1000;
          resetIdleTimer();
        }
      }).catch(function () {
        // A ausencia temporaria de rede nao deve derrubar a tela imediatamente.
      });
    }

    function resetIdleTimer() {
      window.clearTimeout(idleTimer);
      idleTimer = window.setTimeout(logoutByInactivity, timeoutMs);
      touchServer();
    }

    function handleActivity() {
      const now = Date.now();
      if ((now - lastClientActivity) >= timeoutMs) {
        logoutByInactivity();
        return;
      }

      lastClientActivity = now;
      resetIdleTimer();
    }

    ["mousemove", "mousedown", "keydown", "scroll", "touchstart", "click", "input"].forEach(function (eventName) {
      window.addEventListener(eventName, handleActivity, { passive: true });
    });

    document.addEventListener("visibilitychange", function () {
      if (!document.hidden) handleActivity();
    });

    resetIdleTimer();
  }

  function init() {
    ensureThemeToggle();
    ensureA11yWidget();
    normalizeA11yWidget();
    setTheme(getTheme());
    setA11yMode(getA11yMode());
    bindControls();
    initSessionTimeout();
  }

  root.setAttribute("data-theme", getTheme());
  root.setAttribute("data-a11y", getA11yMode());
  if (document.body) {
    document.body.setAttribute("data-a11y", getA11yMode());
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
