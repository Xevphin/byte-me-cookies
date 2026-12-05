<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$currentPage = basename($_SERVER['PHP_SELF']);
$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    $cartCount = array_sum($_SESSION['cart']);
}
?>
<div id="sidebar-backdrop" class="sidebar-backdrop" hidden></div>

<aside id="sidebar-drawer" class="sidebar-drawer" aria-label="Sidebar Navigation" hidden>
  <div class="sidebar-header">
    <div>
      <h2 class="sidebar-brand">Byte Me Cookies</h2>
      <p class="sidebar-tagline">Decode your cravings!</p>
    </div>
    <button type="button" id="close-sidebar-btn" class="sidebar-close-btn" aria-label="Close navigation">&times;</button>
  </div>

  <p class="sidebar-section-label">EXPLORE</p>
  <nav class="sidebar-nav">
    <a href="/byte-me-cookies/index.php" class="sidebar-link <?= $currentPage === 'index.php' ? 'is-active' : '' ?>">Home <span>&rsaquo;</span></a>
    <a href="/byte-me-cookies/menu.php" class="sidebar-link <?= in_array($currentPage, ['menu.php', 'cookies.php', 'cookie-details.php'], true) ? 'is-active' : '' ?>">Shop cookies <span>&rsaquo;</span></a>
    <a href="/byte-me-cookies/promotions.php" class="sidebar-link <?= $currentPage === 'promotions.php' ? 'is-active' : '' ?>">Promotions <span>&rsaquo;</span></a>
    <a href="/byte-me-cookies/baking-schedule.php" class="sidebar-link <?= $currentPage === 'baking-schedule.php' ? 'is-active' : '' ?>">Baking schedule <span>&rsaquo;</span></a>
    <?php if (isset($_SESSION['user_id'])): ?>
      <a href="/byte-me-cookies/orders.php" class="sidebar-link <?= in_array($currentPage, ['orders.php', 'my-orders.php'], true) ? 'is-active' : '' ?>">My orders <span>&rsaquo;</span></a>
      <a href="/byte-me-cookies/profile.php" class="sidebar-link <?= $currentPage === 'profile.php' ? 'is-active' : '' ?>">Profile <span>&rsaquo;</span></a>
    <?php else: ?>
      <a href="/byte-me-cookies/auth/login.php" class="sidebar-link">Log in / Register <span>&rsaquo;</span></a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-promo-card">
    <h3>Fresh from the oven</h3>
    <p>Check the next baking session before placing your order.</p>
    <a href="/byte-me-cookies/baking-schedule.php" class="sidebar-promo-link">View baking session &rarr;</a>
  </div>

  <div class="sidebar-footer-note">
    <strong>Baked fresh at UNIMAS</strong>
    <span>Byte-sized joy, baked for you.</span>
  </div>
</aside>

<div class="phone-shell">
  <header class="topbar">
    <button type="button" id="open-sidebar-btn" class="icon-btn" aria-label="Open navigation">
      <span></span>
      <span></span>
      <span></span>
    </button>

    <a href="/byte-me-cookies/index.php" class="brand-lockup">
      <img src="/byte-me-cookies/assets/images/byte-me-cookies-logo.png" alt="Byte Me Cookies" class="brand-logo">
      <div>
        <div class="brand-title">Byte Me Cookies</div>
        <div class="brand-subtitle">Decode your cravings!</div>
      </div>
    </a>

    <!-- Desktop top navigation (Figma D1). Hidden by default; storefront.css shows it on wide screens. -->
    <nav class="desktop-nav" aria-label="Main" hidden>
      <a href="/byte-me-cookies/index.php" class="<?= $currentPage === 'index.php' ? 'is-active' : '' ?>">Home</a>
      <a href="/byte-me-cookies/cookies.php" class="<?= in_array($currentPage, ['cookies.php', 'cookie-details.php'], true) ? 'is-active' : '' ?>">Cookies</a>
      <a href="/byte-me-cookies/index.php#promotions">Promotions</a>
      <a href="/byte-me-cookies/my-orders.php" class="<?= $currentPage === 'my-orders.php' ? 'is-active' : '' ?>">My Orders</a>
    </nav>

    <div class="topbar-actions">
      <a href="/byte-me-cookies/cart.php" class="icon-link" aria-label="Cart">
        &#128717;<?php if ($cartCount > 0): ?><span class="cart-badge"><?= (int)$cartCount ?></span><?php endif; ?>
      </a>
      <a href="<?= isset($_SESSION['user_id']) ? '/byte-me-cookies/profile.php' : '/byte-me-cookies/auth/login.php' ?>" class="icon-link" aria-label="Member Profile">&#128100;</a>
    </div>
  </header>