<?php
// ============================================================
// Xentripay Webhook Handler
// Called by Xentripay when a payment status changes
// ============================================================

require_once dirname(__DIR__) . '/includes/bootstrap.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Method not allowed');
}

// Verify webhook secret
$secret = $_SERVER['HTTP_X_WEBHOOK_SECRET']
    ?? $_SERVER['HTTP_X_XENTRIPAY_SECRET']
    ?? $_SERVER['HTTP_AUTHORIZATION']
    ?? '';

// Strip Bearer prefix if present
$secret = str_replace('Bearer ', '', $secret);

if (!empty(XENTRIPAY_WEBHOOK_SECRET) && $secret !== XENTRIPAY_WEBHOOK_SECRET) {
    error_log('Xentripay webhook: invalid secret received');
    http_response_code(401);
    die(json_encode(['message' => 'Unauthorized']));
}

// Get the raw POST body
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

// Log incoming webhook for debugging
if (XENTRIPAY_IS_SANDBOX) {
    error_log('Xentripay webhook received: ' . $raw);
}

// Validate we have the required fields
if (empty($data) || empty($data['reference']) || empty($data['status'])) {
    http_response_code(400);
    die(json_encode(['message' => 'Invalid webhook payload']));
}

$reference      = $data['refid'] ?? $data['reference'] ?? null;
$status         = strtoupper($data['status'] ?? '');
$transaction_id = $data['tid'] ?? $data['transaction_id'] ?? null;
$amount         = $data['amount'] ?? 0;

try {
    $pdo = get_db_connection();

    // Find the booking by payment reference
    $stmt = $pdo->prepare("
        SELECT id, farmer_id, owner_id, total_amount, status
        FROM bookings
        WHERE payment_reference = ?
        LIMIT 1
    ");
    $stmt->execute([$reference]);
    $booking = $stmt->fetch();

    if (!$booking) {
        error_log('Xentripay webhook: booking not found for reference ' . $reference);
        http_response_code(404);
        die(json_encode(['message' => 'Booking not found']));
    }

    // Already processed — avoid duplicates
    if ($booking['status'] === 'paid' || $booking['status'] === 'confirmed') {
        http_response_code(200);
        die(json_encode(['message' => 'Already processed']));
    }

    if ($status === 'SUCCESS') {
        // Payment confirmed — update booking
        $stmt = $pdo->prepare("
            UPDATE bookings
            SET status             = 'confirmed',
                payment_status     = 'paid',
                payment_method     = 'mobile_money',
                transaction_id     = ?,
                paid_at            = NOW(),
                updated_at         = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$transaction_id, $booking['id']]);

        // Notify farmer
        $stmt = $pdo->prepare("
            INSERT INTO notifications
                (user_id, type, title, message, created_at)
            VALUES
                (?, 'payment', 'Payment Confirmed',
                 'Your payment has been confirmed. Your booking is now active.',
                 NOW())
        ");
        $stmt->execute([$booking['farmer_id']]);

        // Notify equipment owner
        $stmt = $pdo->prepare("
            INSERT INTO notifications
                (user_id, type, title, message, created_at)
            VALUES
                (?, 'booking', 'New Booking Confirmed',
                 'A farmer has confirmed payment for their booking.',
                 NOW())
        ");
        $stmt->execute([$booking['owner_id']]);

        error_log('Xentripay webhook: booking #' . $booking['id'] . ' payment confirmed');

    } elseif ($status === 'FAILED') {
        // Payment failed — update booking
        $stmt = $pdo->prepare("
            UPDATE bookings
            SET payment_status = 'failed',
                updated_at     = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$booking['id']]);

        // Notify farmer
        $stmt = $pdo->prepare("
            INSERT INTO notifications
                (user_id, type, title, message, created_at)
            VALUES
                (?, 'payment', 'Payment Failed',
                 'Your payment could not be processed. Please try again.',
                 NOW())
        ");
        $stmt->execute([$booking['farmer_id']]);

        error_log('Xentripay webhook: booking #' . $booking['id'] . ' payment failed');
    }

    http_response_code(200);
    echo json_encode(['message' => 'Webhook processed successfully']);

} catch (Exception $e) {
    error_log('Xentripay webhook error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Server error']);
}