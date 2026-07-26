<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ── Handle POST actions ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/partners.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');

    // ── ADD partner ──────────────────────────────────────────
    if ($action === 'add') {
        $name        = sanitize_input($_POST['name'] ?? '');
        $website_url = sanitize_input($_POST['website_url'] ?? '');
        $sort_order  = (int)($_POST['sort_order'] ?? 0);
        $is_active   = isset($_POST['is_active']) ? 1 : 0;
        $logo_path   = null;

        if (empty($name)) {
            set_flash_message('error', 'Partner name is required.');
            redirect(SITE_URL . '/admin/partners.php');
        }

        // Handle logo upload
        if (!empty($_FILES['logo']['name'])) {
            $upload_dir = '../uploads/partners/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext       = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed   = ['jpg','jpeg','png','svg','webp'];
            if (in_array($ext, $allowed) && $_FILES['logo']['size'] < 2097152) {
                $filename  = 'partner_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_dir . $filename)) {
                    $logo_path = 'uploads/partners/' . $filename;
                }
            } else {
                set_flash_message('error', 'Invalid file. Use JPG, PNG, SVG or WebP under 2MB.');
                redirect(SITE_URL . '/admin/partners.php');
            }
        }

        $pdo->prepare("INSERT INTO partners (name, logo_path, website_url, is_active, sort_order)
                       VALUES (?, ?, ?, ?, ?)")
            ->execute([$name, $logo_path, $website_url ?: null, $is_active, $sort_order]);

        log_admin_action($admin['id'], 'Added partner', 'partner', null, $name);
        set_flash_message('success', 'Partner "' . $name . '" added successfully.');
        redirect(SITE_URL . '/admin/partners.php');
    }

    // ── EDIT partner ─────────────────────────────────────────
    if ($action === 'edit') {
        $id          = (int)($_POST['partner_id'] ?? 0);
        $name        = sanitize_input($_POST['name'] ?? '');
        $website_url = sanitize_input($_POST['website_url'] ?? '');
        $sort_order  = (int)($_POST['sort_order'] ?? 0);
        $is_active   = isset($_POST['is_active']) ? 1 : 0;

        if (empty($name) || !$id) {
            set_flash_message('error', 'Invalid data.');
            redirect(SITE_URL . '/admin/partners.php');
        }

        // Handle new logo upload
        $logo_sql   = '';
        $logo_params = [];
        if (!empty($_FILES['logo']['name'])) {
            $upload_dir = '../uploads/partners/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','svg','webp'];
            if (in_array($ext, $allowed) && $_FILES['logo']['size'] < 2097152) {
                $filename = 'partner_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_dir . $filename)) {
                    $logo_sql    = ', logo_path = ?';
                    $logo_params = ['uploads/partners/' . $filename];
                }
            }
        }

        $params = array_merge(
            [$name, $website_url ?: null, $is_active, $sort_order],
            $logo_params,
            [$id]
        );
        $pdo->prepare("UPDATE partners SET name=?, website_url=?, is_active=?, sort_order=?
                       $logo_sql WHERE id=?")
            ->execute($params);

        log_admin_action($admin['id'], 'Updated partner', 'partner', $id, $name);
        set_flash_message('success', 'Partner updated successfully.');
        redirect(SITE_URL . '/admin/partners.php');
    }

    // ── TOGGLE active ─────────────────────────────────────────
    if ($action === 'toggle') {
        $id = (int)($_POST['partner_id'] ?? 0);
        $pdo->prepare("UPDATE partners SET is_active = 1 - is_active WHERE id = ?")
            ->execute([$id]);
        set_flash_message('success', 'Partner status updated.');
        redirect(SITE_URL . '/admin/partners.php');
    }

    // ── DELETE partner ────────────────────────────────────────
    if ($action === 'delete') {
        $id = (int)($_POST['partner_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT name, logo_path FROM partners WHERE id = ?");
        $stmt->execute([$id]);
        $partner = $stmt->fetch();
        if ($partner) {
            if ($partner['logo_path'] && file_exists('../' . $partner['logo_path'])) {
                unlink('../' . $partner['logo_path']);
            }
            $pdo->prepare("DELETE FROM partners WHERE id = ?")->execute([$id]);
            log_admin_action($admin['id'], 'Deleted partner', 'partner', $id, $partner['name']);
            set_flash_message('success', 'Partner deleted.');
        }
        redirect(SITE_URL . '/admin/partners.php');
    }
}

// ── Fetch all partners ───────────────────────────────────────
$partners = $pdo->query("SELECT * FROM partners ORDER BY sort_order ASC, created_at DESC")->fetchAll();
$total    = count($partners);
$active   = count(array_filter($partners, fn($p) => $p['is_active']));

$page_title = 'Partners';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Partners | <?php echo PLATFORM_NAME; ?></title>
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
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
                    <div>
                        <h1>Partners</h1>
                        <p>Manage trusted partners and supporters shown on the landing page</p>
                    </div>
                    <button class="btn btn-primary" onclick="togglePanel('addPanel')">
                        <i class="fas fa-plus"></i> Add Partner
                    </button>
                </div>
            </div>

            <!-- Stat Cards -->
            <div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:16px;">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-handshake"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total; ?></div>
                        <div class="stat-card-label">Total Partners</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $active; ?></div>
                        <div class="stat-card-label">Active Partners</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-eye-slash"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total - $active; ?></div>
                        <div class="stat-card-label">Hidden Partners</div>
                    </div>
                </div>
            </div>

            <!-- Add Partner Form Panel -->
            <div class="form-panel" id="addPanel">
                <div class="dash-card-header">
                    <h3><i class="fas fa-plus" style="color:#16a34a;margin-right:6px;"></i>Add New Partner</h3>
                    <button class="btn btn-sm btn-outline" onclick="togglePanel('addPanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="add">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div class="form-group">
                                <label class="form-label">Partner Name <span>*</span></label>
                                <input type="text" name="name" class="form-control"
                                    placeholder="e.g. MINAGRI" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Website URL</label>
                                <input type="url" name="website_url" class="form-control"
                                    placeholder="https://example.com">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Logo Image</label>
                                <input type="file" name="logo" class="form-control"
                                    accept=".jpg,.jpeg,.png,.svg,.webp">
                                <div class="form-hint">JPG, PNG, SVG or WebP. Max 2MB. Leave empty to show name as text.</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order" class="form-control"
                                    value="0" min="0">
                                <div class="form-hint">Lower number = appears first</div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="is_active" value="1" checked
                                    style="width:16px;height:16px;accent-color:#16a34a;">
                                <span class="form-label" style="margin:0;">Show on landing page immediately</span>
                            </label>
                        </div>
                        <div style="display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Add Partner
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('addPanel')">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Partners Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-handshake" style="color:#16a34a;margin-right:6px;"></i>
                        All Partners
                        <span style="font-size:12px;font-weight:400;color:#6b7280;margin-left:6px;">
                            (<?php echo $total; ?>)
                        </span>
                    </h3>
                    <a href="<?php echo SITE_URL; ?>/" target="_blank" class="btn btn-sm btn-outline">
                        <i class="fas fa-eye"></i> Preview on Site
                    </a>
                </div>

                <?php if (empty($partners)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-handshake"></i>
                        <p>No partners added yet.</p>
                        <button class="btn btn-primary btn-sm"
                            onclick="togglePanel('addPanel')" style="margin-top:8px;">
                            <i class="fas fa-plus"></i> Add First Partner
                        </button>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Logo</th>
                                    <th>Name</th>
                                    <th>Website</th>
                                    <th style="text-align:center;">Order</th>
                                    <th style="text-align:center;">Status</th>
                                    <th>Added</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($partners as $i => $p): ?>
                                    <tr>
                                        <td style="color:#9ca3af;font-size:11px;">
                                            <?php echo $i + 1; ?>
                                        </td>

                                        <!-- Logo preview -->
                                        <td>
                                            <?php if ($p['logo_path']): ?>
                                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($p['logo_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    alt="<?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    style="height:32px;width:auto;max-width:80px;
                                                    object-fit:contain;border-radius:4px;
                                                    border:1px solid #e5e7eb;padding:2px 6px;
                                                    background:#fff;">
                                            <?php else: ?>
                                                <div style="width:48px;height:32px;background:#f3f4f6;
                                                    border:1px solid #e5e7eb;border-radius:4px;
                                                    display:flex;align-items:center;justify-content:center;">
                                                    <i class="fas fa-image" style="color:#d1d5db;font-size:12px;"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Name -->
                                        <td>
                                            <div style="font-weight:600;font-size:13px;color:#111827;">
                                                <?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>

                                        <!-- Website -->
                                        <td>
                                            <?php if ($p['website_url']): ?>
                                                <a href="<?php echo htmlspecialchars($p['website_url'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    target="_blank"
                                                    style="font-size:12px;color:#2563eb;display:flex;
                                                    align-items:center;gap:4px;">
                                                    <i class="fas fa-arrow-up-right-from-square"
                                                        style="font-size:10px;"></i>
                                                    <?php echo parse_url($p['website_url'], PHP_URL_HOST); ?>
                                                </a>
                                            <?php else: ?>
                                                <span style="color:#9ca3af;font-size:12px;">—</span>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Sort order -->
                                        <td style="text-align:center;">
                                            <span style="font-size:12px;font-weight:600;
                                                color:#374151;background:#f3f4f6;
                                                padding:2px 8px;border-radius:4px;">
                                                <?php echo (int)$p['sort_order']; ?>
                                            </span>
                                        </td>

                                        <!-- Status -->
                                        <td style="text-align:center;">
                                            <form method="POST" style="display:inline;">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="partner_id"
                                                    value="<?php echo $p['id']; ?>">
                                                <button type="submit"
                                                    class="status-badge <?php echo $p['is_active'] ? 'status-completed' : 'status-cancelled'; ?>"
                                                    style="cursor:pointer;border:none;background:none;
                                                    padding:3px 10px;"
                                                    title="Click to toggle">
                                                    <i class="fas fa-circle"
                                                        style="font-size:7px;margin-right:3px;"></i>
                                                    <?php echo $p['is_active'] ? 'Active' : 'Hidden'; ?>
                                                </button>
                                            </form>
                                        </td>

                                        <!-- Date -->
                                        <td style="font-size:11px;color:#9ca3af;white-space:nowrap;">
                                            <?php echo format_date($p['created_at']); ?>
                                        </td>

                                        <!-- Actions -->
                                        <td>
                                            <div style="display:flex;gap:6px;align-items:center;">
                                                <button class="btn btn-sm btn-outline"
                                                    onclick="openEditPanel(<?php echo htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8'); ?>)">
                                                    <i class="fas fa-pen-to-square"></i> Edit
                                                </button>
                                                <form method="POST" style="display:inline;"
                                                    onsubmit="return confirm('Delete <?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?>?')">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="partner_id"
                                                        value="<?php echo $p['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Edit Partner Panel -->
            <div class="form-panel" id="editPanel">
                <div class="dash-card-header">
                    <h3><i class="fas fa-pen-to-square" style="color:#16a34a;margin-right:6px;"></i>Edit Partner</h3>
                    <button class="btn btn-sm btn-outline" onclick="togglePanel('editPanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data" id="editForm">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="partner_id" id="edit_id">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div class="form-group">
                                <label class="form-label">Partner Name <span>*</span></label>
                                <input type="text" name="name" id="edit_name"
                                    class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Website URL</label>
                                <input type="url" name="website_url" id="edit_website"
                                    class="form-control" placeholder="https://example.com">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Replace Logo</label>
                                <input type="file" name="logo" class="form-control"
                                    accept=".jpg,.jpeg,.png,.svg,.webp">
                                <div class="form-hint">Leave empty to keep current logo</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order" id="edit_sort"
                                    class="form-control" min="0">
                            </div>
                        </div>
                        <!-- Current logo preview -->
                        <div id="currentLogoWrap" class="form-group" style="display:none;">
                            <label class="form-label">Current Logo</label>
                            <img id="currentLogoImg" src=""
                                style="height:40px;width:auto;border:1px solid #e5e7eb;
                                border-radius:6px;padding:4px 8px;background:#f9fafb;">
                        </div>
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="is_active" id="edit_active"
                                    value="1" style="width:16px;height:16px;accent-color:#16a34a;">
                                <span class="form-label" style="margin:0;">Show on landing page</span>
                            </label>
                        </div>
                        <div style="display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-floppy-disk"></i> Save Changes
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('editPanel')">Cancel</button>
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

function openEditPanel(partner) {
    document.getElementById('edit_id').value      = partner.id;
    document.getElementById('edit_name').value    = partner.name;
    document.getElementById('edit_website').value = partner.website_url || '';
    document.getElementById('edit_sort').value    = partner.sort_order || 0;
    document.getElementById('edit_active').checked = partner.is_active == 1;

    var logoWrap = document.getElementById('currentLogoWrap');
    var logoImg  = document.getElementById('currentLogoImg');
    if (partner.logo_path) {
        logoImg.src = '<?php echo SITE_URL; ?>/' + partner.logo_path;
        logoWrap.style.display = 'block';
    } else {
        logoWrap.style.display = 'none';
    }

    // Close add panel if open
    document.getElementById('addPanel').classList.remove('open');

    var editPanel = document.getElementById('editPanel');
    editPanel.classList.add('open');
    editPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>