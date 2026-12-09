<?php
/**
 * my-orders.php — My Orders: tracking & history (Figma M9)
 * Members only. Shows the 4-stage progress bar of the current order (refreshes every 60 s
 * without reloading the page), Paid/Unpaid badges and the full transaction history
 * (date, time, items, quantity, price, subtotal, delivery fee, total). UC-12, UC-13, FR-19 to FR-22.
 * Track A — Pair 2.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_member(); // guests are sent to the login page

$userId = current_user_id();
$orders = [];
$itemsByOrder = [];
$loadError = false;

try {
    // Only this member's orders (a member can never see someone else's orders).
    $stmt = $conn->prepare(
        'SELECT order_id, delivery_method, delivery_location, subtotal, delivery_fee, total_amount,
                payment_method, payment_ref, payment_status, order_status, baking_session, created_at
           FROM `ORDER`
          WHERE user_id = ?
          ORDER BY created_at DESC, order_id DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        'SELECT oi.order_id, c.flavour_name, oi.quantity, oi.unit_price
           FROM `ORDER_ITEM` oi
           JOIN `ORDER`  o ON o.order_id  = oi.order_id
           JOIN `COOKIE` c ON c.cookie_id = oi.cookie_id
          WHERE o.user_id = ?
          ORDER BY oi.item_id'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $itemsByOrder[(int) $row['order_id']][] = $row;
    }
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    error_log('My orders query failed: ' . $ex->getMessage());
    $loadError = true;
}

// Keep all in-progress orders in active tracking; only completed or cancelled orders go to history.
$activeOrders = [];
$history = [];
foreach ($orders as $o) {
    $stage = stage_index($o['order_status']);
    if ($stage >= 0 && $stage < 3) {
        $activeOrders[] = $o;
    } else {
        $history[] = $o;
    }
}

/** "Classic Choc Chip × 2, Red Velvet × 1" */
function items_summary(array $items): string
{
    return implode(', ', array_map(fn($i) => $i['flavour_name'] . ' × ' . (int) $i['quantity'], $items));
}

function cookie_total(array $items): int
{
    return array_sum(array_map(fn($i) => (int) $i['quantity'], $items));
}

$pageTitle = 'My Orders';
require __DIR__ . '/includes/store_head.php';
?>

<section class="section">
  <h1 class="page-title">My Orders</h1>

  <?php if ($loadError): ?>
    <div class="alert alert-error">Sorry, we could not load your orders right now. Please refresh in a moment.</div>
  <?php endif; ?>

<?php if ($activeOrders): ?>
    <div style="display:flex; flex-direction:column; gap:18px;">
      <?php foreach ($activeOrders as $idx => $active):
          $items = $itemsByOrder[(int) $active['order_id']] ?? [];
          $stage = stage_index($active['order_status']);
          [$payText, $payClass] = payment_label($active['payment_status']);
      ?>
        <article class="track-card" <?= $idx === 0 ? 'id="track-card"' : '' ?> data-track-card data-order-id="<?= (int) $active['order_id'] ?>">
          <header class="track-head">
            <div>
              <h2 class="order-no"><?= e(order_no($active)) ?></h2>
              <p class="muted"><?= cookie_total($items) ?> cookies · <?= e(money($active['total_amount'])) ?> · <?= e($active['delivery_method']) ?></p>
              <?php if ($items): ?>
                <p class="muted small"><?= e(items_summary($items)) ?></p>
              <?php endif; ?>
            </div>
            <span class="badge <?= e($payClass) ?>" <?= $idx === 0 ? 'id="pay-badge"' : '' ?> data-pay-badge><?= e($payText) ?></span>
          </header>

          <ol class="progress" <?= $idx === 0 ? 'id="progress"' : '' ?> data-progress aria-label="Order progress">
            <?php foreach (ORDER_STAGES as $i => $s):
                $state = $i < $stage ? 'is-done' : ($i === $stage ? 'is-current' : ''); ?>
              <li class="step <?= $state ?>" <?= $i === $stage ? 'aria-current="step"' : '' ?>>
                <span class="step-dot"><?= icon($s['icon'], 22) ?></span>
                <span class="step-label"><?= e($s['label']) ?></span>
              </li>
            <?php endforeach; ?>
          </ol>

          <p class="status-note" <?= $idx === 0 ? 'id="status-note"' : '' ?> data-status-note><?= icon('flame', 20) ?> <span><?= e(stage_message($active['order_status'], $active['baking_session'], $active['delivery_method'])) ?></span></p>
          <p class="refresh-note"><?= icon('refresh', 16) ?> <span <?= $idx === 0 ? 'id="updated-ago"' : '' ?> data-updated-ago>Updated just now</span> · refreshes every 60 s</p>
        </article>
      <?php endforeach; ?>
    </div>
  <?php elseif (!$loadError): ?>
    <div class="empty-state">
      <p><strong>No order in progress.</strong> Your next box of cookies is one click away.</p>
      <a href="cookies.php" class="btn btn-primary">Browse Cookies</a>
    </div>
  <?php endif; ?>
