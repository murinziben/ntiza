<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')
    ->execute([$user['id']]);

$stmt = $pdo->prepare('
    SELECT id, title, message, type, is_read, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
');
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();

$type_icons = [
    'booking'  => 'fa-calendar-check',
    'payment'  => 'fa-money-bill-transfer',
    'approval' => 'fa-circle-check',
    'general'  => 'fa-bell',
];

$type_colors = [
    'booking'  => '#16a34a',
    'payment'  => '#2563eb',
    'approval' => '#7c3aed',
    'general'  => '#d97706',
];

// ── Load preferences ─────────────────────────────────────────
$pref_stmt = $pdo->prepare("
    SELECT * FROM user_preferences WHERE user_id = ?
");
$pref_stmt->execute([$user['id']]);
$prefs = $pref_stmt->fetch();
// Default values if no preferences saved yet
if (!$prefs) {
    $prefs = [
        'notify_inapp' => 1,
        'notify_email' => 1,
        'notify_sms'   => 0,
        'language'     => 'en',
    ];
}

$page_title = 'Notifications';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | <?php echo PLATFORM_NAME; ?></title>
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

            <div class="page-header">
                <h1>Notifications</h1>
                <p>All your platform activity and updates.</p>
            </div>

            <!-- Preferences Panel -->
            <div class="dash-card" style="margin-bottom:16px;">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-sliders"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Notification Preferences
                    </h3>
                </div>
                <form method="POST"
                    action="<?php echo SITE_URL; ?>/functions/save_preferences.php">
                    <?php echo csrf_input_field(); ?>
                    <input type="hidden" name="redirect_url"
                        value="<?php echo SITE_URL; ?>/owner/notifications.php">

                    <!-- In-app -->
                    <div style="display:flex;align-items:center;justify-content:space-between;
                        padding:12px 16px;border-bottom:1px solid #f3f4f6;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:34px;height:34px;background:#dcfce7;border-radius:8px;
                                display:flex;align-items:center;justify-content:center;">
                                <i class="fas fa-bell" style="color:#16a34a;font-size:14px;"></i>
                            </div>
                            <div>
                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                    In-app Notifications
                                </div>
                                <div style="font-size:11px;color:#9ca3af;">
                                    Show alerts inside your dashboard
                                </div>
                            </div>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_inapp" value="1"
                                <?php echo $prefs['notify_inapp'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>

                    <!-- Email -->
                    <div style="display:flex;align-items:center;justify-content:space-between;
                        padding:12px 16px;border-bottom:1px solid #f3f4f6;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:34px;height:34px;background:#dbeafe;border-radius:8px;
                                display:flex;align-items:center;justify-content:center;">
                                <i class="fas fa-envelope" style="color:#2563eb;font-size:14px;"></i>
                            </div>
                            <div>
                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                    Email Notifications
                                </div>
                                <div style="font-size:11px;color:#9ca3af;">
                                    Receive updates to your email address
                                </div>
                            </div>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_email" value="1"
                                <?php echo $prefs['notify_email'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>

                    <!-- SMS -->
                    <div style="display:flex;align-items:center;justify-content:space-between;
                        padding:12px 16px;border-bottom:1px solid #f3f4f6;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:34px;height:34px;background:#fef3c7;border-radius:8px;
                                display:flex;align-items:center;justify-content:center;">
                                <i class="fas fa-mobile-screen" style="color:#d97706;font-size:14px;"></i>
                            </div>
                            <div>
                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                    SMS Notifications
                                </div>
                                <div style="font-size:11px;color:#9ca3af;">
                                    Receive text messages on your phone
                                </div>
                            </div>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_sms" value="1"
                                <?php echo $prefs['notify_sms'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>

                    <!-- Language -->
                    <div style="display:flex;align-items:center;justify-content:space-between;
                        padding:12px 16px;border-bottom:1px solid #f3f4f6;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:34px;height:34px;background:#ede9fe;border-radius:8px;
                                display:flex;align-items:center;justify-content:center;">
                                <i class="fas fa-language" style="color:#7c3aed;font-size:14px;"></i>
                            </div>
                            <div>
                                <div style="font-size:13px;font-weight:500;color:#111827;">
                                    Language
                                </div>
                                <div style="font-size:11px;color:#9ca3af;">
                                    Preferred notification language
                                </div>
                            </div>
                        </div>
                        <select name="language" class="form-control"
                            style="width:140px;font-size:12px;">
                            <option value="en"
                                <?php echo $prefs['language']==='en' ? 'selected' : ''; ?>>
                                English
                            </option>
                            <option value="rw"
                                <?php echo $prefs['language']==='rw' ? 'selected' : ''; ?>>
                                Kinyarwanda
                            </option>
                        </select>
                    </div>

                    <!-- Save button -->
                    <div style="padding:12px 16px;display:flex;justify-content:flex-end;">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-floppy-disk"></i>
                            Save Preferences
                        </button>
                    </div>

                </form>
            </div>

            <div class="dash-card">
                <?php if (empty($notifications)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-bell-slash"></i>
                        <p>No notifications yet.</p>
                    </div>
                <?php else: ?>
                    <div class="notif-list">
                        <?php foreach ($notifications as $notif): ?>
                            <?php
                            $icon  = $type_icons[$notif['type']]  ?? 'fa-bell';
                            $color = $type_colors[$notif['type']] ?? '#d97706';
                            ?>
                            <div class="notif-item">
                                <div class="notif-icon" style="background:<?php echo $color; ?>20;">
                                    <i class="fas <?php echo $icon; ?>" style="color:<?php echo $color; ?>;"></i>
                                </div>
                                <div style="flex:1;">
                                    <div class="notif-item-title">
                                        <?php echo htmlspecialchars($notif['title'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <div class="notif-item-msg">
                                        <?php echo htmlspecialchars($notif['message'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <div class="notif-item-time">
                                        <?php echo format_datetime($notif['created_at']); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<?php include 'includes/dashboard_footer.php'; ?>