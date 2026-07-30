<?php
require_once 'includes/bootstrap.php';

if (is_logged_in()) {
    redirect(get_dashboard_url($_SESSION['user_role']));
}

$pdo = get_db_connection();

// ── Featured equipment ───────────────────────────────────────
$stmt = $pdo->prepare('
    SELECT e.id, e.name, e.type, e.district, e.pricing_unit,
           e.price_per_hour, e.price_per_hectare, e.photo, e.status,
           u.role      AS owner_role,
           u.full_name AS owner_name
    FROM equipment e
    JOIN users u ON u.id = e.owner_id
    WHERE e.status = "available"
    ORDER BY e.created_at DESC
    LIMIT 8
');
$stmt->execute();
$featured_equipment = $stmt->fetchAll();

$stmt = $pdo->prepare('
    SELECT u.id, u.full_name, u.profile_photo,
           ep.specialization, ep.district, ep.years_experience, ep.hourly_rate
    FROM users u
    JOIN expert_profiles ep ON ep.user_id = u.id
    WHERE u.status = "active" AND ep.is_available = 1
    ORDER BY u.created_at DESC
    LIMIT 4
');
$stmt->execute();
$featured_experts = $stmt->fetchAll();

$stmt = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "farmer" AND status = "active"');
$total_farmers = (int)$stmt->fetchColumn();

$stmt = $pdo->query('SELECT COUNT(*) FROM equipment WHERE status != "inactive"');
$total_equipment = (int)$stmt->fetchColumn();

$stmt = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "expert" AND status = "active"');
$total_experts = (int)$stmt->fetchColumn();

$stmt = $pdo->query('SELECT COUNT(*) FROM bookings WHERE status = "completed"');
$total_bookings = (int)$stmt->fetchColumn();

$training_items = [
    ['title' => 'Modern Farming Techniques',         'type' => 'Workshop', 'instructor' => 'Dr. Amina Hassan',   'duration' => '2 weeks', 'image' => 'https://images.unsplash.com/photo-1656250563974-66f32dfa116b?w=800&q=80'],
    ['title' => 'Equipment Operation & Maintenance', 'type' => 'Training', 'instructor' => 'Emmanuel Gasana',    'duration' => '1 week',  'image' => 'https://images.unsplash.com/photo-1768775517205-7f4bc1b3f771?w=800&q=80'],
    ['title' => 'Crop Management',                   'type' => 'Course',   'instructor' => 'Dr. Grace Mukamana', 'duration' => '3 weeks', 'image' => 'https://images.unsplash.com/photo-1705405184267-d4d6fed7ecba?w=800&q=80'],
    ['title' => 'Irrigation Systems',                'type' => 'Tutorial', 'instructor' => 'Dr. Jean Baptiste',  'duration' => '1 week',  'image' => 'https://images.unsplash.com/photo-1638607510562-4135b028651a?w=800&q=80'],
];

$equipment_images = [
    'https://images.unsplash.com/photo-1639334189162-4b25b8aa4ca7?w=800&q=80',
    'https://images.unsplash.com/photo-1763101005003-3690b15960d7?w=800&q=80',
    'https://images.unsplash.com/photo-1689150396762-65ed008390cf?w=800&q=80',
    'https://images.unsplash.com/photo-1615811361523-6bd03d7748e7?w=800&q=80',
    'https://images.unsplash.com/photo-1655048408044-60c05c04a611?w=800&q=80',
    'https://images.unsplash.com/photo-1595702832736-0a4b7ef2b8ec?w=800&q=80',
    'https://images.unsplash.com/photo-1655048406853-b852e43a14e6?w=800&q=80',
    'https://images.unsplash.com/photo-1684677806628-22a9811e52bc?w=800&q=80',
];

$fallback_experts = [
    ['full_name' => 'Dr. Amina Hassan',   'specialization' => 'Agronomist',            'district' => 'Kigali',  'years_experience' => 12, 'hourly_rate' => 30000, 'image' => 'https://images.unsplash.com/photo-1728375143755-406db3bdfdea?w=800&q=80'],
    ['full_name' => 'Dr. Jean Baptiste',  'specialization' => 'Irrigation Specialist', 'district' => 'Huye',    'years_experience' => 8,  'hourly_rate' => 25000, 'image' => 'https://images.unsplash.com/photo-1629051329166-0e66b01c85f8?w=800&q=80'],
    ['full_name' => 'Dr. Grace Mukamana', 'specialization' => 'Veterinarian',          'district' => 'Musanze', 'years_experience' => 10, 'hourly_rate' => 35000, 'image' => 'https://images.unsplash.com/photo-1709532388333-acf472eae61a?w=800&q=80'],
    ['full_name' => 'Prof. David Mutesi', 'specialization' => 'Agricultural Trainer',  'district' => 'Nyanza',  'years_experience' => 15, 'hourly_rate' => 40000, 'image' => 'https://images.unsplash.com/photo-1613324295795-2f4fd58a9b8e?w=800&q=80'],
];

// Role labels translated
$role_config = [
    'farmer' => ['#dcfce7','#15803d','fa-seedling', __('cta.farmer')],
    'owner'  => ['#dbeafe','#2563eb','fa-tractor',  __('owner.my_equipment')],
    'agent'  => ['#fef3c7','#d97706','fa-handshake',__('agents.cta')],
    'expert' => ['#ede9fe','#7c3aed','fa-user-tie', __('nav.experts')],
];

$page_title = __('nav.home');
include 'includes/header.php';
?>

<?php include 'includes/navbar.php'; ?>

<!-- LOGIN REQUIRED MODAL -->
<div id="loginModal" style="display:none;position:fixed;inset:0;z-index:9999;
    align-items:center;justify-content:center;">
    <div onclick="closeLoginModal()"
        style="position:absolute;inset:0;background:rgba(0,0,0,0.55);
        backdrop-filter:blur(4px);"></div>
    <div id="modalBox"
        style="position:relative;background:#fff;border-radius:16px;
        padding:40px 36px;max-width:440px;width:90%;margin:0 auto;
        text-align:center;z-index:1;
        box-shadow:0 24px 60px rgba(0,0,0,0.22);
        animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1);">
        <button onclick="closeLoginModal()"
            style="position:absolute;top:14px;right:16px;background:none;
            border:none;font-size:20px;color:#9ca3af;cursor:pointer;">
            <i class="fas fa-times"></i>
        </button>
        <div style="width:72px;height:72px;background:#dcfce7;border-radius:50%;
            display:flex;align-items:center;justify-content:center;
            margin:0 auto 20px;font-size:30px;color:#16a34a;">
            <i id="modalIcon" class="fas fa-tractor"></i>
        </div>
        <h2 id="modalHeading"
            style="font-size:22px;font-weight:700;color:#111827;margin-bottom:10px;">
            <?php echo __('modal.book_equipment'); ?>
        </h2>
        <p id="modalMessage"
            style="font-size:15px;color:#6b7280;line-height:1.7;margin-bottom:24px;">
            <?php echo __('modal.msg_equipment'); ?>
        </p>
        <div id="modalBadge"
            style="display:none;background:#f0fdf4;border:1px solid #bbf7d0;
            border-radius:8px;padding:10px 16px;margin-bottom:24px;
            font-size:14px;color:#166534;font-weight:500;"></div>
        <div style="display:flex;flex-direction:column;gap:10px;">
            <a id="modalLoginBtn" href="<?php echo SITE_URL; ?>/auth/login.php"
                style="display:block;background:#16a34a;color:#fff;
                border-radius:10px;padding:14px;font-size:15px;
                font-weight:600;text-decoration:none;transition:background 0.2s;"
                onmouseenter="this.style.background='#15803d'"
                onmouseleave="this.style.background='#16a34a'">
                <i class="fas fa-right-to-bracket" style="margin-right:8px;"></i>
                <?php echo __('modal.login_btn'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/register.php"
                style="display:block;background:#fff;color:#16a34a;
                border:2px solid #16a34a;border-radius:10px;padding:14px;
                font-size:15px;font-weight:600;text-decoration:none;
                transition:all 0.2s;"
                onmouseenter="this.style.background='#f0fdf4'"
                onmouseleave="this.style.background='#fff'">
                <i class="fas fa-user-plus" style="margin-right:8px;"></i>
                <?php echo __('modal.register_btn'); ?>
            </a>
            <button onclick="closeLoginModal()"
                style="background:none;border:none;color:#9ca3af;
                font-size:14px;cursor:pointer;padding:6px;margin-top:2px;">
                <?php echo __('modal.later'); ?>
            </button>
        </div>
    </div>
</div>

<style>
@keyframes modalPop {
    from { opacity:0; transform:scale(0.82) translateY(24px); }
    to   { opacity:1; transform:scale(1)    translateY(0);    }
}
#loginModal.open { display:flex !important; }
</style>

<!-- HERO -->
<section class="hero-section">
    <div class="hero-bg">
        <img src="https://images.unsplash.com/photo-1763231228595-12e443569896?w=1600&q=80"
            alt="Farm background" loading="eager">
    </div>
    <div class="hero-inner">
        <div class="container">
            <div class="hero-grid">
                <div>
                    <h1 class="hero-title">
                        <?php echo __('hero.title'); ?>
                    </h1>
                    <p class="hero-subtitle">
                        <?php echo __('hero.subtitle'); ?>
                    </p>
                    <div class="hero-btns">
                        <a href="<?php echo SITE_URL; ?>/pages/equipment.php"
                            class="btn btn-primary btn-lg">
                            <?php echo __('hero.browse_equipment'); ?>
                        </a>
                        <a href="<?php echo SITE_URL; ?>/pages/experts.php"
                            class="btn btn-white btn-lg">
                            <?php echo __('hero.book_services'); ?>
                        </a>
                        <a href="<?php echo SITE_URL; ?>/auth/apply.php"
                            class="btn btn-outline-white btn-lg">
                            <?php echo __('hero.become_partner'); ?>
                        </a>
                    </div>
                </div>
                <div class="hero-video-wrap">
                    <div class="hero-video-box" style="position:relative;">
                        <video id="heroVideo"
                            poster="https://images.unsplash.com/photo-1756157056818-60a81a6245de?w=800&q=80"
                            preload="metadata"
                            style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block;">
                            <source src="<?php echo ASSETS_URL; ?>/videos/hero-video.mp4" type="video/mp4">
                            Your browser does not support the video tag.
                        </video>
                        <div class="hero-video-play" id="heroVideoPlayBtn"
                            style="position:absolute;inset:0;display:flex;
                            align-items:center;justify-content:center;cursor:pointer;">
                            <div class="hero-play-btn"><i class="fas fa-play"></i></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
(function() {
    var video   = document.getElementById('heroVideo');
    var playBtn = document.getElementById('heroVideoPlayBtn');
    if (!video || !playBtn) return;

    playBtn.addEventListener('click', function() {
        video.setAttribute('controls', 'controls');
        video.play();
        playBtn.style.display = 'none';
    });

    video.addEventListener('pause', function() {
        if (video.currentTime > 0 && !video.ended) {
            playBtn.style.display = 'flex';
        }
    });

    video.addEventListener('ended', function() {
        playBtn.style.display = 'flex';
        video.removeAttribute('controls');
    });
})();
</script>

<!-- PARTNERS -->
<section style="background:#fff;padding:36px 0;border-bottom:1px solid #e5e7eb;">
    <div class="container">
        <p style="text-align:center;font-size:11px;font-weight:700;
            text-transform:uppercase;letter-spacing:1.5px;color:#9ca3af;
            margin-bottom:24px;">
            <?php echo __('partners.title'); ?>
        </p>
        <div style="display:flex;align-items:center;justify-content:center;
            flex-wrap:wrap;gap:12px;">
            <?php
            $partners = [];
            try {
                $p_stmt = $pdo->query("SELECT name, logo_path, website_url
                    FROM partners WHERE is_active=1 ORDER BY sort_order ASC");
                $partners = $p_stmt->fetchAll();
            } catch (Exception $e) { $partners = []; }

            if (empty($partners)):
                $default_partners = ['MINAGRI','RAB','NAEB','BRD','AGRA','IFAD'];
                foreach ($default_partners as $p):
            ?>
                <div style="background:#f9fafb;border:1px solid #e5e7eb;
                    border-radius:10px;padding:12px 24px;min-width:100px;
                    text-align:center;">
                    <span style="font-size:14px;font-weight:700;color:#374151;
                        letter-spacing:0.5px;"><?php echo $p; ?></span>
                </div>
            <?php
                endforeach;
            else:
                foreach ($partners as $p):
            ?>
                <a href="<?php echo htmlspecialchars($p['website_url'] ?? '#', ENT_QUOTES,'UTF-8'); ?>"
                    target="_blank" rel="noopener"
                    style="background:#f9fafb;border:1px solid #e5e7eb;
                    border-radius:10px;padding:12px 24px;min-width:100px;
                    text-align:center;text-decoration:none;
                    transition:all 0.2s ease;display:block;"
                    onmouseenter="this.style.borderColor='#16a34a';
                        this.style.background='#f0fdf4'"
                    onmouseleave="this.style.borderColor='#e5e7eb';
                        this.style.background='#f9fafb'">
                    <?php if ($p['logo_path']): ?>
                        <img src="<?php echo SITE_URL.'/'.htmlspecialchars($p['logo_path'],ENT_QUOTES,'UTF-8'); ?>"
                            alt="<?php echo htmlspecialchars($p['name'],ENT_QUOTES,'UTF-8'); ?>"
                            style="height:32px;width:auto;object-fit:contain;
                            display:block;margin:0 auto;">
                    <?php else: ?>
                        <span style="font-size:14px;font-weight:700;
                            color:#374151;letter-spacing:0.5px;">
                            <?php echo htmlspecialchars($p['name'],ENT_QUOTES,'UTF-8'); ?>
                        </span>
                    <?php endif; ?>
                </a>
            <?php
                endforeach;
            endif;
            ?>
        </div>
    </div>
</section>

<!-- EQUIPMENT MARKETPLACE -->
<section class="section bg-gray-section">
    <div class="container">
        <div class="section-head">
            <h2><?php echo __('equipment.title'); ?></h2>
            <p><?php echo __('equipment.subtitle'); ?></p>
        </div>

        <div style="margin-bottom:32px;">
            <div class="filter-grid" style="margin-bottom:0;">
                <select class="form-control">
                    <option><?php echo __('equipment.all_locations'); ?></option>
                    <option>Kigali</option><option>Huye</option>
                    <option>Musanze</option><option>Rubavu</option>
                    <option>Nyagatare</option>
                </select>
                <select class="form-control">
                    <option><?php echo __('equipment.all_types'); ?></option>
                    <option>Tractors</option><option>Harvesters</option>
                    <option>Irrigation</option><option>Processing</option>
                </select>
                <select class="form-control">
                    <option><?php echo __('equipment.all_prices'); ?></option>
                    <option>Under RWF 10,000</option>
                    <option>RWF 10,000 - 30,000</option>
                    <option>Over RWF 30,000</option>
                </select>
                <select class="form-control">
                    <option><?php echo __('equipment.available_only'); ?></option>
                    <option><?php echo __('equipment.all_status'); ?></option>
                </select>
            </div>
        </div>

        <?php if (empty($featured_equipment)): ?>
            <?php
            $static_equipment = [
                ['name' => 'Power Tiller',      'type' => 'Tillage',    'district' => 'Kigali',    'price' => 'RWF 15,000/hr', 'img' => $equipment_images[0]],
                ['name' => 'Tractor - 50HP',    'type' => 'Tractors',   'district' => 'Huye',      'price' => 'RWF 40,000/ha', 'img' => $equipment_images[1]],
                ['name' => 'Combine Harvester', 'type' => 'Harvesters', 'district' => 'Musanze',   'price' => 'RWF 80,000/ha', 'img' => $equipment_images[2]],
                ['name' => 'Maize Sheller',     'type' => 'Processing', 'district' => 'Rubavu',    'price' => 'RWF 10,000/hr', 'img' => $equipment_images[3]],
                ['name' => 'Irrigation Pump',   'type' => 'Irrigation', 'district' => 'Nyagatare', 'price' => 'RWF 8,000/hr',  'img' => $equipment_images[4]],
                ['name' => 'Feed Chopper',      'type' => 'Processing', 'district' => 'Kayonza',   'price' => 'RWF 12,000/hr', 'img' => $equipment_images[5]],
                ['name' => 'Planter',           'type' => 'Planting',   'district' => 'Bugesera',  'price' => 'RWF 25,000/ha', 'img' => $equipment_images[6]],
                ['name' => 'Sprayer',           'type' => 'Spraying',   'district' => 'Kirehe',    'price' => 'RWF 18,000/ha', 'img' => $equipment_images[7]],
            ];
            ?>
            <div class="card-grid-4">
                <?php foreach ($static_equipment as $item): ?>
                    <div class="equip-card">
                        <div class="equip-card-img equip-card-img-ratio"
                            style="position:relative;">
                            <img src="<?php echo $item['img']; ?>"
                                alt="<?php echo $item['name']; ?>" loading="lazy">
                            <div style="position:absolute;top:10px;left:10px;
                                background:rgba(22,163,74,0.90);color:#fff;
                                border-radius:999px;padding:3px 10px;
                                font-size:11px;font-weight:700;
                                backdrop-filter:blur(4px);">
                                <?php echo $item['type']; ?>
                            </div>
                            <div style="position:absolute;top:10px;right:10px;
                                background:rgba(0,0,0,0.55);color:#fff;
                                border-radius:999px;padding:3px 10px;
                                font-size:10px;font-weight:600;
                                backdrop-filter:blur(4px);">
                                NTIZA
                            </div>
                        </div>
                        <div class="equip-card-body">
                            <div class="equip-card-name"><?php echo $item['name']; ?></div>
                            <div class="equip-card-meta">
                                <i class="fas fa-location-dot"></i>
                                <?php echo $item['district']; ?>, Rwanda
                            </div>
                            <div class="equip-card-meta">
                                <i class="fas fa-tag"></i>
                                <span class="equip-card-price"><?php echo $item['price']; ?></span>
                            </div>
                            <div class="equip-card-footer">
                                <span class="equip-badge equip-badge-available">
                                    <?php echo __('equipment.available'); ?>
                                </span>
                                <button onclick="showLoginModal(
                                        '<?php echo $item['name']; ?>',
                                        '<?php echo SITE_URL; ?>/pages/equipment.php',
                                        'equipment'
                                    )"
                                    style="display:inline-flex;align-items:center;
                                    gap:6px;background:#16a34a;color:#fff;border:none;
                                    border-radius:8px;padding:9px 16px;font-size:13px;
                                    font-weight:600;cursor:pointer;
                                    transition:background 0.2s ease;"
                                    onmouseenter="this.style.background='#15803d'"
                                    onmouseleave="this.style.background='#16a34a'">
                                    <i class="fas fa-calendar-check"></i>
                                    <?php echo __('equipment.book_now'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <div class="card-grid-4">
                <?php foreach ($featured_equipment as $index => $item):
                    $price = '';
                    if ($item['pricing_unit'] === 'hour')
                        $price = format_currency($item['price_per_hour']) . '/hr';
                    elseif ($item['pricing_unit'] === 'hectare')
                        $price = format_currency($item['price_per_hectare']) . '/ha';
                    else
                        $price = format_currency($item['price_per_hour']) . '/day';
                    $is_own = ($item['owner_role'] === 'admin');
                    $owner_label = $is_own ? 'NTIZA'
                        : htmlspecialchars($item['owner_name'], ENT_QUOTES, 'UTF-8');
                ?>
                    <div class="equip-card">
                        <div class="equip-card-img equip-card-img-ratio"
                            style="position:relative;">
                            <?php if ($item['photo']): ?>
                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($item['photo'], ENT_QUOTES,'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>"
                                    loading="lazy">
                            <?php else: ?>
                                <img src="<?php echo $equipment_images[$index % count($equipment_images)]; ?>"
                                    alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>"
                                    loading="lazy">
                            <?php endif; ?>
                            <div style="position:absolute;top:10px;left:10px;
                                background:rgba(22,163,74,0.90);color:#fff;
                                border-radius:999px;padding:3px 10px;
                                font-size:11px;font-weight:700;
                                backdrop-filter:blur(4px);">
                                <?php echo htmlspecialchars($item['type'], ENT_QUOTES,'UTF-8'); ?>
                            </div>
                            <div style="position:absolute;top:10px;right:10px;
                                background:rgba(0,0,0,0.55);color:#fff;
                                border-radius:999px;padding:3px 10px;
                                font-size:10px;font-weight:600;
                                backdrop-filter:blur(4px);">
                                <?php echo $owner_label; ?>
                            </div>
                        </div>
                        <div class="equip-card-body">
                            <div class="equip-card-name">
                                <?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>
                            </div>
                            <div class="equip-card-meta">
                                <i class="fas fa-location-dot"></i>
                                <?php echo htmlspecialchars($item['district'], ENT_QUOTES,'UTF-8'); ?>, Rwanda
                            </div>
                            <div class="equip-card-meta">
                                <i class="fas fa-tag"></i>
                                <span class="equip-card-price"><?php echo $price; ?></span>
                            </div>
                            <div class="equip-card-footer">
                                <span class="equip-badge equip-badge-available">
                                    <?php echo __('equipment.available'); ?>
                                </span>
                                <button onclick="showLoginModal(
                                        '<?php echo htmlspecialchars($item['name'], ENT_QUOTES,'UTF-8'); ?>',
                                        '<?php echo SITE_URL; ?>/pages/equipment.php',
                                        'equipment'
                                    )"
                                    style="display:inline-flex;align-items:center;
                                    gap:6px;background:#16a34a;color:#fff;border:none;
                                    border-radius:8px;padding:9px 16px;font-size:13px;
                                    font-weight:600;cursor:pointer;
                                    transition:background 0.2s ease;"
                                    onmouseenter="this.style.background='#15803d'"
                                    onmouseleave="this.style.background='#16a34a'">
                                    <i class="fas fa-calendar-check"></i>
                                    <?php echo __('equipment.book_now'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="text-center mt-3">
            <a href="<?php echo SITE_URL; ?>/pages/equipment.php"
                class="btn btn-primary btn-lg">
                <?php echo __('equipment.view_all'); ?>
                <i class="fas fa-chevron-right"></i>
            </a>
        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section class="section bg-white-section">
    <div class="container">
        <div class="section-head">
            <h2><?php echo __('how.title'); ?></h2>
            <p><?php echo __('how.subtitle'); ?></p>
        </div>
        <div class="how-grid">
            <div class="how-step">
                <div class="how-icon-wrap"><i class="fas fa-users"></i></div>
                <div class="how-number">1</div>
                <h3><?php echo __('how.step1_title'); ?></h3>
                <p><?php echo __('how.step1_desc'); ?></p>
            </div>
            <div class="how-step">
                <div class="how-icon-wrap"><i class="fas fa-network-wired"></i></div>
                <div class="how-number">2</div>
                <h3><?php echo __('how.step2_title'); ?></h3>
                <p><?php echo __('how.step2_desc'); ?></p>
            </div>
            <div class="how-step">
                <div class="how-icon-wrap"><i class="fas fa-money-bill-transfer"></i></div>
                <div class="how-number">3</div>
                <h3><?php echo __('how.step4_title'); ?></h3>
                <p><?php echo __('how.step4_desc'); ?></p>
            </div>
            <div class="how-step">
                <div class="how-icon-wrap"><i class="fas fa-tractor"></i></div>
                <div class="how-number">4</div>
                <h3><?php echo __('how.step3_title'); ?></h3>
                <p><?php echo __('how.step3_desc'); ?></p>
            </div>
        </div>
    </div>
</section>

<!-- AGRICULTURAL EXPERTS -->
<section class="section bg-gray-section">
    <div class="container">
        <div class="section-head">
            <h2><?php echo __('experts.title'); ?></h2>
            <p><?php echo __('experts.subtitle'); ?></p>
        </div>

        <?php $experts_to_show = !empty($featured_experts)
            ? $featured_experts : $fallback_experts; ?>
        <div class="card-grid-4">
            <?php foreach ($experts_to_show as $expert):
                $expert_image = $expert['image'] ?? null;
                if (!$expert_image && !empty($expert['profile_photo'])) {
                    $expert_image = SITE_URL . '/' . $expert['profile_photo'];
                }
            ?>
                <div style="background:#fff;border-radius:12px;
                    box-shadow:0 1px 3px rgba(0,0,0,0.08);overflow:hidden;
                    transition:all 0.2s ease;"
                    onmouseenter="this.style.transform='translateY(-3px)';
                        this.style.boxShadow='0 12px 28px rgba(0,0,0,0.1)'"
                    onmouseleave="this.style.transform='none';
                        this.style.boxShadow='0 1px 3px rgba(0,0,0,0.08)'">

                    <div style="display:flex;align-items:center;gap:14px;
                        padding:16px 16px 12px;">
                        <div style="width:56px;height:56px;border-radius:50%;
                            overflow:hidden;flex-shrink:0;background:#16a34a;
                            display:flex;align-items:center;justify-content:center;">
                            <?php if ($expert_image): ?>
                                <img src="<?php echo htmlspecialchars($expert_image, ENT_QUOTES,'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES,'UTF-8'); ?>"
                                    style="width:100%;height:100%;object-fit:cover;"
                                    loading="lazy">
                            <?php else: ?>
                                <span style="font-size:22px;font-weight:700;color:#fff;">
                                    <?php echo strtoupper(substr($expert['full_name'], 0, 1)); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div style="min-width:0;">
                            <h3 style="font-size:14px;font-weight:700;color:#111827;
                                margin-bottom:2px;white-space:nowrap;overflow:hidden;
                                text-overflow:ellipsis;">
                                <?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES,'UTF-8'); ?>
                            </h3>
                            <div style="font-size:12px;font-weight:500;color:#16a34a;">
                                <?php echo htmlspecialchars($expert['specialization'], ENT_QUOTES,'UTF-8'); ?>
                            </div>
                        </div>
                    </div>

                    <div style="padding:12px 16px 14px;border-top:1px solid #f3f4f6;">
                        <div style="display:flex;flex-direction:column;gap:5px;
                            margin-bottom:12px;">
                            <div style="display:flex;align-items:center;gap:6px;
                                font-size:12px;color:#6b7280;">
                                <i class="fas fa-location-dot"
                                    style="color:#16a34a;font-size:11px;width:12px;"></i>
                                <?php echo htmlspecialchars($expert['district'] ?? 'Rwanda', ENT_QUOTES,'UTF-8'); ?>, Rwanda
                            </div>
                            <div style="display:flex;align-items:center;gap:6px;
                                font-size:12px;color:#6b7280;">
                                <i class="fas fa-briefcase"
                                    style="color:#16a34a;font-size:11px;width:12px;"></i>
                                <?php echo (int)($expert['years_experience'] ?? 0); ?>
                                <?php echo __('experts.years_exp'); ?>
                            </div>
                            <?php if (!empty($expert['hourly_rate'])): ?>
                                <div style="display:flex;align-items:center;gap:6px;
                                    font-size:13px;font-weight:700;color:#16a34a;">
                                    <i class="fas fa-tag"
                                        style="font-size:11px;width:12px;"></i>
                                    <?php echo format_currency($expert['hourly_rate']); ?>/hr
                                </div>
                            <?php endif; ?>
                        </div>
                        <button onclick="showLoginModal(
                                '<?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES,'UTF-8'); ?>',
                                '<?php echo SITE_URL; ?>/pages/experts.php',
                                'expert'
                            )"
                            style="width:100%;display:flex;align-items:center;
                            justify-content:center;gap:6px;background:#16a34a;
                            color:#fff;border:none;border-radius:8px;padding:9px;
                            font-size:12px;font-weight:600;cursor:pointer;
                            transition:background 0.2s ease;"
                            onmouseenter="this.style.background='#15803d'"
                            onmouseleave="this.style.background='#16a34a'">
                            <i class="fas fa-calendar-check"></i>
                            <?php echo __('experts.book_consultation'); ?>
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="text-center mt-3">
            <a href="<?php echo SITE_URL; ?>/pages/experts.php"
                class="btn btn-primary btn-lg">
                <?php echo __('experts.view_all'); ?>
                <i class="fas fa-chevron-right"></i>
            </a>
        </div>
    </div>
</section>

<!-- TRAINING -->
<section class="section bg-white-section">
    <div class="container">
        <div class="section-head">
            <h2><?php echo __('training.title'); ?></h2>
            <p><?php echo __('training.subtitle'); ?></p>
        </div>

        <?php
        $t_stmt = $pdo->query("
            SELECT c.*, COUNT(DISTINCT l.id) AS lesson_count
            FROM training_courses c
            LEFT JOIN training_lessons l
                ON l.course_id = c.id AND l.status = 'published'
            WHERE c.status = 'published'
            GROUP BY c.id
            ORDER BY c.sort_order ASC, c.created_at DESC
            LIMIT 4
        ");
        $home_courses = $t_stmt->fetchAll();

        $cat_icons = [
            'crops'      => 'fa-seedling',
            'equipment'  => 'fa-tractor',
            'irrigation' => 'fa-droplet',
            'business'   => 'fa-chart-line',
            'livestock'  => 'fa-cow',
            'general'    => 'fa-book-open',
        ];
        $level_colors = [
            'beginner'     => ['#dcfce7','#15803d'],
            'intermediate' => ['#fef3c7','#d97706'],
            'advanced'     => ['#fee2e2','#dc2626'],
        ];

        if (empty($home_courses)):
        ?>
            <div class="card-grid-4">
                <?php foreach ($training_items as $course): ?>
                    <div class="training-card"
                        onclick="window.location='<?php echo SITE_URL; ?>/pages/training.php'"
                        style="cursor:pointer;">
                        <div class="training-card-thumb">
                            <img src="<?php echo $course['image']; ?>"
                                alt="<?php echo htmlspecialchars($course['title'], ENT_QUOTES,'UTF-8'); ?>"
                                loading="lazy">
                            <div class="training-card-overlay">
                                <div class="play-btn"><i class="fas fa-play"></i></div>
                            </div>
                        </div>
                        <div class="training-card-body">
                            <span class="equip-badge equip-badge-category">
                                <?php echo $course['type']; ?>
                            </span>
                            <h3><?php echo htmlspecialchars($course['title'], ENT_QUOTES,'UTF-8'); ?></h3>
                            <div class="training-instructor">
                                by <?php echo htmlspecialchars($course['instructor'], ENT_QUOTES,'UTF-8'); ?>
                            </div>
                            <div class="training-card-meta">
                                <span>
                                    <i class="fas fa-clock"></i>
                                    <?php echo $course['duration']; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <div class="card-grid-4">
                <?php foreach ($home_courses as $course):
                    $lc       = $level_colors[$course['level']] ?? ['#f3f4f6','#374151'];
                    $cat_icon = $cat_icons[$course['category']] ?? 'fa-book-open';
                ?>
                    <div style="background:#fff;border-radius:12px;
                        box-shadow:0 1px 3px rgba(0,0,0,0.08);overflow:hidden;
                        transition:all 0.2s ease;cursor:pointer;"
                        onclick="window.location='<?php echo SITE_URL; ?>/pages/training.php'"
                        onmouseenter="this.style.transform='translateY(-3px)';
                            this.style.boxShadow='0 12px 28px rgba(0,0,0,0.1)'"
                        onmouseleave="this.style.transform='none';
                            this.style.boxShadow='0 1px 3px rgba(0,0,0,0.08)'">
                        <div style="position:relative;aspect-ratio:16/9;
                            overflow:hidden;background:#f3f4f6;">
                            <?php if ($course['thumbnail']): ?>
                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($course['thumbnail'], ENT_QUOTES,'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($course['title'], ENT_QUOTES,'UTF-8'); ?>"
                                    style="width:100%;height:100%;object-fit:cover;"
                                    loading="lazy">
                            <?php else: ?>
                                <div style="width:100%;height:100%;
                                    background:linear-gradient(135deg,#166534,#16a34a);
                                    display:flex;align-items:center;justify-content:center;">
                                    <i class="fas <?php echo $cat_icon; ?>"
                                        style="font-size:36px;color:rgba(255,255,255,0.4);"></i>
                                </div>
                            <?php endif; ?>
                            <div style="position:absolute;top:8px;left:8px;
                                background:<?php echo $lc[0]; ?>;color:<?php echo $lc[1]; ?>;
                                padding:2px 8px;border-radius:999px;
                                font-size:10px;font-weight:700;">
                                <?php echo ucfirst($course['level']); ?>
                            </div>
                        </div>
                        <div style="padding:14px;">
                            <div style="display:flex;align-items:center;gap:5px;
                                margin-bottom:6px;">
                                <i class="fas <?php echo $cat_icon; ?>"
                                    style="font-size:11px;color:#16a34a;"></i>
                                <span style="font-size:10px;font-weight:600;
                                    color:#16a34a;text-transform:uppercase;
                                    letter-spacing:0.5px;">
                                    <?php echo ucfirst($course['category']); ?>
                                </span>
                            </div>
                            <h3 style="font-size:14px;font-weight:700;color:#111827;
                                margin-bottom:6px;line-height:1.4;">
                                <?php echo htmlspecialchars($course['title'], ENT_QUOTES,'UTF-8'); ?>
                            </h3>
                            <?php if ($course['description']): ?>
                                <p style="font-size:12px;color:#6b7280;
                                    line-height:1.5;margin-bottom:10px;
                                    display:-webkit-box;-webkit-line-clamp:2;
                                    -webkit-box-orient:vertical;overflow:hidden;">
                                    <?php echo htmlspecialchars($course['description'], ENT_QUOTES,'UTF-8'); ?>
                                </p>
                            <?php endif; ?>
                            <div style="display:flex;align-items:center;
                                justify-content:space-between;
                                padding-top:8px;border-top:1px solid #f3f4f6;">
                                <span style="font-size:11px;color:#6b7280;
                                    display:flex;align-items:center;gap:4px;">
                                    <i class="fas fa-film"
                                        style="color:#16a34a;font-size:10px;"></i>
                                    <?php echo $course['lesson_count']; ?>
                                    <?php echo __('training.lessons'); ?>
                                </span>
                                <span style="font-size:11px;font-weight:600;color:#16a34a;">
                                    <?php echo __('training.start'); ?>
                                    <i class="fas fa-chevron-right"
                                        style="font-size:9px;margin-left:2px;"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="text-center mt-3">
            <a href="<?php echo SITE_URL; ?>/pages/training.php"
                class="btn btn-primary btn-lg">
                <?php echo __('training.view_all'); ?>
                <i class="fas fa-chevron-right"></i>
            </a>
        </div>
    </div>
</section>

<!-- BOOKING AGENTS -->
<section class="section bg-green-section">
    <div class="container">
        <div class="agent-section-grid">
            <div>
                <h2 style="font-size:36px;font-weight:700;color:var(--gray-900);
                    margin-bottom:16px;">
                    <?php echo __('agents.title'); ?>
                </h2>
                <p style="font-size:16px;color:var(--gray-700);margin-bottom:24px;
                    line-height:1.7;">
                    <?php echo __('agents.subtitle'); ?>
                </p>
                <div class="agent-checklist">
                    <div class="agent-check-item">
                        <i class="fas fa-circle-check"></i>
                        <div>
                            <h4><?php echo __('agents.earn'); ?></h4>
                            <p><?php echo __('agents.earn_desc'); ?></p>
                        </div>
                    </div>
                    <div class="agent-check-item">
                        <i class="fas fa-circle-check"></i>
                        <div>
                            <h4><?php echo __('agents.mobile'); ?></h4>
                            <p><?php echo __('agents.mobile_desc'); ?></p>
                        </div>
                    </div>
                    <div class="agent-check-item">
                        <i class="fas fa-circle-check"></i>
                        <div>
                            <h4><?php echo __('agents.support'); ?></h4>
                            <p><?php echo __('agents.support_desc'); ?></p>
                        </div>
                    </div>
                    <div class="agent-check-item">
                        <i class="fas fa-circle-check"></i>
                        <div>
                            <h4><?php echo __('agents.digital'); ?></h4>
                            <p><?php echo __('agents.digital_desc'); ?></p>
                        </div>
                    </div>
                </div>
                <a href="<?php echo SITE_URL; ?>/auth/apply.php"
                    class="btn btn-primary btn-lg">
                    <?php echo __('agents.cta'); ?>
                </a>
            </div>
            <div class="agent-stats-card">
                <img src="https://images.unsplash.com/photo-1622676566956-b42b50c84c31?w=800&q=80"
                    alt="Booking agent" class="agent-stats-img" loading="lazy">
                <div class="agent-stats-grid">
                    <div class="agent-stat-box">
                        <div class="val">5,000+</div>
                        <div class="lbl"><?php echo __('agents.active'); ?></div>
                    </div>
                    <div class="agent-stat-box">
                        <div class="val">5%</div>
                        <div class="lbl"><?php echo __('agents.commission'); ?></div>
                    </div>
                    <div class="agent-stat-box">
                        <div class="val">RWF 500K</div>
                        <div class="lbl"><?php echo __('agents.avg_earnings'); ?></div>
                    </div>
                    <div class="agent-stat-box">
                        <div class="val">24/7</div>
                        <div class="lbl"><?php echo __('agents.support_24'); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- PLATFORM BENEFITS -->
<section class="section bg-white-section">
    <div class="container">
        <div class="section-head">
            <h2><?php echo __('benefits.title'); ?></h2>
            <p><?php echo __('benefits.subtitle'); ?></p>
        </div>
        <div class="benefits-grid">
            <div class="benefit-card">
                <div class="benefit-icon"><i class="fas fa-tractor"></i></div>
                <h3><?php echo __('benefits.mech_title'); ?></h3>
                <p><?php echo __('benefits.mech_desc'); ?></p>
            </div>
            <div class="benefit-card">
                <div class="benefit-icon"><i class="fas fa-chart-line"></i></div>
                <h3><?php echo __('benefits.prod_title'); ?></h3>
                <p><?php echo __('benefits.prod_desc'); ?></p>
            </div>
            <div class="benefit-card">
                <div class="benefit-icon"><i class="fas fa-users"></i></div>
                <h3><?php echo __('benefits.jobs_title'); ?></h3>
                <p><?php echo __('benefits.jobs_desc'); ?></p>
            </div>
            <div class="benefit-card">
                <div class="benefit-icon"><i class="fas fa-graduation-cap"></i></div>
                <h3><?php echo __('benefits.expert_title'); ?></h3>
                <p><?php echo __('benefits.expert_desc'); ?></p>
            </div>
            <div class="benefit-card">
                <div class="benefit-icon"><i class="fas fa-shield-halved"></i></div>
                <h3><?php echo __('benefits.trans_title'); ?></h3>
                <p><?php echo __('benefits.trans_desc'); ?></p>
            </div>
            <div class="benefit-card">
                <div class="benefit-icon"><i class="fas fa-network-wired"></i></div>
                <h3><?php echo __('benefits.eco_title'); ?></h3>
                <p><?php echo __('benefits.eco_desc'); ?></p>
            </div>
        </div>
    </div>
</section>

<!-- PLATFORM OVERVIEW -->
<section class="section bg-gray-section">
    <div class="container">
        <div class="section-head">
            <h2>Powered by NTIZA</h2>
            <p>Advanced management dashboard for platform administrators</p>
        </div>
        <div class="tech-stats-card">
            <div class="tech-stats-inner">
                <div class="tech-stats-grid">
                    <div class="tech-stat-box">
                        <div class="val">
                            <?php echo number_format(max(15000, $total_farmers)); ?>+
                        </div>
                        <div class="lbl"><?php echo __('admin.farmers'); ?></div>
                    </div>
                    <div class="tech-stat-box">
                        <div class="val">
                            <?php echo number_format(max(500, $total_equipment)); ?>+
                        </div>
                        <div class="lbl"><?php echo __('admin.equipment'); ?></div>
                    </div>
                    <div class="tech-stat-box">
                        <div class="val">
                            <?php echo number_format(max(8500, $total_bookings)); ?>+
                        </div>
                        <div class="lbl"><?php echo __('admin.total_bookings'); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- SUCCESS STORIES -->
<section class="section bg-white-section">
    <div class="container">
        <div class="section-head">
            <h2><?php echo __('stories.title'); ?></h2>
            <p><?php echo __('stories.subtitle'); ?></p>
        </div>

        <?php
        $stories = [];
        try {
            $s_stmt = $pdo->query("
                SELECT * FROM success_stories
                WHERE is_active = 1
                ORDER BY sort_order ASC, created_at DESC
                LIMIT 4
            ");
            $stories = $s_stmt->fetchAll();
        } catch (Exception $e) { $stories = []; }

        $role_labels_t = [
            'farmer' => __('cta.farmer'),
            'owner'  => __('admin.owners'),
            'agent'  => __('agents.cta'),
            'expert' => __('nav.experts'),
        ];

        $role_config_s = [
            'farmer' => ['#dcfce7','#15803d','fa-seedling'],
            'owner'  => ['#dbeafe','#2563eb','fa-tractor'],
            'agent'  => ['#fef3c7','#d97706','fa-handshake'],
            'expert' => ['#ede9fe','#7c3aed','fa-user-tie'],
        ];

        if (empty($stories)):
            $stories = [
                ['name' => 'Jean Baptiste Hakizimana','role' => 'farmer','district' => 'Nyagatare','quote' => 'Before NTIZA I spent weeks looking for a tractor. Now I book one in minutes and my harvest doubled this season.','rating' => 5,'photo' => null],
                ['name' => 'Mireille Agasaro','role' => 'owner','district' => 'Kigali','quote' => 'I listed my tractor on NTIZA and within one week I had 4 bookings. My equipment earns money even when I am not using it.','rating' => 5,'photo' => null],
                ['name' => 'Olivier Habimana','role' => 'agent','district' => 'Musanze','quote' => 'I earn RWF 300,000 every month just by connecting farmers with equipment in my area.','rating' => 5,'photo' => null],
                ['name' => 'Dr. Uwera Solange','role' => 'expert','district' => 'Kigali','quote' => 'NTIZA made it simple for farmers to find me. I now reach farmers across Rwanda. My income has tripled.','rating' => 5,'photo' => null],
            ];
        endif;
        ?>

        <div class="card-grid-4">
            <?php foreach ($stories as $story):
                $rc  = $role_config_s[$story['role']] ?? ['#f3f4f6','#374151','fa-user'];
                $rl  = $role_labels_t[$story['role']] ?? ucfirst($story['role']);
                $ini = strtoupper(substr($story['name'], 0, 1));
            ?>
                <div style="background:#fff;border-radius:14px;
                    box-shadow:0 1px 3px rgba(0,0,0,0.08);padding:24px;
                    display:flex;flex-direction:column;gap:16px;
                    border:1px solid #f3f4f6;position:relative;
                    transition:all 0.2s ease;"
                    onmouseenter="this.style.transform='translateY(-3px)';
                        this.style.boxShadow='0 12px 28px rgba(0,0,0,0.1)'"
                    onmouseleave="this.style.transform='none';
                        this.style.boxShadow='0 1px 3px rgba(0,0,0,0.08)'">

                    <div style="position:absolute;top:16px;right:20px;
                        font-size:48px;color:#f3f4f6;font-family:Georgia,serif;
                        line-height:1;">"</div>

                    <div style="display:flex;gap:3px;">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star" style="font-size:13px;
                                color:<?php echo $i <= $story['rating'] ? '#eab308' : '#e5e7eb'; ?>;"></i>
                        <?php endfor; ?>
                    </div>

                    <p style="font-size:13px;color:#374151;line-height:1.8;
                        font-style:italic;flex:1;">
                        "<?php echo htmlspecialchars($story['quote'], ENT_QUOTES, 'UTF-8'); ?>"
                    </p>

                    <div style="display:flex;align-items:center;gap:12px;
                        padding-top:12px;border-top:1px solid #f3f4f6;">
                        <div style="width:44px;height:44px;border-radius:50%;
                            overflow:hidden;flex-shrink:0;background:<?php echo $rc[0]; ?>;
                            display:flex;align-items:center;justify-content:center;">
                            <?php if (!empty($story['photo'])): ?>
                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($story['photo'], ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($story['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    style="width:100%;height:100%;object-fit:cover;">
                            <?php else: ?>
                                <span style="font-size:18px;font-weight:700;
                                    color:<?php echo $rc[1]; ?>;">
                                    <?php echo $ini; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div style="min-width:0;">
                            <div style="font-size:13px;font-weight:700;color:#111827;
                                white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                <?php echo htmlspecialchars($story['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div style="display:flex;align-items:center;gap:6px;
                                margin-top:3px;flex-wrap:wrap;">
                                <span style="display:inline-flex;align-items:center;
                                    gap:4px;background:<?php echo $rc[0]; ?>;
                                    color:<?php echo $rc[1]; ?>;
                                    padding:2px 8px;border-radius:999px;
                                    font-size:10px;font-weight:700;">
                                    <i class="fas <?php echo $rc[2]; ?>"
                                        style="font-size:9px;"></i>
                                    <?php echo $rl; ?>
                                </span>
                                <?php if ($story['district']): ?>
                                    <span style="font-size:11px;color:#9ca3af;">
                                        <i class="fas fa-location-dot"
                                            style="font-size:9px;margin-right:2px;"></i>
                                        <?php echo htmlspecialchars($story['district'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CTA -->
<section class="cta-section">
    <div class="container">
        <h2><?php echo __('cta.title'); ?></h2>
        <p><?php echo __('cta.subtitle'); ?></p>
        <div class="cta-btns-grid">
            <a href="<?php echo SITE_URL; ?>/auth/register.php"
                class="btn btn-white btn-lg">
                <i class="fas fa-tractor"></i>
                <?php echo __('cta.farmer'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/apply.php"
                class="btn btn-outline-white btn-lg">
                <i class="fas fa-gear"></i>
                <?php echo __('cta.equipment'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/apply.php"
                class="btn btn-outline-white btn-lg">
                <i class="fas fa-handshake"></i>
                <?php echo __('cta.agent'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/apply.php"
                class="btn btn-outline-white btn-lg">
                <i class="fas fa-user-tie"></i>
                <?php echo __('cta.expert'); ?>
            </a>
        </div>
    </div>
</section>

<?php include 'includes/public_footer.php'; ?>

<!-- MODAL JAVASCRIPT -->
<script>
var modalTranslations = {
    book_equipment: '<?php echo addslashes(__("modal.book_equipment")); ?>',
    book_expert:    '<?php echo addslashes(__("modal.book_expert")); ?>',
    msg_equipment:  '<?php echo addslashes(__("modal.msg_equipment")); ?>',
    msg_expert:     '<?php echo addslashes(__("modal.msg_expert")); ?>',
    want_book:      '<?php echo addslashes(__("modal.want_book")); ?>',
};

function showLoginModal(name, returnUrl, type) {
    var modal    = document.getElementById('loginModal');
    var badge    = document.getElementById('modalBadge');
    var loginBtn = document.getElementById('modalLoginBtn');
    var heading  = document.getElementById('modalHeading');
    var message  = document.getElementById('modalMessage');
    var icon     = document.getElementById('modalIcon');

    if (type === 'expert') {
        heading.textContent = modalTranslations.book_expert;
        message.textContent = modalTranslations.msg_expert;
        icon.className = 'fas fa-user-tie';
    } else {
        heading.textContent = modalTranslations.book_equipment;
        message.textContent = modalTranslations.msg_equipment;
        icon.className = 'fas fa-tractor';
    }

    if (name) {
        badge.innerHTML =
            '<i class="fas fa-' + (type === 'expert' ? 'user-tie' : 'tractor') +
            '" style="margin-right:6px;color:#16a34a;"></i>' +
            modalTranslations.want_book + ' <strong>' + name + '</strong>';
        badge.style.display = 'block';
    } else {
        badge.style.display = 'none';
    }

    loginBtn.href = '<?php echo SITE_URL; ?>/auth/login.php?redirect='
        + encodeURIComponent(returnUrl || window.location.href);

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeLoginModal() {
    var modal = document.getElementById('loginModal');
    var box   = document.getElementById('modalBox');
    box.style.transition = 'transform 0.2s ease, opacity 0.2s ease';
    box.style.transform  = 'scale(0.88)';
    box.style.opacity    = '0';
    setTimeout(function () {
        modal.classList.remove('open');
        document.body.style.overflow = '';
        box.style.transition = '';
        box.style.transform  = '';
        box.style.opacity    = '';
    }, 200);
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLoginModal();
});
</script>

<?php include 'includes/footer.php'; ?>