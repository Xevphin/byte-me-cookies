<?php
/**
 * Sends an HTML confirmation email via PHP mail() and saves a local preview copy in logs/emails/
 * so XAMPP testing & demos always work cleanly even without external SMTP configured.
 */

function send_order_confirmation_email(array $orderData, array $items): bool
{
    $to          = $orderData['email'] ?? '';
    $customer    = $orderData['full_name'] ?? 'Valued Customer';
    $orderNumber = $orderData['order_number'] ?? ('BMC-' . (int) ($orderData['order_id'] ?? 0));
    $orderId     = (int) ($orderData['order_id'] ?? 0);

    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Build HTML rows for each ordered cookie
    $rowsHtml = '';
    foreach ($items as $it) {
        $name      = htmlspecialchars((string) ($it['flavour_name'] ?? 'Cookie'), ENT_QUOTES, 'UTF-8');
        $qty       = (int) ($it['qty'] ?? $it['quantity'] ?? 1);
        $unitPrice = (float) ($it['unit_price'] ?? 0);
        $lineTotal = $unitPrice * $qty;

        $rowsHtml .= "<tr>
            <td style='padding:8px;border-bottom:1px solid #E6D5BA;'>{$name}</td>
            <td style='padding:8px;border-bottom:1px solid #E6D5BA;text-align:right;'>{$qty}</td>
            <td style='padding:8px;border-bottom:1px solid #E6D5BA;text-align:right;'>RM" . number_format($unitPrice, 2) . "</td>
            <td style='padding:8px;border-bottom:1px solid #E6D5BA;text-align:right;'>RM" . number_format($lineTotal, 2) . "</td>
        </tr>";
    }

    $safeCustomer = htmlspecialchars($customer, ENT_QUOTES, 'UTF-8');
    $safeOrderNo  = htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8');
    $safeMethod   = htmlspecialchars((string) ($orderData['delivery_method'] ?? 'Pickup'), ENT_QUOTES, 'UTF-8');
    $safeLocation = htmlspecialchars((string) ($orderData['delivery_location'] ?? 'Campus Carting stall'), ENT_QUOTES, 'UTF-8');
    $safeSession  = htmlspecialchars((string) ($orderData['baking_session'] ?? ''), ENT_QUOTES, 'UTF-8');
    $safePayment  = htmlspecialchars((string) ($orderData['payment_method'] ?? 'DuitNow QR'), ENT_QUOTES, 'UTF-8');
    $subtotal     = number_format((float) ($orderData['subtotal'] ?? 0), 2);
    $deliveryFee  = number_format((float) ($orderData['delivery_fee'] ?? 0), 2);
    $totalAmount  = number_format((float) ($orderData['total_amount'] ?? 0), 2);

    $subject = "Byte Me Cookies — Order Confirmation ({$orderNumber})";

    $body = "<!DOCTYPE html>
<html lang='en'>
<head><meta charset='UTF-8'><title>{$subject}</title></head>
<body style='margin:0;padding:24px;background:#F5EBD8;font-family:Arial,sans-serif;color:#3A2622;'>
  <div style='max-width:600px;margin:0 auto;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #DFCEB8;'>
    <div style='background:#6B2737;color:#FFFFFF;padding:20px 24px;'>
      <h1 style='margin:0;font-family:Georgia,serif;font-size:22px;'>Byte Me Cookies</h1>
      <p style='margin:4px 0 0;font-size:13px;opacity:0.9;'>Order Confirmation · {$safeOrderNo}</p>
    </div>
    <div style='padding:24px;'>
      <p>Hi <strong>{$safeCustomer}</strong>,</p>
      <p>Thank you for ordering from <strong>Byte Me Cookies (UNIMAS)</strong>! Your order has been received and queued for our next bake.</p>

      <div style='background:#FBF6EC;border:1px solid #E6D5BA;border-radius:12px;padding:14px;margin:16px 0;font-size:14px;'>
        <p style='margin:4px 0;'><strong>Order No:</strong> {$safeOrderNo}</p>
        <p style='margin:4px 0;'><strong>Fulfilment:</strong> {$safeMethod} ({$safeLocation})</p>
        <p style='margin:4px 0;'><strong>Baking Session:</strong> {$safeSession}</p>
        <p style='margin:4px 0;'><strong>Payment:</strong> {$safePayment} (Pending Verification)</p>
      </div>

      <table style='width:100%;border-collapse:collapse;font-size:14px;'>
        <thead>
          <tr style='background:#F5EBD8;'>
            <th style='padding:8px;text-align:left;'>Cookie</th>
            <th style='padding:8px;text-align:right;'>Qty</th>
            <th style='padding:8px;text-align:right;'>Price</th>
            <th style='padding:8px;text-align:right;'>Total</th>
          </tr>
        </thead>
        <tbody>{$rowsHtml}</tbody>
        <tfoot>
          <tr><td colspan='3' style='padding:6px 8px;text-align:right;'>Subtotal</td><td style='padding:6px 8px;text-align:right;'>RM{$subtotal}</td></tr>
          <tr><td colspan='3' style='padding:6px 8px;text-align:right;'>Delivery Fee</td><td style='padding:6px 8px;text-align:right;'>RM{$deliveryFee}</td></tr>
          <tr><td colspan='3' style='padding:8px;text-align:right;font-weight:bold;color:#6B2737;font-size:16px;'>Grand Total</td><td style='padding:8px;text-align:right;font-weight:bold;color:#6B2737;font-size:16px;'>RM{$totalAmount}</td></tr>
        </tfoot>
      </table>

      <p style='margin-top:20px;font-size:13px;color:#7C6B66;'>
        You can track your live order status anytime under <strong>My Orders</strong> on Byte Me Cookies.
      </p>
    </div>
    <div style='background:#FBF6EC;padding:14px;text-align:center;font-size:12px;color:#7C6B66;border-top:1px solid #E6D5BA;'>
      Baked fresh at UNIMAS · Group 10, 2026
    </div>
  </div>
</body>
</html>";

    // 1. Always save a local HTML preview for XAMPP verification/demo
    $logDir = __DIR__ . '/../logs/emails';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    @file_put_contents($logDir . '/order_' . $orderId . '.html', $body);

    // 2. Send real email via Brevo HTTPS API (works on both InfinityFree & XAMPP)
    $mailConfig = __DIR__ . '/../config/mail.php';
    if (file_exists($mailConfig)) {
        require_once $mailConfig;
    }

    if (defined('BREVO_API_KEY') && BREVO_API_KEY !== '' && BREVO_API_KEY !== 'PASTE_YOUR_XKEYSIB_KEY_HERE' && function_exists('curl_init')) {
        $fromEmail = defined('MAIL_FROM_EMAIL') ? MAIL_FROM_EMAIL : 'no-reply@bytemecookies.my';
        $fromName  = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Byte Me Cookies';

        $payload = json_encode([
            'sender'      => ['name' => $fromName, 'email' => $fromEmail],
            'to'          => [['email' => $to, 'name' => $customer]],
            'subject'     => $subject,
            'htmlContent' => $body,
        ]);

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . BREVO_API_KEY,
            ],
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 200 && $httpCode < 300) {
            return true;
        }
        error_log("Brevo mail failed (HTTP {$httpCode}): " . (string) $response);
    }

    // 3. Fallback to PHP mail() if Brevo is not configured
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $headers .= "From: Byte Me Cookies <no-reply@bytemecookies.my>\r\n";

    return @mail($to, $subject, $body, $headers);
}