<?php
/**
 * Handles Pickup/Delivery toggle, DuitNow QR receipt upload, and atomic mysqli transaction
 * inserting into ORDER + ORDER_ITEM and decrementing COOKIE.stock_qty.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/config/locations.php';
require_member(); // Guests are redirected to auth/login.php?next=checkout.php

if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    header('Location: cart.php');
    exit;
}

$userId = current_user_id();
$errors = [];

// ---------- 1. PRE-FILL MEMBER DETAILS FROM `USER` ----------
$stmt = $conn->prepare('SELECT full_name, email, phone, campus FROM `USER` WHERE user_id = ? LIMIT 1');
$stmt->bind_param('i', $userId);
$stmt->execute();
$member = $stmt->get_result()->fetch_assoc() ?: ['full_name' => '', 'email' => '', 'phone' => '', 'campus' => ''];
$stmt->close();

// Default form values (preserved if validation fails)
$deliveryMethod   = $_POST['delivery_method']   ?? 'Pickup';
$deliveryLocation = trim($_POST['delivery_location'] ?? ($member['campus'] ?? ''));
$runnerNote       = trim($_POST['runner_note']       ?? '');
$contactPhone     = trim($_POST['contact_phone']     ?? ($member['phone'] ?? ''));
$paymentMethod    = $_POST['payment_method']    ?? 'DuitNow QR';
$paymentRef       = trim($_POST['payment_ref']       ?? '');

// ---------- 2. LOAD LIVE CART ITEMS FROM `COOKIE` ----------
$ids = array_map('intval', array_keys($_SESSION['cart']));
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));

$stmt = $conn->prepare(
    "SELECT cookie_id, flavour_name, unit_price, stock_qty, status
       FROM `COOKIE`
      WHERE cookie_id IN ($placeholders)"
);
$stmt->bind_param($types, ...$ids);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$cartItems = [];
$subtotal  = 0.00;
foreach ($rows as $row) {
    $cid = (int) $row['cookie_id'];
    $qty = (int) ($_SESSION['cart'][$cid] ?? 0);
    if ($qty > 0 && cookie_available($row)) {
        $lineTotal = (float) $row['unit_price'] * $qty;
        $subtotal += $lineTotal;
        $cartItems[] = [
            'cookie_id'    => $cid,
            'flavour_name' => $row['flavour_name'],
            'unit_price'   => (float) $row['unit_price'],
            'qty'          => $qty,
            'line_total'   => $lineTotal,
        ];
    }
}

if (empty($cartItems)) {
    $_SESSION['cart'] = [];
    header('Location: cart.php');
    exit;
}

// ---------- 3. HANDLE ORDER SUBMISSION (POST + UPLOAD + TRANSACTION) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }

    if (!in_array($deliveryMethod, ['Pickup', 'Delivery'], true)) {
        $errors[] = 'Please select a valid delivery method.';
    }
    if (!in_array($paymentMethod, ['DuitNow QR', 'Cash at Stall'], true)) {
        $errors[] = 'Please select a valid payment method.';
    }
    if ($deliveryMethod === 'Delivery' && $paymentMethod === 'Cash at Stall') {
        $errors[] = 'Campus Runner delivery requires DuitNow QR payment.';
    }
    if ($contactPhone === '') {
        $errors[] = 'Contact phone number is required.';
    }
    if ($deliveryMethod === 'Delivery' && $deliveryLocation === '') {
        $errors[] = 'Please enter your delivery location (e.g., Kolej Rafflesia / FCSIT).';
    }
    if ($paymentMethod === 'DuitNow QR' && $paymentRef === '') {
        $errors[] = 'Please enter your DuitNow payment reference number.';
    }

    // Validate receipt file upload for DuitNow QR
    $receiptPath     = null;
    $uploadedAbsPath = null;

    if (empty($errors) && $paymentMethod === 'DuitNow QR') {
        if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Please upload your DuitNow payment receipt (JPG, PNG, WEBP, or PDF).';
        } elseif ($_FILES['receipt']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Receipt file must be 5 MB or smaller.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $_FILES['receipt']['tmp_name']);
            finfo_close($finfo);

            $allowedMimes = [
                'image/jpeg'      => 'jpg',
                'image/png'       => 'png',
                'image/webp'      => 'webp',
                'application/pdf' => 'pdf',
            ];

            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Invalid receipt format. Only JPG, PNG, WEBP, or PDF files are allowed.';
            } else {
                $uploadDir = __DIR__ . '/uploads/receipts';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $filename        = 'receipt_' . $userId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
                $uploadedAbsPath = $uploadDir . '/' . $filename;

                if (move_uploaded_file($_FILES['receipt']['tmp_name'], $uploadedAbsPath)) {
                    $receiptPath = 'uploads/receipts/' . $filename;
                } else {
                    $errors[] = 'Failed to save receipt file. Please try again.';
                }
            }
        }
    }

    // Execute atomic mysqli transaction
    if (empty($errors)) {
        $conn->begin_transaction();

        try {
            $lockedItems   = [];
            $finalSubtotal = 0.00;

            // Lock each cookie row and verify live stock
            $lockStmt = $conn->prepare(
                'SELECT cookie_id, flavour_name, unit_price, stock_qty, status
                   FROM `COOKIE`
                  WHERE cookie_id = ?
                  FOR UPDATE'
            );

            foreach ($_SESSION['cart'] as $cid => $qty) {
                $cid = (int) $cid;
                $qty = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }

                $lockStmt->bind_param('i', $cid);
                $lockStmt->execute();
                $row = $lockStmt->get_result()->fetch_assoc();

                if (!$row || $row['status'] !== 'Available' || (int) $row['stock_qty'] < $qty) {
                    $name = $row['flavour_name'] ?? 'Selected cookie';
                    throw new RuntimeException("Insufficient stock for {$name}. Please update your cart.");
                }

                $unitPrice      = (float) $row['unit_price'];
                $finalSubtotal += $unitPrice * $qty;
                $lockedItems[]  = [
                    'cookie_id'  => $cid,
                    'flavour_name' => $row['flavour_name'],
                    'qty'        => $qty,
                    'unit_price' => $unitPrice,
                    'new_stock'  => (int) $row['stock_qty'] - $qty,
                ];
            }
            $lockStmt->close();

            if (empty($lockedItems)) {
                throw new RuntimeException('Your cart is empty.');
            }

            // Compute final totals using exact business rule
            $finalDeliveryFee = ($deliveryMethod === 'Delivery' && $finalSubtotal < 20.00) ? 3.00 : 0.00;
            $finalTotal       = $finalSubtotal + $finalDeliveryFee;
            $finalLocation    = ($deliveryMethod === 'Pickup') ? 'Campus Carting stall' : $deliveryLocation;
            $finalRef         = ($paymentMethod === 'DuitNow QR') ? $paymentRef : '';
            $paymentStatus    = 'Pending Verification';
            $orderStatus      = 'Pending';
            $bakingSession    = format_session(next_baking_session());

            // 1. Insert into `ORDER`
            $orderStmt = $conn->prepare(
                'INSERT INTO `ORDER`
                    (user_id, delivery_method, delivery_location, runner_note, contact_phone,
                     subtotal, delivery_fee, total_amount, payment_method, payment_ref,
                     receipt_path, payment_status, order_status, baking_session)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $orderStmt->bind_param(
                'issssdddssssss',
                $userId,
                $deliveryMethod,
                $finalLocation,
                $runnerNote,
                $contactPhone,
                $finalSubtotal,
                $finalDeliveryFee,
                $finalTotal,
                $paymentMethod,
                $finalRef,
                $receiptPath,
                $paymentStatus,
                $orderStatus,
                $bakingSession
            );
            $orderStmt->execute();
            $orderId = (int) $conn->insert_id;
            $orderStmt->close();

            // 2. Insert into `ORDER_ITEM` & 3. Decrement `COOKIE.stock_qty`
            $itemStmt  = $conn->prepare(
                'INSERT INTO `ORDER_ITEM` (order_id, cookie_id, quantity, unit_price) VALUES (?, ?, ?, ?)'
            );
            $stockStmt = $conn->prepare(
                'UPDATE `COOKIE` SET stock_qty = ?, status = ? WHERE cookie_id = ?'
            );

            foreach ($lockedItems as $it) {
                $itemStmt->bind_param('iiid', $orderId, $it['cookie_id'], $it['qty'], $it['unit_price']);
                $itemStmt->execute();

                $newStatus = ($it['new_stock'] <= 0) ? 'Sold Out' : 'Available';
                $stockStmt->bind_param('isi', $it['new_stock'], $newStatus, $it['cookie_id']);
                $stockStmt->execute();
            }
            $itemStmt->close();
            $stockStmt->close();

            // Commit all changes together
            $conn->commit();

            // Send automated confirmation email (and save local preview in logs/emails/)
            require_once __DIR__ . '/includes/mailer.php';
            $emailSent = send_order_confirmation_email([
                'order_id'          => $orderId,
                'order_number'      => 'BMC-' . date('Ymd') . '-' . str_pad((string) $orderId, 3, '0', STR_PAD_LEFT),
                'full_name'         => $member['full_name'],
                'email'             => $member['email'],
                'delivery_method'   => $deliveryMethod,
                'delivery_location' => $finalLocation,
                'baking_session'    => $bakingSession,
                'payment_method'    => $paymentMethod,
                'subtotal'          => $finalSubtotal,
                'delivery_fee'      => $finalDeliveryFee,
                'total_amount'      => $finalTotal,
            ], $lockedItems);

            $_SESSION['order_email_notice'] = $emailSent
                ? 'A confirmation email has been sent to ' . $member['email'] . '.'
                : 'A confirmation email copy for ' . $member['email'] . ' was saved to logs/emails/order_' . $orderId . '.html (configure XAMPP SMTP for live inbox delivery).';
                
            // Clear cart and send user to Order Confirmation (Step 3)
            $_SESSION['cart'] = [];
            $_SESSION['last_order_id'] = $orderId;

            header('Location: order-confirmation.php?order_id=' . $orderId);
            exit;
        } catch (Throwable $ex) {
            $conn->rollback();
            if ($uploadedAbsPath && file_exists($uploadedAbsPath)) {
                @unlink($uploadedAbsPath);
            }
            $errors[] = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Could not place your order right now. Please try again.';
            error_log('Checkout failed: ' . $ex->getMessage());
        }
    }
}

$deliveryFeeIfDelivery = ($subtotal < 20.00) ? 3.00 : 0.00;
$initialFee            = ($deliveryMethod === 'Delivery') ? $deliveryFeeIfDelivery : 0.00;
$initialTotal          = $subtotal + $initialFee;
$nextSessionText       = format_session(next_baking_session());

$pageTitle = 'Checkout';
$extraCss  = 'assets/css/checkout.css';
require __DIR__ . '/includes/store_head.php';
?>

<section class="section">
  <a href="cart.php" class="back-link">&larr; Back to Cart</a>
  <h1 class="page-title">Checkout</h1>
  <p class="section-sub">Next baking session: <?= e($nextSessionText) ?></p>

  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="POST" action="checkout.php" enctype="multipart/form-data" class="checkout-layout" id="checkout-form">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <!-- LEFT COLUMN: DELIVERY & PAYMENT DETAILS -->
    <div>
      <!-- 1. FULFILMENT METHOD -->
      <div class="checkout-card">
        <h2>1. Pickup or Delivery</h2>
        <div class="radio-grid">
          <label class="radio-option">
            <input type="radio" name="delivery_method" value="Pickup" <?= $deliveryMethod === 'Pickup' ? 'checked' : '' ?>>
            <span class="radio-option-icon" aria-hidden="true">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/>
              </svg>
            </span>
            <div>
              <strong>Campus Carting Pickup</strong>
              <small>Collect at our UNIMAS stall &middot; RM0.00</small>
            </div>
          </label>
          <label class="radio-option">
            <input type="radio" name="delivery_method" value="Delivery" <?= $deliveryMethod === 'Delivery' ? 'checked' : '' ?>>
            <span class="radio-option-icon" aria-hidden="true">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>
              </svg>
            </span>
            <div>
              <strong>Campus Runner Delivery</strong>
              <small><?= $deliveryFeeIfDelivery > 0 ? 'RM3.00 (Free from RM20)' : 'FREE (Order RM20+)' ?></small>
            </div>
          </label>
        </div>

        <!-- Expected Pickup / Delivery Window -->
        <div class="expected-eta-box">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#7B2D3A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;margin-top:2px;" aria-hidden="true">
            <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
          </svg>
          <div>
            <strong id="expected-eta-title"><?= $deliveryMethod === 'Delivery' ? 'Expected Campus Runner Delivery' : 'Expected Stall Pick-up' ?></strong>
            <span id="expected-eta-text">
              <?= $deliveryMethod === 'Delivery'
                ? e($nextSessionText) . ' (estimated arrival between 2:00 PM – 5:00 PM)'
                : e($nextSessionText) . ' at Campus Carting Stall (UNIMAS)' ?>
            </span>
          </div>
        </div>

        <div class="form-group" style="margin-top: 14px;">
          <label for="contact_phone">Contact Phone <span class="req-star">*</span></label>
          <input type="text" id="contact_phone" name="contact_phone" class="input-control"
                 maxlength="25" placeholder="e.g. 012-3456789" value="<?= e($contactPhone) ?>" required>
        </div>

        <div id="delivery-fields" class="<?= $deliveryMethod === 'Delivery' ? '' : 'is-hidden' ?>">
          <div class="form-group" style="margin-top: 12px;">
            <label for="delivery_location">Delivery Location (Kolej / Faculty) <span class="req-star">*</span></label>
            <select id="delivery_location" name="delivery_location" class="input-control">
              <?= render_campus_options($deliveryLocation, 'Select your UNIMAS Kolej or Faculty') ?>
            </select>
          </div>
          <div class="form-group" style="margin-top: 12px;">
            <label for="runner_note">Note for Campus Runner (Optional)</label>
            <input type="text" id="runner_note" name="runner_note" class="input-control"
                   maxlength="255" placeholder="e.g. Call when at lobby / Block B" value="<?= e($runnerNote) ?>">
          </div>
        </div>
      </div>

      <!-- 2. PAYMENT & RECEIPT UPLOAD -->
      <div class="checkout-card">
        <h2>2. Payment</h2>
        <div class="radio-grid">
          <label class="radio-option">
            <input type="radio" name="payment_method" value="DuitNow QR" <?= $paymentMethod === 'DuitNow QR' ? 'checked' : '' ?>>
            <div>
              <strong>DuitNow QR</strong>
              <small>Scan QR &amp; upload transfer receipt</small>
            </div>
          </label>
          <label class="radio-option" id="cash-option">
            <input type="radio" name="payment_method" value="Cash at Stall" <?= $paymentMethod === 'Cash at Stall' ? 'checked' : '' ?>>
            <div>
              <strong>Cash at Stall</strong>
              <small>Available for Campus Pickup only</small>
            </div>
          </label>
        </div>

        <div id="runner-cash-note" class="runner-cash-note <?= $deliveryMethod === 'Delivery' ? '' : 'is-hidden' ?>">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;" aria-hidden="true">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
          </svg>
          <span>Cash is available only for pick-up at Campus Carting Stalls.</span>
        </div>

        <div id="duitnow-fields" class="<?= $paymentMethod === 'DuitNow QR' ? '' : 'is-hidden' ?>">
          <div class="qr-box">
            <?php if (file_exists(__DIR__ . '/assets/images/duitnow-qr.svg')): ?>
              <img src="assets/images/duitnow-qr.svg" alt="Byte Me Cookies DuitNow QR">
            <?php else: ?>
              <div class="qr-placeholder">DUITNOW QR<br>BYTE ME COOKIES</div>
            <?php endif; ?>
            <p class="small"><strong>Byte Me Cookies (UNIMAS)</strong></p>
            <p class="muted small">Scan with your banking app / TNG eWallet, pay the exact total, then upload the receipt below.</p>
          </div>

          <div class="form-group">
            <label for="payment_ref">DuitNow Reference Number <span class="req-star">*</span></label>
            <input type="text" id="payment_ref" name="payment_ref" class="input-control"
                   maxlength="100" placeholder="e.g. DN2026120512345" value="<?= e($paymentRef) ?>">
          </div>

          <div class="form-group" style="margin-top: 14px;">
            <label for="receipt">Payment Receipt <span class="req-star">*</span></label>
            <div class="receipt-dropzone" id="receipt-dropzone">
              <input type="file" id="receipt" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#7B2D3A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
              </svg>
              <span class="receipt-dropzone-title">Upload receipt image</span>
              <span class="receipt-dropzone-sub">JPG, PNG, WEBP or PDF, max 5 MB</span>
              <span class="receipt-dropzone-file is-hidden" id="receipt-file-name"></span>
              <img class="receipt-dropzone-preview is-hidden" id="receipt-preview" src="" alt="Receipt preview">
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- RIGHT COLUMN: ORDER SUMMARY -->
    <aside class="cart-summary">
      <h2 class="section-heading">Order Summary</h2>

      <ul class="checkout-items-mini">
        <?php foreach ($cartItems as $it): ?>
          <li>
            <span><?= e($it['flavour_name']) ?> &times; <?= $it['qty'] ?></span>
            <strong><?= e(money($it['line_total'])) ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>

      <div class="summary-row">
        <span>Subtotal</span>
        <strong><?= e(money($subtotal)) ?></strong>
      </div>
      <div class="summary-row muted">
        <span>Delivery fee</span>
        <span id="summary-fee"><?= $initialFee > 0 ? e(money($initialFee)) : 'RM0.00' ?></span>
      </div>
      <div class="summary-row summary-total">
        <span>Total to Pay</span>
        <span id="summary-total"><?= e(money($initialTotal)) ?></span>
      </div>

      <button type="submit" id="place-order-btn" class="btn btn-primary btn-lg">Place Order</button>
      <p class="muted small cart-next-bake">
        Ordering as <strong><?= e($member['full_name']) ?></strong> (<?= e($member['email']) ?>)
      </p>
    </aside>
  </form>
</section>

<script>
  (function () {
    const subtotal = <?= json_encode($subtotal) ?>;
    const deliveryFeeIfDelivery = <?= json_encode($deliveryFeeIfDelivery) ?>;
    const nextSessionText = <?= json_encode($nextSessionText) ?>;

    const deliveryRadios = document.querySelectorAll('input[name="delivery_method"]');
    const paymentRadios  = document.querySelectorAll('input[name="payment_method"]');
    const deliveryFields = document.getElementById('delivery-fields');
    const deliveryInput  = document.getElementById('delivery_location');
    const cashOption     = document.getElementById('cash-option');
    const cashRadio      = cashOption.querySelector('input');
    const runnerCashNote = document.getElementById('runner-cash-note');
    const etaTitle       = document.getElementById('expected-eta-title');
    const etaText        = document.getElementById('expected-eta-text');
    const duitnowRadio   = document.querySelector('input[name="payment_method"][value="DuitNow QR"]');
    const duitnowFields  = document.getElementById('duitnow-fields');
    const feeEl          = document.getElementById('summary-fee');
    const totalEl        = document.getElementById('summary-total');
    const paymentRefInput = document.getElementById('payment_ref');
    const receiptInput    = document.getElementById('receipt');
    const dropzone        = document.getElementById('receipt-dropzone');
    const fileNameBadge   = document.getElementById('receipt-file-name');
    const filePreviewImg  = document.getElementById('receipt-preview');
    const rm = (n) => 'RM' + Number(n).toFixed(2);

    function syncCheckoutUI() {
      const isDelivery = document.querySelector('input[name="delivery_method"]:checked')?.value === 'Delivery';
      deliveryFields.classList.toggle('is-hidden', !isDelivery);
      deliveryInput.required = isDelivery;

      etaTitle.textContent = isDelivery ? 'Expected Campus Runner Delivery' : 'Expected Stall Pick-up';
      etaText.textContent  = isDelivery
        ? nextSessionText + ' (estimated arrival between 2:00 PM – 5:00 PM)'
        : nextSessionText + ' at Campus Carting Stall (UNIMAS)';

      cashOption.classList.toggle('is-hidden', isDelivery);
      runnerCashNote.classList.toggle('is-hidden', !isDelivery);
      if (isDelivery && cashRadio.checked) {
        duitnowRadio.checked = true;
      }

      const isDuitNow = document.querySelector('input[name="payment_method"]:checked')?.value === 'DuitNow QR';
      duitnowFields.classList.toggle('is-hidden', !isDuitNow);
      paymentRefInput.required = isDuitNow;
      receiptInput.required    = isDuitNow;

      const fee = isDelivery ? deliveryFeeIfDelivery : 0;
      feeEl.textContent   = rm(fee);
      totalEl.textContent = rm(subtotal + fee);
    }

    function updateReceiptPreview() {
      const file = receiptInput.files && receiptInput.files[0];
      if (!file) {
        fileNameBadge.classList.add('is-hidden');
        filePreviewImg.classList.add('is-hidden');
        return;
      }
      fileNameBadge.textContent = file.name;
      fileNameBadge.classList.remove('is-hidden');

      if (file.type && file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = (ev) => {
          filePreviewImg.src = ev.target.result;
          filePreviewImg.classList.remove('is-hidden');
        };
        reader.readAsDataURL(file);
      } else {
        filePreviewImg.classList.add('is-hidden');
      }
    }

    receiptInput.addEventListener('change', updateReceiptPreview);
    ['dragenter', 'dragover'].forEach((evt) => {
      dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.add('is-dragover'); });
    });
    ['dragleave', 'drop'].forEach((evt) => {
      dropzone.addEventListener(evt, () => { dropzone.classList.remove('is-dragover'); });
    });

    deliveryRadios.forEach((r) => r.addEventListener('change', syncCheckoutUI));
    paymentRadios.forEach((r) => r.addEventListener('change', syncCheckoutUI));
    syncCheckoutUI();

    const checkoutForm = document.getElementById('checkout-form');
    const placeOrderBtn = document.getElementById('place-order-btn');
    if (checkoutForm && placeOrderBtn) {
      checkoutForm.addEventListener('submit', function (e) {
        if (placeOrderBtn.disabled) {
          e.preventDefault();
          return;
        }
        placeOrderBtn.disabled = true;
        placeOrderBtn.classList.add('is-loading');
        placeOrderBtn.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span> Placing order...';
      });
      window.addEventListener('pageshow', function () {
        placeOrderBtn.disabled = false;
        placeOrderBtn.classList.remove('is-loading');
        placeOrderBtn.textContent = 'Place Order';
      });
    }
  })();
</script>

<?php require __DIR__ . '/includes/store_foot.php'; ?>