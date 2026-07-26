<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_EXPERT);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$stmt = $pdo->prepare('SELECT * FROM expert_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/expert/availability.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');

    // Quick toggle from dashboard
    if ($action === 'toggle_quick') {
        $new_val = ($profile['is_available'] ?? 0) ? 0 : 1;
        $pdo->prepare("
            UPDATE expert_profiles SET is_available = ? WHERE user_id = ?
        ")->execute([$new_val, $user['id']]);
        set_flash_message(
            'success',
            $new_val
                ? 'You are now marked as available for consultations.'
                : 'You are now marked as unavailable.'
        );
        redirect(SITE_URL . '/expert/dashboard.php');
    }

    // Full availability update
    if ($action === 'update_availability') {
        $is_available      = isset($_POST['is_available']) ? 1 : 0;
        $hourly_rate       = (float)($_POST['hourly_rate']       ?? 0);
        $max_bookings_day  = (int)($_POST['max_bookings_day']    ?? 3);
        $available_from    = sanitize_input($_POST['available_from'] ?? '');
        $available_to      = sanitize_input($_POST['available_to']   ?? '');

        $pdo->prepare("
            UPDATE expert_profiles
            SET is_available     = ?,
                hourly_rate      = ?,
                max_bookings_day = ?,
                available_from   = ?,
                available_to     = ?
            WHERE user_id = ?
        ")->execute([
            $is_available, $hourly_rate ?: null, $max_bookings_day,
            $available_from ?: null, $available_to ?: null,
            $user['id']
        ]);

        set_flash_message('success', 'Availability settings updated.');
        redirect(SITE_URL . '/expert/availability.php');
    }
}

