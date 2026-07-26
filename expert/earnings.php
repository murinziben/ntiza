<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_EXPERT);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(p.amount), 0)
    FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    WHERE b.expert_id = ? AND p.status = 'successful' AND p.verified = 1
");
$stmt->execute([$user['id']]);
$total_earnings = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings
    WHERE expert_id = ? AND status = 'completed'
");
$stmt->execute([$user['id']]);
$completed_count = (int)$stmt->fetchColumn();

$page_num = max(1, (int)($_GET['page'] ?? 1));

$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    WHERE b.expert_id = ?
");
$count_stmt->execute([$user['id']]);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/expert/earnings.php';

$stmt = $pdo->prepare("
    SELECT p.id, p.amount, p.status, p.paid_at, p.flutterwave_ref,
           b.booking_ref, b.service_date,
           f.full_name AS farmer_name
    FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    JOIN users f    ON f.id = b.farmer_id
    WHERE b.expert_id = ?
    ORDER BY p.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute([$user['id']]);
$payments = $stmt->fetchAll();

$page_title = 'Earnings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Earnings | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>Earnings</h1>
                <p>Track your income from consultations.</p>
            </div>

            <div class="stats-grid" style="grid-template-columns:repeat(2,1fr);
                margin-bottom:28px;">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div>
                        <div class="stat-card-value">
                            <?php echo format_currency($total_earnings); ?>
                        </div>
                        <div class="stat-card-label">Total Earnings</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-flag-checkered"></i>
                    </div>
                    <div>
                        <div class="stat-card-value"><?php echo $completed_count; ?></div>
                        <div class="stat-card-label">Completed Consultations</div>
                    </div>
                </div>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        Payment History
                        <span style="font-size:13px;font-weight:400;color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>
                <?php if (empty($payments)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-money-bill-wave"></i>
                        <p>No payment records yet.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Booking</th>
                                    <th>Farmer</th>
                                    <th>Service Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Paid On</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $p): ?>
                                    <tr>
                                        <td style="font-size:12px;font-weight:700;
                                            color:#16a34a;">
                                            <?php echo htmlspecialchars($p['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($p['farmer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_date($p['service_date']); ?>
                                        </td>
                                        <td style="font-size:14px;font-weight:700;
                                            color:#16a34a;">
                                            <?php echo format_currency($p['amount']); ?>
                                        </td>
                                        <td>
                                            <span class="status-badge
                                                <?php echo $p['status'] === 'successful'
                                                    ? 'status-completed'
                                                    : ($p['status'] === 'failed'
                                                        ? 'status-cancelled'
                                                        : 'status-pending'); ?>">
                                                <?php echo ucfirst($p['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo $p['paid_at']
                                                ? format_date($p['paid_at'])
                                                : '-'; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php echo render_pagination($page_num, $total_pages, $pagination_url, $total_records); ?>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>
<?php include 'includes/dashboard_footer.php'; ?>