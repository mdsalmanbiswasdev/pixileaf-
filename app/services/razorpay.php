<?php
declare(strict_types=1);

function razorpay_request(string $method, string $endpoint, ?array $payload = null): array
{
    $key = getenv('RAZORPAY_KEY_ID') ?: '';
    $secret = getenv('RAZORPAY_KEY_SECRET') ?: '';
    if ($key === '' || $secret === '') {
        throw new RuntimeException('Razorpay credentials are not configured.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP cURL extension is required for Razorpay.');
    }
    $handle = curl_init('https://api.razorpay.com/v1/' . ltrim($endpoint, '/'));
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERPWD => $key . ':' . $secret,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($payload !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    }
    $response = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($response) || $status < 200 || $status >= 300) {
        error_log('Razorpay API request failed; HTTP ' . $status . ($error ? ': ' . $error : ''));
        throw new RuntimeException('Payment service could not complete the request. Please try again later.');
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Payment service returned an invalid response.');
    }
    return $decoded;
}

function mark_order_paid(int $orderId, string $paymentId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id,status,payment_status FROM orders WHERE id=? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new RuntimeException('Order does not exist.');
        }
        $payment = $pdo->prepare("SELECT id FROM payments WHERE order_id=? AND provider_payment_id=? AND status IN ('pending','created','paid') FOR UPDATE");
        $payment->execute([$orderId,$paymentId]);
        $paymentRow=$payment->fetch();
        if (!$paymentRow) {
            throw new RuntimeException('Payment reference does not match the order.');
        }
        $pdo->prepare("UPDATE payments SET status='paid',provider_payment_id=? WHERE id=?")->execute([$paymentId,$paymentRow['id']]);
        $pdo->prepare("UPDATE orders SET status=IF(status='pending_payment','confirmed',status),payment_status='paid',reservation_expires_at=NULL WHERE id=?")->execute([$orderId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
