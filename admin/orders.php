<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['order_admin_csrf'])) {
    $_SESSION['order_admin_csrf'] = bin2hex(random_bytes(32));
}

$page_title = "Manage Orders";
$page_subtitle = "Process orders, update order status and verify DuitNow payments";

$validOrderStatuses = ['Pending', 'Confirmed', 'Baking', 'Out for Delivery', 'Completed', 'Cancelled'];
$validPaymentStatuses = ['Pending Verification', 'Verified', 'Rejected'];

// Handle CSRF-protected POST actions (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['order_admin_csrf'], $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $action = $_POST['action'] ?? '';
    $orderId = (int)($_POST['order_id'] ?? 0);

    if ($orderId > 0) {
        if ($action === 'update_payment') {
            $newPayStatus = $_POST['payment_status'] ?? '';
            if (in_array($newPayStatus, $validPaymentStatuses, true)) {
                $stmt = $conn->prepare("UPDATE `ORDER` SET payment_status = ? WHERE order_id = ?");
                $stmt->bind_param("si", $newPayStatus, $orderId);
                $stmt->execute();
                $stmt->close();

                // Auto-advance Pending order to Confirmed when payment is Verified
                if ($newPayStatus === 'Verified') {
                    $stmt2 = $conn->prepare("UPDATE `ORDER` SET order_status = 'Confirmed' WHERE order_id = ? AND order_status = 'Pending'");
                    $stmt2->bind_param("i", $orderId);
                    $stmt2->execute();
                    $stmt2->close();
                }

                $_SESSION['order_admin_msg'] = sprintf(
                    "Order BMC-%05d payment status updated to %s.",
                    $orderId,
                    $newPayStatus
                );
            }
        } elseif ($action === 'update_status') {
            $newOrderStatus = $_POST['order_status'] ?? '';
            if (in_array($newOrderStatus, $validOrderStatuses, true)) {
                $stmt = $conn->prepare("UPDATE `ORDER` SET order_status = ? WHERE order_id = ?");
                $stmt->bind_param("si", $newOrderStatus, $orderId);
                $stmt->execute();
                $stmt->close();

                $_SESSION['order_admin_msg'] = sprintf(
                    "Order BMC-%05d status updated to %s.",
                    $orderId,
                    $newOrderStatus
                );
            }
        }
    }

    // Preserve active filters + selected order on redirect
    $redirectParams = [];
    foreach (['date', 'order_status', 'delivery', 'payment', 'search'] as $k) {
        if (isset($_POST['filter_' . $k]) && $_POST['filter_' . $k] !== '') {
            $redirectParams[$k] = $_POST['filter_' . $k];
        }
    }
    if ($orderId > 0) {
        $redirectParams['order_id'] = $orderId;
    }
    $qs = $redirectParams ? '?' . http_build_query($redirectParams) : '';
    header('Location: orders.php' . $qs);
    exit;
}

// Read filters from GET
$filterDate = trim($_GET['date'] ?? '');
$filterOrderStatus = trim($_GET['order_status'] ?? '');
$filterDelivery = trim($_GET['delivery'] ?? '');
$filterPayment = trim($_GET['payment'] ?? '');
$filterSearch = trim($_GET['search'] ?? '');
$selectedOrderId = (int)($_GET['order_id'] ?? 0);

$where = [];
$types = '';
$params = [];

