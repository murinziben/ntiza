<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ── Handle POST actions ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/disputes.php');
    }

    $action     = sanitize_input($_POST['action'] ?? '');
    $dispute_id = (int)($_POST['dispute_id'] ?? 0);

    if ($action === 'update_status' && $dispute_id) {
        $new_status  = sanitize_input($_POST['status'] ?? '');
        $admin_notes = sanitize_input($_POST['admin_notes'] ?? '');
        $allowed     = ['under_review','resolved','closed'];

        if (!in_array($new_status, $allowed)) {
            set_flash_message('error', 'Invalid status.');
            redirect(SITE_URL . '/admin/disputes.php');
        }

        // Fetch dispute + raiser info
        $stmt = $pdo->prepare("
            SELECT d.*, b.booking_ref,
                   u.full_name AS raiser_name,
                   u.email     AS raiser_email,
                   u.role      AS raiser_role
            FROM disputes d
            JOIN bookings b ON b.id = d.booking_id
            JOIN users u    ON u.id = d.raised_by
            WHERE d.id = ?
        ");
        $stmt->execute([$dispute_id]);
        $dispute = $stmt->fetch();

        if ($dispute) {
            $resolved_at = in_array($new_status, ['resolved','closed'])
                ? date('Y-m-d H:i:s') : null;

            $pdo->prepare("
                UPDATE disputes SET
                    status      = ?,
                    admin_notes = ?,
                    resolved_by = ?,
                    resolved_at = ?
                WHERE id = ?
            ")->execute([
                $new_status,
                $admin_notes ?: null,
                $admin['id'],
                $resolved_at,
                $dispute_id
            ]);

            // In-app notification to raiser
            $status_labels = [
                'under_review' => 'is now under review',
                'resolved'     => 'has been resolved',
                'closed'       => 'has been closed',
            ];
            create_notification(
                $dispute['raised_by'],
                'Dispute ' . ($status_labels[$new_status] ?? 'updated'),
                'Your dispute about booking ' . $dispute['booking_ref'] .
                ($admin_notes ? ': ' . $admin_notes : '.'),
                'general'
            );

            // Email notification to raiser
            email_dispute_status_updated(
                $dispute['raiser_email'],
                $dispute['raiser_name'],
                'DSP-' . str_pad($dispute_id, 4, '0', STR_PAD_LEFT),
                $dispute['booking_ref'],
                $dispute['subject'],
                $new_status,
                $admin_notes
            );

            log_admin_action($admin['id'], 'Updated dispute status',
                'dispute', $dispute_id, $new_status);
            set_flash_message('success', 'Dispute status updated and user notified.');
        }

        redirect(SITE_URL . '/admin/disputes.php');
    }
}

// ── Filters ──────────────────────────────────────────────────
$status_filter = sanitize_input($_GET['status'] ?? '');
$page_num      = max(1, (int)($_GET['page'] ?? 1));

$where  = [];
$params = [];

