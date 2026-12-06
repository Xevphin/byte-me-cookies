<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_admin()) {
    header("Location: ../auth/login.php");
    exit;
}

$page_title = "Dashboard";
$page_subtitle = "Overview of orders, monthly cookie target & baking session";

// 1. Orders Today (excluding Cancelled)
$res_today = $conn->query("SELECT COUNT(*) AS cnt FROM `ORDER` WHERE DATE(created_at) = CURDATE() AND order_status != 'Cancelled'");
$orders_today = (int)($res_today->fetch_assoc()['cnt'] ?? 0);

// 2. Cookies Sold This Month (valid non-cancelled orders)
$res_cookies = $conn->query("
    SELECT COALESCE(SUM(oi.quantity), 0) AS total_qty
    FROM `ORDER_ITEM` oi
    JOIN `ORDER` o ON oi.order_id = o.order_id
    WHERE MONTH(o.created_at) = MONTH(CURDATE())
      AND YEAR(o.created_at) = YEAR(CURDATE())
      AND o.order_status != 'Cancelled'
");
$cookies_sold_month = (int)($res_cookies->fetch_assoc()['total_qty'] ?? 0);

<<<<<<< Updated upstream
// 3. Monthly Revenue (Verified payments or non-cancelled orders this month)
=======
// 3. Monthly Revenue (non-cancelled orders this month)
>>>>>>> Stashed changes
$res_rev = $conn->query("
    SELECT COALESCE(SUM(total_amount), 0) AS rev
    FROM `ORDER`
    WHERE MONTH(created_at) = MONTH(CURDATE())
      AND YEAR(created_at) = YEAR(CURDATE())
      AND order_status != 'Cancelled'
");
$monthly_revenue = (float)($res_rev->fetch_assoc()['rev'] ?? 0.00);
<<<<<<< Updated upstream
$estimated_profit = $monthly_revenue * 0.50; // ~50% net margin after ingredients
=======
$estimated_profit = $monthly_revenue * 0.50;
>>>>>>> Stashed changes

$target_cookies = 500;
$breakeven_cookies = 420;
$progress_percent = min(100, round(($cookies_sold_month / $target_cookies) * 100));
$breakeven_percent = round(($breakeven_cookies / $target_cookies) * 100);

// 4. Recent 5 Orders
$recent_orders = [];
$res_recent = $conn->query("
    SELECT o.order_id, o.total_amount, o.payment_status, o.order_status, o.created_at,
           u.username,
           GROUP_CONCAT(CONCAT(c.flavour_name, ' × ', oi.quantity) SEPARATOR ', ') AS items_summary
    FROM `ORDER` o
    JOIN `USER` u ON o.user_id = u.user_id
    LEFT JOIN `ORDER_ITEM` oi ON o.order_id = oi.order_id
    LEFT JOIN `COOKIE` c ON oi.cookie_id = c.cookie_id
    GROUP BY o.order_id
    ORDER BY o.created_at DESC
    LIMIT 5
");
while ($row = $res_recent->fetch_assoc()) {
    $recent_orders[] = $row;
}

// 5. Sales by Flavour (All flavours from COOKIE table)
$flavour_sales = [];
$max_sold = 1;
$res_flavours = $conn->query("
    SELECT c.flavour_name, COALESCE(SUM(oi.quantity), 0) AS sold
    FROM `COOKIE` c
    LEFT JOIN `ORDER_ITEM` oi ON c.cookie_id = oi.cookie_id
    LEFT JOIN `ORDER` o ON oi.order_id = o.order_id AND o.order_status != 'Cancelled'
    GROUP BY c.cookie_id
    ORDER BY sold DESC
");
while ($row = $res_flavours->fetch_assoc()) {
    $row['sold'] = (int)$row['sold'];
    if ($row['sold'] > $max_sold) {
        $max_sold = $row['sold'];
    }
    $flavour_sales[] = $row;
}

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- 4 KPI Cards (FR-23, UI-13) -->
<section class="kpi-grid">
    <div class="kpi-card pink">
        <div class="kpi-label">Orders Today</div>
        <div class="kpi-value"><?= $orders_today ?></div>
        <div class="kpi-note">Active pre-orders today</div>
    </div>
    <div class="kpi-card green">
        <div class="kpi-label">Cookies Sold (Month)</div>
        <div class="kpi-value"><?= $cookies_sold_month ?> / <?= $target_cookies ?></div>
        <div class="kpi-note"><?= max(0, $target_cookies - $cookies_sold_month) ?> cookies to goal</div>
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
        <span class="breakeven-label">▲ Break-even point: 420 cookies</span>
        <span style="font-size: 0.8rem; color: var(--muted);">Goal: 500 cookies</span>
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
                        <th>Order ID</th>
                        <th>Member</th>
                        <th>Cookies</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_orders)): ?>
                        <tr><td colspan="6" style="text-align:center; color:var(--muted);">No orders placed yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_orders as $order): 
                            $order_code = 'BMC-' . date('Ymd', strtotime($order['created_at'])) . '-' . str_pad($order['order_id'], 3, '0', STR_PAD_LEFT);
                            $pay_badge = $order['payment_status'] === 'Verified' ? 'badge-paid' : ($order['payment_status'] === 'Rejected' ? 'badge-received' : 'badge-unpaid');
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($order_code) ?></strong></td>
                            <td><?= htmlspecialchars($order['username']) ?></td>
                            <td><?= htmlspecialchars($order['items_summary'] ?: '—') ?></td>
                            <td>RM<?= number_format((float)$order['total_amount'], 2) ?></td>
                            <td>
                                <span class="badge <?= $pay_badge ?>">
                                    <?= htmlspecialchars($order['payment_status']) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($order['order_status']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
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
                $bar_width = min(100, round(($flavour['sold'] / $max_sold) * 100));
            ?>
            <div>
                <div style="display: flex; justify-content: space-between; font-size: 0.83rem; margin-bottom: 4px;">
                    <span><?= htmlspecialchars($flavour['flavour_name']) ?></span>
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