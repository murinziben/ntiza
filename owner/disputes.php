<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user = get_logged_in_user();
$pdo  = get_db_connection();

// ── Handle raise dispute POST ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/owner/disputes.php');
    }

    $action      = sanitize_input($_POST['action']      ?? '');
    $booking_id  = (int)($_POST['booking_id']           ?? 0);
    $subject     = sanitize_input($_POST['subject']     ?? '');
    $description = sanitize_input($_POST['description'] ?? '');

    if ($action === 'raise' && $booking_id && !empty($subject)
        && !empty($description)) {

        // Verify booking belongs to owner's equipment
        $stmt = $pdo->prepare("
            SELECT b.id, b.booking_ref, b.status
            FROM bookings b
            JOIN equipment e ON e.id = b.equipment_id
            WHERE b.id = ? AND e.owner_id = ?
        ");
        $stmt->execute([$booking_id, $user['id']]);
        $booking = $stmt->fetch();

        if (!$booking) {
            set_flash_message('error', 'Booking not found.');
            redirect(SITE_URL . '/owner/disputes.php');
        }

        // Check no open dispute already exists
        $existing = $pdo->prepare("
            SELECT id FROM disputes
            WHERE booking_id = ? AND raised_by = ?
            AND status NOT IN ('resolved','closed')
        ");
        $existing->execute([$booking_id, $user['id']]);
        if ($existing->fetch()) {
            set_flash_message('error',
                'You already have an open dispute for this booking.');
            redirect(SITE_URL . '/owner/disputes.php');
        }

        // Insert dispute
        $pdo->prepare("
            INSERT INTO disputes (booking_id, raised_by, subject, description)
            VALUES (?, ?, ?, ?)
        ")->execute([$booking_id, $user['id'], $subject, $description]);

        $dispute_id  = $pdo->lastInsertId();
        $dispute_ref = 'DSP-' . str_pad($dispute_id, 4, '0', STR_PAD_LEFT);

        // Notify admin in-app
        $admin_stmt = $pdo->query(
            "SELECT id FROM users WHERE role='admin' LIMIT 1");
        $admin_user = $admin_stmt->fetch();
        if ($admin_user) {
            create_notification(
                $admin_user['id'],
                'New Dispute Raised',
                $user['full_name'] . ' raised dispute ' . $dispute_ref .
                ' about booking ' . $booking['booking_ref'],
                'general'
            );
        }

        // Email to owner confirming submission
        email_dispute_raised_user(
            $user['email'],
            $user['full_name'],
            $dispute_ref,
            $booking['booking_ref'],
            $subject,
            $description
        );

        // Email to admin
        email_dispute_raised_admin(
            $user['full_name'],
            $user['email'],
            $user['role'],
            $dispute_ref,
            $booking['booking_ref'],
            $subject,
            $description
        );

        set_flash_message('success',
            'Dispute ' . $dispute_ref .
            ' submitted. You will receive a confirmation email shortly.');
        redirect(SITE_URL . '/owner/disputes.php');
    }
}

// ── Fetch owner's disputes ────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT d.*,
           b.booking_ref, b.service_date,
           b.total_amount, b.booking_type,
           f.full_name AS farmer_name
    FROM disputes d
    JOIN bookings b ON b.id = d.booking_id
    JOIN users f    ON f.id = b.farmer_id
    WHERE d.raised_by = ?
    ORDER BY d.created_at DESC
");
$stmt->execute([$user['id']]);
$disputes = $stmt->fetchAll();

// ── Fetch owner's eligible bookings ──────────────────────────
$stmt = $pdo->prepare("
    SELECT b.id, b.booking_ref, b.service_date,
           b.status, b.total_amount,
           e.name       AS equipment_name,
           f.full_name  AS farmer_name
    FROM bookings b
    JOIN equipment e ON e.id  = b.equipment_id
    JOIN users f     ON f.id  = b.farmer_id
    WHERE e.owner_id = ?
      AND b.status IN ('completed','confirmed','in_progress')
    ORDER BY b.service_date DESC
");
$stmt->execute([$user['id']]);
$eligible_bookings = $stmt->fetchAll();

// Count by status
$open_count     = count(array_filter($disputes,
    fn($d) => $d['status'] === 'open'));
$resolved_count = count(array_filter($disputes,
    fn($d) => $d['status'] === 'resolved'));

$page_title = 'My Disputes';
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
                <div style="display:flex;align-items:center;
                    justify-content:space-between;flex-wrap:wrap;gap:12px;">
                    <div>
                        <h1>My Disputes</h1>
                        <p>Raise and track complaints about your equipment bookings</p>
                    </div>
                    <?php if (!empty($eligible_bookings)): ?>
                        <button class="btn btn-primary"
                            onclick="togglePanel('raisePanel')">
                            <i class="fas fa-plus"></i> Raise Dispute
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-grid" style="margin-bottom:16px;">
                <div class="stat-card kpi-card red">
                    <div class="stat-card-icon stat-icon-red">
                        <i class="fas fa-circle-exclamation"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $open_count; ?></div>
                        <div class="stat-card-label">Open</div>
                    </div>
                </div>
                <div class="stat-card kpi-card yellow">
                    <div class="stat-card-icon stat-icon-yellow">
                        <i class="fas fa-magnifying-glass"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value">
                            <?php echo count(array_filter($disputes,
                                fn($d) => $d['status'] === 'under_review')); ?>
                        </div>
                        <div class="stat-card-label">Under Review</div>
                    </div>
                </div>
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $resolved_count; ?></div>
                        <div class="stat-card-label">Resolved</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-scale-balanced"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo count($disputes); ?></div>
                        <div class="stat-card-label">Total</div>
                    </div>
                </div>
            </div>

            <!-- Raise Dispute Panel -->
            <div class="form-panel" id="raisePanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-plus"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Raise a New Dispute
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('raisePanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <div style="background:#fef3c7;border:1px solid #fde68a;
                        border-radius:8px;padding:12px 16px;margin-bottom:16px;
                        font-size:12px;color:#92400e;display:flex;
                        align-items:flex-start;gap:8px;">
                        <i class="fas fa-triangle-exclamation"
                            style="margin-top:1px;flex-shrink:0;"></i>
                        <div>
                            Only raise a dispute if you have a genuine complaint
                            about a booking — for example, a farmer cancelled
                            unfairly or payment is incorrect. Our team will
                            review your case within 24-48 hours and you will
                            receive an email confirmation immediately.
                        </div>
                    </div>

                    <form method="POST">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="raise">

                        <div style="display:grid;
                            grid-template-columns:1fr 1fr;gap:16px;">

                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">
                                    Select Booking <span>*</span>
                                </label>
                                <select name="booking_id"
                                    class="form-control" required>
                                    <option value="">
                                        — Select a booking —
                                    </option>
                                    <?php foreach ($eligible_bookings as $b): ?>
                                        <option value="<?php echo $b['id']; ?>">
                                            <?php echo htmlspecialchars(
                                                $b['booking_ref'],
                                                ENT_QUOTES, 'UTF-8'); ?>
                                            — <?php echo htmlspecialchars(
                                                $b['equipment_name'],
                                                ENT_QUOTES, 'UTF-8'); ?>
                                            — Farmer:
                                            <?php echo htmlspecialchars(
                                                $b['farmer_name'],
                                                ENT_QUOTES, 'UTF-8'); ?>
                                            (<?php echo format_date(
                                                $b['service_date']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">
                                    Subject <span>*</span>
                                </label>
                                <input type="text" name="subject"
                                    class="form-control" required
                                    maxlength="255"
                                    placeholder="e.g. Farmer cancelled without notice — payment not received">
                            </div>

                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">
                                    Full Description <span>*</span>
                                </label>
                                <textarea name="description"
                                    class="form-control" rows="5"
                                    required
                                    placeholder="Describe the issue in full detail — what happened, when, and what resolution you expect..."></textarea>
                            </div>
                        </div>

                        <div style="display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i>
                                Submit Dispute
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('raisePanel')">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Disputes List -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-scale-balanced"
                            style="color:#16a34a;margin-right:6px;"></i>
                        My Disputes
                        <span style="font-size:11px;font-weight:400;
                            color:#6b7280;margin-left:4px;">
                            (<?php echo count($disputes); ?>)
                        </span>
                    </h3>
                </div>

                <?php if (empty($disputes)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-scale-balanced"></i>
                        <p>No disputes raised yet.</p>
                        <?php if (!empty($eligible_bookings)): ?>
                            <button class="btn btn-primary btn-sm"
                                onclick="togglePanel('raisePanel')"
                                style="margin-top:8px;">
                                <i class="fas fa-plus"></i>
                                Raise a Dispute
                            </button>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column;">
                        <?php foreach ($disputes as $d):
                            $status_config = [
                                'open'         => ['#fee2e2','#dc2626',
                                    'fa-circle-exclamation','Open'],
                                'under_review' => ['#fef3c7','#d97706',
                                    'fa-magnifying-glass','Under Review'],
                                'resolved'     => ['#dcfce7','#16a34a',
                                    'fa-circle-check','Resolved'],
                                'closed'       => ['#f3f4f6','#6b7280',
                                    'fa-lock','Closed'],
                            ];
                            $sc = $status_config[$d['status']]
                                ?? ['#f3f4f6','#6b7280','fa-circle','Unknown'];
                        ?>
                            <div style="padding:16px;
                                border-bottom:1px solid #f3f4f6;">
                                <div style="display:flex;align-items:flex-start;
                                    justify-content:space-between;
                                    flex-wrap:wrap;gap:12px;">

                                    <div style="flex:1;min-width:0;">
                                        <div style="display:flex;
                                            align-items:center;gap:8px;
                                            margin-bottom:6px;flex-wrap:wrap;">
                                            <span style="font-size:12px;
                                                font-weight:700;color:#16a34a;">
                                                DSP-<?php echo str_pad($d['id'], 4, '0', STR_PAD_LEFT); ?>
                                            </span>
                                            <span style="font-size:11px;
                                                color:#6b7280;">
                                                <i class="fas fa-calendar"
                                                    style="margin-right:3px;"></i>
                                                <?php echo format_date($d['created_at']); ?>
                                            </span>
                                            <span style="font-size:11px;
                                                color:#6b7280;">
                                                Booking:
                                                <strong>
                                                    <?php echo htmlspecialchars($d['booking_ref'], ENT_QUOTES, 'UTF-8'); ?>
                                                </strong>
                                            </span>
                                            <span style="font-size:11px;
                                                color:#6b7280;">
                                                Farmer:
                                                <strong>
                                                    <?php echo htmlspecialchars($d['farmer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </strong>
                                            </span>
                                        </div>

                                        <div style="font-size:14px;
                                            font-weight:600;color:#111827;
                                            margin-bottom:4px;">
                                            <?php echo htmlspecialchars($d['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>

                                        <div style="font-size:12px;color:#6b7280;
                                            line-height:1.6;margin-bottom:8px;">
                                            <?php echo htmlspecialchars(
                                                substr($d['description'], 0, 160),
                                                ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (strlen($d['description']) > 160): ?>...<?php endif; ?>
                                        </div>

                                        <?php if ($d['admin_notes'] &&
                                            in_array($d['status'],
                                            ['resolved','closed'])): ?>
                                            <div style="background:#f0fdf4;
                                                border:1px solid #bbf7d0;
                                                border-radius:8px;
                                                padding:10px 14px;margin-top:8px;">
                                                <div style="font-size:11px;
                                                    font-weight:600;color:#16a34a;
                                                    margin-bottom:4px;">
                                                    <i class="fas fa-circle-check"
                                                        style="margin-right:4px;"></i>
                                                    Admin Resolution
                                                </div>
                                                <div style="font-size:12px;
                                                    color:#374151;line-height:1.6;">
                                                    <?php echo htmlspecialchars($d['admin_notes'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div style="flex-shrink:0;">
                                        <span style="display:inline-flex;
                                            align-items:center;gap:5px;
                                            background:<?php echo $sc[0]; ?>;
                                            color:<?php echo $sc[1]; ?>;
                                            padding:5px 12px;border-radius:999px;
                                            font-size:11px;font-weight:700;">
                                            <i class="fas <?php echo $sc[2]; ?>"
                                                style="font-size:10px;"></i>
                                            <?php echo $sc[3]; ?>
                                        </span>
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

<script>
function togglePanel(id) {
    var panel = document.getElementById(id);
    panel.classList.toggle('open');
    if (panel.classList.contains('open')) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>