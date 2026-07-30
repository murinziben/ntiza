<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user  = get_logged_in_user();
$pdo   = get_db_connection();
$error = '';

// ── Handle payment initiation ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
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
            $error = 'Booking not found or already paid.';
        } elseif (empty($phone)) {
            $error = 'Please enter your mobile money phone number.';
        } else {
            // Auto detect network if not provided
            if (empty($network)) {
                $network = xentripay_detect_network($phone);
            }

            // Generate payment reference
            $payment_ref = xentripay_generate_reference($booking_id);

            // Save reference to booking
            $stmt = $pdo->prepare("
                UPDATE bookings
                SET payment_reference = ?,
                    payment_status    = 'pending',
                    updated_at        = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$payment_ref, $booking_id]);

            {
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
                    // Save transaction ID
                    $stmt = $pdo->prepare("
                        UPDATE bookings
                        SET transaction_id = ?,
                            updated_at     = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$result['refid'] ?? $result['transaction_id'], $booking_id]);

                    set_flash_message('success',
                        'Payment request sent! Please check your phone and approve the MTN/Airtel payment. Booking: ' . $booking['booking_ref']
                    );
                    redirect(SITE_URL . '/farmer/booking_detail.php?id=' . $booking_id);

                } else {
                    // Payment failed — reset status
                    $stmt = $pdo->prepare("
                        UPDATE bookings
                        SET payment_status = 'unpaid',
                            updated_at     = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$booking_id]);
                    $error = 'Payment failed: ' . $result['message'] . ' — ' . json_encode($result['data']);
                }
            }
        }
    }
}

// ── Handle booking form submission ───────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $equipment_id = (int)($_POST['equipment_id']  ?? 0);
        $service_date = sanitize_input($_POST['service_date']  ?? '');
        $service_time = sanitize_input($_POST['service_time']  ?? '');
        $duration     = (float)($_POST['duration']    ?? 0);
        $district     = sanitize_input($_POST['district']      ?? '');
        $notes        = sanitize_input($_POST['notes']         ?? '');
        $agent_code   = sanitize_input($_POST['agent_code']    ?? '');

        if (!$equipment_id || empty($service_date) || $duration <= 0 || empty($district)) {
            $error = 'Please fill in all required fields.';
        } elseif (strtotime($service_date) < strtotime('today')) {
            $error = 'Service date cannot be in the past.';
        } else {
            $stmt = $pdo->prepare("
                SELECT id, name, pricing_unit, price_per_hour,
                       price_per_hectare, status, owner_id
                FROM equipment
                WHERE id = ? AND status = 'available'
            ");
            $stmt->execute([$equipment_id]);
            $equipment = $stmt->fetch();

            if (!$equipment) {
                $error = 'This equipment is not available for booking.';
            } else {
                $price = $equipment['pricing_unit'] === 'hectare'
                    ? $equipment['price_per_hectare']
                    : $equipment['price_per_hour'];
                $total = $price * $duration;

                $agent_id = null;
                if (!empty($agent_code)) {
                    $stmt = $pdo->prepare("SELECT user_id FROM agent_profiles WHERE agent_code = ?");
                    $stmt->execute([$agent_code]);
                    $agent = $stmt->fetch();
                    if ($agent) $agent_id = $agent['user_id'];
                }

                try {
                    $pdo->beginTransaction();
                    $booking_ref = generate_booking_ref();

                    $stmt = $pdo->prepare("
                        INSERT INTO bookings
                            (booking_ref, booking_type, farmer_id, agent_id,
                             equipment_id, service_date, service_time, duration,
                             district, notes, status, payment_status, total_amount)
                        VALUES (?, 'equipment', ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'unpaid', ?)
                    ");
                    $stmt->execute([
                        $booking_ref, $user['id'], $agent_id, $equipment_id,
                        $service_date, $service_time ?: null, $duration,
                        $district, $notes ?: null, $total
                    ]);
                    $booking_id = $pdo->lastInsertId();

                    log_booking_status($booking_id, null, 'pending', $user['id'], 'Booking submitted by farmer');

                    create_notification(
                        $user['id'],
                        'Booking Submitted',
                        'Your booking ' . $booking_ref . ' has been submitted. Please complete payment.',
                        'booking'
                    );
                    create_notification(
                        $equipment['owner_id'],
                        'New Booking Request',
                        'New booking request ' . $booking_ref . ' from ' . $user['full_name'] . '.',
                        'booking'
                    );

                    $pdo->commit();

                    // Show payment modal after booking
                    $show_payment_modal = true;
                    $new_booking_id     = $booking_id;
                    $new_booking_ref    = $booking_ref;
                    $new_booking_total  = $total;
                    $new_equipment_name = $equipment['name'];

                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log('Booking error: ' . $e->getMessage());
                    $error = 'Booking submission failed. Please try again.';
                }
            }
        }
    }
}

