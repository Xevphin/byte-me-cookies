<?php
/**
 * api/cart-add.php — adds a cookie to the session cart (called with fetch(), no page reload).
 * Open to Public Users and Members (rubric: Public Users can add to cart).
 * Request : POST cookie_id, qty, csrf_token
 * Response: JSON { ok, count, message }
 * The cart format $_SESSION['cart'][cookie_id] = qty is shared with Track B (cart.php / checkout.php).
 */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function reply(int $code, bool $ok, string $message): void
{
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'count' => cart_count(), 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, false, 'Method not allowed.');
}
if (!csrf_valid($_POST['csrf_token'] ?? null)) {
    reply(403, false, 'Your session expired. Please refresh the page.');
}

$cookieId = filter_input(INPUT_POST, 'cookie_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$qty      = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);

if (!$cookieId || !$qty) {
    reply(422, false, 'Please choose a quantity between 1 and 20.');
}

try {
    $stmt = $conn->prepare('SELECT flavour_name, stock_qty, status FROM `COOKIE` WHERE cookie_id = ? LIMIT 1');
    $stmt->bind_param('i', $cookieId);
    $stmt->execute();
    $cookie = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    error_log('cart-add failed: ' . $ex->getMessage());
    reply(500, false, 'Something went wrong. Please try again.');
}

if (!$cookie || $cookie['status'] === 'Hidden') {
    reply(404, false, 'That cookie is no longer on the menu.');
}
if (!cookie_available($cookie)) {
    reply(409, false, $cookie['flavour_name'] . ' is out of stock.');
}

$inCart = (int) ($_SESSION['cart'][$cookieId] ?? 0);
$newQty = min($inCart + $qty, 20, (int) $cookie['stock_qty']);

if ($newQty === $inCart) {
    reply(409, false, 'You already have the maximum of ' . $cookie['flavour_name'] . ' in your cart.');
}

$_SESSION['cart'][$cookieId] = $newQty;
reply(200, true, ($newQty - $inCart) . ' × ' . $cookie['flavour_name'] . ' added to cart');
