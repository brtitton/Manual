(function () {
    'use strict';

    if (window.glpiNotifyBadgeInit) return;
    window.glpiNotifyBadgeInit = true;

    document.addEventListener("DOMContentLoaded", function () {
        var badge = document.getElementById("navNotifyBadge");
        if (!badge) return;

        var isNotifyPage = window.location.pathname.toLowerCase().includes("notify.php");

        function updateBadgeUI(count) {
            if (isNotifyPage || count === 0) {
                badge.style.display = "none";
                if (!isNotifyPage) {
                    badge.textContent = "";
                }
            } else {
                badge.textContent = count > 9 ? "9+" : String(count);
                badge.style.display = "inline-block";
            }
            // Emitir evento para outras páginas ouvirem
            document.dispatchEvent(new CustomEvent('glpi:notify:count', { detail: { count: count } }));
        }

        async function loadUnreadCount() {
            try {
                var res = await fetch("includes/api/notificacoes/notifications_unread_count.php", {
                    credentials: "same-origin",
                    cache: "no-store"
                });

                var data = await res.json();

                if (!res.ok || !data.ok) return;

                var count = Number(data.unread || 0);
                updateBadgeUI(count);
            } catch (err) {
                console.error("Erro ao carregar contador de notificacoes:", err);
            }
        }

        loadUnreadCount();
        setInterval(loadUnreadCount, window.NOTIFY_POLL_INTERVAL || 10000);

        document.addEventListener("visibilitychange", function () {
            if (!document.hidden) loadUnreadCount();
        });

        window.glpiRefreshNotify = loadUnreadCount;
    });
})();
