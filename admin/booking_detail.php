<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo        = get_db_connection();
$admin      = get_logged_in_user();
$booking_id = (int)($_GET['id'] ?? 0);

if (!$booking_id) {
    redirect(SITE_URL . '/admin/bookings.php');
}

$stmt = $pdo->prepare("
    SELECT b.*,
           f.full_name  AS farmer_name,
           f.email      AS farmer_email,
           f.phone      AS farmer_phone,
           e.name       AS equipment_name,
           e.type       AS equipment_type,
           eo.full_name AS owner_name,
           eo.phone     AS owner_phone,
           ex.full_name AS expert_name,
           ex.phone     AS expert_phone,
           a.full_name  AS agent_name,
           a.phone      AS agent_phone
    FROM bookings b
    JOIN users f           ON f.id  = b.farmer_id
    LEFT JOIN equipment e    ON e.id  = b.equipment_id
    LEFT JOIN users eo       ON eo.id = e.owner_id
    LEFT JOIN users ex       ON ex.id = b.expert_id
    LEFT JOIN users a        ON a.id  = b.agent_id
    WHERE b.id = ?
");
$stmt->execute([$booking_id]);
$booking = $stmt->fetch();

if (!$booking) {
    set_flash_message('error', 'Booking not found.');
    redirect(SITE_URL . '/admin/bookings.php');
}

// Handle admin status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/booking_detail.php?id=' . $booking_id);
    }

    $new_status = sanitize_input($_POST['new_status'] ?? '');
    $note       = sanitize_input($_POST['note']       ?? '');

    $valid_statuses = ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'paid'];

    if (in_array($new_status, $valid_statuses) && $new_status !== $booking['status']) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ?")
                ->execute([$new_status, $booking_id]);

            log_booking_status($booking_id, $booking['status'], $new_status, $admin['id'], $note ?: 'Status updated by admin');

            // Notify farmer
            create_notification(
                $booking['farmer_id'],
                'Booking Status Updated',
                'Your booking ' . $booking['booking_ref'] . ' status has been updated to: ' . ucfirst(str_replace('_', ' ', $new_status)) . '.',
                'booking'
            );

            // Send email to farmer
            if ($new_status === 'confirmed') {
                email_booking_confirmed(
                    $booking['farmer_email'],
                    $booking['farmer_name'],
                    $booking['booking_ref'],
                    $booking['equipment_name'] ?? $booking['expert_name'] ?? 'Service',
                    format_date($booking['service_date']),
                    $booking['owner_name'] ?? $booking['expert_name'] ?? 'Provider',
                    $booking['owner_phone'] ?? $booking['expert_phone'] ?? 'N/A'
                );
            }

            if ($new_status === 'completed') {
                email_booking_completed(
                    $booking['farmer_email'],
                    $booking['farmer_name'],
                    $booking['booking_ref'],
                    $booking['equipment_name'] ?? $booking['expert_name'] ?? 'Service'
                );

                // Calculate commission if agent was involved
                if ($booking['agent_id'] && $booking['total_amount']) {
                    $commission = calculate_commission($booking['total_amount']);
                    $check = $pdo->prepare('SELECT id FROM commissions WHERE booking_id = ?');
                    $check->execute([$booking_id]);
                    if (!$check->fetch()) {
                        $pdo->prepare('
                            INSERT INTO commissions (booking_id, agent_id, amount, rate_percent, status)
                            VALUES (?, ?, ?, ?, "pending")
                        ')->execute([$booking_id, $booking['agent_id'], $commission, COMMISSION_RATE]);
                    }
                }
            }

            log_admin_action($admin['id'], 'Updated booking status to ' . $new_status, 'booking', $booking_id);
            $pdo->commit();
            set_flash_message('success', 'Booking status updated to ' . ucfirst(str_replace('_', ' ', $new_status)) . '.');
            redirect(SITE_URL . '/admin/booking_detail.php?id=' . $booking_id);

        } catch (Exception $e) {
            $pdo->rollBack();
            error_log('Booking status update error: ' . $e->getMessage());
            set_flash_message('error', 'Update failed. Please try again.');
            redirect(SITE_URL . '/admin/booking_detail.php?id=' . $booking_id);
        }
    }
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
                    <a href="<?php echo SITE_URL; ?>/admin/bookings.php" class="btn btn-outline btn-sm">
                        <i class="fas fa-arrow-left"></i> Back
                    </a>
                </div>
            </div>

            <div class="dash-grid-2">

                <!-- Booking Info -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Booking Information</h3></div>
                    <div class="dash-card-body">
                        <table style="width:100%;border-collapse:collapse;">
                            <?php
                            $rows = [
                                ['Type',          ucfirst($booking['booking_type'])],
                                ['Service Date',  format_date($booking['service_date'])],
                                ['Duration',      $booking['duration'] ?? 'N/A'],
                                ['District',      $booking['district'] ?? 'N/A'],
                                ['Total Amount',  $booking['total_amount'] ? format_currency($booking['total_amount']) : 'Pending'],
                                ['Notes',         $booking['notes'] ?? 'None'],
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

                <!-- People Involved -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>People Involved</h3></div>
                    <div class="dash-card-body">
                        <div style="margin-bottom:16px;">
                            <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:#6b7280;margin-bottom:6px;">FARMER</div>
                            <div style="font-size:14px;font-weight:600;color:#111827;"><?php echo htmlspecialchars($booking['farmer_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($booking['farmer_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($booking['farmer_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>

                        <?php if ($booking['booking_type'] === 'equipment' && $booking['equipment_name']): ?>
                            <div style="margin-bottom:16px;padding-top:12px;border-top:1px solid #f3f4f6;">
                                <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:#6b7280;margin-bottom:6px;">EQUIPMENT OWNER</div>
                                <div style="font-size:14px;font-weight:600;color:#111827;"><?php echo htmlspecialchars($booking['owner_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="font-size:13px;color:var(--green-600);"><?php echo htmlspecialchars($booking['equipment_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($booking['owner_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($booking['booking_type'] === 'expert' && $booking['expert_name']): ?>
                            <div style="margin-bottom:16px;padding-top:12px;border-top:1px solid #f3f4f6;">
                                <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:#6b7280;margin-bottom:6px;">EXPERT</div>
                                <div style="font-size:14px;font-weight:600;color:#111827;"><?php echo htmlspecialchars($booking['expert_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($booking['expert_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($booking['agent_name']): ?>
                            <div style="padding-top:12px;border-top:1px solid #f3f4f6;">
                                <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:#6b7280;margin-bottom:6px;">BOOKING AGENT</div>
                                <div style="font-size:14px;font-weight:600;color:#111827;"><?php echo htmlspecialchars($booking['agent_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($booking['agent_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <div class="dash-grid-2">

                <!-- Update Status -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Update Status</h3></div>
                    <div class="dash-card-body">
                        <form method="POST" action="">
                            <?php echo csrf_input_field(); ?>
                            <div class="form-group">
                                <label class="form-label">New Status <span>*</span></label>
                                <select name="new_status" class="form-control" required>
                                    <?php
                                    $statuses = ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'paid'];
                                    foreach ($statuses as $s): ?>
                                        <option value="<?php echo $s; ?>" <?php echo $booking['status'] === $s ? 'selected' : ''; ?>>
                                            <?php echo ucfirst(str_replace('_', ' ', $s)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Note</label>
                                <textarea name="note" class="form-control" rows="2"
                                    placeholder="Reason for status change..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-refresh"></i> Update Status
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Status Timeline -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Status Timeline</h3></div>
                    <div class="dash-card-body">
                        <?php if (empty($status_log)): ?>
                            <p style="font-size:14px;color:#6b7280;">No status history yet.</p>
                        <?php else: ?>
                            <div style="display:flex;flex-direction:column;gap:0;">
                                <?php foreach ($status_log as $index => $log): ?>
                                    <div style="display:flex;gap:12px;padding-bottom:<?php echo $index < count($status_log) - 1 ? '16px' : '0'; ?>;">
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
                                                <div style="font-size:12px;color:#6b7280;"><?php echo htmlspecialchars($log['note'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <?php endif; ?>
                                            <div style="font-size:11px;color:#9ca3af;">
                                                <?php echo format_datetime($log['changed_at']); ?>
                                                <?php if ($log['changed_by_name']): ?>
                                                    &bull; <?php echo htmlspecialchars($log['changed_by_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php endif; ?>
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
</div>

<?php include 'includes/dashboard_footer.php'; ?>