
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login status
if (!isset($_SESSION['user_id'])) {
    header("Location: /byte-me-cookies/auth/login.php");
    exit;
}
?>
