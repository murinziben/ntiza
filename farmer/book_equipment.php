<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user   = get_logged_in_user();
$pdo    = get_db_connection();
$error  = '';

// Handle booking form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $equipment_id  = (int)($_POST['equipment_id']  ?? 0);
        $service_date  = sanitize_input($_POST['service_date']  ?? '');
        $service_time  = sanitize_input($_POST['service_time']  ?? '');
        $duration      = (float)($_POST['duration']    ?? 0);
        $district      = sanitize_input($_POST['district']      ?? '');
        $notes         = sanitize_input($_POST['notes']         ?? '');
        $agent_code    = sanitize_input($_POST['agent_code']    ?? '');

        if (!$equipment_id || empty($service_date) || $duration <= 0 || empty($district)) {
            $error = 'Please fill in all required fields.';
        } elseif (strtotime($service_date) < strtotime('today')) {
            $error = 'Service date cannot be in the past.';
        } else {
            // Verify equipment exists and is available
            $stmt = $pdo->prepare("SELECT id, name, pricing_unit, price_per_hour, price_per_hectare, status, owner_id FROM equipment WHERE id = ? AND status = 'available'");
            $stmt->execute([$equipment_id]);
            $equipment = $stmt->fetch();

            if (!$equipment) {
                $error = 'This equipment is not available for booking.';
            } else {
                // Calculate total amount
                $price     = $equipment['pricing_unit'] === 'hectare' ? $equipment['price_per_hectare'] : $equipment['price_per_hour'];
                $total     = $price * $duration;

                // Resolve agent if code provided
                $agent_id  = null;
                if (!empty($agent_code)) {
                    $stmt = $pdo->prepare("SELECT ap.user_id FROM agent_profiles ap WHERE ap.agent_code = ?");
                    $stmt->execute([$agent_code]);
                    $agent = $stmt->fetch();
                    if ($agent) {
                        $agent_id = $agent['user_id'];
                    }
                }

                try {
                    $pdo->beginTransaction();

                    $booking_ref = generate_booking_ref();

                    $stmt = $pdo->prepare("
                        INSERT INTO bookings
                            (booking_ref, booking_type, farmer_id, agent_id, equipment_id,
                             service_date, service_time, duration, district, notes, status, total_amount)
                        VALUES (?, 'equipment', ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
                    ");
                    $stmt->execute([
                        $booking_ref, $user['id'], $agent_id, $equipment_id,
                        $service_date, $service_time ?: null, $duration,
                        $district, $notes ?: null, $total
                    ]);
                    $booking_id = $pdo->lastInsertId();

                    log_booking_status($booking_id, null, 'pending', $user['id'], 'Booking submitted by farmer');

                    // Notify farmer
                    create_notification(
                        $user['id'],
                        'Booking Submitted',
                        'Your booking ' . $booking_ref . ' for ' . $equipment['name'] . ' has been submitted and is awaiting confirmation.',
                        'booking'
                    );

                    // Notify equipment owner
                    create_notification(
                        $equipment['owner_id'],
                        'New Booking Request',
                        'You have a new booking request ' . $booking_ref . ' from ' . $user['full_name'] . '.',
                        'booking'
                    );

                    $pdo->commit();
                    set_flash_message('success', 'Booking submitted successfully. Reference: ' . $booking_ref);
                    redirect(SITE_URL . '/farmer/my_bookings.php');

                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log('Booking error: ' . $e->getMessage());
                    $error = 'Booking submission failed. Please try again.';
                }
            }
        }
    }
}

// Fetch available equipment with filters
$search   = sanitize_input($_GET['search']   ?? '');
$district = sanitize_input($_GET['district'] ?? '');
$type     = sanitize_input($_GET['type']     ?? '');

