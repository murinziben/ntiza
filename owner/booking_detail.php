<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user       = get_logged_in_user();
$pdo        = get_db_connection();
$booking_id = (int)($_GET['id'] ?? 0);

if (!$booking_id) {
    redirect(SITE_URL . '/owner/bookings.php');
}

$stmt = $pdo->prepare("
    SELECT b.*,
           e.name       AS equipment_name,
           e.type       AS equipment_type,
           e.pricing_unit,
           f.full_name  AS farmer_name,
           f.email      AS farmer_email,
           f.phone      AS farmer_phone,
           a.full_name  AS agent_name,
           a.phone      AS agent_phone
    FROM bookings b
    JOIN equipment e ON e.id  = b.equipment_id
    JOIN users f     ON f.id  = b.farmer_id
    LEFT JOIN users a ON a.id = b.agent_id
    WHERE b.id = ? AND e.owner_id = ?
");
$stmt->execute([$booking_id, $user['id']]);
$booking = $stmt->fetch();

if (!$booking) {
    set_flash_message('error', 'Booking not found.');
    redirect(SITE_URL . '/owner/bookings.php');
}

// Status log
$stmt = $pdo->prepare("
    SELECT bsl.*, u.full_name AS changed_by_name
    FROM booking_status_log bsl
    LEFT JOIN users u ON u.id = bsl.changed_by
    WHERE bsl.booking_id = ?
    ORDER BY bsl.changed_at ASC
");
$stmt->execute([$booking_id]);
$status_log = $stmt->fetchAll();

$page_title = 'Booking ' . $booking['booking_ref'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> | <?php echo PLATFORM_NAME; ?></title>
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
                    <h1><?php echo htmlspecialchars($booking['booking_ref'], ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p>Submitted on <?php echo format_datetime($booking['created_at']); ?></p>
                </div>
                <div style="display:flex;gap:10px;align-items:center;">
                    <span class="status-badge status-<?php echo $booking['status']; ?>" style="font-size:13px;padding:6px 14px;">
                        <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                    </span>
                    <a href="<?php echo SITE_URL; ?>/owner/bookings.php" class="btn btn-outline btn-sm">
                        <i class="fas fa-arrow-left"></i> Back
                    </a>
                </div>
            </div>

            <div class="dash-grid-2">

                <div class="dash-card">
                    <div class="dash-card-header"><h3>Booking Details</h3></div>
                    <div class="dash-card-body">
                        <table style="width:100%;border-collapse:collapse;">
                            <?php
                            $rows = [
                                ['Equipment',    $booking['equipment_name']],
                                ['Type',         $booking['equipment_type']],
                                ['Service Date', format_date($booking['service_date'])],
                                ['Service Time', $booking['service_time'] ?: 'Not specified'],
                                ['Duration',     $booking['duration'] ? $booking['duration'] . ($booking['pricing_unit'] === 'hectare' ? ' ha' : ' hrs') : 'N/A'],
                                ['District',     $booking['district'] ?: 'Not specified'],
                                ['Total Amount', $booking['total_amount'] ? format_currency($booking['total_amount']) : 'Pending'],
                                ['Notes',        $booking['notes'] ?: 'None'],
                            ];
                            foreach ($rows as $row): ?>
                                <tr>
                                    <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;">
                                        <?php echo $row[0]; ?>
                                    </td>
                                    <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;">
                                        <?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>

                <div class="dash-card">
                    <div class="dash-card-header"><h3>Farmer Details</h3></div>
                    <div class="dash-card-body">
                        <table style="width:100%;border-collapse:collapse;">
                            <?php
                            $rows = [
                                ['Farmer Name',  $booking['farmer_name']],
                                ['Phone',        $booking['farmer_phone'] ?? 'N/A'],
                                ['Email',        $booking['farmer_email']],
                            ];
                            if ($booking['agent_name']) {
                                $rows[] = ['Booking Agent', $booking['agent_name']];
                                $rows[] = ['Agent Phone',   $booking['agent_phone'] ?? 'N/A'];
                            }
                            foreach ($rows as $row): ?>
                                <tr>
                                    <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;">
                                        <?php echo $row[0]; ?>
                                    </td>
                                    <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;">
                                        <?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>

            </div>

            <!-- Status Timeline -->
            <div class="dash-card">
                <div class="dash-card-header"><h3>Status Timeline</h3></div>
                <div class="dash-card-body">
                    <?php if (empty($status_log)): ?>
                        <p style="font-size:14px;color:#6b7280;">No status history recorded yet.</p>
                    <?php else: ?>
                        <div style="display:flex;flex-direction:column;">
                            <?php foreach ($status_log as $index => $log): ?>
                                <div style="display:flex;gap:16px;padding-bottom:<?php echo $index < count($status_log) - 1 ? '20px' : '0'; ?>;">
                                    <div style="display:flex;flex-direction:column;align-items:center;">
                                        <div style="width:28px;height:28px;background:var(--green-600);border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                            <i class="fas fa-check" style="color:#fff;font-size:11px;"></i>
                                        </div>
                                        <?php if ($index < count($status_log) - 1): ?>
                                            <div style="width:2px;flex:1;background:#e5e7eb;margin-top:4px;min-height:16px;"></div>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div style="font-size:13px;font-weight:600;color:#111827;">
                                            <?php echo ucfirst(str_replace('_', ' ', $log['new_status'])); ?>
                                        </div>
                                        <?php if ($log['note']): ?>
                                            <div style="font-size:12px;color:#6b7280;">
                                                <?php echo htmlspecialchars($log['note'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div style="font-size:11px;color:#9ca3af;">
                                            <?php echo format_datetime($log['changed_at']); ?>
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
</div>

<?php include 'includes/dashboard_footer.php'; ?>