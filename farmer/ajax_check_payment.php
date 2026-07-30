<?php
// ============================================================
// AJAX: Check XentriPay collection status for a booking
// Called by JS polling while a payment is pending. XentriPay's
// API has no webhook, so we poll their "check status by refid"
// endpoint (docs section 3.9) instead.
//
// IMPORTANT: XentriPay's status endpoint must be queried using
// THEIR refid (the one they returned when the payment was
// initiated), not our own internally generated reference. We
// store XentriPay's refid in `transaction_id`.
// ============================================================
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

header('Content-Type: application/json; charset=UTF-8');

$user       = get_logged_in_user();
$pdo        = get_db_connection();
$booking_id = (int)($_GET['booking_id'] ?? 0);

if (!$booking_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing booking_id']);
    exit;
}

// Fetch the booking — only allow the owning farmer to poll it
$stmt = $pdo->prepare("
    SELECT id, farmer_id, status, payment_status, payment_reference, transaction_id
    FROM bookings
    WHERE id = ? AND farmer_id = ?
    LIMIT 1
");
$stmt->execute([$booking_id, $user['id']]);
$booking = $stmt->fetch();

if (!$booking) {
    http_response_code(404);
    echo json_encode(['error' => 'Booking not found']);
    exit;
}

// Already resolved — nothing to poll
if ($booking['payment_status'] === 'paid') {
    echo json_encode(['status' => 'paid']);
    exit;
}
if ($booking['payment_status'] === 'failed') {
    echo json_encode(['status' => 'failed']);
    exit;
}
if (empty($booking['transaction_id'])) {
    // XentriPay hasn't given us a refid yet — nothing to check
    echo json_encode(['status' => 'pending', 'note' => 'no_refid_yet']);
    exit;
}

// Ask XentriPay for the latest status — using THEIR refid
$result = xentripay_check_status($booking['transaction_id']);

if (!$result['success']) {
    // Could not reach XentriPay this time — front-end should just retry later
    echo json_encode(['status' => 'pending', 'note' => 'status_check_unavailable']);
    exit;
}

if ($result['paid']) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            UPDATE bookings
            SET status         = 'paid',
                payment_status = 'paid',
                paid_at        = NOW(),
                updated_at     = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$booking_id]);

        log_booking_status($booking_id, $booking['status'], 'paid', $user['id'], 'Payment confirmed via XentriPay');

        create_notification($user['id'], 'Payment Confirmed', 'Your payment was received. Your booking is now paid and active.', 'payment');

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('ajax_check_payment: failed to update booking #' . $booking_id . ' — ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Could not update booking']);
        exit;
    }

    echo json_encode(['status' => 'paid']);
    exit;
}

if ($result['status'] === 'FAILED') {
    $stmt = $pdo->prepare("
        UPDATE bookings
        SET payment_status = 'failed', updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$booking_id]);

    echo json_encode(['status' => 'failed']);
    exit;
}

// Still pending on XentriPay's side
echo json_encode(['status' => 'pending']);