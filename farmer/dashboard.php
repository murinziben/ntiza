<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user = get_logged_in_user();
$pdo  = get_db_connection();

// ── Stats ────────────────────────────────────────────────────
$stmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE farmer_id = ?');
$stmt->execute([$user['id']]);
$total_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE farmer_id=? AND status='pending'");
$stmt->execute([$user['id']]);
$pending_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE farmer_id=? AND status='confirmed'");
$stmt->execute([$user['id']]);
$confirmed_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE farmer_id=? AND status='completed'");
$stmt->execute([$user['id']]);
$completed_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE farmer_id=? AND status='cancelled'");
$stmt->execute([$user['id']]);
$cancelled_bookings = (int)$stmt->fetchColumn();

// ── Chart 1: My bookings by status (Doughnut) ───────────────
$chart1_labels = ['Pending','Confirmed','Completed','Cancelled'];
$chart1_values = [$pending_bookings, $confirmed_bookings, $completed_bookings, $cancelled_bookings];
$chart1_colors = ['#d97706','#2563eb','#16a34a','#dc2626'];

// ── Chart 2: My monthly bookings last 6 months (Bar) ─────────
$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(created_at,'%b')    AS lbl,
           DATE_FORMAT(created_at,'%Y-%m') AS mo,
           COUNT(*) AS cnt
    FROM bookings
    WHERE farmer_id = ?
      AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl
    ORDER BY mo ASC
");
$stmt->execute([$user['id']]);
$mb_raw = $stmt->fetchAll();
$mb_map = [];
foreach ($mb_raw as $r) { $mb_map[$r['mo']] = $r['cnt']; }
$mb_labels = [];
$mb_values = [];
for ($i = 5; $i >= 0; $i--) {
    $mb_labels[] = date('M', strtotime("-$i months"));
    $mb_values[] = (int)($mb_map[date('Y-m', strtotime("-$i months"))] ?? 0);
}

