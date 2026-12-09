<?php
/**
 * api/admin-order-update.php
 * Updates order_status and/or payment_status for a customer order (Admin only).
 * Request : POST JSON { order_id, order_status?, payment_status?, csrf_token }
 * Response: JSON { ok, order_id, order_status, payment_status, message }
 */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array$data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

if (!is_logged_in() || !is_admin()) {
    reply(403, ['ok' => false, 'message' => 'Admin access required.']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    reply(400, ['ok' => false, 'message' => 'Invalid request payload.']);
}

$token = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if (!csrf_valid($token)) {
    reply(403, ['ok' => false, 'message' => 'Session token expired. Refresh the page and try again.']);
}

$orderId = filter_var($input['order_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if (!$orderId) {
    reply(422, ['ok' => false, 'message' => 'Invalid order ID.']);
}

$allowedOrderStatuses = [ 'Pending', 'Confirmed', 'Baking', 'Out for Delivery', 'Completed', 'Cancelled', ];$allowedPaymentStatuses = [
    'Pending Verification',
    'Verified',
    'Rejected',
];

$updates = [];
$types   = '';$params  = [];

if (array_key_exists('order_status', $input)) {
    $orderStatus = (string)$input['order_status'];
    if (!in_array($orderStatus,$allowedOrderStatuses, true)) {
        reply(422, ['ok' => false, 'message' => 'Invalid order status value.']);
    }
    $updates[] = 'order_status = ?';$types    .= 's';
    $params[]  =$orderStatus;
}

if (array_key_exists('payment_status', $input)) {
    $paymentStatus = (string)$input['payment_status'];
    if (!in_array($paymentStatus,$allowedPaymentStatuses, true)) {
        reply(422, ['ok' => false, 'message' => 'Invalid payment status value.']);
    }
    $updates[] = 'payment_status = ?';$types    .= 's';
    $params[]  =$paymentStatus;
}

if (empty($updates)) {
    reply(422, ['ok' => false, 'message' => 'Nothing to update.']);
}

try {
    $check =$conn->prepare('SELECT order_id FROM `ORDER` WHERE order_id = ? LIMIT 1');
    $check->bind_param('i',$orderId);
    $check->execute();$exists = $check->get_result()->fetch_assoc();$check->close();

    if (!$exists) {
        reply(404, ['ok' => false, 'message' => 'Order not found.']);
    }

    $types   .= 'i';
    $params[] =$orderId;

    $sql  = 'UPDATE `ORDER` SET ' . implode(', ', $updates) . ' WHERE order_id = ?';
    $stmt =$conn->prepare($sql);$stmt->bind_param($types, ...$params);
    $stmt->execute();$stmt->close();

    $get =$conn->prepare(
        'SELECT order_id, order_status, payment_status FROM `ORDER` WHERE order_id = ? LIMIT 1'
    );
    $get->bind_param('i',$orderId);
    $get->execute();$updated = $get->get_result()->fetch_assoc();$get->close();

    reply(200, [
        'ok'             => true,
        'order_id'       => (int) $updated['order_id'],
        'order_status'   => $updated['order_status'],
        'payment_status' => $updated['payment_status'],
        'message'        => 'Saved to database.',
    ]);
} catch (mysqli_sql_exception $ex) {
    error_log('admin-order-update failed: ' . $ex->getMessage());
    reply(500, ['ok' => false, 'message' => 'Database error while saving order.']);
}