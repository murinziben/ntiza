<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ============================================================
// HANDLE POST ACTIONS
// ============================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request. Please try again.');
        redirect(SITE_URL . '/admin/applications.php');
    }

    $app_id      = (int)($_POST['app_id']      ?? 0);
    $action      = sanitize_input($_POST['action']      ?? '');
    $admin_notes = sanitize_input($_POST['admin_notes'] ?? '');

    // Fetch the application
    $stmt = $pdo->prepare('SELECT * FROM applications WHERE id = ?');
    $stmt->execute([$app_id]);
    $application = $stmt->fetch();

    if (!$application) {
        set_flash_message('error', 'Application not found.');
        redirect(SITE_URL . '/admin/applications.php');
    }

    if ($application['status'] !== 'pending') {
        set_flash_message('error', 'This application has already been processed.');
        redirect(SITE_URL . '/admin/applications.php');
    }

    // ----------------------------------------------------------
    // APPROVE APPLICATION
    // ----------------------------------------------------------
    if ($action === 'approve') {
        $pdo->beginTransaction();
        try {
            // Check if email already has a user account
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$application['email']]);
            if ($stmt->fetch()) {
                $pdo->rollBack();
                set_flash_message('error', 'A user account already exists for this email address.');
                redirect(SITE_URL . '/admin/applications.php?id=' . $app_id);
            }

            // Generate a secure temporary password
            $temp_password = ucfirst($application['applicant_type']) . '@' . rand(1000, 9999);

            $role_map = [
                'owner'  => ROLE_OWNER,
                'expert' => ROLE_EXPERT,
                'agent'  => ROLE_AGENT,
            ];
            $role = $role_map[$application['applicant_type']] ?? ROLE_FARMER;

            // Create user account
            $stmt = $pdo->prepare('
                INSERT INTO users
                    (full_name, email, phone, password_hash, role, status, email_verified)
                VALUES (?, ?, ?, ?, ?, "active", 1)
            ');
            $stmt->execute([
                $application['full_name'],
                $application['email'],
                $application['phone'],
                hash_password($temp_password),
                $role
            ]);
            $user_id = $pdo->lastInsertId();

            // Create role-specific profile
            if ($role === ROLE_OWNER) {
                $pdo->prepare('
                    INSERT INTO owner_profiles (user_id, district)
                    VALUES (?, ?)
                ')->execute([$user_id, $application['district']]);
            }

            if ($role === ROLE_EXPERT) {
                $pdo->prepare('
                    INSERT INTO expert_profiles (user_id, specialization, district)
                    VALUES (?, ?, ?)
                ')->execute([$user_id, 'General', $application['district']]);
            }

            if ($role === ROLE_AGENT) {
                $agent_code = generate_agent_code();
                $pdo->prepare('
                    INSERT INTO agent_profiles (user_id, agent_code, district)
                    VALUES (?, ?, ?)
                ')->execute([$user_id, $agent_code, $application['district']]);
            }

            // Mark application as approved
            $pdo->prepare('
                UPDATE applications
                SET status       = "approved",
                    reviewed_by  = ?,
                    reviewed_at  = NOW(),
                    admin_notes  = ?
                WHERE id = ?
            ')->execute([$admin['id'], $admin_notes ?: 'Application approved.', $app_id]);

            // Create in-app welcome notification
            create_notification(
                $user_id,
                'Application Approved - Welcome to NTIZA',
                'Congratulations! Your application has been approved. ' .
                'Your account is now active. Please log in and change your temporary password.',
                'approval'
            );

            // Log admin action
            log_admin_action(
                $admin['id'],
                'Approved application and created user account',
                'application',
                $app_id,
                'Created ' . $role . ' account for ' . $application['full_name']
            );

            $pdo->commit();

            // Send approval email with credentials AFTER commit
            $email_sent = email_application_approved(
                $application['email'],
                $application['full_name'],
                $application['applicant_type'],
                $temp_password
            );

            if ($email_sent) {
                set_flash_message(
                    'success',
                    'Application approved. User account created and login credentials ' .
                    'sent to ' . $application['email'] . '.'
                );
            } else {
                set_flash_message(
                    'warning',
                    'Application approved and account created, but the email could not be sent. ' .
                    'Please inform the applicant manually. ' .
                    'Temporary password: ' . $temp_password
                );
            }

            redirect(SITE_URL . '/admin/applications.php');

        } catch (Exception $e) {
            $pdo->rollBack();
            error_log('Application approval error: ' . $e->getMessage());
            set_flash_message('error', 'Approval failed due to a system error. Please try again.');
            redirect(SITE_URL . '/admin/applications.php?id=' . $app_id);
        }
    }

    // ----------------------------------------------------------
    // REJECT APPLICATION
    // ----------------------------------------------------------
    if ($action === 'reject') {
        if (empty($admin_notes)) {
            set_flash_message('error', 'Please provide a reason for rejection.');
            redirect(SITE_URL . '/admin/applications.php?id=' . $app_id);
        }

        try {
            // Mark application as rejected
            $pdo->prepare('
                UPDATE applications
                SET status      = "rejected",
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    admin_notes = ?
                WHERE id = ?
            ')->execute([$admin['id'], $admin_notes, $app_id]);

            // Log admin action
            log_admin_action(
                $admin['id'],
                'Rejected application',
                'application',
                $app_id,
                'Reason: ' . $admin_notes
            );

            // Send rejection email to applicant
            $email_sent = email_application_rejected(
                $application['email'],
                $application['full_name'],
                $application['applicant_type'],
                $admin_notes
            );

            if ($email_sent) {
                set_flash_message(
                    'success',
                    'Application rejected. The applicant has been notified by email.'
                );
            } else {
                set_flash_message(
                    'warning',
                    'Application rejected, but the notification email could not be sent. ' .
                    'Please inform the applicant manually at: ' . $application['email']
                );
            }

            redirect(SITE_URL . '/admin/applications.php');

        } catch (Exception $e) {
            error_log('Application rejection error: ' . $e->getMessage());
            set_flash_message('error', 'Rejection failed. Please try again.');
            redirect(SITE_URL . '/admin/applications.php?id=' . $app_id);
        }
    }
}

// ============================================================
// FETCH DATA
// ============================================================

$status_filter = sanitize_input($_GET['status'] ?? 'pending');
$type_filter   = sanitize_input($_GET['type']   ?? '');
$search        = sanitize_input($_GET['search'] ?? '');
$page_num      = max(1, (int)($_GET['page']     ?? 1));

$where  = [];
$params = [];

if (!empty($status_filter)) {
    $where[]  = 'a.status = ?';
    $params[] = $status_filter;
}
if (!empty($type_filter)) {
    $where[]  = 'a.applicant_type = ?';
    $params[] = $type_filter;
}
if (!empty($search)) {
    $where[]  = '(a.full_name LIKE ? OR a.email LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM applications a $where_sql");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/admin/applications.php?' . http_build_query(
    array_filter(['status' => $status_filter, 'type' => $type_filter, 'search' => $search])
);

$stmt = $pdo->prepare("
    SELECT a.*, u.full_name AS reviewed_by_name
    FROM applications a
    LEFT JOIN users u ON u.id = a.reviewed_by
    $where_sql
    ORDER BY
        CASE a.status WHEN 'pending' THEN 0 ELSE 1 END,
        a.created_at ASC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$applications = $stmt->fetchAll();

// Count badges
$stmt = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'");
$total_pending = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'approved'");
$total_approved = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'rejected'");
$total_rejected = (int)$stmt->fetchColumn();

// Single application detail
$selected_app = null;
if (!empty($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM applications WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $selected_app = $stmt->fetch();
}

$page_title = 'Applications';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Applications | <?php echo PLATFORM_NAME; ?></title>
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
                <h1>Applications</h1>
                <p>Review and manage Equipment Owner, Expert, and Agent applications.</p>
            </div>

            <!-- Stats -->
            <div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:28px;">
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_pending; ?></div>
                        <div class="stat-card-label">Pending Review</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_approved; ?></div>
                        <div class="stat-card-label">Approved</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-red">
                        <i class="fas fa-circle-xmark"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_rejected; ?></div>
                        <div class="stat-card-label">Rejected</div>
                    </div>
                </div>
            </div>

            <!-- ================================================
                 SINGLE APPLICATION REVIEW PANEL
            ================================================ -->
            <?php if ($selected_app): ?>
                <div class="dash-card" style="margin-bottom:28px;border-top:4px solid
                    <?php echo $selected_app['status'] === 'pending'
                        ? '#d97706'
                        : ($selected_app['status'] === 'approved' ? '#16a34a' : '#dc2626'); ?>;">

                    <div class="dash-card-header">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <h3>
                                Application #<?php echo $selected_app['id']; ?>
                                &mdash;
                                <?php echo htmlspecialchars($selected_app['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </h3>
                            <span class="status-badge
                                <?php echo $selected_app['status'] === 'approved'
                                    ? 'status-completed'
                                    : ($selected_app['status'] === 'rejected'
                                        ? 'status-cancelled' : 'status-pending'); ?>">
                                <?php echo ucfirst($selected_app['status']); ?>
                            </span>
                        </div>
                        <a href="<?php echo SITE_URL; ?>/admin/applications.php?status=<?php echo $status_filter; ?>"
                            class="btn btn-sm btn-outline">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>

                    <div class="dash-card-body">

                        <!-- Applicant details + description -->
                        <div class="dash-grid-2" style="margin-bottom:24px;">
                            <div>
                                <p style="font-size:12px;font-weight:600;text-transform:uppercase;
                                    color:#6b7280;margin-bottom:12px;letter-spacing:0.5px;">
                                    Applicant Details
                                </p>
                                <table style="width:100%;border-collapse:collapse;">
                                    <?php
                                    $type_labels = [
                                        'owner'  => 'Equipment Owner',
                                        'expert' => 'Agricultural Expert',
                                        'agent'  => 'Booking Agent',
                                    ];
                                    $rows = [
                                        ['Application Type', $type_labels[$selected_app['applicant_type']] ?? ucfirst($selected_app['applicant_type'])],
                                        ['Full Name',        $selected_app['full_name']],
                                        ['Email',            $selected_app['email']],
                                        ['Phone',            $selected_app['phone']],
                                        ['District',         $selected_app['district'] ?: 'Not provided'],
                                        ['Submitted',        format_datetime($selected_app['created_at'])],
                                    ];
                                    foreach ($rows as $row): ?>
                                        <tr>
                                            <td style="padding:9px 0;font-size:13px;font-weight:600;
                                                color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;">
                                                <?php echo $row[0]; ?>
                                            </td>
                                            <td style="padding:9px 0;font-size:14px;color:#111827;
                                                border-bottom:1px solid #f3f4f6;">
                                                <?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>

                                <?php if ($selected_app['document_path']): ?>
                                    <div style="margin-top:16px;">
                                        <a href="<?php echo SITE_URL . '/' . $selected_app['document_path']; ?>"
                                            target="_blank" class="btn btn-outline btn-sm">
                                            <i class="fas fa-file-pdf"></i> View Uploaded Document
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div>
                                <p style="font-size:12px;font-weight:600;text-transform:uppercase;
                                    color:#6b7280;margin-bottom:12px;letter-spacing:0.5px;">
                                    Background / Description
                                </p>
                                <div style="font-size:14px;color:#374151;line-height:1.8;
                                    background:#f9fafb;border-radius:8px;padding:16px;
                                    border:1px solid #e5e7eb;min-height:120px;">
                                    <?php echo nl2br(htmlspecialchars($selected_app['details'], ENT_QUOTES, 'UTF-8')); ?>
                                </div>
                            </div>
                        </div>

                        <!-- Already processed message -->
                        <?php if ($selected_app['status'] !== 'pending'): ?>
                            <div class="alert <?php echo $selected_app['status'] === 'approved' ? 'alert-success' : 'alert-error'; ?>">
                                <i class="fas fa-circle-info"></i>
                                This application was <strong><?php echo $selected_app['status']; ?></strong>
                                on <?php echo format_datetime($selected_app['reviewed_at']); ?>.
                                <?php if ($selected_app['admin_notes']): ?>
                                    &nbsp;&bull;&nbsp; Notes: <?php echo htmlspecialchars($selected_app['admin_notes'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php endif; ?>
                            </div>

                        <?php else: ?>

                        <!-- Action forms for pending applications -->
                        <hr style="border:none;border-top:1px solid #e5e7eb;margin:8px 0 24px;">

                        <p style="font-size:13px;font-weight:600;color:#374151;margin-bottom:16px;">
                            <i class="fas fa-gavel" style="margin-right:6px;color:#d97706;"></i>
                            Review Decision
                        </p>

                        <div class="dash-grid-2" style="margin-bottom:0;">

                            <!-- APPROVE FORM -->
                            <div style="background:#f0fdf4;border:1px solid #bbf7d0;
                                border-radius:10px;padding:20px;">
                                <h4 style="font-size:15px;font-weight:600;color:#15803d;
                                    margin-bottom:6px;">
                                    <i class="fas fa-circle-check" style="margin-right:6px;"></i>
                                    Approve Application
                                </h4>
                                <p style="font-size:13px;color:#166534;margin-bottom:16px;line-height:1.6;">
                                    This will create a user account and send login credentials
                                    to <strong><?php echo htmlspecialchars($selected_app['email'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                                </p>
                                <form method="POST" action="">
                                    <?php echo csrf_input_field(); ?>
                                    <input type="hidden" name="app_id" value="<?php echo $selected_app['id']; ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <div class="form-group">
                                        <label class="form-label">Approval Note (optional)</label>
                                        <textarea name="admin_notes" class="form-control" rows="2"
                                            placeholder="Any notes about this approval..."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100"
                                        onclick="return confirm('Approve this application and create a user account? Login credentials will be emailed to the applicant.')">
                                        <i class="fas fa-circle-check"></i>
                                        Approve &amp; Create Account
                                    </button>
                                </form>
                            </div>

                            <!-- REJECT FORM -->
                            <div style="background:#fff1f2;border:1px solid #fecdd3;
                                border-radius:10px;padding:20px;">
                                <h4 style="font-size:15px;font-weight:600;color:#be123c;
                                    margin-bottom:6px;">
                                    <i class="fas fa-circle-xmark" style="margin-right:6px;"></i>
                                    Reject Application
                                </h4>
                                <p style="font-size:13px;color:#9f1239;margin-bottom:16px;line-height:1.6;">
                                    The applicant will receive an email with your reason for rejection.
                                    A clear reason helps them understand and reapply if appropriate.
                                </p>
                                <form method="POST" action="">
                                    <?php echo csrf_input_field(); ?>
                                    <input type="hidden" name="app_id" value="<?php echo $selected_app['id']; ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <div class="form-group">
                                        <label class="form-label">Reason for Rejection <span>*</span></label>
                                        <textarea name="admin_notes" class="form-control" rows="2"
                                            placeholder="e.g. Incomplete documentation, area not yet served..."
                                            required></textarea>
                                        <p class="form-hint">
                                            This message will be included in the rejection email.
                                        </p>
                                    </div>
                                    <button type="submit" class="btn btn-danger w-100"
                                        onclick="return confirm('Reject this application? An email will be sent to the applicant with your reason.')">
                                        <i class="fas fa-circle-xmark"></i>
                                        Reject &amp; Notify Applicant
                                    </button>
                                </form>
                            </div>

                        </div>
                        <?php endif; ?>

                    </div>
                </div>
            <?php endif; ?>

            <!-- ================================================
                 FILTERS
            ================================================ -->
            <div class="dash-card" style="margin-bottom:20px;">
                <div class="dash-card-body" style="padding:14px 20px;">
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <?php
                            $filter_tabs = [
                                'pending'  => ['label' => 'Pending',  'count' => $total_pending],
                                'approved' => ['label' => 'Approved', 'count' => $total_approved],
                                'rejected' => ['label' => 'Rejected', 'count' => $total_rejected],
                                ''         => ['label' => 'All',      'count' => $total_pending + $total_approved + $total_rejected],
                            ];
                            foreach ($filter_tabs as $val => $tab): ?>
                                <a href="?status=<?php echo $val; ?>"
                                    class="btn btn-sm <?php echo $status_filter === $val ? 'btn-primary' : 'btn-outline'; ?>">
                                    <?php echo $tab['label']; ?>
                                    <?php if ($val === 'pending' && $tab['count'] > 0): ?>
                                        <span style="background:rgba(255,255,255,0.3);
                                            padding:1px 6px;border-radius:99px;font-size:11px;
                                            margin-left:4px;"><?php echo $tab['count']; ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <form method="GET" style="margin-left:auto;display:flex;gap:8px;">
                            <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
                            <div class="search-input-wrap">
                                <i class="fas fa-search search-icon"></i>
                                <input type="text" name="search" class="form-control"
                                    style="padding-left:36px;width:220px;"
                                    placeholder="Search by name or email..."
                                    value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Search</button>
                            <?php if ($search): ?>
                                <a href="?status=<?php echo $status_filter; ?>"
                                    class="btn btn-outline btn-sm">Clear</a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ================================================
                 APPLICATIONS TABLE
            ================================================ -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        <?php echo ucfirst($status_filter ?: 'All'); ?> Applications
                        <span style="font-size:13px;font-weight:400;color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?>)
                        </span>
                    </h3>
                </div>

                <?php if (empty($applications)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-folder-open"></i>
                        <p>No <?php echo $status_filter; ?> applications found.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Applicant</th>
                                    <th>Type</th>
                                    <th>District</th>
                                    <th>Submitted</th>
                                    <th>Status</th>
                                    <th>Reviewed By</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($applications as $app): ?>
                                    <tr style="<?php echo $app['status'] === 'pending' ? 'background:#fffbeb;' : ''; ?>">
                                        <td>
                                            <div style="font-weight:600;font-size:14px;color:#111827;">
                                                <?php echo htmlspecialchars($app['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div style="font-size:12px;color:#6b7280;margin-top:2px;">
                                                <?php echo htmlspecialchars($app['email'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div style="font-size:12px;color:#9ca3af;">
                                                <?php echo htmlspecialchars($app['phone'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php
                                            $type_icons = [
                                                'owner'  => 'fa-gear',
                                                'expert' => 'fa-user-tie',
                                                'agent'  => 'fa-handshake',
                                            ];
                                            $type_labels = [
                                                'owner'  => 'Equipment Owner',
                                                'expert' => 'Agri Expert',
                                                'agent'  => 'Booking Agent',
                                            ];
                                            $icon = $type_icons[$app['applicant_type']] ?? 'fa-user';
                                            $label = $type_labels[$app['applicant_type']] ?? ucfirst($app['applicant_type']);
                                            ?>
                                            <span class="status-badge status-confirmed">
                                                <i class="fas <?php echo $icon; ?>"
                                                    style="margin-right:4px;"></i>
                                                <?php echo $label; ?>
                                            </span>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($app['district'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <div style="font-size:13px;">
                                                <?php echo format_date($app['created_at']); ?>
                                            </div>
                                            <div style="font-size:11px;color:#9ca3af;">
                                                <?php echo date('H:i', strtotime($app['created_at'])); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge
                                                <?php echo $app['status'] === 'approved'
                                                    ? 'status-completed'
                                                    : ($app['status'] === 'rejected'
                                                        ? 'status-cancelled'
                                                        : 'status-pending'); ?>">
                                                <?php if ($app['status'] === 'pending'): ?>
                                                    <i class="fas fa-clock"
                                                        style="margin-right:4px;"></i>
                                                <?php elseif ($app['status'] === 'approved'): ?>
                                                    <i class="fas fa-circle-check"
                                                        style="margin-right:4px;"></i>
                                                <?php else: ?>
                                                    <i class="fas fa-circle-xmark"
                                                        style="margin-right:4px;"></i>
                                                <?php endif; ?>
                                                <?php echo ucfirst($app['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size:13px;color:#6b7280;">
                                            <?php if ($app['reviewed_by_name']): ?>
                                                <div><?php echo htmlspecialchars($app['reviewed_by_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <div style="font-size:11px;color:#9ca3af;">
                                                    <?php echo $app['reviewed_at'] ? format_date($app['reviewed_at']) : ''; ?>
                                                </div>
                                            <?php else: ?>
                                                <span style="color:#9ca3af;">Not yet</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/admin/applications.php?id=<?php echo $app['id']; ?>&status=<?php echo $status_filter; ?>"
                                                class="btn btn-sm <?php echo $app['status'] === 'pending' ? 'btn-primary' : 'btn-outline'; ?>">
                                                <?php echo $app['status'] === 'pending' ? 'Review' : 'View'; ?>
                                            </a>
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