if ($filterDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) {
    $where[] = "DATE(o.created_at) = ?";
    $types .= 's';
    $params[] = $filterDate;
}
if ($filterOrderStatus !== '' && in_array($filterOrderStatus, $validOrderStatuses, true)) {
    $where[] = "o.order_status = ?";
    $types .= 's';
    $params[] = $filterOrderStatus;
}
if ($filterDelivery !== '' && in_array($filterDelivery, ['Pickup', 'Delivery'], true)) {
    $where[] = "o.delivery_method = ?";
    $types .= 's';
    $params[] = $filterDelivery;
}
if ($filterPayment !== '' && in_array($filterPayment, $validPaymentStatuses, true)) {
    $where[] = "o.payment_status = ?";
    $types .= 's';
    $params[] = $filterPayment;
}
if ($filterSearch !== '') {
    $numericSearch = preg_replace('/[^0-9]/', '', $filterSearch);
    if ($numericSearch !== '') {
        $where[] = "(o.order_id = ? OR u.username LIKE ? OR u.full_name LIKE ? OR o.payment_ref LIKE ?)";
        $types .= 'isss';
        $params[] = (int)$numericSearch;
        $like = '%' . $filterSearch . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    } else {
        $where[] = "(u.username LIKE ? OR u.full_name LIKE ? OR o.payment_ref LIKE ?)";
        $types .= 'sss';
        $like = '%' . $filterSearch . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT o.order_id,
           o.user_id,
           o.delivery_method,
           o.delivery_location,
           o.runner_note,
           o.contact_phone,
           o.subtotal,
           o.delivery_fee,
           o.total_amount,
           o.payment_method,
           o.payment_ref,
           o.receipt_path,
           o.payment_status,
           o.order_status,
           o.baking_session,
           o.created_at,
           u.username,
           u.full_name,
           u.email
    FROM `ORDER` o
    JOIN `USER` u ON u.user_id = o.user_id
    $whereSql
    ORDER BY o.created_at DESC, o.order_id DESC
";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rawOrders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch line items for all returned orders in one prepared query
$itemsByOrder = [];
if (!empty($rawOrders)) {
    $orderIds = array_map(static fn($r) => (int)$r['order_id'], $rawOrders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemTypes = str_repeat('i', count($orderIds));

    $itemStmt = $conn->prepare("
        SELECT oi.order_id, oi.quantity, oi.unit_price, c.flavour_name
        FROM `ORDER_ITEM` oi
        JOIN `COOKIE` c ON c.cookie_id = oi.cookie_id
        WHERE oi.order_id IN ($placeholders)
        ORDER BY oi.item_id ASC
    ");
    $itemStmt->bind_param($itemTypes, ...$orderIds);
    $itemStmt->execute();
    $itemRes = $itemStmt->get_result();
    while ($item = $itemRes->fetch_assoc()) {
        $oid = (int)$item['order_id'];
        $itemsByOrder[$oid][] = [
            'flavour_name' => $item['flavour_name'],
            'quantity' => (int)$item['quantity'],
            'unit_price' => (float)$item['unit_price'],
        ];
    }
    $itemStmt->close();
}

// Build normalized orders list for table & JS inspection panel
$orders = [];
foreach ($rawOrders as $row) {
    $oid = (int)$row['order_id'];
    $lineItems = $itemsByOrder[$oid] ?? [];
    $summaryParts = [];
    foreach ($lineItems as $li) {
        $summaryParts[] = $li['flavour_name'] . ' × ' . $li['quantity'];
    }

    $orders[] = [
        'id' => $oid,
        'order_no' => sprintf('BMC-%05d', $oid),
        'member' => $row['username'],
        'full_name' => $row['full_name'],
        'phone' => $row['contact_phone'],
        'items' => $summaryParts ? implode(', ', $summaryParts) : '—',
        'line_items' => $lineItems,
        'delivery_method' => $row['delivery_method'],
        'delivery_location' => $row['delivery_location'] ?: ($row['delivery_method'] === 'Pickup' ? 'UNIMAS Campus Stall Pickup' : '—'),
        'runner_note' => $row['runner_note'] ?? '',
        'subtotal' => (float)$row['subtotal'],
        'delivery_fee' => (float)$row['delivery_fee'],
        'total' => (float)$row['total_amount'],
        'expected' => $row['baking_session'] ?: 'Next Available Batch',
        'payment_method' => $row['payment_method'],
        'payment_ref' => $row['payment_ref'] ?: '—',
        'receipt_path' => $row['receipt_path'] ?? '',
        'pay_status' => $row['payment_status'],
        'order_status' => $row['order_status'],
        'created_at' => date('d M Y, g:i A', strtotime($row['created_at'])),
    ];
}

$selected = null;
if (!empty($orders)) {
    $selected = $orders[0];
    if ($selectedOrderId > 0) {
        foreach ($orders as $o) {
            if ($o['id'] === $selectedOrderId) {
                $selected = $o;
                break;
            }
        }
    }
}

$nextStageMap = [
    'Pending' => 'Confirmed',
    'Confirmed' => 'Baking',
    'Baking' => 'Out for Delivery',
    'Out for Delivery' => 'Completed',
    'Completed' => 'Completed',
    'Cancelled' => 'Cancelled',
];

include __DIR__ . '/../includes/admin_head.php';
?>

<?php if (!empty($_SESSION['order_admin_msg'])): ?>
<div style="padding: 12px 16px; border-radius: 10px; background: #dae8d4; color: #2f5e35; font-weight: 600; margin-bottom: 16px;">
    ✓ <?= htmlspecialchars($_SESSION['order_admin_msg']) ?>
</div>
<?php unset($_SESSION['order_admin_msg']); ?>
<?php endif; ?>

<!-- Filter Bar (Figma A2: borderless pill filters, auto-submit on change) -->
<form method="GET" class="orders-filter-bar">
    <div class="orders-filter-pills">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#7A6258" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
        </svg>

        <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>" class="filter-pill" onchange="this.form.submit()" aria-label="Filter by date">

        <div class="filter-pill-wrap">
            <select name="order_status" class="filter-pill" onchange="this.form.submit()" aria-label="Filter by order status">
                <option value="">Order status: All</option>
                <?php foreach ($validOrderStatuses as $st): ?>
                    <option value="<?= htmlspecialchars($st) ?>" <?= $filterOrderStatus === $st ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
                <?php endforeach; ?>
            </select>
            <svg class="filter-pill-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>

        <div class="filter-pill-wrap">
            <select name="delivery" class="filter-pill" onchange="this.form.submit()" aria-label="Filter by delivery">
                <option value="">Delivery: All</option>
                <option value="Delivery" <?= $filterDelivery === 'Delivery' ? 'selected' : '' ?>>Campus Runner</option>
                <option value="Pickup" <?= $filterDelivery === 'Pickup' ? 'selected' : '' ?>>Stall Pick-up</option>
            </select>
            <svg class="filter-pill-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>

        <div class="filter-pill-wrap">
            <select name="payment" class="filter-pill" onchange="this.form.submit()" aria-label="Filter by payment">
                <option value="">Payment: All</option>
                <?php foreach ($validPaymentStatuses as $ps): ?>
                    <option value="<?= htmlspecialchars($ps) ?>" <?= $filterPayment === $ps ? 'selected' : '' ?>><?= htmlspecialchars($ps) ?></option>
                <?php endforeach; ?>
            </select>
            <svg class="filter-pill-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>
    </div>

    <span style="font-size: 0.85rem; color: var(--muted); font-weight: 600;"><?= count($orders) ?> order<?= count($orders) === 1 ? '' : 's' ?></span>
</form>

<!-- Orders Table (FR-29, FR-33, UI-14) -->
<?php if (!empty($orders)): ?>

<section class="admin-card">
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Order No.</th>
                    <th>Member</th>
                    <th>Items</th>
                    <th>Delivery</th>
                    <th>Payment</th>
                    <th>Pay Status</th>
                    <th>Order Status</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($orders)): ?>
                <tr>
                    <td colspan="7" style="text-align: center; color: var(--muted); padding: 24px;">
                        No orders match your current filters.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($orders as $o): ?>
                <?php
                    $isSelected = ($selected && $o['id'] === $selected['id']);
                    $payBadgeClass = $o['pay_status'] === 'Verified' ? 'badge-paid' : 'badge-unpaid';
                ?>
                <tr data-order-row
                    onclick='selectOrder(<?= htmlspecialchars(json_encode($o, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8") ?>, this)'
                    style="cursor: pointer; <?= $isSelected ? 'background: #faf4ea;' : '' ?>">
                    <td><strong><?= htmlspecialchars($o['order_no']) ?></strong></td>
                    <td><?= htmlspecialchars($o['member']) ?></td>
                    <td><?= htmlspecialchars($o['items']) ?></td>
                                        <td>
                        <span class="delivery-cell">
                            <?php if ($o['delivery_method'] === 'Delivery'): ?>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#7A6258" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>
                                </svg>
                            <?php else: ?>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#7A6258" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M2 7h20"/>
                                </svg>
                            <?php endif; ?>
                            <span><?= htmlspecialchars($o['delivery_method']) ?></span>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($o['payment_method']) ?></td>

                    <td>
                        <span class="badge <?= $payBadgeClass ?>">
                            <?= htmlspecialchars($o['pay_status']) ?>
                        </span>
                    </td>

                    <td onclick="event.stopPropagation();">
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['order_admin_csrf']) ?>">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                            <input type="hidden" name="filter_date" value="<?= htmlspecialchars($filterDate) ?>">
                            <input type="hidden" name="filter_order_status" value="<?= htmlspecialchars($filterOrderStatus) ?>">
                            <input type="hidden" name="filter_delivery" value="<?= htmlspecialchars($filterDelivery) ?>">
                            <input type="hidden" name="filter_payment" value="<?= htmlspecialchars($filterPayment) ?>">
                            <input type="hidden" name="filter_search" value="<?= htmlspecialchars($filterSearch) ?>">
                            <select name="order_status" class="input-control" style="padding: 6px 10px; font-size: 0.82rem; width: auto;" onchange="this.form.submit()">
                                <?php foreach ($validOrderStatuses as $stage): ?>
                                    <option value="<?= htmlspecialchars($stage) ?>" <?= $o['order_status'] === $stage ? 'selected' : '' ?>><?= htmlspecialchars($stage) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($selected): ?>
<!-- Selected Order Detail & DuitNow Verification Panel (FR-31, FR-32, Figure 4.4) -->
<section id="order-detail-panel" class="admin-card" style="border: 2px solid var(--brown);">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; align-items: center;">
        <!-- Left: Order & Customer Details -->
        <div>
            <h2 id="detail-order-no" style="font-family: Georgia, serif; color: var(--brown); margin-bottom: 4px;"><?= htmlspecialchars($selected['order_no']) ?></h2>
            <p id="detail-member" style="font-size: 0.85rem; color: var(--muted); margin-bottom: 12px;"><?= htmlspecialchars($selected['full_name']) ?> (<?= htmlspecialchars($selected['member']) ?>) · <?= htmlspecialchars($selected['phone']) ?></p>
            <table style="font-size: 0.86rem; width: 100%; border-collapse: collapse;">
                <tr><td style="color: var(--muted); padding: 3px 0; width: 85px;">Items</td><td id="detail-items"><strong><?= htmlspecialchars($selected['items']) ?></strong></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Delivery</td><td id="detail-delivery"><?= htmlspecialchars($selected['delivery_method']) ?> — <?= htmlspecialchars($selected['delivery_location']) ?></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Total</td><td id="detail-total">RM<?= number_format($selected['subtotal'], 2) ?> + RM<?= number_format($selected['delivery_fee'], 2) ?> delivery = <strong>RM<?= number_format($selected['total'], 2) ?></strong></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Session</td><td id="detail-expected"><?= htmlspecialchars($selected['expected']) ?></td></tr>
            </table>
        </div>

        <!-- Middle: Payment Proof / Receipt Box -->
        <?php $isDuitNow = ($selected['payment_method'] === 'DuitNow QR'); ?>
        <div class="proof-box">
            <div id="detail-proof-title" class="proof-box-title" style="<?= $isDuitNow ? '' : 'display:none;' ?>">DuitNow payment proof</div>
            <div id="detail-ref" class="proof-box-ref" style="<?= $isDuitNow ? '' : 'display:none;' ?>">Ref no. <?= htmlspecialchars($selected['payment_ref']) ?></div>
            <div class="proof-card">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#7A6258" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>
                </svg>
                <div id="detail-file" class="proof-filename">
                    <?= $isDuitNow && $selected['receipt_path'] ? htmlspecialchars(basename($selected['receipt_path'])) : htmlspecialchars($selected['payment_method']) ?>
                </div>
                <button type="button" onclick="openReceiptModal()" class="proof-view-btn">View Receipt</button>
            </div>
        </div>

                <!-- Right: Admin Actions (FR-32, FR-33) -->
        <?php $isVerified = ($selected['pay_status'] === 'Verified'); ?>
        <div style="display: flex; flex-direction: column; gap: 10px;">
            <form method="POST" id="form-verify-payment" style="margin: 0; <?= $isVerified ? 'display:none;' : '' ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['order_admin_csrf']) ?>">
                <input type="hidden" name="action" value="update_payment">
                <input type="hidden" name="order_id" id="input-verify-order-id" value="<?= (int)$selected['id'] ?>">
                <input type="hidden" name="payment_status" value="Verified">
                <input type="hidden" name="filter_date" value="<?= htmlspecialchars($filterDate) ?>">
                <input type="hidden" name="filter_order_status" value="<?= htmlspecialchars($filterOrderStatus) ?>">
                <input type="hidden" name="filter_delivery" value="<?= htmlspecialchars($filterDelivery) ?>">
                <input type="hidden" name="filter_payment" value="<?= htmlspecialchars($filterPayment) ?>">
                <input type="hidden" name="filter_search" value="<?= htmlspecialchars($filterSearch) ?>">
                <button type="submit" class="btn btn-teal" style="width: 100%;">✓ Verify Payment</button>
            </form>
            <?php $isTerminal = in_array($selected['order_status'], ['Completed', 'Cancelled'], true); ?>
            <form method="POST" id="form-next-stage" style="margin: 0; <?= $isTerminal ? 'display:none;' : '' ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['order_admin_csrf']) ?>">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="order_id" id="input-stage-order-id" value="<?= (int)$selected['id'] ?>">
                <input type="hidden" name="order_status" id="input-next-stage" value="<?= htmlspecialchars($nextStageMap[$selected['order_status']] ?? 'Confirmed') ?>">
                <input type="hidden" name="filter_date" value="<?= htmlspecialchars($filterDate) ?>">
                <input type="hidden" name="filter_order_status" value="<?= htmlspecialchars($filterOrderStatus) ?>">
                <input type="hidden" name="filter_delivery" value="<?= htmlspecialchars($filterDelivery) ?>">
                <input type="hidden" name="filter_payment" value="<?= htmlspecialchars($filterPayment) ?>">
                <input type="hidden" name="filter_search" value="<?= htmlspecialchars($filterSearch) ?>">
                <button type="submit" id="btn-next-stage" class="btn btn-primary" style="width: 100%;">
                    Next: <?= htmlspecialchars($nextStageMap[$selected['order_status']] ?? 'Confirmed') ?>
                </button>
            </form>

            <div id="terminal-status-pill"
                 style="<?= $isTerminal ? '' : 'display:none;' ?> text-align:center; padding:10px 14px; border-radius:999px; font-weight:800; font-size:0.86rem; <?= $selected['order_status'] === 'Completed' ? 'background:#D7EEDD; color:#2F5D3A;' : 'background:#F5DDDD; color:#922E36;' ?>">
                <?= $selected['order_status'] === 'Completed' ? '✓ Order Completed' : '✕ Order Cancelled' ?>
            </div>

            <button type="button"
                    id="btn-reject-payment"
                    class="btn"
                    style="width: 100%; background: #f5dddd; color: #922e36; <?= $isVerified ? 'display:none;' : '' ?>"
                    onclick="openRejectModal()">
                ✕ Reject Payment
            </button>

            <span id="detail-created" style="font-size: 0.75rem; color: var(--muted); text-align: center;"><?= htmlspecialchars($selected['order_status']) ?> · <?= htmlspecialchars($selected['created_at']) ?></span>
        </div>

    </div>
</section>
<?php endif; ?>

<!-- Receipt & Uploaded Proof Modal -->
<div id="receipt-modal" onclick="if(event.target === this) closeReceiptModal()" style="display:none; position:fixed; inset:0; background:rgba(34,20,18,0.65); z-index:100; align-items:center; justify-content:center; padding:20px; overflow-y:auto;">
    <div style="background:#FAF9F6; width:100%; max-width:420px; padding:26px 22px 22px; box-shadow:0 18px 40px rgba(0,0,0,0.35); font-family:'Courier New', Courier, monospace; color:#1E1E1E; position:relative; border-top:6px dashed #DFCEB8; border-bottom:6px dashed #DFCEB8; max-height:90vh; overflow-y:auto;">

        <div style="text-align:center; margin-bottom:14px;">
            <div style="font-family:Arial, Helvetica, sans-serif; font-weight:900; font-size:1.55rem; letter-spacing:1px; color:#111;">BYTE-ME</div>
            <div style="font-size:0.74rem; letter-spacing:1.5px; color:#444; margin-top:2px;">UNIMAS CAMPUS BAKERY</div>
        </div>

        <div style="font-size:0.74rem; line-height:1.45; margin-bottom:8px;">
            <div>ORDER <span id="rec-order-no"></span> FOR <span id="rec-member" style="text-transform:uppercase;"></span></div>
            <div id="rec-date"></div>
        </div>

        <div style="display:flex; justify-content:space-between; border-top:1px dashed #666; border-bottom:1px dashed #666; padding:5px 0; font-size:0.74rem; font-weight:bold;">
            <span style="width:36px;">QTY</span>
            <span style="flex:1;">ITEM</span>
            <span style="width:70px; text-align:right;">AMT</span>
        </div>

        <div id="rec-items-list" style="padding:8px 0; font-size:0.74rem; line-height:1.5; border-bottom:1px dashed #666;"></div>

        <div style="padding:8px 0; font-size:0.75rem; border-bottom:1px dashed #666;">
            <div style="display:flex; justify-content:space-between; margin-bottom:3px;">
                <span>ITEM COUNT:</span>
                <span id="rec-count">0</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:3px;">
                <span>DELIVERY FEE:</span>
                <span id="rec-delivery-fee">RM0.00</span>
            </div>
            <div style="display:flex; justify-content:space-between; font-weight:bold; font-size:0.85rem; margin-top:4px;">
                <span>TOTAL:</span>
                <span id="rec-total">RM0.00</span>
            </div>
        </div>

        <div style="padding:10px 0 12px; font-size:0.73rem; line-height:1.5;">
            <div>METHOD: <span id="rec-method" style="text-transform:uppercase;"></span></div>
            <div>REF NO: <span id="rec-ref"></span></div>
            <div>PAY STATUS: <span id="rec-status" style="font-weight:bold; text-transform:uppercase;"></span></div>
        </div>

        <!-- Uploaded DuitNow Receipt Preview -->
        <div id="rec-proof-wrap" style="display:none; margin-bottom:14px; text-align:center; background:#fff; padding:10px; border:1px solid #dfceb8; border-radius:8px;">
            <div style="font-family:Arial,sans-serif; font-size:0.76rem; font-weight:700; color:#5A3825; margin-bottom:8px;">Uploaded DuitNow Receipt</div>
            <img id="rec-proof-img" src="" alt="Uploaded DuitNow Receipt" style="max-width:100%; max-height:260px; object-fit:contain; border-radius:6px;">
            <div style="margin-top:6px;">
                <a id="rec-proof-link" href="#" target="_blank" rel="noopener" style="font-family:Arial,sans-serif; font-size:0.76rem; color:#347E76; font-weight:700;">Open full receipt in new tab ↗</a>
            </div>
        </div>

        <button type="button" onclick="closeReceiptModal()" style="margin-top:8px; width:100%; padding:9px; border:none; border-radius:999px; background:var(--brown); color:#FFF; font-family:inherit; font-weight:bold; font-size:0.8rem; cursor:pointer;">Close Receipt</button>
    </div>
</div>
<!-- Custom Reject Payment Modal -->
<div id="rejectModal" class="warn-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="rejectModalTitle">
    <div class="warn-modal-card">
        <div class="warn-modal-icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <div>
            <h3 id="rejectModalTitle" class="warn-modal-title">Reject payment?</h3>
            <p id="rejectModalText" class="warn-modal-text"></p>
            <form method="POST" class="warn-modal-actions" style="margin:0;">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['order_admin_csrf']) ?>">
                <input type="hidden" name="action" value="update_payment">
                <input type="hidden" name="order_id" id="rejectModalOrderId" value="0">
                <input type="hidden" name="payment_status" value="Rejected">
                <input type="hidden" name="filter_date" value="<?= htmlspecialchars($filterDate) ?>">
                <input type="hidden" name="filter_order_status" value="<?= htmlspecialchars($filterOrderStatus) ?>">
                <input type="hidden" name="filter_delivery" value="<?= htmlspecialchars($filterDelivery) ?>">
                <input type="hidden" name="filter_payment" value="<?= htmlspecialchars($filterPayment) ?>">
                <input type="hidden" name="filter_search" value="<?= htmlspecialchars($filterSearch) ?>">
                <button type="button" class="btn-warn-cancel" onclick="closeRejectModal()">Cancel</button>
                <button type="submit" class="btn-warn-danger">Reject Payment</button>
            </form>
        </div>
    </div>
</div>
<script>
const nextStageMap = <?= json_encode($nextStageMap) ?>;
let currentOrder = <?= json_encode($selected, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function selectOrder(order, rowEl) {
    currentOrder = order;
    if (rowEl) {
        document.querySelectorAll('tr[data-order-row]').forEach(tr => tr.style.background = '');
        rowEl.style.background = '#faf4ea';
    }

    // Update left-side order & customer details
    document.getElementById('detail-order-no').textContent = order.order_no;
    document.getElementById('detail-member').textContent = order.full_name + ' (' + order.member + ') · ' + order.phone;
    const itemsEl = document.getElementById('detail-items');
    itemsEl.textContent = '';
    const strongItems = document.createElement('strong');
    strongItems.textContent = order.items;
    itemsEl.appendChild(strongItems);
    document.getElementById('detail-delivery').textContent = order.delivery_method + ' — ' + order.delivery_location;
    const totalEl = document.getElementById('detail-total');
    totalEl.textContent = 'RM' + Number(order.subtotal).toFixed(2) + ' + RM' + Number(order.delivery_fee).toFixed(2) + ' delivery = ';
    const strongTotal = document.createElement('strong');
    strongTotal.textContent = 'RM' + Number(order.total).toFixed(2);
    totalEl.appendChild(strongTotal);
    document.getElementById('detail-expected').textContent = order.expected;

    // Show DuitNow header/ref only for DuitNow QR; Cash at Stall shows clean View Receipt card
    const isDuitNow = order.payment_method === 'DuitNow QR';
    document.getElementById('detail-proof-title').style.display = isDuitNow ? '' : 'none';
    document.getElementById('detail-ref').style.display = isDuitNow ? '' : 'none';
    document.getElementById('detail-ref').textContent = 'Ref no. ' + order.payment_ref;
    document.getElementById('detail-file').textContent = (isDuitNow && order.receipt_path)
        ? order.receipt_path.split('/').pop()
        : order.payment_method;
    document.getElementById('detail-created').textContent = order.order_status + ' · ' + order.created_at;

    document.getElementById('input-verify-order-id').value = order.id;
    document.getElementById('input-stage-order-id').value = order.id;

    // Hide Verify & Reject buttons if payment is already Verified
    const isVerified = order.pay_status === 'Verified';
    document.getElementById('form-verify-payment').style.display = isVerified ? 'none' : '';
    document.getElementById('btn-reject-payment').style.display = isVerified ? 'none' : '';

    // Hide Next button when order is Completed or Cancelled
    const isTerminal = (order.order_status === 'Completed' || order.order_status === 'Cancelled');
    document.getElementById('form-next-stage').style.display = isTerminal ? 'none' : '';
    const termPill = document.getElementById('terminal-status-pill');
    if (isTerminal) {
        termPill.style.display = '';
        const isDone = order.order_status === 'Completed';
        termPill.textContent = isDone ? '✓ Order Completed' : '✕ Order Cancelled';
        termPill.style.background = isDone ? '#D7EEDD' : '#F5DDDD';
        termPill.style.color = isDone ? '#2F5D3A' : '#922E36';
    } else {
        termPill.style.display = 'none';
        const nextStage = nextStageMap[order.order_status] || 'Confirmed';
        document.getElementById('input-next-stage').value = nextStage;
        document.getElementById('btn-next-stage').textContent = 'Next: ' + nextStage;
    }

    if (window.innerWidth < 900) {
        const panel = document.getElementById('order-detail-panel');
        if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function openRejectModal() {
    if (!currentOrder) return;
    document.getElementById('rejectModalOrderId').value = currentOrder.id;
    document.getElementById('rejectModalTitle').textContent = 'Reject payment for "' + currentOrder.order_no + '"?';
    document.getElementById('rejectModalText').textContent =
        'This will mark payment from ' + currentOrder.full_name + ' (' + currentOrder.member + ') as Rejected. You can still verify it later if they resend a valid receipt.';
    document.getElementById('rejectModal').classList.add('is-open');
}

function closeRejectModal() {
    document.getElementById('rejectModal').classList.remove('is-open');
}

function openReceiptModal() {
    if (!currentOrder) return;
    document.getElementById('rec-order-no').textContent = currentOrder.order_no;
    document.getElementById('rec-member').textContent = currentOrder.member;
    document.getElementById('rec-date').textContent = currentOrder.created_at.toUpperCase();
    document.getElementById('rec-delivery-fee').textContent = 'RM' + Number(currentOrder.delivery_fee).toFixed(2);
    document.getElementById('rec-total').textContent = 'RM' + Number(currentOrder.total).toFixed(2);
    document.getElementById('rec-method').textContent = currentOrder.payment_method;
    document.getElementById('rec-ref').textContent = currentOrder.payment_ref;
    document.getElementById('rec-status').textContent = currentOrder.pay_status;

    const itemsContainer = document.getElementById('rec-items-list');
    itemsContainer.textContent = '';
    let totalCookies = 0;

    (currentOrder.line_items || []).forEach(li => {
        const qty = Number(li.quantity);
        const lineAmt = (qty * Number(li.unit_price)).toFixed(2);
        totalCookies += qty;

        const row = document.createElement('div');
        row.style.cssText = 'display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:6px;';
        const qSpan = document.createElement('span');
        qSpan.style.width = '36px';
        qSpan.textContent = String(qty).padStart(2, '0');
        const nSpan = document.createElement('span');
        nSpan.style.cssText = 'flex:1; padding-right:8px; text-transform:uppercase;';
        nSpan.textContent = li.flavour_name;
        const aSpan = document.createElement('span');
        aSpan.style.cssText = 'width:70px; text-align:right;';
        aSpan.textContent = 'RM' + lineAmt;
        row.append(qSpan, nSpan, aSpan);
        itemsContainer.appendChild(row);
    });

    document.getElementById('rec-count').textContent = totalCookies;

    const proofWrap = document.getElementById('rec-proof-wrap');
    const proofImg = document.getElementById('rec-proof-img');
    const proofLink = document.getElementById('rec-proof-link');
    if (currentOrder.receipt_path) {
        const url = '/byte-me-cookies/' + currentOrder.receipt_path.replace(/^\/+/, '');
        proofImg.src = url;
        proofLink.href = url;
        proofWrap.style.display = 'block';
    } else {
        proofWrap.style.display = 'none';
        proofImg.src = '';
    }

    document.getElementById('receipt-modal').style.display = 'flex';
}

// Close the receipt popup
function closeReceiptModal() {
    document.getElementById('receipt-modal').style.display = 'none';
}
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
