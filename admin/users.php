<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ── 1. Handle POST actions first ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/users.php');
    }

    $user_id = (int)($_POST['user_id'] ?? 0);
    $action  = sanitize_input($_POST['action'] ?? '');

    if ($user_id === $admin['id']) {
        set_flash_message('error', 'You cannot modify your own account.');
        redirect(SITE_URL . '/admin/users.php');
    }

    if ($action === 'suspend') {
        $pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")
            ->execute([$user_id]);
        $stmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id = ?');
        $stmt->execute([$user_id]);
        $target = $stmt->fetch();
        if ($target) {
            email_account_suspended($target['email'], $target['full_name']);
        }
        log_admin_action($admin['id'], 'Suspended user', 'user', $user_id);
        set_flash_message('success', 'User account suspended.');
    }

    if ($action === 'activate') {
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")
            ->execute([$user_id]);
        log_admin_action($admin['id'], 'Activated user', 'user', $user_id);
        set_flash_message('success', 'User account activated.');
    }

    redirect(SITE_URL . '/admin/users.php');
}

// ── 2. Read filters from GET ──────────────────────────────────
$role_filter   = sanitize_input($_GET['role']   ?? '');
$status_filter = sanitize_input($_GET['status'] ?? '');
$search        = sanitize_input($_GET['search'] ?? '');
$page_num = max(1, (int)($_GET['page'] ?? 1));

// ── 3. Build WHERE clause ─────────────────────────────────────
$where  = [];
$params = [];

