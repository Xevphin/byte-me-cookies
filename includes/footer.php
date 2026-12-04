<footer class="scallop-footer">
    <div class="footer-title">BYTE ME COOKIES</div>
    <div class="footer-sub">Baked fresh at UNIMAS &middot; Group 10, 2026</div>
  </footer>
</div>

<script>
  (function () {
    const openBtn = document.getElementById('open-sidebar-btn');
    const closeBtn = document.getElementById('close-sidebar-btn');
    const drawer = document.getElementById('sidebar-drawer');
    const backdrop = document.getElementById('sidebar-backdrop');

    function openDrawer() {
      drawer.hidden = false;
      backdrop.hidden = false;
      requestAnimationFrame(() => drawer.classList.add('is-open'));
    }

    function closeDrawer() {
      drawer.classList.remove('is-open');
      backdrop.hidden = true;
      setTimeout(() => {
        if (!drawer.classList.contains('is-open')) {
          drawer.hidden = true;
        }
      }, 200);
    }

    openBtn?.addEventListener('click', openDrawer);
    closeBtn?.addEventListener('click', closeDrawer);
    backdrop?.addEventListener('click', closeDrawer);
  })();
</script>