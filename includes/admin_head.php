<?php
$current_page = basename($_SERVER['PHP_SELF']);
$mobile_allowed_pages = ['dashboard.php', 'orders.php'];
$allow_mobile = in_array($current_page, $mobile_allowed_pages, true);
$admin_name = $_SESSION['username'] ?? 'Administrator';
$admin_initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $admin_name) ?: 'AD', 0, 2));
$pending_notif_count = 0;
if (isset($conn) && $conn instanceof mysqli) {
    $notifRes = @$conn->query("SELECT COUNT(*) AS cnt FROM `ORDER` WHERE payment_status = 'Pending Verification' AND order_status != 'Cancelled'");
    if ($notifRes && $row = $notifRes->fetch_assoc()) {
        $pending_notif_count = (int)$row['cnt'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title ?? 'Admin Panel') ?> - Byte Me Cookies</title>
    <link rel="stylesheet" href="/byte-me-cookies/assets/css/fonts.css">
    <link rel="stylesheet" href="/byte-me-cookies/assets/css/style.css">
    <link rel="stylesheet" href="/byte-me-cookies/assets/css/admin.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
</head>
<body class="admin-body <?= $allow_mobile ? 'admin-mobile-enabled' : 'admin-desktop-only' ?>">
<?php if (!$allow_mobile): ?>
<!-- Mobile Blocker (< 900px): Shown only on desktop-only admin pages -->
<div class="admin-mobile-block" role="alert">
    <div class="admin-mobile-card">
        <div class="admin-mobile-icon" aria-hidden="true">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>
            </svg>
        </div>
        <h2>Desktop View Required</h2>
        <p>This admin section is designed for desktop screens (900px and wider). On mobile, you can still use <strong>Dashboard</strong> and <strong>Manage Orders</strong>.</p>
        <div class="admin-mobile-actions">
            <a href="/byte-me-cookies/admin/dashboard.php" class="btn-topbar-primary">Mobile Dashboard</a>
            <a href="/byte-me-cookies/index.php" class="btn-topbar-outline">Storefront</a>
        </div>
    </div>
</div>
<?php endif; ?>

<div id="admin-drawer-backdrop" class="admin-drawer-backdrop" aria-hidden="true"></div>

<div class="admin-layout">
    <!-- Left Sidebar (Slide-out drawer on mobile) -->
    <aside id="admin-sidebar" class="admin-sidebar">
        <div class="admin-brand">
            <div class="admin-logo-disc">
                <img src="/byte-me-cookies/assets/images/byte-me-cookies-logo.png" alt="Byte Me Cookies Logo" onerror="this.style.display='none'">
            </div>
            <div>
                <div class="admin-brand-title">Byte Me Cookies</div>
                <span class="admin-badge">ADMIN</span>
            </div>
            <button type="button" id="admin-drawer-close" class="admin-drawer-close" aria-label="Close menu">&times;</button>
        </div>

        <nav class="admin-nav">
            <a href="/byte-me-cookies/admin/dashboard.php" class="admin-nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
                </svg>
                <span>Dashboard</span>
            </a>
            <a href="/byte-me-cookies/admin/cookies.php" class="admin-nav-link desktop-only-nav <?= $current_page === 'cookies.php' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><circle cx="8.5" cy="8.5" r="1"/><circle cx="16" cy="15.5" r="1"/><circle cx="12" cy="12" r="1"/>
                </svg>
                <span>Manage Cookies</span>
            </a>
            <a href="/byte-me-cookies/admin/orders.php" class="admin-nav-link <?= $current_page === 'orders.php' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/>
                </svg>
                <span>Manage Orders</span>
            </a>
            <a href="/byte-me-cookies/admin/members.php" class="admin-nav-link desktop-only-nav <?= $current_page === 'members.php' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
                <span>Members</span>
            </a>
            <a href="/byte-me-cookies/admin/banners.php" class="admin-nav-link desktop-only-nav <?= $current_page === 'banners.php' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>
                </svg>
                <span>Promo Banners</span>
            </a>
            <a href="/byte-me-cookies/admin/sales_report.php" class="admin-nav-link desktop-only-nav <?= $current_page === 'sales_report.php' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 3v18h18"/><path d="M7 16v-4"/><path d="M12 16V8"/><path d="M17 16v-6"/>
                </svg>
                <span>Sales Report</span>
            </a>
            <p class="admin-mobile-nav-note">Cookies, Members, Banners &amp; Sales Report are available on desktop.</p>
        </nav>

        <div class="admin-sidebar-footer">
            <a href="/byte-me-cookies/index.php" class="admin-logout-link">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
                <span>View Storefront</span>
            </a>
            <a href="/byte-me-cookies/auth/logout.php" class="admin-logout-link">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                <span>Log out</span>
            </a>
        </div>
    </aside>

    <!-- Main Content Area -->
    <main class="admin-main">
        <header class="admin-topbar">
            <div class="admin-topbar-left">
                <button type="button" id="admin-menu-btn" class="admin-mobile-menu-btn" aria-label="Open admin menu" aria-controls="admin-sidebar" aria-expanded="false">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <div>
                    <h1 class="admin-page-title"><?= htmlspecialchars($page_title ?? 'Dashboard') ?></h1>
                    <p class="admin-page-subtitle"><?= htmlspecialchars($page_subtitle ?? '') ?></p>
                </div>
            </div>
            <div class="admin-topbar-right">
                <?php if (!empty($topbar_action_html)): ?>
                    <?= $topbar_action_html ?>
                <?php endif; ?>
                <?php if (in_array($current_page, ['dashboard.php', 'orders.php'], true)): ?>
                <form action="/byte-me-cookies/admin/orders.php" method="GET" class="admin-search-form">
                    <svg class="admin-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                    </svg>
                    <input type="text" name="search" placeholder="Search order no." class="admin-search-input">
                </form>
                <?php endif; ?>
                <div class="admin-topbar-icons">
                    <div class="admin-notif-wrap">
                        <button type="button" class="admin-notif-btn" onclick="document.getElementById('admin-notif-menu').classList.toggle('is-open')" aria-label="Notifications" title="Notifications">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                            </svg>
                            <?php if ($pending_notif_count > 0): ?>
                                <span class="admin-notif-dot"><?= $pending_notif_count ?></span>
                            <?php endif; ?>
                        </button>
                        <div id="admin-notif-menu" class="admin-notif-menu">
                            <div class="admin-notif-head">Notifications</div>
                            <?php if ($pending_notif_count > 0): ?>
                                <a href="/byte-me-cookies/admin/orders.php?payment=Pending+Verification" class="admin-notif-item">
                                    <strong><?= $pending_notif_count ?> order<?= $pending_notif_count === 1 ? '' : 's' ?></strong> awaiting payment verification &rarr;
                                </a>
                            <?php else: ?>
                                <div class="admin-notif-empty">All caught up! No pending verifications.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="admin-profile-pill">
                        <span class="admin-avatar"><?= htmlspecialchars($admin_initials) ?></span>
                        <span><?= htmlspecialchars($admin_name) ?></span>
                    </div>
                </div>
            </div>
        </header>