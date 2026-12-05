<?php
/**
 * Member-only. Displays the completed order from ORDER + ORDER_ITEM and supports PDF export via Print.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_member();

$userId  = current_user_id();
$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$orderId && !empty($_SESSION['last_order_id'])) {
    $orderId = (int) $_SESSION['last_order_id'];
}

$order = null;
$items = [];

if ($orderId) {
    // Scope to current user_id so members can never view another user's receipt (IDOR protection)
    $stmt = $conn->prepare(
        'SELECT o.order_id, o.user_id, o.delivery_method, o.delivery_location, o.runner_note,
                o.contact_phone, o.subtotal, o.delivery_fee, o.total_amount,
                o.payment_method, o.payment_ref, o.receipt_path,
                o.payment_status, o.order_status, o.baking_session, o.created_at,
                u.full_name, u.email
           FROM `ORDER` o
           JOIN `USER`  u ON u.user_id = o.user_id
          WHERE o.order_id = ? AND o.user_id = ?
          LIMIT 1'
    );
    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($order) {
        $itemStmt = $conn->prepare(
            'SELECT c.flavour_name, oi.quantity, oi.unit_price
               FROM `ORDER_ITEM` oi
               JOIN `COOKIE` c ON c.cookie_id = oi.cookie_id
              WHERE oi.order_id = ?
              ORDER BY oi.item_id'
        );
        $itemStmt->bind_param('i', $orderId);
        $itemStmt->execute();
        $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemStmt->close();
    }
}

if (!$order) {
    http_response_code(404);
    $pageTitle = 'Order Not Found';
    $extraCss  = 'assets/css/checkout.css';
    require __DIR__ . '/includes/store_head.php';
    ?>
    <section class="section empty-state">
      <h1 class="page-title">Order not found</h1>
      <p class="muted">We could not find that order in your account.</p>
      <a href="my-orders.php" class="btn btn-primary" style="width:auto; margin-top:12px;">Go to My Orders</a>
    </section>
    <?php
    require __DIR__ . '/includes/store_foot.php';
    exit;
}

$orderNumber            = order_no($order);
$created                = new DateTimeImmutable($order['created_at']);
[$payText, $payClass]   = payment_label($order['payment_status']);
$orderStatusLabel       = status_label($order['order_status'], $order['delivery_method']);

// Optional email notice (we'll populate this in Step 4)
$emailNotice = $_SESSION['order_email_notice'] ?? null;
unset($_SESSION['order_email_notice']);

$pageTitle = 'Order Confirmed · ' . $orderNumber;
$extraCss  = 'assets/css/checkout.css';
require __DIR__ . '/includes/store_head.php';
?>

<section class="section">
  <div class="confirm-banner no-print">
    <h1>Thank you, <?= e($order['full_name']) ?>! Your order is received.</h1>
    <p>Order <strong><?= e($orderNumber) ?></strong> has been logged for baking session <strong><?= e($order['baking_session']) ?></strong>.</p>
    <?php if ($emailNotice): ?>
      <p class="small"><?= e($emailNotice) ?></p>
    <?php endif; ?>
  </div>

  <!-- PRINTABLE RECEIPT CARD -->
  <article class="receipt-card" id="receipt">
    <header class="receipt-header">
      <div>
        <div class="receipt-brand">Byte Me Cookies</div>
        <div class="muted small">Handmade Cookies · UNIMAS, Kota Samarahan</div>
        <div class="muted small">Official Order Receipt</div>
      </div>
      <div style="text-align: right;">
        <div class="receipt-order-no"><?= e($orderNumber) ?></div>
        <div class="muted small"><?= e($created->format('D, j M Y · g:i A')) ?></div>
        <div class="badge-row" style="justify-content: flex-end; margin-top: 6px;">
          <span class="badge badge-info"><?= e($orderStatusLabel) ?></span>
          <span class="badge <?= e($payClass) ?>"><?= e($payText) ?></span>
        </div>
      </div>
    </header>

    <dl class="txn-meta">
      <div>
        <dt>Customer</dt>
        <dd><?= e($order['full_name']) ?> (<?= e($order['email']) ?>)</dd>
      </div>
      <div>
        <dt>Contact Phone</dt>
        <dd><?= e($order['contact_phone']) ?></dd>
      </div>
      <div>
        <dt>Fulfilment</dt>
        <dd><?= e($order['delivery_method']) ?> · <?= e($order['delivery_location']) ?></dd>
      </div>
      <div>
        <dt>Baking Session</dt>
        <dd><?= e($order['baking_session']) ?></dd>
      </div>
      <div>
        <dt>Payment Method</dt>
        <dd>
          <?= e($order['payment_method']) ?>
          <?= $order['payment_ref'] !== '' ? ' · Ref: ' . e($order['payment_ref']) : '' ?>
        </dd>
      </div>
      <?php if (!empty($order['runner_note'])): ?>
        <div>
          <dt>Runner Note</dt>
          <dd><?= e($order['runner_note']) ?></dd>
        </div>
      <?php endif; ?>
      <?php if (!empty($order['receipt_path'])): ?>
        <div class="no-print">
          <dt>Uploaded Receipt</dt>
          <dd><a href="<?= e($order['receipt_path']) ?>" target="_blank" rel="noopener">View uploaded file &rarr;</a></dd>
        </div>
      <?php endif; ?>
    </dl>

    <table class="txn-table">
      <thead>
        <tr>
          <th scope="col">Cookie Flavour</th>
          <th scope="col">Qty</th>
          <th scope="col">Unit Price</th>
          <th scope="col">Amount</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= e($it['flavour_name']) ?></td>
            <td><?= (int) $it['quantity'] ?></td>
            <td><?= e(money($it['unit_price'])) ?></td>
            <td><?= e(money((float) $it['unit_price'] * (int) $it['quantity'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3">Subtotal</td>
          <td><?= e(money($order['subtotal'])) ?></td>
        </tr>
        <tr>
          <td colspan="3">Delivery Fee</td>
          <td><?= e(money($order['delivery_fee'])) ?></td>
        </tr>
        <tr class="txn-total">
          <td colspan="3">Total Paid / Due</td>
          <td><?= e(money($order['total_amount'])) ?></td>
        </tr>
      </tfoot>
    </table>

    <p class="receipt-foot-note">
      Thank you for supporting Byte Me Cookies at UNIMAS! Please keep this receipt for pickup or delivery verification.
    </p>
  </article>

  <!-- ACTION BUTTONS (HIDDEN IN PDF) -->
  <div class="receipt-actions no-print">
    <button type="button" class="btn btn-primary" onclick="window.print()">Download / Print PDF Receipt</button>
    <a href="my-orders.php" class="btn btn-outline">Track My Order</a>
    <a href="cookies.php" class="btn btn-outline">Order More Cookies</a>
  </div>
</section>

<?php require __DIR__ . '/includes/store_foot.php'; ?>