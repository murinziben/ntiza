<?php
require_once '../includes/bootstrap.php';

$pdo = get_db_connection();

// Filters
$search       = sanitize_input($_GET['search']   ?? '');
$type_filter  = sanitize_input($_GET['type']     ?? '');
$dist_filter  = sanitize_input($_GET['district'] ?? '');
$price_filter = sanitize_input($_GET['price']    ?? '');

$where  = ["e.status = 'available'"];
$params = [];

if (!empty($search)) {
    $where[]  = '(e.name LIKE ? OR e.type LIKE ? OR e.description LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (!empty($type_filter)) {
    $where[]  = 'e.type = ?';
    $params[] = $type_filter;
}
if (!empty($dist_filter)) {
    $where[]  = 'e.district = ?';
    $params[] = $dist_filter;
}
if ($price_filter === 'low') {
    $where[] = 'COALESCE(e.price_per_hour, e.price_per_hectare) <= 15000';
} elseif ($price_filter === 'mid') {
    $where[] = 'COALESCE(e.price_per_hour, e.price_per_hectare) BETWEEN 15001 AND 35000';
} elseif ($price_filter === 'high') {
    $where[] = 'COALESCE(e.price_per_hour, e.price_per_hectare) > 35000';
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT e.id, e.name, e.type, e.district, e.sector,
           e.pricing_unit, e.price_per_hour, e.price_per_hectare,
           e.description, e.photo, e.status, e.created_at,
           u.full_name AS owner_name,
           u.role      AS owner_role
    FROM equipment e
    JOIN users u ON u.id = e.owner_id
    $where_sql
    ORDER BY e.created_at DESC
");
$stmt->execute($params);
$equipment_list = $stmt->fetchAll();

// Equipment types for filter dropdown
$stmt = $pdo->query("
    SELECT DISTINCT type FROM equipment
    WHERE status = 'available'
    ORDER BY type ASC
");
$types = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Districts for filter dropdown
$districts = [
    'Kigali','Bugesera','Burera','Gakenke','Gasabo','Gatsibo',
    'Gicumbi','Gisagara','Huye','Kamonyi','Karongi','Kayonza',
    'Kicukiro','Kirehe','Muhanga','Musanze','Ngoma','Ngororero',
    'Nyabihu','Nyagatare','Nyagenge','Nyamasheke','Nyanza',
    'Nyarugenge','Nyaruguru','Rubavu','Ruhango','Rulindo',
    'Rusizi','Rutsiro','Rwamagana'
];

$is_logged_in = is_logged_in();

$page_title = 'Equipment Marketplace';
include '../includes/header.php';
?>

<?php include '../includes/navbar.php'; ?>

<!-- Login Required Modal -->
<div id="loginModal" style="display:none;position:fixed;inset:0;z-index:9999;
    display:none;align-items:center;justify-content:center;">

    <!-- Backdrop -->
    <div id="modalBackdrop" onclick="closeLoginModal()"
        style="position:absolute;inset:0;background:rgba(0,0,0,0.55);backdrop-filter:blur(4px);"></div>

    <!-- Modal Box -->
    <div id="modalBox" style="position:relative;background:#fff;border-radius:16px;
        padding:40px 36px;max-width:440px;width:90%;margin:0 auto;text-align:center;
        box-shadow:0 24px 60px rgba(0,0,0,0.20);
        animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1);">

        <!-- Close button -->
        <button onclick="closeLoginModal()"
            style="position:absolute;top:14px;right:16px;background:none;border:none;
            font-size:20px;color:#9ca3af;cursor:pointer;line-height:1;"
            aria-label="Close">
            <i class="fas fa-times"></i>
        </button>

        <!-- Icon -->
        <div style="width:72px;height:72px;background:#dcfce7;border-radius:50%;
            display:flex;align-items:center;justify-content:center;
            margin:0 auto 20px;font-size:30px;color:#16a34a;">
            <i class="fas fa-tractor"></i>
        </div>

        <!-- Heading -->
        <h2 style="font-size:22px;font-weight:700;color:#111827;margin-bottom:10px;">
            Login to Book Equipment
        </h2>

        <!-- Message -->
        <p style="font-size:15px;color:#6b7280;line-height:1.7;margin-bottom:28px;">
            You need to be logged in to book equipment.
            It only takes a moment to get started.
        </p>

        <!-- Equipment name badge (filled by JS) -->
        <div id="modalEquipName" style="display:none;background:#f0fdf4;
            border:1px solid #bbf7d0;border-radius:8px;padding:10px 16px;
            margin-bottom:24px;font-size:14px;color:#166534;font-weight:500;">
        </div>

        <!-- Action buttons -->
        <div style="display:flex;flex-direction:column;gap:10px;">
            <a id="modalLoginBtn" href="<?php echo SITE_URL; ?>/auth/login.php"
                style="display:block;background:#16a34a;color:#fff;
                border-radius:10px;padding:14px;font-size:15px;
                font-weight:600;text-decoration:none;
                transition:background 0.2s ease;">
                <i class="fas fa-right-to-bracket" style="margin-right:8px;"></i>
                Login to Your Account
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/register.php"
                style="display:block;background:#fff;color:#16a34a;
                border:2px solid #16a34a;border-radius:10px;padding:14px;
                font-size:15px;font-weight:600;text-decoration:none;
                transition:all 0.2s ease;">
                <i class="fas fa-user-plus" style="margin-right:8px;"></i>
                Create a Free Account
            </a>
            <button onclick="closeLoginModal()"
                style="background:none;border:none;color:#9ca3af;
                font-size:14px;cursor:pointer;padding:6px;margin-top:2px;">
                Maybe later
            </button>
        </div>
    </div>
</div>

<style>
@keyframes modalPop {
    from { opacity:0; transform:scale(0.85) translateY(20px); }
    to   { opacity:1; transform:scale(1) translateY(0); }
}
#loginModal.open { display:flex !important; }
</style>

<!-- Page Header -->
<section style="background:linear-gradient(135deg,#166534 0%,#16a34a 100%);
    padding:60px 0 40px;">
    <div style="max-width:1200px;margin:0 auto;padding:0 24px;">
        <h1 style="font-size:36px;font-weight:700;color:#fff;margin-bottom:10px;">
            Equipment Marketplace
        </h1>
        <p style="font-size:16px;color:rgba(255,255,255,0.85);max-width:560px;line-height:1.7;">
            Browse and book agricultural machinery from owners across Rwanda.
            Power tillers, tractors, harvesters and more.
        </p>
    </div>
</section>

<!-- Filters -->
<section style="background:#fff;border-bottom:1px solid #e5e7eb;
    padding:20px 0;position:sticky;top:0;z-index:100;box-shadow:0 2px 8px rgba(0,0,0,0.06);">
    <div style="max-width:1200px;margin:0 auto;padding:0 24px;">
        <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
            <div style="position:relative;flex:1;min-width:200px;">
                <i class="fas fa-search" style="position:absolute;left:12px;top:50%;
                    transform:translateY(-50%);color:#9ca3af;"></i>
                <input type="text" name="search" class="form-control"
                    style="padding-left:38px;"
                    placeholder="Search equipment..."
                    value="<?php echo htmlspecialchars($search, ENT_QUOTES,'UTF-8'); ?>">
            </div>
            <select name="type" class="form-control" style="width:160px;"
                onchange="this.form.submit()">
                <option value="">All Types</option>
                <?php foreach ($types as $t): ?>
                    <option value="<?php echo $t; ?>"
                        <?php echo $type_filter === $t ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($t, ENT_QUOTES,'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="district" class="form-control" style="width:160px;"
                onchange="this.form.submit()">
                <option value="">All Districts</option>
                <?php foreach ($districts as $d): ?>
                    <option value="<?php echo $d; ?>"
                        <?php echo $dist_filter === $d ? 'selected' : ''; ?>>
                        <?php echo $d; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="price" class="form-control" style="width:150px;"
                onchange="this.form.submit()">
                <option value="">Any Price</option>
                <option value="low"  <?php echo $price_filter === 'low'  ? 'selected' : ''; ?>>
                    Under 15,000 RWF
                </option>
                <option value="mid"  <?php echo $price_filter === 'mid'  ? 'selected' : ''; ?>>
                    15,000 – 35,000 RWF
                </option>
                <option value="high" <?php echo $price_filter === 'high' ? 'selected' : ''; ?>>
                    Above 35,000 RWF
                </option>
            </select>
            <button type="submit" class="btn btn-primary">Search</button>
            <?php if ($search || $type_filter || $dist_filter || $price_filter): ?>
                <a href="<?php echo SITE_URL; ?>/pages/equipment.php"
                    class="btn btn-outline">Clear</a>
            <?php endif; ?>
        </form>
    </div>
</section>

<!-- Equipment Grid -->
<section style="background:#f9fafb;padding:48px 0;min-height:60vh;">
    <div style="max-width:1200px;margin:0 auto;padding:0 24px;">

        <!-- Results count -->
        <div style="display:flex;align-items:center;justify-content:space-between;
            margin-bottom:24px;flex-wrap:wrap;gap:12px;">
            <p style="font-size:15px;color:#6b7280;">
                <?php if (count($equipment_list) > 0): ?>
                    Showing <strong style="color:#111827;"><?php echo count($equipment_list); ?></strong>
                    piece<?php echo count($equipment_list) !== 1 ? 's' : ''; ?> of equipment
                    <?php if ($dist_filter): ?>
                        in <strong style="color:#16a34a;"><?php echo htmlspecialchars($dist_filter, ENT_QUOTES,'UTF-8'); ?></strong>
                    <?php endif; ?>
                <?php else: ?>
                    No equipment found
                <?php endif; ?>
            </p>
            <?php if (!$is_logged_in): ?>
                <div style="background:#fff;border:1px solid #bbf7d0;border-radius:8px;
                    padding:10px 16px;font-size:13px;color:#166534;
                    display:flex;align-items:center;gap:8px;">
                    <i class="fas fa-circle-info"></i>
                    <span>
                        <a href="<?php echo SITE_URL; ?>/auth/login.php"
                            style="color:#16a34a;font-weight:600;text-decoration:none;">Login</a>
                        or
                        <a href="<?php echo SITE_URL; ?>/auth/register.php"
                            style="color:#16a34a;font-weight:600;text-decoration:none;">Register</a>
                        to book equipment
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (empty($equipment_list)): ?>
            <!-- Empty State -->
            <div style="text-align:center;padding:80px 20px;background:#fff;
                border-radius:16px;border:1px solid #e5e7eb;">
                <div style="font-size:60px;color:#d1fae5;margin-bottom:20px;">
                    <i class="fas fa-tractor"></i>
                </div>
                <h3 style="font-size:20px;font-weight:600;color:#374151;margin-bottom:10px;">
                    No Equipment Found
                </h3>
                <p style="font-size:15px;color:#6b7280;margin-bottom:24px;">
                    Try adjusting your search filters or check back later.
                </p>
                <a href="<?php echo SITE_URL; ?>/pages/equipment.php"
                    class="btn btn-primary">View All Equipment</a>
            </div>

        <?php else: ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));
                gap:24px;">
                <?php foreach ($equipment_list as $item):
                    $price = $item['pricing_unit'] === 'hectare'
                        ? format_currency($item['price_per_hectare']) . ' / ha'
                        : ($item['pricing_unit'] === 'day'
                            ? format_currency($item['price_per_hour']) . ' / day'
                            : format_currency($item['price_per_hour']) . ' / hr');

                    $book_url = $is_logged_in
                        ? SITE_URL . '/farmer/book_equipment.php?equipment_id=' . $item['id']
                        : '#';
                ?>
                    <div style="background:#fff;border-radius:14px;overflow:hidden;
                        border:1px solid #e5e7eb;
                        transition:transform 0.25s ease,box-shadow 0.25s ease;
                        display:flex;flex-direction:column;"
                        onmouseenter="this.style.transform='translateY(-6px)';this.style.boxShadow='0 16px 36px rgba(22,163,74,0.14)'"
                        onmouseleave="this.style.transform='none';this.style.boxShadow='none'">

                        <!-- Equipment Photo -->
                        <div style="position:relative;height:200px;background:#f0fdf4;overflow:hidden;">
                            <?php if ($item['photo']): ?>
                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($item['photo'], ENT_QUOTES,'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>"
                                    style="width:100%;height:100%;object-fit:cover;">
                            <?php else: ?>
                                <div style="width:100%;height:100%;display:flex;
                                    align-items:center;justify-content:center;
                                    font-size:56px;color:#86efac;">
                                    <i class="fas fa-tractor"></i>
                                </div>
                            <?php endif; ?>

                            <!-- Type Badge -->
                            <div style="position:absolute;top:12px;left:12px;
                                background:rgba(22,163,74,0.90);color:#fff;
                                border-radius:999px;padding:4px 12px;
                                font-size:11px;font-weight:700;
                                backdrop-filter:blur(4px);">
                                <?php echo htmlspecialchars($item['type'], ENT_QUOTES,'UTF-8'); ?>
                            </div>

                            <!-- Owner badge -->
                            <?php if ($item['owner_role'] === 'admin'): ?>
                                <div style="position:absolute;top:12px;right:12px;
                                    background:rgba(0,0,0,0.55);color:#fff;
                                    border-radius:999px;padding:3px 10px;
                                    font-size:10px;font-weight:600;
                                    backdrop-filter:blur(4px);">
                                    NTIZA
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Card Body -->
                        <div style="padding:18px;flex:1;display:flex;flex-direction:column;">
                            <h3 style="font-size:16px;font-weight:700;color:#111827;margin-bottom:6px;">
                                <?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>
                            </h3>

                            <!-- Location -->
                            <div style="font-size:13px;color:#6b7280;margin-bottom:10px;
                                display:flex;align-items:center;gap:5px;">
                                <i class="fas fa-location-dot" style="color:#16a34a;"></i>
                                <?php echo htmlspecialchars($item['district'], ENT_QUOTES,'UTF-8'); ?>
                                <?php if ($item['sector']): ?>
                                    &bull; <?php echo htmlspecialchars($item['sector'], ENT_QUOTES,'UTF-8'); ?>
                                <?php endif; ?>
                            </div>

                            <!-- Description -->
                            <?php if ($item['description']): ?>
                                <p style="font-size:13px;color:#9ca3af;line-height:1.6;
                                    margin-bottom:14px;flex:1;
                                    overflow:hidden;display:-webkit-box;
                                    -webkit-line-clamp:2;-webkit-box-orient:vertical;">
                                    <?php echo htmlspecialchars($item['description'], ENT_QUOTES,'UTF-8'); ?>
                                </p>
                            <?php else: ?>
                                <div style="flex:1;"></div>
                            <?php endif; ?>

                            <!-- Price + Book Button -->
                            <div style="display:flex;align-items:center;
                                justify-content:space-between;margin-top:auto;
                                padding-top:14px;border-top:1px solid #f3f4f6;">
                                <div>
                                    <div style="font-size:18px;font-weight:700;color:#16a34a;">
                                        <?php echo $price; ?>
                                    </div>
                                    <div style="font-size:11px;color:#9ca3af;">per <?php echo $item['pricing_unit']; ?></div>
                                </div>

                                <?php if ($is_logged_in): ?>
                                    <!-- Logged in: go directly to booking -->
                                    <a href="<?php echo $book_url; ?>"
                                        style="background:#16a34a;color:#fff;
                                        border-radius:8px;padding:10px 18px;
                                        font-size:13px;font-weight:600;
                                        text-decoration:none;display:flex;
                                        align-items:center;gap:6px;
                                        transition:background 0.2s ease;"
                                        onmouseenter="this.style.background='#15803d'"
                                        onmouseleave="this.style.background='#16a34a'">
                                        <i class="fas fa-calendar-check"></i>
                                        Book Now
                                    </a>
                                <?php else: ?>
                                    <!-- Not logged in: show modal with message -->
                                    <button
                                        onclick="showLoginModal('<?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>', '<?php echo SITE_URL; ?>/pages/equipment.php')"
                                        style="background:#16a34a;color:#fff;
                                        border:none;border-radius:8px;
                                        padding:10px 18px;font-size:13px;
                                        font-weight:600;cursor:pointer;
                                        display:flex;align-items:center;gap:6px;
                                        transition:background 0.2s ease;"
                                        onmouseenter="this.style.background='#15803d'"
                                        onmouseleave="this.style.background='#16a34a'">
                                        <i class="fas fa-calendar-check"></i>
                                        Book Now
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>
</section>

<?php include '../includes/public_footer.php'; ?>

<script>
function showLoginModal(equipmentName, returnUrl) {
    var modal    = document.getElementById('loginModal');
    var badge    = document.getElementById('modalEquipName');
    var loginBtn = document.getElementById('modalLoginBtn');

    // Show equipment name in badge if provided
    if (equipmentName) {
        badge.innerHTML =
            '<i class="fas fa-tractor" style="margin-right:6px;"></i>' +
            'You are trying to book: <strong>' + equipmentName + '</strong>';
        badge.style.display = 'block';
    } else {
        badge.style.display = 'none';
    }

    // Set login button URL with redirect back
    var redirectUrl = returnUrl || window.location.href;
    loginBtn.href = '<?php echo SITE_URL; ?>/auth/login.php?redirect='
        + encodeURIComponent(redirectUrl);

    // Show modal
    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeLoginModal() {
    var modal = document.getElementById('loginModal');
    var box   = document.getElementById('modalBox');

    // Animate out
    box.style.animation = 'none';
    box.style.transform = 'scale(0.9)';
    box.style.opacity   = '0';
    box.style.transition = 'all 0.2s ease';

    setTimeout(function() {
        modal.classList.remove('open');
        document.body.style.overflow = '';
        // Reset animation for next open
        box.style.animation  = '';
        box.style.transform  = '';
        box.style.opacity    = '';
        box.style.transition = '';
    }, 200);
}

// Close on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLoginModal();
});
</script>

<?php include '../includes/footer.php'; ?>