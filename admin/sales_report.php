
<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$page_title = "Sales Report";
$page_subtitle = "Monitor sales performance and generate reports";

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function validDate($value) {
    if (!is_string($value)) return false;

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value;
}

// Default report: current month
$start = $_GET['start'] ?? date('Y-m-01');
$end = $_GET['end'] ?? date('Y-m-d');

if (
    !validDate($start) ||
    !validDate($end) ||
    $start > $end ||
    (new DateTime($start))->diff(new DateTime($end))->days > 366
) {
    $start = date('Y-m-01');
    $end = date('Y-m-d');
    $filter_error = "Invalid date range. Default dates applied.";
}

$startTime = $start . ' 00:00:00';
$endTime = (new DateTime($end))
    ->modify('+1 day')->format('Y-m-d 00:00:00');

// Only verified, non-cancelled orders
$salesCondition = "
    o.payment_status = 'Verified'
    AND o.order_status != 'Cancelled'
";

// Total revenue and verified orders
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

$average_order = $total_orders > 0
    ? $total_revenue / $total_orders
    : 0;

// Total cookies sold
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

$total_cookies = (int)$stmt->get_result()
    ->fetch_assoc()['total_sold'];

// Daily revenue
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

$daily_result = $stmt->get_result();
$daily_map = [];

while ($row = $daily_result->fetch_assoc()) {
    $daily_map[$row['sale_date']] = (float)$row['revenue'];
}

// Include dates without sales
$daily_labels = [];
$daily_values = [];

$current = new DateTime($start);
$last = new DateTime($end);

while ($current <= $last) {
    $key = $current->format('Y-m-d');

    $daily_labels[] = $current->format('d M');
    $daily_values[] = $daily_map[$key] ?? 0;

    $current->modify('+1 day');
}

