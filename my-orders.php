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

<section class="section orders-page">
  <h1 class="page-title">My Orders</h1>

  <?php if ($loadError): ?>
    <div class="alert alert-error">Sorry, we could not load your orders right now. Please refresh in a moment.</div>
  <?php endif; ?>

  <?php $initialTab = (($_GET['tab'] ?? '') === 'history') ? 'history' : 'active'; ?>

  <!-- Top Tab Bar: My Orders / Order History -->
  <div class="orders-tabbar" role="tablist" aria-label="Order sections">
    <button type="button"
            class="orders-tab <?= $initialTab === 'active' ? 'is-active' : '' ?>"
            role="tab"
            aria-selected="<?= $initialTab === 'active' ? 'true' : 'false' ?>"
            aria-controls="orders-panel-active"
            data-orders-tab="active">
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M16.5 9.4 7.55 4.24"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/>
      </svg>
      <span>My Orders</span>
      <span class="orders-tab-count"><?= count($activeOrders) ?></span>
    </button>

    <button type="button"
            class="orders-tab <?= $initialTab === 'history' ? 'is-active' : '' ?>"
            role="tab"
            aria-selected="<?= $initialTab === 'history' ? 'true' : 'false' ?>"
            aria-controls="orders-panel-history"
            data-orders-tab="history">
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>
      </svg>
      <span>Order History</span>
      <span class="orders-tab-count"><?= count($history) ?></span>
    </button>
  </div>

  <!-- TAB 1: Active / In-Progress Orders -->
  <div id="orders-panel-active" class="orders-panel" role="tabpanel" <?= $initialTab === 'active' ? '' : 'hidden' ?>>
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
  </div>

  <!-- TAB 2: Completed & Cancelled Order History -->
  <div id="orders-panel-history" class="orders-panel" role="tabpanel" <?= $initialTab === 'history' ? '' : 'hidden' ?>>
    <?php if ($history): ?>
      <p class="muted small" style="margin-bottom:14px;">Tap an order to see its transaction details.</p>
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
    <?php elseif (!$loadError): ?>
      <div class="empty-state">
        <p><strong>No past orders yet.</strong> Completed and cancelled orders will appear here.</p>
      </div>
    <?php endif; ?>
  </div>
</section>

<script>
document.querySelectorAll('[data-orders-tab]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const target = btn.dataset.ordersTab;
    document.querySelectorAll('[data-orders-tab]').forEach((b) => {
      const isSelected = b.dataset.ordersTab === target;
      b.classList.toggle('is-active', isSelected);
      b.setAttribute('aria-selected', isSelected ? 'true' : 'false');
    });
    document.getElementById('orders-panel-active').hidden = target !== 'active';
    document.getElementById('orders-panel-history').hidden = target !== 'history';

    const url = new URL(window.location);
    if (target === 'history') url.searchParams.set('tab', 'history');
    else url.searchParams.delete('tab');
    history.replaceState(null, '', url);
  });
});
</script>

<?php require __DIR__ . '/includes/store_foot.php'; ?>
