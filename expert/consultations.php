<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_EXPERT);

$user = get_logged_in_user();
$pdo  = get_db_connection();

// Handle accept / decline / complete via GET quick action
if (!empty($_GET['action']) && !empty($_GET['id'])) {
    $booking_id = (int)$_GET['id'];
    $action     = sanitize_input($_GET['action']);

    $stmt = $pdo->prepare("
        SELECT b.*, f.full_name AS farmer_name, f.email AS farmer_email
        FROM bookings b
        JOIN users f ON f.id = b.farmer_id
        WHERE b.id = ? AND b.expert_id = ?
    ");
    $stmt->execute([$booking_id, $user['id']]);
    $booking = $stmt->fetch();

    if ($booking) {
        if ($action === 'confirm' && $booking['status'] === 'pending') {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = ?")
                    ->execute([$booking_id]);
                log_booking_status($booking_id, 'pending', 'confirmed',
                    $user['id'], 'Confirmed by expert');
                create_notification($booking['farmer_id'], 'Consultation Confirmed',
                    'Your consultation ' . $booking['booking_ref'] .
                    ' with ' . $user['full_name'] . ' has been confirmed.',
                    'booking');
                email_booking_confirmed(
                    $booking['farmer_email'], $booking['farmer_name'],
                    $booking['booking_ref'], 'Expert Consultation',
                    format_date($booking['service_date']),
                    $user['full_name'], $user['phone'] ?? 'N/A'
                );
                $pdo->commit();
                set_flash_message('success', 'Consultation confirmed. Farmer notified.');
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
                log_booking_status($booking_id, 'pending', 'cancelled',
                    $user['id'], 'Declined by expert');
                create_notification($booking['farmer_id'], 'Consultation Declined',
                    'Your consultation request ' . $booking['booking_ref'] .
                    ' has been declined.',
                    'booking');
                email_booking_cancelled(
                    $booking['farmer_email'], $booking['farmer_name'],
                    $booking['booking_ref'], 'Expert Consultation',
                    'the expert'
                );
                $pdo->commit();
                set_flash_message('success', 'Consultation declined. Farmer notified.');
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
                log_booking_status($booking_id, 'confirmed', 'completed',
                    $user['id'], 'Marked complete by expert');
                create_notification($booking['farmer_id'], 'Consultation Completed',
                    'Your consultation ' . $booking['booking_ref'] .
                    ' has been marked as completed.',
                    'booking');
                email_booking_completed(
                    $booking['farmer_email'], $booking['farmer_name'],
                    $booking['booking_ref'], 'Expert Consultation'
                );
                $pdo->commit();
                set_flash_message('success', 'Consultation marked as completed.');
            } catch (Exception $e) {
                $pdo->rollBack();
                set_flash_message('error', 'Action failed. Please try again.');
            }
        }
    }

    redirect(SITE_URL . '/expert/consultations.php');
}

$status_filter = sanitize_input($_GET['status'] ?? '');
$page_num      = max(1, (int)($_GET['page']     ?? 1));

$where  = ['b.expert_id = ?'];
$params = [$user['id']];

if (!empty($status_filter)) {
    $where[]  = 'b.status = ?';
    $params[] = $status_filter;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN users f ON f.id = b.farmer_id
    $where_sql
");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/expert/consultations.php?' . http_build_query(
    array_filter(['status' => $status_filter])
);

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date, b.service_time,
           b.duration, b.district, b.status, b.total_amount,
           b.notes, b.created_at,
           f.full_name AS farmer_name, f.phone AS farmer_phone,
           a.full_name AS agent_name
    FROM bookings b
    JOIN users f      ON f.id  = b.farmer_id
    LEFT JOIN users a ON a.id  = b.agent_id
    $where_sql
    ORDER BY CASE b.status WHEN 'pending' THEN 0 ELSE 1 END,
             b.service_date ASC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$consultations = $stmt->fetchAll();

