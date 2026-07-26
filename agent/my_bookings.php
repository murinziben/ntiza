<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_AGENT);

$user  = get_logged_in_user();
$pdo   = get_db_connection();

$status_filter = sanitize_input($_GET['status'] ?? '');
$page_num      = max(1, (int)($_GET['page']     ?? 1));

$where  = ['b.agent_id = ?'];
$params = [$user['id']];

if (!empty($status_filter)) {
    $where[]  = 'b.status = ?';
    $params[] = $status_filter;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN users f ON f.id = b.farmer_id
    $where_sql
");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/agent/my_bookings.php?' . http_build_query(
    array_filter(['status' => $status_filter])
);

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.booking_type,
           b.service_date, b.status, b.total_amount,
           b.district, b.created_at,
           f.full_name  AS farmer_name,
           e.name       AS equipment_name,
           ex.full_name AS expert_name
    FROM bookings b
    JOIN users f         ON f.id  = b.farmer_id
    LEFT JOIN equipment e  ON e.id  = b.equipment_id
    LEFT JOIN users ex     ON ex.id = b.expert_id
    $where_sql
    ORDER BY b.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$page_title = 'Booking History';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking History | <?php echo PLATFORM_NAME; ?></title>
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

            <div class="page-header"
                style="display:flex;justify-content:space-between;
                align-items:center;flex-wrap:wrap;gap:12px;">
                <div>
                    <h1>Booking History</h1>
                    <p>All bookings you have submitted on behalf of farmers.</p>
                </div>
                <a href="<?php echo SITE_URL; ?>/agent/bookings.php"
                    class="btn btn-primary">
                    <i class="fas fa-plus"></i> Submit New Booking
                </a>
            </div>

            <!-- Filters -->
            <div class="dash-card" style="margin-bottom:20px;">
                <div class="dash-card-body" style="padding:14px 20px;">
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php
                        $filters = [
                            ''            => 'All',
                            'pending'     => 'Pending',
                            'confirmed'   => 'Confirmed',
                            'completed'   => 'Completed',
                            'cancelled'   => 'Cancelled',
                        ];
                        foreach ($filters as $val => $label): ?>
                            <a href="?status=<?php echo $val; ?>"
                                class="btn btn-sm
                                <?php echo $status_filter === $val ? 'btn-primary' : 'btn-outline'; ?>">
                                <?php echo $label; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        Bookings
                        <span style="font-size:13px;font-weight:400;
                            color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>

                <?php if (empty($bookings)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-calendar-xmark"></i>
                        <p>No bookings found.</p>
                        <a href="<?php echo SITE_URL; ?>/agent/bookings.php"
                            class="btn btn-primary btn-sm"
                            style="margin-top:12px;">
                            Submit First Booking
                        </a>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Farmer</th>
                                    <th>Service</th>
                                    <th>Date</th>
                                    <th>District</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b): ?>
                                    <tr>
                                        <td>
                                            <span style="font-size:11px;font-weight:700;
                                                color:#16a34a;">
                                                <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <div style="font-size:11px;color:#9ca3af;">
                                                <?php echo format_date($b['created_at']); ?>
                                            </div>
                                        </td>
                                        <td style="font-size:13px;font-weight:500;">
                                            <?php echo htmlspecialchars($b['farmer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php if ($b['booking_type'] === 'equipment'): ?>
                                                <i class="fas fa-tractor"
                                                    style="color:#16a34a;margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['equipment_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                            <?php else: ?>
                                                <i class="fas fa-user-tie"
                                                    style="color:#2563eb;margin-right:4px;"></i>
                                                <?php echo htmlspecialchars($b['expert_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo format_date($b['service_date']); ?>
                                        </td>
                                        <td style="font-size:13px;color:#6b7280;">
                                            <?php echo htmlspecialchars($b['district'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:600;">
                                            <?php echo $b['total_amount']
                                                ? format_currency($b['total_amount'])
                                                : '-'; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge
                                                status-<?php echo $b['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $b['status'])); ?>
                                            </span>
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