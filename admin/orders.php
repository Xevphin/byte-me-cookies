<?php
// Uncomment after testing UI without login
// require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

$page_title = "Manage Orders";
$page_subtitle = "Process orders, update order status and confirm payments";

// Prototype sample data matching SRS Figure 4.4
$orders = [
    [
        'id' => 1,
        'order_no' => 'BMC-20261124-012',
        'member' => 'aina_bites',
        'phone' => '012-345 6789',
        'items' => 'Classic Sea Salt Choc Chip × 2, Red Velvet Cream Cheese × 1',
        'delivery_method' => 'Runner',
        'delivery_location' => 'Faculty of Computer Science & IT, main lobby',
        'subtotal' => 15.00,
        'delivery_fee' => 3.00,
        'total' => 18.00,
        'expected' => 'Sat, 28 Nov 2026, 2:00 – 5:00 PM',
        'payment_method' => 'DuitNow QR',
        'payment_ref' => '2026112412345678',
        'receipt_file' => 'receipt_aina.jpg',
        'pay_status' => 'Unpaid',
        'order_status' => 'Order Received',
        'created_at' => '24 Nov, 9:42 AM'
    ],
    [
        'id' => 2,
        'order_no' => 'BMC-20261124-011',
        'member' => 'haziq.dev',
        'phone' => '013-888 1234',
        'items' => 'Pandan Gula Melaka × 4',
        'delivery_method' => 'Runner',
        'delivery_location' => 'Kolej Rafflesia, Block B',
        'subtotal' => 20.00,
        'delivery_fee' => 0.00,
        'total' => 20.00,
        'expected' => 'Sat, 28 Nov 2026, 2:00 – 5:00 PM',
        'payment_method' => 'DuitNow QR',
        'payment_ref' => '2026112499887766',
        'receipt_file' => 'receipt_haziq.jpg',
        'pay_status' => 'Paid',
        'order_status' => 'Baking',
        'created_at' => '24 Nov, 9:15 AM'
    ],
    [
        'id' => 3,
        'order_no' => 'BMC-20261124-010',
        'member' => 'syifaa_99',
        'phone' => '011-223 4455',
        'items' => 'Double Dark Espresso × 2',
        'delivery_method' => 'Stall pick-up',
        'delivery_location' => 'Campus Carting Stall (DeTAR)',
        'subtotal' => 10.00,
        'delivery_fee' => 0.00,
        'total' => 10.00,
        'expected' => 'Sat, 28 Nov 2026, 12:00 – 2:00 PM',
        'payment_method' => 'Cash',
        'payment_ref' => 'Pay at stall',
        'receipt_file' => '',
        'pay_status' => 'Unpaid',
        'order_status' => 'Ready / Rider Nearby',
        'created_at' => '24 Nov, 8:50 AM'
    ]
];

$selected = $orders[0]; // Default selected order for bottom inspection card
include __DIR__ . '/../includes/admin_head.php';
?>

<!-- Filter Bar (FR-30, UI-14) -->
<section class="admin-card" style="padding: 14px 18px;">
    <form method="GET" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;">
        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <input type="date" name="date" class="input-control" style="width: auto; padding: 8px 12px;">
            <select name="order_status" class="input-control" style="width: auto; padding: 8px 12px;">
                <option value="">Order status: All</option>
                <option value="Order Received">Order Received</option>
                <option value="Baking">Baking</option>
                <option value="Ready / Rider Nearby">Ready / Rider Nearby</option>
                <option value="Collected / Received">Collected / Received</option>
            </select>
            <select name="delivery" class="input-control" style="width: auto; padding: 8px 12px;">
                <option value="">Delivery: All</option>
                <option value="Runner">Campus Runner</option>
                <option value="Stall pick-up">Stall pick-up</option>
            </select>
            <select name="payment" class="input-control" style="width: auto; padding: 8px 12px;">
                <option value="">Payment: All</option>
                <option value="Paid">Paid</option>
                <option value="Unpaid">Unpaid</option>
            </select>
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
                <?php foreach ($orders as $o): ?>
                <tr onclick="selectOrder(<?= htmlspecialchars(json_encode($o)) ?>)" style="cursor: pointer;">
                    <td><strong><?= htmlspecialchars($o['order_no']) ?></strong></td>
                    <td><?= htmlspecialchars($o['member']) ?></td>
                    <td><?= htmlspecialchars($o['items']) ?></td>
                    <td><?= htmlspecialchars($o['delivery_method']) ?></td>
                    <td><?= htmlspecialchars($o['payment_method']) ?></td>
                    <td>
                        <span class="badge <?= $o['pay_status'] === 'Paid' ? 'badge-paid' : 'badge-unpaid' ?>">
                            <?= htmlspecialchars($o['pay_status']) ?>
                        </span>
                    </td>
                    <td onclick="event.stopPropagation();">
                        <select class="input-control" style="padding: 6px 10px; font-size: 0.82rem; width: auto;" onchange="showToast('Order <?= $o['order_no'] ?> updated to ' + this.value)">
                            <?php foreach (['Order Received', 'Baking', 'Ready / Rider Nearby', 'Collected / Received'] as $stage): ?>
                                <option value="<?= $stage ?>" <?= $o['order_status'] === $stage ? 'selected' : '' ?>><?= $stage ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Selected Order Detail & DuitNow Verification Panel (FR-31, FR-32, Figure 4.4) -->