$page_title = 'My Consultations';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consultations | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>My Consultations</h1>
                <p>Review and manage all consultation booking requests.</p>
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
                            'completed'   => 'Completed',
                            'cancelled'   => 'Cancelled',
                        ];
                        foreach ($filters as $val => $label): ?>
                            <a href="?status=<?php echo $val; ?>"
                                class="btn btn-sm
                                <?php echo $status_filter === $val
                                    ? 'btn-primary' : 'btn-outline'; ?>">
                                <?php echo $label; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        Consultations
                        <span style="font-size:13px;font-weight:400;
                            color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>

                <?php if (empty($consultations)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-comments"></i>
                        <p>No consultations found.</p>
                    </div>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:0;">
                        <?php foreach ($consultations as $c): ?>
                            <div style="padding:20px;border-bottom:1px solid #f3f4f6;
                                <?php echo $c['status'] === 'pending'
                                    ? 'background:#fffbeb;border-left:4px solid #d97706;'
                                    : ''; ?>">
                                <div style="display:flex;align-items:flex-start;
                                    justify-content:space-between;
                                    flex-wrap:wrap;gap:12px;">

                                    <div style="flex:1;min-width:0;">
                                        <div style="display:flex;align-items:center;
                                            gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                                            <span style="font-size:13px;font-weight:700;
                                                color:#16a34a;">
                                                <?php echo htmlspecialchars($c['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <span class="status-badge
                                                status-<?php echo $c['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $c['status'])); ?>
                                            </span>
                                            <?php if ($c['agent_name']): ?>
                                                <span style="font-size:11px;background:#dbeafe;
                                                    color:#2563eb;padding:2px 8px;
                                                    border-radius:999px;font-weight:600;">
                                                    Via:
                                                    <?php echo htmlspecialchars($c['agent_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <div style="font-size:15px;font-weight:600;
                                            color:#111827;margin-bottom:6px;">
                                            <?php echo htmlspecialchars($c['farmer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>

                                        <div style="display:flex;gap:16px;
                                            flex-wrap:wrap;font-size:13px;color:#6b7280;">
                                            <?php if ($c['farmer_phone']): ?>
                                                <span>
                                                    <i class="fas fa-phone"
                                                        style="color:#16a34a;margin-right:4px;"></i>
                                                    <?php echo htmlspecialchars($c['farmer_phone'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <span>
                                                <i class="fas fa-calendar"
                                                    style="color:#16a34a;margin-right:4px;"></i>
                                                <?php echo format_date($c['service_date']); ?>
                                                <?php if ($c['service_time']): ?>
                                                    at <?php echo $c['service_time']; ?>
                                                <?php endif; ?>
                                            </span>
                                            <?php if ($c['district']): ?>
                                                <span>
                                                    <i class="fas fa-location-dot"
                                                        style="color:#16a34a;margin-right:4px;"></i>
                                                    <?php echo htmlspecialchars($c['district'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($c['duration']): ?>
                                                <span>
                                                    <i class="fas fa-clock"
                                                        style="color:#16a34a;margin-right:4px;"></i>
                                                    <?php echo $c['duration']; ?> hrs
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($c['total_amount']): ?>
                                                <span style="font-weight:700;color:#16a34a;">
                                                    <?php echo format_currency($c['total_amount']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($c['notes']): ?>
                                            <div style="margin-top:8px;font-size:13px;
                                                color:#6b7280;background:#f9fafb;
                                                padding:8px 12px;border-radius:6px;
                                                border-left:3px solid #e5e7eb;">
                                                <i class="fas fa-note-sticky"
                                                    style="margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($c['notes'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div style="display:flex;flex-direction:column;
                                        gap:8px;align-items:flex-end;">
                                        <?php if ($c['status'] === 'pending'): ?>
                                            <a href="?id=<?php echo $c['id']; ?>&action=confirm"
                                                class="btn btn-primary"
                                                onclick="return confirm('Accept this consultation?')">
                                                <i class="fas fa-check"></i> Accept
                                            </a>
                                            <a href="?id=<?php echo $c['id']; ?>&action=decline"
                                                class="btn btn-danger"
                                                onclick="return confirm('Decline this consultation?')">
                                                <i class="fas fa-times"></i> Decline
                                            </a>
                                        <?php elseif ($c['status'] === 'confirmed'): ?>
                                            <a href="?id=<?php echo $c['id']; ?>&action=complete"
                                                class="btn btn-primary"
                                                onclick="return confirm('Mark this consultation as completed?')">
                                                <i class="fas fa-flag-checkered"></i>
                                                Mark Complete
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