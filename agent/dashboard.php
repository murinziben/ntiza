<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_AGENT);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$stmt = $pdo->prepare('SELECT agent_code, total_earnings, district, area_of_operation, mobile_money_no, mobile_money_network FROM agent_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

// ── Stats ────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE agent_id=?");
$stmt->execute([$user['id']]);
$total_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE agent_id=? AND status='pending'");
$stmt->execute([$user['id']]);
$pending_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE agent_id=? AND status='completed'");
$stmt->execute([$user['id']]);
$completed_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE agent_id=? AND status='paid'");
$stmt->execute([$user['id']]);
$total_paid = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE agent_id=? AND status='pending'");
$stmt->execute([$user['id']]);
$pending_commission = (float)$stmt->fetchColumn();

// ── Chart 1: Bookings by status (Doughnut) ───────────────────
$stmt = $pdo->prepare("SELECT status, COUNT(*) AS cnt FROM bookings WHERE agent_id=? GROUP BY status");
$stmt->execute([$user['id']]);
$astatus_raw = $stmt->fetchAll();
$astatus_labels = []; $astatus_values = []; $astatus_colors = [];
$sc_map = ['pending'=>'#d97706','confirmed'=>'#2563eb','in_progress'=>'#7c3aed','completed'=>'#16a34a','cancelled'=>'#dc2626'];
foreach ($astatus_raw as $r) {
    $astatus_labels[] = ucfirst(str_replace('_',' ',$r['status']));
    $astatus_values[] = (int)$r['cnt'];
    $astatus_colors[] = $sc_map[$r['status']] ?? '#9ca3af';
}
if (empty($astatus_values)) { $astatus_labels=['No Data']; $astatus_values=[1]; $astatus_colors=['#e5e7eb']; }

// ── Chart 2: Monthly commissions last 6 months (Bar) ─────────
$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(created_at,'%b')    AS lbl,
           DATE_FORMAT(created_at,'%Y-%m') AS mo,
           SUM(amount) AS amt
    FROM commissions WHERE agent_id=?
      AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl ORDER BY mo ASC
");
$stmt->execute([$user['id']]);
$comm_raw = $stmt->fetchAll();
$comm_map = [];
foreach ($comm_raw as $r) { $comm_map[$r['mo']] = $r['amt']; }
$comm_labels = []; $comm_values = [];
for ($i = 5; $i >= 0; $i--) {
    $comm_labels[] = date('M', strtotime("-$i months"));
    $comm_values[] = round($comm_map[date('Y-m', strtotime("-$i months"))] ?? 0);
}

// ── Chart 3: Monthly bookings trend (Line) ───────────────────
$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(created_at,'%b')    AS lbl,
           DATE_FORMAT(created_at,'%Y-%m') AS mo,
           COUNT(*) AS cnt
    FROM bookings WHERE agent_id=?
      AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl ORDER BY mo ASC
");
$stmt->execute([$user['id']]);
$abk_raw = $stmt->fetchAll();
$abk_map = [];
foreach ($abk_raw as $r) { $abk_map[$r['mo']] = $r['cnt']; }
$abk_labels = []; $abk_values = [];
for ($i = 5; $i >= 0; $i--) {
    $abk_labels[] = date('M', strtotime("-$i months"));
    $abk_values[] = (int)($abk_map[date('Y-m', strtotime("-$i months"))] ?? 0);
}

// ── Recent bookings ──────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.booking_type, b.service_date,
           b.status, b.total_amount,
           f.full_name  AS farmer_name,
           e.name       AS equipment_name,
           ex.full_name AS expert_name
    FROM bookings b
    JOIN users f          ON f.id=b.farmer_id
    LEFT JOIN equipment e   ON e.id=b.equipment_id
    LEFT JOIN users ex      ON ex.id=b.expert_id
    WHERE b.agent_id=?
    ORDER BY b.created_at DESC LIMIT 6
");
$stmt->execute([$user['id']]);
$recent_bookings = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id,title,message,type,is_read,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 5');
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
    <title>Agent Dashboard | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .chart-card { background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;
            transition:transform 0.25s ease,box-shadow 0.25s ease; }
        .chart-card:hover { transform:translateY(-3px);box-shadow:0 12px 28px rgba(22,163,74,0.10); }
        .chart-card-title { font-size:14px;font-weight:600;color:#111827;margin-bottom:16px;
            display:flex;align-items:center;gap:8px; }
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
                <div style="flex:1;">
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                        <h1 style="font-size:18px;font-weight:700;color:#111827;">
                            Welcome back, <?php echo htmlspecialchars(explode(' ',$user['full_name'])[0], ENT_QUOTES,'UTF-8'); ?>
                        </h1>
                        <span style="background:#dcfce7;color:#16a34a;font-size:12px;
                            font-weight:700;padding:3px 12px;border-radius:999px;border:1px solid #bbf7d0;">
                            <?php echo htmlspecialchars($profile['agent_code'] ?? 'N/A', ENT_QUOTES,'UTF-8'); ?>
                        </span>
                    </div>
                    <p style="font-size:13px;color:#6b7280;margin-top:2px;">
                        <?php echo date('l, F j, Y'); ?>
                        <?php if ($profile['area_of_operation']): ?>
                            &nbsp;&bull;&nbsp; <?php echo htmlspecialchars($profile['area_of_operation'], ENT_QUOTES,'UTF-8'); ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- Stats -->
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
                    <div class="stat-card-icon stat-icon-blue"><i class="fas fa-money-bill-wave"></i></div>
                    <div>
                        <div class="stat-card-value" style="font-size:16px;"><?php echo format_currency($total_paid); ?></div>
                        <div class="stat-card-label">Commission Earned</div>
                    </div>
                </div>
                <div class="stat-card kpi-card yellow">
                    <div class="stat-card-icon stat-icon-yellow"><i class="fas fa-hourglass-half"></i></div>
                    <div>
                        <div class="stat-card-value" style="font-size:16px;"><?php echo format_currency($pending_commission); ?></div>
                        <div class="stat-card-label">Pending Commission</div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="quick-actions">
                <a href="<?php echo SITE_URL; ?>/agent/bookings.php" class="quick-action-card">
                    <div class="quick-action-icon"><i class="fas fa-plus-circle"></i></div>
                    <h4>Submit Booking</h4><p>Book for a farmer</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/agent/farmers.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#dbeafe;color:#2563eb;">
                        <i class="fas fa-tractor"></i>
                    </div>
                    <h4>My Farmers</h4><p>Manage registered farmers</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/agent/my_bookings.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#ede9fe;color:#7c3aed;">
                        <i class="fas fa-list-check"></i>
                    </div>
                    <h4>Booking History</h4><p>All submitted bookings</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/agent/commissions.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#fef3c7;color:#d97706;">
                        <i class="fas fa-money-bill-transfer"></i>
                    </div>
                    <h4>Commissions</h4><p>Track your earnings</p>
                </a>
            </div>

            <!-- ═══════════ CHARTS ═══════════ -->
            <div class="expert-charts-row" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-bottom:24px;">

                <!-- Chart 1: Bookings by Status -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-pie"></i> Bookings by Status
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="agentStatusChart"></canvas>
                    </div>
                </div>

                <!-- Chart 2: Monthly Commissions -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-bar"></i> Monthly Commissions (RWF)
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="agentCommChart"></canvas>
                    </div>
                </div>

                <!-- Chart 3: Booking Submissions Trend -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-line"></i> Booking Submissions Trend
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="agentTrendChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- Recent Bookings + Notifications -->
            <div class="dash-grid-3">
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Recent Bookings</h3>
                        <a href="<?php echo SITE_URL; ?>/agent/my_bookings.php" class="btn btn-sm btn-outline">View All</a>
                    </div>
                    <?php if (empty($recent_bookings)): ?>
                        <div class="dash-empty">
                            <i class="fas fa-calendar-xmark"></i>
                            <p>No bookings submitted yet.</p>
                            <a href="<?php echo SITE_URL; ?>/agent/bookings.php" class="btn btn-primary btn-sm">Submit First Booking</a>
                        </div>
                    <?php else: ?>
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Farmer</th>
                                    <th>Service</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_bookings as $b): ?>
                                    <tr>
                                        <td style="font-size:11px;font-weight:700;color:#16a34a;">
                                            <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:500;">
                                            <?php echo htmlspecialchars($b['farmer_name'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php if ($b['booking_type']==='equipment'): ?>
                                                <i class="fas fa-tractor" style="color:#16a34a;margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['equipment_name'] ?? 'N/A', ENT_QUOTES,'UTF-8'); ?>
                                            <?php else: ?>
                                                <i class="fas fa-user-tie" style="color:#2563eb;margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['expert_name'] ?? 'N/A', ENT_QUOTES,'UTF-8'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo format_date($b['service_date']); ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $b['status']; ?>">
                                                <?php echo ucfirst(str_replace('_',' ',$b['status'])); ?>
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
                                <span class="badge-count" style="background:#16a34a;color:#fff;margin-left:6px;">
                                    <?php echo $unread_notif; ?>
                                </span>
                            <?php endif; ?>
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/agent/notifications.php" class="btn btn-sm btn-outline">All</a>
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
                                        <div class="notif-item-title"><?php echo htmlspecialchars($n['title'], ENT_QUOTES,'UTF-8'); ?></div>
                                        <div class="notif-item-msg"><?php echo htmlspecialchars($n['message'], ENT_QUOTES,'UTF-8'); ?></div>
                                        <div class="notif-item-time"><?php echo format_datetime($n['created_at']); ?></div>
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

// Chart 1: Bookings by Status Doughnut
new Chart(document.getElementById('agentStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($astatus_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($astatus_values); ?>,
            backgroundColor: <?php echo json_encode($astatus_colors); ?>,
            borderColor: '#fff', borderWidth: 3, hoverOffset: 6
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '62%',
        plugins: {
            legend: { position: 'bottom', labels: { padding: 8, font: { size: 10 }, usePointStyle: true } },
            tooltip: { backgroundColor: '#111827', padding: 10 }
        }
    }
});

// Chart 2: Monthly Commissions Bar
new Chart(document.getElementById('agentCommChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($comm_labels); ?>,
        datasets: [{
            label: 'Commission (RWF)',
            data: <?php echo json_encode($comm_values); ?>,
            backgroundColor: 'rgba(217,119,6,0.80)',
            borderRadius: 6,
            hoverBackgroundColor: '#d97706'
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#111827', padding: 10,
                callbacks: { label: ctx => ' RWF ' + ctx.parsed.y.toLocaleString() } }
        },
        scales: {
            x: { grid: { display: false }, border: { display: false } },
            y: { beginAtZero: true, grid: { color: '#f3f4f6' }, border: { display: false },
                 ticks: { callback: v => v >= 1000 ? (v/1000).toFixed(0)+'k' : v } }
        }
    }
});

// Chart 3: Booking Submissions Trend Line
new Chart(document.getElementById('agentTrendChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($abk_labels); ?>,
        datasets: [{
            label: 'Bookings',
            data: <?php echo json_encode($abk_values); ?>,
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
            tooltip: { backgroundColor: '#111827', padding: 10,
                callbacks: { label: ctx => ' ' + ctx.parsed.y + ' bookings' } }
        },
        scales: {
            x: { grid: { display: false }, border: { display: false } },
            y: { beginAtZero: true, ticks: { stepSize: 1 },
                 grid: { color: '#f3f4f6' }, border: { display: false } }
        }
    }
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>