<section class="admin-card" style="border: 2px solid var(--brown);">
    <div style="display: grid; grid-template-columns: 1.5fr 1fr 0.9fr; gap: 20px; align-items: center;">
        <!-- Left: Order & Customer Details -->
        <div>
            <h2 id="detail-order-no" style="font-family: Georgia, serif; color: var(--brown); margin-bottom: 4px;"><?= $selected['order_no'] ?></h2>
            <p id="detail-member" style="font-size: 0.85rem; color: var(--muted); margin-bottom: 12px;"><?= $selected['member'] ?> · <?= $selected['phone'] ?></p>
            <table style="font-size: 0.86rem; width: 100%; border-collapse: collapse;">
                <tr><td style="color: var(--muted); padding: 3px 0; width: 85px;">Items</td><td id="detail-items"><strong><?= $selected['items'] ?></strong></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Delivery</td><td id="detail-delivery"><?= $selected['delivery_method'] ?> — <?= $selected['delivery_location'] ?></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Total</td><td id="detail-total">RM<?= number_format($selected['subtotal'], 2) ?> + RM<?= number_format($selected['delivery_fee'], 2) ?> delivery = <strong>RM<?= number_format($selected['total'], 2) ?></strong></td></tr>
                <tr><td style="color: var(--muted); padding: 3px 0;">Expected</td><td id="detail-expected"><?= $selected['expected'] ?></td></tr>
            </table>
        </div>

        <!-- Middle: DuitNow Payment Proof Box (EI-03, FR-31) -->
        <div style="background: var(--cream); border-radius: 14px; padding: 14px; text-align: center;">
            <div style="font-weight: 700; font-size: 0.85rem; color: var(--brown);">Payment proof</div>
            <div id="detail-ref" style="font-size: 0.78rem; color: var(--muted); margin-bottom: 10px;">Ref no. <?= $selected['payment_ref'] ?></div>
            <div style="background: var(--white); border: 1px dashed var(--border); border-radius: 10px; padding: 14px;">
                <div id="detail-file" style="font-size: 0.8rem; color: var(--muted); margin-bottom: 6px;">🖼️ <?= $selected['receipt_file'] ?: 'Cash payment at stall' ?></div>
                <button type="button" onclick="openReceiptModal()" style="background: none; border: none; color: var(--teal); font-weight: 700; cursor: pointer; text-decoration: underline;">View receipt</button>
            </div>
        </div>

        <!-- Right: Admin Actions (FR-32, FR-33) -->
        <div style="display: flex; flex-direction: column; gap: 10px;">
            <button type="button" class="btn btn-teal" onclick="showToast('Payment verified & marked as Paid!')">Mark as Paid</button>
            <button type="button" class="btn btn-primary" onclick="showToast('Order moved to next stage!')">Next: Baking</button>
            <span id="detail-created" style="font-size: 0.75rem; color: var(--muted); text-align: center;">Order Received · <?= $selected['created_at'] ?></span>
        </div>
    </div>
</section>