$where    = ["e.status = 'available'"];
$params   = [];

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
                <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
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
                            <input type="text" name="search" class="form-control" placeholder="Search equipment by name or type..." value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="filter-grid">
                            <select name="district" class="form-control" onchange="this.form.submit()">
                                <option value="">All Locations</option>
                                <?php foreach ($districts as $d): ?>
                                    <option value="<?php echo htmlspecialchars($d, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $district === $d ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($d, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="type" class="form-control" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <?php foreach ($types as $t): ?>
                                    <option value="<?php echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $type === $t ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>
                            <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php" class="btn btn-outline">Clear</a>
                        </div>
                    </form>
                </div>
            </div>

            <?php if (empty($equipment_list)): ?>
                <div class="dash-card">
                    <div class="dash-empty">
                        <i class="fas fa-tractor"></i>
                        <p>No equipment available matching your search.</p>
                        <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php" class="btn btn-outline btn-sm">Clear Filters</a>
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
                                <img src="<?php echo htmlspecialchars($img, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                            </div>
                            <div class="equip-card-body">
                                <span class="equip-badge equip-badge-category"><?php echo htmlspecialchars($item['type'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <div class="equip-card-name"><?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="equip-card-meta"><i class="fas fa-location-dot"></i><?php echo htmlspecialchars($item['district'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="equip-card-meta"><i class="fas fa-tag"></i><span class="equip-card-price"><?php echo $price; ?></span></div>
                                <?php if ($item['description']): ?>
                                    <p style="font-size:12px;color:#6b7280;margin:8px 0;line-height:1.5;">
                                        <?php echo htmlspecialchars(substr($item['description'], 0, 80), ENT_QUOTES, 'UTF-8'); ?>...
                                    </p>
                                <?php endif; ?>
                                <button
                                    type="button"
                                    class="btn btn-primary btn-block btn-sm mt-1"
                                    onclick="openBookingModal(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo $price; ?>', '<?php echo $item['pricing_unit']; ?>')">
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

<!-- Booking Modal -->
<div id="bookingModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:500;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:16px;padding:32px;width:100%;max-width:520px;margin:20px;max-height:90vh;overflow-y:auto;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;">
            <h3 style="font-size:18px;font-weight:700;color:#111827;">Book Equipment</h3>
            <button onclick="closeBookingModal()" style="background:none;border:none;font-size:20px;color:#6b7280;cursor:pointer;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div id="modalEquipmentName" style="font-size:15px;font-weight:600;color:var(--green-600);margin-bottom:20px;padding:12px;background:#f0fdf4;border-radius:8px;"></div>

        <form method="POST" action="">
            <?php echo csrf_input_field(); ?>
            <input type="hidden" name="equipment_id" id="modalEquipmentId">

            <div class="form-group">
                <label class="form-label">Service Date <span>*</span></label>
                <input type="date" name="service_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Preferred Time</label>
                <input type="time" name="service_time" class="form-control">
            </div>

            <div class="form-group">
                <label class="form-label" id="durationLabel">Duration <span>*</span></label>
                <input type="number" name="duration" class="form-control" min="0.5" step="0.5" placeholder="e.g. 4" required>
                <p class="form-hint" id="durationHint"></p>
            </div>

            <div class="form-group">
                <label class="form-label">Service District <span>*</span></label>
                <input type="text" name="district" class="form-control" placeholder="e.g. Kigali" required>
            </div>

            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" rows="2" placeholder="Any special instructions or requirements..."></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Agent Code</label>
                <input type="text" name="agent_code" class="form-control" placeholder="Optional - enter if booked through an agent">
                <p class="form-hint">Leave blank if you are booking directly.</p>
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;">
                    <i class="fas fa-calendar-check"></i> Submit Booking
                </button>
                <button type="button" onclick="closeBookingModal()" class="btn btn-outline">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openBookingModal(id, name, price, unit) {
    document.getElementById('modalEquipmentId').value    = id;
    document.getElementById('modalEquipmentName').textContent = name + ' - ' + price;
    document.getElementById('durationLabel').textContent = unit === 'hectare' ? 'Hectares *' : 'Hours *';
    document.getElementById('durationHint').textContent  = unit === 'hectare' ? 'Enter the number of hectares to be serviced.' : 'Enter the number of hours required.';
    var modal = document.getElementById('bookingModal');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeBookingModal() {
    document.getElementById('bookingModal').style.display = 'none';
    document.body.style.overflow = '';
}

document.getElementById('bookingModal').addEventListener('click', function(e) {
    if (e.target === this) closeBookingModal();
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>