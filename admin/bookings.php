<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ── Read filters ──────────────────────────────────────────────
$search        = sanitize_input($_GET['search'] ?? '');
$status_filter = sanitize_input($_GET['status'] ?? '');
$type_filter   = sanitize_input($_GET['type']   ?? '');
$page_num      = max(1, (int)($_GET['page']     ?? 1));

// ── Build WHERE ───────────────────────────────────────────────
$where  = [];
$params = [];

if (!empty($search)) {
    $where[]  = '(b.booking_ref LIKE ? OR f.full_name LIKE ? OR f.email LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (!empty($status_filter)) {
    $where[]  = 'b.status = ?';
    $params[] = $status_filter;
}
if (!empty($type_filter)) {
    $where[]  = 'b.booking_type = ?';
    $params[] = $type_filter;
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ── Count ─────────────────────────────────────────────────────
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

// ── Fetch ─────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.booking_type, b.service_date,
           b.status, b.total_amount, b.created_at, b.district,
           f.full_name  AS farmer_name,
           e.name       AS equipment_name,
           ex.full_name AS expert_name,
           a.full_name  AS agent_name
    FROM bookings b
    JOIN users f          ON f.id  = b.farmer_id
    LEFT JOIN equipment e   ON e.id  = b.equipment_id
    LEFT JOIN users ex      ON ex.id = b.expert_id
    LEFT JOIN users a       ON a.id  = b.agent_id
    $where_sql
    ORDER BY b.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// ── Pagination URL ────────────────────────────────────────────
$pagination_url = SITE_URL . '/admin/bookings.php?' . http_build_query(
    array_filter(['search' => $search, 'status' => $status_filter, 'type' => $type_filter])
);

$page_title = 'Bookings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings | <?php echo PLATFORM_NAME; ?></title>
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

            <div style="display:flex;align-items:center;justify-content:space-between;
                flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#111827;margin-bottom:4px;">
                        All Bookings
                    </h1>
                    <p style="font-size:14px;color:#6b7280;">
                        View and manage all equipment and expert bookings.
                    </p>
                </div>
            </div>

            <!-- Filters -->
            <div class="dash-card" style="margin-bottom:20px;">
                <div style="padding:16px 20px;">
                    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                        <div style="position:relative;flex:1;min-width:220px;">
                            <i class="fas fa-search" style="position:absolute;left:12px;
                                top:50%;transform:translateY(-50%);color:#9ca3af;font-size:13px;"></i>
                            <input type="text" name="search" class="form-control"
                                style="padding-left:36px;"
                                placeholder="Search by ref, farmer name or email..."
                                value="<?php echo htmlspecialchars($search, ENT_QUOTES,'UTF-8'); ?>">
                        </div>
                        <select name="status" class="form-control" style="width:160px;"
                            onchange="this.form.submit()">
                            <option value="">All Statuses</option>
                            <?php foreach (['pending','confirmed','in_progress','completed','cancelled'] as $s): ?>
                                <option value="<?php echo $s; ?>"
                                    <?php echo $status_filter===$s?'selected':''; ?>>
                                    <?php echo ucfirst(str_replace('_',' ',$s)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select name="type" class="form-control" style="width:150px;"
                            onchange="this.form.submit()">
                            <option value="">All Types</option>
                            <option value="equipment" <?php echo $type_filter==='equipment'?'selected':''; ?>>Equipment</option>
                            <option value="expert"    <?php echo $type_filter==='expert'   ?'selected':''; ?>>Expert</option>
                        </select>
                        <button type="submit" class="btn btn-primary">Search</button>
                        <?php if ($search || $status_filter || $type_filter): ?>
                            <a href="<?php echo SITE_URL; ?>/admin/bookings.php"
                                class="btn btn-outline">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3 style="font-size:15px;font-weight:600;color:#111827;">
                        Bookings
                        <span style="font-size:13px;font-weight:400;color:#6b7280;margin-left:6px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>
                <?php if (empty($bookings)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-calendar-xmark"></i>
                        <p>No bookings found.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Reference</th>
                                    <th>Type</th>
                                    <th>Farmer</th>
                                    <th>Service</th>
                                    <th>Agent</th>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $i => $b): ?>
                                    <tr>
                                        <td style="font-size:12px;color:#9ca3af;">
                                            <?php echo ($offset + $i + 1); ?>
                                        </td>
                                        <td>
                                            <span style="font-size:12px;font-weight:700;
                                                color:#16a34a;">
                                                <?php echo htmlspecialchars($b['booking_ref'], ENT_QUOTES,'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($b['booking_type']==='equipment'): ?>
                                                <span style="display:inline-flex;align-items:center;
                                                    gap:4px;font-size:11px;font-weight:600;
                                                    background:#dcfce7;color:#15803d;
                                                    padding:2px 8px;border-radius:999px;">
                                                    <i class="fas fa-tractor"></i> Equipment
                                                </span>
                                            <?php else: ?>
                                                <span style="display:inline-flex;align-items:center;
                                                    gap:4px;font-size:11px;font-weight:600;
                                                    background:#dbeafe;color:#1d4ed8;
                                                    padding:2px 8px;border-radius:999px;">
                                                    <i class="fas fa-user-tie"></i> Expert
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:500;">
                                            <?php echo htmlspecialchars($b['farmer_name'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>
                                        <td style="font-size:13px;color:#374151;">
                                            <?php if ($b['booking_type']==='equipment'): ?>
                                                <?php echo htmlspecialchars($b['equipment_name'] ?? '-', ENT_QUOTES,'UTF-8'); ?>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($b['expert_name'] ?? '-', ENT_QUOTES,'UTF-8'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo $b['agent_name'] ? htmlspecialchars($b['agent_name'], ENT_QUOTES,'UTF-8') : '-'; ?>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;white-space:nowrap;">
                                            <?php echo format_date($b['service_date']); ?>
                                        </td>
                                        <td style="font-size:13px;font-weight:600;color:#111827;">
                                            <?php echo $b['total_amount'] ? format_currency($b['total_amount']) : '-'; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $b['status']; ?>">
                                                <?php echo ucfirst(str_replace('_',' ',$b['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/admin/booking_detail.php?id=<?php echo $b['id']; ?>"
                                                class="btn btn-sm btn-outline">View</a>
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