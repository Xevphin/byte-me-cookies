<?php
/**
 * cookies.php — Cookies Menu (Figma M2)
 * Browse by category + live search (filters cards with JavaScript, no page reload).
 * Sold Out cookies show a disabled button; Hidden cookies are not listed (UC-05, FR-07, FR-08).
 * Track A — Pair 2.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/cookie_card.php';

$cookies = [];
$categories = [];
$loadError = false;

try {
    $cat = cookie_category_sql($conn);
    $cookies = $conn->query(
        "SELECT cookie_id, flavour_name, {$cat}, description, ingredients,
                unit_price, image_path, stock_qty, status
           FROM `COOKIE`
          WHERE status <> 'Hidden'
          ORDER BY (status = 'Available') DESC, cookie_id"
    )->fetch_all(MYSQLI_ASSOC);
    $categories = array_values(array_unique(array_column($cookies, 'category')));
    sort($categories);
} catch (mysqli_sql_exception $ex) {
    error_log('Menu query failed: ' . $ex->getMessage());
    $loadError = true;
}

// Optional ?category= link. Only accept a real category name.
$startCategory = $_GET['category'] ?? 'All';
if (!in_array($startCategory, $categories, true)) {
    $startCategory = 'All';
}

$prices = array_unique(array_map(fn($c) => (float) $c['unit_price'], $cookies));
$priceLine = count($prices) === 1 ? 'Every flavour ' . money(reset($prices)) : ($prices ? 'From ' . money(min($prices)) : '');

$pageTitle = 'Our Cookies';
require __DIR__ . '/includes/store_head.php';
?>

<section class="section menu-head">
  <h1 class="page-title">Our Cookies</h1>
  <p class="section-sub"><?= e($priceLine) ?> · baked fresh in four sessions a month</p>

  <div class="search-box" id="search">
    <?= icon('search', 20) ?>
    <label for="cookie-search" class="sr-only">Search flavours</label>
    <input type="search" id="cookie-search" placeholder="Search flavours or ingredients" autocomplete="off" maxlength="40">
  </div>

  <?php if (count($categories) > 1): ?>
  <div class="chip-row" role="group" aria-label="Filter by category" id="category-chips">
    <button type="button" class="chip<?= $startCategory === 'All' ? ' is-active' : '' ?>" data-category="All" aria-pressed="<?= $startCategory === 'All' ? 'true' : 'false' ?>">All</button>
    <?php foreach ($categories as $c): ?>
      <button type="button" class="chip<?= $startCategory === $c ? ' is-active' : '' ?>" data-category="<?= e($c) ?>" aria-pressed="<?= $startCategory === $c ? 'true' : 'false' ?>"><?= e($c) ?></button>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <p class="result-count" id="result-count" aria-live="polite"><?= count($cookies) ?> flavours</p>
</section>

<?php if ($loadError): ?>
  <div class="alert alert-error">Sorry, we could not load the menu right now. Please refresh in a moment.</div>
<?php endif; ?>

<section class="section">
  <div class="card-grid menu-grid" id="cookie-grid">
    <?php foreach ($cookies as $cookie) { render_cookie_card($cookie); } ?>
  </div>
  <div class="empty-state" id="no-results" hidden>
    <p><strong>No cookies match your search.</strong></p>
    <button type="button" class="btn btn-outline" id="clear-search">Show all cookies</button>
  </div>
</section>

<?php require __DIR__ . '/includes/store_foot.php'; ?>
