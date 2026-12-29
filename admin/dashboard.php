<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$page_title = "Dashboard";
$page_subtitle = date('l, j M Y') . ' · ' . date('F') . ' sales so far';
// Handle Admin "Update Date" for Next Baking Session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_session') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        header('Location: dashboard.php?session_error=1');
        exit;
    }
    $newDt = trim($_POST['session_datetime'] ?? '');
    if ($newDt !== '' && strtotime($newDt) !== false) {
        file_put_contents(
            __DIR__ . '/../config/baking_session.json',
            json_encode(['datetime' => date('Y-m-d H:i:s', strtotime($newDt))], JSON_PRETTY_PRINT)
        );
        header('Location: dashboard.php?session_updated=1');
        exit;
    }
}

$next_session_dt = next_baking_session();
$next_session_label = format_session($next_session_dt);
$next_session_input = $next_session_dt->format('Y-m-d\TH:i');

// 1. Orders Today (non-cancelled)
$todayStart = date('Y-m-d 00:00:00');
$tomorrowStart = date('Y-m-d 00:00:00', strtotime('+1 day'));

$stmt = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM `ORDER`
    WHERE order_status != 'Cancelled'
      AND created_at >= ?
      AND created_at < ?
");
$stmt->bind_param("ss", $todayStart, $tomorrowStart);
$stmt->execute();
$orders_today = (int)$stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

// 2. Current Month Verified Cookies Sold & Revenue
$monthStart = date('Y-m-01 00:00:00');
$monthEnd = date('Y-m-01 00:00:00', strtotime('first day of next month'));

