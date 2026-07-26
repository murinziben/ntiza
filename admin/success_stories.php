<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ── Handle POST actions ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/success_stories.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');

    // ── ADD ──────────────────────────────────────────────────
    if ($action === 'add') {
        $name       = sanitize_input($_POST['name']       ?? '');
        $role       = sanitize_input($_POST['role']       ?? 'farmer');
        $district   = sanitize_input($_POST['district']   ?? '');
        $quote      = sanitize_input($_POST['quote']      ?? '');
        $rating     = (int)($_POST['rating']              ?? 5);
        $sort_order = (int)($_POST['sort_order']          ?? 0);
        $is_active  = isset($_POST['is_active']) ? 1 : 0;

        if (empty($name) || empty($quote)) {
            set_flash_message('error', 'Name and quote are required.');
            redirect(SITE_URL . '/admin/success_stories.php');
        }

        // Photo upload
        $photo = null;
        if (!empty($_FILES['photo']['name'])) {
            $upload_dir = '../uploads/stories/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['photo']['name'],
                PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) &&
                $_FILES['photo']['size'] < 2097152) {
                $filename = 'story_' . time() . '_' .
                    rand(100, 999) . '.' . $ext;
                if (move_uploaded_file(
                    $_FILES['photo']['tmp_name'],
                    $upload_dir . $filename)) {
                    $photo = 'uploads/stories/' . $filename;
                }
            }
        }

        $pdo->prepare("
            INSERT INTO success_stories
                (name, role, district, quote, rating,
                 photo, is_active, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $name, $role, $district ?: null,
            $quote, $rating, $photo,
            $is_active, $sort_order
        ]);

        log_admin_action($admin['id'], 'Added success story',
            'story', null, $name);
        set_flash_message('success',
            'Success story from "' . $name . '" added.');
        redirect(SITE_URL . '/admin/success_stories.php');
    }

    // ── EDIT ─────────────────────────────────────────────────
    if ($action === 'edit') {
        $id         = (int)($_POST['story_id']            ?? 0);
        $name       = sanitize_input($_POST['name']       ?? '');
        $role       = sanitize_input($_POST['role']       ?? 'farmer');
        $district   = sanitize_input($_POST['district']   ?? '');
        $quote      = sanitize_input($_POST['quote']      ?? '');
        $rating     = (int)($_POST['rating']              ?? 5);
        $sort_order = (int)($_POST['sort_order']          ?? 0);
        $is_active  = isset($_POST['is_active']) ? 1 : 0;

        // New photo upload
        $photo_sql    = '';
        $photo_params = [];
        if (!empty($_FILES['photo']['name'])) {
            $upload_dir = '../uploads/stories/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['photo']['name'],
                PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) &&
                $_FILES['photo']['size'] < 2097152) {
                $filename = 'story_' . time() . '_' .
                    rand(100, 999) . '.' . $ext;
                if (move_uploaded_file(
                    $_FILES['photo']['tmp_name'],
                    $upload_dir . $filename)) {
                    $photo_sql    = ', photo = ?';
                    $photo_params = ['uploads/stories/' . $filename];
                }
            }
        }

        $params = array_merge(
            [$name, $role, $district ?: null, $quote,
             $rating, $is_active, $sort_order],
            $photo_params,
            [$id]
        );

        $pdo->prepare("
            UPDATE success_stories SET
                name=?, role=?, district=?, quote=?,
                rating=?, is_active=?, sort_order=?
                $photo_sql
            WHERE id=?
        ")->execute($params);

        log_admin_action($admin['id'], 'Updated success story',
            'story', $id, $name);
        set_flash_message('success', 'Story updated.');
        redirect(SITE_URL . '/admin/success_stories.php');
    }

    // ── TOGGLE ───────────────────────────────────────────────
    if ($action === 'toggle') {
        $id = (int)($_POST['story_id'] ?? 0);
        $pdo->prepare("
            UPDATE success_stories
            SET is_active = 1 - is_active WHERE id = ?
        ")->execute([$id]);
        set_flash_message('success', 'Story visibility updated.');
        redirect(SITE_URL . '/admin/success_stories.php');
    }

    // ── DELETE ───────────────────────────────────────────────
    if ($action === 'delete') {
        $id = (int)($_POST['story_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT name, photo FROM success_stories WHERE id = ?");
        $stmt->execute([$id]);
        $story = $stmt->fetch();
        if ($story) {
            if ($story['photo'] &&
                file_exists('../' . $story['photo'])) {
                unlink('../' . $story['photo']);
            }
            $pdo->prepare(
                "DELETE FROM success_stories WHERE id = ?")
                ->execute([$id]);
            log_admin_action($admin['id'], 'Deleted success story',
                'story', $id, $story['name']);
            set_flash_message('success', 'Story deleted.');
        }
        redirect(SITE_URL . '/admin/success_stories.php');
    }
}

// ── Fetch all stories ────────────────────────────────────────
$stories = $pdo->query("
    SELECT * FROM success_stories
    ORDER BY sort_order ASC, created_at DESC
")->fetchAll();

$total  = count($stories);
$active = count(array_filter($stories, fn($s) => $s['is_active']));

$role_labels = [
    'farmer' => 'Farmer',
    'owner'  => 'Equipment Owner',
    'agent'  => 'Booking Agent',
    'expert' => 'Agri Expert',
];

$page_title = 'Success Stories';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Success Stories | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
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
            <div class="page-header">
                <div style="display:flex;align-items:center;
                    justify-content:space-between;flex-wrap:wrap;gap:12px;">
                    <div>
                        <h1>Success Stories</h1>
                        <p>Manage testimonials shown on the landing page</p>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <a href="<?php echo SITE_URL; ?>/#stories"
                            target="_blank" class="btn btn-outline">
                            <i class="fas fa-eye"></i> Preview
                        </a>
                        <button class="btn btn-primary"
                            onclick="togglePanel('addPanel')">
                            <i class="fas fa-plus"></i> Add Story
                        </button>
                    </div>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-grid"
                style="grid-template-columns:repeat(3,1fr);
                margin-bottom:16px;">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total; ?></div>
                        <div class="stat-card-label">Total Stories</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-eye"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $active; ?></div>
                        <div class="stat-card-label">Visible on Site</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-eye-slash"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value">
                            <?php echo $total - $active; ?>
                        </div>
                        <div class="stat-card-label">Hidden</div>
                    </div>
                </div>
            </div>

            <!-- Add Story Panel -->
            <div class="form-panel" id="addPanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-plus"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Add New Success Story
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('addPanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="add">

                        <div style="display:grid;
                            grid-template-columns:1fr 1fr;gap:16px;">

                            <div class="form-group">
                                <label class="form-label">
                                    Full Name <span>*</span>
                                </label>
                                <input type="text" name="name"
                                    class="form-control" required
                                    placeholder="e.g. Jean Baptiste Hakizimana">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Role</label>
                                <select name="role" class="form-control">
                                    <option value="farmer">Farmer</option>
                                    <option value="owner">Equipment Owner</option>
                                    <option value="agent">Booking Agent</option>
                                    <option value="expert">Agri Expert</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label">District</label>
                                <input type="text" name="district"
                                    class="form-control"
                                    placeholder="e.g. Nyagatare">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Star Rating</label>
                                <select name="rating" class="form-control">
                                    <option value="5">★★★★★ 5 stars</option>
                                    <option value="4">★★★★☆ 4 stars</option>
                                    <option value="3">★★★☆☆ 3 stars</option>
                                </select>
                            </div>

                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">
                                    Quote / Testimonial <span>*</span>
                                </label>
                                <textarea name="quote" class="form-control"
                                    rows="3" required
                                    placeholder="What did this person say about NTIZA? Keep it authentic and specific."></textarea>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    Photo
                                </label>
                                <input type="file" name="photo"
                                    class="form-control"
                                    accept=".jpg,.jpeg,.png,.webp">
                                <div class="form-hint">
                                    Optional. JPG or PNG, max 2MB.
                                    If no photo, initials will show.
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order"
                                    class="form-control"
                                    value="<?php echo $total + 1; ?>"
                                    min="0">
                                <div class="form-hint">
                                    Lower number = appears first
                                </div>
                            </div>

                            <div class="form-group">
                                <label style="display:flex;align-items:center;
                                    gap:8px;cursor:pointer;">
                                    <input type="checkbox" name="is_active"
                                        value="1" checked
                                        style="width:15px;height:15px;
                                        accent-color:#16a34a;">
                                    <span class="form-label" style="margin:0;">
                                        Show on landing page immediately
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div style="display:flex;gap:10px;margin-top:4px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Add Story
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('addPanel')">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Stories Table -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-star"
                            style="color:#eab308;margin-right:6px;"></i>
                        All Stories
                        <span style="font-size:11px;font-weight:400;
                            color:#6b7280;margin-left:4px;">
                            (<?php echo $total; ?>)
                        </span>
                    </h3>
                    <a href="<?php echo SITE_URL; ?>/"
                        target="_blank" class="btn btn-sm btn-outline">
                        <i class="fas fa-eye"></i> View on Site
                    </a>
                </div>

                <?php if (empty($stories)): ?>
                    <div class="dash-empty">
                        <i class="fas fa-star"></i>
                        <p>No success stories yet.</p>
                        <button class="btn btn-primary btn-sm"
                            onclick="togglePanel('addPanel')"
                            style="margin-top:8px;">
                            <i class="fas fa-plus"></i> Add First Story
                        </button>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Person</th>
                                    <th>Role</th>
                                    <th>Quote</th>
                                    <th style="text-align:center;">Rating</th>
                                    <th style="text-align:center;">Order</th>
                                    <th style="text-align:center;">Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stories as $i => $s): ?>
                                    <tr>
                                        <td style="color:#9ca3af;font-size:11px;">
                                            <?php echo $i + 1; ?>
                                        </td>

                                        <!-- Person -->
                                        <td>
                                            <div style="display:flex;
                                                align-items:center;gap:8px;">
                                                <?php if ($s['photo']): ?>
                                                    <img src="<?php echo SITE_URL . '/' . htmlspecialchars($s['photo'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        style="width:32px;height:32px;
                                                        border-radius:50%;object-fit:cover;
                                                        flex-shrink:0;">
                                                <?php else: ?>
                                                    <div style="width:32px;height:32px;
                                                        background:#dcfce7;border-radius:50%;
                                                        display:flex;align-items:center;
                                                        justify-content:center;
                                                        font-size:12px;font-weight:700;
                                                        color:#16a34a;flex-shrink:0;">
                                                        <?php echo strtoupper(substr($s['name'], 0, 1)); ?>
                                                    </div>
                                                <?php endif; ?>
                                                <div>
                                                    <div style="font-size:12px;
                                                        font-weight:600;color:#111827;">
                                                        <?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                    <?php if ($s['district']): ?>
                                                        <div style="font-size:10px;
                                                            color:#9ca3af;">
                                                            <?php echo htmlspecialchars($s['district'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Role -->
                                        <td>
                                            <span style="font-size:11px;
                                                font-weight:600;color:#374151;">
                                                <?php echo $role_labels[$s['role']] ?? ucfirst($s['role']); ?>
                                            </span>
                                        </td>

                                        <!-- Quote -->
                                        <td style="max-width:260px;">
                                            <div style="font-size:11px;
                                                color:#6b7280;font-style:italic;
                                                white-space:nowrap;overflow:hidden;
                                                text-overflow:ellipsis;">
                                                "<?php echo htmlspecialchars(substr($s['quote'], 0, 80), ENT_QUOTES, 'UTF-8'); ?>..."
                                            </div>
                                        </td>

                                        <!-- Rating -->
                                        <td style="text-align:center;">
                                            <div style="display:flex;gap:1px;
                                                justify-content:center;">
                                                <?php for ($r = 1; $r <= 5; $r++): ?>
                                                    <i class="fas fa-star"
                                                        style="font-size:10px;
                                                        color:<?php echo $r <= $s['rating'] ? '#eab308' : '#e5e7eb'; ?>;"></i>
                                                <?php endfor; ?>
                                            </div>
                                        </td>

                                        <!-- Order -->
                                        <td style="text-align:center;">
                                            <span style="font-size:12px;
                                                font-weight:600;color:#374151;
                                                background:#f3f4f6;padding:2px 8px;
                                                border-radius:4px;">
                                                <?php echo (int)$s['sort_order']; ?>
                                            </span>
                                        </td>

                                        <!-- Status -->
                                        <td style="text-align:center;">
                                            <form method="POST"
                                                style="display:inline;">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden"
                                                    name="action" value="toggle">
                                                <input type="hidden"
                                                    name="story_id"
                                                    value="<?php echo $s['id']; ?>">
                                                <button type="submit"
                                                    class="status-badge <?php echo $s['is_active'] ? 'status-completed' : 'status-cancelled'; ?>"
                                                    style="border:none;cursor:pointer;
                                                    background:none;padding:3px 10px;">
                                                    <i class="fas fa-circle"
                                                        style="font-size:7px;
                                                        margin-right:3px;"></i>
                                                    <?php echo $s['is_active'] ? 'Visible' : 'Hidden'; ?>
                                                </button>
                                            </form>
                                        </td>

                                        <!-- Actions -->
                                        <td>
                                            <div style="display:flex;gap:6px;">
                                                <button class="btn btn-sm btn-outline"
                                                    onclick="openEditPanel(<?php echo htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8'); ?>)">
                                                    <i class="fas fa-pen-to-square"></i>
                                                </button>
                                                <form method="POST"
                                                    style="display:inline;"
                                                    onsubmit="return confirm('Delete this story?')">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden"
                                                        name="action" value="delete">
                                                    <input type="hidden"
                                                        name="story_id"
                                                        value="<?php echo $s['id']; ?>">
                                                    <button type="submit"
                                                        class="btn btn-sm btn-danger">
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

            <!-- Edit Story Panel -->
            <div class="form-panel" id="editPanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-pen-to-square"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Edit Story
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('editPanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="story_id" id="edit_id">

                        <div style="display:grid;
                            grid-template-columns:1fr 1fr;gap:16px;">

                            <div class="form-group">
                                <label class="form-label">Full Name <span>*</span></label>
                                <input type="text" name="name" id="edit_name"
                                    class="form-control" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Role</label>
                                <select name="role" id="edit_role"
                                    class="form-control">
                                    <option value="farmer">Farmer</option>
                                    <option value="owner">Equipment Owner</option>
                                    <option value="agent">Booking Agent</option>
                                    <option value="expert">Agri Expert</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label">District</label>
                                <input type="text" name="district"
                                    id="edit_district" class="form-control">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Star Rating</label>
                                <select name="rating" id="edit_rating"
                                    class="form-control">
                                    <option value="5">★★★★★ 5 stars</option>
                                    <option value="4">★★★★☆ 4 stars</option>
                                    <option value="3">★★★☆☆ 3 stars</option>
                                </select>
                            </div>

                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">
                                    Quote <span>*</span>
                                </label>
                                <textarea name="quote" id="edit_quote"
                                    class="form-control" rows="3"
                                    required></textarea>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Replace Photo</label>
                                <input type="file" name="photo"
                                    class="form-control"
                                    accept=".jpg,.jpeg,.png,.webp">
                                <div id="currentPhotoWrap"
                                    style="margin-top:8px;display:none;">
                                    <img id="currentPhoto" src=""
                                        style="height:40px;width:40px;
                                        border-radius:50%;object-fit:cover;
                                        border:1px solid #e5e7eb;">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order"
                                    id="edit_sort" class="form-control" min="0">
                            </div>

                            <div class="form-group">
                                <label style="display:flex;align-items:center;
                                    gap:8px;cursor:pointer;">
                                    <input type="checkbox" name="is_active"
                                        id="edit_active" value="1"
                                        style="width:15px;height:15px;
                                        accent-color:#16a34a;">
                                    <span class="form-label" style="margin:0;">
                                        Visible on landing page
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div style="display:flex;gap:10px;margin-top:4px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-floppy-disk"></i> Save Changes
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('editPanel')">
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
function togglePanel(id) {
    var panel = document.getElementById(id);
    panel.classList.toggle('open');
    if (panel.classList.contains('open')) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function openEditPanel(s) {
    document.getElementById('edit_id').value       = s.id;
    document.getElementById('edit_name').value     = s.name;
    document.getElementById('edit_role').value     = s.role;
    document.getElementById('edit_district').value = s.district || '';
    document.getElementById('edit_quote').value    = s.quote;
    document.getElementById('edit_rating').value   = s.rating;
    document.getElementById('edit_sort').value     = s.sort_order || 0;
    document.getElementById('edit_active').checked = s.is_active == 1;

    var photoWrap = document.getElementById('currentPhotoWrap');
    var photoImg  = document.getElementById('currentPhoto');
    if (s.photo) {
        photoImg.src = '<?php echo SITE_URL; ?>/' + s.photo;
        photoWrap.style.display = 'block';
    } else {
        photoWrap.style.display = 'none';
    }

    document.getElementById('addPanel').classList.remove('open');
    var panel = document.getElementById('editPanel');
    panel.classList.add('open');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>