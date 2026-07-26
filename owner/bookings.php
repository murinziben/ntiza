<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user = get_logged_in_user();
$pdo  = get_db_connection();

// Handle accept / decline / complete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/owner/bookings.php');
    }

    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = sanitize_input($_POST['action'] ?? '');

    // Verify booking belongs to this owner
    $stmt = $pdo->prepare("
        SELECT b.*, e.name AS equipment_name,
               f.full_name AS farmer_name, f.email AS farmer_email
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        JOIN users f     ON f.id = b.farmer_id
        WHERE b.id = ? AND e.owner_id = ?
    ");
    $stmt->execute([$booking_id, $user['id']]);
    $booking = $stmt->fetch();

    if (!$booking) {
        set_flash_message('error', 'Booking not found.');
        redirect(SITE_URL . '/owner/bookings.php');
    }

    if ($action === 'confirm' && $booking['status'] === 'pending') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = ?")
                ->execute([$booking_id]);

            log_booking_status($booking_id, 'pending', 'confirmed', $user['id'], 'Confirmed by equipment owner');

            create_notification(
                $booking['farmer_id'],
                'Booking Confirmed',
                'Your booking ' . $booking['booking_ref'] . ' for ' . $booking['equipment_name'] . ' has been confirmed.',
                'booking'
            );

            email_booking_confirmed(
                $booking['farmer_email'],
                $booking['farmer_name'],
                $booking['booking_ref'],
                $booking['equipment_name'],
                format_date($booking['service_date']),
                $user['full_name'],
                $user['phone'] ?? 'N/A'
            );

            $pdo->commit();
            set_flash_message('success', 'Booking confirmed. Farmer has been notified.');
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', 'Action failed. Please try again.');
        }
    }

    if ($action === 'decline' && $booking['status'] === 'pending') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?")
                ->execute([$booking_id]);

            log_booking_status($booking_id, 'pending', 'cancelled', $user['id'], 'Declined by equipment owner');

            create_notification(
                $booking['farmer_id'],
                'Booking Declined',
                'Your booking ' . $booking['booking_ref'] . ' for ' . $booking['equipment_name'] . ' has been declined.',
                'booking'
            );

            email_booking_cancelled(
                $booking['farmer_email'],
                $booking['farmer_name'],
                $booking['booking_ref'],
                $booking['equipment_name'],
                'the equipment owner'
            );

            $pdo->commit();
            set_flash_message('success', 'Booking declined. Farmer has been notified.');
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', 'Action failed. Please try again.');
        }
    }

    if ($action === 'complete' && $booking['status'] === 'confirmed') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?")
                ->execute([$booking_id]);

            log_booking_status($booking_id, 'confirmed', 'completed', $user['id'], 'Marked completed by owner');

            create_notification(
                $booking['farmer_id'],
                'Service Completed',
                'Your booking ' . $booking['booking_ref'] . ' has been marked as completed.',
                'booking'
            );

            email_booking_completed(
                $booking['farmer_email'],
                $booking['farmer_name'],
                $booking['booking_ref'],
                $booking['equipment_name']
            );

            // Auto-calculate commission if agent was involved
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

            $pdo->commit();
            set_flash_message('success', 'Booking marked as completed.');
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', 'Action failed. Please try again.');
        }
    }

    redirect(SITE_URL . '/owner/bookings.php');
}

$status_filter = sanitize_input($_GET['status'] ?? '');
$page_num      = max(1, (int)($_GET['page']     ?? 1));

$where  = ['e.owner_id = ?'];
$params = [$user['id']];

