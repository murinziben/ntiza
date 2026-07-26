<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo = get_db_connection();

// ── Platform stats ──────────────────────────────────────────
$stats = [];
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'farmer' AND status = 'active'");
$stats['farmers'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner' AND status = 'active'");
$stats['owners'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'agent' AND status = 'active'");
$stats['agents'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'expert' AND status = 'active'");
$stats['experts'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status != 'inactive'");
$stats['equipment'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM bookings");
$stats['total_bookings'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'");
$stats['pending_bookings'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'completed'");
$stats['completed_bookings'] = (int)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='successful' AND verified=1");
$stats['total_revenue'] = (float)$stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'");
$stats['pending_applications'] = (int)$stmt->fetchColumn();
// ── Alert card counts ────────────────────────────────────────
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE email_verified = 0 AND status = 'active'");
$alert_unverified = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'");
$alert_pending_bookings = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'");
$alert_pending_apps = (int)$stmt->fetchColumn();

try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM disputes WHERE status = 'open'");
    $alert_disputes = (int)$stmt->fetchColumn();
} catch (Exception $e) {
    $alert_disputes = 0;
}

// ── Chart 1: Monthly bookings — last 6 months (Line) ────────
$stmt = $pdo->query("
    SELECT DATE_FORMAT(created_at,'%b') AS lbl,
           DATE_FORMAT(created_at,'%Y-%m') AS mo,
           COUNT(*) AS cnt
    FROM bookings
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl
    ORDER BY mo ASC
");
$monthly_bookings_raw = $stmt->fetchAll();

// Fill missing months
$monthly_labels   = [];
$monthly_values   = [];
$map = [];
foreach ($monthly_bookings_raw as $r) {
    $map[$r['mo']] = ['lbl' => $r['lbl'], 'cnt' => $r['cnt']];
}
for ($i = 5; $i >= 0; $i--) {
    $mo  = date('Y-m', strtotime("-$i months"));
    $lbl = date('M',   strtotime("-$i months"));
    $monthly_labels[] = $lbl;
    $monthly_values[] = $map[$mo]['cnt'] ?? 0;
}

// ── Chart 2: Bookings by status (Doughnut) ──────────────────
$stmt = $pdo->query("SELECT status, COUNT(*) AS cnt FROM bookings GROUP BY status");
$status_raw = $stmt->fetchAll();
$status_labels = [];
$status_values = [];
$status_color_map = [
    'pending'     => '#d97706',
    'confirmed'   => '#2563eb',
    'in_progress' => '#7c3aed',
    'completed'   => '#16a34a',
    'cancelled'   => '#dc2626',
];
$status_colors = [];
foreach ($status_raw as $r) {
    $status_labels[] = ucfirst(str_replace('_', ' ', $r['status']));
    $status_values[] = (int)$r['cnt'];
    $status_colors[] = $status_color_map[$r['status']] ?? '#9ca3af';
}
if (empty($status_values)) {
    $status_labels = ['No Data'];
    $status_values = [1];
    $status_colors = ['#e5e7eb'];
}

// ── Chart 3: Top 5 equipment by bookings (Bar) ──────────────
$stmt = $pdo->query("
    SELECT e.name, COUNT(b.id) AS cnt
    FROM equipment e
    LEFT JOIN bookings b ON b.equipment_id = e.id
    GROUP BY e.id, e.name
    ORDER BY cnt DESC
    LIMIT 6
");
$equip_raw = $stmt->fetchAll();
$equip_labels = array_column($equip_raw, 'name');
$equip_values = array_map('intval', array_column($equip_raw, 'cnt'));

// ── Chart 4: Monthly revenue — last 6 months (Bar) ──────────
$stmt = $pdo->query("
    SELECT DATE_FORMAT(paid_at,'%b')    AS lbl,
           DATE_FORMAT(paid_at,'%Y-%m') AS mo,
           SUM(amount)                  AS rev
    FROM payments
    WHERE status='successful' AND verified=1
      AND paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl
    ORDER BY mo ASC
");
$revenue_raw = $stmt->fetchAll();
$revenue_labels = [];
$revenue_values = [];
$rev_map = [];
foreach ($revenue_raw as $r) {
    $rev_map[$r['mo']] = ['lbl' => $r['lbl'], 'rev' => $r['rev']];
}
for ($i = 5; $i >= 0; $i--) {
    $mo  = date('Y-m', strtotime("-$i months"));
    $lbl = date('M',   strtotime("-$i months"));
    $revenue_labels[] = $lbl;
    $revenue_values[] = round($rev_map[$mo]['rev'] ?? 0);
}

// ── Recent bookings ──────────────────────────────────────────
$stmt = $pdo->query("
    SELECT b.id, b.booking_ref, b.booking_type, b.service_date,
           b.status, b.total_amount, b.created_at,
           f.full_name  AS farmer_name,
           e.name       AS equipment_name,
           ex.full_name AS expert_name
    FROM bookings b
    JOIN users f          ON f.id  = b.farmer_id
    LEFT JOIN equipment e   ON e.id  = b.equipment_id
    LEFT JOIN users ex      ON ex.id = b.expert_id
    ORDER BY b.created_at DESC
    LIMIT 8
");
$recent_bookings = $stmt->fetchAll();

// ── Pending applications ─────────────────────────────────────
$stmt = $pdo->query("
    SELECT id, applicant_type, full_name, email, district, created_at
    FROM applications WHERE status='pending'
    ORDER BY created_at ASC LIMIT 5
");
$pending_applications = $stmt->fetchAll();

// ── Recent users ─────────────────────────────────────────────
$stmt = $pdo->query("
    SELECT id, full_name, email, role, created_at
    FROM users ORDER BY created_at DESC LIMIT 5
");
$recent_users = $stmt->fetchAll();

$page_title = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
    .chart-card {
        background:#fff;
        border:1px solid #e5e7eb;
        border-radius:10px;
        padding:16px;
        margin-bottom:14px;
        transition: transform 0.25s ease, box-shadow 0.25s ease;
        min-width: 0;
    }
    .chart-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 24px rgba(22,163,74,0.10);
    }
    .chart-card-title {
        font-size:13px;
        font-weight:600;
        color:#111827;
        margin-bottom:12px;
        display:flex;
        align-items:center;
        gap:7px;
    }
    .chart-card-title i { color:#16a34a; font-size:13px; }
    .chart-wrapper { position:relative; width:100%; }

    /* ── Chart grids ──────────────────────────────────── */
    .charts-row-1 {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 14px;
        margin-bottom: 14px;
    }
    .charts-row-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
        margin-bottom: 14px;
    }

    /* ── Responsive charts ────────────────────────────── */
    @media (max-width: 1024px) {
        .charts-row-1,
        .charts-row-2 {
            grid-template-columns: 1fr;
        }
    }

    /* ── Responsive dashboard content ────────────────── */
    @media (max-width: 768px) {
        .stats-grid {
            grid-template-columns: repeat(2, 1fr) !important;
        }
        .charts-row-1,
        .charts-row-2 {
            grid-template-columns: 1fr;
        }
        .chart-card {
            padding: 12px;
        }
        .chart-card-title {
            font-size: 12px;
        }
        .chart-wrapper canvas {
            max-height: 180px !important;
        }
        .dash-grid-3 {
            grid-template-columns: 1fr !important;
        }
        .welcome-banner {
            padding: 10px 14px !important;
            gap: 10px !important;
        }
        .welcome-banner > div:first-child {
            width: 36px !important;
            height: 36px !important;
            font-size: 16px !important;
            border-radius: 8px !important;
        }
        .welcome-banner h1 {
            font-size: 14px !important;
            margin-bottom: 1px !important;
        }
        .welcome-banner p {
            font-size: 11px !important;
        }
        .alert-cards-row {
            flex-direction: column;
        }
        .alert-card {
            min-width: unset;
        }
        .stat-card-value {
            font-size: 16px !important;
        }
        .stat-card-label {
            font-size: 10px !important;
        }
        .stat-card-icon {
            width: 32px !important;
            height: 32px !important;
            font-size: 13px !important;
        }
        .page-header h1 {
            font-size: 16px !important;
        }
    }

    @media (max-width: 480px) {
        .stats-grid {
            grid-template-columns: repeat(2, 1fr) !important;
        }
        .chart-card-title {
            font-size: 11px;
        }
        .chart-wrapper canvas {
            max-height: 160px !important;
        }
        .dashboard-content {
            padding: 10px 12px !important;
        }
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

            <!-- Alert Cards -->
            <?php
            $has_alerts = $alert_pending_apps > 0
                       || $alert_pending_bookings > 0
                       || $alert_disputes > 0
                       || $alert_unverified > 0;
            ?>
            <?php if ($has_alerts): ?>
            <div class="alert-cards-row" style="margin-bottom:14px;">

                <?php if ($alert_pending_apps > 0): ?>
                <a href="<?php echo SITE_URL; ?>/admin/applications.php"
                    class="alert-card alert-card-warning">
                    <div class="alert-card-icon">
                        <i class="fas fa-file-circle-exclamation"></i>
                    </div>
                    <div class="alert-card-body">
                        <div class="alert-card-count">
                            <?php echo $alert_pending_apps; ?>
                        </div>
                        <div class="alert-card-label">
                            Pending Application<?php echo $alert_pending_apps > 1 ? 's' : ''; ?>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right"
                        style="margin-left:auto;font-size:11px;opacity:0.6;"></i>
                </a>
                <?php endif; ?>

                <?php if ($alert_pending_bookings > 0): ?>
                <a href="<?php echo SITE_URL; ?>/admin/bookings.php?status=pending"
                    class="alert-card alert-card-orange">
                    <div class="alert-card-icon">
                        <i class="fas fa-calendar-clock"></i>
                    </div>
                    <div class="alert-card-body">
                        <div class="alert-card-count">
                            <?php echo $alert_pending_bookings; ?>
                        </div>
                        <div class="alert-card-label">
                            Pending Booking<?php echo $alert_pending_bookings > 1 ? 's' : ''; ?>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right"
                        style="margin-left:auto;font-size:11px;opacity:0.6;"></i>
                </a>
                <?php endif; ?>

                <?php if ($alert_disputes > 0): ?>
                <a href="<?php echo SITE_URL; ?>/admin/bookings.php"
                    class="alert-card alert-card-danger">
                    <div class="alert-card-icon">
                        <i class="fas fa-triangle-exclamation"></i>
                    </div>
                    <div class="alert-card-body">
                        <div class="alert-card-count">
                            <?php echo $alert_disputes; ?>
                        </div>
                        <div class="alert-card-label">
                            Open Dispute<?php echo $alert_disputes > 1 ? 's' : ''; ?>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right"
                        style="margin-left:auto;font-size:11px;opacity:0.6;"></i>
                </a>
                <?php endif; ?>

                <?php if ($alert_unverified > 0): ?>
                <a href="<?php echo SITE_URL; ?>/admin/users.php"
                    class="alert-card alert-card-info">
                    <div class="alert-card-icon">
                        <i class="fas fa-user-clock"></i>
                    </div>
                    <div class="alert-card-body">
                        <div class="alert-card-count">
                            <?php echo $alert_unverified; ?>
                        </div>
                        <div class="alert-card-label">
                            Unverified User<?php echo $alert_unverified > 1 ? 's' : ''; ?>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right"
                        style="margin-left:auto;font-size:11px;opacity:0.6;"></i>
                </a>
                <?php endif; ?>

            </div>
            <?php endif; ?>

            <!-- Welcome Banner -->
            <div class="welcome-banner" style="display:flex;align-items:center;gap:14px;padding:10px 16px;margin-bottom:12px;">
                <div class="welcome-banner-icon"
                    style="display:flex;align-items:center;justify-content:center;
                        width:44px;height:44px;
                        font-size:22px;font-weight:700;color:#16a34a;
                        background:#ecfdf5;border-radius:12px;flex-shrink:0;">
                    N
                </div>
                <div style="flex:1;min-width:0;">
                    <h1 style="font-size:18px;font-weight:700;color:#111827;margin-bottom:2px;">
                        Platform Overview
                    </h1>
                    <p style="font-size:13px;color:#6b7280;margin:0;">
                        <?php echo date('l, F j, Y'); ?> &nbsp;&bull;&nbsp; Admin Dashboard
                    </p>
                </div>
            </div>

            <!-- Stats Row 1: Users -->
            <div class="stats-grid" style="margin-bottom:12px;grid-template-columns:repeat(4,1fr);">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green"><i class="fas fa-tractor"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['farmers']); ?></div>
                        <div class="stat-card-label">Farmers</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue"><i class="fas fa-gear"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['owners']); ?></div>
                        <div class="stat-card-label">Equipment Owners</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange"><i class="fas fa-handshake"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['agents']); ?></div>
                        <div class="stat-card-label">Booking Agents</div>
                    </div>
                </div>
                <div class="stat-card kpi-card purple">
                    <div class="stat-card-icon stat-icon-purple"><i class="fas fa-user-tie"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['experts']); ?></div>
                        <div class="stat-card-label">Agri Experts</div>
                    </div>
                </div>
            </div>

            <!-- Stats Row 2: Operations -->
            <div class="stats-grid" style="margin-bottom:16px;grid-template-columns:repeat(4,1fr);">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green"><i class="fas fa-calendar-check"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['total_bookings']); ?></div>
                        <div class="stat-card-label">Total Bookings</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange"><i class="fas fa-clock"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['pending_bookings']); ?></div>
                        <div class="stat-card-label">Pending Bookings</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue"><i class="fas fa-money-bill-wave"></i></div>
                    <div>
                        <div class="stat-card-value" style="font-size:16px;"><?php echo format_currency($stats['total_revenue']); ?></div>
                        <div class="stat-card-label">Total Revenue</div>
                    </div>
                </div>
                <div class="stat-card kpi-card red">
                    <div class="stat-card-icon stat-icon-red"><i class="fas fa-file-circle-check"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo number_format($stats['pending_applications']); ?></div>
                        <div class="stat-card-label">Pending Applications</div>
                    </div>
                </div>
            </div>

            <!-- Pending Applications Alert -->
            <?php if ($stats['pending_applications'] > 0): ?>
                <div class="alert alert-warning" style="margin-bottom:14px;">
                    <i class="fas fa-triangle-exclamation"></i>
                    You have <strong><?php echo $stats['pending_applications']; ?></strong>
                    pending application(s) waiting for review.
                    <a href="<?php echo SITE_URL; ?>/admin/applications.php"
                        style="font-weight:600;margin-left:8px;">Review Now</a>
                </div>
            <?php endif; ?>

            <!-- ═══════════ CHARTS ROW 1 ═══════════ -->
            <div class="charts-row-1">

                <!-- Chart 1: Monthly Bookings Trend (Line) -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-line"></i>
                        Monthly Bookings — Last 6 Months
                    </div>
                    <div class="chart-wrapper" style="height:220px;">
                        <canvas id="monthlyBookingsChart"></canvas>
                    </div>
                </div>

                <!-- Chart 2: Bookings by Status (Doughnut) -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-pie"></i>
                        Bookings by Status
                    </div>
                    <div class="chart-wrapper" style="height:200px;">
                        <canvas id="bookingStatusChart"></canvas>
                    </div>
                    <div id="statusLegend" style="margin-top:12px;"></div>
                </div>

            </div>

            <!-- ═══════════ CHARTS ROW 2 ═══════════ -->
            <div class="charts-row-2">

                <!-- Chart 3: Top Equipment by Bookings (Bar) -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-bar"></i>
                        Top Equipment by Bookings
                    </div>
                    <div class="chart-wrapper" style="height:200px;">
                        <canvas id="topEquipChart"></canvas>
                    </div>
                </div>

                <!-- Chart 4: Monthly Revenue (Bar) -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-column"></i>
                        Monthly Revenue (RWF) — Last 6 Months
                    </div>
                    <div class="chart-wrapper" style="height:200px;">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- ═══════════ TABLES ROW ═══════════ -->
            <div class="dash-grid-3" style="margin-bottom:14px;">

                <!-- Recent Bookings -->
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Recent Bookings</h3>
                        <a href="<?php echo SITE_URL; ?>/admin/bookings.php"
                            class="btn btn-sm btn-outline">View All</a>
                    </div>
                    <?php if (empty($recent_bookings)): ?>
                        <div class="dash-empty">
                            <i class="fas fa-calendar-xmark"></i>
                            <p>No bookings yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="dash-table">
                                <thead>
                                    <tr>
                                        <th>Ref</th>
                                        <th>Farmer</th>
                                        <th>Service</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_bookings as $b): ?>
                                        <tr>
                                            <td>
                                                <a href="<?php echo SITE_URL; ?>/admin/booking_detail.php?id=<?php echo $b['id']; ?>"
                                                    style="font-size:12px;font-weight:700;color:#16a34a;">
                                                    <?php echo htmlspecialchars(substr($b['booking_ref'], 0, 10) . (strlen($b['booking_ref']) > 10 ? '…' : ''), ENT_QUOTES, 'UTF-8'); ?>
                                                </a>
                                            </td>
                                            <td style="font-size:13px;">
                                                <?php echo htmlspecialchars($b['farmer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                            <td style="font-size:13px;">
                                                <?php if ($b['booking_type'] === 'equipment'): ?>
                                                    <i class="fas fa-tractor" style="color:#16a34a;margin-right:4px;"></i>
                                                    <?php echo htmlspecialchars($b['equipment_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                                <?php else: ?>
                                                    <i class="fas fa-user-tie" style="color:#2563eb;margin-right:4px;"></i>
                                                    <?php echo htmlspecialchars($b['expert_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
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
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right column -->
                <div>
                    <!-- Pending Applications -->
                    <div class="dash-card" style="margin-bottom:20px;">
                        <div class="dash-card-header">
                            <h3>Pending Applications</h3>
                            <a href="<?php echo SITE_URL; ?>/admin/applications.php"
                                class="btn btn-sm btn-outline">View All</a>
                        </div>
                        <?php if (empty($pending_applications)): ?>
                            <div class="dash-empty" style="padding:24px;">
                                <i class="fas fa-circle-check"></i>
                                <p>No pending applications.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($pending_applications as $app): ?>
                                <div style="display:flex;align-items:center;
                                    justify-content:space-between;
                                    padding:12px 20px;border-bottom:1px solid #f3f4f6;gap:12px;">
                                    <div style="min-width:0;">
                                        <div style="font-size:14px;font-weight:600;color:#111827;
                                            white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                            <?php echo htmlspecialchars($app['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div style="font-size:12px;color:#6b7280;">
                                            <?php echo ucfirst($app['applicant_type']); ?>
                                            &bull; <?php echo format_date($app['created_at']); ?>
                                        </div>
                                    </div>
                                    <a href="<?php echo SITE_URL; ?>/admin/applications.php?id=<?php echo $app['id']; ?>"
                                        class="btn btn-sm btn-primary" style="flex-shrink:0;">
                                        Review
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Recent Users -->
                    <div class="dash-card">
                        <div class="dash-card-header">
                            <h3>Recent Registrations</h3>
                            <a href="<?php echo SITE_URL; ?>/admin/users.php"
                                class="btn btn-sm btn-outline">View All</a>
                        </div>
                        <?php if (empty($recent_users)): ?>
                            <div class="dash-empty" style="padding:24px;">
                                <i class="fas fa-users"></i>
                                <p>No users yet.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recent_users as $u): ?>
                                <div style="display:flex;align-items:center;gap:12px;
                                    padding:10px 20px;border-bottom:1px solid #f3f4f6;">
                                    <div style="width:32px;height:32px;background:#16a34a;
                                        border-radius:50%;display:flex;align-items:center;
                                        justify-content:center;font-size:13px;font-weight:700;
                                        color:#fff;flex-shrink:0;">
                                        <?php echo strtoupper(substr($u['full_name'], 0, 1)); ?>
                                    </div>
                                    <div style="flex:1;min-width:0;">
                                        <div style="font-size:13px;font-weight:600;color:#111827;
                                            white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                            <?php echo htmlspecialchars($u['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div style="font-size:12px;color:#6b7280;">
                                            <?php echo ucfirst($u['role']); ?>
                                        </div>
                                    </div>
                                    <div style="font-size:11px;color:#9ca3af;flex-shrink:0;">
                                        <?php echo format_date($u['created_at']); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>
    </div>
</div>

<!-- ═══════════ CHART.JS SCRIPTS ═══════════ -->
<script>
// ── Shared defaults ──────────────────────────────────────────
Chart.defaults.font.family = 'Inter, sans-serif';
Chart.defaults.font.size   = 12;
Chart.defaults.color       = '#6b7280';

// ── Chart 1: Monthly Bookings Trend (Line) ───────────────────
new Chart(document.getElementById('monthlyBookingsChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($monthly_labels); ?>,
        datasets: [{
            label: 'Bookings',
            data:  <?php echo json_encode($monthly_values); ?>,
            borderColor:     '#16a34a',
            backgroundColor: 'rgba(22,163,74,0.08)',
            borderWidth: 3,
            pointBackgroundColor: '#16a34a',
            pointBorderColor:     '#fff',
            pointBorderWidth: 2,
            pointRadius: 5,
            tension: 0.4,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#111827',
                titleColor: '#fff',
                bodyColor: '#d1fae5',
                padding: 10,
                callbacks: {
                    label: ctx => ' ' + ctx.parsed.y + ' bookings'
                }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false }
            },
            y: {
                beginAtZero: true,
                ticks: { stepSize: 1 },
                grid: { color: '#f3f4f6' },
                border: { display: false }
            }
        }
    }
});

// ── Chart 2: Bookings by Status (Doughnut) ───────────────────
new Chart(document.getElementById('bookingStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($status_labels); ?>,
        datasets: [{
            data:             <?php echo json_encode($status_values); ?>,
            backgroundColor:  <?php echo json_encode($status_colors); ?>,
            borderColor:      '#fff',
            borderWidth: 3,
            hoverOffset: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '65%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 12,
                    usePointStyle: true,
                    pointStyleWidth: 8,
                    font: { size: 11 }
                }
            },
            tooltip: {
                backgroundColor: '#111827',
                padding: 10,
                callbacks: {
                    label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + ' bookings'
                }
            }
        }
    }
});

// ── Chart 3: Top Equipment by Bookings (Horizontal Bar) ──────
new Chart(document.getElementById('topEquipChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_map(function($n) {
            return strlen($n) > 20 ? substr($n, 0, 18) . '…' : $n;
        }, $equip_labels)); ?>,
        datasets: [{
            label: 'Bookings',
            data:  <?php echo json_encode($equip_values); ?>,
            backgroundColor: [
                'rgba(22,163,74,0.85)',
                'rgba(37,99,235,0.80)',
                'rgba(234,88,12,0.80)',
                'rgba(124,58,237,0.80)',
                'rgba(217,119,6,0.80)',
                'rgba(220,38,38,0.80)',
            ],
            borderRadius: 6,
            borderSkipped: false
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: 'y',
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#111827',
                padding: 10,
                callbacks: {
                    label: ctx => ' ' + ctx.parsed.x + ' bookings'
                }
            }
        },
        scales: {
            x: {
                beginAtZero: true,
                ticks: { stepSize: 1 },
                grid: { color: '#f3f4f6' },
                border: { display: false }
            },
            y: {
                grid: { display: false },
                border: { display: false },
                ticks: { font: { size: 11 } }
            }
        }
    }
});

// ── Chart 4: Monthly Revenue (Bar) ───────────────────────────
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($revenue_labels); ?>,
        datasets: [{
            label: 'Revenue (RWF)',
            data:  <?php echo json_encode($revenue_values); ?>,
            backgroundColor: 'rgba(37,99,235,0.80)',
            borderRadius: 6,
            borderSkipped: false,
            hoverBackgroundColor: 'rgba(37,99,235,1)'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#111827',
                padding: 10,
                callbacks: {
                    label: ctx => ' RWF ' + ctx.parsed.y.toLocaleString()
                }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false }
            },
            y: {
                beginAtZero: true,
                grid: { color: '#f3f4f6' },
                border: { display: false },
                ticks: {
                    callback: val => val >= 1000
                        ? (val / 1000).toFixed(0) + 'k'
                        : val
                }
            }
        }
    }
});
</script>

<?php include 'includes/dashboard_footer.php'; ?>