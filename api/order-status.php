<?php
/**
 * api/order-status.php — current status of one of the logged-in member's orders.
 * Polled every 60 s by my-orders.php so the progress bar updates without reloading (PR-07).
 * Request : GET order_id=123
 * Response: JSON { ok, stage, status, payment, payment_class, message }
 */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if (!is_logged_in()) {
    reply(401, ['ok' => false, 'message' => 'Please log in.']);
}

$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$orderId) {
    reply(422, ['ok' => false, 'message' => 'Invalid order.']);
}

try {
    // user_id check: a member can only read their own order.
    $uid = current_user_id();
    $stmt = $conn->prepare(
        'SELECT order_status, payment_status, baking_session, delivery_method
           FROM `ORDER` WHERE order_id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $orderId, $uid);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (mysqli_sql_exception $ex) {
    error_log('order-status failed: ' . $ex->getMessage());
    reply(500, ['ok' => false, 'message' => 'Could not check the order right now.']);
}

if (!$order) {
    reply(404, ['ok' => false, 'message' => 'Order not found.']);
}

[$payText, $payClass] = payment_label($order['payment_status']);
reply(200, [
    'ok'            => true,
    'stage'         => stage_index($order['order_status']),
    'status'        => status_label($order['order_status'], $order['delivery_method']),
    'payment'       => $payText,
    'payment_class' => $payClass,
    'message'       => stage_message($order['order_status'], $order['baking_session'], $order['delivery_method']),
]);
