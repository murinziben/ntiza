<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user    = get_logged_in_user();
$pdo     = get_db_connection();
$error   = '';
$success = '';

// Fetch farmer profile
$stmt = $pdo->prepare('SELECT * FROM farmer_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = sanitize_input($_POST['action'] ?? '');

        if ($action === 'update_profile') {
            $full_name   = sanitize_input($_POST['full_name']   ?? '');
            $phone       = sanitize_input($_POST['phone']       ?? '');
            $district    = sanitize_input($_POST['district']    ?? '');
            $sector      = sanitize_input($_POST['sector']      ?? '');
            $farm_size   = (float)($_POST['farm_size']          ?? 0);
            $crop_types  = sanitize_input($_POST['crop_types']  ?? '');

            if (empty($full_name) || empty($phone)) {
                $error = 'Full name and phone number are required.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?');
                    $stmt->execute([$full_name, $phone, $user['id']]);

                    if ($profile) {
                        $stmt = $pdo->prepare('UPDATE farmer_profiles SET district = ?, sector = ?, farm_size = ?, crop_types = ? WHERE user_id = ?');
                        $stmt->execute([$district, $sector, $farm_size ?: null, $crop_types, $user['id']]);
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO farmer_profiles (user_id, district, sector, farm_size, crop_types) VALUES (?, ?, ?, ?, ?)');
                        $stmt->execute([$user['id'], $district, $sector, $farm_size ?: null, $crop_types]);
                    }

                    $_SESSION['user_name'] = $full_name;
                    $pdo->commit();
                    set_flash_message('success', 'Profile updated successfully.');
                    redirect(SITE_URL . '/farmer/profile.php');

                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = 'Update failed. Please try again.';
                }
            }
        }

        if ($action === 'change_password') {
            $current  = $_POST['current_password']  ?? '';
            $new_pass = $_POST['new_password']       ?? '';
            $confirm  = $_POST['confirm_password']   ?? '';

            if (empty($current) || empty($new_pass) || empty($confirm)) {
                $error = 'All password fields are required.';
            } elseif (strlen($new_pass) < 8) {
                $error = 'New password must be at least 8 characters.';
            } elseif ($new_pass !== $confirm) {
                $error = 'New passwords do not match.';
            } else {
                $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
                $stmt->execute([$user['id']]);
                $row = $stmt->fetch();

                if (!verify_password($current, $row['password_hash'])) {
                    $error = 'Current password is incorrect.';
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                    $stmt->execute([hash_password($new_pass), $user['id']]);
                    set_flash_message('success', 'Password changed successfully.');
                    redirect(SITE_URL . '/farmer/profile.php');
                }
            }
        }
    }
}

// Re-fetch after potential update
$stmt = $pdo->prepare('SELECT * FROM farmer_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$page_title = 'My Profile';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>My Profile</h1>
                <p>Manage your personal details and account settings.</p>
            </div>

            <!-- Profile Header Card -->
            <div class="dash-card" style="margin-bottom:24px;">
                <div class="dash-card-body" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                    <div style="width:72px;height:72px;background:var(--green-600);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;color:#fff;flex-shrink:0;">
                        <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-size:20px;font-weight:700;color:#111827;"><?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div style="font-size:14px;color:var(--green-600);font-weight:500;margin-bottom:4px;">Farmer</div>
                        <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div style="font-size:12px;color:#9ca3af;margin-top:4px;">Member since <?php echo format_date($user['created_at']); ?></div>
                    </div>
                </div>
            </div>

            <div class="dash-grid-2">

                <!-- Profile Form -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Personal Information</h3></div>
                    <div class="dash-card-body">
                        <form method="POST" action="">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="update_profile">

                            <div class="form-group">
                                <label class="form-label">Full Name <span>*</span></label>
                                <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Email Address</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>" disabled>
                                <p class="form-hint">Email address cannot be changed. Contact support if needed.</p>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Phone Number <span>*</span></label>
                                <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">District</label>
                                <input type="text" name="district" class="form-control" placeholder="e.g. Kigali" value="<?php echo htmlspecialchars($profile['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Sector</label>
                                <input type="text" name="sector" class="form-control" placeholder="e.g. Nyarugenge" value="<?php echo htmlspecialchars($profile['sector'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Farm Size (hectares)</label>
                                <input type="number" name="farm_size" class="form-control" min="0" step="0.1" placeholder="e.g. 2.5" value="<?php echo $profile['farm_size'] ?? ''; ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Main Crops</label>
                                <input type="text" name="crop_types" class="form-control" placeholder="e.g. Maize, Beans, Rice" value="<?php echo htmlspecialchars($profile['crop_types'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Change Password -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Change Password</h3></div>
                    <div class="dash-card-body">
                        <form method="POST" action="">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="change_password">

                            <div class="form-group">
                                <label class="form-label">Current Password <span>*</span></label>
                                <div class="input-group">
                                    <input type="password" id="current_password" name="current_password" class="form-control" required>
                                    <i class="fas fa-eye input-group-icon toggle-password" data-target="current_password"></i>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">New Password <span>*</span></label>
                                <div class="input-group">
                                    <input type="password" id="new_password" name="new_password" class="form-control" placeholder="At least 8 characters" required>
                                    <i class="fas fa-eye input-group-icon toggle-password" data-target="new_password"></i>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Confirm New Password <span>*</span></label>
                                <div class="input-group">
                                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
                                    <i class="fas fa-eye input-group-icon toggle-password" data-target="confirm_password"></i>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-lock"></i> Change Password
                            </button>
                        </form>
                    </div>
                </div>

            </div>

        </div>
    </div>
</div>

<script>
// Password toggle
document.querySelectorAll('.toggle-password').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var target = document.getElementById(this.getAttribute('data-target'));
        if (!target) return;
        if (target.type === 'password') {
            target.type = 'text';
            this.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
            target.type = 'password';
            this.classList.replace('fa-eye-slash', 'fa-eye');
        }
    });
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>