<?php
/**
 * Track A bootstrap — loaded at the top of every storefront page.
 * Starts a hardened session, connects to the database and loads helpers.
 * Owner: Pair 2 / Track A (Storefront & Order Tracking)
 */

if (session_status() === PHP_SESSION_NONE) {
    // Session cookie cannot be read by JavaScript (XSS) and is not sent cross-site (CSRF).
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

// Turn database errors into exceptions so pages can show a friendly message.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Basic security headers.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
