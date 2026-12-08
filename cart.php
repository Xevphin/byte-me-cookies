<?php

//Reads & updates $_SESSION['cart'] = [cookie_id => qty] using live COOKIE data.

require_once __DIR__ . '/includes/bootstrap.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])){
    $_SESSION['cart'] = [];
}

// Handle Cart Actions(POST + CSRF + PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $_SESSION['cart_flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];
        header('Location: cart.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $cookieId = filter_input(INPUT_POST, 'cookie_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($action === 'clear') {
        $_SESSION['cart'] = [];
        $_SESSION['cart_flash'] = ['type' => 'success', 'text' => 'Cart cleared successfully.'];
    } elseif ($action === 'remove' && $cookieId) {
        unset($_SESSION['cart'][$cookieId]);
        $_SESSION['cart_flash'] = ['type' => 'success', 'text' => 'Item removed from cart.'];
    } elseif ($action === 'update' && $cookieId) {
        $newQuantity = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT);
        
        if ($newQuantity === false || $newQuantity === null || $newQuantity <= 0) {
            unset($_SESSION['cart'][$cookieId]);
            $_SESSION['cart_flash'] = ['type' => 'success', 'text' => 'Item removed from cart.'];
        }
        else {
            // Check live stock in COOKIE table before updating quantity
            $stmt = $conn->prepare("SELECT flavour_name, stock_qty, status FROM `COOKIE` WHERE cookie_id = ? LIMIT 1");
            $stmt->bind_param('i', $cookieId);
            $stmt->execute();
            $cookie = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$cookie || !cookie_available($cookie)) {
                unset($_SESSION['cart'][$cookieId]);
                $_SESSION['cart_flash'] = ['type' => 'error', 'text' => 'That cookie is no longer available and was removed.'];
            }
            else {
                $maxAllowed = min(20, (int) $cookie['stock_qty']);
                $clampedQty = min($newQuantity, $maxAllowed);
                $_SESSION['cart'][$cookieId] = $clampedQty;

                if ($newQuantity > $maxAllowed) {
                    $_SESSION['cart_flash'] = ['type' => 'error', 'text' => "Maximum available for {$cookie['flavour_name']} is {$maxAllowed}."];
                }
                else {
                    $_SESSION['cart_flash'] = ['type' => 'success', 'text' => "Cart updated."];
                }
            }
        }
    }

    header('Location: cart.php');
    exit;
}

$flash = $_SESSION['cart_flash'] ?? null;
unset($_SESSION['cart_flash']);

// Fetch live COOKIE data for items in cart
$cartItems = [];
$subtotal = 0.00;
$notices = [];

if (!empty($_SESSION['cart'])) {
    $ids = array_map('intval', array_keys($_SESSION['cart']));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $stmt = $conn->prepare("SELECT cookie_id, flavour_name, unit_price, image_path, stock_qty, status FROM `COOKIE` WHERE cookie_id IN ($placeholders)");

    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    //Index DB rows by cookie_id for easy access
    $byId = [];
    foreach ($rows as $row) {
        $byId[(int) $row['cookie_id']] = $row;
    }

    foreach ($_SESSION['cart'] as $cid => $qty) {
        $cid = (int) $cid;
        $qty = (int) $qty;

        if(!isset($byId[$cid]) || !cookie_available($byId[$cid])) {
            unset($_SESSION['cart'][$cid]);
            $notices[] = "An unavailable cookie was removed from your cart.";
            continue;
        }

        $cookie = $byId[$cid];
        $maxQty = min(20, (int) $cookie['stock_qty']);
        if ($qty > $maxQty) {
            $qty = $maxQty;
            $_SESSION['cart'][$cid] = $qty;
            $notices[] = "{$cookie['flavour_name']} quantity was adjusted to available stock ({$maxQty}).";
        }
        if ($qty <= 0) {
            unset($_SESSION['cart'][$cid]);
            continue;
        }

        $lineTotal = (float) $cookie['unit_price'] * $qty;
        $subtotal += $lineTotal;

        $cartItems[] = [
            'cookie_id' => $cid,
            'flavour_name' => $cookie['flavour_name'],
            'unit_price' => (float) $cookie['unit_price'],
            'image_path' => $cookie['image_path'],
            'qty' => $qty,
            'line_total' => $lineTotal,
            'max_qty' => $maxQty
        ];
    }
}

// Delivery fee preview

$freeDeliveryThreshold = 20.00;
$deliveryFeePreview = ($subtotal > 0 && $subtotal < $freeDeliveryThreshold) ? 3.00 : 0.00;
$amountToFreeDelivery = max(0.00, $freeDeliveryThreshold - $subtotal);

$pageTitle = 'Your Cart';
$extraCss  = 'assets/css/checkout.css';
require __DIR__ . '/includes/store_head.php';
?>