if (!empty($status_filter)) {
    $where[]  = 'd.status = ?';
    $params[] = $status_filter;
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Count
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM disputes d $where_sql
");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/admin/disputes.php?' .
    http_build_query(array_filter(['status' => $status_filter]));

// Fetch
$stmt = $pdo->prepare("
    SELECT d.*,
           b.booking_ref, b.booking_type, b.service_date,
           b.total_amount,
           u.full_name  AS raiser_name,
           u.email      AS raiser_email,
           u.role       AS raiser_role,
           a.full_name  AS resolver_name
    FROM disputes d
    JOIN bookings b ON b.id = d.booking_id
    JOIN users u    ON u.id = d.raised_by
    LEFT JOIN users a ON a.id = d.resolved_by
    $where_sql
    ORDER BY
        CASE d.status
            WHEN 'open'         THEN 1
            WHEN 'under_review' THEN 2
            WHEN 'resolved'     THEN 3
            WHEN 'closed'       THEN 4
        END,
        d.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$disputes = $stmt->fetchAll();

// Summary counts
$counts = [];
foreach (['open','under_review','resolved','closed'] as $s) {
    $cs = $pdo->prepare("SELECT COUNT(*) FROM disputes WHERE status = ?");
    $cs->execute([$s]);
    $counts[$s] = (int)$cs->fetchColumn();
}
$total_disputes = array_sum($counts);

$page_title = 'Disputes';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Disputes | <?php echo PLATFORM_NAME; ?></title>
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

            <!-- Page Header -->
            <div class="page-header">
                <h1>Dispute Management</h1>
                <p>Review and resolve booking disputes raised by farmers and owners</p>
            </div>

            <!-- Summary Stats -->
            <div class="stats-grid" style="margin-bottom:16px;">
                <div class="stat-card kpi-card red">
                    <div class="stat-card-icon stat-icon-red">
                        <i class="fas fa-circle-exclamation"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $counts['open']; ?></div>
                        <div class="stat-card-label">Open</div>
                    </div>
                </div>
                <div class="stat-card kpi-card yellow">
                    <div class="stat-card-icon stat-icon-yellow">
                        <i class="fas fa-magnifying-glass"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $counts['under_review']; ?></div>
                        <div class="stat-card-label">Under Review</div>
                    </div>
                </div>
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $counts['resolved']; ?></div>
                        <div class="stat-card-label">Resolved</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-lock"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $counts['closed']; ?></div>
                        <div class="stat-card-label">Closed</div>
                    </div>
                </div>
            </div>

            <!-- Filter tabs -->
            <div style="display:flex;gap:4px;margin-bottom:14px;
                border-bottom:1px solid #e5e7eb;padding-bottom:0;">
                <?php
                $tabs = [
                    ''             => 'All (' . $total_disputes . ')',
                    'open'         => 'Open (' . $counts['open'] . ')',
                    'under_review' => 'Under Review (' . $counts['under_review'] . ')',
                    'resolved'     => 'Resolved (' . $counts['resolved'] . ')',
                    'closed'       => 'Closed (' . $counts['closed'] . ')',
                ];
                foreach ($tabs as $val => $label):
                    $active = $status_filter === $val;
                ?>
                    <a href="<?php echo SITE_URL; ?>/admin/disputes.php<?php echo $val ? '?status=' . $val : ''; ?>"
                        style="display:inline-flex;align-items:center;gap:6px;
                        padding:8px 14px;font-size:12px;font-weight:500;
                        text-decoration:none;border-bottom:2px solid
                        <?php echo $active ? '#16a34a' : 'transparent'; ?>;
                        color:<?php echo $active ? '#16a34a' : '#6b7280'; ?>;
                        margin-bottom:-1px;">
                        <?php echo $label; ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Disputes Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-scale-balanced"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Disputes
                        <span style="font-size:11px;font-weight:400;
                            color:#6b7280;margin-left:4px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>

                <?php if (empty($disputes)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-scale-balanced"></i>
                        <p>No disputes found.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Ref</th>
                                    <th>Booking</th>
                                    <th>Raised By</th>
                                    <th>Subject</th>
                                    <th>Date</th>
                                    <th style="text-align:center;">Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($disputes as $d): ?>
                                    <tr>
                                        <!-- Dispute ref -->
                                        <td style="font-size:11px;font-weight:700;
                                            color:#16a34a;white-space:nowrap;">
                                            DSP-<?php echo str_pad($d['id'], 4, '0', STR_PAD_LEFT); ?>
                                        </td>

                                        <!-- Booking -->
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/admin/booking_detail.php?id=<?php echo $d['booking_id']; ?>"
                                                style="font-size:12px;font-weight:600;
                                                color:#2563eb;">
                                                <?php echo htmlspecialchars($d['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                            <div style="font-size:10px;color:#9ca3af;">
                                                <?php echo format_date($d['service_date']); ?>
                                                &bull;
                                                <?php echo format_currency($d['total_amount']); ?>
                                            </div>
                                        </td>

                                        <!-- Raised by -->
                                        <td>
                                            <div style="font-size:12px;font-weight:600;
                                                color:#111827;">
                                                <?php echo htmlspecialchars($d['raiser_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div style="font-size:10px;color:#9ca3af;">
                                                <?php echo ucfirst($d['raiser_role']); ?>
                                            </div>
                                        </td>

                                        <!-- Subject -->
                                        <td style="max-width:200px;">
                                            <div style="font-size:12px;font-weight:500;
                                                color:#374151;white-space:nowrap;
                                                overflow:hidden;text-overflow:ellipsis;">
                                                <?php echo htmlspecialchars($d['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <?php if ($d['description']): ?>
                                                <div style="font-size:10px;color:#9ca3af;
                                                    white-space:nowrap;overflow:hidden;
                                                    text-overflow:ellipsis;">
                                                    <?php echo htmlspecialchars(substr($d['description'], 0, 60), ENT_QUOTES, 'UTF-8'); ?>...
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Date raised -->
                                        <td style="font-size:11px;color:#9ca3af;
                                            white-space:nowrap;">
                                            <?php echo format_date($d['created_at']); ?>
                                        </td>

                                        <!-- Status -->
                                        <td style="text-align:center;">
                                            <span class="status-badge status-<?php echo str_replace('_','-',$d['status']); ?>
                                                <?php echo $d['status'] === 'under_review' ? 'status-under_review' : 'status-' . $d['status']; ?>">
                                                <?php echo ucfirst(str_replace('_',' ',$d['status'])); ?>
                                            </span>
                                        </td>

                                        <!-- Actions -->
                                        <td>
                                            <button class="btn btn-sm btn-primary"
                                                onclick="openResolvePanel(<?php echo htmlspecialchars(json_encode([
                                                    'id'          => $d['id'],
                                                    'ref'         => 'DSP-' . str_pad($d['id'], 4, '0', STR_PAD_LEFT),
                                                    'booking_ref' => $d['booking_ref'],
                                                    'raiser'      => $d['raiser_name'],
                                                    'subject'     => $d['subject'],
                                                    'description' => $d['description'],
                                                    'status'      => $d['status'],
                                                    'admin_notes' => $d['admin_notes'] ?? '',
                                                ]), ENT_QUOTES, 'UTF-8'); ?>)">
                                                <i class="fas fa-pen-to-square"></i>
                                                Manage
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php echo render_pagination($page_num, $total_pages,
                        $pagination_url, $total_records); ?>
                <?php endif; ?>
            </div>

            <!-- Resolve Panel -->
            <div class="form-panel" id="resolvePanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-scale-balanced"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Manage Dispute
                        <span id="rp_ref"
                            style="font-size:11px;font-weight:400;
                            color:#6b7280;margin-left:6px;"></span>
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('resolvePanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">

                    <!-- Dispute details -->
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;
                        border-radius:8px;padding:14px;margin-bottom:16px;">
                        <div style="display:grid;grid-template-columns:1fr 1fr;
                            gap:10px;font-size:12px;">
                            <div>
                                <span style="color:#9ca3af;">Booking:</span>
                                <strong id="rp_booking" style="color:#111827;
                                    margin-left:6px;"></strong>
                            </div>
                            <div>
                                <span style="color:#9ca3af;">Raised By:</span>
                                <strong id="rp_raiser" style="color:#111827;
                                    margin-left:6px;"></strong>
                            </div>
                            <div style="grid-column:span 2;">
                                <span style="color:#9ca3af;">Subject:</span>
                                <strong id="rp_subject" style="color:#111827;
                                    margin-left:6px;"></strong>
                            </div>
                            <div style="grid-column:span 2;">
                                <span style="color:#9ca3af;">Description:</span>
                                <div id="rp_description"
                                    style="color:#374151;margin-top:4px;
                                    line-height:1.6;"></div>
                            </div>
                        </div>
                    </div>

                    <form method="POST">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="dispute_id" id="rp_id">

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div class="form-group">
                                <label class="form-label">Update Status</label>
                                <select name="status" id="rp_status"
                                    class="form-control">
                                    <option value="under_review">Under Review</option>
                                    <option value="resolved">Resolved</option>
                                    <option value="closed">Closed</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Resolution Notes
                                <span style="font-weight:400;color:#9ca3af;font-size:11px;">
                                    — This will be sent to the user by email
                                </span>
                            </label>
                            <textarea name="admin_notes" id="rp_notes"
                                class="form-control" rows="4"
                                placeholder="Explain the resolution or action taken..."></textarea>
                        </div>

                        <div style="display:flex;gap:10px;align-items:center;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i>
                                Update & Notify User
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('resolvePanel')">
                                Cancel
                            </button>
                            <span style="font-size:11px;color:#9ca3af;margin-left:4px;">
                                <i class="fas fa-envelope"
                                    style="margin-right:3px;"></i>
                                User will receive an email notification
                            </span>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function togglePanel(id) {
    var panel = document.getElementById(id);
    panel.classList.toggle('open');
    if (panel.classList.contains('open')) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function openResolvePanel(d) {
    document.getElementById('rp_id').value          = d.id;
    document.getElementById('rp_ref').textContent   = d.ref;
    document.getElementById('rp_booking').textContent = d.booking_ref;
    document.getElementById('rp_raiser').textContent  = d.raiser;
    document.getElementById('rp_subject').textContent = d.subject;
    document.getElementById('rp_description').textContent = d.description;
    document.getElementById('rp_notes').value        = d.admin_notes || '';

    // Set current status
    var sel = document.getElementById('rp_status');
    var nextStatus = {
        'open'         : 'under_review',
        'under_review' : 'resolved',
        'resolved'     : 'closed',
        'closed'       : 'closed',
    };
    sel.value = nextStatus[d.status] || 'under_review';

    var panel = document.getElementById('resolvePanel');
    panel.classList.add('open');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>