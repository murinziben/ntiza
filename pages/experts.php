<?php
require_once '../includes/bootstrap.php';

$pdo    = get_db_connection();
$search = sanitize_input($_GET['search']         ?? '');
$loc    = sanitize_input($_GET['district']       ?? '');
$spec   = sanitize_input($_GET['specialization'] ?? '');

$where  = ['u.status = "active"', 'ep.is_available = 1'];
$params = [];

if (!empty($search)) {
    $where[]  = '(u.full_name LIKE ? OR ep.specialization LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (!empty($loc)) {
    $where[]  = 'ep.district = ?';
    $params[] = $loc;
}
if (!empty($spec)) {
    $where[]  = 'ep.specialization = ?';
    $params[] = $spec;
}

$where_sql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.profile_photo,
           ep.specialization, ep.district, ep.years_experience,
           ep.hourly_rate, ep.bio
    FROM users u
    JOIN expert_profiles ep ON ep.user_id = u.id
    WHERE $where_sql
    ORDER BY u.created_at DESC
");
$stmt->execute($params);
$expert_list = $stmt->fetchAll();

$fallback_experts = [
    ['id' => 's1', 'full_name' => 'Dr. Amina Hassan',    'specialization' => 'Agronomist',            'district' => 'Kigali',   'years_experience' => 12, 'hourly_rate' => 30000, 'rating' => 4.9, 'consultations' => 245, 'img' => 'https://images.unsplash.com/photo-1728375143755-406db3bdfdea?w=800&q=80'],
    ['id' => 's2', 'full_name' => 'Dr. Jean Baptiste',   'specialization' => 'Irrigation Specialist', 'district' => 'Huye',     'years_experience' => 8,  'hourly_rate' => 25000, 'rating' => 4.8, 'consultations' => 189, 'img' => 'https://images.unsplash.com/photo-1629051329166-0e66b01c85f8?w=800&q=80'],
    ['id' => 's3', 'full_name' => 'Dr. Grace Mukamana',  'specialization' => 'Veterinarian',          'district' => 'Musanze',  'years_experience' => 10, 'hourly_rate' => 35000, 'rating' => 4.9, 'consultations' => 312, 'img' => 'https://images.unsplash.com/photo-1709532388333-acf472eae61a?w=800&q=80'],
    ['id' => 's4', 'full_name' => 'Prof. David Mutesi',  'specialization' => 'Agricultural Trainer',  'district' => 'Nyanza',   'years_experience' => 15, 'hourly_rate' => 40000, 'rating' => 5.0, 'consultations' => 428, 'img' => 'https://images.unsplash.com/photo-1613324295795-2f4fd58a9b8e?w=800&q=80'],
    ['id' => 's5', 'full_name' => 'Dr. Patrick Nkunda',  'specialization' => 'Soil Scientist',        'district' => 'Rubavu',   'years_experience' => 9,  'hourly_rate' => 28000, 'rating' => 4.7, 'consultations' => 167, 'img' => 'https://images.unsplash.com/photo-1705405184267-d4d6fed7ecba?w=800&q=80'],
    ['id' => 's6', 'full_name' => 'Dr. Sarah Uwase',     'specialization' => 'Crop Protection',       'district' => 'Nyagatare','years_experience' => 7,  'hourly_rate' => 26000, 'rating' => 4.8, 'consultations' => 201, 'img' => 'https://images.unsplash.com/photo-1656250563974-66f32dfa116b?w=800&q=80'],
    ['id' => 's7', 'full_name' => 'Prof. Daniel Habimana','specialization' => 'Livestock Consultant', 'district' => 'Kayonza',  'years_experience' => 14, 'hourly_rate' => 38000, 'rating' => 4.9, 'consultations' => 356, 'img' => 'https://images.unsplash.com/photo-1638607510562-4135b028651a?w=800&q=80'],
    ['id' => 's8', 'full_name' => 'Dr. Marie Uwimana',   'specialization' => 'Organic Farming',       'district' => 'Bugesera', 'years_experience' => 6,  'hourly_rate' => 24000, 'rating' => 4.7, 'consultations' => 143, 'img' => 'https://images.unsplash.com/photo-1709532927468-2a9fd205cadc?w=800&q=80'],
];

$display_experts = !empty($expert_list) ? $expert_list : $fallback_experts;

$page_title = 'Agricultural Experts';
include '../includes/header.php';
?>

<?php include '../includes/navbar.php'; ?>

<div class="page-banner">
    <div class="container">
        <h1>Agricultural Experts</h1>
        <p>Connect with certified agricultural professionals for expert advice and consultation</p>
    </div>
