</main>
</div>
<script>
(function () {
    const sidebar  = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('admin-drawer-backdrop');
    const openBtn  = document.getElementById('admin-menu-btn');
    const closeBtn = document.getElementById('admin-drawer-close');
    if (!sidebar || !backdrop || !openBtn) return;

    function setOpen(open) {
        sidebar.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-open', open);
        openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.style.overflow = open ? 'hidden' : '';
    }

    openBtn.addEventListener('click', () => setOpen(true));
    if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
    backdrop.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setOpen(false); });

    // Mobile Dashboard tab switcher (shows one section at a time on < 900px)
    const tabBtns   = document.querySelectorAll('[data-dash-tab]');
    const tabPanels = document.querySelectorAll('[data-dash-panel]');
    if (tabBtns.length && tabPanels.length) {
        function activateTab(key) {
            tabBtns.forEach((btn) => {
                const active = btn.dataset.dashTab === key;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            tabPanels.forEach((panel) => {
                panel.classList.toggle('is-mobile-active', panel.dataset.dashPanel === key);
            });
        }
        tabBtns.forEach((btn) => btn.addEventListener('click', () => activateTab(btn.dataset.dashTab)));
        const params = new URLSearchParams(window.location.search);
        if (params.has('session_updated') || params.has('session_error')) {
            activateTab('session');
        }
    }

    // Close notification dropdown on outside tap
    document.addEventListener('click', (e) => {
        const menu = document.getElementById('admin-notif-menu');
        if (menu && menu.classList.contains('is-open') && !e.target.closest('.admin-notif-wrap')) {
            menu.classList.remove('is-open');
        }
    });
})();
</script>
</body>
</html>