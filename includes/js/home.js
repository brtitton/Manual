function novoTicket() {
    // Função stub — redireciona para openticket.php (fluxo real de abertura)
    window.location.href = 'openticket.php';
}

// Exemplo: trocar conteúdo com clique na sidebar
document.querySelectorAll('.sidebar ul li').forEach(function(el) {
    el.addEventListener('click', function() {
        document.querySelectorAll('.sidebar ul li').forEach(li=>li.classList.remove("active"));
        el.classList.add("active");
        // opcional: carregar conteúdo via AJAX aqui
    });
});


document.querySelectorAll('.menu-toggle').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        var li = btn.closest('.menu-group');
        li.classList.toggle('open');
    });
});
/* =========================
   BADGE DE NOTIFICAÇÕES
========================= */
document.addEventListener("DOMContentLoaded", () => {
    const badge = document.getElementById("navNotifyBadge");
    const isNotifyPage = window.location.pathname.toLowerCase().includes("notify.php");

    function updateBadge(count) {
        if (!badge) return;
        if (isNotifyPage || count === 0) {
            badge.style.display = "none";
            if (!isNotifyPage) badge.textContent = "";
        } else {
            badge.textContent = count > 9 ? "9+" : String(count);
            badge.style.display = "inline-block";
        }
    }

    // Ouvir evento global do notify-badge.js (único polling)
    document.addEventListener('glpi:notify:count', function(e) {
        updateBadge(e.detail.count);
    });

    // Hook global: ações relevantes podem forçar atualização imediata
    window.glpiRefreshNotify = function() {
        if (typeof window.glpiRefreshNotify === 'function') {
            window.glpiRefreshNotify();
        }
    };
});