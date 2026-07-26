<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_AGENT);

$user    = get_logged_in_user();
$pdo     = get_db_connection();
$error   = '';

$stmt = $pdo->prepare('SELECT * FROM agent_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $action = sanitize_input($_POST['action'] ?? '');

        if ($action === 'update_profile') {
            $full_name            = sanitize_input($_POST['full_name']            ?? '');
            $phone                = sanitize_input($_POST['phone']                ?? '');
            $district             = sanitize_input($_POST['district']             ?? '');
            $area_of_operation    = sanitize_input($_POST['area_of_operation']    ?? '');
            $mobile_money_no      = sanitize_input($_POST['mobile_money_no']      ?? '');
            $mobile_money_network = sanitize_input($_POST['mobile_money_network'] ?? '');

            if (empty($full_name) || empty($phone)) {
                $error = 'Full name and phone are required.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?')
                        ->execute([$full_name, $phone, $user['id']]);
                    if ($profile) {
                        $pdo->prepare('
                            UPDATE agent_profiles
                            SET district = ?, area_of_operation = ?,
                                mobile_money_no = ?, mobile_money_network = ?
                            WHERE user_id = ?
                        ')->execute([$district, $area_of_operation,
                            $mobile_money_no, $mobile_money_network, $user['id']]);
                    }
                    $_SESSION['user_name'] = $full_name;
                    $pdo->commit();
                    set_flash_message('success', 'Profile updated successfully.');
                    redirect(SITE_URL . '/agent/profile.php');
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = 'Update failed. Please try again.';
                }
            }
        }

        if ($action === 'change_password') {
            $current  = $_POST['current_password'] ?? '';
            $new_pass = $_POST['new_password']      ?? '';
            $confirm  = $_POST['confirm_password']  ?? '';

            if (empty($current) || empty($new_pass) || empty($confirm)) {
                $error = 'All password fields are required.';
            } elseif (strlen($new_pass) < 8) {
                $error = 'Password must be at least 8 characters.';
            } elseif ($new_pass !== $confirm) {
                $error = 'Passwords do not match.';
            } else {
                $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
                $stmt->execute([$user['id']]);
                $row = $stmt->fetch();
                if (!verify_password($current, $row['password_hash'])) {
                    $error = 'Current password is incorrect.';
                } else {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                        ->execute([hash_password($new_pass), $user['id']]);
                    set_flash_message('success', 'Password changed successfully.');
                    redirect(SITE_URL . '/agent/profile.php');
                }
            }
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM agent_profiles WHERE user_id = ?');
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
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="page-header">
                <h1>My Profile</h1>
                <p>Manage your account and mobile money details.</p>
            </div>

            <!-- Agent Card -->
            <div class="dash-card" style="margin-bottom:24px;">
                <div class="dash-card-body"
                    style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                    <div style="width:72px;height:72px;background:#dcfce7;
                        border-radius:50%;display:flex;align-items:center;
                        justify-content:center;font-size:28px;font-weight:700;
                        color:#16a34a;flex-shrink:0;">
                        <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-size:20px;font-weight:700;color:#111827;">
                            <?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div style="display:flex;gap:10px;align-items:center;
                            margin-top:4px;flex-wrap:wrap;">
                            <span style="font-size:13px;color:#16a34a;font-weight:500;">
                                Booking Agent
                            </span>
                            <span style="background:#dcfce7;color:#16a34a;
                                font-size:12px;font-weight:700;padding:2px 12px;
                                border-radius:999px;border:1px solid #bbf7d0;">
                                <?php echo htmlspecialchars($profile['agent_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <div style="font-size:12px;color:#9ca3af;margin-top:4px;">
                            Member since <?php echo format_date($user['created_at']); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="dash-grid-2">

                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Personal Information</h3>
                    </div>
                    <div class="dash-card-body">
                        <form method="POST">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="update_profile">

                            <div class="form-group">
                                <label class="form-label">Full Name <span>*</span></label>
                                <input type="text" name="full_name" class="form-control"
                                    value="<?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control"
                                    value="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>"
                                    disabled>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Phone <span>*</span></label>
                                <input type="tel" name="phone" class="form-control"
                                    value="<?php echo htmlspecialchars($user['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                    required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">District</label>
                                <input type="text" name="district" class="form-control"
                                    value="<?php echo htmlspecialchars($profile['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Area of Operation</label>
                                <input type="text" name="area_of_operation"
                                    class="form-control"
                                    placeholder="e.g. Kigali North Sector"
                                    value="<?php echo htmlspecialchars($profile['area_of_operation'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <hr style="border:none;border-top:1px solid #f3f4f6;margin:16px 0;">
                            <p style="font-size:13px;font-weight:600;color:#374151;margin-bottom:12px;">
                                Mobile Money (for commission payouts)
                            </p>

                            <div class="form-group">
                                <label class="form-label">Mobile Money Number</label>
                                <input type="tel" name="mobile_money_no"
                                    class="form-control"
                                    placeholder="+250 7XX XXX XXX"
                                    value="<?php echo htmlspecialchars($profile['mobile_money_no'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Network</label>
                                <select name="mobile_money_network" class="form-control">
                                    <option value="">Select network...</option>
                                    <option value="MTN" <?php echo ($profile['mobile_money_network'] ?? '') === 'MTN' ? 'selected' : ''; ?>>MTN Mobile Money</option>
                                    <option value="Airtel" <?php echo ($profile['mobile_money_network'] ?? '') === 'Airtel' ? 'selected' : ''; ?>>Airtel Money</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                        </form>
                    </div>
                </div>

                <div class="dash-card">
                    <div class="dash-card-header"><h3>Change Password</h3></div>
                    <div class="dash-card-body">
                        <form method="POST">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-group">
                                <label class="form-label">Current Password <span>*</span></label>
                                <div class="input-group">
                                    <input type="password" id="cp" name="current_password"
                                        class="form-control" required>
                                    <i class="fas fa-eye input-group-icon toggle-password"
                                        data-target="cp"></i>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">New Password <span>*</span></label>
                                <div class="input-group">
                                    <input type="password" id="np" name="new_password"
                                        class="form-control"
                                        placeholder="At least 8 characters" required>
                                    <i class="fas fa-eye input-group-icon toggle-password"
                                        data-target="np"></i>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Confirm Password <span>*</span></label>
                                <div class="input-group">
                                    <input type="password" id="cfp" name="confirm_password"
                                        class="form-control" required>
                                    <i class="fas fa-eye input-group-icon toggle-password"
                                        data-target="cfp"></i>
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
document.querySelectorAll('.toggle-password').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var t = document.getElementById(this.getAttribute('data-target'));
        if (!t) return;
        t.type = t.type === 'password' ? 'text' : 'password';
        this.classList.toggle('fa-eye');
        this.classList.toggle('fa-eye-slash');
    });
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>