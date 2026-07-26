<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user   = get_logged_in_user();
$pdo    = get_db_connection();
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $expert_id    = (int)($_POST['expert_id']    ?? 0);
        $service_date = sanitize_input($_POST['service_date'] ?? '');
        $service_time = sanitize_input($_POST['service_time'] ?? '');
        $duration     = (float)($_POST['duration']   ?? 0);
        $district     = sanitize_input($_POST['district']     ?? '');
        $notes        = sanitize_input($_POST['notes']        ?? '');
        $agent_code   = sanitize_input($_POST['agent_code']   ?? '');

        if (!$expert_id || empty($service_date) || $duration <= 0 || empty($district)) {
            $error = 'Please fill in all required fields.';
        } elseif (strtotime($service_date) < strtotime('today')) {
            $error = 'Service date cannot be in the past.';
        } else {
            $stmt = $pdo->prepare("
                SELECT u.id, u.full_name, ep.hourly_rate, ep.is_available
                FROM users u
                JOIN expert_profiles ep ON ep.user_id = u.id
                WHERE u.id = ? AND u.status = 'active' AND ep.is_available = 1
            ");
            $stmt->execute([$expert_id]);
            $expert = $stmt->fetch();

            if (!$expert) {
                $error = 'This expert is not available for booking.';
            } else {
                $total    = ($expert['hourly_rate'] ?? 0) * $duration;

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
                            (booking_ref, booking_type, farmer_id, agent_id, expert_id,
                             service_date, service_time, duration, district, notes, status, total_amount)
                        VALUES (?, 'expert', ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
                    ");
                    $stmt->execute([
                        $booking_ref, $user['id'], $agent_id, $expert_id,
                        $service_date, $service_time ?: null, $duration,
                        $district, $notes ?: null, $total
                    ]);
                    $booking_id = $pdo->lastInsertId();

                    log_booking_status($booking_id, null, 'pending', $user['id'], 'Expert booking submitted by farmer');

                    create_notification($user['id'], 'Expert Booking Submitted',
                        'Your consultation booking ' . $booking_ref . ' with ' . $expert['full_name'] . ' has been submitted.',
                        'booking');

                    create_notification($expert_id, 'New Consultation Request',
                        'You have a new consultation request ' . $booking_ref . ' from ' . $user['full_name'] . '.',
                        'booking');

                    $pdo->commit();
                    set_flash_message('success', 'Consultation booking submitted. Reference: ' . $booking_ref);
                    redirect(SITE_URL . '/farmer/my_bookings.php');

                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log('Expert booking error: ' . $e->getMessage());
                    $error = 'Booking submission failed. Please try again.';
                }
            }
        }
    }
}

$search = sanitize_input($_GET['search'] ?? '');
$loc    = sanitize_input($_GET['district'] ?? '');
$spec   = sanitize_input($_GET['spec']   ?? '');

$where  = ["u.status = 'active'", "ep.is_available = 1"];
$params = [];

if (!empty($search)) {
    $where[]  = '(u.full_name LIKE ? OR ep.specialization LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (!empty($loc)) {
    $where[]  = 'ep.district = ?';
    $params[] = $loc;
}
if (!empty($spec)) {
    $where[]  = 'ep.specialization = ?';
    $params[] = $spec;
}

$where_sql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.profile_photo,
           ep.specialization, ep.district, ep.years_experience,
           ep.hourly_rate, ep.bio
    FROM users u
    JOIN expert_profiles ep ON ep.user_id = u.id
    WHERE $where_sql
    ORDER BY u.created_at DESC
");
$stmt->execute($params);
$experts = $stmt->fetchAll();

$fallback_experts = [
    ['id' => 0, 'full_name' => 'Dr. Amina Hassan',    'specialization' => 'Agronomist',            'district' => 'Kigali',   'years_experience' => 12, 'hourly_rate' => 30000, 'img' => 'https://images.unsplash.com/photo-1728375143755-406db3bdfdea?w=800&q=80'],
    ['id' => 0, 'full_name' => 'Dr. Jean Baptiste',   'specialization' => 'Irrigation Specialist', 'district' => 'Huye',     'years_experience' => 8,  'hourly_rate' => 25000, 'img' => 'https://images.unsplash.com/photo-1629051329166-0e66b01c85f8?w=800&q=80'],
    ['id' => 0, 'full_name' => 'Dr. Grace Mukamana',  'specialization' => 'Veterinarian',          'district' => 'Musanze',  'years_experience' => 10, 'hourly_rate' => 35000, 'img' => 'https://images.unsplash.com/photo-1709532388333-acf472eae61a?w=800&q=80'],
    ['id' => 0, 'full_name' => 'Prof. David Mutesi',  'specialization' => 'Agricultural Trainer',  'district' => 'Nyanza',   'years_experience' => 15, 'hourly_rate' => 40000, 'img' => 'https://images.unsplash.com/photo-1613324295795-2f4fd58a9b8e?w=800&q=80'],
];

$display_experts = !empty($experts) ? $experts : $fallback_experts;

