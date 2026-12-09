<?php
/**
 * Shared helper functions for the storefront (Track A).
 * Every helper that prints data uses e() so user/database text can never run as HTML (XSS).
 */

date_default_timezone_set('Asia/Kuching'); // UNIMAS, Sarawak (UTC+8)

/** Escape any value before printing it into HTML. */
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

/** Format a number as Malaysian Ringgit, e.g. RM5.00 */
function money($amount): string
{
    return 'RM' . number_format((float) $amount, 2);
}

/* ---------------- Users & permissions ---------------- */

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

/** Send guests to the login page (used by member-only pages such as My Orders). */
function require_member(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    if (!is_logged_in()) {
        $back = basename($_SERVER['PHP_SELF']);
        header('Location: auth/login.php?next=' . urlencode($back));
        exit;
    }
}

/* ---------------- CSRF protection for AJAX/POST requests ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

/* ---------------- Cart (shared with Track B) ----------------
 * The cart lives in the session so Public Users can add items before logging in:
 *   $_SESSION['cart'] = [ cookie_id => quantity, ... ]
 */

function cart_count(): int
{
    return array_sum(array_map('intval', $_SESSION['cart'] ?? []));
}

/* ---------------- Images (directory-traversal safe) ---------------- */

/**
 * Turn the image_path stored in the database into a safe URL.
 * Accepts paths inside assets/images/ only (e.g. "assets/images/cookies/classic.webp").
 * realpath() resolves any "../" so a bad value can never point outside that folder
 * (directory traversal), and only image extensions are allowed.
 */
function cookie_image_url(?string $path): string
{
    $fallback = 'assets/images/three-cookies.png';
    $path = ltrim(str_replace('\\', '/', (string) $path), '/');
    if (strpos($path, 'assets/images/') !== 0) {
        $path = 'assets/images/cookies/' . basename($path);   // bare file name
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($ext, ['webp', 'png', 'jpg', 'jpeg'], true)) {
        return $fallback;
    }
    $root = realpath(__DIR__ . '/../assets/images');
    $real = realpath(__DIR__ . '/../' . $path);
    if ($root === false || $real === false || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
        return $fallback;
    }
    return implode('/', array_map('rawurlencode', explode('/', $path)));
}

/** True when a cookie can be ordered (team schema: status Available / Sold Out / Hidden). */
function cookie_available(array $c): bool
{
    return $c['status'] === 'Available' && (int) $c['stock_qty'] > 0;
}

/** Soft background colour behind each cookie, cycling like the Figma cards. */
function cookie_tint(int $cookieId): string
{
    $tints = ['tint-butter', 'tint-mocha', 'tint-blush', 'tint-stone', 'tint-sage', 'tint-rose'];
    return $tints[($cookieId - 1) % count($tints)];
}

/**
 * Theme for the Best-sellers wheel on the Home page: every cookie has its own colours and tagline.
 * Keyed by the image file name, so a new flavour added by the Administrator still works (default theme).
 *   bg = section colour, deep = titles/buttons, ink = body text, dark = light text on a dark colour
 */
function cookie_theme(?string $imagePath): array
{
    $themes = [
        'classic-sea-salt-choc-chip.webp' => ['bg' => '#F3D9A4', 'deep' => '#6E4517', 'ink' => '#3A2320', 'dark' => false, 'tag' => 'Our signature bake'],
        'pandan-gula-melaka.webp'         => ['bg' => '#B9D6A0', 'deep' => '#2F5A24', 'ink' => '#1F2B17', 'dark' => false, 'tag' => 'Local fusion favourite'],
        'double-dark-espresso.webp'       => ['bg' => '#3B2620', 'deep' => '#F1C48F', 'ink' => '#F7EADB', 'dark' => true,  'tag' => 'For late-night study'],
        'brown-butter-walnut.webp'        => ['bg' => '#EBC793', 'deep' => '#7A4719', 'ink' => '#3A2320', 'dark' => false, 'tag' => 'Nutty and toasty'],
        'red-velvet-cream-cheese.webp'    => ['bg' => '#7E1F2C', 'deep' => '#FFD9D2', 'ink' => '#FFF1EE', 'dark' => true,  'tag' => 'Sweetheart special'],
        'matcha-white-chocolate.webp'     => ['bg' => '#DCE6C3', 'deep' => '#4E6B2C', 'ink' => '#26301A', 'dark' => false, 'tag' => 'Earthy and sweet'],
    ];
    return $themes[basename((string) $imagePath)]
        ?? ['bg' => '#F1DFC4', 'deep' => '#6B2737', 'ink' => '#3A2320', 'dark' => false, 'tag' => 'Freshly baked'];
}

/* ---------------- Baking sessions ----------------
 * Business rule: four baking sessions a month, every Saturday, 2:00–5:00 PM.
 */

function next_baking_session(?DateTimeImmutable $from = null): DateTimeImmutable
{
    $cfgFile = __DIR__ . '/../config/baking_session.json';
    if ($from === null && is_file($cfgFile)) {
        $data = json_decode((string) file_get_contents($cfgFile), true);
        if (!empty($data['datetime'])) {
            try {
                return new DateTimeImmutable($data['datetime']);
            } catch (Exception $e) {
                // fall back to default Saturday logic
            }
        }
    }

    $now = $from ?? new DateTimeImmutable('now');
    $saturday = $now->modify('saturday this week')->setTime(14, 0);

    if ($saturday->setTime(17, 0) < $now) {
        $saturday = $saturday->modify('+7 days');
    }
    return $saturday;
}