// ── Fetch available equipment ─────────────────────────────────
$search   = sanitize_input($_GET['search']   ?? '');
$district = sanitize_input($_GET['district'] ?? '');
$type     = sanitize_input($_GET['type']     ?? '');

$where  = ["e.status = 'available'"];
$params = [];

if (!empty($search)) {
    $where[]  = '(e.name LIKE ? OR e.type LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (!empty($district)) {
    $where[]  = 'e.district = ?';
    $params[] = $district;
}
if (!empty($type)) {
    $where[]  = 'e.type = ?';
    $params[] = $type;
}

$where_sql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT e.id, e.name, e.type, e.district, e.pricing_unit,
           e.price_per_hour, e.price_per_hectare, e.photo, e.description
    FROM equipment e
    JOIN users u ON u.id = e.owner_id AND u.status = 'active'
    WHERE $where_sql
    ORDER BY e.created_at DESC
");
$stmt->execute($params);
$equipment_list = $stmt->fetchAll();

$stmt_districts = $pdo->query("SELECT DISTINCT district FROM equipment WHERE status = 'available' ORDER BY district");
$districts = $stmt_districts->fetchAll(PDO::FETCH_COLUMN);

$stmt_types = $pdo->query("SELECT DISTINCT type FROM equipment WHERE status = 'available' ORDER BY type");
$types = $stmt_types->fetchAll(PDO::FETCH_COLUMN);

$equipment_images = [
    'https://images.unsplash.com/photo-1639334189162-4b25b8aa4ca7?w=800&q=80',
    'https://images.unsplash.com/photo-1763101005003-3690b15960d7?w=800&q=80',
    'https://images.unsplash.com/photo-1689150396762-65ed008390cf?w=800&q=80',
    'https://images.unsplash.com/photo-1615811361523-6bd03d7748e7?w=800&q=80',
    'https://images.unsplash.com/photo-1655048408044-60c05c04a611?w=800&q=80',
    'https://images.unsplash.com/photo-1595702832736-0a4b7ef2b8ec?w=800&q=80',
];

$page_title = 'Book Equipment';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Equipment | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
</head>
<body>

