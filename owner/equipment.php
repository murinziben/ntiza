<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_OWNER);

$user  = get_logged_in_user();
$pdo   = get_db_connection();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/owner/equipment.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');

    // ADD
    if ($action === 'add') {
        $name         = sanitize_input($_POST['name']         ?? '');
        $type         = sanitize_input($_POST['type']         ?? '');
        $description  = sanitize_input($_POST['description']  ?? '');
        $pricing_unit = sanitize_input($_POST['pricing_unit'] ?? 'hour');
        $price        = (float)($_POST['price']               ?? 0);
        $district     = sanitize_input($_POST['district']     ?? '');
        $sector       = sanitize_input($_POST['sector']       ?? '');

        if (empty($name) || empty($type) || empty($district) || $price <= 0) {
            $error = 'Name, type, district, and price are required.';
        } else {
            $photo_path = null;
            if (!empty($_FILES['photo']['tmp_name'])) {
                $photo_path = handle_file_upload($_FILES['photo'], 'equipment', ALLOWED_IMAGE_TYPES);
                if (!$photo_path) {
                    $error = 'Photo upload failed. JPG, PNG or WebP only. Max 5MB.';
                }
            }

            if (empty($error)) {
                $pph  = null;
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
                ")->execute([
                    $user['id'], $name, $type, $description ?: null,
                    $pph, $ppha, $pricing_unit,
                    $district, $sector ?: null, $photo_path
                ]);

                set_flash_message('success', '"' . $name . '" added to your equipment list.');
                redirect(SITE_URL . '/owner/equipment.php');
            }
        }
    }

// ADD MAINTENANCE LOG
    if ($action === 'add_maintenance') {
        $equip_id    = (int)($_POST['equip_id']         ?? 0);
        $maint_type  = sanitize_input($_POST['maint_type']  ?? 'routine');
        $description = sanitize_input($_POST['description'] ?? '');
        $cost        = (float)($_POST['cost']               ?? 0);
        $maint_date  = sanitize_input($_POST['maint_date']  ?? '');
        $next_due    = sanitize_input($_POST['next_due']    ?? '');

        // Verify ownership
        $stmt = $pdo->prepare(
            'SELECT id, name FROM equipment WHERE id = ? AND owner_id = ?');
        $stmt->execute([$equip_id, $user['id']]);
        $equip = $stmt->fetch();

        if (!$equip || empty($description) || empty($maint_date)) {
            set_flash_message('error', 'Equipment, description and date are required.');
            redirect(SITE_URL . '/owner/equipment.php');
        }

        $pdo->prepare("
            INSERT INTO equipment_maintenance_logs
                (equipment_id, logged_by, maintenance_type,
                 description, cost, maintenance_date, next_due_date)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $equip_id,
            $user['id'],
            $maint_type,
            $description,
            $cost > 0 ? $cost : null,
            $maint_date,
            !empty($next_due) ? $next_due : null,
        ]);

        // If type is routine/repair mark equipment as available
        if (in_array($maint_type, ['routine','repair'])) {
            $pdo->prepare("
                UPDATE equipment SET status = 'available'
                WHERE id = ? AND status = 'maintenance'
            ")->execute([$equip_id]);
        }

        set_flash_message('success',
            'Maintenance log added for "' .
            htmlspecialchars($equip['name'], ENT_QUOTES, 'UTF-8') . '".');
        redirect(SITE_URL . '/owner/equipment.php');
    }

    // EDIT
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

        // Verify this equipment belongs to this owner
        $stmt = $pdo->prepare('SELECT id, photo FROM equipment WHERE id = ? AND owner_id = ?');
        $stmt->execute([$equip_id, $user['id']]);
        $existing = $stmt->fetch();

        if (!$existing) {
            set_flash_message('error', 'Equipment not found.');
            redirect(SITE_URL . '/owner/equipment.php');
        }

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
                WHERE id = ? AND owner_id = ?
            ")->execute([
                $name, $type, $description ?: null, $pph, $ppha,
                $pricing_unit, $district, $sector ?: null,
                $status, $photo_path, $equip_id, $user['id']
            ]);

            set_flash_message('success', '"' . $name . '" updated successfully.');
            redirect(SITE_URL . '/owner/equipment.php');
        }
    }

    // STATUS CHANGE
    if ($action === 'set_status') {
        $equip_id   = (int)($_POST['equip_id']   ?? 0);
        $new_status = sanitize_input($_POST['new_status'] ?? '');
        $valid      = ['available', 'maintenance', 'inactive'];

        if (in_array($new_status, $valid)) {
            $pdo->prepare("
                UPDATE equipment SET status = ?
                WHERE id = ? AND owner_id = ?
            ")->execute([$new_status, $equip_id, $user['id']]);
            set_flash_message('success', 'Equipment status updated.');
        }
        redirect(SITE_URL . '/owner/equipment.php');
    }
}