// ── Chart 3: Equipment vs Expert split (Doughnut) ────────────
$stmt = $pdo->prepare("
    SELECT booking_type, COUNT(*) AS cnt
    FROM bookings WHERE farmer_id = ?
    GROUP BY booking_type
");
$stmt->execute([$user['id']]);
$type_raw = $stmt->fetchAll();
$type_labels = [];
$type_values = [];
$type_colors = [];
$type_color_map = ['equipment' => '#16a34a', 'expert' => '#2563eb'];
foreach ($type_raw as $r) {
    $type_labels[] = ucfirst($r['booking_type']);
    $type_values[] = (int)$r['cnt'];
    $type_colors[] = $type_color_map[$r['booking_type']] ?? '#9ca3af';
}
if (empty($type_values)) {
    $type_labels = ['No Data'];
    $type_values = [1];
    $type_colors = ['#e5e7eb'];
}

// ── Recent bookings ──────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.booking_type, b.service_date,
           b.status, b.total_amount, b.created_at,
           e.name       AS equipment_name,
           u.full_name  AS expert_name
    FROM bookings b
    LEFT JOIN equipment e ON e.id  = b.equipment_id
    LEFT JOIN users u     ON u.id  = b.expert_id
    WHERE b.farmer_id = ?
    ORDER BY b.created_at DESC LIMIT 5
");
$stmt->execute([$user['id']]);
$recent_bookings = $stmt->fetchAll();

$stmt = $pdo->prepare('
    SELECT id, title, message, type, is_read, created_at
    FROM notifications WHERE user_id = ?
    ORDER BY created_at DESC LIMIT 5
');
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
$unread_notif = get_unread_notification_count($user['id']);

$page_title = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Farmer Dashboard | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .chart-card {
            background:#fff; border:1px solid #e5e7eb;
            border-radius:12px; padding:20px; margin-bottom:20px;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }
        .chart-card:hover {
            transform:translateY(-3px);
            box-shadow:0 12px 28px rgba(22,163,74,0.10);
        }
        .chart-card-title {
            font-size:14px; font-weight:600; color:#111827;
            margin-bottom:16px; display:flex; align-items:center; gap:8px;
        }
        .chart-card-title i { color:#16a34a; }

        @media (max-width: 1024px) {
            .expert-charts-row { grid-template-columns: 1fr 1fr !important; }
        }
        @media (max-width: 768px) {
            .expert-charts-row { grid-template-columns: 1fr !important; }
        }
    </style>
</head>
<body>

<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php include 'includes/topbar.php'; ?>
        <div class="dashboard-content">

            <?php echo display_flash_message(); ?>

            <!-- Welcome Banner -->
            <div class="welcome-banner">
                <div style="width:52px;height:52px;background:#dcfce7;border-radius:12px;
                    display:flex;align-items:center;justify-content:center;
                    font-size:22px;font-weight:700;color:#16a34a;flex-shrink:0;">
                    <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                </div>
                <div>
                    <h1 style="font-size:18px;font-weight:700;color:#111827;margin-bottom:2px;">
                        Welcome back, <?php echo htmlspecialchars(explode(' ', $user['full_name'])[0], ENT_QUOTES, 'UTF-8'); ?>
                    </h1>
                    <p style="font-size:13px;color:#6b7280;">
                        <?php echo date('l, F j, Y'); ?> &nbsp;&bull;&nbsp; Farmer Dashboard
                    </p>
                </div>
            </div>

            <!-- KPI Stats -->
            <div class="stats-grid">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green"><i class="fas fa-calendar-check"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $total_bookings; ?></div>
                        <div class="stat-card-label">Total Bookings</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange"><i class="fas fa-clock"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $pending_bookings; ?></div>
                        <div class="stat-card-label">Pending</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue"><i class="fas fa-circle-check"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $confirmed_bookings; ?></div>
                        <div class="stat-card-label">Confirmed</div>
                    </div>
                </div>
                <div class="stat-card kpi-card purple">
                    <div class="stat-card-icon stat-icon-purple"><i class="fas fa-flag-checkered"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $completed_bookings; ?></div>
                        <div class="stat-card-label">Completed</div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="quick-actions">
                <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php" class="quick-action-card">
                    <div class="quick-action-icon"><i class="fas fa-tractor"></i></div>
                    <h4>Book Equipment</h4>
                    <p>Find and book machinery</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/farmer/book_expert.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#dbeafe;color:#2563eb;">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <h4>Book Expert</h4>
                    <p>Get professional advice</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#ede9fe;color:#7c3aed;">
                        <i class="fas fa-list-check"></i>
                    </div>
                    <h4>My Bookings</h4>
                    <p>Track all your requests</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/pages/training.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#ffedd5;color:#ea580c;">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <h4>Training</h4>
                    <p>Learn new skills</p>
                </a>
            </div>

            <!-- ═══════════ CHARTS ═══════════ -->
            <div class="expert-charts-row" style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:20px;margin-bottom:24px;">

                <!-- Chart 1: Monthly Booking Activity -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-line"></i>
                        My Monthly Booking Activity
                    </div>
                    <div style="position:relative;height:220px;">
                        <canvas id="farmerMonthlyChart"></canvas>
                    </div>
                </div>

                <!-- Chart 2: Bookings by Status -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-pie"></i>
                        Bookings by Status
                    </div>
                    <div style="position:relative;height:180px;">
                        <canvas id="farmerStatusChart"></canvas>
                    </div>
                </div>

                <!-- Chart 3: Equipment vs Expert -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-pie"></i>
                        Equipment vs Expert
                    </div>
                    <div style="position:relative;height:180px;">
                        <canvas id="farmerTypeChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- Recent Bookings + Notifications -->
            <div class="dash-grid-3">
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Recent Bookings</h3>
                        <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php"
                            class="btn btn-sm btn-outline">View All</a>
                    </div>
                    <?php if (empty($recent_bookings)): ?>
                        <div class="dash-empty">
                            <i class="fas fa-calendar-xmark"></i>
                            <p>No bookings yet.</p>
                            <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php"
                                class="btn btn-primary btn-sm">Book Equipment</a>
                        </div>
                    <?php else: ?>
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Service</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_bookings as $b): ?>
                                    <tr>
                                        <td>
                                            <span style="font-size:11px;font-weight:700;color:#16a34a;">
                                                <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php if ($b['booking_type'] === 'equipment'): ?>
                                                <i class="fas fa-tractor" style="color:#16a34a;margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['equipment_name'] ?? 'Equipment', ENT_QUOTES, 'UTF-8'); ?>
                                            <?php else: ?>
                                                <i class="fas fa-user-tie" style="color:#2563eb;margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['expert_name'] ?? 'Expert', ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo format_date($b['service_date']); ?>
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
                    <?php endif; ?>
                </div>

                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>
                            Notifications
                            <?php if ($unread_notif > 0): ?>
                                <span class="badge-count"
                                    style="background:#16a34a;color:#fff;margin-left:6px;">
                                    <?php echo $unread_notif; ?>
                                </span>
                            <?php endif; ?>
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/farmer/notifications.php"
                            class="btn btn-sm btn-outline">All</a>
                    </div>
                    <?php if (empty($notifications)): ?>
                        <div class="dash-empty" style="padding:28px;">
                            <i class="fas fa-bell-slash"></i>
                            <p>No notifications.</p>
                        </div>
                    <?php else: ?>
                        <div class="notif-list">
                            <?php foreach ($notifications as $n): ?>
                                <div class="notif-item <?php echo !$n['is_read'] ? 'unread' : ''; ?>">
                                    <div class="notif-icon"><i class="fas fa-bell"></i></div>
                                    <div>
                                        <div class="notif-item-title">
                                            <?php echo htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div class="notif-item-msg">
                                            <?php echo htmlspecialchars($n['message'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div class="notif-item-time">
                                            <?php echo format_datetime($n['created_at']); ?>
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

<script>
Chart.defaults.font.family = 'Inter, sans-serif';
Chart.defaults.font.size   = 12;
Chart.defaults.color       = '#6b7280';

// Chart 1: Monthly Activity (Line)
new Chart(document.getElementById('farmerMonthlyChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($mb_labels); ?>,
        datasets: [{
            label: 'Bookings',
            data: <?php echo json_encode($mb_values); ?>,
            borderColor: '#16a34a',
            backgroundColor: 'rgba(22,163,74,0.08)',
            borderWidth: 3,
            pointBackgroundColor: '#16a34a',
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
            pointRadius: 5,
            tension: 0.4,
            fill: true
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#111827', padding: 10,
                callbacks: { label: ctx => ' ' + ctx.parsed.y + ' bookings' }
            }
        },
        scales: {
            x: { grid: { display: false }, border: { display: false } },
            y: { beginAtZero: true, ticks: { stepSize: 1 },
                 grid: { color: '#f3f4f6' }, border: { display: false } }
        }
    }
});

// Chart 2: Bookings by Status (Doughnut)
new Chart(document.getElementById('farmerStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($chart1_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($chart1_values); ?>,
            backgroundColor: <?php echo json_encode($chart1_colors); ?>,
            borderColor: '#fff', borderWidth: 3, hoverOffset: 6
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '60%',
        plugins: {
            legend: { position: 'bottom', labels: { padding: 8, font: { size: 10 }, usePointStyle: true } },
            tooltip: { backgroundColor: '#111827', padding: 10 }
        }
    }
});

// Chart 3: Equipment vs Expert (Doughnut)
new Chart(document.getElementById('farmerTypeChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($type_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($type_values); ?>,
            backgroundColor: <?php echo json_encode($type_colors); ?>,
            borderColor: '#fff', borderWidth: 3, hoverOffset: 6
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '60%',
        plugins: {
            legend: { position: 'bottom', labels: { padding: 8, font: { size: 10 }, usePointStyle: true } },
            tooltip: { backgroundColor: '#111827', padding: 10 }
        }
    }
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>