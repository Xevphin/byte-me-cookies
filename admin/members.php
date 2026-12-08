<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$search = trim($_GET['q'] ?? '');

$sql = "
    SELECT u.user_id,
           u.username,
           u.full_name,
           u.email,
           u.phone,
           u.campus,
           u.created_at,
           COUNT(CASE WHEN o.order_status != 'Cancelled' THEN o.order_id END) AS order_count,
           COALESCE(SUM(CASE WHEN o.payment_status = 'Verified' AND o.order_status != 'Cancelled' THEN o.total_amount ELSE 0 END), 0) AS total_spent
    FROM `USER` u
    LEFT JOIN `ORDER` o ON o.user_id = u.user_id
    WHERE u.role = 'member'
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.campus LIKE ?)";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
    $types = 'ssss';
}

$sql .= " GROUP BY u.user_id, u.username, u.full_name, u.email, u.phone, u.campus, u.created_at
          ORDER BY u.created_at DESC, u.user_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$members = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$total_members = count($members);
$active_buyers = 0;
$combined_spend = 0.0;
foreach ($members as $m) {
    if ((int)$m['order_count'] > 0) {
        $active_buyers++;
    }
    $combined_spend += (float)$m['total_spent'];
}

$page_title = "Members";
$page_subtitle = "Registered member accounts (read-only)";

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- Summary KPI Cards -->
<section class="report-kpi-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
    <div class="report-kpi-card amber">
        <span class="report-kpi-label">Registered members</span>
        <span class="report-kpi-value"><?= number_format($total_members) ?></span>
    </div>
    <div class="report-kpi-card green">
        <span class="report-kpi-label">Members with orders</span>
        <span class="report-kpi-value"><?= number_format($active_buyers) ?></span>
    </div>
    <div class="report-kpi-card teal">
        <span class="report-kpi-label">Verified member spend</span>
        <span class="report-kpi-value">RM<?= number_format($combined_spend, 2) ?></span>
    </div>
</section>

<!-- Search Bar -->
<form method="GET" class="report-filter-bar" style="margin-bottom:16px;">
    <div class="admin-search-form">
        <svg class="admin-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
        </svg>
        <input type="search"
               name="q"
               class="admin-search-input"
               style="width:280px;"
               placeholder="Search name, username, email, campus..."
               value="<?= esc($search) ?>">
    </div>
    <button type="submit" class="btn-topbar-primary" style="padding:9px 18px;">Search</button>
    <?php if ($search !== ''): ?>
        <a href="members.php" class="btn-topbar-outline" style="padding:8px 16px;">Reset</a>
    <?php endif; ?>
</form>

<!-- Registered Members Table -->
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>Member</th>
                <th>Username</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Campus</th>
                <th>Orders</th>
                <th>Joined</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($members)): ?>
                <tr>
                    <td colspan="7" class="report-empty-note">
                        <?= $search !== '' ? 'No registered members match your search.' : 'No registered members yet.' ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($members as $m): ?>
                    <?php
                        $joined = !empty($m['created_at']) ? date('j M Y', strtotime($m['created_at'])) : '—';
                        $initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $m['full_name']) ?: 'M', 0, 2));
                    ?>
                    <tr>
                        <td>
                            <div class="report-flavour-cell">
                                <span class="admin-avatar" style="width:30px;height:30px;font-size:0.74rem;flex-shrink:0;"><?= esc($initials) ?></span>
                                <span><?= esc($m['full_name']) ?></span>
                            </div>
                        </td>
                        <td style="color:#692536;font-weight:700;">@<?= esc($m['username']) ?></td>
                        <td><?= esc($m['email']) ?></td>
                        <td style="white-space:nowrap;"><?= esc($m['phone'] ?: '—') ?></td>
                        <td><?= esc($m['campus'] ?: '—') ?></td>
                        <td>
                            <span class="badge <?= (int)$m['order_count'] > 0 ? 'badge-paid' : 'badge-unpaid' ?>">
                                <?= (int)$m['order_count'] ?>
                            </span>
                        </td>
                        <td style="white-space:nowrap;color:#7A6258;"><?= esc($joined) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