if (!empty($status_filter)) {
    $where[]  = 'b.status = ?';
    $params[] = $status_filter;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    JOIN users f     ON f.id = b.farmer_id
    $where_sql
");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/owner/bookings.php?' . http_build_query(
    array_filter(['status' => $status_filter])
);

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date, b.service_time,
           b.duration, b.district, b.status, b.total_amount,
           b.notes, b.created_at, b.agent_id,
           e.name      AS equipment_name,
           e.pricing_unit,
           f.full_name AS farmer_name,
           f.phone     AS farmer_phone,
           a.full_name AS agent_name
    FROM bookings b
    JOIN equipment e ON e.id  = b.equipment_id
    JOIN users f     ON f.id  = b.farmer_id
    LEFT JOIN users a ON a.id = b.agent_id
    $where_sql
    ORDER BY
        CASE b.status WHEN 'pending' THEN 0 ELSE 1 END,
        b.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$page_title = 'Booking Requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>Booking Requests</h1>
                <p>Review and manage all booking requests for your equipment.</p>
            </div>

            <!-- Status Filters -->
            <div class="dash-card" style="margin-bottom:20px;">
                <div class="dash-card-body" style="padding:14px 20px;">
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php
                        $filters = [
                            ''            => 'All',
                            'pending'     => 'Pending',
                            'confirmed'   => 'Confirmed',
                            'in_progress' => 'In Progress',
                            'completed'   => 'Completed',
                            'cancelled'   => 'Cancelled',
                        ];
                        foreach ($filters as $val => $label): ?>
                            <a href="?status=<?php echo $val; ?>"
                                class="btn btn-sm <?php echo $status_filter === $val ? 'btn-primary' : 'btn-outline'; ?>">
                                <?php echo $label; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        Bookings
                        <span style="font-size:13px;font-weight:400;color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>
                <?php if (empty($bookings)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-calendar-xmark"></i>
                        <p>No bookings found.</p>
                    </div>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:0;">
                        <?php foreach ($bookings as $b): ?>
                            <div style="padding:20px;border-bottom:1px solid #f3f4f6;<?php echo $b['status'] === 'pending' ? 'background:#fffbeb;border-left:4px solid #d97706;' : ''; ?>">
                                <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;">

                                    <div style="flex:1;min-width:0;">
                                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                                            <span style="font-size:13px;font-weight:700;color:var(--green-600);">
                                                <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <span class="status-badge status-<?php echo $b['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $b['status'])); ?>
                                            </span>
                                            <?php if ($b['agent_name']): ?>
                                                <span style="font-size:11px;background:#dbeafe;color:#2563eb;padding:2px 8px;border-radius:99px;font-weight:600;">
                                                    Via Agent: <?php echo htmlspecialchars($b['agent_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <div style="font-size:15px;font-weight:600;color:#111827;margin-bottom:6px;">
                                            <?php echo htmlspecialchars($b['equipment_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>

                                        <div style="display:flex;gap:20px;flex-wrap:wrap;font-size:13px;color:#6b7280;">
                                            <span>
                                                <i class="fas fa-user" style="margin-right:4px;color:var(--green-600);"></i>
                                                <?php echo htmlspecialchars($b['farmer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if ($b['farmer_phone']): ?>
                                                    &bull; <?php echo htmlspecialchars($b['farmer_phone'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php endif; ?>
                                            </span>
                                            <span>
                                                <i class="fas fa-calendar" style="margin-right:4px;color:var(--green-600);"></i>
                                                <?php echo format_date($b['service_date']); ?>
                                                <?php if ($b['service_time']): ?>
                                                    at <?php echo $b['service_time']; ?>
                                                <?php endif; ?>
                                            </span>
                                            <?php if ($b['district']): ?>
                                                <span>
                                                    <i class="fas fa-location-dot" style="margin-right:4px;color:var(--green-600);"></i>
                                                    <?php echo htmlspecialchars($b['district'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($b['duration']): ?>
                                                <span>
                                                    <i class="fas fa-clock" style="margin-right:4px;color:var(--green-600);"></i>
                                                    <?php echo $b['duration']; ?>
                                                    <?php echo $b['pricing_unit'] === 'hectare' ? 'ha' : 'hrs'; ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($b['total_amount']): ?>
                                                <span style="font-weight:700;color:var(--green-600);">
                                                    <?php echo format_currency($b['total_amount']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($b['notes']): ?>
                                            <div style="margin-top:8px;font-size:13px;color:#6b7280;background:#f9fafb;padding:8px 12px;border-radius:6px;border-left:3px solid #e5e7eb;">
                                                <i class="fas fa-note-sticky" style="margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['notes'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end;">
                                        <?php if ($b['status'] === 'pending'): ?>
                                            <form method="POST">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                <input type="hidden" name="action" value="confirm">
                                                <button type="submit" class="btn btn-primary"
                                                    onclick="return confirm('Accept this booking request?')">
                                                    <i class="fas fa-check"></i> Accept
                                                </button>
                                            </form>
                                            <form method="POST">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                <input type="hidden" name="action" value="decline">
                                                <button type="submit" class="btn btn-danger"
                                                    onclick="return confirm('Decline this booking request?')">
                                                    <i class="fas fa-times"></i> Decline
                                                </button>
                                            </form>
                                        <?php elseif ($b['status'] === 'confirmed'): ?>
                                            <form method="POST">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                                <input type="hidden" name="action" value="complete">
                                                <button type="submit" class="btn btn-primary"
                                                    onclick="return confirm('Mark this service as completed?')">
                                                    <i class="fas fa-flag-checkered"></i> Mark Complete
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <a href="<?php echo SITE_URL; ?>/owner/booking_detail.php?id=<?php echo $b['id']; ?>"
                                                class="btn btn-outline btn-sm">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        <?php endif; ?>
                                    </div>

                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php echo render_pagination($page_num, $total_pages, $pagination_url, $total_records); ?>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<?php include 'includes/dashboard_footer.php'; ?>