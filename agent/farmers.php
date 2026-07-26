<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_AGENT);

$user  = get_logged_in_user();
$pdo   = get_db_connection();
$error = '';

$stmt = $pdo->prepare('
    SELECT agent_code, district FROM agent_profiles WHERE user_id = ?
');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$page_num = max(1, (int)($_GET['page'] ?? 1));

// Handle register new farmer
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $full_name = sanitize_input($_POST['full_name'] ?? '');
        $email     = sanitize_email($_POST['email']     ?? '');
        $phone     = sanitize_input($_POST['phone']     ?? '');
        $district  = sanitize_input($_POST['district']  ?? '');
        $sector    = sanitize_input($_POST['sector']    ?? '');
        $password  = 'Farmer@' . rand(1000, 9999);

        if (empty($full_name) || empty($email) || empty($phone)) {
            $error = 'Full name, email, and phone are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (email_exists($email)) {
            $error = 'This email is already registered on the platform.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('
                    INSERT INTO users
                        (full_name, email, phone, password_hash, role, status, email_verified)
                    VALUES (?, ?, ?, ?, "farmer", "active", 1)
                ');
                $stmt->execute([
                    $full_name, $email, $phone, hash_password($password)
                ]);
                $farmer_id = $pdo->lastInsertId();

                $stmt = $pdo->prepare('
                    INSERT INTO farmer_profiles (user_id, district, sector)
                    VALUES (?, ?, ?)
                ');
                $stmt->execute([$farmer_id, $district, $sector]);

                create_notification(
                    $farmer_id,
                    'Welcome to NTIZA',
                    'Your account has been created by your booking agent ' .
                    $user['full_name'] . '. You can now log in to track your bookings.',
                    'general'
                );

                $pdo->commit();

                // Send welcome email with credentials
                email_application_approved(
                    $email, $full_name, 'farmer', $password
                );

                set_flash_message(
                    'success',
                    'Farmer registered successfully. Login credentials sent to ' . $email . '.'
                );
                redirect(SITE_URL . '/agent/farmers.php');

            } catch (Exception $e) {
                $pdo->rollBack();
                error_log('Agent farmer registration error: ' . $e->getMessage());
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}

// Fetch farmers in same district as agent
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM users u
    JOIN farmer_profiles fp ON fp.user_id = u.id
    WHERE u.role = 'farmer' AND u.status = 'active'
      AND fp.district = ?
");
$count_stmt->execute([$profile['district'] ?? '']);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/agent/farmers.php';

$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.email, u.phone,
           u.created_at, fp.district, fp.farm_size, fp.crop_types
    FROM users u
    JOIN farmer_profiles fp ON fp.user_id = u.id
    WHERE u.role = 'farmer' AND u.status = 'active'
      AND fp.district = ?
    ORDER BY u.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute([$profile['district'] ?? '']);
$farmers = $stmt->fetchAll();

$page_title = 'My Farmers';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Farmers | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
    <style>
        .form-panel { display:none; background:#fff; border:1px solid #e5e7eb; border-radius:12px; margin-bottom:24px; overflow:hidden; animation:slideDown 0.25s ease; }
        .form-panel.open { display:block; }
        @keyframes slideDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
    </style>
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

            <!-- Page Header -->
            <div style="display:flex;align-items:center;justify-content:space-between;
                flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#111827;margin-bottom:4px;">
                        My Farmers
                    </h1>
                    <p style="font-size:14px;color:#6b7280;">
                        Register and manage farmers in your area.
                    </p>
                </div>
                <button onclick="toggleForm()" id="addBtn" class="btn btn-primary btn-lg">
                    <i class="fas fa-plus" id="addBtnIcon"></i>
                    <span id="addBtnText">Register New Farmer</span>
                </button>
            </div>

            <!-- Register Farmer Form Panel -->
            <div class="form-panel <?php echo $error ? 'open' : ''; ?>"
                id="addFormPanel">
                <div style="display:flex;align-items:center;justify-content:space-between;
                    padding:16px 24px;border-bottom:1px solid #f3f4f6;background:#f9fafb;">
                    <h3 style="font-size:15px;font-weight:600;color:#111827;">
                        <i class="fas fa-user-plus"
                            style="color:var(--green-600);margin-right:8px;"></i>
                        Register New Farmer
                    </h3>
                    <button onclick="toggleForm()"
                        style="background:none;border:none;font-size:18px;
                        color:#6b7280;cursor:pointer;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div style="padding:24px;">
                    <div class="alert alert-info" style="margin-bottom:20px;">
                        <i class="fas fa-circle-info"></i>
                        The farmer will receive login credentials by email with a temporary
                        password. Your agent code
                        <strong><?php echo htmlspecialchars($profile['agent_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></strong>
                        will be linked to all bookings you submit for them.
                    </div>
                    <form method="POST" novalidate>
                        <?php echo csrf_input_field(); ?>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">
                            <div>
                                <div class="form-group">
                                    <label class="form-label">Full Name <span>*</span></label>
                                    <input type="text" name="full_name" class="form-control"
                                        placeholder="Farmer's full name" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Email Address <span>*</span></label>
                                    <input type="email" name="email" class="form-control"
                                        placeholder="farmer@example.com" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Phone Number <span>*</span></label>
                                    <input type="tel" name="phone" class="form-control"
                                        placeholder="+250 7XX XXX XXX" required>
                                </div>
                            </div>
                            <div>
                                <div class="form-group">
                                    <label class="form-label">District</label>
                                    <input type="text" name="district" class="form-control"
                                        placeholder="e.g. Kigali"
                                        value="<?php echo htmlspecialchars($profile['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Sector</label>
                                    <input type="text" name="sector" class="form-control"
                                        placeholder="e.g. Nyarugenge">
                                </div>
                            </div>
                        </div>
                        <div style="padding-top:16px;border-top:1px solid #f3f4f6;
                            display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-user-plus"></i> Register Farmer
                            </button>
                            <button type="button" onclick="toggleForm()"
                                class="btn btn-outline btn-lg">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Farmers Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        Farmers in Your Area
                        <span style="font-size:13px;font-weight:400;
                            color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>
                <?php if (empty($farmers)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-tractor"></i>
                        <p>No farmers registered in your area yet.</p>
                        <button onclick="toggleForm()"
                            class="btn btn-primary btn-sm"
                            style="margin-top:12px;">
                            <i class="fas fa-plus"></i> Register First Farmer
                        </button>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Contact</th>
                                    <th>District</th>
                                    <th>Farm Size</th>
                                    <th>Crops</th>
                                    <th>Registered</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($farmers as $f): ?>
                                    <tr>
                                        <td>
                                            <div style="display:flex;align-items:center;
                                                gap:10px;">
                                                <div style="width:32px;height:32px;
                                                    background:#dcfce7;border-radius:50%;
                                                    display:flex;align-items:center;
                                                    justify-content:center;font-size:13px;
                                                    font-weight:700;color:#16a34a;
                                                    flex-shrink:0;">
                                                    <?php echo strtoupper(substr($f['full_name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <div style="font-weight:600;font-size:14px;">
                                                        <?php echo htmlspecialchars($f['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-size:13px;">
                                                <?php echo htmlspecialchars($f['email'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div style="font-size:12px;color:#6b7280;">
                                                <?php echo htmlspecialchars($f['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($f['district'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo $f['farm_size'] ? $f['farm_size'] . ' ha' : '-'; ?>
                                        </td>
                                        <td style="font-size:13px;color:#6b7280;">
                                            <?php echo htmlspecialchars($f['crop_types'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo format_date($f['created_at']); ?>
                                        </td>
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/agent/bookings.php?farmer_id=<?php echo $f['id']; ?>"
                                                class="btn btn-sm btn-primary">
                                                <i class="fas fa-plus"></i> Book
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php echo render_pagination($page_num, $total_pages, $pagination_url, $total_records); ?>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<script>
var formOpen = <?php echo $error ? 'true' : 'false'; ?>;
function toggleForm() {
    var panel = document.getElementById('addFormPanel');
    var icon  = document.getElementById('addBtnIcon');
    var text  = document.getElementById('addBtnText');
    formOpen  = !formOpen;
    if (formOpen) {
        panel.classList.add('open');
        icon.className   = 'fas fa-times';
        text.textContent = 'Cancel';
        panel.scrollIntoView({ behavior:'smooth', block:'start' });
    } else {
        panel.classList.remove('open');
        icon.className   = 'fas fa-plus';
        text.textContent = 'Register New Farmer';
    }
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>