<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php include 'includes/topbar.php'; ?>
        <div class="dashboard-content">

            <?php echo display_flash_message(); ?>
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="page-header">
                <h1>Book Equipment</h1>
                <p>Browse available machinery and submit a booking request.</p>
            </div>

            <!-- Search and Filters -->
            <div class="dash-card" style="margin-bottom:24px;">
                <div class="dash-card-body" style="padding:16px 20px;">
                    <form method="GET" action="">
                        <div class="search-input-wrap" style="margin-bottom:14px;">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" name="search" class="form-control"
                                placeholder="Search equipment by name or type..."
                                value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="filter-grid">
                            <select name="district" class="form-control" onchange="this.form.submit()">
                                <option value="">All Locations</option>
                                <?php foreach ($districts as $d): ?>
                                    <option value="<?php echo htmlspecialchars($d, ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $district === $d ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($d, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="type" class="form-control" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <?php foreach ($types as $t): ?>
                                    <option value="<?php echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $type === $t ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>
                            <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php"
                                class="btn btn-outline">Clear</a>
                        </div>
                    </form>
                </div>
            </div>

            <?php if (empty($equipment_list)): ?>
                <div class="dash-card">
                    <div class="dash-empty">
                        <i class="fas fa-tractor"></i>
                        <p>No equipment available matching your search.</p>
                        <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php"
                            class="btn btn-outline btn-sm">Clear Filters</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="card-grid-4" style="margin-bottom:0;">
                    <?php foreach ($equipment_list as $index => $item): ?>
                        <?php
                        $img = $item['photo']
                            ? SITE_URL . '/' . $item['photo']
                            : $equipment_images[$index % count($equipment_images)];
                        $price = $item['pricing_unit'] === 'hectare'
                            ? format_currency($item['price_per_hectare']) . '/ha'
                            : format_currency($item['price_per_hour']) . '/hr';
                        ?>
                        <div class="equip-card">
                            <div class="equip-card-img equip-card-img-ratio">
                                <img src="<?php echo htmlspecialchars($img, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    loading="lazy">
                            </div>
                            <div class="equip-card-body">
                                <span class="equip-badge equip-badge-category">
                                    <?php echo htmlspecialchars($item['type'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <div class="equip-card-name">
                                    <?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div class="equip-card-meta">
                                    <i class="fas fa-location-dot"></i>
                                    <?php echo htmlspecialchars($item['district'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div class="equip-card-meta">
                                    <i class="fas fa-tag"></i>
                                    <span class="equip-card-price"><?php echo $price; ?></span>
                                </div>
                                <?php if ($item['description']): ?>
                                    <p style="font-size:12px;color:#6b7280;margin:8px 0;line-height:1.5;">
                                        <?php echo htmlspecialchars(substr($item['description'], 0, 80), ENT_QUOTES, 'UTF-8'); ?>...
                                    </p>
                                <?php endif; ?>
                                <button type="button"
                                    class="btn btn-primary btn-block btn-sm mt-1"
                                    onclick="openBookingModalFromButton(this)"
                                    data-equipment-id="<?php echo (int) $item['id']; ?>"
                                    data-equipment-name="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-equipment-price="<?php echo htmlspecialchars($price, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-pricing-unit="<?php echo htmlspecialchars($item['pricing_unit'], ENT_QUOTES, 'UTF-8'); ?>">
                                    Book Now
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<!-- ══════════ BOOKING MODAL ══════════ -->
<div id="bookingModal" style="display:none;position:fixed;inset:0;
    background:rgba(0,0,0,0.5);z-index:500;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:16px;padding:32px;width:100%;
        max-width:520px;margin:20px;max-height:90vh;overflow-y:auto;">
        <div style="display:flex;justify-content:space-between;align-items:center;
            margin-bottom:24px;">
            <h3 style="font-size:18px;font-weight:700;color:#111827;">Book Equipment</h3>
            <button onclick="closeBookingModal()"
                style="background:none;border:none;font-size:20px;color:#6b7280;cursor:pointer;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div id="modalEquipmentName"
            style="font-size:15px;font-weight:600;color:var(--green-600);
            margin-bottom:20px;padding:12px;background:#f0fdf4;border-radius:8px;">
        </div>

        <form method="POST" action="">
            <?php echo csrf_input_field(); ?>
            <input type="hidden" name="equipment_id" id="modalEquipmentId">

            <div class="form-group">
                <label class="form-label">Service Date <span>*</span></label>
                <input type="date" name="service_date" class="form-control"
                    min="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Preferred Time</label>
                <input type="time" name="service_time" class="form-control">
            </div>

            <div class="form-group">
                <label class="form-label" id="durationLabel">Duration <span>*</span></label>
                <input type="number" name="duration" class="form-control"
                    min="0.5" step="0.5" placeholder="e.g. 4" required
                    oninput="updateTotal(this.value)">
                <p class="form-hint" id="durationHint"></p>
            </div>

            <!-- Total amount preview -->
            <div id="totalPreview" style="display:none;background:#f0fdf4;
                border:1px solid #bbf7d0;border-radius:8px;padding:12px;
                margin-bottom:16px;font-size:14px;color:#15803d;">
                <i class="fas fa-calculator"></i>
                Total: <strong id="totalAmount"></strong>
            </div>

            <div class="form-group">
                <label class="form-label">Service District <span>*</span></label>
                <input type="text" name="district" class="form-control"
                    placeholder="e.g. Kigali" required>
            </div>

            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" rows="2"
                    placeholder="Any special instructions or requirements..."></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Agent Code</label>
                <input type="text" name="agent_code" class="form-control"
                    placeholder="Optional - enter if booked through an agent">
                <p class="form-hint">Leave blank if you are booking directly.</p>
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;">
                    <i class="fas fa-calendar-check"></i> Continue to Payment
                </button>
                <button type="button" onclick="closeBookingModal()"
                    class="btn btn-outline">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════ PAYMENT MODAL ══════════ -->
<div id="paymentModal" style="display:<?php echo isset($show_payment_modal) ? 'flex' : 'none'; ?>;
    position:fixed;inset:0;background:rgba(0,0,0,0.6);
    z-index:600;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:20px;width:100%;
        max-width:500px;margin:20px;overflow:hidden;position:relative;">

        <!-- Close button -->
        <button type="button" onclick="closePaymentModal()"
            style="position:absolute;top:16px;right:16px;z-index:10;
            width:32px;height:32px;border-radius:50%;border:none;
            background:rgba(255,255,255,0.15);color:#fff;cursor:pointer;
            display:flex;align-items:center;justify-content:center;
            font-size:14px;">
            <i class="fas fa-times"></i>
        </button>

        <!-- Modal header -->
        <div style="background:linear-gradient(135deg,#0a1a0a,#1a3a1a);
            padding:28px 28px 24px;text-align:center;">
            <div style="width:52px;height:52px;background:rgba(22,163,74,0.2);
                border:1px solid rgba(22,163,74,0.4);border-radius:50%;
                display:flex;align-items:center;justify-content:center;
                margin:0 auto 12px;">
                <i class="fas fa-lock" style="font-size:20px;color:#4ade80;"></i>
            </div>
            <h3 style="font-size:18px;font-weight:700;color:#fff;margin-bottom:4px;">
                Complete Payment
            </h3>
            <p style="font-size:13px;color:rgba(255,255,255,0.6);">
                Choose your preferred payment method
            </p>
        </div>

        <?php if (isset($show_payment_modal)): ?>
        <div style="padding:24px 28px;max-height:70vh;overflow-y:auto;">

            <div id="paymentStepContent">

            <!-- Booking summary -->
            <div style="background:#f9fafb;border:1px solid #e5e7eb;
                border-radius:12px;padding:16px;margin-bottom:24px;">
                <div style="display:flex;justify-content:space-between;
                    align-items:center;margin-bottom:10px;">
                    <div>
                        <div style="font-size:11px;color:#9ca3af;margin-bottom:2px;">
                            Booking reference
                        </div>
                        <div style="font-size:13px;font-weight:700;color:#111827;">
                            <?php echo $new_booking_ref; ?>
                        </div>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-size:11px;color:#9ca3af;margin-bottom:2px;">
                            Total amount
                        </div>
                        <div style="font-size:20px;font-weight:700;color:#16a34a;">
                            <?php echo format_currency($new_booking_total); ?>
                        </div>
                    </div>
                </div>
                <div style="padding-top:10px;border-top:1px solid #e5e7eb;
                    font-size:12px;color:#6b7280;">
                    <i class="fas fa-tractor" style="color:#16a34a;margin-right:4px;"></i>
                    <?php echo htmlspecialchars($new_equipment_name, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>

            <!-- Payment method tabs -->
            <div style="margin-bottom:20px;">
                <p style="font-size:12px;font-weight:600;color:#374151;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:10px;">
                    Select payment method
                </p>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">

                    <!-- MTN -->
                    <div onclick="selectMethod('mtn')" id="method-mtn"
                        style="border:2px solid #e5e7eb;border-radius:10px;
                        padding:12px 8px;text-align:center;cursor:pointer;
                        transition:all 0.2s;">
                        <div class="pay-method-logo" id="logo-mtn">
                            <img src="<?php echo ASSETS_URL; ?>/images/mtn-logo.jpg"
                                alt="MTN MoMo"
                                onerror="this.closest('.pay-method-logo').innerHTML='<i class=\'fas fa-mobile-alt\' style=\'color:#d97706;font-size:16px;\'></i>'; this.closest('.pay-method-logo').style.background='#fef3c7';">
                        </div>
                        <div style="font-size:12px;font-weight:700;color:#111827;">
                            MTN MoMo
                        </div>
                        <div style="font-size:10px;color:#9ca3af;margin-top:2px;">
                            078 / 079
                        </div>
                    </div>

                    <!-- Airtel -->
                    <div onclick="selectMethod('airtel')" id="method-airtel"
                        style="border:2px solid #e5e7eb;border-radius:10px;
                        padding:12px 8px;text-align:center;cursor:pointer;
                        transition:all 0.2s;">
                        <div class="pay-method-logo" id="logo-airtel">
                            <img src="<?php echo ASSETS_URL; ?>/images/airtel-logo.jpg"
                                alt="Airtel Money"
                                onerror="this.closest('.pay-method-logo').innerHTML='<i class=\'fas fa-mobile-alt\' style=\'color:#dc2626;font-size:16px;\'></i>'; this.closest('.pay-method-logo').style.background='#fee2e2';">
                        </div>
                        <div style="font-size:12px;font-weight:700;color:#111827;">
                            Airtel Money
                        </div>
                        <div style="font-size:10px;color:#9ca3af;margin-top:2px;">
                            072 / 073
                        </div>
                    </div>

                    <!-- Card -->
                    <div onclick="selectMethod('card')" id="method-card"
                        style="border:2px solid #e5e7eb;border-radius:10px;
                        padding:12px 8px;text-align:center;cursor:pointer;
                        transition:all 0.2s;">
                        <div style="width:36px;height:36px;background:#dbeafe;
                            border-radius:8px;display:flex;align-items:center;
                            justify-content:center;margin:0 auto 6px;">
                            <i class="fas fa-credit-card"
                                style="color:#2563eb;font-size:16px;"></i>
                        </div>
                        <div style="font-size:12px;font-weight:700;color:#111827;">
                            Card
                        </div>
                        <div style="font-size:10px;color:#9ca3af;margin-top:2px;">
                            Visa / MC
                        </div>
                    </div>
                </div>
            </div>

            <form method="POST" action="" id="paymentForm">
                <?php echo csrf_input_field(); ?>
                <input type="hidden" name="action" value="pay">
                <input type="hidden" name="booking_id"
                    value="<?php echo $new_booking_id; ?>">
                <input type="hidden" name="network" id="networkInput">

                <!-- MTN fields -->
                <div id="fields-mtn" style="display:none;">
                    <div class="form-group">
                        <label class="form-label">
                            MTN Mobile Money Number
                            <span style="color:#dc2626;">*</span>
                        </label>
                        <div style="position:relative;">
                            <div style="position:absolute;left:12px;top:50%;
                                transform:translateY(-50%);
                                font-size:12px;font-weight:600;color:#d97706;">
                                +250
                            </div>
                            <input type="tel" id="phone-mtn"
                                class="form-control"
                                style="padding-left:52px;"
                                placeholder="788 123 456">
                        </div>
                        <p class="form-hint">Enter your MTN number starting with 078 or 079</p>
                    </div>
                    <div style="background:#fffbeb;border:1px solid #fde68a;
                        border-radius:8px;padding:12px;font-size:12px;
                        color:#92400e;display:flex;align-items:flex-start;gap:8px;
                        margin-bottom:4px;">
                        <i class="fas fa-info-circle" style="margin-top:1px;flex-shrink:0;"></i>
                        <span>You will receive a push notification on your MTN phone to approve this payment.</span>
                    </div>
                </div>

                <!-- Airtel fields -->
                <div id="fields-airtel" style="display:none;">
                    <div class="form-group">
                        <label class="form-label">
                            Airtel Money Number
                            <span style="color:#dc2626;">*</span>
                        </label>
                        <div style="position:relative;">
                            <div style="position:absolute;left:12px;top:50%;
                                transform:translateY(-50%);
                                font-size:12px;font-weight:600;color:#dc2626;">
                                +250
                            </div>
                            <input type="tel" id="phone-airtel"
                                class="form-control"
                                style="padding-left:52px;"
                                placeholder="728 123 456">
                        </div>
                        <p class="form-hint">Enter your Airtel number starting with 072 or 073</p>
                    </div>
                    <div style="background:#fef2f2;border:1px solid #fecaca;
                        border-radius:8px;padding:12px;font-size:12px;
                        color:#991b1b;display:flex;align-items:flex-start;gap:8px;
                        margin-bottom:4px;">
                        <i class="fas fa-info-circle" style="margin-top:1px;flex-shrink:0;"></i>
                        <span>You will receive a push notification on your Airtel phone to approve this payment.</span>
                    </div>
                </div>

                <!-- Card fields -->
                <div id="fields-card" style="display:none;">
                    <div style="background:#f0f9ff;border:1px solid #bae6fd;
                        border-radius:8px;padding:14px;text-align:center;
                        margin-bottom:4px;">
                        <i class="fas fa-credit-card"
                            style="font-size:24px;color:#0284c7;margin-bottom:8px;display:block;"></i>
                        <p style="font-size:13px;color:#0369a1;font-weight:500;
                            margin-bottom:4px;">Card payment coming soon</p>
                        <p style="font-size:12px;color:#6b7280;">
                            Please use Mobile Money for now.
                            Card payments will be available shortly.
                        </p>
                    </div>
                </div>

                

                <!-- Pay button -->
                <div id="payBtnWrap" style="display:none;margin-top:16px;">
                    <button type="submit" id="payBtn"
                        class="btn btn-primary btn-block"
                        style="padding:14px;font-size:15px;font-weight:700;
                        border-radius:10px;">
                        <i class="fas fa-lock"></i>
                        Pay <?php echo format_currency($new_booking_total); ?> Now
                    </button>
                </div>

                <!-- Pay later link -->
                <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php"
                    style="display:block;text-align:center;margin-top:14px;
                    font-size:13px;color:#9ca3af;text-decoration:underline;">
                    Pay later from My Bookings
                </a>
            </form>

            </div>
            <!-- /paymentStepContent -->

            <!-- Confirming payment — replaces the form above while processing -->
            <div id="pcmStepContent" style="display:none;">
                <!-- Waiting -->
                <div class="pcm-state pcm-state-waiting">
                    <div class="pcm-spinner"></div>
                    <div class="pcm-title">Confirming Payment&hellip;</div>
                    <div class="pcm-subtitle">Check your phone to approve.</div>
                    <div class="pcm-ussd-box">
                        <div class="pcm-ussd-code">*182*7*1#</div>
                        <div class="pcm-ussd-hint">Didn't get the prompt? Dial this.</div>
                    </div>
                    <span class="pcm-cancel-link" id="pcmCancelLink">Cancel</span>
                </div>

                <!-- Success -->
                <div class="pcm-state pcm-state-success" style="display:none;">
                    <div class="pcm-icon-static success"><i class="fas fa-check"></i></div>
                    <div class="pcm-title">Payment Confirmed</div>
                    <div class="pcm-subtitle" id="pcmSuccessText">Your booking is now active.</div>
                    <div class="pcm-actions">
                        <button type="button" class="btn btn-primary" id="pcmViewBookingBtn">
                            <i class="fas fa-arrow-right"></i> View Booking
                        </button>
                    </div>
                </div>

                <!-- Failed -->
                <div class="pcm-state pcm-state-failed" style="display:none;">
                    <div class="pcm-icon-static failed"><i class="fas fa-xmark"></i></div>
                    <div class="pcm-title">Payment Not Approved</div>
                    <div class="pcm-subtitle">The mobile money request was not approved in time or was declined. No funds were deducted.</div>
                    <div class="pcm-actions">
                        <button type="button" class="btn btn-outline" id="pcmCloseFailedBtn">Close</button>
                    </div>
                </div>

                <!-- Error (initiation failed before any USSD prompt) -->
                <div class="pcm-state pcm-state-error" style="display:none;">
                    <div class="pcm-icon-static failed"><i class="fas fa-triangle-exclamation"></i></div>
                    <div class="pcm-title">Could Not Start Payment</div>
                    <div class="pcm-error-box" id="pcmErrorText"></div>
                    <div class="pcm-actions">
                        <button type="button" class="btn btn-outline" id="pcmCloseErrorBtn">Close</button>
                    </div>
                </div>
            </div>

        </div>
        <?php endif; ?>
    </div>
</div>

<canvas id="pcmConfettiCanvas" style="position:fixed;inset:0;pointer-events:none;z-index:20000;display:none;"></canvas>

<script>
<?php $pay_btn_amount = isset($new_booking_total) ? format_currency($new_booking_total) : ''; ?>
// ── Booking modal ──
var currentPrice     = 0;
var currentPriceUnit = 'hour';

function openBookingModal(id, name, price, unit) {
    document.getElementById('modalEquipmentId').value       = id;
    document.getElementById('modalEquipmentName').textContent = name + ' — ' + price;
    document.getElementById('durationLabel').textContent    = unit === 'hectare' ? 'Hectares *' : 'Hours *';
    document.getElementById('durationHint').textContent     = unit === 'hectare'
        ? 'Enter the number of hectares to be serviced.'
        : 'Enter the number of hours required.';

    // Extract numeric price
    var priceNum = parseFloat(price.replace(/[^0-9.]/g, ''));
    currentPrice     = isNaN(priceNum) ? 0 : priceNum;
    currentPriceUnit = unit;

    document.getElementById('totalPreview').style.display = 'none';
    document.getElementById('bookingModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function openBookingModalFromButton(btn) {
    openBookingModal(
        parseInt(btn.dataset.equipmentId, 10),
        btn.dataset.equipmentName,
        btn.dataset.equipmentPrice,
        btn.dataset.pricingUnit
    );
}

function closeBookingModal() {
    document.getElementById('bookingModal').style.display = 'none';
    document.body.style.overflow = '';
}

function closePaymentModal() {
    window.location.href = '<?php echo SITE_URL; ?>/farmer/my_bookings.php';
}

function updateTotal(val) {
    var duration = parseFloat(val);
    if (duration > 0 && currentPrice > 0) {
        var total = duration * currentPrice;
        document.getElementById('totalAmount').textContent =
            'RWF ' + total.toLocaleString() +
            ' (' + duration + ' ' + (currentPriceUnit === 'hectare' ? 'ha' : 'hrs') +
            ' × RWF ' + currentPrice.toLocaleString() + ')';
        document.getElementById('totalPreview').style.display = 'block';
    } else {
        document.getElementById('totalPreview').style.display = 'none';
    }
}

document.getElementById('bookingModal').addEventListener('click', function(e) {
    if (e.target === this) closeBookingModal();
});

// ── Network detection ──
function detectNetwork(phone) {
    var clean  = phone.replace(/\D/g, '');
    var prefix = clean.substring(0, 3);
    var badge  = document.getElementById('networkBadge');
    var label  = document.getElementById('networkLabel');
    var input  = document.getElementById('networkInput');

    if (['078', '079'].includes(prefix) || clean.startsWith('25078') || clean.startsWith('25079')) {
        badge.style.display = 'block';
        label.innerHTML  = '<i class="fas fa-signal"></i> MTN Mobile Money detected';
        label.style.background = '#fef3c7';
        label.style.color      = '#92400e';
        input.value = 'MTN';
    } else if (['072', '073'].includes(prefix) || clean.startsWith('25072') || clean.startsWith('25073')) {
        badge.style.display = 'block';
        label.innerHTML  = '<i class="fas fa-signal"></i> Airtel Money detected';
        label.style.background = '#dbeafe';
        label.style.color      = '#1e40af';
        input.value = 'AIRTEL';
    } else {
        badge.style.display = 'none';
        input.value = '';
    }
}

// ── Payment method selection ──
var selectedMethod = null;

function selectMethod(method) {
    selectedMethod = method;

    // Reset all tabs
    ['mtn','airtel','card'].forEach(function(m) {
        var el = document.getElementById('method-' + m);
        if (el) {
            el.style.borderColor = '#e5e7eb';
            el.style.background  = '#fff';
        }
        var fields = document.getElementById('fields-' + m);
        if (fields) fields.style.display = 'none';
    });

    // Highlight selected
    var selected = document.getElementById('method-' + method);
    if (selected) {
        selected.style.borderColor = '#16a34a';
        selected.style.background  = '#f0fdf4';
    }

    // Show fields
    var fields = document.getElementById('fields-' + method);
    if (fields) fields.style.display = 'block';

    // Set network value
    var networkInput = document.getElementById('networkInput');
    if (method === 'mtn')    networkInput.value = 'MTN';
    if (method === 'airtel') networkInput.value = 'AIRTEL';
    if (method === 'card')   networkInput.value = 'CARD';

    // Show/hide pay button
    var payWrap = document.getElementById('payBtnWrap');
    if (method === 'card') {
        payWrap.style.display = 'none';
    } else {
        payWrap.style.display = 'block';
    }
}

// ── Handle form submit (AJAX — no page reload) ──
var pcmAttempt   = 0;
var pcmMaxAttempts = 24; // ~2 minutes at 5s intervals
var pcmPollTimer = null;
var pcmBookingId = null;

function pcmShowState(state) {
    document.querySelectorAll('.pcm-state').forEach(function(el) { el.style.display = 'none'; });
    var target = document.querySelector('.pcm-state-' + state);
    if (target) target.style.display = 'block';
}

function pcmFireConfetti() {
    var canvas = document.getElementById('pcmConfettiCanvas');
    if (!canvas) return;

    var ctx = canvas.getContext('2d');
    canvas.width  = window.innerWidth;
    canvas.height = window.innerHeight;
    canvas.style.display = 'block';

    var colors = ['#16a34a', '#22c55e', '#facc15', '#3b82f6', '#f97316'];
    var pieces = [];
    var count  = 140;

    for (var i = 0; i < count; i++) {
        pieces.push({
            x: Math.random() * canvas.width,
            y: -20 - Math.random() * canvas.height * 0.4,
            w: 6 + Math.random() * 6,
            h: 8 + Math.random() * 8,
            color: colors[Math.floor(Math.random() * colors.length)],
            speedY: 2.5 + Math.random() * 3,
            speedX: (Math.random() - 0.5) * 2.5,
            rotation: Math.random() * 360,
            rotationSpeed: (Math.random() - 0.5) * 12
        });
    }

    var start    = Date.now();
    var duration = 2600;

    function frame() {
        var elapsed = Date.now() - start;
        ctx.clearRect(0, 0, canvas.width, canvas.height);

        pieces.forEach(function(p) {
            p.y += p.speedY;
            p.x += p.speedX;
            p.rotation += p.rotationSpeed;

            ctx.save();
            ctx.translate(p.x, p.y);
            ctx.rotate(p.rotation * Math.PI / 180);
            ctx.fillStyle = p.color;
            ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
            ctx.restore();
        });

        if (elapsed < duration) {
            requestAnimationFrame(frame);
        } else {
            canvas.style.display = 'none';
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
    }

    requestAnimationFrame(frame);
}

function pcmOpen() {
    document.getElementById('paymentStepContent').style.display = 'none';
    document.getElementById('pcmStepContent').style.display = 'block';
    pcmShowState('waiting');
}

function pcmClose() {
    document.getElementById('pcmStepContent').style.display = 'none';
    document.getElementById('paymentStepContent').style.display = 'block';
    clearTimeout(pcmPollTimer);
}

function pcmShowError(message) {
    document.getElementById('pcmErrorText').textContent = message;
    document.getElementById('paymentStepContent').style.display = 'none';
    document.getElementById('pcmStepContent').style.display = 'block';
    pcmShowState('error');
}

function pcmPoll() {
    pcmAttempt++;

    fetch('<?php echo SITE_URL; ?>/farmer/ajax_check_payment.php?booking_id=' + pcmBookingId)
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (data.status === 'paid') {
                pcmShowState('success');
                pcmFireConfetti();
                return;
            }
            if (data.status === 'failed') {
                pcmShowState('failed');
                return;
            }
            if (pcmAttempt < pcmMaxAttempts) {
                pcmPollTimer = setTimeout(pcmPoll, 5000);
            } else {
                pcmShowState('failed');
            }
        })
        .catch(function() {
            if (pcmAttempt < pcmMaxAttempts) {
                pcmPollTimer = setTimeout(pcmPoll, 5000);
            }
        });
}

document.getElementById('pcmCancelLink').addEventListener('click', pcmClose);
document.getElementById('pcmCloseFailedBtn').addEventListener('click', pcmClose);
document.getElementById('pcmCloseErrorBtn').addEventListener('click', pcmClose);
document.getElementById('pcmViewBookingBtn').addEventListener('click', function() {
    window.location.href = '<?php echo SITE_URL; ?>/farmer/booking_detail.php?id=' + pcmBookingId;
});

var paymentFormEl = document.getElementById('paymentForm');
if (paymentFormEl) {
    paymentFormEl.addEventListener('submit', function(e) {
        e.preventDefault();

        if (!selectedMethod) {
            alert('Please select a payment method first.');
            return;
        }

        if (selectedMethod === 'card') {
            alert('Card payment is not available yet. Please use Mobile Money.');
            return;
        }

        var phoneEl = document.getElementById('phone-' + selectedMethod);
        if (!phoneEl || phoneEl.value.trim() === '') {
            alert('Please enter your mobile money phone number.');
            return;
        }

        var clean = phoneEl.value.replace(/\D/g, '');
        if (clean.length < 9) {
            alert('Please enter a valid phone number with at least 9 digits.');
            return;
        }

        // Make sure phone input has the name=phone
        phoneEl.setAttribute('name', 'phone');

        var btn = document.getElementById('payBtn');
        btn.disabled  = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending payment request...';

        var formData = new FormData(this);

        fetch('<?php echo SITE_URL; ?>/farmer/ajax_initiate_payment.php', {
            method: 'POST',
            body: formData
        })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btn.disabled  = false;
                btn.innerHTML = '<i class="fas fa-lock"></i> Pay <?php echo $pay_btn_amount; ?> Now';

                if (data.success) {
                    pcmBookingId = data.booking_id;
                    pcmAttempt   = 0;
                    pcmOpen();
                    pcmPollTimer = setTimeout(pcmPoll, 5000);
                } else {
                    pcmShowError(data.message || 'Something went wrong. Please try again.');
                }
            })
            .catch(function() {
                btn.disabled  = false;
                btn.innerHTML = '<i class="fas fa-lock"></i> Pay <?php echo $pay_btn_amount; ?> Now';
                pcmShowError('Network error. Please check your connection and try again.');
            });
    });
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>