if (!empty($role_filter)) {
    $where[]  = 'role = ?';
    $params[] = $role_filter;
}
if (!empty($status_filter)) {
    $where[]  = 'status = ?';
    $params[] = $status_filter;
}
if (!empty($search)) {
    $where[]  = '(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ── 4. Count total matching records ──────────────────────────
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM users $where_sql");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);

// Clamp current page to valid range
$page_num = min($page_num, max(1, $total_pages));
$offset   = get_pagination_offset($page_num);

// ── 5. Fetch paginated results ────────────────────────────────
$stmt = $pdo->prepare("
    SELECT id, full_name, email, phone, role, status, email_verified, created_at
    FROM users
    $where_sql
    ORDER BY created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$users = $stmt->fetchAll();

// ── 6. Build pagination URL preserving all filters ────────────
$pagination_url = SITE_URL . '/admin/users.php?' . http_build_query(
    array_filter([
        'search' => $search,
        'role'   => $role_filter,
        'status' => $status_filter,
    ])
);

// ── 7. Role counts for summary badges ────────────────────────
$role_counts = [];
$rc_stmt = $pdo->query("
    SELECT role, COUNT(*) as cnt FROM users
    WHERE status != 'inactive'
    GROUP BY role
");
foreach ($rc_stmt->fetchAll() as $rc) {
    $role_counts[$rc['role']] = $rc['cnt'];
}

$page_title = 'Users';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">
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
            <div style="display:flex;align-items:center;justify-content:space-between;
                flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#111827;margin-bottom:4px;">
                        User Management
                    </h1>
                    <p style="font-size:14px;color:#6b7280;">
                        View and manage all platform users.
                    </p>
                </div>
                <div style="font-size:13px;color:#6b7280;background:#fff;
                    border:1px solid #e5e7eb;border-radius:8px;
                    padding:8px 16px;">
                    <strong style="color:#111827;"><?php echo number_format($total_records); ?></strong>
                    total users
                </div>
            </div>

            <!-- Role summary quick-filter badges -->
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;">
                <?php
                $role_colors = [
                    'farmer' => ['bg'=>'#dcfce7','color'=>'#15803d'],
                    'owner'  => ['bg'=>'#dbeafe','color'=>'#1d4ed8'],
                    'agent'  => ['bg'=>'#ffedd5','color'=>'#c2410c'],
                    'expert' => ['bg'=>'#ede9fe','color'=>'#6d28d9'],
                    'admin'  => ['bg'=>'#f3f4f6','color'=>'#374151'],
                ];
                foreach ($role_colors as $role => $colors):
                    $cnt = $role_counts[$role] ?? 0;
                    $active = ($role_filter === $role);
                ?>
                    <a href="<?php echo SITE_URL; ?>/admin/users.php?role=<?php echo $role; ?>"
                        style="display:inline-flex;align-items:center;gap:6px;
                        padding:6px 14px;border-radius:999px;font-size:13px;
                        font-weight:600;text-decoration:none;
                        background:<?php echo $active ? $colors['color'] : $colors['bg']; ?>;
                        color:<?php echo $active ? '#fff' : $colors['color']; ?>;
                        border:2px solid <?php echo $active ? $colors['color'] : 'transparent'; ?>;
                        transition:all 0.15s ease;">
                        <?php echo ucfirst($role); ?>
                        <span style="background:<?php echo $active ? 'rgba(255,255,255,0.3)' : 'rgba(0,0,0,0.1)'; ?>;
                            padding:1px 7px;border-radius:999px;font-size:11px;">
                            <?php echo $cnt; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
                <?php if ($role_filter): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/users.php"
                        style="display:inline-flex;align-items:center;gap:5px;
                        padding:6px 14px;border-radius:999px;font-size:13px;
                        font-weight:500;text-decoration:none;
                        background:#f3f4f6;color:#6b7280;
                        border:2px solid transparent;">
                        <i class="fas fa-times" style="font-size:11px;"></i>
                        Clear filter
                    </a>
                <?php endif; ?>
            </div>

            <!-- Search + Status Filter -->
            <div class="dash-card" style="margin-bottom:20px;">
                <div class="dash-card-body" style="padding:16px 20px;">
                    <form method="GET" action=""
                        style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                        <?php if ($role_filter): ?>
                            <input type="hidden" name="role"
                                value="<?php echo htmlspecialchars($role_filter, ENT_QUOTES,'UTF-8'); ?>">
                        <?php endif; ?>
                        <div style="position:relative;flex:1;min-width:240px;">
                            <i class="fas fa-search" style="position:absolute;left:12px;
                                top:50%;transform:translateY(-50%);color:#9ca3af;
                                font-size:14px;"></i>
                            <input type="text" name="search" class="form-control"
                                style="padding-left:38px;"
                                placeholder="Search by name, email or phone..."
                                value="<?php echo htmlspecialchars($search, ENT_QUOTES,'UTF-8'); ?>">
                        </div>
                        <select name="status" class="form-control" style="width:170px;"
                            onchange="this.form.submit()">
                            <option value="">All Statuses</option>
                            <option value="active"
                                <?php echo $status_filter==='active'    ?'selected':''; ?>>
                                Active
                            </option>
                            <option value="suspended"
                                <?php echo $status_filter==='suspended' ?'selected':''; ?>>
                                Suspended
                            </option>
                            <option value="inactive"
                                <?php echo $status_filter==='inactive'  ?'selected':''; ?>>
                                Inactive
                            </option>
                        </select>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search" style="margin-right:6px;"></i>
                            Search
                        </button>
                        <?php if ($search || $status_filter || $role_filter): ?>
                            <a href="<?php echo SITE_URL; ?>/admin/users.php"
                                class="btn btn-outline">
                                <i class="fas fa-times" style="margin-right:6px;"></i>
                                Clear All
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- Users Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3 style="font-size:15px;font-weight:600;color:#111827;">
                        <?php if ($role_filter): ?>
                            <?php echo ucfirst($role_filter); ?>s
                        <?php else: ?>
                            All Users
                        <?php endif; ?>
                        <span style="font-size:13px;font-weight:400;
                            color:#6b7280;margin-left:6px;">
                            (<?php echo number_format($total_records); ?>
                            <?php echo $total_records === 1 ? 'user' : 'users'; ?>)
                        </span>
                    </h3>
                    <?php if ($search): ?>
                        <span style="font-size:13px;color:#6b7280;
                            background:#f3f4f6;padding:4px 10px;border-radius:6px;">
                            Results for "<strong><?php echo htmlspecialchars($search, ENT_QUOTES,'UTF-8'); ?></strong>"
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (empty($users)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-users"></i>
                        <p>No users found matching your filters.</p>
                        <a href="<?php echo SITE_URL; ?>/admin/users.php"
                            class="btn btn-outline btn-sm" style="margin-top:12px;">
                            Clear Filters
                        </a>
                    </div>
                <?php else: ?>

                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Role</th>
                                    <th style="text-align:center;">Verified</th>
                                    <th>Status</th>
                                    <th>Joined</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $row_start = $offset + 1;
                                foreach ($users as $i => $u):
                                    $row_num = $row_start + $i;
                                ?>
                                    <tr>
                                        <!-- Row number -->
                                        <td style="font-size:12px;color:#9ca3af;
                                            font-weight:500;width:40px;">
                                            <?php echo $row_num; ?>
                                        </td>

                                        <!-- Name + avatar -->
                                        <td>
                                            <div style="display:flex;align-items:center;
                                                gap:10px;">
                                                <div style="width:34px;height:34px;
                                                    background:#16a34a;border-radius:50%;
                                                    display:flex;align-items:center;
                                                    justify-content:center;font-size:13px;
                                                    font-weight:700;color:#fff;flex-shrink:0;">
                                                    <?php echo strtoupper(substr($u['full_name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <div style="font-weight:600;font-size:14px;
                                                        color:#111827;">
                                                        <?php echo htmlspecialchars($u['full_name'], ENT_QUOTES,'UTF-8'); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Email -->
                                        <td style="font-size:13px;color:#6b7280;">
                                            <?php echo htmlspecialchars($u['email'], ENT_QUOTES,'UTF-8'); ?>
                                        </td>

                                        <!-- Phone -->
                                        <td style="font-size:13px;color:#374151;">
                                            <?php echo htmlspecialchars($u['phone'] ?? '-', ENT_QUOTES,'UTF-8'); ?>
                                        </td>

                                        <!-- Role badge -->
                                        <td>
                                            <?php
                                            $rb = $role_colors[$u['role']]
                                                ?? ['bg'=>'#f3f4f6','color'=>'#374151'];
                                            ?>
                                            <span style="display:inline-block;
                                                background:<?php echo $rb['bg']; ?>;
                                                color:<?php echo $rb['color']; ?>;
                                                padding:3px 10px;border-radius:999px;
                                                font-size:11px;font-weight:700;">
                                                <?php echo ucfirst($u['role']); ?>
                                            </span>
                                        </td>

                                        <!-- Verified -->
                                        <td style="text-align:center;">
                                            <?php if ($u['email_verified']): ?>
                                                <i class="fas fa-circle-check"
                                                    style="color:#16a34a;font-size:16px;"
                                                    title="Verified"></i>
                                            <?php else: ?>
                                                <i class="fas fa-circle-xmark"
                                                    style="color:#dc2626;font-size:16px;"
                                                    title="Not verified"></i>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Status -->
                                        <td>
                                            <?php
                                            $sc = match($u['status']) {
                                                'active'    => 'status-completed',
                                                'suspended' => 'status-cancelled',
                                                default     => 'status-pending'
                                            };
                                            ?>
                                            <span class="status-badge <?php echo $sc; ?>">
                                                <?php echo ucfirst($u['status']); ?>
                                            </span>
                                        </td>

                                        <!-- Joined -->
                                        <td style="font-size:12px;color:#6b7280;
                                            white-space:nowrap;">
                                            <?php echo format_date($u['created_at']); ?>
                                        </td>

                                        <!-- Actions -->
                                        <td>
                                            <div style="display:flex;gap:6px;
                                                align-items:center;">
                                                <a href="<?php echo SITE_URL; ?>/admin/user_detail.php?id=<?php echo $u['id']; ?>"
                                                    class="btn btn-sm btn-outline">
                                                    <i class="fas fa-eye"
                                                        style="margin-right:4px;"></i>
                                                    View
                                                </a>
                                                <?php if ($u['id'] !== $admin['id']): ?>
                                                    <form method="POST"
                                                        style="display:inline;">
                                                        <?php echo csrf_input_field(); ?>
                                                        <input type="hidden"
                                                            name="user_id"
                                                            value="<?php echo $u['id']; ?>">
                                                        <?php if ($u['status'] === 'active'): ?>
                                                            <input type="hidden"
                                                                name="action"
                                                                value="suspend">
                                                            <button type="submit"
                                                                class="btn btn-sm btn-danger"
                                                                onclick="return confirm('Suspend <?php echo htmlspecialchars($u['full_name'], ENT_QUOTES,'UTF-8'); ?>?')">
                                                                <i class="fas fa-ban"
                                                                    style="margin-right:4px;"></i>
                                                                Suspend
                                                            </button>
                                                        <?php else: ?>
                                                            <input type="hidden"
                                                                name="action"
                                                                value="activate">
                                                            <button type="submit"
                                                                class="btn btn-sm btn-primary"
                                                                onclick="return confirm('Activate <?php echo htmlspecialchars($u['full_name'], ENT_QUOTES,'UTF-8'); ?>?')">
                                                                <i class="fas fa-circle-check"
                                                                    style="margin-right:4px;"></i>
                                                                Activate
                                                            </button>
                                                        <?php endif; ?>
                                                    </form>
                                                <?php else: ?>
                                                    <span style="font-size:12px;
                                                        color:#9ca3af;padding:4px 8px;">
                                                        (You)
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination bar — always below the table -->
                    <?php echo render_pagination($page_num, $total_pages, $pagination_url, $total_records); ?>

                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<?php include 'includes/dashboard_footer.php'; ?>