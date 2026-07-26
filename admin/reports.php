<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo = get_db_connection();

// Total revenue by month (last 6 months)
$stmt = $pdo->query("
    SELECT DATE_FORMAT(paid_at, '%b %Y') AS month,
           SUM(amount) AS total
    FROM payments
    WHERE status = 'successful' AND verified = 1
      AND paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(paid_at, '%Y-%m')
    ORDER BY paid_at ASC
");
$monthly_revenue = $stmt->fetchAll();

// Bookings by status
$stmt = $pdo->query("
    SELECT status, COUNT(*) AS total
    FROM bookings
    GROUP BY status
    ORDER BY total DESC
");
$bookings_by_status = $stmt->fetchAll();

// Bookings by type
$stmt = $pdo->query("
    SELECT booking_type, COUNT(*) AS total
    FROM bookings
    GROUP BY booking_type
");
$bookings_by_type = $stmt->fetchAll();

// Top districts by bookings
$stmt = $pdo->query("
    SELECT district, COUNT(*) AS total
    FROM bookings
    WHERE district IS NOT NULL AND district != ''
    GROUP BY district
    ORDER BY total DESC
    LIMIT 8
");
$top_districts = $stmt->fetchAll();

// Top agents by commissions
$stmt = $pdo->query("
    SELECT u.full_name, ap.agent_code,
           SUM(c.amount) AS total_earned,
           COUNT(c.id)   AS total_bookings
    FROM commissions c
    JOIN users u ON u.id = c.agent_id
    LEFT JOIN agent_profiles ap ON ap.user_id = c.agent_id
    GROUP BY c.agent_id
    ORDER BY total_earned DESC
    LIMIT 5
");
$top_agents = $stmt->fetchAll();

// Top equipment by bookings
$stmt = $pdo->query("
    SELECT e.name, e.type, COUNT(b.id) AS total_bookings
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    WHERE b.booking_type = 'equipment'
    GROUP BY b.equipment_id
    ORDER BY total_bookings DESC
    LIMIT 5
");
$top_equipment = $stmt->fetchAll();

// Summary totals
$stmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'successful' AND verified = 1");
$total_revenue = (float)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'completed'");
$total_completed = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin'");
$total_users = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE status = 'paid'");
$total_commissions = (float)$stmt->fetchColumn();

$page_title = 'Reports';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>Reports &amp; Analytics</h1>
                <p>Platform performance overview and key metrics.</p>
            </div>

            <!-- Summary Stats -->
            <div class="stats-grid" style="margin-bottom:28px;">
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo format_currency($total_revenue); ?></div>
                        <div class="stat-card-label">Total Revenue</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-flag-checkered"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo number_format($total_completed); ?></div>
                        <div class="stat-card-label">Completed Bookings</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo number_format($total_users); ?></div>
                        <div class="stat-card-label">Total Users</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-purple">
                        <i class="fas fa-money-bill-transfer"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo format_currency($total_commissions); ?></div>
                        <div class="stat-card-label">Commissions Paid</div>
                    </div>
                </div>
            </div>

            <div class="dash-grid-2">

                <!-- Bookings by Status -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Bookings by Status</h3></div>
                    <div class="dash-card-body">
                        <?php if (empty($bookings_by_status)): ?>
                            <div class="dash-empty" style="padding:24px;"><i class="fas fa-chart-pie"></i><p>No data yet.</p></div>
                        <?php else: ?>
                            <?php
                            $total_b = array_sum(array_column($bookings_by_status, 'total'));
                            foreach ($bookings_by_status as $row):
                                $pct = $total_b > 0 ? round(($row['total'] / $total_b) * 100) : 0;
                            ?>
                                <div style="margin-bottom:14px;">
                                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                                        <span style="font-size:13px;font-weight:500;color:#374151;">
                                            <?php echo ucfirst(str_replace('_', ' ', $row['status'])); ?>
                                        </span>
                                        <span style="font-size:13px;color:#6b7280;">
                                            <?php echo number_format($row['total']); ?> (<?php echo $pct; ?>%)
                                        </span>
                                    </div>
                                    <div style="height:8px;background:#f3f4f6;border-radius:999px;overflow:hidden;">
                                        <div style="height:100%;width:<?php echo $pct; ?>%;background:var(--green-600);border-radius:999px;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Bookings by Type -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Bookings by Type</h3></div>
                    <div class="dash-card-body">
                        <?php if (empty($bookings_by_type)): ?>
                            <div class="dash-empty" style="padding:24px;"><i class="fas fa-chart-pie"></i><p>No data yet.</p></div>
                        <?php else: ?>
                            <?php
                            $total_t = array_sum(array_column($bookings_by_type, 'total'));
                            foreach ($bookings_by_type as $row):
                                $pct = $total_t > 0 ? round(($row['total'] / $total_t) * 100) : 0;
                                $color = $row['booking_type'] === 'equipment' ? 'var(--green-600)' : '#2563eb';
                            ?>
                                <div style="margin-bottom:14px;">
                                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                                        <span style="font-size:13px;font-weight:500;color:#374151;">
                                            <?php echo ucfirst($row['booking_type']); ?> Bookings
                                        </span>
                                        <span style="font-size:13px;color:#6b7280;">
                                            <?php echo number_format($row['total']); ?> (<?php echo $pct; ?>%)
                                        </span>
                                    </div>
                                    <div style="height:8px;background:#f3f4f6;border-radius:999px;overflow:hidden;">
                                        <div style="height:100%;width:<?php echo $pct; ?>%;background:<?php echo $color; ?>;border-radius:999px;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Top Districts -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Top Districts by Bookings</h3></div>
                    <?php if (empty($top_districts)): ?>
                        <div class="dash-empty"><i class="fas fa-map"></i><p>No district data yet.</p></div>
                    <?php else: ?>
                        <div style="overflow-x:auto;">
                            <table class="dash-table">
                                <thead>
                                    <tr><th>District</th><th>Bookings</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_districts as $d): ?>
                                        <tr>
                                            <td style="font-weight:500;"><?php echo htmlspecialchars($d['district'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td style="font-weight:700;color:var(--green-600);"><?php echo number_format($d['total']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Top Agents -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Top Agents by Earnings</h3></div>
                    <?php if (empty($top_agents)): ?>
                        <div class="dash-empty"><i class="fas fa-handshake"></i><p>No agent data yet.</p></div>
                    <?php else: ?>
                        <div style="overflow-x:auto;">
                            <table class="dash-table">
                                <thead>
                                    <tr><th>Agent</th><th>Code</th><th>Bookings</th><th>Earned</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_agents as $a): ?>
                                        <tr>
                                            <td style="font-weight:500;font-size:13px;"><?php echo htmlspecialchars($a['full_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td style="font-size:12px;color:var(--green-600);font-weight:600;"><?php echo htmlspecialchars($a['agent_code'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td style="font-size:13px;"><?php echo $a['total_bookings']; ?></td>
                                            <td style="font-size:13px;font-weight:700;color:var(--green-600);"><?php echo format_currency($a['total_earned']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

            <!-- Top Equipment -->
            <div class="dash-card">
                <div class="dash-card-header"><h3>Most Booked Equipment</h3></div>
                <?php if (empty($top_equipment)): ?>
                    <div class="dash-empty"><i class="fas fa-tractor"></i><p>No equipment booking data yet.</p></div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr><th>Equipment</th><th>Type</th><th>Total Bookings</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_equipment as $e): ?>
                                    <tr>
                                        <td style="font-weight:500;"><?php echo htmlspecialchars($e['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($e['type'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="font-weight:700;color:var(--green-600);"><?php echo $e['total_bookings']; ?></td>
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