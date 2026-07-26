<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo     = get_db_connection();
$admin   = get_logged_in_user();
$user_id = (int)($_GET['id'] ?? 0);

if (!$user_id) {
    redirect(SITE_URL . '/admin/users.php');
}

$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    set_flash_message('error', 'User not found.');
    redirect(SITE_URL . '/admin/users.php');
}

// Fetch role-specific profile
$profile = null;
switch ($user['role']) {
    case 'farmer':
        $stmt = $pdo->prepare('SELECT * FROM farmer_profiles WHERE user_id = ?');
        $stmt->execute([$user_id]);
        $profile = $stmt->fetch();
        break;
    case 'owner':
        $stmt = $pdo->prepare('SELECT * FROM owner_profiles WHERE user_id = ?');
        $stmt->execute([$user_id]);
        $profile = $stmt->fetch();
        break;
    case 'agent':
        $stmt = $pdo->prepare('SELECT * FROM agent_profiles WHERE user_id = ?');
        $stmt->execute([$user_id]);
        $profile = $stmt->fetch();
        break;
    case 'expert':
        $stmt = $pdo->prepare('SELECT * FROM expert_profiles WHERE user_id = ?');
        $stmt->execute([$user_id]);
        $profile = $stmt->fetch();
        break;
}

// Fetch user bookings
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.booking_type, b.service_date, b.status, b.total_amount
    FROM bookings b
    WHERE b.farmer_id = ? OR b.agent_id = ? OR b.expert_id = ?
    ORDER BY b.created_at DESC
    LIMIT 10
");
$stmt->execute([$user_id, $user_id, $user_id]);
$bookings = $stmt->fetchAll();

$page_title = 'User: ' . $user['full_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?> | <?php echo PLATFORM_NAME; ?></title>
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

            <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div>
                    <h1><?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p><?php echo ucfirst($user['role']); ?> &bull; Joined <?php echo format_date($user['created_at']); ?></p>
                </div>
                <a href="<?php echo SITE_URL; ?>/admin/users.php" class="btn btn-outline btn-sm">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>

            <div class="dash-grid-2">

                <!-- Account Details -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Account Details</h3></div>
                    <div class="dash-card-body">
                        <table style="width:100%;border-collapse:collapse;">
                            <?php
                            $rows = [
                                ['Full Name',       $user['full_name']],
                                ['Email',           $user['email']],
                                ['Phone',           $user['phone'] ?? 'Not provided'],
                                ['Role',            ucfirst($user['role'])],
                                ['Status',          ucfirst($user['status'])],
                                ['Email Verified',  $user['email_verified'] ? 'Yes' : 'No'],
                                ['Joined',          format_datetime($user['created_at'])],
                            ];
                            foreach ($rows as $row): ?>
                                <tr>
                                    <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;"><?php echo $row[0]; ?></td>
                                    <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>

                <!-- Profile Details -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Profile Details</h3></div>
                    <div class="dash-card-body">
                        <?php if ($profile): ?>
                            <table style="width:100%;border-collapse:collapse;">
                                <?php foreach ($profile as $key => $value): ?>
                                    <?php if (in_array($key, ['id', 'user_id', 'created_at'])) continue; ?>
                                    <tr>
                                        <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;text-transform:capitalize;">
                                            <?php echo str_replace('_', ' ', $key); ?>
                                        </td>
                                        <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;">
                                            <?php echo htmlspecialchars((string)($value ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php else: ?>
                            <p style="font-size:14px;color:#6b7280;">No profile details found.</p>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <!-- Booking History -->
            <div class="dash-card">
                <div class="dash-card-header"><h3>Booking History</h3></div>
                <?php if (empty($bookings)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-calendar-xmark"></i>
                        <p>No bookings found for this user.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Type</th>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b): ?>
                                    <tr>
                                        <td style="font-size:12px;font-weight:600;color:var(--green-600);">
                                            <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;"><?php echo ucfirst($b['booking_type']); ?></td>
                                        <td style="font-size:13px;"><?php echo format_date($b['service_date']); ?></td>
                                        <td style="font-size:13px;font-weight:600;">
                                            <?php echo $b['total_amount'] ? format_currency($b['total_amount']) : '-'; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $b['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $b['status'])); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<?php include 'includes/dashboard_footer.php'; ?>