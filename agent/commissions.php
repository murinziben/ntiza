<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_AGENT);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$stmt = $pdo->prepare('
    SELECT total_earnings, mobile_money_no, mobile_money_network, agent_code
    FROM agent_profiles WHERE user_id = ?
');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0) FROM commissions
    WHERE agent_id = ? AND status = 'paid'
");
$stmt->execute([$user['id']]);
$total_paid = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0) FROM commissions
    WHERE agent_id = ? AND status = 'pending'
");
$stmt->execute([$user['id']]);
$total_pending = (float)$stmt->fetchColumn();

$page_num = max(1, (int)($_GET['page'] ?? 1));

$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM commissions c
    JOIN bookings b ON b.id = c.booking_id
    WHERE c.agent_id = ?
");
$count_stmt->execute([$user['id']]);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/agent/commissions.php';

$stmt = $pdo->prepare("
    SELECT c.id, c.amount, c.rate_percent, c.status, c.paid_at, c.created_at,
           b.booking_ref, b.total_amount AS booking_amount, b.service_date
    FROM commissions c
    JOIN bookings b ON b.id = c.booking_id
    WHERE c.agent_id = ?
    ORDER BY c.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute([$user['id']]);
$commissions = $stmt->fetchAll();

$page_title = 'My Commissions';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Commissions | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>My Commissions</h1>
                <p>Track your earnings from submitted bookings.</p>
            </div>

            <!-- Stats -->
            <div class="stats-grid" style="grid-template-columns:repeat(3,1fr);">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div>
                        <div class="stat-card-value" style="font-size:18px;">
                            <?php echo format_currency($total_paid); ?>
                        </div>
                        <div class="stat-card-label">Total Paid Out</div>
                    </div>
                </div>
                <div class="stat-card kpi-card yellow">
                    <div class="stat-card-icon stat-icon-yellow">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                    <div>
                        <div class="stat-card-value" style="font-size:18px;">
                            <?php echo format_currency($total_pending); ?>
                        </div>
                        <div class="stat-card-label">Pending Payout</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-percent"></i>
                    </div>
                    <div>
                        <div class="stat-card-value">
                            <?php echo COMMISSION_RATE; ?>%
                        </div>
                        <div class="stat-card-label">Commission Rate</div>
                    </div>
                </div>
            </div>

            <!-- Payout Info -->
            <?php if ($profile['mobile_money_no']): ?>
                <div class="alert alert-info" style="margin-bottom:24px;">
                    <i class="fas fa-mobile-screen"></i>
                    Commissions are paid to:
                    <strong><?php echo htmlspecialchars($profile['mobile_money_no'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    (<?php echo htmlspecialchars($profile['mobile_money_network'] ?? '', ENT_QUOTES, 'UTF-8'); ?>).
                    Update in
                    <a href="<?php echo SITE_URL; ?>/agent/profile.php"
                        style="color:#2563eb;font-weight:600;">
                        My Profile
                    </a>.
                </div>
            <?php else: ?>
                <div class="alert alert-warning" style="margin-bottom:24px;">
                    <i class="fas fa-triangle-exclamation"></i>
                    You have not set your mobile money number yet.
                    <a href="<?php echo SITE_URL; ?>/agent/profile.php"
                        style="font-weight:600;margin-left:4px;">
                        Add it now
                    </a>
                    to receive payouts.
                </div>
            <?php endif; ?>

            <!-- Commission History -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        Commission History
                        <span style="font-size:13px;font-weight:400;
                            color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>

                <?php if (empty($commissions)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-money-bill-transfer"></i>
                        <p>No commissions yet. Submit bookings to earn commissions.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Booking Ref</th>
                                    <th>Service Date</th>
                                    <th>Booking Amount</th>
                                    <th>Rate</th>
                                    <th>Commission</th>
                                    <th>Status</th>
                                    <th>Paid On</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($commissions as $c): ?>
                                    <tr>
                                        <td>
                                            <span style="font-size:12px;font-weight:700;
                                                color:#16a34a;">
                                                <?php echo htmlspecialchars($c['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_date($c['service_date']); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_currency($c['booking_amount']); ?>
                                        </td>
                                        <td style="font-size:13px;color:#6b7280;">
                                            <?php echo $c['rate_percent']; ?>%
                                        </td>
                                        <td style="font-size:15px;font-weight:700;
                                            color:#16a34a;">
                                            <?php echo format_currency($c['amount']); ?>
                                        </td>
                                        <td>
                                            <span class="status-badge
                                                <?php echo $c['status'] === 'paid'
                                                    ? 'status-completed'
                                                    : 'status-pending'; ?>">
                                                <?php echo ucfirst($c['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo $c['paid_at']
                                                ? format_date($c['paid_at'])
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