<?php
/**
 * index.php — Home page (Figma M1a mobile / D1 desktop)
 * Hero, Best-sellers cookie wheel (ranked by real sales), promotional banner carousel (UC-07)
 * and the next baking session. Track A — Pair 2.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$banners = [];
$bestSellers = [];
$loadError = false;

try {
    // Active promotional banners, in the order the Administrator chose.
    $banners = $conn->query(
        'SELECT banner_id, title, subtitle, image_path
           FROM `BANNER`
          WHERE is_active = 1
          ORDER BY display_order, banner_id'
    )->fetch_all(MYSQLI_ASSOC);

    // Best-sellers = units sold in orders that were not cancelled. Hidden cookies are not shown.
    $bestSellers = $conn->query(
        "SELECT c.cookie_id, c.flavour_name, c.description, c.ingredients,
                c.unit_price, c.image_path, c.stock_qty, c.status,
                COALESCE(SUM(s.quantity), 0) AS sold
           FROM `COOKIE` c
           LEFT JOIN (
                SELECT oi.cookie_id, oi.quantity
                  FROM `ORDER_ITEM` oi
                  JOIN `ORDER` o ON o.order_id = oi.order_id
                 WHERE o.order_status <> 'Cancelled'
           ) s ON s.cookie_id = c.cookie_id
          WHERE c.status <> 'Hidden'
          GROUP BY c.cookie_id, c.flavour_name, c.description, c.ingredients,
                   c.unit_price, c.image_path, c.stock_qty, c.status
          ORDER BY sold DESC, c.cookie_id"
    )->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $ex) {
    error_log('Home page query failed: ' . $ex->getMessage());
    $loadError = true;
}

// Data for the cookie wheel (printed as JSON, drawn by assets/js/storefront.js section 10).
$wheel = [];
foreach ($bestSellers as $c) {
    $t = cookie_theme($c['image_path']);
    $wheel[] = [
        'id'    => (int) $c['cookie_id'],
        'name'  => $c['flavour_name'],
        'desc'  => trim(preg_split('/\s*Contains:/i', (string) $c['description'])[0]),
        'ing'   => array_slice(array_filter(array_map('trim', explode(',', (string) $c['ingredients']))), 0, 4),
        'price' => money($c['unit_price']),
        'img'   => cookie_image_url($c['image_path']),
        'sold'  => (int) $c['sold'],
        'stock' => cookie_available($c),
        'bg' => $t['bg'], 'deep' => $t['deep'], 'ink' => $t['ink'], 'dark' => $t['dark'], 'tag' => $t['tag'],
    ];
}

$prices = array_unique(array_map(fn($c) => (float) $c['unit_price'], $bestSellers));
$priceLine = count($prices) === 1 ? 'Every flavour ' . money(reset($prices)) . '.' : ($prices ? 'From ' . money(min($prices)) . '.' : '');

$session = next_baking_session();

$pageTitle = 'Home';
require __DIR__ . '/includes/store_head.php';
?>

<!-- HERO -->
<section class="hero">
  <div class="hero-copy">
    <p class="script-label">Est. 2026 · Decode your cravings!</p>
    <h1>Freshly baked, byte&#8209;sized joy</h1>
    <p class="hero-text">Handmade cookies by IT students at UNIMAS. Pre-order online, pick up at our Campus Carting stall or get Campus Runner delivery. <?= e($priceLine) ?></p>
    <div class="hero-actions">
      <a href="cookies.php" class="btn btn-gold">Shop Cookies</a>
      <a href="#how-it-works" class="btn btn-ghost-light only-desktop">How it works</a>
    </div>
  </div>
  <div class="hero-art" aria-hidden="true">
    <span class="hero-glow"></span>
    <img class="hero-cookie c1" src="assets/images/cookies/red-velvet-cream-cheese.webp" alt="">
    <img class="hero-cookie c2" src="assets/images/cookies/classic-sea-salt-choc-chip.webp" alt="">
    <img class="hero-cookie c3 only-desktop" src="assets/images/cookies/pandan-gula-melaka.webp" alt="">
    <img class="hero-cookie c4 only-desktop" src="assets/images/cookies/double-dark-espresso.webp" alt="">
  </div>
</section>

<?php if ($loadError): ?>
  <div class="alert alert-error">Sorry, we could not load the menu right now. Please refresh in a moment.</div>
<?php endif; ?>

<!-- BEST-SELLERS: spinning cookie wheel. Each cookie has its own theme colour. -->
<section class="section" id="best-sellers">
  <div class="section-head">
    <div>
      <h2 class="section-title">Best-sellers</h2>
      <p class="section-sub">Spin the plate to meet each flavour. <?= e($priceLine) ?></p>
    </div>
    <a href="cookies.php" class="see-all">See all &rarr;</a>
  </div>

  <?php if ($wheel): ?>
  <div class="bw-band" id="bw-band" aria-roledescription="carousel" aria-label="Best-selling cookies">
    <div class="bw-grid">
      <div class="bw-info" id="bw-info" aria-live="polite">
        <span class="bw-rank" id="bw-rank"></span>
        <p class="bw-script" id="bw-tag"></p>
        <h3 class="bw-name" id="bw-name"></h3>
        <p class="bw-desc" id="bw-desc"></p>
        <ul class="bw-chips" id="bw-chips"></ul>
        <div class="bw-buy">
          <span class="bw-price" id="bw-price"></span>
          <button type="button" class="bw-btn add-to-cart" id="bw-add" data-cookie-id="" data-name="">Add to Cart</button>
          <a class="bw-link" id="bw-details" href="cookies.php">View details</a>
        </div>
      </div>

      <div class="bw-stage" id="bw-stage">
        <div class="bw-ring"></div>
        <span class="bw-pointer" aria-hidden="true"></span>
        <div class="bw-orbit" id="bw-orbit"></div>
        <div class="bw-plate"><img class="bw-cookie" id="bw-cookie" src="<?= e($wheel[0]['img']) ?>" alt="<?= e($wheel[0]['name']) ?> cookie"></div>
        <span class="bw-out" id="bw-out" hidden>Out of stock</span>
        <button class="bw-nav bw-prev" id="bw-prev" type="button" aria-label="Previous cookie">&#8249;</button>
        <button class="bw-nav bw-next" id="bw-next" type="button" aria-label="Next cookie">&#8250;</button>
      </div>
    </div>
    <div class="bw-tabs" id="bw-tabs" role="tablist" aria-label="Choose a cookie"></div>
  </div>
  <!-- JSON_HEX_* flags stop any database text from closing the script tag (XSS-safe). -->
  <script type="application/json" id="bw-data"><?= json_encode($wheel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <?php elseif (!$loadError): ?>
    <p class="muted">Our cookies are being baked — check back soon!</p>
  <?php endif; ?>
</section>

<!-- PROMOTIONS + NEXT BAKING SESSION -->
<section class="section promo-row" id="promotions">
  <div class="promo-col">
    <h2 class="section-title only-mobile">Promotions</h2>
    <?php if ($banners): ?>
      <div class="carousel" id="promo-carousel" aria-roledescription="carousel" aria-label="Promotions">
        <div class="carousel-track">
          <?php foreach ($banners as $i => $b): ?>
            <article class="slide slide-<?= $i % 3 ?>" aria-roledescription="slide" aria-label="<?= $i + 1 ?> of <?= count($banners) ?>" <?= $i ? 'hidden' : '' ?>>
              <div class="slide-copy">
                <p class="script-label"><?= $i === 0 ? 'This week' : 'Limited-time offer' ?></p>
                <h3><?= e($b['title']) ?></h3>
                <p><?= e($b['subtitle']) ?></p>
              </div>
              <div class="slide-art">
                <?= icon('gift', 44) ?>
                <img src="<?= e(cookie_image_url($b['image_path'])) ?>" alt="" loading="lazy">
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <?php if (count($banners) > 1): ?>
        <div class="carousel-controls">
          <button type="button" class="carousel-btn" data-dir="-1" aria-label="Previous promotion"><?= icon('back', 18) ?></button>
          <div class="carousel-dots">
            <?php foreach ($banners as $i => $b): ?>
              <button type="button" class="dot<?= $i ? '' : ' is-active' ?>" data-slide="<?= $i ?>" aria-label="Show promotion <?= $i + 1 ?>"></button>
            <?php endforeach; ?>
          </div>
          <button type="button" class="carousel-btn" data-dir="1" aria-label="Next promotion"><?= icon('next', 18) ?></button>
        </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <p class="muted">No promotions right now — check back soon!</p>
    <?php endif; ?>
  </div>

  <aside class="session-card" id="baking">
    <?= icon('clock', 34) ?>
    <div>
      <h2>Next baking session</h2>
      <p><?= e(format_session($session)) ?>. Pick-up or delivery from 2:00 PM. Four fresh bakes every month.</p>
      <p class="countdown" id="countdown" data-start="<?= e($session->format(DATE_ATOM)) ?>"></p>
      <a href="cookies.php" class="btn btn-outline-sage only-desktop">Pre-order Now</a>
    </div>
  </aside>
</section>

<!-- HOW IT WORKS -->
<section class="section how" id="how-it-works">
  <h2 class="section-title">How it works</h2>
  <ol class="how-grid">
    <li class="how-card tint-butter"><span class="how-icon"><?= icon('bag', 24) ?></span><h3>1. Order online</h3><p>Choose your cookies and pay with DuitNow QR — or cash at our stall for pick-up.</p></li>
    <li class="how-card tint-blush"><span class="how-icon"><?= icon('flame', 24) ?></span><h3>2. We bake fresh</h3><p>Every order is baked in the next scheduled session — four sessions a month.</p></li>
    <li class="how-card tint-sage"><span class="how-icon"><?= icon('truck', 24) ?></span><h3>3. Pick up or delivery</h3><p>Campus Carting stall pick-up, or Campus Runner delivery: RM3, free from RM20.</p></li>
  </ol>
</section>

<?php require __DIR__ . '/includes/store_foot.php'; ?>