$edit_id  = (int)($_GET['edit'] ?? 0);
$page_num = max(1, (int)($_GET['page'] ?? 1));
$edit_item = null;
if ($edit_id) {
    $stmt = $pdo->prepare('SELECT * FROM equipment WHERE id = ? AND owner_id = ?');
    $stmt->execute([$edit_id, $user['id']]);
    $edit_item = $stmt->fetch();
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE owner_id = ?");
$count_stmt->execute([$user['id']]);
$total_records = (int)$count_stmt->fetchColumn();
$total_pages   = get_total_pages($total_records);
$page_num      = min($page_num, max(1, $total_pages));
$offset        = get_pagination_offset($page_num);

$pagination_url = SITE_URL . '/owner/equipment.php?' . http_build_query(
    array_filter(['edit' => $edit_id ?: null])
);

$stmt = $pdo->prepare("
    SELECT * FROM equipment
    WHERE owner_id = ?
    ORDER BY created_at DESC
    LIMIT " . (int)RECORDS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute([$user['id']]);
$equipment_list = $stmt->fetchAll();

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

$page_title = 'My Equipment';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Equipment | <?php echo PLATFORM_NAME; ?></title>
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
        .equip-thumb {
            width: 52px; height: 40px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }
        .equip-thumb-placeholder {
            width: 52px; height: 40px;
            background: #f3f4f6; border-radius: 6px;
            display: flex; align-items: center;
            justify-content: center;
            color: #9ca3af; font-size: 16px;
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
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#111827;margin-bottom:4px;">My Equipment</h1>
                    <p style="font-size:14px;color:#6b7280;">
                        Manage all your listed equipment.
                    </p>
                </div>
                <button onclick="toggleForm()" id="addBtn" class="btn btn-primary btn-lg">
                    <i class="fas fa-plus" id="addBtnIcon"></i>
                    <span id="addBtnText">Add New Equipment</span>
                </button>
            </div>

            <!-- ADD FORM PANEL -->
            <div class="form-panel <?php echo ($error && !$edit_id) ? 'open' : ''; ?>" id="addFormPanel">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 24px;border-bottom:1px solid #f3f4f6;background:#f9fafb;">
                    <h3 style="font-size:15px;font-weight:600;color:#111827;">
                        <i class="fas fa-plus-circle" style="color:var(--green-600);margin-right:8px;"></i>
                        Add New Equipment
                    </h3>
                    <button onclick="toggleForm()" style="background:none;border:none;font-size:18px;color:#6b7280;cursor:pointer;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div style="padding:24px;">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="add">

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
                                    <p class="form-hint">JPG, PNG or WebP. Max 5MB.</p>
                                </div>
                            </div>
                            <div>
                                <div class="form-group">
                                    <label class="form-label">Pricing Unit <span>*</span></label>
                                    <select name="pricing_unit" id="addPricingUnit" class="form-control"
                                        onchange="updateLabel('addPriceLabel', this.value)" required>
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
                            <button type="button" onclick="toggleForm()" class="btn btn-outline btn-lg">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- EDIT PANEL -->
            <?php if ($edit_item): ?>
                <div class="form-panel open" id="editFormPanel">
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 24px;border-bottom:1px solid #f3f4f6;background:#fffbeb;">
                        <h3 style="font-size:15px;font-weight:600;color:#111827;">
                            <i class="fas fa-pen" style="color:#d97706;margin-right:8px;"></i>
                            Editing: <?php echo htmlspecialchars($edit_item['name'], ENT_QUOTES, 'UTF-8'); ?>
                        </h3>
                        <a href="<?php echo SITE_URL; ?>/owner/equipment.php"
                            style="font-size:18px;color:#6b7280;text-decoration:none;">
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
                                            value="<?php echo htmlspecialchars($edit_item['name'], ENT_QUOTES, 'UTF-8'); ?>" required>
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
                                        <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($edit_item['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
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
                                            <div style="margin-top:10px;display:flex;align-items:center;gap:10px;">
                                                <img src="<?php echo SITE_URL . '/' . $edit_item['photo']; ?>"
                                                    class="equip-thumb" alt="Current photo">
                                                <span style="font-size:12px;color:#6b7280;">Current photo</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div style="padding-top:16px;border-top:1px solid #f3f4f6;display:flex;gap:10px;">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                                <a href="<?php echo SITE_URL; ?>/owner/equipment.php" class="btn btn-outline btn-lg">
                                    Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- EQUIPMENT TABLE -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        My Equipment
                        <span style="font-size:13px;font-weight:400;color:#6b7280;margin-left:8px;">
                            (<?php echo number_format($total_records); ?> total)
                        </span>
                    </h3>
                </div>
                <?php if (empty($equipment_list)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-tractor"></i>
                        <p>You have not added any equipment yet.</p>
                        <button onclick="toggleForm()" class="btn btn-primary btn-sm" style="margin-top:12px;">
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
                                                    alt="" class="equip-thumb">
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
                                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                                <a href="<?php echo SITE_URL; ?>/owner/equipment.php?edit=<?php echo $item['id']; ?>"
                                                    class="btn btn-sm btn-outline"
                                                    title="Edit Equipment">
                                                    <i class="fas fa-pen"></i>
                                                </a>
                                                <a href="javascript:void(0);"
                                                    onclick="openMaintPanel(<?php echo $item['id']; ?>, <?php echo json_encode($item['name'], JSON_HEX_APOS | JSON_HEX_QUOT); ?>)"
                                                    class="btn btn-sm btn-outline"
                                                    title="Log Maintenance"
                                                    style="color:#d97706;border-color:#d97706;">
                                                    <i class="fas fa-wrench"></i>
                                                </a>
                                                <form method="POST" style="display:inline;">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action"   value="set_status">
                                                    <input type="hidden" name="equip_id" value="<?php echo $item['id']; ?>">
                                                    <?php if ($item['status'] === 'available'): ?>
                                                        <input type="hidden" name="new_status" value="maintenance">
                                                        <button type="submit" class="btn btn-sm"
                                                            style="color:#d97706;border:1px solid #d97706;"
                                                            onclick="return confirm('Set to maintenance?')">
                                                            <i class="fas fa-wrench"></i>
                                                        </button>
                                                    <?php elseif ($item['status'] === 'maintenance'): ?>
                                                        <input type="hidden" name="new_status" value="available">
                                                        <button type="submit" class="btn btn-sm btn-primary"
                                                            onclick="return confirm('Mark as available?')">
                                                            <i class="fas fa-circle-check"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($item['status'] !== 'inactive'): ?>
                                                        <input type="hidden" name="new_status" value="inactive">
                                                        <button type="submit" class="btn btn-sm btn-danger"
                                                            onclick="return confirm('Deactivate this equipment?')">
                                                            <i class="fas fa-ban"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <input type="hidden" name="new_status" value="available">
                                                        <button type="submit" class="btn btn-sm btn-primary"
                                                            onclick="return confirm('Reactivate?')">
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
                    <?php echo render_pagination($page_num, $total_pages, $pagination_url, $total_records); ?>
                <?php endif; ?>
            </div>

        <!-- Maintenance Log Panel -->
            <div class="form-panel" id="maintPanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-wrench"
                            style="color:#d97706;margin-right:6px;"></i>
                        Log Maintenance
                        <span id="maint_equip_name"
                            style="font-size:12px;font-weight:400;
                            color:#6b7280;margin-left:6px;"></span>
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('maintPanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="add_maintenance">
                        <input type="hidden" name="equip_id" id="maint_equip_id">

                        <div style="display:grid;
                            grid-template-columns:1fr 1fr;gap:16px;">

                            <div class="form-group">
                                <label class="form-label">
                                    Maintenance Type <span>*</span>
                                </label>
                                <select name="maint_type" class="form-control">
                                    <option value="routine">
                                        Routine Service
                                    </option>
                                    <option value="repair">
                                        Repair
                                    </option>
                                    <option value="inspection">
                                        Inspection
                                    </option>
                                    <option value="upgrade">
                                        Upgrade
                                    </option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Cost (RWF)</label>
                                <input type="number" name="cost"
                                    class="form-control"
                                    placeholder="0" min="0" step="100">
                                <div class="form-hint">
                                    Leave empty if no cost
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    Date Done <span>*</span>
                                </label>
                                <input type="date" name="maint_date"
                                    class="form-control"
                                    value="<?php echo date('Y-m-d'); ?>"
                                    max="<?php echo date('Y-m-d'); ?>"
                                    required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    Next Service Due Date
                                </label>
                                <input type="date" name="next_due"
                                    class="form-control"
                                    min="<?php echo date('Y-m-d'); ?>">
                                <div class="form-hint">
                                    Optional — when next service is needed
                                </div>
                            </div>

                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">
                                    Description <span>*</span>
                                </label>
                                <textarea name="description"
                                    class="form-control" rows="3"
                                    required
                                    placeholder="e.g. Changed engine oil, replaced air filter, checked tyre pressure..."></textarea>
                            </div>
                        </div>

                        <div style="display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-floppy-disk"></i>
                                Save Maintenance Log
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('maintPanel')">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
var formOpen = <?php echo ($error && !$edit_id) ? 'true' : 'false'; ?>;

function toggleForm() {
    var panel = document.getElementById('addFormPanel');
    var icon  = document.getElementById('addBtnIcon');
    var text  = document.getElementById('addBtnText');
    formOpen  = !formOpen;
    if (formOpen) {
        panel.classList.add('open');
        icon.className   = 'fas fa-times';
        text.textContent = 'Cancel';
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
        panel.classList.remove('open');
        icon.className   = 'fas fa-plus';
        text.textContent = 'Add New Equipment';
    }
}

function updateLabel(labelId, unit) {
    var labels = {
        'hour':    'Price in RWF (per Hour)',
        'hectare': 'Price in RWF (per Hectare)',
        'day':     'Price in RWF (per Day)'
    };
    var el = document.getElementById(labelId);
    if (el) el.innerHTML = (labels[unit] || 'Price in RWF') + ' <span>*</span>';
}

<?php if ($edit_item): ?>
window.addEventListener('DOMContentLoaded', function() {
    var panel = document.getElementById('editFormPanel');
    if (panel) setTimeout(function() {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 100);
});
<?php endif; ?>

function openMaintPanel(equipId, equipName) {
    document.getElementById('maint_equip_id').value = equipId;
    document.getElementById('maint_equip_name').textContent = '— ' + equipName;
    var panel = document.getElementById('maintPanel');
    panel.classList.add('open');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function togglePanel(id) {
    var panel = document.getElementById(id);
    panel.classList.toggle('open');
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>