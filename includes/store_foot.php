  </main>
  <?php include __DIR__ . '/footer.php'; ?>

  <!-- Toast message (filled by JavaScript, e.g. "Added to cart") -->
  <div id="toast" class="toast" role="status" aria-live="polite" hidden></div>

  <!-- anime.js v3.2.2 (allowed animation library, MIT licence, stored locally) -->
  <script src="assets/vendor/anime.min.js" defer></script>
  <script src="assets/js/storefront.js?v=<?= filemtime(__DIR__ . "/../assets/js/storefront.js") ?>" defer></script>
</body>
</html>
