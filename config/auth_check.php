<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login status
if (!isset($_SESSION['user_id'])) {
    $back = basename($_SERVER['PHP_SELF']);
    header("Location: /byte-me-cookies/auth/login.php?next=" . urlencode($back));
    exit;
}
?>
