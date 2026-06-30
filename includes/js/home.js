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

    console.log("Badge encontrada?", !!badge);

    async function loadUnreadCount() {
        if (!badge) return;

        try {
            const res = await fetch("includes/api/notificacoes/notifications_unread_count.php", {
                credentials: "same-origin",
                cache: "no-store"
            });

            const data = await res.json();
            console.log("Contador notify:", data);

            if (!res.ok || !data.ok) return;

            const count = Number(data.unread || 0);

            if (isNotifyPage) {
                badge.style.display = "none";
                return;
            }

            if (count > 0) {
                badge.textContent = count > 9 ? "9+" : String(count);
                badge.style.display = "inline-block";
            } else {
                badge.style.display = "none";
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
});