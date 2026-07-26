<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_EXPERT);

$user  = get_logged_in_user();
$pdo   = get_db_connection();
$error = '';

$stmt = $pdo->prepare('SELECT * FROM expert_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $action = sanitize_input($_POST['action'] ?? '');

        if ($action === 'update_profile') {
            $full_name        = sanitize_input($_POST['full_name']        ?? '');
            $phone            = sanitize_input($_POST['phone']            ?? '');
            $specialization   = sanitize_input($_POST['specialization']   ?? '');
            $qualifications   = sanitize_input($_POST['qualifications']   ?? '');
            $bio              = sanitize_input($_POST['bio']              ?? '');
            $district         = sanitize_input($_POST['district']         ?? '');
            $years_experience = (int)($_POST['years_experience']          ?? 0);
            $languages        = sanitize_input($_POST['languages']        ?? '');

            if (empty($full_name) || empty($phone)) {
                $error = 'Full name and phone are required.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare('
                        UPDATE users SET full_name = ?, phone = ? WHERE id = ?
                    ')->execute([$full_name, $phone, $user['id']]);

                    if ($profile) {
                        $pdo->prepare('
                            UPDATE expert_profiles
                            SET specialization = ?, qualifications = ?, bio = ?,
                                district = ?, years_experience = ?, languages = ?
                            WHERE user_id = ?
                        ')->execute([
                            $specialization, $qualifications, $bio,
                            $district, $years_experience ?: null,
                            $languages, $user['id']
                        ]);
                    } else {
                        $pdo->prepare('
                            INSERT INTO expert_profiles
                                (user_id, specialization, qualifications, bio,
                                 district, years_experience, languages)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ')->execute([
                            $user['id'], $specialization, $qualifications,
                            $bio, $district, $years_experience ?: null, $languages
                        ]);
                    }

                    $_SESSION['user_name'] = $full_name;
                    $pdo->commit();
                    set_flash_message('success', 'Profile updated successfully.');
                    redirect(SITE_URL . '/expert/profile.php');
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
                    redirect(SITE_URL . '/expert/profile.php');
                }
            }
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM expert_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$specializations = [
    'Crop Production', 'Soil Management', 'Irrigation & Water',
    'Pest & Disease Control', 'Post-Harvest', 'Livestock',
    'Agribusiness', 'Organic Farming', 'Horticulture', 'General'
];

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
                <p>Keep your professional profile complete to attract more bookings.</p>
            </div>

            <!-- Expert Card -->
            <div class="dash-card" style="margin-bottom:24px;">
                <div class="dash-card-body"
                    style="display:flex;align-items:center;
                    gap:20px;flex-wrap:wrap;">
                    <div style="width:72px;height:72px;background:#dbeafe;
                        border-radius:50%;display:flex;align-items:center;
                        justify-content:center;font-size:28px;font-weight:700;
                        color:#2563eb;flex-shrink:0;">
                        <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-size:20px;font-weight:700;color:#111827;">
                            <?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div style="display:flex;gap:10px;align-items:center;
                            margin-top:4px;flex-wrap:wrap;">
                            <span style="font-size:13px;color:#2563eb;font-weight:500;">
                                <?php echo htmlspecialchars($profile['specialization'] ?? 'Agricultural Expert', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <?php if ($profile['years_experience']): ?>
                                <span style="background:#f3f4f6;color:#374151;
                                    font-size:12px;padding:2px 10px;
                                    border-radius:999px;">
                                    <?php echo $profile['years_experience']; ?> years experience
                                </span>
                            <?php endif; ?>
                            <span class="status-badge
                                <?php echo ($profile['is_available'] ?? 0)
                                    ? 'status-completed' : 'status-cancelled'; ?>">
                                <?php echo ($profile['is_available'] ?? 0)
                                    ? 'Available' : 'Unavailable'; ?>
                            </span>
                        </div>
                        <div style="font-size:12px;color:#9ca3af;margin-top:4px;">
                            Member since <?php echo format_date($user['created_at']); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="dash-grid-2">

                <!-- Professional Details -->
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Professional Information</h3>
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
                                <label class="form-label">Specialization</label>
                                <select name="specialization" class="form-control">
                                    <option value="">Select specialization...</option>
                                    <?php foreach ($specializations as $s): ?>
                                        <option value="<?php echo $s; ?>"
                                            <?php echo ($profile['specialization'] ?? '') === $s
                                                ? 'selected' : ''; ?>>
                                            <?php echo $s; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Qualifications</label>
                                <input type="text" name="qualifications"
                                    class="form-control"
                                    placeholder="e.g. BSc Agriculture, ISAE Busogo"
                                    value="<?php echo htmlspecialchars($profile['qualifications'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">
                                    Professional Bio
                                </label>
                                <textarea name="bio" class="form-control" rows="3"
                                    placeholder="Describe your experience and expertise..."><?php echo htmlspecialchars($profile['bio'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                                <div class="form-group">
                                    <label class="form-label">District</label>
                                    <input type="text" name="district" class="form-control"
                                        placeholder="e.g. Kigali"
                                        value="<?php echo htmlspecialchars($profile['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Years Experience</label>
                                    <input type="number" name="years_experience"
                                        class="form-control" min="0" max="50"
                                        value="<?php echo htmlspecialchars($profile['years_experience'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Languages</label>
                                <input type="text" name="languages" class="form-control"
                                    placeholder="e.g. Kinyarwanda, English, French"
                                    value="<?php echo htmlspecialchars($profile['languages'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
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
                        <form method="POST">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-group">
                                <label class="form-label">
                                    Current Password <span>*</span>
                                </label>
                                <div class="input-group">
                                    <input type="password" id="cp"
                                        name="current_password"
                                        class="form-control" required>
                                    <i class="fas fa-eye input-group-icon
                                        toggle-password"
                                        data-target="cp"></i>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">
                                    New Password <span>*</span>
                                </label>
                                <div class="input-group">
                                    <input type="password" id="np"
                                        name="new_password"
                                        class="form-control"
                                        placeholder="At least 8 characters"
                                        required>
                                    <i class="fas fa-eye input-group-icon
                                        toggle-password"
                                        data-target="np"></i>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">
                                    Confirm Password <span>*</span>
                                </label>
                                <div class="input-group">
                                    <input type="password" id="cfp"
                                        name="confirm_password"
                                        class="form-control" required>
                                    <i class="fas fa-eye input-group-icon
                                        toggle-password"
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