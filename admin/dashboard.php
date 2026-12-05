<?php
// Comment out admin_check.php temporarily ONLY while testing UI without logging in,
// then uncomment before committing!
// require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

$page_title = "Dashboard";
$page_subtitle = "Overview of orders, monthly cookie target & baking session";

// Sample prototype metrics (we will connect live SQL queries next!)
$orders_today = 12;
$cookies_sold_month = 348;
$monthly_revenue = 1820.00;
$estimated_profit = 910.00;

$target_cookies = 500;
$breakeven_cookies = 420;
$progress_percent = min(100, round(($cookies_sold_month / $target_cookies) * 100));
$breakeven_percent = round(($breakeven_cookies / $target_cookies) * 100);

$recent_orders = [
    ['order_no' => 'BMC-20261124-012', 'member' => 'aina_bites', 'items' => 'Classic × 2, Red Velvet × 1', 'total' => 'RM18.00', 'pay' => 'Unpaid', 'status' => 'Order Received'],
    ['order_no' => 'BMC-20261124-011', 'member' => 'haziq.dev', 'items' => 'Pandan Gula Melaka × 4', 'total' => 'RM20.00', 'pay' => 'Paid', 'status' => 'Baking'],
    ['order_no' => 'BMC-20261124-010', 'member' => 'syifaa_99', 'items' => 'Double Dark Espresso × 2', 'total' => 'RM10.00', 'pay' => 'Unpaid', 'status' => 'Ready / Rider Nearby'],
    ['order_no' => 'BMC-20261124-009', 'member' => 'zuraina', 'items' => 'Red Velvet × 3, Walnut × 1', 'total' => 'RM20.00', 'pay' => 'Paid', 'status' => 'Ready / Rider Nearby'],
    ['order_no' => 'BMC-20261124-008', 'member' => 'batrisya.q', 'items' => 'Classic × 6', 'total' => 'RM30.00', 'pay' => 'Paid', 'status' => 'Collected / Received'],
];

$flavour_sales = [
    ['name' => 'Classic Sea Salt Choc Chip', 'sold' => 98],
    ['name' => 'Pandan Gula Melaka', 'sold' => 76],
    ['name' => 'Double Dark Espresso', 'sold' => 64],
    ['name' => 'Red Velvet Cream Cheese', 'sold' => 52],
    ['name' => 'Brown Butter Walnut', 'sold' => 34],
    ['name' => 'Matcha White Chocolate', 'sold' => 24],
];

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- 4 KPI Cards (FR-23, UI-13) -->
<section class="kpi-grid">
    <div class="kpi-card pink">
        <div class="kpi-label">Orders Today</div>
        <div class="kpi-value"><?= $orders_today ?></div>
        <div class="kpi-note">Active pre-orders</div>
    </div>
    <div class="kpi-card green">
        <div class="kpi-label">Cookies Sold (Month)</div>
        <div class="kpi-value"><?= $cookies_sold_month ?> / <?= $target_cookies ?></div>
        <div class="kpi-note"><?= $target_cookies - $cookies_sold_month ?> cookies to goal</div>
    </div>
    <div class="kpi-card amber">
        <div class="kpi-label">Monthly Revenue</div>
        <div class="kpi-value">RM<?= number_format($monthly_revenue, 2) ?></div>
        <div class="kpi-note">Target: RM2,500.00</div>
    </div>
    <div class="kpi-card teal">
        <div class="kpi-label">Estimated Profit</div>
        <div class="kpi-value">RM<?= number_format($estimated_profit, 2) ?></div>
        <div class="kpi-note">After baking ingredients</div>
    </div>
</section>

<!-- Monthly Target Progress Bar (FR-36, B1, B2) -->
<section class="admin-card">
    <div class="admin-card-header">
        <h2 class="admin-card-title">Monthly Target — <?= date('F Y') ?></h2>
        <strong><?= $cookies_sold_month ?> / <?= $target_cookies ?> cookies (<?= $progress_percent ?>%)</strong>
    </div>
    <div class="progress-track">
        <div class="progress-fill" style="width: <?= $progress_percent ?>%;"></div>
        <div class="breakeven-marker" style="left: <?= $breakeven_percent ?>%;" title="Break-even: 420 cookies"></div>
    </div>
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <span class="breakeven-label">▲ Break-even point: 420 cookies (RM2,100)</span>
        <span style="font-size: 0.8rem; color: var(--muted);">Goal: 500 cookies (RM2,500)</span>
    </div>
</section>

<!-- Bottom Split: Recent Orders + Sales by Flavour -->
<section class="dashboard-split">
    <div class="admin-card">
        <div class="admin-card-header">
            <h2 class="admin-card-title">Recent Orders</h2>
            <a href="/byte-me-cookies/admin/orders.php" style="color: var(--teal); font-weight: 700; font-size: 0.86rem; text-decoration: none;">View all →</a>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order No.</th>
                        <th>Member</th>
                        <th>Cookies</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_orders as $order): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($order['order_no']) ?></strong></td>
                        <td><?= htmlspecialchars($order['member']) ?></td>
                        <td><?= htmlspecialchars($order['items']) ?></td>
                        <td><?= htmlspecialchars($order['total']) ?></td>
                        <td>
                            <span class="badge <?= $order['pay'] === 'Paid' ? 'badge-paid' : 'badge-unpaid' ?>">
                                <?= htmlspecialchars($order['pay']) ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars($order['status']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="admin-card">
        <div class="admin-card-header">
            <h2 class="admin-card-title">Sales by Flavour</h2>
        </div>
        <div style="display: flex; flex-direction: column; gap: 12px;">
            <?php foreach ($flavour_sales as $flavour): 
                $bar_width = min(100, round(($flavour['sold'] / 100) * 100));
            ?>
            <div>
                <div style="display: flex; justify-content: space-between; font-size: 0.83rem; margin-bottom: 4px;">
                    <span><?= htmlspecialchars($flavour['name']) ?></span>
                    <strong><?= $flavour['sold'] ?></strong>
                </div>
                <div style="height: 8px; background: var(--cream); border-radius: 999px; overflow: hidden;">
                    <div style="width: <?= $bar_width ?>%; height: 100%; background: var(--teal);"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>