<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_admin()) {
    header("Location: ../auth/login.php");
    exit;
}

$page_title = "Manage Orders";
$page_subtitle = "Process orders, update order status and confirm payments";
$toast_message = "";

// Handle POST Actions (FR-32: Update payment_status, FR-33: Update order_status)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['order_id'])) {
    $order_id = (int)$_POST['order_id'];

    if ($_POST['action'] === 'update_payment' && isset($_POST['payment_status'])) {
        $allowed_pay = ['Pending Verification', 'Verified', 'Rejected'];
        if (in_array($_POST['payment_status'], $allowed_pay, true)) {
            $stmt = $conn->prepare("UPDATE `ORDER` SET payment_status = ? WHERE order_id = ?");
            $stmt->bind_param("si", $_POST['payment_status'], $order_id);
            $stmt->execute();
            $stmt->close();
            $toast_message = "Order #" . str_pad($order_id, 3, '0', STR_PAD_LEFT) . " payment marked as " . $_POST['payment_status'];
        }
    }

    if ($_POST['action'] === 'update_status' && isset($_POST['order_status'])) {
        $allowed_status = ['Pending', 'Confirmed', 'Baking', 'Out for Delivery', 'Completed', 'Cancelled'];
        if (in_array($_POST['order_status'], $allowed_status, true)) {
            $stmt = $conn->prepare("UPDATE `ORDER` SET order_status = ? WHERE order_id = ?");
            $stmt->bind_param("si", $_POST['order_status'], $order_id);
            $stmt->execute();
            $stmt->close();
            $toast_message = "Order #" . str_pad($order_id, 3, '0', STR_PAD_LEFT) . " status updated to " . $_POST['order_status'];
        }
    }
}

// Build Filter Query (FR-30)
$where = [];
$params = [];
$types = "";

if (!empty($_GET['search'])) {
    $search = trim($_GET['search']);
<<<<<<< Updated upstream
    // Support searching by numeric ID or BMC-YYYYMMDD-XXX format
=======
>>>>>>> Stashed changes
    $numeric_id = preg_replace('/^BMC-\d{8}-0*/i', '', $search);
    if (ctype_digit($numeric_id)) {
        $where[] = "o.order_id = ?";
        $params[] = (int)$numeric_id;
        $types .= "i";
    } else {
        $where[] = "u.username LIKE ?";
        $params[] = "%" . $search . "%";
        $types .= "s";
    }
}
if (!empty($_GET['date'])) {
    $where[] = "DATE(o.created_at) = ?";
    $params[] = $_GET['date'];
    $types .= "s";
}
if (!empty($_GET['order_status'])) {
    $where[] = "o.order_status = ?";
    $params[] = $_GET['order_status'];
    $types .= "s";
}
if (!empty($_GET['delivery'])) {
    $where[] = "o.delivery_method = ?";
    $params[] = $_GET['delivery'];
    $types .= "s";
}
if (!empty($_GET['payment'])) {
    $where[] = "o.payment_status = ?";
    $params[] = $_GET['payment'];
    $types .= "s";
}

$sql = "
    SELECT o.*, u.username, u.full_name,
           GROUP_CONCAT(CONCAT(c.flavour_name, ' × ', oi.quantity, ' @ ', oi.unit_price) SEPARATOR '||') AS raw_items,
           GROUP_CONCAT(CONCAT(c.flavour_name, ' × ', oi.quantity) SEPARATOR ', ') AS items_summary
    FROM `ORDER` o
    JOIN `USER` u ON o.user_id = u.user_id
    LEFT JOIN `ORDER_ITEM` oi ON o.order_id = oi.order_id
    LEFT JOIN `COOKIE` c ON oi.cookie_id = c.cookie_id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " GROUP BY o.order_id ORDER BY o.created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$orders = [];
while ($row = $result->fetch_assoc()) {
    $row['order_code'] = 'BMC-' . date('Ymd', strtotime($row['created_at'])) . '-' . str_pad($row['order_id'], 3, '0', STR_PAD_LEFT);
    $row['formatted_date'] = date('d M, g:i A', strtotime($row['created_at']));
    $row['full_date'] = strtoupper(date('l, F j, Y', strtotime($row['created_at'])));
    $orders[] = $row;
}
$stmt->close();

