<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/equipment.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');

    // ------------------------------------------------------------
    // ADD
    // ------------------------------------------------------------
    if ($action === 'add') {
        $name         = sanitize_input($_POST['name']         ?? '');
        $type         = sanitize_input($_POST['type']         ?? '');
        $description  = sanitize_input($_POST['description']  ?? '');
        $pricing_unit = sanitize_input($_POST['pricing_unit'] ?? 'hour');
        $price        = (float)($_POST['price']               ?? 0);
        $district     = sanitize_input($_POST['district']     ?? '');
        $sector       = sanitize_input($_POST['sector']       ?? '');
        $owner_type   = sanitize_input($_POST['owner_type']   ?? 'admin');

        if (empty($name) || empty($type) || empty($district) || $price <= 0) {
            $error = 'Name, type, district, and price are required.';
        } else {
            $owner_id = $admin['id'];
            if ($owner_type === 'external') {
                $ext = (int)($_POST['external_owner_id'] ?? 0);
                if ($ext) $owner_id = $ext;
            }

            $photo_path = null;
            if (!empty($_FILES['photo']['tmp_name'])) {
                $photo_path = handle_file_upload($_FILES['photo'], 'equipment', ALLOWED_IMAGE_TYPES);
                if (!$photo_path) {
                    $error = 'Photo upload failed. Only JPG, PNG or WebP under 5MB allowed.';
                }
            }

            if (empty($error)) {
                $pph = null;
                $ppha = null;
                if ($pricing_unit === 'hectare') {
                    $ppha = $price;
                } else {
                    $pph = $price;
                }

                $pdo->prepare("
                    INSERT INTO equipment
                        (owner_id, name, type, description, price_per_hour,
                         price_per_hectare, pricing_unit, district, sector, status, photo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available', ?)
                ")->execute([$owner_id, $name, $type, $description ?: null,
                    $pph, $ppha, $pricing_unit, $district, $sector ?: null, $photo_path]);

                log_admin_action($admin['id'], 'Added equipment', 'equipment', null, $name);
                set_flash_message('success', '"' . $name . '" has been added to the equipment list.');
                redirect(SITE_URL . '/admin/equipment.php');
            }
        }
    }

    // ------------------------------------------------------------
    // EDIT
    // ------------------------------------------------------------
    if ($action === 'edit') {
        $equip_id     = (int)($_POST['equip_id']      ?? 0);
        $name         = sanitize_input($_POST['name']         ?? '');
        $type         = sanitize_input($_POST['type']         ?? '');
        $description  = sanitize_input($_POST['description']  ?? '');
        $pricing_unit = sanitize_input($_POST['pricing_unit'] ?? 'hour');
        $price        = (float)($_POST['price']               ?? 0);
        $district     = sanitize_input($_POST['district']     ?? '');
        $sector       = sanitize_input($_POST['sector']       ?? '');
        $status       = sanitize_input($_POST['status']       ?? 'available');

        if (empty($name) || empty($type) || empty($district) || $price <= 0) {
            $error = 'Name, type, district, and price are required.';
        } else {
            $pph  = null;
            $ppha = null;
            if ($pricing_unit === 'hectare') {
                $ppha = $price;
            } else {
                $pph = $price;
            }

            $stmt = $pdo->prepare('SELECT photo FROM equipment WHERE id = ?');
            $stmt->execute([$equip_id]);
            $existing   = $stmt->fetch();
            $photo_path = $existing['photo'];

            if (!empty($_FILES['photo']['tmp_name'])) {
                $new_photo = handle_file_upload($_FILES['photo'], 'equipment', ALLOWED_IMAGE_TYPES);
                if ($new_photo) $photo_path = $new_photo;
            }

            $pdo->prepare("
                UPDATE equipment
                SET name = ?, type = ?, description = ?, price_per_hour = ?,
                    price_per_hectare = ?, pricing_unit = ?, district = ?,
                    sector = ?, status = ?, photo = ?
                WHERE id = ?
            ")->execute([$name, $type, $description ?: null, $pph, $ppha,
                $pricing_unit, $district, $sector ?: null, $status, $photo_path, $equip_id]);

            log_admin_action($admin['id'], 'Edited equipment', 'equipment', $equip_id, $name);
            set_flash_message('success', '"' . $name . '" has been updated.');
            redirect(SITE_URL . '/admin/equipment.php');
        }
    }

    // ------------------------------------------------------------
    // STATUS CHANGE
    // ------------------------------------------------------------
    if ($action === 'set_status') {
        $equip_id   = (int)($_POST['equip_id']   ?? 0);
        $new_status = sanitize_input($_POST['new_status'] ?? '');
        $valid      = ['available', 'maintenance', 'inactive'];
        if (in_array($new_status, $valid)) {
            $pdo->prepare("UPDATE equipment SET status = ? WHERE id = ?")
                ->execute([$new_status, $equip_id]);
            log_admin_action($admin['id'], 'Changed equipment status to ' . $new_status, 'equipment', $equip_id);
            set_flash_message('success', 'Equipment status updated to ' . ucfirst($new_status) . '.');
        }
        redirect(SITE_URL . '/admin/equipment.php');
    }
}

