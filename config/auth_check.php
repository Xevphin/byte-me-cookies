<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent browser Back-button from showing cached protected pages after logout
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Check login status
if (!isset($_SESSION['user_id'])) {
    $back = basename($_SERVER['PHP_SELF']);
    header("Location: /byte-me-cookies/auth/login.php?next=" . urlencode($back));
    exit;
}
?>
