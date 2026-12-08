<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Month filter (YYYY-MM), defaults to current month
$selectedMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

// View mode: day | week | month | flavour
$viewMode = $_GET['view'] ?? 'day';
if (!in_array($viewMode, ['day', 'week', 'month', 'flavour'], true)) {
    $viewMode = 'day';
}

$monthDateObj = DateTime::createFromFormat('!Y-m', $selectedMonth);
$monthLabel = $monthDateObj->format('F Y');

$startDateObj = clone $monthDateObj;
$endDateObj = (clone $monthDateObj)->modify('last day of this month');
$todayObj = new DateTime('today');
if ($selectedMonth === date('Y-m') && $todayObj < $endDateObj) {
    $chartEndObj = clone $todayObj;
} else {
    $chartEndObj = clone $endDateObj;
}

$startTime = $startDateObj->format('Y-m-01 00:00:00');
$endTime = (clone $monthDateObj)->modify('first day of next month')->format('Y-m-d 00:00:00');

// Build last 12 months dropdown options (including selectedMonth if older)
$monthOptions = [];
$cursor = new DateTime('first day of this month');
for ($i = 0; $i < 12; $i++) {
    $key = $cursor->format('Y-m');
    $monthOptions[$key] = $cursor->format('F Y');
    $cursor->modify('-1 month');
}
if (!isset($monthOptions[$selectedMonth])) {
    $monthOptions[$selectedMonth] = $monthLabel;
}

// Verified, non-cancelled orders only (paid orders)
$salesCondition = "o.payment_status = 'Verified' AND o.order_status != 'Cancelled'";

// 1. Revenue & verified order count for selected month
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total_orders,
           COALESCE(SUM(o.total_amount), 0) AS revenue
    FROM `ORDER` o
    WHERE $salesCondition
      AND o.created_at >= ?
      AND o.created_at < ?
");
$stmt->bind_param("ss", $startTime, $endTime);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();

$total_orders = (int)$summary['total_orders'];
$total_revenue = (float)$summary['revenue'];