// Reload profile
$stmt = $pdo->prepare('SELECT * FROM expert_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$page_title = 'My Availability';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Availability | <?php echo PLATFORM_NAME; ?></title>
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

            <div class="page-header">
                <h1>My Availability</h1>
                <p>Control when farmers can book consultations with you.</p>
            </div>

            <!-- Current Status Card -->
            <div class="stat-card kpi-card
                <?php echo ($profile['is_available'] ?? 0) ? 'green' : ''; ?>"
                style="margin-bottom:24px;max-width:400px;">
                <div class="stat-card-icon
                    <?php echo ($profile['is_available'] ?? 0)
                        ? 'stat-icon-green' : 'stat-icon-red'; ?>">
                    <i class="fas fa-circle-<?php echo ($profile['is_available'] ?? 0)
                        ? 'check' : 'xmark'; ?>"></i>
                </div>
                <div>
                    <div class="stat-card-value"
                        style="font-size:16px;
                        color:<?php echo ($profile['is_available'] ?? 0)
                            ? '#16a34a' : '#dc2626'; ?>;">
                        <?php echo ($profile['is_available'] ?? 0)
                            ? 'Available for Bookings'
                            : 'Currently Unavailable'; ?>
                    </div>
                    <div class="stat-card-label">
                        Farmers
                        <?php echo ($profile['is_available'] ?? 0) ? 'can' : 'cannot'; ?>
                        book consultations with you
                    </div>
                </div>
            </div>

            <div class="dash-grid-2">

                <!-- Toggle Form -->
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Availability Settings</h3>
                    </div>
                    <div class="dash-card-body">
                        <form method="POST">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action"
                                value="update_availability">

                            <!-- Big Toggle -->
                            <div style="background:#f9fafb;border-radius:10px;
                                padding:20px;margin-bottom:20px;
                                display:flex;align-items:center;
                                justify-content:space-between;">
                                <div>
                                    <div style="font-size:15px;font-weight:600;
                                        color:#111827;">
                                        Accept Consultations
                                    </div>
                                    <div style="font-size:13px;color:#6b7280;
                                        margin-top:2px;">
                                        Toggle your availability on the platform
                                    </div>
                                </div>
                                <label style="position:relative;display:inline-block;
                                    width:52px;height:28px;cursor:pointer;">
                                    <input type="checkbox" name="is_available"
                                        value="1"
                                        <?php echo ($profile['is_available'] ?? 0)
                                            ? 'checked' : ''; ?>
                                        style="opacity:0;width:0;height:0;"
                                        id="availToggle">
                                    <span id="toggleSlider"
                                        style="position:absolute;inset:0;
                                        background:<?php echo ($profile['is_available'] ?? 0)
                                            ? '#16a34a' : '#d1d5db'; ?>;
                                        border-radius:28px;transition:background 0.3s;"></span>
                                    <span id="toggleKnob"
                                        style="position:absolute;
                                        top:3px;
                                        left:<?php echo ($profile['is_available'] ?? 0)
                                            ? '27px' : '3px'; ?>;
                                        width:22px;height:22px;
                                        background:#fff;border-radius:50%;
                                        transition:left 0.3s;"></span>
                                </label>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    Hourly Rate (RWF)
                                </label>
                                <input type="number" name="hourly_rate"
                                    class="form-control"
                                    min="0" step="500"
                                    placeholder="e.g. 25000"
                                    value="<?php echo htmlspecialchars($profile['hourly_rate'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <p class="form-hint">
                                    Your consultation fee per hour in Rwandan Francs.
                                </p>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    Max Bookings Per Day
                                </label>
                                <input type="number" name="max_bookings_day"
                                    class="form-control"
                                    min="1" max="10"
                                    value="<?php echo htmlspecialchars($profile['max_bookings_day'] ?? '3', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>

                            <div style="display:grid;grid-template-columns:1fr 1fr;
                                gap:12px;">
                                <div class="form-group">
                                    <label class="form-label">Available From</label>
                                    <input type="time" name="available_from"
                                        class="form-control"
                                        value="<?php echo htmlspecialchars($profile['available_from'] ?? '08:00', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Available Until</label>
                                    <input type="time" name="available_to"
                                        class="form-control"
                                        value="<?php echo htmlspecialchars($profile['available_to'] ?? '17:00', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Settings
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Summary Card -->
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Current Settings</h3>
                    </div>
                    <div class="dash-card-body">
                        <table style="width:100%;border-collapse:collapse;">
                            <?php
                            $rows = [
                                ['Status', ($profile['is_available'] ?? 0)
                                    ? '<span class="status-badge status-completed">Available</span>'
                                    : '<span class="status-badge status-cancelled">Unavailable</span>'],
                                ['Hourly Rate', $profile['hourly_rate']
                                    ? format_currency($profile['hourly_rate']) . '/hr'
                                    : '<span style="color:#9ca3af;">Not set</span>'],
                                ['Max Per Day', ($profile['max_bookings_day'] ?? 3) . ' consultations'],
                                ['Available From', $profile['available_from'] ?? '08:00'],
                                ['Available Until', $profile['available_to']   ?? '17:00'],
                            ];
                            foreach ($rows as $row): ?>
                                <tr>
                                    <td style="padding:12px 0;font-size:13px;
                                        font-weight:600;color:#6b7280;width:45%;
                                        border-bottom:1px solid #f3f4f6;">
                                        <?php echo $row[0]; ?>
                                    </td>
                                    <td style="padding:12px 0;font-size:14px;
                                        color:#111827;
                                        border-bottom:1px solid #f3f4f6;">
                                        <?php echo $row[1]; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>

                        <div style="margin-top:20px;background:#f0fdf4;
                            border:1px solid #bbf7d0;border-radius:8px;
                            padding:14px 16px;">
                            <p style="font-size:13px;color:#15803d;
                                font-weight:500;margin-bottom:6px;">
                                <i class="fas fa-circle-info"
                                    style="margin-right:6px;"></i>
                                How it works
                            </p>
                            <p style="font-size:12px;color:#166534;line-height:1.7;">
                                When you are marked as available, farmers can book
                                consultations with you. Set your hourly rate and
                                the platform will calculate the total cost
                                automatically. You will receive an email for
                                every new booking request.
                            </p>
                        </div>
                    </div>
                </div>

            </div>

        </div>
    </div>
</div>

<script>
var toggle = document.getElementById('availToggle');
var slider = document.getElementById('toggleSlider');
var knob   = document.getElementById('toggleKnob');

if (toggle) {
    toggle.addEventListener('change', function () {
        if (this.checked) {
            slider.style.background = '#16a34a';
            knob.style.left         = '27px';
        } else {
            slider.style.background = '#d1d5db';
            knob.style.left         = '3px';
        }
    });
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>