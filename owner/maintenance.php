<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user = get_logged_in_user();
$pdo  = get_db_connection();

$equipment_id = (int)($_GET['equipment_id'] ?? 0);

// Verify equipment belongs to owner
$equip = null;
if ($equipment_id) {
    $stmt = $pdo->prepare("
        SELECT * FROM equipment WHERE id = ? AND owner_id = ?
    ");
    $stmt->execute([$equipment_id, $user['id']]);
    $equip = $stmt->fetch();
}

// Fetch all owner equipment for selector
$stmt = $pdo->prepare("
    SELECT id, name, type, status FROM equipment
    WHERE owner_id = ? AND status != 'inactive'
    ORDER BY name ASC
");
$stmt->execute([$user['id']]);
$all_equipment = $stmt->fetchAll();

// Fetch logs
$logs = [];
if ($equip) {
    $stmt = $pdo->prepare("
        SELECT m.*, u.full_name AS logged_by_name
        FROM equipment_maintenance_logs m
        JOIN users u ON u.id = m.logged_by
        WHERE m.equipment_id = ?
        ORDER BY m.maintenance_date DESC
    ");
    $stmt->execute([$equipment_id]);
    $logs = $stmt->fetchAll();
}

// Check overdue
$overdue_equipment = [];
$stmt = $pdo->prepare("
    SELECT e.id, e.name,
           MAX(m.next_due_date) AS next_due
    FROM equipment e
    JOIN equipment_maintenance_logs m ON m.equipment_id = e.id
    WHERE e.owner_id = ?
      AND m.next_due_date IS NOT NULL
      AND m.next_due_date < CURDATE()
    GROUP BY e.id, e.name
");
$stmt->execute([$user['id']]);
$overdue_equipment = $stmt->fetchAll();

$page_title = 'Maintenance Logs';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance | <?php echo PLATFORM_NAME; ?></title>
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
                        <h1>Maintenance Logs</h1>
                        <p>Track service history for all your equipment</p>
                    </div>
                    <a href="<?php echo SITE_URL; ?>/owner/equipment.php"
                        class="btn btn-outline">
                        <i class="fas fa-arrow-left"></i> Back to Equipment
                    </a>
                </div>
            </div>

            <!-- Overdue alert -->
            <?php if (!empty($overdue_equipment)): ?>
                <div class="alert alert-warning" style="margin-bottom:16px;">
                    <i class="fas fa-triangle-exclamation"></i>
                    <strong>
                        <?php echo count($overdue_equipment); ?>
                        equipment item<?php echo count($overdue_equipment) > 1 ? 's are' : ' is'; ?>
                        overdue for maintenance:
                    </strong>
                    <?php foreach ($overdue_equipment as $oe): ?>
                        <span style="margin-left:8px;font-weight:600;">
                            <?php echo htmlspecialchars($oe['name'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        (due <?php echo format_date($oe['next_due']); ?>)
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Equipment selector -->
            <div class="dash-card" style="margin-bottom:16px;">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-tractor"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Select Equipment
                    </h3>
                </div>
                <div class="dash-card-body">
                    <div style="display:flex;flex-wrap:wrap;gap:8px;">
                        <?php foreach ($all_equipment as $eq):
                            $is_selected = $eq['id'] === $equipment_id;
                            $has_logs_stmt = $pdo->prepare("
                                SELECT COUNT(*),
                                       MAX(next_due_date) AS next_due
                                FROM equipment_maintenance_logs
                                WHERE equipment_id = ?
                            ");
                            $has_logs_stmt->execute([$eq['id']]);
                            $eq_logs = $has_logs_stmt->fetch();
                            $log_count = (int)$eq_logs[0];
                            $next_due  = $eq_logs['next_due'];
                            $is_overdue = $next_due &&
                                strtotime($next_due) < strtotime('today');
                        ?>
                            <a href="?equipment_id=<?php echo $eq['id']; ?>"
                                style="display:inline-flex;align-items:center;
                                gap:8px;padding:8px 14px;border-radius:8px;
                                border:1px solid <?php echo $is_selected ? '#16a34a' : ($is_overdue ? '#fde68a' : '#e5e7eb'); ?>;
                                background:<?php echo $is_selected ? '#f0fdf4' : ($is_overdue ? '#fef3c7' : '#fff'); ?>;
                                text-decoration:none;font-size:12px;
                                font-weight:<?php echo $is_selected ? '600' : '500'; ?>;
                                color:<?php echo $is_selected ? '#16a34a' : ($is_overdue ? '#92400e' : '#374151'); ?>;">
                                <i class="fas fa-tractor"
                                    style="font-size:11px;"></i>
                                <?php echo htmlspecialchars($eq['name'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($log_count > 0): ?>
                                    <span style="background:<?php echo $is_selected ? '#16a34a' : '#e5e7eb'; ?>;
                                        color:<?php echo $is_selected ? '#fff' : '#374151'; ?>;
                                        padding:1px 6px;border-radius:999px;
                                        font-size:10px;">
                                        <?php echo $log_count; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($is_overdue): ?>
                                    <i class="fas fa-triangle-exclamation"
                                        style="color:#d97706;font-size:10px;"></i>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php if ($equip): ?>

                <!-- Equipment info bar -->
                <div style="background:#fff;border:1px solid #e5e7eb;
                    border-radius:9px;padding:12px 16px;
                    display:flex;align-items:center;justify-content:space-between;
                    flex-wrap:wrap;gap:12px;margin-bottom:14px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <div style="width:36px;height:36px;background:#dcfce7;
                            border-radius:8px;display:flex;align-items:center;
                            justify-content:center;">
                            <i class="fas fa-tractor"
                                style="color:#16a34a;font-size:14px;"></i>
                        </div>
                        <div>
                            <div style="font-size:14px;font-weight:700;
                                color:#111827;">
                                <?php echo htmlspecialchars($equip['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div style="font-size:11px;color:#6b7280;">
                                <?php echo htmlspecialchars($equip['type'], ENT_QUOTES, 'UTF-8'); ?>
                                &bull;
                                <?php echo htmlspecialchars($equip['district'], ENT_QUOTES, 'UTF-8'); ?>
                                &bull;
                                <span class="status-badge status-<?php echo $equip['status']; ?>"
                                    style="font-size:10px;">
                                    <?php echo ucfirst($equip['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <a href="<?php echo SITE_URL; ?>/owner/equipment.php"
                        class="btn btn-primary btn-sm"
                        onclick="event.preventDefault();
                        window.location='<?php echo SITE_URL; ?>/owner/equipment.php';
                        setTimeout(function(){
                            openMaintPanel(<?php echo $equip['id']; ?>,
                            '<?php echo htmlspecialchars($equip['name'], ENT_QUOTES, 'UTF-8'); ?>');
                        }, 300);">
                        <i class="fas fa-plus"></i> Add Log
                    </a>
                </div>

                <!-- Logs table -->
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3>
                            <i class="fas fa-clock-rotate-left"
                                style="color:#16a34a;margin-right:6px;"></i>
                            Maintenance History
                            <span style="font-size:11px;font-weight:400;
                                color:#6b7280;margin-left:4px;">
                                (<?php echo count($logs); ?> records)
                            </span>
                        </h3>
                    </div>

                    <?php if (empty($logs)): ?>
                        <div class="dash-empty">
                            <i class="fas fa-wrench"></i>
                            <p>No maintenance logs yet for this equipment.</p>
                            <a href="<?php echo SITE_URL; ?>/owner/equipment.php"
                                class="btn btn-primary btn-sm"
                                style="margin-top:8px;">
                                <i class="fas fa-plus"></i> Add First Log
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="dash-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                        <th>Cost</th>
                                        <th>Next Due</th>
                                        <th>Logged By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($logs as $log):
                                        $type_config = [
                                            'routine'    => ['#dcfce7','#16a34a','Routine'],
                                            'repair'     => ['#fee2e2','#dc2626','Repair'],
                                            'inspection' => ['#dbeafe','#2563eb','Inspection'],
                                            'upgrade'    => ['#ede9fe','#7c3aed','Upgrade'],
                                        ];
                                        $tc = $type_config[$log['maintenance_type']]
                                            ?? ['#f3f4f6','#374151',
                                                ucfirst($log['maintenance_type'])];

                                        $is_overdue = $log['next_due_date'] &&
                                            strtotime($log['next_due_date']) < strtotime('today');
                                    ?>
                                        <tr>
                                            <td style="font-size:12px;
                                                white-space:nowrap;">
                                                <?php echo format_date($log['maintenance_date']); ?>
                                            </td>
                                            <td>
                                                <span style="background:<?php echo $tc[0]; ?>;
                                                    color:<?php echo $tc[1]; ?>;
                                                    padding:2px 8px;border-radius:999px;
                                                    font-size:10px;font-weight:700;">
                                                    <?php echo $tc[2]; ?>
                                                </span>
                                            </td>
                                            <td style="font-size:12px;color:#374151;
                                                max-width:280px;">
                                                <?php echo htmlspecialchars($log['description'], ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                            <td style="font-size:12px;
                                                font-weight:600;color:#374151;
                                                white-space:nowrap;">
                                                <?php echo $log['cost']
                                                    ? format_currency($log['cost'])
                                                    : '—'; ?>
                                            </td>
                                            <td style="white-space:nowrap;">
                                                <?php if ($log['next_due_date']): ?>
                                                    <span style="font-size:12px;
                                                        font-weight:600;
                                                        color:<?php echo $is_overdue ? '#dc2626' : '#374151'; ?>;">
                                                        <?php if ($is_overdue): ?>
                                                            <i class="fas fa-triangle-exclamation"
                                                                style="margin-right:3px;font-size:10px;"></i>
                                                        <?php endif; ?>
                                                        <?php echo format_date($log['next_due_date']); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span style="color:#9ca3af;font-size:12px;">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="font-size:12px;color:#6b7280;">
                                                <?php echo htmlspecialchars($log['logged_by_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <div class="dash-card">
                    <div class="dash-empty">
                        <i class="fas fa-tractor"></i>
                        <p>Select an equipment above to view its maintenance history.</p>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php include 'includes/dashboard_footer.php'; ?>