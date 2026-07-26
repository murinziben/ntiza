<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user = get_logged_in_user();
$pdo  = get_db_connection();

// ── Stats ────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE owner_id=? AND status!='inactive'");
$stmt->execute([$user['id']]);
$total_equipment = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE owner_id=? AND status='available'");
$stmt->execute([$user['id']]);
$available_equipment = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN equipment e ON e.id=b.equipment_id
    WHERE e.owner_id=? AND b.status='pending'
");
$stmt->execute([$user['id']]);
$pending_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN equipment e ON e.id=b.equipment_id
    WHERE e.owner_id=? AND b.status='completed'
");
$stmt->execute([$user['id']]);
$completed_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(p.amount),0)
    FROM payments p
    JOIN bookings b  ON b.id=p.booking_id
    JOIN equipment e ON e.id=b.equipment_id
    WHERE e.owner_id=? AND p.status='successful' AND p.verified=1
");
$stmt->execute([$user['id']]);
$total_earnings = (float)$stmt->fetchColumn();

// ── Chart 1: Booking status distribution (Doughnut) ─────────
$stmt = $pdo->prepare("
    SELECT b.status, COUNT(*) AS cnt
    FROM bookings b
    JOIN equipment e ON e.id=b.equipment_id
    WHERE e.owner_id=?
    GROUP BY b.status
");
$stmt->execute([$user['id']]);
$bstatus_raw = $stmt->fetchAll();
$bstatus_labels = [];
$bstatus_values = [];
$bstatus_colors = [];
$sc_map = ['pending'=>'#d97706','confirmed'=>'#2563eb','in_progress'=>'#7c3aed','completed'=>'#16a34a','cancelled'=>'#dc2626'];
foreach ($bstatus_raw as $r) {
    $bstatus_labels[] = ucfirst(str_replace('_',' ',$r['status']));
    $bstatus_values[] = (int)$r['cnt'];
    $bstatus_colors[] = $sc_map[$r['status']] ?? '#9ca3af';
}
if (empty($bstatus_values)) {
    $bstatus_labels = ['No Data']; $bstatus_values = [1]; $bstatus_colors = ['#e5e7eb'];
}

// ── Chart 2: Monthly earnings last 6 months (Line) ───────────
$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(p.paid_at,'%b')    AS lbl,
           DATE_FORMAT(p.paid_at,'%Y-%m') AS mo,
           SUM(p.amount) AS rev
    FROM payments p
    JOIN bookings b  ON b.id=p.booking_id
    JOIN equipment e ON e.id=b.equipment_id
    WHERE e.owner_id=? AND p.status='successful' AND p.verified=1
      AND p.paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl ORDER BY mo ASC
");
$stmt->execute([$user['id']]);
$earn_raw = $stmt->fetchAll();
$earn_map = [];
foreach ($earn_raw as $r) { $earn_map[$r['mo']] = $r['rev']; }
$earn_labels = [];
$earn_values = [];
for ($i = 5; $i >= 0; $i--) {
    $earn_labels[] = date('M', strtotime("-$i months"));
    $earn_values[] = round($earn_map[date('Y-m', strtotime("-$i months"))] ?? 0);
}

// ── Chart 3: Equipment bookings comparison (Bar) ─────────────
$stmt = $pdo->prepare("
    SELECT e.name, COUNT(b.id) AS cnt
    FROM equipment e
    LEFT JOIN bookings b ON b.equipment_id=e.id
    WHERE e.owner_id=?
    GROUP BY e.id, e.name ORDER BY cnt DESC LIMIT 5
");
$stmt->execute([$user['id']]);
$eperf_raw    = $stmt->fetchAll();
$eperf_labels = array_column($eperf_raw, 'name');
$eperf_values = array_map('intval', array_column($eperf_raw, 'cnt'));

// ── Pending requests ──────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date, b.duration,
           b.district, b.total_amount, b.created_at,
           e.name AS equipment_name,
           f.full_name AS farmer_name, f.phone AS farmer_phone
    FROM bookings b
    JOIN equipment e ON e.id=b.equipment_id
    JOIN users f     ON f.id=b.farmer_id
    WHERE e.owner_id=? AND b.status='pending'
    ORDER BY b.created_at ASC
");
$stmt->execute([$user['id']]);
$pending_requests = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date, b.status, b.total_amount,
           e.name AS equipment_name, f.full_name AS farmer_name
    FROM bookings b
    JOIN equipment e ON e.id=b.equipment_id
    JOIN users f     ON f.id=b.farmer_id
    WHERE e.owner_id=?
    ORDER BY b.created_at DESC LIMIT 5
");
$stmt->execute([$user['id']]);
$recent_bookings = $stmt->fetchAll();

$page_title = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Dashboard | <?php echo PLATFORM_NAME; ?></title>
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

            <div class="welcome-banner">
                <div style="width:52px;height:52px;background:#dcfce7;border-radius:12px;
                    display:flex;align-items:center;justify-content:center;
                    font-size:22px;font-weight:700;color:#16a34a;flex-shrink:0;">
                    <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                </div>
                <div>
                    <h1 style="font-size:18px;font-weight:700;color:#111827;margin-bottom:2px;">
                        Welcome back, <?php echo htmlspecialchars(explode(' ',$user['full_name'])[0], ENT_QUOTES,'UTF-8'); ?>
                    </h1>
                    <p style="font-size:13px;color:#6b7280;">
                        <?php echo date('l, F j, Y'); ?> &nbsp;&bull;&nbsp; Equipment Owner Dashboard
                    </p>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green"><i class="fas fa-tractor"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $total_equipment; ?></div>
                        <div class="stat-card-label">My Equipment</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue"><i class="fas fa-circle-check"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $available_equipment; ?></div>
                        <div class="stat-card-label">Available Now</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange"><i class="fas fa-clock"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $pending_bookings; ?></div>
                        <div class="stat-card-label">Pending Requests</div>
                    </div>
                </div>
                <div class="stat-card kpi-card purple">
                    <div class="stat-card-icon stat-icon-purple"><i class="fas fa-money-bill-wave"></i></div>
                    <div>
                        <div class="stat-card-value" style="font-size:16px;"><?php echo format_currency($total_earnings); ?></div>
                        <div class="stat-card-label">Total Earnings</div>
                    </div>
                </div>
            </div>

            <!-- ═══════════ CHARTS ═══════════ -->
            <div class="expert-charts-row" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-bottom:24px;">

                <!-- Chart 1: Booking Status -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-pie"></i> Bookings by Status
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="ownerStatusChart"></canvas>
                    </div>
                </div>

                <!-- Chart 2: Monthly Earnings -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-line"></i> Monthly Earnings (RWF)
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="ownerEarningsChart"></canvas>
                    </div>
                </div>

                <!-- Chart 3: Equipment Performance -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-bar"></i> Equipment by Bookings
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="ownerEquipChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- Pending Requests -->
            <?php if (!empty($pending_requests)): ?>
                <div style="margin-bottom:24px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
                        <h3 style="font-size:16px;font-weight:600;color:#111827;">
                            <span style="display:inline-block;width:10px;height:10px;background:#d97706;border-radius:50%;margin-right:8px;"></span>
                            Pending Booking Requests (<?php echo count($pending_requests); ?>)
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/owner/bookings.php" class="btn btn-sm btn-outline">View All</a>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:12px;">
                        <?php foreach ($pending_requests as $req): ?>
                            <div style="background:#fff;border:1px solid #e5e7eb;
                                border-left:4px solid #d97706;border-radius:10px;
                                padding:16px 20px;display:flex;align-items:center;
                                justify-content:space-between;flex-wrap:wrap;gap:12px;">
                                <div>
                                    <div style="font-size:14px;font-weight:600;color:#111827;margin-bottom:4px;">
                                        <?php echo htmlspecialchars($req['equipment_name'], ENT_QUOTES,'UTF-8'); ?>
                                        <span style="font-size:12px;font-weight:400;color:#16a34a;margin-left:8px;">
                                            <?php echo htmlspecialchars($req['booking_ref'], ENT_QUOTES,'UTF-8'); ?>
                                        </span>
                                    </div>
                                    <div style="font-size:13px;color:#6b7280;display:flex;gap:16px;flex-wrap:wrap;">
                                        <span><i class="fas fa-user" style="color:#16a34a;margin-right:4px;"></i><?php echo htmlspecialchars($req['farmer_name'], ENT_QUOTES,'UTF-8'); ?></span>
                                        <span><i class="fas fa-calendar" style="color:#16a34a;margin-right:4px;"></i><?php echo format_date($req['service_date']); ?></span>
                                        <?php if ($req['total_amount']): ?>
                                            <span style="font-weight:700;color:#16a34a;"><?php echo format_currency($req['total_amount']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="display:flex;gap:8px;">
                                    <a href="<?php echo SITE_URL; ?>/owner/booking_detail.php?id=<?php echo $req['id']; ?>&action=confirm"
                                        class="btn btn-primary btn-sm">
                                        <i class="fas fa-check"></i> Accept
                                    </a>
                                    <a href="<?php echo SITE_URL; ?>/owner/booking_detail.php?id=<?php echo $req['id']; ?>&action=reject"
                                        class="btn btn-danger btn-sm">
                                        <i class="fas fa-times"></i> Decline
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Recent Bookings Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>Recent Bookings</h3>
                    <a href="<?php echo SITE_URL; ?>/owner/bookings.php" class="btn btn-sm btn-outline">View All</a>
                </div>
                <?php if (empty($recent_bookings)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-calendar-xmark"></i>
                        <p>No bookings yet.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Equipment</th>
                                    <th>Farmer</th>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_bookings as $b): ?>
                                    <tr>
                                        <td style="font-size:11px;font-weight:700;color:#16a34a;">
                                            <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:500;">
                                            <?php echo htmlspecialchars($b['equipment_name'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($b['farmer_name'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_date($b['service_date']); ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:600;">
                                            <?php echo $b['total_amount'] ? format_currency($b['total_amount']) : '-'; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $b['status']; ?>">
                                                <?php echo ucfirst(str_replace('_',' ',$b['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/owner/booking_detail.php?id=<?php echo $b['id']; ?>"
                                                class="btn btn-sm btn-outline">View</a>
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

<script>
Chart.defaults.font.family = 'Inter, sans-serif';
Chart.defaults.font.size   = 12;
Chart.defaults.color       = '#6b7280';

// Chart 1: Booking Status Doughnut
new Chart(document.getElementById('ownerStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($bstatus_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($bstatus_values); ?>,
            backgroundColor: <?php echo json_encode($bstatus_colors); ?>,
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

// Chart 2: Monthly Earnings Line
new Chart(document.getElementById('ownerEarningsChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($earn_labels); ?>,
        datasets: [{
            label: 'Earnings (RWF)',
            data: <?php echo json_encode($earn_values); ?>,
            borderColor: '#7c3aed',
            backgroundColor: 'rgba(124,58,237,0.08)',
            borderWidth: 3,
            pointBackgroundColor: '#7c3aed',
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
                callbacks: { label: ctx => ' RWF ' + ctx.parsed.y.toLocaleString() }
            }
        },
        scales: {
            x: { grid: { display: false }, border: { display: false } },
            y: { beginAtZero: true, grid: { color: '#f3f4f6' }, border: { display: false },
                 ticks: { callback: v => v >= 1000 ? (v/1000).toFixed(0)+'k' : v } }
        }
    }
});

// Chart 3: Equipment Performance Bar
new Chart(document.getElementById('ownerEquipChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_map(fn($n) => strlen($n)>16 ? substr($n,0,14).'…' : $n, $eperf_labels)); ?>,
        datasets: [{
            label: 'Bookings',
            data: <?php echo json_encode($eperf_values); ?>,
            backgroundColor: 'rgba(22,163,74,0.80)',
            borderRadius: 6,
            hoverBackgroundColor: '#16a34a'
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
            x: { grid: { display: false }, border: { display: false },
                 ticks: { font: { size: 10 } } },
            y: { beginAtZero: true, ticks: { stepSize: 1 },
                 grid: { color: '#f3f4f6' }, border: { display: false } }
        }
    }
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>