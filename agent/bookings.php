<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_AGENT);

$user  = get_logged_in_user();
$pdo   = get_db_connection();
$error = '';

// Fetch agent profile
$stmt = $pdo->prepare('
    SELECT agent_code, district FROM agent_profiles WHERE user_id = ?
');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

// Pre-select farmer if coming from farmers page
$preselected_farmer = (int)($_GET['farmer_id'] ?? 0);

// Handle booking submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $farmer_id    = (int)($_POST['farmer_id']    ?? 0);
        $booking_type = sanitize_input($_POST['booking_type'] ?? '');
        $service_id   = (int)($_POST['service_id']   ?? 0);
        $service_date = sanitize_input($_POST['service_date'] ?? '');
        $service_time = sanitize_input($_POST['service_time'] ?? '');
        $duration     = (float)($_POST['duration']   ?? 0);
        $district     = sanitize_input($_POST['district']     ?? '');
        $notes        = sanitize_input($_POST['notes']        ?? '');

        if (!$farmer_id || !in_array($booking_type, ['equipment', 'expert'])
            || !$service_id || empty($service_date) || $duration <= 0
            || empty($district)) {
            $error = 'Please fill in all required fields.';
        } elseif (strtotime($service_date) < strtotime('today')) {
            $error = 'Service date cannot be in the past.';
        } else {
            // Verify farmer exists
            $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = ? AND role = 'farmer'");
            $stmt->execute([$farmer_id]);
            $farmer = $stmt->fetch();

            if (!$farmer) {
                $error = 'Farmer not found.';
            } else {
                $total_amount = 0;
                $equip_id     = null;
                $expert_id    = null;

                if ($booking_type === 'equipment') {
                    $stmt = $pdo->prepare("
                        SELECT id, name, pricing_unit, price_per_hour, price_per_hectare, owner_id
                        FROM equipment WHERE id = ? AND status = 'available'
                    ");
                    $stmt->execute([$service_id]);
                    $service = $stmt->fetch();

                    if (!$service) {
                        $error = 'Selected equipment is not available.';
                    } else {
                        $price        = $service['pricing_unit'] === 'hectare'
                            ? $service['price_per_hectare']
                            : $service['price_per_hour'];
                        $total_amount = $price * $duration;
                        $equip_id     = $service_id;
                    }
                } else {
                    $stmt = $pdo->prepare("
                        SELECT u.id, u.full_name, ep.hourly_rate
                        FROM users u
                        JOIN expert_profiles ep ON ep.user_id = u.id
                        WHERE u.id = ? AND u.status = 'active' AND ep.is_available = 1
                    ");
                    $stmt->execute([$service_id]);
                    $service = $stmt->fetch();

                    if (!$service) {
                        $error = 'Selected expert is not available.';
                    } else {
                        $total_amount = ($service['hourly_rate'] ?? 0) * $duration;
                        $expert_id    = $service_id;
                    }
                }

                if (empty($error) && $service) {
                    try {
                        $pdo->beginTransaction();

                        $booking_ref = generate_booking_ref();

                        $stmt = $pdo->prepare("
                            INSERT INTO bookings
                                (booking_ref, booking_type, farmer_id, agent_id,
                                 equipment_id, expert_id, service_date, service_time,
                                 duration, district, notes, status, total_amount)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
                        ");
                        $stmt->execute([
                            $booking_ref, $booking_type, $farmer_id, $user['id'],
                            $equip_id, $expert_id, $service_date,
                            $service_time ?: null, $duration,
                            $district, $notes ?: null, $total_amount
                        ]);
                        $booking_id = $pdo->lastInsertId();

                        log_booking_status(
                            $booking_id, null, 'pending', $user['id'],
                            'Booking submitted by agent ' . ($profile['agent_code'] ?? '')
                        );

                        // Notify farmer
                        create_notification(
                            $farmer_id,
                            'Booking Submitted on Your Behalf',
                            'Your booking agent ' . $user['full_name'] .
                            ' has submitted booking ' . $booking_ref . ' for you.',
                            'booking'
                        );

                        // Notify owner or expert
                        if ($booking_type === 'equipment' && isset($service['owner_id'])) {
                            create_notification(
                                $service['owner_id'],
                                'New Booking Request',
                                'New booking ' . $booking_ref . ' for ' .
                                $service['name'] . ' submitted via agent.',
                                'booking'
                            );
                        }

                        $pdo->commit();

                        set_flash_message(
                            'success',
                            'Booking submitted successfully. Reference: ' . $booking_ref .
                            '. Your agent code has been attached.'
                        );
                        redirect(SITE_URL . '/agent/my_bookings.php');

                    } catch (Exception $e) {
                        $pdo->rollBack();
                        error_log('Agent booking error: ' . $e->getMessage());
                        $error = 'Booking failed. Please try again.';
                    }
                }
            }
        }
    }
}

// Fetch farmers in agent's district
$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.phone, fp.district
    FROM users u
    JOIN farmer_profiles fp ON fp.user_id = u.id
    WHERE u.role = 'farmer' AND u.status = 'active'
      AND fp.district = ?
    ORDER BY u.full_name
");
$stmt->execute([$profile['district'] ?? '']);
$farmers = $stmt->fetchAll();

// Fetch available equipment
$stmt = $pdo->query("
    SELECT e.id, e.name, e.type, e.district,
           e.pricing_unit, e.price_per_hour, e.price_per_hectare
    FROM equipment e
    JOIN users u ON u.id = e.owner_id
    WHERE e.status = 'available' AND u.status = 'active'
    ORDER BY e.name
");
$equipment_list = $stmt->fetchAll();

// Fetch available experts
$stmt = $pdo->query("
    SELECT u.id, u.full_name, ep.specialization, ep.hourly_rate, ep.district
    FROM users u
    JOIN expert_profiles ep ON ep.user_id = u.id
    WHERE u.status = 'active' AND ep.is_available = 1
    ORDER BY u.full_name
");
$experts = $stmt->fetchAll();

$page_title = 'Submit Booking';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Booking | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>Submit a Booking</h1>
                <p>
                    Book equipment or an expert on behalf of a farmer.
                    Your agent code
                    <strong style="color:#16a34a;">
                        <?php echo htmlspecialchars($profile['agent_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                    </strong>
                    will be automatically attached.
                </p>
            </div>

            <!-- Agent Code Info Card -->
            <div class="stat-card kpi-card green"
                style="margin-bottom:24px;max-width:480px;">
                <div class="stat-card-icon stat-icon-green">
                    <i class="fas fa-id-badge"></i>
                </div>
                <div>
                    <div class="stat-card-value">
                        <?php echo htmlspecialchars($profile['agent_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <div class="stat-card-label">Your Agent Code</div>
                </div>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>Booking Details</h3>
                </div>
                <div class="dash-card-body">
                    <form method="POST" novalidate>
                        <?php echo csrf_input_field(); ?>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">

                            <div>
                                <!-- Farmer Selection -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Select Farmer <span>*</span>
                                    </label>
                                    <select name="farmer_id" class="form-control"
                                        required>
                                        <option value="">Choose farmer...</option>
                                        <?php foreach ($farmers as $f): ?>
                                            <option value="<?php echo $f['id']; ?>"
                                                <?php echo $preselected_farmer === $f['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($f['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                — <?php echo htmlspecialchars($f['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (empty($farmers)): ?>
                                        <p class="form-hint" style="color:#d97706;">
                                            No farmers in your area yet.
                                            <a href="<?php echo SITE_URL; ?>/agent/farmers.php"
                                                style="color:#16a34a;font-weight:600;">
                                                Register a farmer first.
                                            </a>
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <!-- Booking Type -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Booking Type <span>*</span>
                                    </label>
                                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                                        <div class="role-option
                                            <?php echo ($_POST['booking_type'] ?? '') === 'equipment' ? 'selected' : ''; ?>"
                                            onclick="selectType('equipment', this)">
                                            <i class="fas fa-tractor"></i>
                                            <span>Equipment</span>
                                        </div>
                                        <div class="role-option
                                            <?php echo ($_POST['booking_type'] ?? '') === 'expert' ? 'selected' : ''; ?>"
                                            onclick="selectType('expert', this)">
                                            <i class="fas fa-user-tie"></i>
                                            <span>Expert</span>
                                        </div>
                                    </div>
                                    <input type="hidden" name="booking_type"
                                        id="bookingType"
                                        value="<?php echo htmlspecialchars($_POST['booking_type'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <!-- Service Selection -->
                                <div class="form-group" id="equipmentField"
                                    style="<?php echo ($_POST['booking_type'] ?? '') === 'expert' ? 'display:none;' : ''; ?>">
                                    <label class="form-label">
                                        Select Equipment <span>*</span>
                                    </label>
                                    <select name="service_id" id="equipmentSelect"
                                        class="form-control">
                                        <option value="">Choose equipment...</option>
                                        <?php foreach ($equipment_list as $e): ?>
                                            <?php
                                            $price = $e['pricing_unit'] === 'hectare'
                                                ? format_currency($e['price_per_hectare']) . '/ha'
                                                : format_currency($e['price_per_hour']) . '/hr';
                                            ?>
                                            <option value="<?php echo $e['id']; ?>">
                                                <?php echo htmlspecialchars($e['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                — <?php echo htmlspecialchars($e['type'], ENT_QUOTES, 'UTF-8'); ?>
                                                | <?php echo $price; ?>
                                                | <?php echo htmlspecialchars($e['district'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" id="expertField"
                                    style="<?php echo ($_POST['booking_type'] ?? '') !== 'expert' ? 'display:none;' : ''; ?>">
                                    <label class="form-label">
                                        Select Expert <span>*</span>
                                    </label>
                                    <select name="service_id" id="expertSelect"
                                        class="form-control">
                                        <option value="">Choose expert...</option>
                                        <?php foreach ($experts as $ex): ?>
                                            <option value="<?php echo $ex['id']; ?>">
                                                <?php echo htmlspecialchars($ex['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                — <?php echo htmlspecialchars($ex['specialization'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if ($ex['hourly_rate']): ?>
                                                    | <?php echo format_currency($ex['hourly_rate']); ?>/hr
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <div class="form-group">
                                    <label class="form-label">
                                        Service Date <span>*</span>
                                    </label>
                                    <input type="date" name="service_date"
                                        class="form-control"
                                        min="<?php echo date('Y-m-d'); ?>"
                                        value="<?php echo htmlspecialchars($_POST['service_date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Preferred Time</label>
                                    <input type="time" name="service_time"
                                        class="form-control"
                                        value="<?php echo htmlspecialchars($_POST['service_time'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <div class="form-group">
                                    <label class="form-label" id="durationLabel">
                                        Duration <span>*</span>
                                    </label>
                                    <input type="number" name="duration"
                                        class="form-control"
                                        min="0.5" step="0.5"
                                        placeholder="e.g. 4"
                                        value="<?php echo htmlspecialchars($_POST['duration'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                        required>
                                    <p class="form-hint" id="durationHint">
                                        Enter the number of hours required.
                                    </p>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">
                                        Service District <span>*</span>
                                    </label>
                                    <input type="text" name="district"
                                        class="form-control"
                                        placeholder="e.g. Kigali"
                                        value="<?php echo htmlspecialchars($_POST['district'] ?? $profile['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-control"
                                        rows="3"
                                        placeholder="Any special instructions..."><?php echo htmlspecialchars($_POST['notes'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                            </div>

                        </div>

                        <div style="padding-top:16px;border-top:1px solid #f3f4f6;
                            display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-calendar-check"></i>
                                Submit Booking
                            </button>
                            <a href="<?php echo SITE_URL; ?>/agent/dashboard.php"
                                class="btn btn-outline btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function selectType(type, element) {
    document.querySelectorAll('.role-option').forEach(function(o) {
        o.classList.remove('selected');
    });
    element.classList.add('selected');
    document.getElementById('bookingType').value = type;

    var equip   = document.getElementById('equipmentField');
    var expert  = document.getElementById('expertField');
    var durHint = document.getElementById('durationHint');
    var durLbl  = document.getElementById('durationLabel');

    if (type === 'equipment') {
        equip.style.display  = 'block';
        expert.style.display = 'none';
        durHint.textContent  = 'Enter the number of hours or hectares required.';
        durLbl.innerHTML     = 'Duration (hours/hectares) <span>*</span>';
    } else {
        equip.style.display  = 'none';
        expert.style.display = 'block';
        durHint.textContent  = 'Enter the number of hours for the consultation.';
        durLbl.innerHTML     = 'Duration (hours) <span>*</span>';
    }
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>