// 2. Total cookies sold for selected month
$stmt = $conn->prepare("
    SELECT COALESCE(SUM(oi.quantity), 0) AS total_sold
    FROM `ORDER_ITEM` oi
    JOIN `ORDER` o ON o.order_id = oi.order_id
    WHERE $salesCondition
      AND o.created_at >= ?
      AND o.created_at < ?
");
$stmt->bind_param("ss", $startTime, $endTime);
$stmt->execute();
$total_cookies = (int)$stmt->get_result()->fetch_assoc()['total_sold'];

$unit_cost = 4.20;
$estimated_cost = $total_cookies * $unit_cost;
$estimated_profit = $total_revenue - $estimated_cost;

// 3. Trend data (By day for selected month, OR By month for last 6 months)
$trend_labels = [];
$trend_values = [];

if ($viewMode === 'month') {
    $sixMonthsStartObj = (clone $monthDateObj)->modify('-5 months');
    $sixStartTime = $sixMonthsStartObj->format('Y-m-01 00:00:00');

    $stmt = $conn->prepare("
        SELECT DATE_FORMAT(o.created_at, '%Y-%m') AS ym,
               SUM(o.total_amount) AS revenue
        FROM `ORDER` o
        WHERE $salesCondition
          AND o.created_at >= ?
          AND o.created_at < ?
        GROUP BY DATE_FORMAT(o.created_at, '%Y-%m')
        ORDER BY ym ASC
    ");
    $stmt->bind_param("ss", $sixStartTime, $endTime);
    $stmt->execute();
    $res = $stmt->get_result();
    $monthMap = [];
    while ($row = $res->fetch_assoc()) {
        $monthMap[$row['ym']] = (float)$row['revenue'];
    }

    $iter = clone $sixMonthsStartObj;
    for ($i = 0; $i < 6; $i++) {
        $k = $iter->format('Y-m');
        $trend_labels[] = $iter->format('M Y');
        $trend_values[] = $monthMap[$k] ?? 0;
        $iter->modify('+1 month');
    }
} elseif ($viewMode === 'week') {
    $stmt = $conn->prepare("
        SELECT FLOOR((DAY(o.created_at) - 1) / 7) + 1 AS week_num,
               SUM(o.total_amount) AS revenue
        FROM `ORDER` o
        WHERE $salesCondition
          AND o.created_at >= ?
          AND o.created_at < ?
        GROUP BY week_num
        ORDER BY week_num ASC
    ");
    $stmt->bind_param("ss", $startTime, $endTime);
    $stmt->execute();
    $res = $stmt->get_result();
    $weekMap = [];
    while ($row = $res->fetch_assoc()) {
        $weekMap[(int)$row['week_num']] = (float)$row['revenue'];
    }

    $daysInMonth = (int)$endDateObj->format('t');
    $totalWeeks = (int)ceil($daysInMonth / 7);
    for ($w = 1; $w <= $totalWeeks; $w++) {
        $wStart = ($w - 1) * 7 + 1;
        $wEnd = min($daysInMonth, $w * 7);
        $trend_labels[] = 'Week ' . $w . ' (' . $wStart . '–' . $wEnd . ')';
        $trend_values[] = $weekMap[$w] ?? 0;
    }
} else {
    $stmt = $conn->prepare("
        SELECT DATE(o.created_at) AS sale_date,
               SUM(o.total_amount) AS revenue
        FROM `ORDER` o
        WHERE $salesCondition
          AND o.created_at >= ?
          AND o.created_at < ?
        GROUP BY DATE(o.created_at)
        ORDER BY sale_date ASC
    ");
    $stmt->bind_param("ss", $startTime, $endTime);
    $stmt->execute();
    $res = $stmt->get_result();
    $dailyMap = [];
    while ($row = $res->fetch_assoc()) {
        $dailyMap[$row['sale_date']] = (float)$row['revenue'];
    }

    $iter = clone $startDateObj;
    while ($iter <= $chartEndObj) {
        $k = $iter->format('Y-m-d');
        $trend_labels[] = $iter->format('d M');
        $trend_values[] = $dailyMap[$k] ?? 0;
        $iter->modify('+1 day');
    }
}

// 4. Sales by cookie flavour (with image_path for cookie icons)
$stmt = $conn->prepare("
    SELECT c.cookie_id,
           c.flavour_name,
           c.image_path,
           SUM(oi.quantity) AS sold,
           SUM(oi.quantity * oi.unit_price) AS revenue
    FROM `ORDER_ITEM` oi
    JOIN `ORDER` o ON o.order_id = oi.order_id
    JOIN `COOKIE` c ON c.cookie_id = oi.cookie_id
    WHERE $salesCondition
      AND o.created_at >= ?
      AND o.created_at < ?
    GROUP BY c.cookie_id, c.flavour_name, c.image_path
    ORDER BY sold DESC, c.flavour_name ASC
");
$stmt->bind_param("ss", $startTime, $endTime);
$stmt->execute();
$flavour_sales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$max_flavour_sold = 1;
$table_total_cookies = 0;
$table_total_revenue = 0.0;
$table_total_profit = 0.0;

foreach ($flavour_sales as &$f) {
    $f['sold'] = (int)$f['sold'];
    $f['revenue'] = (float)$f['revenue'];
    $f['est_profit'] = $f['revenue'] - ($f['sold'] * $unit_cost);
    if ($f['sold'] > $max_flavour_sold) {
        $max_flavour_sold = $f['sold'];
    }
    $table_total_cookies += $f['sold'];
    $table_total_revenue += $f['revenue'];
    $table_total_profit += $f['est_profit'];
}
unset($f);

// 5. Handle Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'BMC_Sales_Report_' . $selectedMonth . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, ['Byte Me Cookies - Sales Report', $monthLabel]);
    fputcsv($out, ['Paid orders only', 'Generated ' . date('d M Y H:i')]);
    fputcsv($out, []);
    fputcsv($out, ['Metric', 'Value']);
    fputcsv($out, ['Cookies Sold', $total_cookies]);
    fputcsv($out, ['Revenue (RM)', number_format($total_revenue, 2, '.', '')]);
    fputcsv($out, ['Cost @ RM4.20 each (RM)', number_format($estimated_cost, 2, '.', '')]);
    fputcsv($out, ['Estimated Profit (RM)', number_format($estimated_profit, 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['Flavour', 'Cookies', 'Revenue (RM)', 'Est. Profit (RM)']);
    foreach ($flavour_sales as $row) {
        fputcsv($out, [
            $row['flavour_name'],
            $row['sold'],
            number_format($row['revenue'], 2, '.', ''),
            number_format($row['est_profit'], 2, '.', '')
        ]);
    }
    fputcsv($out, [
        'Total',
        $table_total_cookies,
        number_format($table_total_revenue, 2, '.', ''),
        number_format($table_total_profit, 2, '.', '')
    ]);
    fclose($out);
    exit;
}

// 6. Monthly target metrics for the selected month
$target = 500;
$breakeven = 420;
$monthly_sold = $total_cookies;
$progress_pct = min(100, round(($monthly_sold / $target) * 100, 1));
$need_breakeven = max(0, $breakeven - $monthly_sold);
$need_target = max(0, $target - $monthly_sold);

$page_title = "Sales Report";
$page_subtitle = "Paid orders only · " . $monthLabel;
$csvUrl = 'sales_report.php?month=' . urlencode($selectedMonth) . '&view=' . urlencode($viewMode) . '&export=csv';
$topbar_action_html =
    '<button type="button" class="btn-topbar-outline" onclick="window.print()">Print</button>' .
    '<a href="' . esc($csvUrl) . '" class="btn-topbar-primary">Export CSV</a>';

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- Filter Bar: Month Selector + By day / By month / By flavour -->
<form method="GET" class="report-filter-bar" id="reportFilterForm">
    <input type="hidden" name="view" value="<?= esc($viewMode) ?>">

    <div class="report-month-pill">
        <svg class="report-month-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        <select name="month"
                class="report-month-select"
                aria-label="Select month"
                onchange="document.getElementById('reportFilterForm').submit()">
            <?php foreach ($monthOptions as $val => $label): ?>
                <option value="<?= esc($val) ?>" <?= $val === $selectedMonth ? 'selected' : '' ?>>
                    <?= esc($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <svg class="report-month-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="6 9 12 15 18 9"/>
        </svg>
    </div>

    <div class="report-view-tabs" role="tablist" aria-label="Report view">
        <a href="sales_report.php?month=<?= urlencode($selectedMonth) ?>&view=day"
           class="report-view-tab <?= $viewMode === 'day' ? 'is-active' : '' ?>">By day</a>
        <a href="sales_report.php?month=<?= urlencode($selectedMonth) ?>&view=week"
           class="report-view-tab <?= $viewMode === 'week' ? 'is-active' : '' ?>">By week</a>
        <a href="sales_report.php?month=<?= urlencode($selectedMonth) ?>&view=month"
           class="report-view-tab <?= $viewMode === 'month' ? 'is-active' : '' ?>">By month</a>
        <a href="sales_report.php?month=<?= urlencode($selectedMonth) ?>&view=flavour"
           class="report-view-tab <?= $viewMode === 'flavour' ? 'is-active' : '' ?>">By flavour</a>
    </div>
</form>

<!-- 4 Figma KPI Cards -->
<section class="report-kpi-grid">
    <div class="report-kpi-card amber">
        <span class="report-kpi-label">Cookies sold</span>
        <span class="report-kpi-value"><?= number_format($total_cookies) ?></span>
    </div>
    <div class="report-kpi-card green">
        <span class="report-kpi-label">Revenue</span>
        <span class="report-kpi-value">RM<?= number_format($total_revenue, 2) ?></span>
    </div>
    <div class="report-kpi-card pink">
        <span class="report-kpi-label">Cost (RM4.20 each)</span>
        <span class="report-kpi-value">RM<?= number_format($estimated_cost, 2) ?></span>
    </div>
    <div class="report-kpi-card teal">
        <span class="report-kpi-label">Estimated profit</span>
        <span class="report-kpi-value">RM<?= number_format($estimated_profit, 2) ?></span>
    </div>
</section>

<!-- Main Chart: Full-width Daily/Monthly Sales Trend (or Sales by Flavour bars on "By flavour" tab) -->
<section class="admin-card" style="margin-bottom:22px;">
    <?php if ($viewMode !== 'flavour'): ?>
        <div class="admin-card-header">
            <h2 class="admin-card-title">
                <?php
                    if ($viewMode === 'month') {
                        echo 'Monthly Sales Trend (Last 6 Months)';
                    } elseif ($viewMode === 'week') {
                        echo 'Weekly Sales Trend — ' . esc($monthLabel);
                    } else {
                        echo 'Daily Sales Trend';
                    }
                ?>
            </h2>
        </div>
        <div class="report-chart-box">
            <canvas id="dailySalesChart"></canvas>
        </div>
    <?php else: ?>
        <div class="admin-card-header">
            <h2 class="admin-card-title">Sales by Flavour</h2>
        </div>

        <?php if (empty($flavour_sales)): ?>
            <p class="report-empty-note">No paid orders recorded for <?= esc($monthLabel) ?> yet.</p>
        <?php else: ?>
            <div class="flavour-bars-list">
                <?php foreach ($flavour_sales as $f): ?>
                    <?php
                        $barPct = max(4, round(($f['sold'] / $max_flavour_sold) * 100));
                        $thumb = $f['image_path'] ?: 'assets/images/three-cookies.png';
                    ?>
                    <div class="flavour-bar-item">
                        <img class="flavour-bar-thumb"
                             src="/byte-me-cookies/<?= esc($thumb) ?>"
                             alt="<?= esc($f['flavour_name']) ?>">
                        <div class="flavour-bar-content">
                            <div class="flavour-bar-head">
                                <span class="flavour-bar-name"><?= esc($f['flavour_name']) ?></span>
                                <span class="flavour-bar-qty"><?= $f['sold'] ?> sold</span>
                            </div>
                            <div class="flavour-bar-track">
                                <div class="flavour-bar-fill" style="width: <?= $barPct ?>%;"></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<!-- Bottom Split: By Flavour Table + Dark Burgundy Monthly Target Card -->
<section class="report-bottom-split">
    <div>
        <h2 class="report-section-heading">By flavour</h2>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Flavour</th>
                        <th>Cookies</th>
                        <th>Revenue</th>
                        <th>Est. Profit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($flavour_sales)): ?>
                        <tr>
                            <td colspan="4" class="report-empty-note">
                                No verified sales for <?= esc($monthLabel) ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($flavour_sales as $f): ?>
                            <?php $thumb = $f['image_path'] ?: 'assets/images/three-cookies.png'; ?>
                            <tr>
                                <td>
                                    <div class="report-flavour-cell">
                                        <img class="report-flavour-icon"
                                             src="/byte-me-cookies/<?= esc($thumb) ?>"
                                             alt="<?= esc($f['flavour_name']) ?>">
                                        <span><?= esc($f['flavour_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= $f['sold'] ?></td>
                                <td>RM<?= number_format($f['revenue'], 2) ?></td>
                                <td>RM<?= number_format($f['est_profit'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="report-total-row">
                            <td>Total</td>
                            <td><?= $table_total_cookies ?></td>
                            <td>RM<?= number_format($table_total_revenue, 2) ?></td>
                            <td>RM<?= number_format($table_total_profit, 2) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Dark Burgundy Monthly Target Card -->
    <aside class="target-burgundy-card">
        <h2 class="target-burgundy-title">Monthly target</h2>
        <div class="target-burgundy-ratio"><?= number_format($monthly_sold) ?> / <?= $target ?></div>

        <div class="target-burgundy-track">
            <div class="target-burgundy-fill" style="width: <?= $progress_pct ?>%;"></div>
            <div class="target-burgundy-marker" style="left: 84%;" title="Break-even: 420 cookies"></div>
        </div>
        <div class="target-burgundy-breakeven">
            <span style="left: 84%;">420 break-even</span>
        </div>

        <p class="target-burgundy-note">
            <?php if ($need_breakeven > 0): ?>
                Need <strong><?= $need_breakeven ?></strong> more cookies to break even and <?= $need_target ?> more to hit the goal. Revenue counts <strong>paid orders only</strong>.
            <?php elseif ($need_target > 0): ?>
                Break-even reached! Need <strong><?= $need_target ?></strong> more cookies to hit the goal. Revenue counts <strong>paid orders only</strong>.
            <?php else: ?>
                Monthly target of <strong><?= $target ?></strong> cookies achieved! Revenue counts <strong>paid orders only</strong>.
            <?php endif; ?>
        </p>
    </aside>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>
<script>
const trendLabels = <?= json_encode($trend_labels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const trendValues = <?= json_encode($trend_values) ?>;

const trendCanvas = document.getElementById('dailySalesChart');
if (trendCanvas && typeof Chart !== 'undefined') {
    Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif';
    Chart.defaults.color = '#7A6258';

    new Chart(trendCanvas, {
        type: 'line',
        data: {
            labels: trendLabels,
            datasets: [{
                label: 'Revenue (RM)',
                data: trendValues,
                borderColor: '#692536',
                backgroundColor: 'rgba(105, 37, 54, 0.12)',
                fill: true,
                tension: 0.35,
                pointRadius: 3.5,
                pointBackgroundColor: '#692536',
                borderWidth: 2.5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: ctx => 'Revenue: RM' + Number(ctx.raw).toFixed(2)
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(223, 206, 184, 0.5)' },
                    ticks: { callback: value => 'RM' + value }
                },
                x: {
                    grid: { display: false },
                    ticks: { maxTicksLimit: 12 }
                }
            }
        }
    });
}
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