$page_title = 'Book Expert';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Expert | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>Book an Expert</h1>
                <p>Connect with verified agricultural professionals for consultations.</p>
            </div>

            <!-- Filters -->
            <div class="dash-card" style="margin-bottom:24px;">
                <div class="dash-card-body" style="padding:16px 20px;">
                    <form method="GET" action="">
                        <div class="search-input-wrap" style="margin-bottom:14px;">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" name="search" class="form-control" placeholder="Search by name or specialization..." value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="filter-grid">
                            <select name="district" class="form-control" onchange="this.form.submit()">
                                <option value="">All Locations</option>
                                <option value="Kigali"    <?php echo $loc === 'Kigali'    ? 'selected' : ''; ?>>Kigali</option>
                                <option value="Huye"      <?php echo $loc === 'Huye'      ? 'selected' : ''; ?>>Huye</option>
                                <option value="Musanze"   <?php echo $loc === 'Musanze'   ? 'selected' : ''; ?>>Musanze</option>
                                <option value="Nyagatare" <?php echo $loc === 'Nyagatare' ? 'selected' : ''; ?>>Nyagatare</option>
                            </select>
                            <select name="spec" class="form-control" onchange="this.form.submit()">
                                <option value="">All Specializations</option>
                                <option value="Agronomist"           <?php echo $spec === 'Agronomist'           ? 'selected' : ''; ?>>Agronomist</option>
                                <option value="Veterinarian"         <?php echo $spec === 'Veterinarian'         ? 'selected' : ''; ?>>Veterinarian</option>
                                <option value="Irrigation Specialist"<?php echo $spec === 'Irrigation Specialist'? 'selected' : ''; ?>>Irrigation Specialist</option>
                                <option value="Soil Scientist"       <?php echo $spec === 'Soil Scientist'       ? 'selected' : ''; ?>>Soil Scientist</option>
                            </select>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
                            <a href="<?php echo SITE_URL; ?>/farmer/book_expert.php" class="btn btn-outline">Clear</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card-grid-4">
                <?php foreach ($display_experts as $index => $expert): ?>
                    <?php
                    $img = $expert['img'] ?? null;
                    if (!$img && !empty($expert['profile_photo'])) {
                        $img = SITE_URL . '/' . $expert['profile_photo'];
                    }
                    $can_book = !empty($expert['id']) && $expert['id'] > 0;
                    ?>
                    <div class="expert-card">
                        <div class="expert-card-img">
                            <?php if ($img): ?>
                                <img src="<?php echo htmlspecialchars($img, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                            <?php else: ?>
                                <div class="expert-card-img-placeholder"><?php echo strtoupper(substr($expert['full_name'], 0, 1)); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="expert-card-body">
                            <h3><?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <div class="expert-specialization"><?php echo htmlspecialchars($expert['specialization'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="expert-card-meta"><i class="fas fa-location-dot"></i><?php echo htmlspecialchars($expert['district'] ?? 'Rwanda', ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="expert-card-meta"><i class="fas fa-clock"></i><?php echo (int)($expert['years_experience'] ?? 0); ?> years experience</div>
                            <?php if (!empty($expert['hourly_rate'])): ?>
                                <div class="expert-rate"><?php echo format_currency($expert['hourly_rate']); ?>/hr</div>
                            <?php endif; ?>
                            <?php if ($can_book): ?>
                                <button
                                    type="button"
                                    class="btn btn-primary btn-block btn-sm"
                                    onclick="openExpertModal(<?php echo $expert['id']; ?>, '<?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($expert['specialization'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo !empty($expert['hourly_rate']) ? format_currency($expert['hourly_rate']) . '/hr' : 'Rate TBD'; ?>')">
                                    Book Consultation
                                </button>
                            <?php else: ?>
                                <span class="btn btn-outline btn-block btn-sm" style="cursor:default;">Demo Profile</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>
</div>

<!-- Expert Booking Modal -->
<div id="expertModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:500;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:16px;padding:32px;width:100%;max-width:520px;margin:20px;max-height:90vh;overflow-y:auto;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;">
            <h3 style="font-size:18px;font-weight:700;color:#111827;">Book Consultation</h3>
            <button onclick="closeExpertModal()" style="background:none;border:none;font-size:20px;color:#6b7280;cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>

        <div id="modalExpertName" style="font-size:15px;font-weight:600;color:var(--green-600);margin-bottom:20px;padding:12px;background:#f0fdf4;border-radius:8px;"></div>

        <form method="POST" action="">
            <?php echo csrf_input_field(); ?>
            <input type="hidden" name="expert_id" id="modalExpertId">

            <div class="form-group">
                <label class="form-label">Consultation Date <span>*</span></label>
                <input type="date" name="service_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Preferred Time</label>
                <input type="time" name="service_time" class="form-control">
            </div>

            <div class="form-group">
                <label class="form-label">Duration (hours) <span>*</span></label>
                <input type="number" name="duration" class="form-control" min="0.5" step="0.5" placeholder="e.g. 2" required>
                <p class="form-hint">Enter the number of hours needed for the consultation.</p>
            </div>

            <div class="form-group">
                <label class="form-label">Your District <span>*</span></label>
                <input type="text" name="district" class="form-control" placeholder="e.g. Kigali" required>
            </div>

            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" rows="3" placeholder="Describe the agricultural issue or topic you need help with..."></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Agent Code</label>
                <input type="text" name="agent_code" class="form-control" placeholder="Optional - enter if booked through an agent">
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;">
                    <i class="fas fa-calendar-check"></i> Submit Booking
                </button>
                <button type="button" onclick="closeExpertModal()" class="btn btn-outline">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openExpertModal(id, name, spec, rate) {
    document.getElementById('modalExpertId').value = id;
    document.getElementById('modalExpertName').textContent = name + ' - ' + spec + ' | ' + rate;
    var modal = document.getElementById('expertModal');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeExpertModal() {
    document.getElementById('expertModal').style.display = 'none';
    document.body.style.overflow = '';
}
document.getElementById('expertModal').addEventListener('click', function(e) {
    if (e.target === this) closeExpertModal();
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>