</div>

<div class="container">
    <div style="padding: 32px 0 24px;">
        <form method="GET" action="">
            <div class="search-input-wrap" style="margin-bottom: 20px;">
                <i class="fas fa-search search-icon"></i>
                <input type="text" name="search" class="form-control" placeholder="Search experts by name or specialization..." value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="filter-grid">
                <select name="district" class="form-control" onchange="this.form.submit()">
                    <option value="">All Locations</option>
                    <option value="Kigali"   <?php echo $loc === 'Kigali'   ? 'selected' : ''; ?>>Kigali</option>
                    <option value="Huye"     <?php echo $loc === 'Huye'     ? 'selected' : ''; ?>>Huye</option>
                    <option value="Musanze"  <?php echo $loc === 'Musanze'  ? 'selected' : ''; ?>>Musanze</option>
                    <option value="Rubavu"   <?php echo $loc === 'Rubavu'   ? 'selected' : ''; ?>>Rubavu</option>
                    <option value="Nyagatare"<?php echo $loc === 'Nyagatare'? 'selected' : ''; ?>>Nyagatare</option>
                </select>
                <select name="specialization" class="form-control" onchange="this.form.submit()">
                    <option value="">All Specializations</option>
                    <option value="Agronomist"          <?php echo $spec === 'Agronomist'          ? 'selected' : ''; ?>>Agronomist</option>
                    <option value="Veterinarian"        <?php echo $spec === 'Veterinarian'        ? 'selected' : ''; ?>>Veterinarian</option>
                    <option value="Irrigation Specialist"<?php echo $spec === 'Irrigation Specialist'? 'selected' : ''; ?>>Irrigation Specialist</option>
                    <option value="Soil Scientist"      <?php echo $spec === 'Soil Scientist'      ? 'selected' : ''; ?>>Soil Scientist</option>
                </select>
                <select class="form-control">
                    <option>All Experience</option>
                    <option>5+ years</option>
                    <option>10+ years</option>
                    <option>15+ years</option>
                </select>
                <select class="form-control">
                    <option>Top Rated</option>
                    <option>Most Consultations</option>
                    <option>Price: Low to High</option>
                    <option>Price: High to Low</option>
                </select>
            </div>
        </form>
    </div>

    <p style="font-size:14px;color:var(--gray-600);margin-bottom:24px;">
        Showing <?php echo count($display_experts); ?> experts
    </p>

    <div class="card-grid-4" style="margin-bottom: 48px;">
        <?php foreach ($display_experts as $expert): ?>
            <?php
            $img = $expert['img'] ?? null;
            if (!$img && !empty($expert['profile_photo'])) {
                $img = SITE_URL . '/' . $expert['profile_photo'];
            }
            $book_url = is_logged_in()
                ? SITE_URL . '/farmer/book_expert.php?id=' . $expert['id']
                : SITE_URL . '/auth/login.php?redirect=' . urlencode(SITE_URL . '/pages/experts.php?id=' . $expert['id']);
            ?>
            <div class="expert-card">
                <div class="expert-card-img">
                    <?php if ($img): ?>
                        <img src="<?php echo htmlspecialchars($img, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                    <?php else: ?>
                        <div class="expert-card-img-placeholder">
                            <?php echo strtoupper(substr($expert['full_name'], 0, 1)); ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="expert-card-body">
                    <h3><?php echo htmlspecialchars($expert['full_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <div class="expert-specialization"><?php echo htmlspecialchars($expert['specialization'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="expert-card-meta"><i class="fas fa-location-dot"></i><?php echo htmlspecialchars($expert['district'] ?? 'Rwanda', ENT_QUOTES, 'UTF-8'); ?>, Rwanda</div>
                    <div class="expert-card-meta"><i class="fas fa-clock"></i><?php echo (int)($expert['years_experience'] ?? 0); ?> years experience</div>
                    <?php if (!empty($expert['rating'])): ?>
                        <div class="expert-rating">
                            <span class="stars"><i class="fas fa-star"></i></span>
                            <span class="rating-val"><?php echo $expert['rating']; ?></span>
                            <span class="rating-count">(<?php echo number_format($expert['consultations']); ?> consultations)</span>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($expert['hourly_rate'])): ?>
                        <div class="expert-rate"><?php echo format_currency($expert['hourly_rate']); ?>/hr</div>
                    <?php endif; ?>
                    <a href="<?php echo $book_url; ?>" class="btn btn-primary btn-block btn-sm">
                        Book Consultation
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php include '../includes/public_footer.php'; ?>
<?php include '../includes/footer.php'; ?>