$selected = $orders[0] ?? null;
$all_statuses = ['Pending', 'Confirmed', 'Baking', 'Out for Delivery', 'Completed', 'Cancelled'];

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- Filter Bar (FR-30, UI-14) -->
<section class="admin-card" style="padding: 14px 18px;">
    <form method="GET" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;">
        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <input type="date" name="date" value="<?= htmlspecialchars($_GET['date'] ?? '') ?>" class="input-control" style="width: auto; padding: 8px 12px;" onchange="this.form.submit()">
            
            <select name="order_status" class="input-control" style="width: auto; padding: 8px 12px;" onchange="this.form.submit()">
                <option value="">Order status: All</option>
                <?php foreach ($all_statuses as $st): ?>
                    <option value="<?= $st ?>" <?= ($_GET['order_status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>

            <select name="delivery" class="input-control" style="width: auto; padding: 8px 12px;" onchange="this.form.submit()">
                <option value="">Delivery: All</option>
                <option value="Delivery" <?= ($_GET['delivery'] ?? '') === 'Delivery' ? 'selected' : '' ?>>Campus Runner (Delivery)</option>
                <option value="Pickup" <?= ($_GET['delivery'] ?? '') === 'Pickup' ? 'selected' : '' ?>>Stall Pickup</option>
            </select>

            <select name="payment" class="input-control" style="width: auto; padding: 8px 12px;" onchange="this.form.submit()">
                <option value="">Payment: All</option>
                <option value="Pending Verification" <?= ($_GET['payment'] ?? '') === 'Pending Verification' ? 'selected' : '' ?>>Pending Verification</option>
                <option value="Verified" <?= ($_GET['payment'] ?? '') === 'Verified' ? 'selected' : '' ?>>Verified</option>
                <option value="Rejected" <?= ($_GET['payment'] ?? '') === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>

            <?php if (!empty($_GET)): ?>
                <a href="/byte-me-cookies/admin/orders.php" style="font-size: 0.82rem; color: var(--teal); font-weight: 700; text-decoration: none;">Reset</a>
            <?php endif; ?>
        </div>
        <span style="font-size: 0.85rem; color: var(--muted); font-weight: 600;"><?= count($orders) ?> orders</span>
    </form>
</section>

<!-- Orders Table (FR-29, FR-33, UI-14) -->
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
                    <tr><td colspan="7" style="text-align:center; color:var(--muted); padding:20px;">No matching orders found.</td></tr>
                <?php else: ?>
                    <?php foreach ($orders as $o): 
                        $pay_badge = $o['payment_status'] === 'Verified' ? 'badge-paid' : ($o['payment_status'] === 'Rejected' ? 'badge-received' : 'badge-unpaid');
                    ?>
                    <tr onclick="selectOrder(<?= htmlspecialchars(json_encode($o)) ?>)" style="cursor: pointer;">
                        <td><strong><?= htmlspecialchars($o['order_code']) ?></strong></td>
                        <td><?= htmlspecialchars($o['username']) ?></td>
                        <td><?= htmlspecialchars($o['items_summary'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($o['delivery_method']) ?></td>
                        <td><?= htmlspecialchars($o['payment_method']) ?></td>
                        <td>
                            <span class="badge <?= $pay_badge ?>">
                                <?= htmlspecialchars($o['payment_status']) ?>
                            </span>
                        </td>
                        <td onclick="event.stopPropagation();">
                            <form method="POST" style="margin:0;">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
                                <select name="order_status" class="input-control" style="padding: 6px 10px; font-size: 0.82rem; width: auto;" onchange="this.form.submit()">
                                    <?php foreach ($all_statuses as $stage): ?>
                                        <option value="<?= $stage ?>" <?= $o['order_status'] === $stage ? 'selected' : '' ?>><?= $stage ?></option>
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

<?php if ($selected): ?>
<!-- Selected Order Detail & DuitNow Verification Panel (FR-31, FR-32, Figure 4.4) -->
<section class="admin-card" style="border: 2px solid var(--brown);">
    <div style="display: grid; grid-template-columns: 1.5fr 1fr 0.9fr; gap: 20px; align-items: center;">
        <div>
            <h2 id="detail-order-no" style="font-family: Georgia, serif; color: var(--brown); margin-bottom: 4px;"><?= htmlspecialchars($selected['order_code']) ?></h2>
            <p id="detail-member" style="font-size: 0.85rem; color: var(--muted); margin-bottom: 12px;"><?= htmlspecialchars($selected['username']) ?> · <?= htmlspecialchars($selected['contact_phone']) ?></p>
            <table style="font-size: 0.86rem; width: 100%; border-collapse: collapse;">
                <tr><td style="color: var(--muted); padding: 3px 0; width: 85px;">Items</td><td id="detail-items"><strong><?= htmlspecialchars($selected['items_summary'] ?: '—') ?></strong></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Delivery</td><td id="detail-delivery"><?= htmlspecialchars($selected['delivery_method']) ?> — <?= htmlspecialchars($selected['delivery_location'] ?: 'Campus Carting Stall') ?> <?= $selected['runner_note'] ? '(' . htmlspecialchars($selected['runner_note']) . ')' : '' ?></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Total</td><td id="detail-total">RM<?= number_format((float)$selected['subtotal'], 2) ?> + RM<?= number_format((float)$selected['delivery_fee'], 2) ?> delivery = <strong>RM<?= number_format((float)$selected['total_amount'], 2) ?></strong></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Batch</td><td id="detail-expected"><?= htmlspecialchars($selected['baking_session']) ?></td></tr>
            </table>
        </div>

        <div style="background: var(--cream); border-radius: 14px; padding: 14px; text-align: center;">
            <div style="font-weight: 700; font-size: 0.85rem; color: var(--brown);">Payment proof</div>
            <div id="detail-ref" style="font-size: 0.78rem; color: var(--muted); margin-bottom: 10px;">Ref no. <?= htmlspecialchars($selected['payment_ref'] ?: 'N/A') ?></div>
            <div style="background: var(--white); border: 1px dashed var(--border); border-radius: 10px; padding: 14px;">
                <div id="detail-file" style="font-size: 0.8rem; color: var(--muted); margin-bottom: 6px;">
                    <?= $selected['receipt_path'] ? '🖼️ ' . htmlspecialchars(basename($selected['receipt_path'])) : '💵 ' . htmlspecialchars($selected['payment_method']) ?>
                </div>
                <button type="button" onclick="openReceiptModal()" style="background: none; border: none; color: var(--teal); font-weight: 700; cursor: pointer; text-decoration: underline;">View receipt</button>
            </div>
        </div>

<<<<<<< Updated upstream
        <!-- Right: Admin Actions (FR-32, FR-33) -->
=======
>>>>>>> Stashed changes
        <div style="display: flex; flex-direction: column; gap: 8px;">
            <form method="POST" style="margin:0;">
                <input type="hidden" name="action" value="update_payment">
                <input type="hidden" id="form-pay-order-id" name="order_id" value="<?= $selected['order_id'] ?>">
                <input type="hidden" name="payment_status" value="Verified">
                <button type="submit" class="btn btn-teal">Verify Payment</button>
            </form>

            <form method="POST" style="margin:0;">
                <input type="hidden" name="action" value="update_payment">
                <input type="hidden" id="form-reject-order-id" name="order_id" value="<?= $selected['order_id'] ?>">
                <input type="hidden" name="payment_status" value="Rejected">
                <button type="submit" class="btn btn-outline" style="padding: 8px 14px; font-size: 0.82rem;">Reject Receipt</button>
            </form>

            <span id="detail-created" style="font-size: 0.75rem; color: var(--muted); text-align: center; margin-top: 2px;">
                <?= htmlspecialchars($selected['order_status']) ?> · <?= htmlspecialchars($selected['formatted_date']) ?>
            </span>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Receiptify-Style Byte Me Cookies + Uploaded Proof Modal -->
<div id="receipt-modal" onclick="if(event.target === this) closeReceiptModal()" style="display:none; position:fixed; inset:0; background:rgba(34,20,18,0.65); z-index:100; align-items:center; justify-content:center; padding:20px; overflow-y:auto;">
    <div style="display:flex; flex-wrap:wrap; gap:20px; justify-content:center; align-items:flex-start; max-width:740px; width:100%;">
        
        <!-- Uploaded Receipt Image Preview (if customer uploaded receipt_path) -->
        <div id="uploaded-proof-card" style="display:none; background:var(--white); border-radius:16px; padding:16px; max-width:340px; width:100%; box-shadow:0 18px 40px rgba(0,0,0,0.35); text-align:center;">
            <div style="font-family:Georgia, serif; font-weight:700; color:var(--brown); margin-bottom:8px;">Uploaded DuitNow Proof</div>
            <img id="uploaded-proof-img" src="" alt="Customer DuitNow Receipt" style="width:100%; max-height:380px; object-fit:contain; border-radius:10px; border:1px solid var(--border);">
            <a id="uploaded-proof-link" href="#" target="_blank" style="display:inline-block; margin-top:8px; font-size:0.8rem; color:var(--teal); font-weight:700;">Open full file ↗</a>
        </div>

        <!-- Thermal BYTE-ME Order Receipt -->
        <div style="background:#FAF9F6; width:100%; max-width:340px; padding:28px 22px 22px; box-shadow:0 18px 40px rgba(0,0,0,0.35); font-family:'Courier New', Courier, monospace; color:#1E1E1E; position:relative; border-top:6px dashed #DFCEB8; border-bottom:6px dashed #DFCEB8;">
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
                <span style="width:65px; text-align:right;">AMT</span>
            </div>

            <div id="rec-items-list" style="padding:8px 0; font-size:0.74rem; line-height:1.5; border-bottom:1px dashed #666;"></div>

            <div style="padding:8px 0; font-size:0.75rem; border-bottom:1px dashed #666;">
                <div style="display:flex; justify-content:space-between; margin-bottom:3px;">
                    <span>ITEM COUNT:</span>
                    <span id="rec-count"></span>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:3px;">
                    <span>DELIVERY FEE:</span>
                    <span id="rec-delivery-fee"></span>
                </div>
                <div style="display:flex; justify-content:space-between; font-weight:bold; font-size:0.85rem; margin-top:4px;">
                    <span>TOTAL:</span>
                    <span id="rec-total"></span>
                </div>
            </div>

            <div style="padding:10px 0 14px; font-size:0.73rem; line-height:1.5;">
                <div>METHOD: <span id="rec-method" style="text-transform:uppercase;"></span></div>
                <div>REF NO: <span id="rec-ref"></span></div>
                <div>CUSTOMER: <span id="rec-customer" style="text-transform:uppercase;"></span></div>
                <div>STATUS: <span id="rec-status" style="font-weight:bold; text-transform:uppercase;"></span></div>
            </div>

            <div style="text-align:center;">
                <div style="font-size:0.74rem; letter-spacing:1px; margin-bottom:8px;">THANK YOU FOR ORDERING!</div>
                <div style="height:36px; width:82%; margin:0 auto 5px; background:repeating-linear-gradient(90deg, #111 0px, #111 2px, transparent 2px, transparent 4px, #111 4px, #111 5px, transparent 5px, transparent 8px, #111 8px, #111 11px, transparent 11px, transparent 13px);"></div>
                <div style="font-size:0.7rem; color:#333;">bytemecookies.unimas.my</div>
            </div>

            <button type="button" onclick="closeReceiptModal()" style="margin-top:16px; width:100%; padding:9px; border:none; border-radius:999px; background:var(--brown); color:#FFF; font-family:inherit; font-weight:bold; font-size:0.8rem; cursor:pointer;">Close Receipt</button>
        </div>
    </div>
</div>

<!-- 4-Second Feedback Toast (UI-16) -->
<div id="admin-toast" style="display:none; position:fixed; bottom:24px; right:24px; background:var(--dark-brown); color:var(--white); padding:12px 18px; border-radius:12px; font-size:0.88rem; font-weight:600; box-shadow:0 8px 20px rgba(0,0,0,0.2); z-index:99;"></div>

<script>
let currentOrder = <?= json_encode($selected) ?>;

function selectOrder(order) {
    currentOrder = order;
    document.getElementById('detail-order-no').textContent = order.order_code;
    document.getElementById('detail-member').textContent = order.username + ' · ' + order.contact_phone;
    document.getElementById('detail-items').innerHTML = '<strong>' + (order.items_summary || '—') + '</strong>';
    
    const loc = order.delivery_location || 'Campus Carting Stall';
    const note = order.runner_note ? ' (' + order.runner_note + ')' : '';
    document.getElementById('detail-delivery').textContent = order.delivery_method + ' — ' + loc + note;
    
    const sub = parseFloat(order.subtotal || 0).toFixed(2);
    const fee = parseFloat(order.delivery_fee || 0).toFixed(2);
    const tot = parseFloat(order.total_amount || 0).toFixed(2);
    document.getElementById('detail-total').innerHTML = 'RM' + sub + ' + RM' + fee + ' delivery = <strong>RM' + tot + '</strong>';
    
    document.getElementById('detail-expected').textContent = order.baking_session;
    document.getElementById('detail-ref').textContent = 'Ref no. ' + (order.payment_ref || 'N/A');
    document.getElementById('detail-file').textContent = order.receipt_path ? '🖼️ ' + order.receipt_path.split('/').pop() : '💵 ' + order.payment_method;
    document.getElementById('detail-created').textContent = order.order_status + ' · ' + order.formatted_date;

    document.getElementById('form-pay-order-id').value = order.order_id;
    document.getElementById('form-reject-order-id').value = order.order_id;
}

function openReceiptModal() {
    if (!currentOrder) return;
    document.getElementById('rec-order-no').textContent = currentOrder.order_code;
    document.getElementById('rec-member').textContent = currentOrder.username;
    document.getElementById('rec-date').textContent = currentOrder.full_date;
    document.getElementById('rec-delivery-fee').textContent = 'RM' + parseFloat(currentOrder.delivery_fee || 0).toFixed(2);
    document.getElementById('rec-total').textContent = 'RM' + parseFloat(currentOrder.total_amount || 0).toFixed(2);
    document.getElementById('rec-method').textContent = currentOrder.payment_method;
    document.getElementById('rec-ref').textContent = currentOrder.payment_ref || 'N/A';
    document.getElementById('rec-customer').textContent = currentOrder.username;
    document.getElementById('rec-status').textContent = currentOrder.payment_status;
<<<<<<< Updated upstream
=======

    const proofCard = document.getElementById('uploaded-proof-card');
    if (currentOrder.receipt_path) {
        const path = currentOrder.receipt_path.startsWith('/') ? currentOrder.receipt_path : '/byte-me-cookies/' + currentOrder.receipt_path;
        document.getElementById('uploaded-proof-img').src = path;
        document.getElementById('uploaded-proof-link').href = path;
        proofCard.style.display = 'block';
    } else {
        proofCard.style.display = 'none';
    }
>>>>>>> Stashed changes

    // Show uploaded receipt image if available
    const proofCard = document.getElementById('uploaded-proof-card');
    if (currentOrder.receipt_path) {
        const path = currentOrder.receipt_path.startsWith('/') ? currentOrder.receipt_path : '/byte-me-cookies/' + currentOrder.receipt_path;
        document.getElementById('uploaded-proof-img').src = path;
        document.getElementById('uploaded-proof-link').href = path;
        proofCard.style.display = 'block';
    } else {
        proofCard.style.display = 'none';
    }

    // Parse "Flavour × Qty @ UnitPrice||..."
    const itemsContainer = document.getElementById('rec-items-list');
    itemsContainer.innerHTML = '';
    let totalCookies = 0;

    if (currentOrder.raw_items) {
        currentOrder.raw_items.split('||').forEach(part => {
            const match = part.trim().match(/^(.*?)\s*×\s*(\d+)\s*@\s*([\d.]+)$/);
            let name = part.trim();
            let qty = 1;
            let price = 0;
            if (match) {
                name = match[1].trim();
                qty = parseInt(match[2], 10);
                price = parseFloat(match[3]);
            }
            totalCookies += qty;
            const lineAmt = (qty * price).toFixed(2);
            const paddedQty = String(qty).padStart(2, '0');

            const row = document.createElement('div');
            row.style.cssText = 'display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:6px;';
            row.innerHTML = `
                <span style="width:36px;">${paddedQty}</span>
                <span style="flex:1; padding-right:8px; text-transform:uppercase;">${name}</span>
                <span style="width:65px; text-align:right;">RM${lineAmt}</span>
            `;
            itemsContainer.appendChild(row);
        });
    }

    document.getElementById('rec-count').textContent = totalCookies;
    document.getElementById('receipt-modal').style.display = 'flex';
}

function closeReceiptModal() {
    document.getElementById('receipt-modal').style.display = 'none';
}

function showToast(msg) {
    const toast = document.getElementById('admin-toast');
    toast.textContent = '✓ ' + msg;
    toast.style.display = 'block';
    setTimeout(() => { toast.style.display = 'none'; }, 4000);
}

<?php if (!empty($toast_message)): ?>
showToast(<?= json_encode($toast_message) ?>);
<?php endif; ?>
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>