</section>

<?php if ($history): ?>
<section class="section">
  <h2 class="section-title">Order history</h2>
  <p class="muted small">Tap an order to see its transaction details.</p>
  <div class="history-list">
    <?php foreach ($history as $o):
        $items = $itemsByOrder[(int) $o['order_id']] ?? [];
        $created = new DateTimeImmutable($o['created_at']);
        $stage = stage_index($o['order_status']);
        [$payText, $payClass] = payment_label($o['payment_status']);
        $statusClass = $stage === 3 ? 'badge-ok' : ($stage === -1 ? 'badge-bad' : 'badge-info'); ?>
      <details class="history-card">
        <summary>
          <div class="history-top">
            <h3 class="order-no"><?= e(order_no($o)) ?></h3>
            <span class="price"><?= e(money($o['total_amount'])) ?></span>
          </div>
          <p class="muted"><?= e($created->format('j M Y')) ?> · <?= e(items_summary($items)) ?></p>
          <div class="badge-row">
            <span class="badge <?= $statusClass ?>"><?= e(status_label($o['order_status'], $o['delivery_method'])) ?></span>
            <span class="badge <?= e($payClass) ?>"><?= e($payText) ?></span>
          </div>
        </summary>

        <div class="txn">
          <dl class="txn-meta">
            <div><dt>Date</dt><dd><?= e($created->format('D, j M Y')) ?></dd></div>
            <div><dt>Time</dt><dd><?= e($created->format('g:i A')) ?></dd></div>
            <div><dt><?= $o['delivery_method'] === 'Delivery' ? 'Delivered to' : 'Pick-up' ?></dt><dd><?= e($o['delivery_location'] ?: 'Campus Carting stall') ?></dd></div>
            <div><dt>Payment</dt><dd><?= e($o['payment_method']) ?><?= $o['payment_ref'] ? ' · Ref ' . e($o['payment_ref']) : '' ?></dd></div>
          </dl>
          <table class="txn-table">
            <thead><tr><th scope="col">Item</th><th scope="col">Qty</th><th scope="col">Price</th><th scope="col">Sub-total</th></tr></thead>
            <tbody>
              <?php foreach ($items as $it): ?>
                <tr><td><?= e($it['flavour_name']) ?></td><td><?= (int) $it['quantity'] ?></td><td><?= e(money($it['unit_price'])) ?></td><td><?= e(money($it['unit_price'] * $it['quantity'])) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr><td colspan="3">Subtotal</td><td><?= e(money($o['subtotal'])) ?></td></tr>
              <tr><td colspan="3">Delivery fee</td><td><?= e(money($o['delivery_fee'])) ?></td></tr>
              <tr class="txn-total"><td colspan="3">Total</td><td><?= e(money($o['total_amount'])) ?></td></tr>
            </tfoot>
          </table>
        </div>
      </details>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/store_foot.php'; ?>