<section class="section">
  <h1 class="page-title">Your Cart</h1>
  <p class="section-sub">Review your freshly baked cookies before checking out.</p>

  <?php if ($flash): ?>
    <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
      <?= e($flash['text']) ?>
    </div>
  <?php endif; ?>

  <?php foreach ($notices as $note): ?>
    <div class="alert alert-error"><?= e($note) ?></div>
  <?php endforeach; ?>

  <?php if (empty($cartItems)): ?>
    <div class="empty-state">
      <p><strong>Your cart is currently empty.</strong></p>
      <p class="muted">Pick your favourite freshly baked flavours from our menu!</p>
      <a href="cookies.php" class="btn btn-primary">Browse Cookies</a>
    </div>
  <?php else: ?>
    <div class="cart-layout">
      <!-- LEFT: CART ITEMS -->
      <div>
        <div class="cart-list">
          <?php foreach ($cartItems as $item): ?>
            <article class="cart-item">
              <a href="cookie-details.php?id=<?= $item['cookie_id'] ?>" class="cart-thumb">
                <img src="<?= e(cookie_image_url($item['image_path'])) ?>" alt="<?= e($item['flavour_name']) ?>">
              </a>

              <div>
                <div class="cart-item-top">
                  <div>
                    <a href="cookie-details.php?id=<?= $item['cookie_id'] ?>" class="cart-item-name">
                      <?= e($item['flavour_name']) ?>
                    </a>
                    <div class="cart-item-unit"><?= e(money($item['unit_price'])) ?> each</div>
                  </div>
                  <strong class="price"><?= e(money($item['line_total'])) ?></strong>
                </div>

                <div class="cart-item-controls">
                  <div class="cart-stepper" aria-label="Quantity for <?= e($item['flavour_name']) ?>">
                    <!-- Minus button -->
                    <form method="POST" action="cart.php">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="cookie_id" value="<?= $item['cookie_id'] ?>">
                      <input type="hidden" name="qty" value="<?= $item['qty'] - 1 ?>">
                      <button type="submit" class="cart-step-btn" aria-label="Decrease quantity">&minus;</button>
                    </form>

                    <span class="cart-qty-val"><?= $item['qty'] ?></span>

                    <!-- Plus button -->
                    <form method="POST" action="cart.php">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="cookie_id" value="<?= $item['cookie_id'] ?>">
                      <input type="hidden" name="qty" value="<?= $item['qty'] + 1 ?>">
                      <button type="submit" class="cart-step-btn" aria-label="Increase quantity"
                              <?= $item['qty'] >= $item['max_qty'] ? 'disabled' : '' ?>>+</button>
                    </form>
                  </div>

                  <!-- Remove button -->
                  <form method="POST" action="cart.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="cookie_id" value="<?= $item['cookie_id'] ?>">
                    <button type="submit" class="cart-remove-btn">Remove</button>
                  </form>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <div class="cart-actions-bar">
          <a href="cookies.php" class="back-link">&larr; Continue shopping</a>
          <form method="POST" action="cart.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="clear">
            <button type="submit" class="cart-remove-btn">Clear cart</button>
          </form>
        </div>
      </div>

      <!-- RIGHT: ORDER SUMMARY -->
      <aside class="cart-summary">
        <h2 class="section-heading">Order Summary</h2>

        <?php if ($amountToFreeDelivery > 0): ?>
          <div class="delivery-nudge">
            Add <?= e(money($amountToFreeDelivery)) ?> more for <strong>FREE Campus Runner delivery</strong>! (Pickup is always free.)
          </div>
        <?php else: ?>
          <div class="delivery-nudge">
            You unlocked <strong>FREE Campus Runner delivery</strong>!
          </div>
        <?php endif; ?>

        <div class="summary-row">
          <span>Subtotal (<?= cart_count() ?> items)</span>
          <strong><?= e(money($subtotal)) ?></strong>
        </div>
        <div class="summary-row muted">
          <span>Campus Carting Pickup</span>
          <span>RM0.00</span>
        </div>
        <div class="summary-row muted">
          <span>Campus Runner Delivery</span>
          <span><?= $deliveryFeePreview > 0 ? e(money($deliveryFeePreview)) : 'FREE' ?></span>
        </div>
        <div class="summary-row summary-total">
          <span>Estimated Total (Pickup)</span>
          <span><?= e(money($subtotal)) ?></span>
        </div>

        <a href="<?= is_logged_in() ? 'checkout.php' : 'auth/register.php?next=checkout.php' ?>" class="btn btn-primary btn-lg">
          <?= is_logged_in() ? 'Proceed to Checkout' : 'Register &amp; Checkout' ?>
        </a>
        <p class="muted small cart-next-bake">
          Next bake: <?= e(format_session(next_baking_session())) ?>
        </p>
      </aside>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/store_foot.php'; ?>