<!-- Receiptify-Style Byte Me Cookies Receipt Modal -->
<div id="receipt-modal" onclick="if(event.target === this) closeReceiptModal()" style="display:none; position:fixed; inset:0; background:rgba(34,20,18,0.65); z-index:100; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#FAF9F6; width:100%; max-width:340px; padding:28px 22px 22px; box-shadow:0 18px 40px rgba(0,0,0,0.35); font-family:'Courier New', Courier, monospace; color:#1E1E1E; position:relative; border-top:6px dashed #DFCEB8; border-bottom:6px dashed #DFCEB8;">
        
        <!-- Header -->
        <div style="text-align:center; margin-bottom:14px;">
            <div style="font-family:Arial, Helvetica, sans-serif; font-weight:900; font-size:1.55rem; letter-spacing:1px; color:#111;">BYTE-ME</div>
            <div style="font-size:0.74rem; letter-spacing:1.5px; color:#444; margin-top:2px;">UNIMAS CAMPUS BAKERY</div>
        </div>

        <!-- Order Meta -->
        <div style="font-size:0.74rem; line-height:1.45; margin-bottom:8px;">
            <div>ORDER <span id="rec-order-no">BMC-20261124-012</span> FOR <span id="rec-member" style="text-transform:uppercase;">AINA_BITES</span></div>
            <div id="rec-date">TUESDAY, NOVEMBER 24, 2026</div>
        </div>

        <!-- Table Header -->
        <div style="display:flex; justify-content:space-between; border-top:1px dashed #666; border-bottom:1px dashed #666; padding:5px 0; font-size:0.74rem; font-weight:bold;">
            <span style="width:36px;">QTY</span>
            <span style="flex:1;">ITEM</span>
            <span style="width:65px; text-align:right;">AMT</span>
        </div>

        <!-- Dynamic Cookie Line Items -->
        <div id="rec-items-list" style="padding:8px 0; font-size:0.74rem; line-height:1.5; border-bottom:1px dashed #666;"></div>

        <!-- Totals -->
        <div style="padding:8px 0; font-size:0.75rem; border-bottom:1px dashed #666;">
            <div style="display:flex; justify-content:space-between; margin-bottom:3px;">
                <span>ITEM COUNT:</span>
                <span id="rec-count">3</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:3px;">
                <span>DELIVERY FEE:</span>
                <span id="rec-delivery-fee">RM3.00</span>
            </div>
            <div style="display:flex; justify-content:space-between; font-weight:bold; font-size:0.85rem; margin-top:4px;">
                <span>TOTAL:</span>
                <span id="rec-total">RM18.00</span>
            </div>
        </div>

        <!-- Payment Reference & Customer Details -->
        <div style="padding:10px 0 14px; font-size:0.73rem; line-height:1.5;">
            <div>METHOD: <span id="rec-method" style="text-transform:uppercase;">DUITNOW QR</span></div>
            <div>REF NO: <span id="rec-ref">2026112412345678</span></div>
            <div>CUSTOMER: <span id="rec-customer" style="text-transform:uppercase;">AINA_BITES</span></div>
            <div>STATUS: <span id="rec-status" style="font-weight:bold; text-transform:uppercase;">UNPAID</span></div>
        </div>

        <!-- Footer & Barcode -->
        <div style="text-align:center;">
            <div style="font-size:0.74rem; letter-spacing:1px; margin-bottom:8px;">THANK YOU FOR ORDERING!</div>
            <div style="height:36px; width:82%; margin:0 auto 5px; background:repeating-linear-gradient(90deg, #111 0px, #111 2px, transparent 2px, transparent 4px, #111 4px, #111 5px, transparent 5px, transparent 8px, #111 8px, #111 11px, transparent 11px, transparent 13px);"></div>
            <div style="font-size:0.7rem; color:#333;">bytemecookies.unimas.my</div>
        </div>

        <!-- Close Button -->
        <button type="button" onclick="closeReceiptModal()" style="margin-top:16px; width:100%; padding:9px; border:none; border-radius:999px; background:var(--brown); color:#FFF; font-family:inherit; font-weight:bold; font-size:0.8rem; cursor:pointer;">Close Receipt</button>
    </div>
</div>

<!-- 4-Second Feedback Toast (UI-16) -->
<div id="admin-toast" style="display:none; position:fixed; bottom:24px; right:24px; background:var(--dark-brown); color:var(--white); padding:12px 18px; border-radius:12px; font-size:0.88rem; font-weight:600; box-shadow:0 8px 20px rgba(0,0,0,0.2); z-index:99;"></div>

<script>
let currentOrder = <?= json_encode($selected) ?>;

function selectOrder(order) {
    currentOrder = order;
    document.getElementById('detail-order-no').textContent = order.order_no;
    document.getElementById('detail-member').textContent = order.member + ' · ' + order.phone;
    document.getElementById('detail-items').innerHTML = '<strong>' + order.items + '</strong>';
    document.getElementById('detail-delivery').textContent = order.delivery_method + ' — ' + order.delivery_location;
    document.getElementById('detail-total').innerHTML = 'RM' + order.subtotal.toFixed(2) + ' + RM' + order.delivery_fee.toFixed(2) + ' delivery = <strong>RM' + order.total.toFixed(2) + '</strong>';
    document.getElementById('detail-expected').textContent = order.expected;
    document.getElementById('detail-ref').textContent = 'Ref no. ' + order.payment_ref;
    document.getElementById('detail-file').textContent = order.receipt_file ? '🖼️ ' + order.receipt_file : '💵 Cash payment at stall';
    document.getElementById('detail-created').textContent = order.order_status + ' · ' + order.created_at;
}

function openReceiptModal() {
    document.getElementById('rec-order-no').textContent = currentOrder.order_no;
    document.getElementById('rec-member').textContent = currentOrder.member;
    document.getElementById('rec-date').textContent = currentOrder.created_at.toUpperCase();
    document.getElementById('rec-delivery-fee').textContent = 'RM' + currentOrder.delivery_fee.toFixed(2);
    document.getElementById('rec-total').textContent = 'RM' + currentOrder.total.toFixed(2);
    document.getElementById('rec-method').textContent = currentOrder.payment_method;
    document.getElementById('rec-ref').textContent = currentOrder.payment_ref;
    document.getElementById('rec-customer').textContent = currentOrder.member;
    document.getElementById('rec-status').textContent = currentOrder.pay_status;

    const itemsContainer = document.getElementById('rec-items-list');
    itemsContainer.innerHTML = '';
    let totalCookies = 0;

    currentOrder.items.split(',').forEach(part => {
        const match = part.trim().match(/^(.*?)\s*[×x]\s*(\d+)$/i);
        let name = part.trim();
        let qty = 1;
        if (match) {
            name = match[1].trim();
            qty = parseInt(match[2], 10);
        }
        totalCookies += qty;
        const lineAmt = (qty * 5.00).toFixed(2);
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
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>