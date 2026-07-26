<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_EXPERT);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$stmt = $pdo->prepare('SELECT * FROM expert_profiles WHERE user_id = ?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

// ── Stats ────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE expert_id=?");
$stmt->execute([$user['id']]);
$total_consultations = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE expert_id=? AND status='pending'");
$stmt->execute([$user['id']]);
$pending_consultations = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE expert_id=? AND status='confirmed'");
$stmt->execute([$user['id']]);
$confirmed_consultations = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE expert_id=? AND status='completed'");
$stmt->execute([$user['id']]);
$completed_consultations = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE expert_id=? AND status='cancelled'");
$stmt->execute([$user['id']]);
$cancelled_consultations = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(p.amount),0)
    FROM payments p
    JOIN bookings b ON b.id=p.booking_id
    WHERE b.expert_id=? AND p.status='successful' AND p.verified=1
");
$stmt->execute([$user['id']]);
$total_earnings = (float)$stmt->fetchColumn();

// ── Chart 1: Consultations by status (Doughnut) ──────────────
$estatus_labels = ['Pending','Confirmed','Completed','Cancelled'];
$estatus_values = [$pending_consultations,$confirmed_consultations,$completed_consultations,$cancelled_consultations];
$estatus_colors = ['#d97706','#2563eb','#16a34a','#dc2626'];

// ── Chart 2: Monthly consultations last 6 months (Bar) ───────
$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(created_at,'%b')    AS lbl,
           DATE_FORMAT(created_at,'%Y-%m') AS mo,
           COUNT(*) AS cnt
    FROM bookings WHERE expert_id=?
      AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl ORDER BY mo ASC
");
$stmt->execute([$user['id']]);
$ec_raw = $stmt->fetchAll();
$ec_map = [];
foreach ($ec_raw as $r) { $ec_map[$r['mo']] = $r['cnt']; }
$ec_labels = []; $ec_values = [];
for ($i = 5; $i >= 0; $i--) {
    $ec_labels[] = date('M', strtotime("-$i months"));
    $ec_values[] = (int)($ec_map[date('Y-m', strtotime("-$i months"))] ?? 0);
}

// ── Chart 3: Monthly earnings trend last 6 months (Line) ─────
$stmt = $pdo->prepare("
    SELECT DATE_FORMAT(p.paid_at,'%b')    AS lbl,
           DATE_FORMAT(p.paid_at,'%Y-%m') AS mo,
           SUM(p.amount) AS rev
    FROM payments p
    JOIN bookings b ON b.id=p.booking_id
    WHERE b.expert_id=? AND p.status='successful' AND p.verified=1
      AND p.paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mo, lbl ORDER BY mo ASC
");
$stmt->execute([$user['id']]);
$ee_raw = $stmt->fetchAll();
$ee_map = [];
foreach ($ee_raw as $r) { $ee_map[$r['mo']] = $r['rev']; }
$ee_labels = []; $ee_values = [];
for ($i = 5; $i >= 0; $i--) {
    $ee_labels[] = date('M', strtotime("-$i months"));
    $ee_values[] = round($ee_map[date('Y-m', strtotime("-$i months"))] ?? 0);
}

// ── Pending requests ──────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date, b.service_time,
           b.duration, b.district, b.total_amount, b.notes, b.created_at,
           f.full_name AS farmer_name, f.phone AS farmer_phone,
           a.full_name AS agent_name
    FROM bookings b
    JOIN users f     ON f.id=b.farmer_id
    LEFT JOIN users a ON a.id=b.agent_id
    WHERE b.expert_id=? AND b.status='pending'
    ORDER BY b.service_date ASC
");
$stmt->execute([$user['id']]);
$pending_requests = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date, b.status, b.total_amount,
           f.full_name AS farmer_name
    FROM bookings b
    JOIN users f ON f.id=b.farmer_id
    WHERE b.expert_id=?
    ORDER BY b.created_at DESC LIMIT 6
");
$stmt->execute([$user['id']]);
$recent_bookings = $stmt->fetchAll();

// ── Revenue summary ───────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(p.amount),0)
    FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    WHERE b.expert_id = ? AND p.status='successful' AND p.verified=1
      AND MONTH(p.paid_at) = MONTH(NOW())
      AND YEAR(p.paid_at)  = YEAR(NOW())
");
$stmt->execute([$user['id']]);
$earnings_this_month = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(p.amount),0)
    FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    WHERE b.expert_id = ? AND p.status='successful' AND p.verified=1
      AND p.paid_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$stmt->execute([$user['id']]);
