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
    <a href="/byte-me-cookies/cookies.php" class="sidebar-link <?= in_array($currentPage, ['cookies.php', 'cookie-details.php'], true) ? 'is-active' : '' ?>">Shop cookies <span>&rsaquo;</span></a>
    <a href="/byte-me-cookies/promotions.php" class="sidebar-link <?= $currentPage === 'promotions.php' ? 'is-active' : '' ?>">Promotions <span>&rsaquo;</span></a>
    <a href="/byte-me-cookies/baking-schedule.php" class="sidebar-link <?= $currentPage === 'baking-schedule.php' ? 'is-active' : '' ?>">Baking schedule <span>&rsaquo;</span></a>
    <?php if (isset($_SESSION['user_id'])): ?>
      <a href="/byte-me-cookies/my-orders.php" class="sidebar-link <?= in_array($currentPage, ['my-orders.php', 'orders.php'], true) ? 'is-active' : '' ?>">My orders <span>&rsaquo;</span></a>
      <a href="/byte-me-cookies/profile.php" class="sidebar-link <?= $currentPage === 'profile.php' ? 'is-active' : '' ?>">Profile <span>&rsaquo;</span></a>
      <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
        <a href="/byte-me-cookies/admin/dashboard.php" class="sidebar-link">Admin Panel <span>&rsaquo;</span></a>
      <?php endif; ?>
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
      <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
        <a href="/byte-me-cookies/admin/dashboard.php">Admin Panel</a>
      <?php endif; ?>
    </nav>

        <div class="topbar-actions">
      <a href="/byte-me-cookies/cart.php" class="icon-link" aria-label="Cart" title="Cart">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/>
          <line x1="3" y1="6" x2="21" y2="6"/>
          <path d="M16 10a4 4 0 0 1-8 0"/>
        </svg>
        <?php if ($cartCount > 0): ?><span class="cart-badge"><?= (int)$cartCount ?></span><?php endif; ?>
      </a>
      <a href="<?= isset($_SESSION['user_id']) ? '/byte-me-cookies/profile.php' : '/byte-me-cookies/auth/login.php' ?>" class="icon-link" aria-label="<?= isset($_SESSION['user_id']) ? 'Member Profile' : 'Log in' ?>" title="<?= isset($_SESSION['user_id']) ? 'Profile' : 'Log in' ?>">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
          <circle cx="12" cy="7" r="4"/>
        </svg>
      </a>
    </div>
  </header>