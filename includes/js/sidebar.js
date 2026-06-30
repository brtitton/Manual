(function () {
    'use strict';

    function initSidebar() {
        // Guard: evita double-bind
        if (document.body.dataset.sidebarInit) return;
        document.body.dataset.sidebarInit = '1';

        // --- Submenu toggle ---
        document.querySelectorAll('.submenu-toggle').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var li = btn.closest('.has-submenu');
                if (li) li.classList.toggle('open');
            });
        });

        // --- Sidebar fixar / hover ---
        var btn     = document.getElementById('sidebar-toggle');
        var icon    = document.getElementById('sidebar-toggle-icon');
        var sidebar = document.querySelector('.sidebar');

        if (!btn || !sidebar || !icon) return;

        function updateBtn() {
            var expanded = sidebar.classList.contains('fixa') || sidebar.matches(':hover');
            btn.classList.toggle('expanded', expanded);
        }

        if (localStorage.getItem('sidebar-fixa') === 'true') {
            sidebar.classList.add('fixa');
            icon.textContent = 'close';
            updateBtn();
        }

        btn.addEventListener('click', function () {
            sidebar.classList.toggle('fixa');
            icon.textContent = sidebar.classList.contains('fixa') ? 'close' : 'chevron_right';
            localStorage.setItem('sidebar-fixa', sidebar.classList.contains('fixa'));
            updateBtn();
        });

        sidebar.addEventListener('mouseenter', updateBtn);
        sidebar.addEventListener('mouseleave', updateBtn);
    }

    // Roda direto (sidebar.js está no final do body — DOM já pronto)
    // Mas protege caso seja carregado no <head> também
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSidebar);
    } else {
        initSidebar();
    }

})();