$stmt = $conn->prepare("
    SELECT COALESCE(SUM(oi.quantity), 0) AS cookies_sold
    FROM `ORDER_ITEM` oi
    JOIN `ORDER` o ON o.order_id = oi.order_id
    WHERE o.payment_status = 'Verified'
      AND o.order_status != 'Cancelled'
      AND o.created_at >= ?
      AND o.created_at < ?
");
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$cookies_sold_month = (int)$stmt->get_result()->fetch_assoc()['cookies_sold'];
$stmt->close();

$stmt = $conn->prepare("
    SELECT COALESCE(SUM(o.total_amount), 0) AS revenue
    FROM `ORDER` o
    WHERE o.payment_status = 'Verified'
      AND o.order_status != 'Cancelled'
      AND o.created_at >= ?
      AND o.created_at < ?
");
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$monthly_revenue = (float)$stmt->get_result()->fetch_assoc()['revenue'];
$stmt->close();

$estimated_profit = $monthly_revenue * 0.50;

$target_cookies = 500;
$breakeven_cookies = 420;
$progress_percent = min(100, (int)round(($cookies_sold_month / $target_cookies) * 100));
$breakeven_percent = (int)round(($breakeven_cookies / $target_cookies) * 100);

// 3. Recent 5 Orders
$stmt = $conn->prepare("
    SELECT o.order_id,
           o.total_amount,
           o.payment_status,
           o.order_status,
           o.created_at,
           u.username,
           COALESCE(
               GROUP_CONCAT(CONCAT(c.flavour_name, ' × ', oi.quantity) ORDER BY oi.item_id SEPARATOR ', '),
               '—'
           ) AS items_summary
    FROM `ORDER` o
    JOIN `USER` u ON u.user_id = o.user_id
    LEFT JOIN `ORDER_ITEM` oi ON oi.order_id = o.order_id
    LEFT JOIN `COOKIE` c ON c.cookie_id = oi.cookie_id
    GROUP BY o.order_id, o.total_amount, o.payment_status, o.order_status, o.created_at, u.username
    ORDER BY o.created_at DESC, o.order_id DESC
    LIMIT 5
");
$stmt->execute();
$recent_orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// 4. Sales by Flavour (Verified, non-cancelled orders)
$stmt = $conn->prepare("
    SELECT c.flavour_name,
           c.image_path,
           COALESCE(SUM(CASE WHEN o.payment_status = 'Verified' AND o.order_status != 'Cancelled' THEN oi.quantity ELSE 0 END), 0) AS sold
    FROM `COOKIE` c
    LEFT JOIN `ORDER_ITEM` oi ON oi.cookie_id = c.cookie_id
    LEFT JOIN `ORDER` o ON o.order_id = oi.order_id
    GROUP BY c.cookie_id, c.flavour_name, c.image_path
    ORDER BY sold DESC, c.flavour_name ASC
    LIMIT 6
");
$stmt->execute();
$flavour_sales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$max_flavour_sold = 1;
foreach ($flavour_sales as $f) {
    if ((int)$f['sold'] > $max_flavour_sold) {
        $max_flavour_sold = (int)$f['sold'];
    }
}

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- Mobile Tab Bar (visible < 900px) -->
<div class="dash-quick-nav" role="tablist" aria-label="Dashboard sections">
    <button type="button" role="tab" class="dash-quick-pill is-active" data-dash-tab="kpis" aria-selected="true">Overview</button>
    <button type="button" role="tab" class="dash-quick-pill" data-dash-tab="target" aria-selected="false">Target</button>
    <button type="button" role="tab" class="dash-quick-pill" data-dash-tab="session" aria-selected="false">Session</button>
    <button type="button" role="tab" class="dash-quick-pill" data-dash-tab="orders" aria-selected="false">Orders</button>
    <button type="button" role="tab" class="dash-quick-pill" data-dash-tab="flavours" aria-selected="false">Flavours</button>
</div>

<!-- 4 KPI Cards (FR-23, UI-13) -->
<section class="kpi-grid is-mobile-active" id="dash-kpis" data-dash-panel="kpis">
    <div class="kpi-card pink">
        <span class="kpi-icon-circle" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>
            </svg>
        </span>
        <div class="kpi-label">Orders today</div>
        <div class="kpi-value"><?= $orders_today ?></div>
        <div class="kpi-note">Active pre-orders</div>
    </div>

    <div class="kpi-card amber">
        <span class="kpi-icon-circle" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><circle cx="8.5" cy="8.5" r="1"/><circle cx="16" cy="15.5" r="1"/><circle cx="12" cy="12" r="1"/>
            </svg>
        </span>
        <div class="kpi-label">Cookies sold (<?= date('M') ?>)</div>
        <div class="kpi-value"><?= $cookies_sold_month ?></div>
        <div class="kpi-note">of <?= $target_cookies ?> target</div>
    </div>

    <div class="kpi-card green">
        <span class="kpi-icon-circle" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/>
            </svg>
        </span>
        <div class="kpi-label">Revenue (paid)</div>
        <div class="kpi-value">RM<?= number_format($monthly_revenue, 2) ?></div>
        <div class="kpi-note">Target: RM2,500.00</div>
    </div>

    <div class="kpi-card teal">
        <span class="kpi-icon-circle" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>
            </svg>
        </span>
        <div class="kpi-label">Estimated profit</div>
        <div class="kpi-value">RM<?= number_format($estimated_profit, 2) ?></div>
        <div class="kpi-note">Est. 50% after ingredients</div>
    </div>
</section>

<!-- Middle 2:1 Row: Monthly Target + Next Baking Session -->
<section class="dashboard-mid-split">
    <div class="admin-card" id="dash-target" data-dash-panel="target">
        <div class="admin-card-header">
            <h2 class="admin-card-title">Monthly target — <?= date('F Y') ?></h2>
            <strong style="color: var(--brown); font-size: 0.9rem;"><?= $cookies_sold_month ?> / <?= $target_cookies ?> cookies · <?= $progress_percent ?>%</strong>
        </div>
        <div class="progress-track">
            <div class="progress-fill" style="width: <?= $progress_percent ?>%;"></div>
            <div class="breakeven-marker" style="left: <?= $breakeven_percent ?>%;" title="Break-even: 420 cookies"></div>
        </div>
            <div class="progress-axis">
            <span>0</span>
            <span class="breakeven-label" style="left: <?= $breakeven_percent ?>%;">Break-even <?= $breakeven_cookies ?></span>
            <span><?= $target_cookies ?></span>
        </div>
        <p style="font-size: 0.83rem; color: var(--muted); margin: 0;">
            <?= max(0, $breakeven_cookies - $cookies_sold_month) ?> more cookies to break even · <?= max(0, $target_cookies - $cookies_sold_month) ?> more to reach the <?= $target_cookies ?>-cookie goal. Only verified orders are counted.
        </p>
    </div>

    <div class="session-card" id="dash-session" data-dash-panel="session">
        <div class="session-card-head">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            <h2 class="session-card-title">Next baking session</h2>
        </div>
        <form method="POST" action="dashboard.php" style="width:100%; display:flex; flex-direction:column; gap:10px; align-items:flex-start;">
            <input type="hidden" name="action" value="update_session">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="datetime-local" name="session_datetime" value="<?= htmlspecialchars($next_session_input) ?>" class="session-date-pill" required>
            <p class="session-card-note">Shown to customers as the expected pick-up / delivery date.</p>
            <button type="submit" class="btn-sage" style="border:none; cursor:pointer;">Update Date</button>
            <?php if (!empty($_GET['session_updated'])): ?>
                <span style="font-size:0.78rem; color:#2F5D3A; font-weight:700;">&#10003; Baking session updated!</span>
            <?php elseif (!empty($_GET['session_error'])): ?>
                <span style="font-size:0.78rem; color:#9E2A2B; font-weight:700;">Session expired. Please refresh and try again.</span>
            <?php endif; ?>
        </form>
    </div>
</section>

<!-- Bottom Split: Recent Orders + Sales by Flavour -->
<section class="dashboard-split">
    <div class="admin-card" id="dash-orders" data-dash-panel="orders">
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
                    <?php if (empty($recent_orders)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--muted); padding: 20px;">
                            No orders placed yet.
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($recent_orders as $order): ?>
                    <?php
                        $orderNo = 'BMC-' . str_pad((string)$order['order_id'], 5, '0', STR_PAD_LEFT);
                        $payClass = $order['payment_status'] === 'Verified' ? 'badge-paid' : 'badge-unpaid';
                    ?>
                    <tr>
                        <td><strong><a href="/byte-me-cookies/admin/orders.php?order_id=<?= (int)$order['order_id'] ?>" style="color: inherit; text-decoration: none;"><?= htmlspecialchars($orderNo) ?></a></strong></td>
                        <td><?= htmlspecialchars($order['username']) ?></td>
                        <td><?= htmlspecialchars($order['items_summary']) ?></td>
                        <td>RM<?= number_format((float)$order['total_amount'], 2) ?></td>
                        <td>
                            <span class="badge <?= $payClass ?>">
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

    <div class="admin-card" id="dash-flavours" data-dash-panel="flavours">
        <div class="admin-card-header">
            <h2 class="admin-card-title">Sales by Flavour</h2>
        </div>
        <div style="display: flex; flex-direction: column; gap: 12px;">
                        <?php foreach ($flavour_sales as $flavour):
                $sold = (int)$flavour['sold'];
                $bar_width = $sold > 0 ? min(100, max(5, (int)round(($sold / $max_flavour_sold) * 100))) : 0;
                $thumb = '/byte-me-cookies/' . ltrim((string)$flavour['image_path'], '/');
            ?>
            <div class="flavour-row">
                <img src="<?= htmlspecialchars($thumb) ?>" alt="<?= htmlspecialchars($flavour['flavour_name']) ?>" class="flavour-thumb">
                <div class="flavour-body">
                    <div style="display: flex; justify-content: space-between; font-size: 0.83rem; margin-bottom: 4px;">
                        <span><?= htmlspecialchars($flavour['flavour_name']) ?></span>
                        <strong style="color: var(--brown);"><?= $sold ?></strong>
                    </div>
                    <div style="height: 8px; background: var(--cream); border-radius: 999px; overflow: hidden;">
                        <div style="width: <?= $bar_width ?>%; height: 100%; background: #E27D67;"></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
