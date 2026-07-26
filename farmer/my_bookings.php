<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user   = get_logged_in_user();
$pdo    = get_db_connection();

$status_filter = sanitize_input($_GET['status'] ?? '');
$type_filter   = sanitize_input($_GET['type']   ?? '');

$where  = ['b.farmer_id = ?'];
$params = [$user['id']];

if (!empty($status_filter)) {
    $where[]  = 'b.status = ?';
    $params[] = $status_filter;
}

if (!empty($type_filter)) {
    $where[]  = 'b.booking_type = ?';
    $params[] = $type_filter;
}

$where_sql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.booking_type, b.service_date,
           b.service_time, b.status, b.total_amount, b.duration,
           b.district, b.notes, b.created_at,
           e.name  AS equipment_name,
           e.type  AS equipment_type,
           u.full_name AS expert_name,
           ep.specialization
    FROM bookings b
    LEFT JOIN equipment e ON e.id = b.equipment_id
    LEFT JOIN users u     ON u.id = b.expert_id
    LEFT JOIN expert_profiles ep ON ep.user_id = b.expert_id
    WHERE $where_sql
    ORDER BY b.created_at DESC
");
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$page_title = 'My Bookings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>My Bookings</h1>
                <p>Track the status of all your service requests.</p>
            </div>

            <!-- Filters -->
            <div class="dash-card" style="margin-bottom: 24px;">
                <div class="dash-card-body" style="padding: 16px 20px;">
                    <form method="GET" action="" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end;">
                        <div>
                            <label class="form-label" style="margin-bottom:4px;">Booking Type</label>
                            <select name="type" class="form-control" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <option value="equipment" <?php echo $type_filter === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                                <option value="expert"    <?php echo $type_filter === 'expert'    ? 'selected' : ''; ?>>Expert</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" style="margin-bottom:4px;">Status</label>
                            <select name="status" class="form-control" onchange="this.form.submit()">
                                <option value="">All Statuses</option>
                                <option value="pending"     <?php echo $status_filter === 'pending'     ? 'selected' : ''; ?>>Pending</option>
                                <option value="confirmed"   <?php echo $status_filter === 'confirmed'   ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="in_progress" <?php echo $status_filter === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                <option value="completed"   <?php echo $status_filter === 'completed'   ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled"   <?php echo $status_filter === 'cancelled'   ? 'selected' : ''; ?>>Cancelled</option>
                                <option value="paid"        <?php echo $status_filter === 'paid'        ? 'selected' : ''; ?>>Paid</option>
                            </select>
                        </div>
                        <div>
                            <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php" class="btn btn-outline">Clear Filters</a>
                        </div>
                        <div style="margin-left:auto;">
                            <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php" class="btn btn-primary">
                                <i class="fas fa-plus"></i> New Booking
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Bookings Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>Bookings (<?php echo count($bookings); ?>)</h3>
                </div>
                <?php if (empty($bookings)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-calendar-xmark"></i>
                        <p>No bookings found for the selected filters.</p>
                        <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php" class="btn btn-primary btn-sm">Book Equipment Now</a>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Type</th>
                                    <th>Service</th>
                                    <th>Date</th>
                                    <th>District</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <tr>
                                        <td>
                                            <span style="font-size:12px;font-weight:600;color:var(--green-600);">
                                                <?php echo htmlspecialchars($booking['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <div style="font-size:11px;color:#9ca3af;"><?php echo format_date($booking['created_at']); ?></div>
                                        </td>
                                        <td>
                                            <?php if ($booking['booking_type'] === 'equipment'): ?>
                                                <span style="display:inline-flex;align-items:center;gap:5px;font-size:13px;">
                                                    <i class="fas fa-tractor" style="color:var(--green-600);"></i> Equipment
                                                </span>
                                            <?php else: ?>
                                                <span style="display:inline-flex;align-items:center;gap:5px;font-size:13px;">
                                                    <i class="fas fa-user-tie" style="color:#2563eb;"></i> Expert
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($booking['booking_type'] === 'equipment'): ?>
                                                <span style="font-weight:500;"><?php echo htmlspecialchars($booking['equipment_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if ($booking['equipment_type']): ?>
                                                    <div style="font-size:12px;color:#6b7280;"><?php echo htmlspecialchars($booking['equipment_type'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span style="font-weight:500;"><?php echo htmlspecialchars($booking['expert_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if ($booking['specialization']): ?>
                                                    <div style="font-size:12px;color:#6b7280;"><?php echo htmlspecialchars($booking['specialization'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_date($booking['service_date']); ?>
                                            <?php if ($booking['service_time']): ?>
                                                <div style="font-size:12px;color:#6b7280;"><?php echo $booking['service_time']; ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($booking['district'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:600;">
                                            <?php echo $booking['total_amount'] ? format_currency($booking['total_amount']) : '-'; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $booking['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/farmer/booking_detail.php?id=<?php echo $booking['id']; ?>" class="btn btn-sm btn-outline">
                                                View
                                            </a>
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