// ------------------------------------------------------------
// Fetch filters
// ------------------------------------------------------------
$status_filter = sanitize_input($_GET['status']     ?? '');
$owner_filter  = sanitize_input($_GET['owner_type'] ?? '');
$search        = sanitize_input($_GET['search']     ?? '');
$edit_id       = (int)($_GET['edit']                ?? 0);
// ── ADDED: page number ────────────────────────────────────────
$page_num      = max(1, (int)($_GET['page']         ?? 1));

$where  = [];
$params = [];

if (!empty($status_filter)) {
    $where[]  = 'e.status = ?';
    $params[] = $status_filter;
}
if ($owner_filter === 'admin') {
    $where[] = 'u.role = "admin"';
}
if ($owner_filter === 'external') {
    $where[] = 'u.role = "owner"';
}
if (!empty($search)) {
    $where[]  = '(e.name LIKE ? OR e.type LIKE ? OR e.district LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ── ADDED: count total records ────────────────────────────────
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM equipment e
    JOIN users u ON u.id = e.owner_id
    $where_sql
");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

// ── MODIFIED: added LIMIT / OFFSET ───────────────────────────
$stmt = $pdo->prepare("
    SELECT e.id, e.name, e.type, e.district, e.sector,
           e.pricing_unit, e.price_per_hour, e.price_per_hectare,
           e.status, e.photo, e.description, e.created_at,
           u.full_name AS owner_name,
           u.role      AS owner_role
    FROM equipment e
    JOIN users u ON u.id = e.owner_id
    $where_sql
    ORDER BY e.created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute($params);
$equipment_list = $stmt->fetchAll();

// ── ADDED: pagination URL preserving all active filters ───────
$pagination_url = SITE_URL . '/admin/equipment.php?' . http_build_query(
    array_filter([
        'search'     => $search,
        'status'     => $status_filter,
        'owner_type' => $owner_filter,
    ])
);

// Item being edited
$edit_item = null;
if ($edit_id) {
    $stmt = $pdo->prepare('SELECT * FROM equipment WHERE id = ?');
    $stmt->execute([$edit_id]);
    $edit_item = $stmt->fetch();
}

// External owners dropdown
$stmt = $pdo->query("
    SELECT u.id, u.full_name, u.email, op.business_name
    FROM users u
    LEFT JOIN owner_profiles op ON op.user_id = u.id
    WHERE u.role = 'owner' AND u.status = 'active'
    ORDER BY u.full_name
");
$external_owners = $stmt->fetchAll();

// Stats
$stmt = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'available'");
$total_available = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'booked'");
$total_booked = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'maintenance'");
$total_maintenance = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM equipment JOIN users ON users.id = equipment.owner_id WHERE users.role = 'admin'");
$total_own = (int)$stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM equipment JOIN users ON users.id = equipment.owner_id WHERE users.role = 'owner'");
$total_external = (int)$stmt->fetchColumn();

$equipment_types = [
    'Power Tiller', 'Tractor', 'Harvester', 'Combine Harvester',
    'Maize Sheller', 'Irrigation Pump', 'Feed Chopper', 'Planter',
    'Sprayer', 'Water Pump', 'Farm Trailer', 'Rice Harvester',
    'Thresher', 'Transplanter', 'Other'
];

$districts = [
    'Kigali', 'Bugesera', 'Burera', 'Gakenke', 'Gasabo',
    'Gatsibo', 'Gicumbi', 'Gisagara', 'Huye', 'Kamonyi',
    'Karongi', 'Kayonza', 'Kicukiro', 'Kirehe', 'Muhanga',
    'Musanze', 'Ngoma', 'Ngororero', 'Nyabihu', 'Nyagatare',
    'Nyagenge', 'Nyamasheke', 'Nyanza', 'Nyarugenge', 'Nyaruguru',
    'Rubavu', 'Ruhango', 'Rulindo', 'Rusizi', 'Rutsiro', 'Rwamagana'
];

$page_title = 'Equipment Management';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipment Management | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
    <style>
        .form-panel {
            display: none;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            margin-bottom: 28px;
            overflow: hidden;
            animation: slideDown 0.25s ease;
        }
        .form-panel.open { display: block; }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .owner-type-btn {
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            padding: 14px 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.15s ease;
            background: #fff;
        }
        .owner-type-btn:hover { border-color: var(--green-600); }
        .owner-type-btn.active {
            border-color: var(--green-600);
            background: #f0fdf4;
        }
        .owner-type-btn.active i { color: var(--green-600) !important; }
        .equip-thumb {
            width: 52px;
            height: 40px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }
        .equip-thumb-placeholder {
            width: 52px;
            height: 40px;
            background: #f3f4f6;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #9ca3af;
            font-size: 16px;
        }
        .badge-own {
            display: inline-flex; align-items: center; gap: 4px;
            font-size: 11px; font-weight: 600;
            color: #15803d; background: #dcfce7;
            padding: 2px 8px; border-radius: 99px;
        }
        .badge-external {
            display: inline-flex; align-items: center; gap: 4px;
            font-size: 11px; font-weight: 600;
            color: #2563eb; background: #dbeafe;
            padding: 2px 8px; border-radius: 99px;
        }
        .action-btns { display: flex; gap: 6px; flex-wrap: wrap; }
    </style>
</head>
<body>

<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php include 'includes/topbar.php'; ?>
        <div class="dashboard-content">

            <?php echo display_flash_message(); ?>
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#111827;margin-bottom:4px;">
                        Equipment Management
                    </h1>
                    <p style="font-size:14px;color:#6b7280;">
                        Manage platform fleet and external partner equipment.
                    </p>
                </div>
                <button onclick="toggleAddForm()" id="addBtn" class="btn btn-primary btn-lg">
                    <i class="fas fa-plus" id="addBtnIcon"></i>
                    <span id="addBtnText">Add New Equipment</span>
                </button>
            </div>

            <!-- Stats -->
            <div class="stats-grid" style="margin-bottom:24px;">
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_own; ?></div>
                        <div class="stat-card-label">Platform Fleet</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-handshake"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_external; ?></div>
                        <div class="stat-card-label">External Partners</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_available; ?></div>
                        <div class="stat-card-label">Available Now</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_booked; ?></div>
                        <div class="stat-card-label">Currently Booked</div>
                    </div>
                </div>
            </div>

            <!-- ================================================
                 ADD FORM PANEL (hidden by default)
            ================================================ -->
            <div class="form-panel <?php echo ($error && empty($edit_id)) ? 'open' : ''; ?>" id="addFormPanel">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 24px;border-bottom:1px solid #f3f4f6;background:#f9fafb;">
                    <h3 style="font-size:15px;font-weight:600;color:#111827;">
                        <i class="fas fa-plus-circle" style="color:var(--green-600);margin-right:8px;"></i>
                        Add New Equipment
                    </h3>
                    <button onclick="toggleAddForm()" style="background:none;border:none;font-size:18px;color:#6b7280;cursor:pointer;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div style="padding:24px;">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="add">

                        <!-- Owner Type Selector -->
                        <div class="form-group">
                            <label class="form-label">Equipment Belongs To <span>*</span></label>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;max-width:480px;">
                                <div class="owner-type-btn active" id="btnAdmin"
                                    onclick="selectOwner('admin')">
                                    <i class="fas fa-building" style="font-size:22px;color:var(--green-600);display:block;margin-bottom:8px;"></i>
                                    <div style="font-size:13px;font-weight:600;color:#111827;">Platform Fleet</div>
                                    <div style="font-size:11px;color:#6b7280;margin-top:3px;">Our own equipment</div>
                                </div>
                                <div class="owner-type-btn" id="btnExternal"
                                    onclick="selectOwner('external')">
                                    <i class="fas fa-user-tie" style="font-size:22px;color:#9ca3af;display:block;margin-bottom:8px;"></i>
                                    <div style="font-size:13px;font-weight:600;color:#111827;">External Partner</div>
                                    <div style="font-size:11px;color:#6b7280;margin-top:3px;">Partner's equipment</div>
                                </div>
                            </div>
                            <input type="hidden" name="owner_type" id="ownerTypeInput" value="admin">
                        </div>

                        <!-- External partner dropdown -->
                        <div class="form-group" id="externalOwnerField" style="display:none;max-width:480px;">
                            <label class="form-label">Select Approved Partner <span>*</span></label>
                            <select name="external_owner_id" class="form-control">
                                <option value="">Choose partner...</option>
                                <?php foreach ($external_owners as $eo): ?>
                                    <option value="<?php echo $eo['id']; ?>">
                                        <?php echo htmlspecialchars($eo['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if ($eo['business_name']): ?>
                                            — <?php echo htmlspecialchars($eo['business_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                        (<?php echo htmlspecialchars($eo['email'], ENT_QUOTES, 'UTF-8'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($external_owners)): ?>
                                <p class="form-hint" style="color:#d97706;">
                                    No approved external partners yet. Approve partner applications first.
                                </p>
                            <?php endif; ?>
                        </div>

                        <hr style="border:none;border-top:1px solid #f3f4f6;margin:4px 0 20px;">

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">

                            <div>
                                <div class="form-group">
                                    <label class="form-label">Equipment Name <span>*</span></label>
                                    <input type="text" name="name" class="form-control"
                                        placeholder="e.g. Power Tiller, Tractor 50HP" required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Equipment Type <span>*</span></label>
                                    <select name="type" class="form-control" required>
                                        <option value="">Select type...</option>
                                        <?php foreach ($equipment_types as $t): ?>
                                            <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-control" rows="3"
                                        placeholder="Condition, capacity, special features..."></textarea>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Equipment Photo</label>
                                    <input type="file" name="photo" class="form-control"
                                        accept=".jpg,.jpeg,.png,.webp">
                                    <p class="form-hint">JPG, PNG or WebP. Max 5MB. A clear photo increases bookings.</p>
                                </div>
                            </div>

                            <div>
                                <div class="form-group">
                                    <label class="form-label">Pricing Unit <span>*</span></label>
                                    <select name="pricing_unit" id="addPricingUnit"
                                        class="form-control"
                                        onchange="updateLabel('addPriceLabel', this.value)"
                                        required>
                                        <option value="hour">Per Hour</option>
                                        <option value="hectare">Per Hectare</option>
                                        <option value="day">Per Day</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" id="addPriceLabel">
                                        Price in RWF (per Hour) <span>*</span>
                                    </label>
                                    <input type="number" name="price" class="form-control"
                                        min="0" step="100" placeholder="e.g. 15000" required>
                                    <p class="form-hint">Enter the amount in Rwandan Francs.</p>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">District <span>*</span></label>
                                    <select name="district" class="form-control" required>
                                        <option value="">Select district...</option>
                                        <?php foreach ($districts as $d): ?>
                                            <option value="<?php echo $d; ?>"><?php echo $d; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Sector</label>
                                    <input type="text" name="sector" class="form-control"
                                        placeholder="e.g. Nyarugenge">
                                </div>
                            </div>

                        </div>

                        <div style="padding-top:16px;border-top:1px solid #f3f4f6;display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-plus"></i> Add Equipment
                            </button>
                            <button type="button" onclick="toggleAddForm()" class="btn btn-outline btn-lg">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ================================================
                 EDIT FORM PANEL (shown only when edit=ID in URL)
            ================================================ -->
            <?php if ($edit_item): ?>
                <div class="form-panel open" id="editFormPanel">
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 24px;border-bottom:1px solid #f3f4f6;background:#fffbeb;">
                        <h3 style="font-size:15px;font-weight:600;color:#111827;">
                            <i class="fas fa-pen" style="color:#d97706;margin-right:8px;"></i>
                            Editing: <?php echo htmlspecialchars($edit_item['name'], ENT_QUOTES, 'UTF-8'); ?>
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/admin/equipment.php"
                            style="background:none;border:none;font-size:18px;color:#6b7280;cursor:pointer;text-decoration:none;">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                    <div style="padding:24px;">
                        <form method="POST" enctype="multipart/form-data">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action"   value="edit">
                            <input type="hidden" name="equip_id" value="<?php echo $edit_item['id']; ?>">

                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">

                                <div>
                                    <div class="form-group">
                                        <label class="form-label">Equipment Name <span>*</span></label>
                                        <input type="text" name="name" class="form-control"
                                            value="<?php echo htmlspecialchars($edit_item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            required>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Equipment Type <span>*</span></label>
                                        <select name="type" class="form-control" required>
                                            <option value="">Select type...</option>
                                            <?php foreach ($equipment_types as $t): ?>
                                                <option value="<?php echo $t; ?>"
                                                    <?php echo $edit_item['type'] === $t ? 'selected' : ''; ?>>
                                                    <?php echo $t; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-control" rows="3">
                                            <?php echo htmlspecialchars($edit_item['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                        </textarea>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-control">
                                            <option value="available"   <?php echo $edit_item['status'] === 'available'   ? 'selected' : ''; ?>>Available</option>
                                            <option value="maintenance" <?php echo $edit_item['status'] === 'maintenance' ? 'selected' : ''; ?>>Under Maintenance</option>
                                            <option value="inactive"   <?php echo $edit_item['status'] === 'inactive'    ? 'selected' : ''; ?>>Inactive</option>
                                        </select>
                                    </div>
                                </div>

                                <div>
                                    <div class="form-group">
                                        <label class="form-label">Pricing Unit <span>*</span></label>
                                        <select name="pricing_unit" id="editPricingUnit" class="form-control"
                                            onchange="updateLabel('editPriceLabel', this.value)" required>
                                            <option value="hour"    <?php echo $edit_item['pricing_unit'] === 'hour'    ? 'selected' : ''; ?>>Per Hour</option>
                                            <option value="hectare" <?php echo $edit_item['pricing_unit'] === 'hectare' ? 'selected' : ''; ?>>Per Hectare</option>
                                            <option value="day"     <?php echo $edit_item['pricing_unit'] === 'day'     ? 'selected' : ''; ?>>Per Day</option>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label" id="editPriceLabel">
                                            Price in RWF (per <?php echo ucfirst($edit_item['pricing_unit']); ?>) <span>*</span>
                                        </label>
                                        <input type="number" name="price" class="form-control"
                                            min="0" step="100"
                                            value="<?php echo $edit_item['pricing_unit'] === 'hectare'
                                                ? $edit_item['price_per_hectare']
                                                : $edit_item['price_per_hour']; ?>"
                                            required>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">District <span>*</span></label>
                                        <select name="district" class="form-control" required>
                                            <option value="">Select district...</option>
                                            <?php foreach ($districts as $d): ?>
                                                <option value="<?php echo $d; ?>"
                                                    <?php echo $edit_item['district'] === $d ? 'selected' : ''; ?>>
                                                    <?php echo $d; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Sector</label>
                                        <input type="text" name="sector" class="form-control"
                                            value="<?php echo htmlspecialchars($edit_item['sector'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label">Replace Photo</label>
                                        <input type="file" name="photo" class="form-control"
                                            accept=".jpg,.jpeg,.png,.webp">
                                        <?php if ($edit_item['photo']): ?>
                                            <div style="margin-top:10px;display:flex;align-items:center;gap:12px;">
                                                <img src="<?php echo SITE_URL . '/' . $edit_item['photo']; ?>"
                                                    class="equip-thumb" alt="Current photo">
                                                <span style="font-size:12px;color:#6b7280;">Current photo. Upload new to replace.</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                            </div>

                            <div style="padding-top:16px;border-top:1px solid #f3f4f6;display:flex;gap:10px;">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                                <a href="<?php echo SITE_URL; ?>/admin/equipment.php" class="btn btn-outline btn-lg">
                                    Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- ================================================
                 EQUIPMENT LIST
            ================================================ -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        All Equipment
                        <span style="font-size:13px;font-weight:400;color:#6b7280;margin-left:8px;">
                            <!-- CHANGED: was count($equipment_list), now total_records -->
                            (<?php echo number_format($total_records); ?> total)
                        </span>
                    </h3>

                    <!-- Inline filters -->
                    <form method="GET" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                        <div class="search-input-wrap" style="min-width:200px;">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" name="search" class="form-control"
                                style="padding-left:36px;"
                                placeholder="Search equipment..."
                                value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <select name="owner_type" class="form-control" style="width:170px;"
                            onchange="this.form.submit()">
                            <option value="">All Equipment</option>
                            <option value="admin"    <?php echo $owner_filter === 'admin'    ? 'selected' : ''; ?>>Platform Fleet</option>
                            <option value="external" <?php echo $owner_filter === 'external' ? 'selected' : ''; ?>>External Partners</option>
                        </select>
                        <select name="status" class="form-control" style="width:150px;"
                            onchange="this.form.submit()">
                            <option value="">All Statuses</option>
                            <option value="available"   <?php echo $status_filter === 'available'   ? 'selected' : ''; ?>>Available</option>
                            <option value="booked"      <?php echo $status_filter === 'booked'      ? 'selected' : ''; ?>>Booked</option>
                            <option value="maintenance" <?php echo $status_filter === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                            <option value="inactive"    <?php echo $status_filter === 'inactive'    ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-search"></i>
                        </button>
                        <?php if ($search || $status_filter || $owner_filter): ?>
                            <a href="<?php echo SITE_URL; ?>/admin/equipment.php"
                                class="btn btn-outline btn-sm">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <?php if (empty($equipment_list)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-tractor"></i>
                        <p>No equipment found.</p>
                        <button onclick="toggleAddForm()" class="btn btn-primary btn-sm" style="margin-top:12px;">
                            <i class="fas fa-plus"></i> Add First Equipment
                        </button>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th style="width:60px;">Photo</th>
                                    <th>Name &amp; Type</th>
                                    <th>Owner</th>
                                    <th>District</th>
                                    <th>Price</th>
                                    <th>Status</th>
                                    <th>Added</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($equipment_list as $item): ?>
                                    <?php
                                    $price = $item['pricing_unit'] === 'hectare'
                                        ? format_currency($item['price_per_hectare']) . '/ha'
                                        : ($item['pricing_unit'] === 'day'
                                            ? format_currency($item['price_per_hour']) . '/day'
                                            : format_currency($item['price_per_hour']) . '/hr');

                                    $status_class = match($item['status']) {
                                        'available'   => 'status-completed',
                                        'booked'      => 'status-confirmed',
                                        'maintenance' => 'status-pending',
                                        default       => 'status-cancelled'
                                    };
                                    ?>
                                    <tr>
                                        <td>
                                            <?php if ($item['photo']): ?>
                                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($item['photo'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    class="equip-thumb">
                                            <?php else: ?>
                                                <div class="equip-thumb-placeholder">
                                                    <i class="fas fa-tractor"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="font-weight:600;font-size:14px;color:#111827;">
                                                <?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div style="font-size:12px;color:#6b7280;margin-top:2px;">
                                                <?php echo htmlspecialchars($item['type'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if ($item['sector']): ?>
                                                    &bull; <?php echo htmlspecialchars($item['sector'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($item['owner_role'] === 'admin'): ?>
                                                <span class="badge-own">
                                                    <i class="fas fa-building"></i> Platform
                                                </span>
                                            <?php else: ?>
                                                <span class="badge-external">
                                                    <i class="fas fa-user-tie"></i>
                                                    <?php echo htmlspecialchars($item['owner_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:13px;">
                                            <?php echo htmlspecialchars($item['district'], ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>
                                            <span style="font-size:14px;font-weight:700;color:var(--green-600);">
                                                <?php echo $price; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo ucfirst($item['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size:12px;color:#6b7280;">
                                            <?php echo format_date($item['created_at']); ?>
                                        </td>
                                        <td>
                                            <div class="action-btns">
                                                <!-- Edit -->
                                                <a href="?edit=<?php echo $item['id']; ?>"
                                                    class="btn btn-sm btn-outline" title="Edit">
                                                    <i class="fas fa-pen"></i> Edit
                                                </a>

                                                <!-- Status toggle form -->
                                                <form method="POST" style="display:inline;">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action"   value="set_status">
                                                    <input type="hidden" name="equip_id" value="<?php echo $item['id']; ?>">

                                                    <?php if ($item['status'] === 'available'): ?>
                                                        <input type="hidden" name="new_status" value="maintenance">
                                                        <button type="submit"
                                                            class="btn btn-sm"
                                                            style="color:#d97706;border:1px solid #d97706;"
                                                            title="Set to maintenance"
                                                            onclick="return confirm('Put this equipment under maintenance?')">
                                                            <i class="fas fa-wrench"></i>
                                                        </button>

                                                    <?php elseif ($item['status'] === 'maintenance'): ?>
                                                        <input type="hidden" name="new_status" value="available">
                                                        <button type="submit"
                                                            class="btn btn-sm btn-primary"
                                                            title="Mark as available"
                                                            onclick="return confirm('Mark as available?')">
                                                            <i class="fas fa-circle-check"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <?php if ($item['status'] !== 'inactive'): ?>
                                                        <input type="hidden" name="new_status" value="inactive">
                                                        <button type="submit"
                                                            class="btn btn-sm btn-danger"
                                                            title="Deactivate"
                                                            onclick="return confirm('Deactivate this equipment?')">
                                                            <i class="fas fa-ban"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <input type="hidden" name="new_status" value="available">
                                                        <button type="submit"
                                                            class="btn btn-sm btn-primary"
                                                            title="Reactivate"
                                                            onclick="return confirm('Reactivate this equipment?')">
                                                            <i class="fas fa-rotate-right"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- ADDED: pagination bar -->
                    <?php echo render_pagination($page_num, $total_pages, $pagination_url, $total_records); ?>

                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<script>
var addPanelOpen = <?php echo ($error && !$edit_id) ? 'true' : 'false'; ?>;

function toggleAddForm() {
    var panel = document.getElementById('addFormPanel');
    var icon  = document.getElementById('addBtnIcon');
    var text  = document.getElementById('addBtnText');

    addPanelOpen = !addPanelOpen;

    if (addPanelOpen) {
        panel.classList.add('open');
        icon.className  = 'fas fa-times';
        text.textContent = 'Cancel';
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
        panel.classList.remove('open');
        icon.className  = 'fas fa-plus';
        text.textContent = 'Add New Equipment';
    }
}

function selectOwner(type) {
    var btnAdmin    = document.getElementById('btnAdmin');
    var btnExternal = document.getElementById('btnExternal');
    var extField    = document.getElementById('externalOwnerField');

    btnAdmin.classList.remove('active');
    btnExternal.classList.remove('active');

    if (type === 'admin') {
        btnAdmin.classList.add('active');
        extField.style.display = 'none';
    } else {
        btnExternal.classList.add('active');
        extField.style.display = 'block';
    }
    document.getElementById('ownerTypeInput').value = type;
}

function updateLabel(labelId, unit) {
    var labels = {
        'hour':    'Price in RWF (per Hour)',
        'hectare': 'Price in RWF (per Hectare)',
        'day':     'Price in RWF (per Day)'
    };
    var label = document.getElementById(labelId);
    if (label) {
        label.innerHTML = (labels[unit] || 'Price in RWF') + ' <span>*</span>';
    }
}

// Scroll to edit form if present
<?php if ($edit_item): ?>
    window.addEventListener('DOMContentLoaded', function() {
        var panel = document.getElementById('editFormPanel');
        if (panel) {
            setTimeout(function() {
                panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 100);
        }
    });
<?php endif; ?>
</script>

<?php include 'includes/dashboard_footer.php'; ?>