$earnings_this_week = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(b.total_amount),0)
    FROM bookings b
    WHERE b.expert_id = ? AND b.status = 'completed'
      AND b.id NOT IN (
          SELECT booking_id FROM payments
          WHERE status = 'successful' AND verified = 1
      )
");
$stmt->execute([$user['id']]);
$earnings_pending = (float)$stmt->fetchColumn();

// ── Calendar — bookings this month ───────────────────────────
$stmt = $pdo->prepare("
    SELECT b.service_date, b.status, b.booking_ref,
           f.full_name AS farmer_name
    FROM bookings b
    JOIN users f ON f.id = b.farmer_id
    WHERE b.expert_id = ?
      AND MONTH(b.service_date) = MONTH(NOW())
      AND YEAR(b.service_date)  = YEAR(NOW())
    ORDER BY b.service_date ASC
");
$stmt->execute([$user['id']]);
$calendar_bookings = $stmt->fetchAll();

// Build a map of day => bookings for JS
$calendar_map = [];
foreach ($calendar_bookings as $cb) {
    $day = (int)date('j', strtotime($cb['service_date']));
    $calendar_map[$day][] = [
        'ref'    => $cb['booking_ref'],
        'farmer' => $cb['farmer_name'],
        'status' => $cb['status'],
        'date'   => $cb['service_date'],
    ];
}

// Upcoming consultations (next 7 days)
$stmt = $pdo->prepare("
    SELECT b.service_date, b.service_time, b.booking_ref,
           b.status, b.district, b.total_amount,
           f.full_name AS farmer_name
    FROM bookings b
    JOIN users f ON f.id = b.farmer_id
    WHERE b.expert_id = ?
      AND b.service_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
      AND b.status IN ('pending','confirmed')
    ORDER BY b.service_date ASC
    LIMIT 5
");
$stmt->execute([$user['id']]);
$upcoming = $stmt->fetchAll();

// ── Notifications ─────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT id, title, message, type, is_read, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
$unread_notif  = get_unread_notification_count($user['id']);

$page_title = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expert Dashboard | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .chart-card {
            background:#fff;border:1px solid #e5e7eb;border-radius:10px;
            padding:16px;margin-bottom:0;
            transition:transform 0.25s ease,box-shadow 0.25s ease;
            min-width:0;
        }
        .chart-card:hover {
            transform:translateY(-2px);
            box-shadow:0 10px 24px rgba(22,163,74,0.10);
        }
        .chart-card-title {
            font-size:12px;font-weight:600;color:#111827;
            margin-bottom:12px;display:flex;align-items:center;gap:7px;
        }
        .chart-card-title i { color:#16a34a;font-size:12px; }

        @media (max-width: 1024px) {
            .expert-charts-row {
                grid-template-columns: 1fr 1fr !important;
            }
        }
        @media (max-width: 768px) {
            .expert-charts-row {
                grid-template-columns: 1fr !important;
            }
            .revenue-widget,
            .calendar-widget {
                min-width: 0;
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
                        <?php if ($profile): ?>
                            <span style="background:#dbeafe;color:#2563eb;font-size:12px;
                                font-weight:600;padding:3px 12px;border-radius:999px;">
                                <?php echo htmlspecialchars($profile['specialization'] ?? 'Agricultural Expert', ENT_QUOTES,'UTF-8'); ?>
                            </span>
                        <?php endif; ?>
                        <form method="POST" action="<?php echo SITE_URL; ?>/expert/availability.php" style="display:inline;">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="toggle_quick">
                            <button type="submit" class="btn btn-sm <?php echo ($profile['is_available'] ?? 0) ? 'btn-primary' : 'btn-outline'; ?>" style="font-size:11px;">
                                <i class="fas fa-circle" style="color:<?php echo ($profile['is_available'] ?? 0) ? '#4ade80' : '#9ca3af'; ?>;font-size:8px;margin-right:4px;"></i>
                                <?php echo ($profile['is_available'] ?? 0) ? 'Available' : 'Set Available'; ?>
                            </button>
                        </form>
                    </div>
                    <p style="font-size:13px;color:#6b7280;margin-top:2px;">
                        <?php echo date('l, F j, Y'); ?>
                        <?php if ($profile && $profile['district']): ?>
                            &nbsp;&bull;&nbsp; <?php echo htmlspecialchars($profile['district'], ENT_QUOTES,'UTF-8'); ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green"><i class="fas fa-comments"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $total_consultations; ?></div>
                        <div class="stat-card-label">Total Consultations</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange"><i class="fas fa-clock"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $pending_consultations; ?></div>
                        <div class="stat-card-label">Pending</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue"><i class="fas fa-flag-checkered"></i></div>
                    <div>
                        <div class="stat-card-value"><?php echo $completed_consultations; ?></div>
                        <div class="stat-card-label">Completed</div>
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

            <!-- Quick Actions -->
            <div class="quick-actions">
                <a href="<?php echo SITE_URL; ?>/expert/consultations.php" class="quick-action-card">
                    <div class="quick-action-icon"><i class="fas fa-calendar-check"></i></div>
                    <h4>My Consultations</h4><p>View all booking requests</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/expert/availability.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:<?php echo ($profile['is_available']??0)?'#dcfce7':'#f3f4f6'; ?>;color:<?php echo ($profile['is_available']??0)?'#16a34a':'#6b7280'; ?>;">
                        <i class="fas fa-toggle-<?php echo ($profile['is_available']??0)?'on':'off'; ?>"></i>
                    </div>
                    <h4>Availability</h4>
                    <p><?php echo ($profile['is_available']??0)?'Currently available':'Currently unavailable'; ?></p>
                </a>
                <a href="<?php echo SITE_URL; ?>/expert/earnings.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#ede9fe;color:#7c3aed;">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h4>Earnings</h4>
                    <p><?php echo format_currency($total_earnings); ?> earned</p>
                </a>
                <a href="<?php echo SITE_URL; ?>/expert/profile.php" class="quick-action-card">
                    <div class="quick-action-icon" style="background:#ffedd5;color:#ea580c;">
                        <i class="fas fa-user-pen"></i>
                    </div>
                    <h4>My Profile</h4><p>Update qualifications</p>
                </a>
            </div>

            <!-- ═══════════ REVENUE + CALENDAR ROW ═══════════ -->
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;
                margin-bottom:14px;" class="expert-charts-row">
                <!-- Revenue Summary Widget -->
                <div class="revenue-widget">
                    <div class="revenue-widget-header">
                        <h3>
                            <i class="fas fa-chart-line"
                                style="color:#16a34a;margin-right:6px;"></i>
                            Revenue Summary
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/expert/earnings.php"
                            class="btn btn-sm btn-outline">
                            Full Report
                        </a>
                    </div>
                    <div class="revenue-total">
                        <?php echo format_currency($earnings_this_month); ?>
                    </div>
                    <div class="revenue-period">
                        Earned this month — <?php echo date('F Y'); ?>
                    </div>
                    <div class="revenue-breakdown">
                        <div class="revenue-row">
                            <div class="revenue-row-label">
                                <span style="background:#16a34a;"></span>
                                This week
                            </div>
                            <div class="revenue-row-value">
                                <?php echo format_currency($earnings_this_week); ?>
                            </div>
                        </div>
                        <div class="revenue-row">
                            <div class="revenue-row-label">
                                <span style="background:#2563eb;"></span>
                                All time
                            </div>
                            <div class="revenue-row-value">
                                <?php echo format_currency($total_earnings); ?>
                            </div>
                        </div>
                        <div class="revenue-row">
                            <div class="revenue-row-label">
                                <span style="background:#d97706;"></span>
                                Pending payout
                            </div>
                            <div class="revenue-row-value"
                                style="color:<?php echo $earnings_pending > 0 ? '#d97706' : '#16a34a'; ?>;">
                                <?php echo format_currency($earnings_pending); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Calendar Widget -->
                <div class="calendar-widget">
                    <div class="calendar-header">
                        <h3>
                            <i class="fas fa-calendar-days"
                                style="color:#16a34a;margin-right:6px;"></i>
                            <?php echo date('F Y'); ?>
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/expert/consultations.php"
                            class="btn btn-sm btn-outline">
                            All Sessions
                        </a>
                    </div>

                    <!-- Day headers -->
                    <div class="calendar-grid-header">
                        <?php foreach (['Su','Mo','Tu','We','Th','Fr','Sa'] as $d): ?>
                            <span><?php echo $d; ?></span>
                        <?php endforeach; ?>
                    </div>

                    <!-- Calendar days -->
                    <div class="calendar-grid" id="calendarGrid">
                        <?php
                        $first_day    = (int)date('w', strtotime(date('Y-m-01')));
                        $days_in_month = (int)date('t');
                        $today        = (int)date('j');

                        // Empty cells before first day
                        for ($i = 0; $i < $first_day; $i++):
                        ?>
                            <div class="cal-day other-month"></div>
                        <?php endfor;

                        // Actual days
                        for ($d = 1; $d <= $days_in_month; $d++):
                            $has_event = isset($calendar_map[$d]);
                            $classes   = 'cal-day';
                            if ($d === $today)   $classes .= ' today';
                            if ($has_event)      $classes .= ' has-event';
                        ?>
                            <div class="<?php echo $classes; ?>"
                                <?php if ($has_event): ?>
                                    onclick="showCalendarDay(<?php echo $d; ?>)"
                                    title="<?php echo count($calendar_map[$d]); ?> session(s)"
                                    style="cursor:pointer;"
                                <?php endif; ?>>
                                <?php echo $d; ?>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <!-- Upcoming sessions -->
                    <div class="calendar-events">
                        <?php if (empty($upcoming)): ?>
                            <div style="text-align:center;font-size:11px;color:#9ca3af;padding:8px 0;">
                                No upcoming sessions in the next 7 days
                            </div>
                        <?php else: ?>
                            <?php foreach ($upcoming as $up): 
                                $dot_colors = [
                                    'pending'   => '#d97706',
                                    'confirmed' => '#16a34a',
                                ];
                                $dot = $dot_colors[$up['status']] ?? '#9ca3af';
                            ?>
                                <div class="calendar-event-item">
                                    <div class="calendar-event-dot"
                                        style="background:<?php echo $dot; ?>;"></div>
                                    <div class="calendar-event-time">
                                        <?php echo date('D d', strtotime($up['service_date'])); ?>
                                        <?php if ($up['service_time']): ?>
                                            <?php echo date('H:i', strtotime($up['service_time'])); ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="calendar-event-name">
                                        <?php echo htmlspecialchars($up['farmer_name'], ENT_QUOTES,'UTF-8'); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ═══════════ CHARTS ═══════════ -->
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-bottom:14px;">

                <!-- Chart 1: Consultations by Status -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-pie"></i> Consultations by Status
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="expertStatusChart"></canvas>
                    </div>
                </div>

                <!-- Chart 2: Monthly Consultations -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-bar"></i> Monthly Consultations
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="expertConsultChart"></canvas>
                    </div>
                </div>

                <!-- Chart 3: Earnings Trend -->
                <div class="chart-card">
                    <div class="chart-card-title">
                        <i class="fas fa-chart-line"></i> Earnings Trend (RWF)
                    </div>
                    <div style="position:relative;height:200px;">
                        <canvas id="expertEarnChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- Pending Requests Alert -->
            <?php if (!empty($pending_requests)): ?>
                <div style="margin-bottom:24px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
                        <h3 style="font-size:16px;font-weight:600;color:#111827;">
                            <span style="display:inline-block;width:10px;height:10px;background:#d97706;border-radius:50%;margin-right:8px;"></span>
                            Pending Consultation Requests (<?php echo count($pending_requests); ?>)
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/expert/consultations.php" class="btn btn-sm btn-outline">View All</a>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:12px;">
                        <?php foreach ($pending_requests as $req): ?>
                            <div style="background:#fff;border:1px solid #e5e7eb;border-left:4px solid #d97706;
                                border-radius:10px;padding:16px 20px;display:flex;
                                align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
                                <div>
                                    <div style="font-size:14px;font-weight:600;color:#111827;margin-bottom:4px;">
                                        Consultation Request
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
                                <div style="display:flex;flex-direction:column;gap:8px;">
                                    <a href="<?php echo SITE_URL; ?>/expert/consultations.php?id=<?php echo $req['id']; ?>&action=confirm"
                                        class="btn btn-primary btn-sm" onclick="return confirm('Accept this consultation?')">
                                        <i class="fas fa-check"></i> Accept
                                    </a>
                                    <a href="<?php echo SITE_URL; ?>/expert/consultations.php?id=<?php echo $req['id']; ?>&action=decline"
                                        class="btn btn-danger btn-sm" onclick="return confirm('Decline this consultation?')">
                                        <i class="fas fa-times"></i> Decline
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Recent Consultations + Notifications -->
            <div class="dash-grid-3">
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>Recent Consultations</h3>
                        <a href="<?php echo SITE_URL; ?>/expert/consultations.php" class="btn btn-sm btn-outline">View All</a>
                    </div>
                    <?php if (empty($recent_bookings)): ?>
                        <div class="dash-empty">
                            <i class="fas fa-comments"></i>
                            <p>No consultations yet.</p>
                        </div>
                    <?php else: ?>
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Farmer</th>
                                    <th>Date</th>
                                    <th>Amount</th>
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
                                        <td style="font-size:12px;color:#6b7280;">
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
                        <a href="<?php echo SITE_URL; ?>/expert/notifications.php" class="btn btn-sm btn-outline">All</a>
                    </div>
                    <?php if (empty($notifications)): ?>
                        <div class="dash-empty" style="padding:28px;">
                            <i class="fas fa-bell-slash"></i><p>No notifications.</p>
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

// Chart 1: Consultations by Status Doughnut
new Chart(document.getElementById('expertStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($estatus_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($estatus_values); ?>,
            backgroundColor: <?php echo json_encode($estatus_colors); ?>,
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

// Chart 2: Monthly Consultations Bar
new Chart(document.getElementById('expertConsultChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($ec_labels); ?>,
        datasets: [{
            label: 'Consultations',
            data: <?php echo json_encode($ec_values); ?>,
            backgroundColor: 'rgba(37,99,235,0.80)',
            borderRadius: 6,
            hoverBackgroundColor: '#2563eb'
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#111827', padding: 10,
                callbacks: { label: ctx => ' ' + ctx.parsed.y + ' consultations' } }
        },
        scales: {
            x: { grid: { display: false }, border: { display: false } },
            y: { beginAtZero: true, ticks: { stepSize: 1 },
                 grid: { color: '#f3f4f6' }, border: { display: false } }
        }
    }
});

// Chart 3: Earnings Trend Line
new Chart(document.getElementById('expertEarnChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($ee_labels); ?>,
        datasets: [{
            label: 'Earnings (RWF)',
            data: <?php echo json_encode($ee_values); ?>,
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

// ── Calendar day click ─────────────────────────────────────
var calendarMap = <?php echo json_encode($calendar_map); ?>;

function showCalendarDay(day) {
    var sessions = calendarMap[day];
    if (!sessions || !sessions.length) return;
    var msg = sessions.map(function(s) {
        return s.ref + ' — ' + s.farmer +
               ' (' + s.status.charAt(0).toUpperCase() +
               s.status.slice(1) + ')';
    }).join('\n');
    alert('Sessions on day ' + day + ':\n\n' + msg);
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>