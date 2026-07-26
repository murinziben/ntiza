<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// Handle mark as paid
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/commissions.php');
    }

    $commission_id = (int)($_POST['commission_id'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT c.*, u.full_name AS agent_name, u.email AS agent_email,
               ap.mobile_money_no, b.booking_ref
        FROM commissions c
        JOIN users u ON u.id = c.agent_id
        LEFT JOIN agent_profiles ap ON ap.user_id = c.agent_id
        JOIN bookings b ON b.id = c.booking_id
        WHERE c.id = ? AND c.status = 'pending'
    ");
    $stmt->execute([$commission_id]);
    $commission = $stmt->fetch();

    if ($commission) {
        $pdo->prepare("UPDATE commissions SET status = 'paid', paid_at = NOW() WHERE id = ?")
            ->execute([$commission_id]);

        // Update agent total earnings
        $pdo->prepare("UPDATE agent_profiles SET total_earnings = total_earnings + ? WHERE user_id = ?")
            ->execute([$commission['amount'], $commission['agent_id']]);

        create_notification(
            $commission['agent_id'],
            'Commission Paid',
            'Your commission of ' . format_currency($commission['amount']) . ' for booking ' . $commission['booking_ref'] . ' has been paid.',
            'payment'
        );

        email_commission_payout(
            $commission['agent_email'],
            $commission['agent_name'],
            $commission['booking_ref'],
            format_currency($commission['amount']),
            $commission['mobile_money_no'] ?? 'N/A'
        );

        log_admin_action($admin['id'], 'Marked commission as paid', 'commission', $commission_id,
            'Amount: ' . $commission['amount']);

        set_flash_message('success', 'Commission marked as paid and agent notified.');
    }

    redirect(SITE_URL . '/admin/commissions.php');
}

$status_filter = sanitize_input($_GET['status'] ?? '');

$where  = [];
$params = [];
if (!empty($status_filter)) {
    $where[]  = 'c.status = ?';
    $params[] = $status_filter;
}
$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT c.id, c.amount, c.rate_percent, c.status, c.paid_at, c.created_at,
           u.full_name AS agent_name, u.email AS agent_email,
           ap.agent_code, ap.mobile_money_no,
           b.booking_ref, b.total_amount AS booking_amount
    FROM commissions c
    JOIN users u       ON u.id  = c.agent_id
    LEFT JOIN agent_profiles ap ON ap.user_id = c.agent_id
    JOIN bookings b    ON b.id  = c.booking_id
    $where_sql
    ORDER BY c.created_at DESC
");
$stmt->execute($params);
$commissions = $stmt->fetchAll();

$stmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE status = 'pending'");
$total_pending = (float)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE status = 'paid'");
$total_paid = (float)$stmt->fetchColumn();

$page_title = 'Commissions';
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

            <?php echo display_flash_message(); ?>

            <div class="page-header">
                <h1>Agent Commissions</h1>
                <p>Manage and process agent commission payouts.</p>
            </div>

            <div class="stats-grid" style="margin-bottom:24px;">
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo format_currency($total_pending); ?></div>
                        <div class="stat-card-label">Pending Payouts</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo format_currency($total_paid); ?></div>
                        <div class="stat-card-label">Total Paid Out</div>
                    </div>
                </div>
            </div>

            <!-- Filter -->
            <div class="dash-card" style="margin-bottom:20px;">
                <div class="dash-card-body" style="padding:14px 20px;">
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php foreach ([''=>'All', 'pending'=>'Pending', 'paid'=>'Paid'] as $val => $label): ?>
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
                    <h3>Commissions (<?php echo count($commissions); ?>)</h3>
                </div>
                <?php if (empty($commissions)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-money-bill-transfer"></i>
                        <p>No commissions found.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Agent</th>
                                    <th>Agent Code</th>
                                    <th>Booking Ref</th>
                                    <th>Booking Amount</th>
                                    <th>Commission</th>
                                    <th>Mobile Money</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($commissions as $c): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight:500;font-size:14px;">
                                                <?php echo htmlspecialchars($c['agent_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div style="font-size:12px;color:#6b7280;">
                                                <?php echo htmlspecialchars($c['agent_email'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td style="font-size:13px;font-weight:600;color:var(--green-600);">
                                            <?php echo htmlspecialchars($c['agent_code'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:12px;font-weight:600;">
                                            <?php echo htmlspecialchars($c['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_currency($c['booking_amount']); ?>
                                        </td>
                                        <td style="font-size:14px;font-weight:700;color:var(--green-600);">
                                            <?php echo format_currency($c['amount']); ?>
                                            <div style="font-size:11px;font-weight:400;color:#6b7280;">
                                                <?php echo $c['rate_percent']; ?>% rate
                                            </div>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($c['mobile_money_no'] ?? 'Not set', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $c['status'] === 'paid' ? 'status-completed' : 'status-pending'; ?>">
                                                <?php echo ucfirst($c['status']); ?>
                                            </span>
                                            <?php if ($c['paid_at']): ?>
                                                <div style="font-size:11px;color:#9ca3af;margin-top:2px;">
                                                    <?php echo format_date($c['paid_at']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($c['status'] === 'pending'): ?>
                                                <form method="POST" style="display:inline;">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="commission_id" value="<?php echo $c['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-primary"
                                                        onclick="return confirm('Mark this commission as paid?')">
                                                        Mark Paid
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span style="font-size:13px;color:#9ca3af;">Paid</span>
                                            <?php endif; ?>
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