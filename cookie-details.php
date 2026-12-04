<?php
/**
 * cookie-details.php — Cookie Details (Figma M3)
 * Description, ingredient chips, quantity stepper with live total, related cookies (UC-06, FR-09).
 * Track A — Pair 2.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/cookie_card.php';

// Only accept a positive whole number as the id (blocks SQL injection and junk input).
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$cookie = null;
$related = [];

if ($id) {
    try {
        $cat = cookie_category_sql($conn);
        // Hidden cookies are treated as not found.
        $stmt = $conn->prepare(
            "SELECT cookie_id, flavour_name, {$cat}, description, ingredients,
                    unit_price, image_path, stock_qty, status
               FROM `COOKIE` WHERE cookie_id = ? AND status <> 'Hidden' LIMIT 1"
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $cookie = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($cookie) {
            // "You might also like": same category first, then other available flavours.
            $stmt = $conn->prepare(
                "SELECT cookie_id, flavour_name, {$cat}, description, ingredients,
                        unit_price, image_path, stock_qty, status
                   FROM `COOKIE`
                  WHERE cookie_id <> ? AND status = 'Available'
                  ORDER BY RAND()
                  LIMIT 3"
            );
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $related = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (mysqli_sql_exception $ex) {
        error_log('Cookie details query failed: ' . $ex->getMessage());
    }
}

// Unknown or invalid id -> friendly 404 page instead of an error.
if (!$cookie) {
    http_response_code(404);
    $pageTitle = 'Cookie not found';
    require __DIR__ . '/includes/store_head.php';
    echo '<section class="section empty-state"><h1 class="page-title">Cookie not found</h1>'
       . '<p>That cookie may have been removed from the menu.</p>'
       . '<a class="btn btn-primary" href="cookies.php">Back to Cookies</a></section>';
    require __DIR__ . '/includes/store_foot.php';
    exit;
}

$available   = cookie_available($cookie);
$maxQty      = $available ? min(20, (int) $cookie['stock_qty']) : 0;
$ingredients = array_filter(array_map('trim', explode(',', (string) $cookie['ingredients'])));

// Split "…description. Contains: gluten, egg." so allergens show on their own line.
$parts    = preg_split('/\s*Contains:\s*/i', (string) $cookie['description'], 2);
$story    = $parts[0];
$contains = $parts[1] ?? '';

$pageTitle = $cookie['flavour_name'];
require __DIR__ . '/includes/store_head.php';
?>

<a href="cookies.php" class="back-link"><?= icon('back', 18) ?> Back to Cookies</a>

<section class="section detail">
  <div class="detail-art <?= e(cookie_tint((int) $cookie['cookie_id'])) ?><?= $available ? '' : ' is-out' ?>">
    <img src="<?= e(cookie_image_url($cookie['image_path'])) ?>" alt="<?= e($cookie['flavour_name']) ?> cookie" width="420" height="420">
  </div>

  <div class="detail-info">
    <?php if ($cookie['category'] !== 'Cookies'): ?><p class="eyebrow"><?= e($cookie['category']) ?></p><?php endif; ?>
    <h1 class="detail-title"><?= e($cookie['flavour_name']) ?></h1>
    <div class="price-row">
      <span class="price price-lg"><?= e(money($cookie['unit_price'])) ?></span>
      <span class="badge <?= $available ? 'badge-ok' : 'badge-muted' ?>"><?= $available ? 'Available' : 'Out of Stock' ?></span>
    </div>
    <p class="detail-desc"><?= e($story) ?></p>

    <h2 class="sub-heading">Ingredients</h2>
    <ul class="ingredient-list">
      <?php foreach ($ingredients as $item): ?><li class="ingredient-chip"><?= e($item) ?></li><?php endforeach; ?>
    </ul>
    <?php if ($contains !== ''): ?><p class="allergens">Contains: <?= e($contains) ?></p><?php endif; ?>

    <?php if ($available): ?>
      <div class="qty-row">
        <span class="qty-label" id="qty-label">Quantity</span>
        <div class="stepper" role="group" aria-labelledby="qty-label">
          <button type="button" class="step-btn" id="qty-minus" aria-label="Decrease quantity">&minus;</button>
          <output id="qty-value" aria-live="polite">1</output>
          <button type="button" class="step-btn" id="qty-plus" aria-label="Increase quantity">+</button>
        </div>
      </div>
      <button type="button" class="btn btn-primary btn-lg add-to-cart" id="detail-add"
              data-cookie-id="<?= (int) $cookie['cookie_id'] ?>" data-name="<?= e($cookie['flavour_name']) ?>"
              data-price="<?= e($cookie['unit_price']) ?>" data-max="<?= $maxQty ?>" data-qty="1">
        Add to Cart · <span id="detail-total"><?= e(money($cookie['unit_price'])) ?></span>
      </button>
    <?php else: ?>
      <button type="button" class="btn btn-lg" disabled aria-disabled="true">Out of Stock — back next session</button>
    <?php endif; ?>
  </div>
</section>

<?php if ($related): ?>
<section class="section">
  <h2 class="section-title">You might also like</h2>
  <div class="card-grid related-grid">
    <?php foreach ($related as $r) { render_cookie_card($r, true); } ?>
  </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/store_foot.php'; ?>
