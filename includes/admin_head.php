<?php
$current_page = basename($_SERVER['PHP_SELF']);
$admin_name = $_SESSION['username'] ?? 'Administrator';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title ?? 'Admin Panel') ?> - Byte Me Cookies</title>
    <link rel="stylesheet" href="/byte-me-cookies/assets/css/style.css">
    <link rel="stylesheet" href="/byte-me-cookies/assets/css/admin.css">
</head>
<body class="admin-body">
<div class="admin-layout">
    <!-- Left Sidebar (SRS Figure A.5b) -->
    <aside class="admin-sidebar">
        <div class="admin-brand">
            <img src="/byte-me-cookies/assets/images/logo.png" alt="Byte Me Cookies Logo" class="brand-logo" onerror="this.style.display='none'">
            <div>
                <div class="admin-brand-title">Byte Me Cookies</div>
                <span class="admin-badge">ADMIN</span>
            </div>
        </div>

        <nav class="admin-nav">
            <a href="/byte-me-cookies/admin/dashboard.php" class="admin-nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                📊 Dashboard
            </a>
            <a href="/byte-me-cookies/admin/cookies.php" class="admin-nav-link <?= $current_page === 'cookies.php' ? 'active' : '' ?>">
                🍪 Manage Cookies
            </a>
            <a href="/byte-me-cookies/admin/orders.php" class="admin-nav-link <?= $current_page === 'orders.php' ? 'active' : '' ?>">
                📋 Manage Orders
            </a>
            <a href="/byte-me-cookies/admin/banners.php" class="admin-nav-link <?= $current_page === 'banners.php' ? 'active' : '' ?>">
                🏷️ Promo Banners
            </a>
            <a href="/byte-me-cookies/admin/sales_report.php" class="admin-nav-link <?= $current_page === 'sales_report.php' ? 'active' : '' ?>">
                📈 Sales Report
            </a>
        </nav>

        <div class="admin-sidebar-footer">
            <a href="/byte-me-cookies/auth/logout.php" class="admin-logout-link">🚪 Log out</a>
        </div>
    </aside>

    <!-- Main Content Area -->
    <main class="admin-main">
        <header class="admin-topbar">
            <div>
                <h1 class="admin-page-title"><?= htmlspecialchars($page_title ?? 'Dashboard') ?></h1>
                <p class="admin-page-subtitle"><?= htmlspecialchars($page_subtitle ?? '') ?></p>
            </div>
            <div class="admin-topbar-right">
                <form action="/byte-me-cookies/admin/orders.php" method="GET" class="admin-search-form">
                    <input type="text" name="search" placeholder="🔍 Search order no." class="admin-search-input">
                </form>
                <div class="admin-profile-pill">
                    <span class="admin-avatar">AD</span>
                    <span><?= htmlspecialchars($admin_name) ?></span>
                </div>
            </div>
        </header>