/** e.g. "Sat, 28 Nov 2026 · 2:00 – 5:00 PM" */
function format_session(DateTimeInterface $start): string
{
    $end = DateTimeImmutable::createFromInterface($start)->modify('+3 hours');
    return $start->format('D, j M Y · g:i') . ' – ' . $end->format('g:i A');
}

/* ---------------- Order tracking ----------------
 * Four customer stages from the SRS (UC-12, FR-19), mapped from the team schema's order_status:
 *   0 Order Received  <- Pending, Confirmed
 *   1 Baking          <- Baking
 *   2 Ready / Rider   <- Out for Delivery
 *   3 Collected       <- Completed
 *   Cancelled is shown as a separate message (no progress bar).
 */

const ORDER_STAGES = [
    ['label' => 'Order Received',       'icon' => 'receipt'],
    ['label' => 'Baking',               'icon' => 'flame'],
    ['label' => 'Ready / Rider Nearby', 'icon' => 'truck'],
    ['label' => 'Collected / Received', 'icon' => 'check'],
];

function stage_index(string $status): int
{
    $map = ['Pending' => 0, 'Confirmed' => 0, 'Baking' => 1, 'Out for Delivery' => 2, 'Completed' => 3, 'Cancelled' => -1];
    return $map[$status] ?? 0;
}

/** Customer-facing words for the order status badge. */
function status_label(string $status, string $method): string
{
    switch ($status) {
        case 'Pending':          return 'Order Received';
        case 'Confirmed':        return 'Confirmed';
        case 'Out for Delivery': return $method === 'Delivery' ? 'Rider Nearby' : 'Ready for Pickup';
        case 'Completed':        return $method === 'Delivery' ? 'Received' : 'Collected';
        default:                 return $status;
    }
}

/** Payment badge: Verified = Paid, Pending Verification = Unpaid (being checked), Rejected. */
function payment_label(string $status): array
{
    switch ($status) {
        case 'Verified': return ['Paid', 'badge-ok'];
        case 'Rejected': return ['Payment rejected', 'badge-bad'];
        default:         return ['Unpaid', 'badge-warn'];
    }
}

/** Order number shown to customers: BMC-YYYYMMDD-XXX (date placed + order id). */
function order_no(array $o): string
{
    return 'BMC-' . date('Ymd', strtotime($o['created_at'])) . '-' . str_pad((string) $o['order_id'], 3, '0', STR_PAD_LEFT);
}

/** baking_session is free text in the team schema ("Next Available Batch" or a date). */
function session_text(?string $session): string
{
    $session = trim((string) $session);
    $ts = $session !== '' ? strtotime($session) : false;
    if ($ts) {
        return date('D, j M', $ts) . ', 2:00 – 5:00 PM';
    }
    return $session !== '' && $session !== 'Next Available Batch'
        ? $session
        : format_session(next_baking_session());
}

/** Friendly sentence shown under the progress bar. */
function stage_message(string $status, ?string $session, string $method): string
{
    $when = session_text($session);
    switch (stage_index($status)) {
        case -1: return 'This order was cancelled. Contact us on WhatsApp if you have questions.';
        case 0:  return $status === 'Confirmed'
                    ? "Payment confirmed! We'll bake it on {$when}."
                    : "Order received! We'll bake it on {$when}.";
        case 1:  return "Baking now! Expected {$when}.";
        case 2:  return $method === 'Delivery'
                    ? 'Our Campus Runner is on the way to you.'
                    : 'Ready for pick-up at the Campus Carting stall.';
        default: return 'Enjoy your cookies! Thank you for ordering.';
    }
}

/** Small inline SVG icons (no icon library needed). */
function icon(string $name, int $size = 20): string
{
    $paths = [
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'flame'   => '<path d="M12 3c1 3 5 5 5 10a5 5 0 0 1-10 0c0-2.5 1.5-4 2.5-5 .3 1.5 1 2.5 2 2.5 0-3-1.5-5.5.5-7.5z"/>',
        'truck'   => '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
        'check'   => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'cart'    => '<path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
        'search'  => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'gift'    => '<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M3 13h18M12 9v12M12 9c-2-4-6-4-6-1.5S10 9 12 9zm0 0c2-4 6-4 6-1.5S14 9 12 9z"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.5-4.5L4 8M4 4v4h4M4 13a8 8 0 0 0 14.5 4.5L20 16m0 4v-4h-4"/>',
        'back'    => '<path d="M15 5l-7 7 7 7"/>',
        'next'    => '<path d="M9 5l7 7-7 7"/>',
        'x'       => '<path d="M6 6l12 12M18 6L6 18"/>',
        'bag'     => '<path d="M6 7h12l-1 14H7z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="ico" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/**
 * The team schema's COOKIE table has no category column yet. database/track_a_storefront.sql adds one;
 * until it is imported, every cookie is grouped as "Cookies" so the pages still work.
 */
function cookie_category_sql(mysqli $conn): string
{
    static $has = null;
    if ($has === null) {
        $has = $conn->query("SHOW COLUMNS FROM `COOKIE` LIKE 'category'")->num_rows > 0;
    }
    return $has ? 'category' : "'Cookies' AS category";
}
