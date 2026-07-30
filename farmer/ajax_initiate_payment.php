<?php
// ============================================================
// AJAX: Initiate a XentriPay mobile money collection
// ============================================================
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

header('Content-Type: application/json; charset=UTF-8');

$user = get_logged_in_user();
$pdo  = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request. Please refresh the page and try again.']);
    exit;
}

$booking_id = (int)($_POST['booking_id'] ?? 0);
$phone      = sanitize_input($_POST['phone'] ?? '');
$network    = sanitize_input($_POST['network'] ?? '');

// Fetch the booking
$stmt = $pdo->prepare("
    SELECT b.*, e.name AS equipment_name
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    WHERE b.id = ? AND b.farmer_id = ? AND b.payment_status = 'unpaid'
");
$stmt->execute([$booking_id, $user['id']]);
$booking = $stmt->fetch();

if (!$booking) {
    echo json_encode(['success' => false, 'message' => 'Booking not found or already paid.']);
    exit;
}

if (empty($phone)) {
    echo json_encode(['success' => false, 'message' => 'Please enter your mobile money phone number.']);
    exit;
}

if (empty($network)) {
    $network = xentripay_detect_network($phone);
}

// Generate and save payment reference
$payment_ref = xentripay_generate_reference($booking_id);

$stmt = $pdo->prepare("
    UPDATE bookings
    SET payment_reference = ?,
        payment_status    = 'pending',
        updated_at        = NOW()
    WHERE id = ?
");
$stmt->execute([$payment_ref, $booking_id]);

// ── REAL XENTRIPAY API CALL ──
$result = xentripay_collect([
    'amount'      => (int) $booking['total_amount'],
    'phone'       => $phone,
    'network'     => $network,
    'reference'   => $payment_ref,
    'description' => 'NTIZA booking ' . $booking['booking_ref'] . ' for ' . $booking['equipment_name'],
    'name'        => $user['full_name'],
    'email'       => $user['email'],
]);

if ($result['success']) {
    $stmt = $pdo->prepare("
        UPDATE bookings
        SET transaction_id = ?,
            updated_at     = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$result['refid'] ?? $result['transaction_id'], $booking_id]);

    echo json_encode([
        'success'    => true,
        'booking_id' => $booking_id,
        'booking_ref' => $booking['booking_ref'],
        'message'    => $result['message'] ?? 'Payment request sent.',
    ]);
    exit;
}

// Payment failed — reset status so the farmer can try again
$stmt = $pdo->prepare("
    UPDATE bookings
    SET payment_status = 'unpaid',
        updated_at     = NOW()
    WHERE id = ?
");
$stmt->execute([$booking_id]);

echo json_encode([
    'success' => false,
    'message' => $result['message'] ?? 'Payment initiation failed. Please try again.',
]);