// Sales by cookie flavour
$stmt = $conn->prepare("
    SELECT c.flavour_name,
           SUM(oi.quantity) AS sold,
           SUM(oi.quantity * oi.unit_price) AS revenue
    FROM `ORDER_ITEM` oi
    JOIN `ORDER` o ON o.order_id = oi.order_id
    JOIN `COOKIE` c ON c.cookie_id = oi.cookie_id
    WHERE $salesCondition
      AND o.created_at >= ?
      AND o.created_at < ?
    GROUP BY c.cookie_id, c.flavour_name
    ORDER BY sold DESC, c.flavour_name ASC
");

$stmt->bind_param("ss", $startTime, $endTime);
$stmt->execute();

$flavour_sales = $stmt->get_result()
    ->fetch_all(MYSQLI_ASSOC);

$flavour_labels = [];
$flavour_values = [];

foreach ($flavour_sales as $flavour) {
    $flavour_labels[] = $flavour['flavour_name'];
    $flavour_values[] = (int)$flavour['sold'];
}

// Current monthly target
$monthStart = date('Y-m-01 00:00:00');
$monthEnd = date('Y-m-01 00:00:00', strtotime('first day of next month'));

$stmt = $conn->prepare("
    SELECT COALESCE(SUM(oi.quantity), 0) AS total
    FROM `ORDER_ITEM` oi
    JOIN `ORDER` o ON o.order_id = oi.order_id
    WHERE $salesCondition
      AND o.created_at >= ?
      AND o.created_at < ?
");

$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();

$monthly_sold = (int)$stmt->get_result()
    ->fetch_assoc()['total'];

$target = 500;
$breakeven = 420;

$progress = round(($monthly_sold / $target) * 100);

$chart_progress = min(100, $progress);

include __DIR__ . '/../includes/admin_head.php';
?>

<style>
.report-toolbar {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
}

.report-filters {
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 12px;
}

.report-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.report-field label {
    font-size: .82rem;
    font-weight: 700;
}

.report-input {
    padding: 10px 12px;
    border: 1px solid #d9cfbd;
    border-radius: 9px;
    background: white;
    font: inherit;
}

.report-btn {
    padding: 10px 16px;
    border: none;
    border-radius: 9px;
    background: #692536;
    color: white;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
}

.report-btn:hover {
    opacity: .85;
}

.report-btn-teal {
    background: var(--teal, #347e76);
}

.report-btn-light {
    background: #eee5d6;
    color: #692536;
}

.report-charts {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 18px;
}

.report-charts > * {
    min-width: 0;
}

.chart-container {
    position: relative;
    width: 100%;
    height: 320px;
}

.report-note {
    color: var(--muted, #75665c);
    font-size: .8rem;
    margin-top: 10px;
}

.report-alert {
    background: #f4e2a8;
    color: #79571b;
    padding: 14px;
    border-radius: 9px;
    margin-bottom: 16px;
}

@media (max-width: 900px) {
    .report-charts {
        grid-template-columns: 1fr;
    }
}

@media print {
    .admin-sidebar,
    .admin-topbar-right,
    .report-toolbar {
        display: none !important;
    }

    .admin-main {
        margin: 0 !important;
        padding: 0 !important;
    }

    .admin-layout {
        display: block !important;
    }

    .admin-card,
    .kpi-card {
        break-inside: avoid;
    }
}
</style>

<?php if (!empty($filter_error)): ?>
    <div class="report-alert">
        <?= esc($filter_error) ?>
    </div>
<?php endif; ?>

<!-- Date filter and PDF button -->

<section class="admin-card">

    <div class="report-toolbar">

        <form method="GET" class="report-filters">

            <div class="report-field">
                <label for="start">From Date</label>
                <input type="date"
                       class="report-input"
                       id="start"
                       name="start"
                       required
                       value="<?= esc($start) ?>">
            </div>

            <div class="report-field">
                <label for="end">To Date</label>
                <input type="date"
                       class="report-input"
                       id="end"
                       name="end"
                       required
                       value="<?= esc($end) ?>">
            </div>

            <button class="report-btn report-btn-teal"
                    type="submit">
                Filter
            </button>

            <a class="report-btn report-btn-light"
               href="sales_report.php">
                Reset
            </a>

        </form>

        <button class="report-btn"
                onclick="exportPDF()">
            ↓ Export PDF
        </button>

    </div>

</section>

<!-- KPI Cards -->

<section class="kpi-grid">

    <div class="kpi-card pink">
        <div class="kpi-label">Total Revenue</div>
        <div class="kpi-value">
            RM<?= number_format($total_revenue, 2) ?>
        </div>
        <div class="kpi-note">Includes delivery fees</div>
    </div>

    <div class="kpi-card green">
        <div class="kpi-label">Verified Orders</div>
        <div class="kpi-value"><?= $total_orders ?></div>
        <div class="kpi-note">Non-cancelled orders</div>
    </div>

    <div class="kpi-card amber">
        <div class="kpi-label">Cookies Sold</div>
        <div class="kpi-value"><?= $total_cookies ?></div>
        <div class="kpi-note">Total quantity sold</div>
    </div>

    <div class="kpi-card teal">
        <div class="kpi-label">Average Order Value</div>
        <div class="kpi-value">
            RM<?= number_format($average_order, 2) ?>
        </div>
        <div class="kpi-note">Revenue per verified order</div>
    </div>

</section>

<!-- Monthly target -->

<section class="admin-card">

    <div class="admin-card-header">

        <h2 class="admin-card-title">
            Monthly Target — <?= date('F Y') ?>
        </h2>

        <strong>
            <?= $monthly_sold ?> / <?= $target ?>
            cookies (<?= $progress ?>%)
        </strong>

    </div>

    <div class="progress-track">

        <div class="progress-fill"
             style="width: <?= $chart_progress ?>%;">
        </div>

        <div class="breakeven-marker"
             style="left:84%;"
             title="Break-even: 420 cookies">
        </div>

    </div>

    <div style="display:flex;
                justify-content:space-between;
                flex-wrap:wrap;
                gap:10px;">

        <span class="breakeven-label">
            ▲ Break-even point: <?= $breakeven ?> cookies
        </span>

        <span class="report-note">
            <?= max(0, $target - $monthly_sold) ?>
            cookies remaining to reach target
        </span>

    </div>

    <p class="report-note">
        Current calendar month, independent of report date filter.
    </p>

</section>

<!-- Empty sales notification -->

<?php if ($total_orders === 0): ?>

    <div class="report-alert">
        No verified sales found for this date range.
        Sales will appear after customer payments are verified.
    </div>

<?php endif; ?>

<!-- Charts -->

<section class="report-charts">

    <div class="admin-card">

        <div class="admin-card-header">
            <h2 class="admin-card-title">Daily Sales Trend</h2>
        </div>

        <div class="chart-container">
            <canvas id="dailySalesChart"></canvas>
        </div>

        <p class="report-note">
            Total verified order revenue by date.
        </p>

    </div>

    <div class="admin-card">

        <div class="admin-card-header">
            <h2 class="admin-card-title">Sales by Flavour</h2>
        </div>

        <div class="chart-container">
            <canvas id="flavourChart"></canvas>
        </div>

        <p class="report-note">
            Cookie quantities sold by flavour.
        </p>

    </div>

</section>

<!-- Product sales table -->

<section class="admin-card">

    <div class="admin-card-header">
        <h2 class="admin-card-title">
            Cookie Sales Breakdown
        </h2>
    </div>

    <div class="admin-table-wrap">

        <table class="admin-table">

            <thead>
                <tr>
                    <th>Rank</th>
                    <th>Cookie Flavour</th>
                    <th>Quantity Sold</th>
                    <th>Product Revenue</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($flavour_sales as $i => $flavour): ?>

                <tr>

                    <td><?= $i + 1 ?></td>

                    <td>
                        <strong>
                            <?= esc($flavour['flavour_name']) ?>
                        </strong>
                    </td>

                    <td><?= (int)$flavour['sold'] ?></td>

                    <td>
                        RM<?= number_format($flavour['revenue'], 2) ?>
                    </td>

                </tr>

                <?php endforeach; ?>

                <?php if (!$flavour_sales): ?>

                <tr>
                    <td colspan="4" style="text-align:center;">
                        No sales records available.
                    </td>
                </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <p class="report-note">
        Product revenue excludes delivery fees.
        Total revenue above includes delivery fees.
    </p>

</section>

<!-- Chart.js and jsPDF libraries -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/jspdf@4.2.1/dist/jspdf.umd.min.js"></script>

<script>
const dailyLabels = <?= json_encode(
    $daily_labels,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>;

const dailyValues = <?= json_encode($daily_values) ?>;

const flavourLabels = <?= json_encode(
    $flavour_labels,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>;

const flavourValues = <?= json_encode($flavour_values) ?>;

const salesRows = <?= json_encode(
    $flavour_sales,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>;

let dailyChart;
let flavourChart;

if (typeof Chart !== 'undefined') {

    Chart.defaults.font.family = 'Arial, sans-serif';
    Chart.defaults.color = '#75665c';

    // Line chart
    dailyChart = new Chart(
        document.getElementById('dailySalesChart'),
        {
            type: 'line',

            data: {
                labels: dailyLabels,

                datasets: [{
                    label: 'Revenue (RM)',
                    data: dailyValues,
                    borderColor: '#692536',
                    backgroundColor: 'rgba(105,37,54,0.10)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointBackgroundColor: '#692536',
                    borderWidth: 3
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        callbacks: {
                            label: context =>
                                'Revenue: RM' +
                                Number(context.raw).toFixed(2)
                        }
                    }
                },

                scales: {
                    y: {
                        beginAtZero: true,

                        ticks: {
                            callback: value => 'RM' + value
                        }
                    },

                    x: {
                        grid: {
                            display: false
                        },

                        ticks: {
                            maxTicksLimit: 12
                        }
                    }
                }
            }
        }
    );

    // Horizontal bar chart
    flavourChart = new Chart(
        document.getElementById('flavourChart'),
        {
            type: 'bar',

            data: {
                labels: flavourLabels,

                datasets: [{
                    label: 'Cookies Sold',
                    data: flavourValues,
                    backgroundColor: '#347E76',
                    borderRadius: 6
                }]
            },

            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: false,

                plugins: {
                    legend: {
                        display: false
                    }
                },

                scales: {
                    x: {
                        beginAtZero: true,

                        ticks: {
                            precision: 0
                        }
                    },

                    y: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        }
    );

} else {

    document.querySelectorAll('.chart-container')
        .forEach(container => {
            container.innerHTML =
                '<p>Chart.js could not load. Check your internet connection.</p>';
        });
}

// PDF export
function exportPDF() {

    if (!window.jspdf) {
        alert('PDF library could not load. You can use Print to PDF instead.');
        window.print();
        return;
    }

    const { jsPDF } = window.jspdf;

    const doc = new jsPDF('p', 'mm', 'a4');

    const width = 210;
    const margin = 15;

    const burgundy = [105, 37, 54];
    const teal = [52, 126, 118];

    // Report heading
    doc.setFillColor(...burgundy);
    doc.rect(0, 0, width, 32, 'F');

    doc.setTextColor(255, 255, 255);
    doc.setFontSize(20);
    doc.setFont('helvetica', 'bold');

    doc.text('BYTE ME COOKIES', margin, 14);

    doc.setFontSize(11);
    doc.setFont('helvetica', 'normal');

    doc.text('Sales Performance Report', margin, 23);

    doc.setTextColor(60, 45, 35);
    doc.setFontSize(10);

    doc.text(
        'Report period: <?= esc($start) ?> to <?= esc($end) ?>',
        margin, 43
    );

    doc.text(
        'Generated: <?= date('d M Y') ?>',
        margin, 49
    );

    // Sales summary
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(13);
    doc.setTextColor(...burgundy);

    doc.text('Sales Summary', margin, 60);

    const metrics = [
        ['Total Revenue', 'RM<?= number_format($total_revenue, 2) ?>'],
        ['Verified Orders', '<?= $total_orders ?>'],
        ['Cookies Sold', '<?= $total_cookies ?>'],
        ['Average Order Value', 'RM<?= number_format($average_order, 2) ?>']
    ];

    metrics.forEach((metric, i) => {

        const x = margin + (i % 2) * 92;
        const y = 65 + Math.floor(i / 2) * 24;

        doc.setFillColor(248, 241, 228);
        doc.roundedRect(x, y, 88, 20, 3, 3, 'F');

        doc.setTextColor(117, 102, 92);
        doc.setFontSize(9);
        doc.text(metric[0], x + 5, y + 7);

        doc.setTextColor(...burgundy);
        doc.setFontSize(14);
        doc.text(metric[1], x + 5, y + 15);
    });

    doc.setFontSize(11);
    doc.setTextColor(...teal);

    doc.text(
        'Current monthly target: <?= $monthly_sold ?> / 500 cookies (<?= $progress ?>%)',
        margin, 118
    );

    // Chart 1
    let y = 130;

    if (dailyChart) {

        doc.setTextColor(...burgundy);
        doc.setFontSize(13);
        doc.text('Daily Sales Trend', margin, y);

        doc.addImage(
            dailyChart.toBase64Image(),
            'PNG',
            margin,
            y + 5,
            180,
            65
        );

        y += 82;
    }

    // Chart 2 on separate page
    doc.addPage();

    doc.setFontSize(15);
    doc.setTextColor(...burgundy);
    doc.text('Sales by Cookie Flavour', margin, 20);

    y = 27;

    if (flavourChart) {

        doc.addImage(
            flavourChart.toBase64Image(),
            'PNG',
            margin,
            y,
            180,
            80
        );

        y += 92;
    }

    // Sales breakdown table
    function tableHeader(yPos) {

        doc.setFillColor(...burgundy);
        doc.rect(margin, yPos, 180, 10, 'F');

        doc.setTextColor(255, 255, 255);
        doc.setFontSize(9);

        doc.text('Cookie Flavour', 19, yPos + 6);
        doc.text('Qty', 135, yPos + 6);
        doc.text('Revenue (RM)', 153, yPos + 6);

        return yPos + 10;
    }

    y = tableHeader(y);

    doc.setFont('helvetica', 'normal');

    salesRows.forEach((row, i) => {

        doc.setFontSize(9);

        const nameLines = doc.splitTextToSize(
            String(row.flavour_name), 108
        );

        const rowHeight = Math.max(10, nameLines.length * 5 + 4);

        if (y + rowHeight > 275) {
            doc.addPage();
            y = tableHeader(15);
        }

        if (i % 2 === 0) {
            doc.setFillColor(248, 241, 228);
            doc.rect(margin, y, 180, rowHeight, 'F');
        }

        doc.setTextColor(60, 45, 35);

        doc.text(nameLines, 19, y + 6);
        doc.text(String(row.sold), 135, y + 6);
        doc.text(
            Number(row.revenue).toFixed(2),
            155,
            y + 6
        );

        y += rowHeight;
    });

    if (!salesRows.length) {
        doc.setTextColor(117, 102, 92);
        doc.text('No verified sales available.', 19, y + 8);
    }

    // Page numbers
    const pages = doc.getNumberOfPages();

    for (let i = 1; i <= pages; i++) {

        doc.setPage(i);
        doc.setFontSize(8);
        doc.setTextColor(117, 102, 92);

        doc.text(
            'Byte Me Cookies | Sales Report',
            15, 287
        );

        doc.text(
            'Page ' + i + ' of ' + pages,
            195, 287,
            { align: 'right' }
        );
    }

    doc.save(
        'BMC_Sales_Report_<?= esc($start) ?>_<?= esc($end) ?>.pdf'
    );
}
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
